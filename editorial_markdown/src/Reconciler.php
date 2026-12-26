<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

use RuntimeException;
use Throwable;
use Concrete\Core\Page\Page;
use Concrete\Core\Page\PageList;

defined('C5_EXECUTE') or die('Access Denied.');

// Run from a fresh guest process. Commit each bounded window before moving on.
final class Reconciler
{
    public static function scan(Metadata $store, int $deadline): array
    {
        $store = $store->forScan();
        $db = $store->db;
        $site = $store->site;
        $state = $db->fetchAssociative('SELECT afterID,revision FROM EditorialMarkdownScan WHERE site=?', [$site]);
        if (!$state) {
            throw new RuntimeException('Missing reconciliation checkpoint');
        }
        // Merge two ordered keysets. Missing exports and removed pages both need attention.
        $after = (int) $state['afterID'];
        $list = new PageList();
        $list->filterBySite(app('site')->getDefault());
        $ids = $list->deliverQueryObject()->select('p.cID')->andWhere('p.cID > :boundary')
            ->setParameter('boundary', $after)->orderBy('p.cID', 'ASC')->setMaxResults(51)
            ->execute()->fetchFirstColumn();
        $known = $db->fetchAllAssociative('SELECT * FROM EditorialMarkdownExports
            WHERE site=? AND page>? ORDER BY page LIMIT 51', [$site, $after]);
        $rows = array_column($known, null, 'page') + array_fill_keys($ids, null);
        ksort($rows, SORT_NUMERIC);
        $dirty = [];
        $last = $after;
        $count = 0;
        foreach ($rows as $id => $row) {
            if ($count === 50 || hrtime(true) >= $deadline) {
                break;
            }
            ++$count;
            $last = (int) $id;
            try {
                $page = Page::getByID($last, 'ACTIVE');
                $path = $page && !$page->isError()
                    ? ExportReader::canonicalPath($page->getCollectionPath(), $last, (int) app('site')->getDefault()->getSiteHomePageID())
                    : null;
                $md = $path === '/' ? '/index.md' : $path . '.md';
                if ($row && $row['ready']) {
                    $changed = $path === null || $store->verified($last, $md, $row, requireCurrent: true) === null;
                } else {
                    $data = $path === null ? null : $store->current($md);
                    $changed = $data && (int) $data['id'] === $last;
                }
            } catch (Throwable) {
                // A failed check must not stall later IDs. The job retries under live policy.
                $changed = true;
            }
            if ($changed) {
                $dirty[] = $last;
            }
        }
        $next = $count < count($rows) ? $last : 0;
        $db->transactional(static function () use ($db, $site, $dirty, $state, $next) {
            if (1 !== $db->executeStatement(
                'UPDATE EditorialMarkdownScan SET afterID=?,revision=revision+1 WHERE site=? AND revision=?',
                [$next, $site, $state['revision']],
            )) {
                throw new RuntimeException('Another scanner advanced the checkpoint');
            }
            foreach ($dirty as $id) {
                // Preserve pending events, active leases, retry delays and exhausted attempts.
                $db->executeStatement('INSERT INTO EditorialMarkdownJobs(site,page) VALUES (?,?) ON DUPLICATE KEY UPDATE page=VALUES(page)', [$site, $id]);
            }
        });
        return [$count, $next, $dirty];
    }
}
