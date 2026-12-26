<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

use InvalidArgumentException;
use PDO;
use RuntimeException;
use Concrete\Core\Database\Connection\Connection;
use Concrete\Core\User\User;

defined('C5_EXECUTE') or die('Access Denied.');

class ExportReader
{
    public readonly int $site;
    public readonly string $dir;
    protected ArticleSource $source;
    protected array $settings;

    public function __construct(public readonly Connection $db)
    {
        $site = app('site')->getDefault();
        if (app(User::class)->isRegistered()) {
            throw new RuntimeException('Expected a guest reader.');
        }
        $this->site = (int) $site->getSiteID();
        $this->source = app(ArticleSource::class);
        $this->settings = $this->source->settings();
        if (empty($this->settings['enabled']) || empty($this->settings['store'])) {
            throw new RuntimeException('Configure the private Markdown export first.');
        }
        $this->dir = app(ExportStore::class)->directory($this->settings) . '/objects';
        if (is_link($this->dir)) {
            throw new RuntimeException('Invalid object directory.');
        }
    }

    public function forScan(
        array $ids = [],
        ?SelectionCheck $attributes = null,
        ?CatalogPlacements $placements = null,
    ): static {
        $scan = clone $this;
        $scan->source = $this->source->forScan($ids, $attributes, $placements);
        return $scan;
    }

    public function assertScanPathsCurrent(array $ids): void
    {
        $this->source->assertScanPathsCurrent($ids);
    }

    // Concrete can return a null collection path for a valid site root.
    public static function canonicalPath(?string $path, int $id, int $home): ?string
    {
        if ($path === null || $path === '' || $path === '/') {
            return $id === $home ? '/' : null;
        }
        return $path;
    }

    // HTML discovery only needs a local availability check. Never expose the body here.
    public function available(string $path): bool
    {
        if (!empty($this->settings['html_only'])) {
            return false;
        }
        $row = $this->lookup($path);
        return $row && $this->verified((int) $row['page'], $path, $row) !== null && $this->lookup($path) === $row;
    }

    public function read(string $path): ?string
    {
        return $this->validated($path, false);
    }

    public function canList(string $path): bool
    {
        return $this->validated($path, true) !== null;
    }

    private function validated(string $path, bool $listing): ?string
    {
        if (!$listing && !empty($this->settings['html_only'])) {
            return null;
        }
        $row = $this->lookup($path);
        if (!$row) {
            return null;
        }
        $body = $this->verified((int) $row['page'], $path, $row);
        if ($body === null || GuestVerifier::recheck(['document' => $path], 0, [(int) $row['page']]) !== GuestVerifier::identity($row)) {
            return null;
        }
        // Reject a concurrent withdrawal, replacement or change of path.
        return $this->lookup($path) === $row ? $body : null;
    }

    public function current(string $path, ?array $published = null): ?array
    {
        $selection = $this->source->exportSettings($path, $this->settings);
        try {
            return $selection ? $this->source->read($selection, published: $published) : null;
        } catch (EditorialFileUnavailable) {
            // Withdraw the whole page until every referenced file is public again.
            return null;
        }
    }

    public function window(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        if (count($ids) > 50) {
            throw new InvalidArgumentException('Window size exceeded');
        }
        return array_column($this->db->executeQuery(
            'SELECT * FROM EditorialMarkdownExports WHERE site=? AND page IN (?) AND ready=1',
            [$this->site, $ids],
            [PDO::PARAM_INT, Connection::PARAM_INT_ARRAY],
        )->fetchAllAssociative(), null, "page");
    }

    public function lookup(string $path): ?array
    {
        return $this->db->fetchAssociative(
            'SELECT * FROM EditorialMarkdownExports WHERE site=? AND pathHash=? AND ready=1',
            [$this->site, hash('sha256', $path)],
        ) ?: null;
    }

    public function verified(int $id, string $path, array $row, bool $requireCurrent = false): ?string
    {
        if ((int) $row["page"] !== $id || (int) $row['site'] !== $this->site || !(int) $row['ready'] || hash('sha256', $path) !== $row['pathHash']) {
            return null;
        }
        // Reconciliation must still replace every previous-generation fingerprint.
        $data = $this->current($path, $requireCurrent ? null : $row);
        if (!$data || (int) $data['id'] !== $id || (int) $data['version'] !== (int) $row['versionID']
            || ($requireCurrent && $row['fingerprint'] !== $data['fingerprint']) || !preg_match('/^[a-f0-9]{64}$/D', $row['digest'])) {
            return null;
        }
        $key = $row['digest'];
        $file = $this->dir . '/' . substr($key, 0, 2) . '/' . $key;
        $body = !is_link(dirname($file)) && !is_link($file) && is_file($file) ? file_get_contents($file) : false;
        return is_string($body) && hash('sha256', $body) === $key ? $body : null;
    }
}
