<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

use Concrete\Core\Config\DatabaseLoader;
use Concrete\Core\Config\DatabaseSaver;
use Concrete\Core\Config\Repository\Repository;
use RuntimeException;
use Concrete\Core\Cache\Level\RequestCache;
use Concrete\Core\Entity\File\File;
use Concrete\Core\Entity\File\Version;
use Concrete\Core\Permission\Checker;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;

defined('C5_EXECUTE') or die('Access Denied.');

final class DirectReader
{
    private static bool $active = false;

    public function render(string $path, array $settings): ?string
    {
        return $this->checked($path, $settings, false);
    }

    public function available(string $path, array $settings): bool
    {
        return $this->checked($path, $settings, true) !== null;
    }

    private function checked(string $path, array $settings, bool $discovery): ?string
    {
        $profile = app(ArticleSource::class)->exportSettings($path, $settings);
        if (!$profile || !empty($settings['html_only']) || empty($settings['use_sitemap']) || empty($settings['enabled'])) {
            return null;
        }
        $first = self::read($profile, $discovery);
        if (!$first) {
            return null;
        }
        // Reuse only the conversion result flag. Both live reads are mandatory even on hits.
        $item = null;
        $hit = false;
        if ($discovery && is_readable($settings['autoload']) && is_readable($settings['dependency_lock'])) {
            try {
                $cache = app('cache/expensive');
                if ($cache->isEnabled()) {
                    $item = $cache->getItem('editorial_markdown/discovery/' . hash('sha256', $first['url']));
                    $hit = $item->get() === $first['fingerprint'];
                }
            } catch (\Throwable) {
                $item = null;
            }
        }
        $body = $hit ? '' : EditorialHtml::markdown($first, $settings['autoload']);
        $selection = new SelectionCheck($discovery);
        $last = self::read($profile, $discovery, $selection);
        if (!$last || $last['fingerprint'] !== $first['fingerprint']) {
            return null;
        }

        if (!self::current($settings) || $selection->changedPages()) {
            return null;
        }
        if ($item && !$hit) {
            try {
                $item->set($first['fingerprint']);
                $item->expiresAfter(3600);
                $cache->save($item);
            } catch (\Throwable) {
                // A failed cache write only costs another conversion next time.
            }
        }

        return $body;
    }

    public static function current(array $settings): bool
    {
        // The shared repository can still hold settings from before the render.
        $fresh = new Repository(app(DatabaseLoader::class), app(DatabaseSaver::class), app()->environment());
        $stored = $fresh->get('editorial_markdown::pilot');
        return is_array($stored) && ArticleSource::normalizeSettings($stored) === $settings;
    }

    public static function read(array $profile, bool $discovery = false, ?SelectionCheck $selection = null, ?ArticleSource $reader = null, ?PermissionPass $permissions = null): ?array
    {
        $app = app();
        $outer = $app->make(EntityManagerInterface::class);
        $db = $outer->getConnection();
        $cache = $app->make(RequestCache::class);
        if (self::$active || $db->isTransactionActive() || !$outer->isOpen() || $app->make('cache/request') !== $cache) {
            throw new RuntimeException('Unexpected guest state.');
        }
        $pool = $cache->getPool();
        $driver = $pool->getDriver();
        $original = $pool->getNamespace();
        $scope = null;
        $discard = static function () use ($pool, $driver, &$scope): void {
            if ($scope === null) {
                return;
            }
            // Never clear the default namespace or a namespace owned by a listener.
            if ($pool->getDriver() !== $driver || $pool->getNamespace() !== $scope || !$pool->clear()) {
                throw new RuntimeException('Request cache scope changed.');
            }
        };
        $reset = static function () use ($pool, $discard, &$scope): void {
            $discard();
            $scope = 'em' . bin2hex(random_bytes(16));
            if (!$pool->setNamespace($scope) || $pool->getNamespace() !== $scope) {
                throw new RuntimeException('Cannot scope request cache.');
            }
        };
        self::$active = true;
        try {
            $reset();
            $permissions?->prime();
            NodeBatch::prime();
            $source = ($reader ?? $app->make(ArticleSource::class))->read($profile, $discovery, $selection);
            if (!empty($source['files'])) {
                // A fresh object can still reuse permission decisions cached by file ID.
                $reset();
                $permissions?->prime();
                NodeBatch::prime();
                $local = EntityManager::create($db, $outer->getConfiguration(), $db->getEventManager());
                foreach ($source['files'] as $id => $expected) {
                    $file = $local->find(File::class, $id);
                    if (!$file || !(new Checker($file))->canViewFile()) {
                        throw new EditorialFileUnavailable('File permission changed.');
                    }
                    $version = $local->getRepository(Version::class)->findOneBy(['file' => $file, 'fvIsApproved' => true]);
                    if (!$version || !$version->isApproved() || array_slice($expected, 1) !== [
                        $version->getFileVersionID(), $version->getTitle(), $version->getDescription(),
                        $version->getSize(), $version->getFileName(),
                    ]) {
                        throw new EditorialFileUnavailable('File version changed.');
                    }
                }
            }
            return $source;
        } finally {
            try {
                $discard();
            } finally {
                self::$active = false;
                $pool->setNamespace($original === false ? null : $original);
            }
        }
    }
}
