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
        $budget = $selected === null ? ($front ? 26 : 250) : count($selected);
        // The FPM guest must build its own path map. Keep oversized selections on the ordinary reader.
        $guestWindow = !$grouped && PHP_SAPI === 'fpm-fcgi' && $budget <= 50;
        $items = [];
        $fetched = 0;
        $more = false;
        while ($fetched < $budget) {
            $window = min(50, $budget - $fetched);
            $rows = $query->setParameter('boundary', $after)->setMaxResults($window)->execute()->fetchAllAssociative();
            $fetched += count($rows);
            $more = count($rows) === $window;
            // Keep the default route bounded to 25 candidates. Never consume the lookahead.
            if ($front && $more) {
                array_pop($rows);
            }
            // Reuse paths only within this request, never permission decisions from the first pass.
            $records = $store->window(array_column($rows, "cID"));
            $reader = ($grouped || $guestWindow)
                ? $store->forScan(array_keys($records), reuseBlockControllers: $grouped)
                : $store;
            foreach ($rows as $row) {
                if ($front && count($items) === $params['limit']) {
                    $more = true;
                    break 2;
                }
                $id = (int) $row['cID'];
                if ($id <= $after) {
                    throw new RuntimeException('Non-monotone page traversal.');
                }
                $after = $id;
                if (!isset($records[$id])) {
                    continue;
                }
                if ($grouped) {
                    if ((int) $row['catalogVersion'] !== (int) $records[$id]['versionID']) {
                        continue;
                    }
                    // Load ACTIVE directly so live source verification can reuse Concrete's request cache.
                    $page = Page::getByID($id, 'ACTIVE');
                    if (!$page || $page->isError() || !$list->checkPermissions($page)) {
                        continue;
                    }
                } else {
                    $page = $list->getResult($row);
                }
                if (!$page || $page->getAttribute('exclude_search_index')) {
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
                $items[$id] = $item;
                if (count($items) > $params['limit']) {
                    $more = true;
                    break 2;
                }
            }
            if (!$more) {
                break;
            }
        }
        if ($guestWindow && $items) {
            $reader->assertScanPathsCurrent(array_keys($records));
        }

        return [$items, $after, $more];
    }
}
