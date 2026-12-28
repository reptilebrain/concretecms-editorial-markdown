<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

use Concrete\Core\Database\Connection\Connection;
use Concrete\Core\Page\Page;
use Concrete\Core\Page\PageList;
use Concrete\Core\Permission\Checker;
use RuntimeException;

defined('C5_EXECUTE') or die('Access Denied.');

final class CatalogScan
{
    public static function verified(array $params, int $after, bool $front = false): array
    {
        [$items, $last, $more] = self::scan($params, $after, front: $front);
        if ($items) {
            // Concrete caches permissions within a request. Validate independently after scanning.
            $fresh = GuestVerifier::recheck($params, $after, array_keys($items));
            foreach ($items as $id => $item) {
                if (($fresh[$id] ?? null) !== $item) {
                    unset($items[$id]);
                }
            }
        }
        return [$items, $last, $more];
    }

    // Candidate IDs are only hints. A live child must still pass both guest scans.
    public static function sections(array $parents): array
    {
        if (!$parents) {
            return [];
        }
        $db = app(Connection::class);
        $site = (int) app('site')->getDefault()->getSiteID();
        $pending = array_fill_keys($parents, 0);
        $found = [];
        $remaining = TreeIndex::CANDIDATES;
        // First try one child per parent. Share the remaining budget among unresolved
        // branches, so one wide folder cannot starve the other branches.
        foreach ([1, 4, TreeIndex::CANDIDATES] as $size) {
            if (!$pending || $remaining < count($pending)) {
                break;
            }
            $limit = min($size, intdiv($remaining, count($pending)));
            $selects = $values = [];
            foreach ($pending as $parent => $after) {
                $selects[] = '(SELECT p.cID, p.cParentID FROM Pages p
                    JOIN EditorialMarkdownExports e ON e.page=p.cID AND e.site=? AND e.ready=1
                    WHERE p.cParentID=? AND p.cID>? AND p.cIsActive=1 AND p.cPointerID=0
                    ORDER BY p.cID LIMIT ' . $limit . ')';
                array_push($values, $site, $parent, $after);
            }
            $sql = count($selects) === 1 ? substr($selects[0], 1, -1) : implode(' UNION ALL ', $selects);
            $rows = $db->fetchAllAssociative($sql, $values);
            if (!$rows) {
                break;
            }
            $remaining -= count($rows);
            $counts = $candidates = [];
            foreach ($rows as $row) {
                $id = (int) $row['cID'];
                $parent = (int) $row['cParentID'];
                $candidates[$id] = $parent;
                $counts[$parent] = ($counts[$parent] ?? 0) + 1;
                $pending[$parent] = max($pending[$parent], $id);
            }
            [$children] = self::verified(['tree' => true, 'trail' => array_keys($candidates),
                'limit' => TreeIndex::CANDIDATES], 0, front: true);
            foreach ($children as $id => $child) {
                if (isset($child['markdown']) && ($candidates[$id] ?? null) === $child['up']) {
                    $found[$child['up']] = true;
                }
            }
            foreach ($pending as $parent => $after) {
                if (isset($found[$parent]) || ($counts[$parent] ?? 0) < $limit) {
                    unset($pending[$parent]);
                }
            }
        }
        return $found;
    }

    public static function scan(array $params, int $after, ?array $selected = null, bool $front = false): array
    {
        $site = app('site')->getDefault();
        $origin = rtrim($site->getSiteCanonicalURL(), '/');
        $terms = isset($params['q']) ? explode(' ', $params['q']) : [];
        $list = new PageList();
        if (isset($params['q'])) {
            $list->filterByFulltextKeywords($params['q']);
        }
        $list->filterBySite($site);
        $list->filterByExcludeSearchIndex(false);
        if (isset($params['type'])) {
            $list->filterByPageTypeHandle($params['type']);
        }
        if (isset($params['parent'])) {
            $parent = Page::getByID($params['parent'], 'ACTIVE');
            if (!$parent || $parent->isError() || !$parent->isActive() || $parent->isSystemPage()
                || $parent->isInTrash() || $parent->getSite()?->getSiteID() !== $site->getSiteID()
                || !$parent->getVersionObject()?->isApprovedNow() || !(new Checker($parent))->canViewPage()) {
                return [[], $after, false];
            }
            $list->filterByParentID($params['parent']);
        }
        $query = $list->deliverQueryObject();
        if (isset($params['trail'])) {
            $query->andWhere('p.cID IN (:trail)')->setParameter('trail', $params['trail'], Connection::PARAM_INT_ARRAY);
        }
        $grouped = $selected === null;
        if ($grouped) {
            // PageList already joins the active version. Use it only to reject stale exports.
            $query->addSelect('cv.cvID AS catalogVersion');
        }
        $query->orderBy('p.cID', 'ASC')->andWhere('p.cID > :boundary');
        if ($selected !== null) {
            $query->andWhere('p.cID IN (:ids)')->setParameter('ids', $selected, Connection::PARAM_INT_ARRAY);
        }
        $store = app(ExportReader::class);
        // The extra row only indicates whether this branch or list continues.
        $frontBudget = (!empty($params['tree']) ? TreeIndex::CANDIDATES : 25) + 1;
        $budget = $selected === null ? ($front ? $frontBudget : 250) : count($selected);
        // The FPM guest must build its own path map. Keep oversized selections on the ordinary reader.
        $guestWindow = !$grouped && PHP_SAPI === 'fpm-fcgi' && $budget <= 50;
        $versions = $guestWindow ? self::eligibleRecentVersions($selected) : [];
        $items = [];
        $fetched = 0;
        $more = false;
        while ($fetched < $budget) {
            $window = $front ? $budget : min(50, $budget - $fetched);
            $rows = $query->setParameter('boundary', $after)->setMaxResults($window)->execute()->fetchAllAssociative();
            $fetched += count($rows);
            $more = count($rows) === $window;
            // Read a single bounded window of candidates. Never consume the lookahead.
            if ($front && $more) {
                array_pop($rows);
            }
            // Reuse paths only within this request, never permission decisions from the first pass.
            $records = $store->window(array_column($rows, "cID"));
            $attributes = ($grouped || $guestWindow) ? SelectionCheck::forWindow($records) : null;
            $placements = ($grouped || $guestWindow) ? new CatalogPlacements($records) : null;
            $reader = ($grouped || $guestWindow)
                ? $store->forScan(array_keys($records), $attributes, $placements)
                : $store;
            $stop = false;
            foreach ($rows as $row) {
                if ($front && count($items) === $params['limit']) {
                    $more = true;
                    $stop = true;
                    break;
                }
                $id = (int) $row['cID'];
                if ($id <= $after) {
                    throw new RuntimeException('Non-monotone page traversal.');
                }
                $after = $id;
                if (!isset($records[$id])) {
                    // A missing export is not proof of public access. Never fall
                    // back here when a ready document fails verification below.
                    if (!empty($params['tree']) && ($node = self::navigationNode($list, $row, (int) $site->getSiteHomePageID(), $grouped))) {
                        $items[$id] = $node;
                    }
                    continue;
                }
                // Keep PageList's RECENT permission context for drafts and scheduled versions.
                $version = (int) $records[$id]['versionID'];
                if ($grouped && (int) $row['catalogVersion'] !== $version) {
                    continue;
                }
                if ($grouped || (isset($versions[$id]) && (int) $versions[$id] === $version)) {
                    // Load ACTIVE directly so live source verification can reuse Concrete's request cache.
                    $page = Page::getByID($id, 'ACTIVE');
                    if (!$page || $page->isError() || (!$grouped && (int) $page->getVersionID() !== $version)
                        || !$list->checkPermissions($page)) {
                        continue;
                    }
                } else {
                    $page = $list->getResult($row);
                }
                if (!$page
                    || (!$attributes?->missing($page, 'exclude_search_index') && $page->getAttribute('exclude_search_index'))) {
                    continue;
                }
                // Reject body-only hits after PageList permission checks. All matches still need live verification.
                $title = $page->getCollectionName();
                foreach ($terms as $term) {
                    if (mb_stripos($title, $term) === false) {
                        continue 2;
                    }
                }
                $path = ExportReader::canonicalPath($page->getCollectionPath(), $id, (int) $site->getSiteHomePageID());
                if ($path === null || ($front && $path === '/index')) {
                    continue;
                }
                $md = $path === '/' ? '/index.md' : $path . '.md';
                $body = $reader->verified($id, $md, $records[$id]);
                if ($body === null) {
                    continue;
                }
                $item = ['title' => $title, 'url' => $origin . $path, 'markdown' => $origin . $md];
                if (strlen(json_encode($item, JSON_THROW_ON_ERROR)) > 64000) {
                    continue;
                }
                if (!empty($params['tree'])) {
                    $item['up'] = (int) $page->getCollectionParentID();
                    if (isset($params['parent'])) {
                        $item['description'] = TreeIndex::description((string) $page->getCollectionDescription());
                    }
                }
                $items[$id] = $item;
                if (count($items) > $params['limit']) {
                    $more = true;
                    $stop = true;
                    break;
                }
            }
            $placements?->assertCurrent();
            if ($attributes?->changedPages()) {
                throw new RuntimeException('Catalog attributes changed during verification.');
            }
            if ($stop || !$more) {
                break;
            }
        }
        if ($guestWindow && $items) {
            $reader->assertScanPathsCurrent(array_keys($records));
            if ($versions !== self::eligibleRecentVersions($selected)) {
                throw new RuntimeException('Catalog versions changed during verification.');
            }
        }

        return [$items, $after, $more];
    }

    private static function navigationNode(PageList $list, array $row, int $home, bool $grouped): ?array
    {
        $page = $list->getResult($row);
        if (!$page || $page->isError() || !$list->checkPermissions($page)) {
            return null;
        }
        $id = (int) $row['cID'];
        $path = ExportReader::canonicalPath($page->getCollectionPath(), $id, $home);
        if ($path === null || $path === '/index') {
            return null;
        }
        $node = app(ArticleSource::class)->navigationNode($path);
        if (!$node || $node['id'] !== $id || $node['version'] !== (int) $page->getVersionID()
            || ($grouped && $node['version'] !== (int) $row['catalogVersion'])
            || strlen(json_encode($node, JSON_THROW_ON_ERROR)) > 64000) {
            return null;
        }
        return $node;
    }

    // Match Concrete's RECENT ordering. Only Core decides which version is ACTIVE.
    private static function eligibleRecentVersions(array $ids): array
    {
        $now = app('date')->getOverridableNow();
        return app(Connection::class)->fetchAllKeyValue(
            'SELECT v.cID, v.cvID FROM CollectionVersions v
             INNER JOIN Pages p ON p.cID = v.cID
             WHERE v.cID IN (?) AND p.cIsActive = 1 AND p.cPointerID = 0
               AND v.cvID = (SELECT MAX(r.cvID) FROM CollectionVersions r WHERE r.cID = v.cID)
               AND v.cvIsApproved = 1 AND (v.cvPublishDate IS NULL OR v.cvPublishDate <= ?)
               AND (v.cvPublishEndDate IS NULL OR v.cvPublishEndDate >= ?) ORDER BY v.cID',
            [$ids, $now, $now],
            [Connection::PARAM_INT_ARRAY],
        );
    }
}
