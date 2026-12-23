<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

use Concrete\Core\Page\Page;
use Concrete\Core\Page\PageList;
use RuntimeException;

defined('C5_EXECUTE') or die('Access Denied.');

final class DirectCatalog
{
    // Concrete looks up the page cache by path before loading packages.
    public const ENTRY = '/editorial-markdown';
    public const INDEX = '/llms-index.txt';
    public const PATH = '/markdown/pages';

    public static function route(string $path): string
    {
        if (app('config')->get('concrete.seo.url_rewriting')) {
            return $path;
        }
        return '/index.php' . self::ENTRY . '?editorial_markdown=' . match ($path) {
            self::INDEX => 'index',
            self::PATH => 'pages',
            default => ltrim($path, '/'),
        };
    }

    public static function scan(array $settings, int $after, int $limit): array
    {
        $site = app('site')->getDefault();
        $origin = rtrim($site->getSiteCanonicalURL(), '/');
        $live = ($settings['delivery'] ?? '') === 'direct';
        if (!$live && app('config/database')->get('editorial_markdown::delivery.incremental', false)) {
            $batch = CatalogScan::verified(['limit' => $limit], $after, front: true);
            if (!DirectReader::current($settings)) {
                throw new RuntimeException('Discovery settings changed.');
            }
            return $batch;
        }
        $list = new PageList();
        $list->filterBySite($site);
        $list->filterByExcludeSearchIndex(false);
        $rows = $list->deliverQueryObject()->andWhere('p.cID > :boundary')
            ->setParameter('boundary', $after)->orderBy('p.cID', 'ASC')
            ->setMaxResults(26)->execute()->fetchAllAssociative();
        $ids = array_map('intval', array_column($rows, 'cID'));
        $sourceReader = app(ArticleSource::class);
        $reader = $sourceReader->forDiscovery($ids);
        $permissions = $live ? new PermissionPass() : null;
        $items = [];
        $checks = [];
        $more = false;
        foreach ($rows as $offset => $row) {
            if ($offset === 25 || count($items) === $limit) {
                $more = true;
                break;
            }
            $id = (int) $row['cID'];
            if ($id <= $after) {
                throw new RuntimeException('Invalid discovery window.');
            }
            $after = $id;
            $page = Page::getByID($id, 'ACTIVE');
            if (!$page || $page->isError() || !$list->checkPermissions($page)) {
                continue;
            }
            $path = ExportReader::canonicalPath($page->getCollectionPath(), $id, (int) $site->getSiteHomePageID());
            if ($path === null || $path === '/index') {
                continue;
            }
            $export = ($path === '/' ? '/index' : $path) . '.md';
            $profile = app(ArticleSource::class)->exportSettings($export, $settings);
            try {
                $source = DirectReader::read($profile, true, reader: $reader, permissions: $permissions);
                if (!$source || $source['id'] !== $id || (!$live && !app(ExportStore::class)->canList($export))
                    || ($live && empty($settings['html_only']) && EditorialHtml::markdown($source, $settings['autoload']) === '')) {
                    continue;
                }
            } catch (\Throwable) {
                // A failed converter or unavailable file must never yield a public listing.
                continue;
            }
            $item = ['title' => $source['title'], 'url' => $source['url']];
            if (empty($settings['html_only'])) {
                $item['markdown'] = $origin . ($live ? self::route($export) : $export);
            }
            if (strlen(json_encode($item, JSON_THROW_ON_ERROR)) > 64000) {
                continue;
            }
            $items[$id] = $item;
            $checks[$id] = [$profile, $source['fingerprint']];
        }
        $permissions?->verify();
        $permissions = $live ? new PermissionPass() : null;
        // Never rely on the candidate list's request cache for final authorization.
        $reader = $sourceReader->forDiscovery($ids);
        $selection = new SelectionCheck(true);
        foreach ($checks as $id => [$profile, $fingerprint]) {
            try {
                $fresh = DirectReader::read($profile, true, $selection, $reader, $permissions);
                if (!$fresh || $fresh['fingerprint'] !== $fingerprint) {
                    unset($items[$id]);
                }
            } catch (\Throwable) {
                unset($items[$id]);
            }
        }
        foreach ($reader->changedDiscoveryPages($sourceReader->forDiscovery($ids)) as $id) {
            unset($items[$id]);
        }
        if (!DirectReader::current($settings)) {
            throw new RuntimeException('Discovery settings changed.');
        }
        foreach ($selection->changedPages() as $id) {
            unset($items[$id]);
        }
        $permissions?->verify();
        return [$items, $after, $more];
    }
}
