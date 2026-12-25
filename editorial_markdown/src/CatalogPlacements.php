<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

use Concrete\Core\Area\Area;
use Concrete\Core\Block\Block;
use Concrete\Core\Database\Connection\Connection;
use Concrete\Core\Page\Page;
use RuntimeException;

defined('C5_EXECUTE') or die('Access Denied.');

// A single original placement has no ordering ambiguity. All other pages use Core enumeration.
final class CatalogPlacements
{
    private array $records = [];
    private array $rows;
    private array $used = [];

    public function __construct(array $records)
    {
        if (count($records) > 50) {
            throw new \InvalidArgumentException('Catalog window exceeded.');
        }
        $this->records = array_column($records, null, 'page');
        $this->rows = $this->load($this->records);
    }

    private function load(array $records): array
    {
        if (!$records) {
            return [];
        }
        $pairs = [];
        $params = [];
        foreach ($records as $record) {
            $pairs[] = '(?, ?)';
            $params[] = (int) $record['page'];
            $params[] = (int) $record['versionID'];
        }
        // Count all applicable placements, including those shared across versions, before filtering.
        $rows = app(Connection::class)->fetchAllAssociative(
            "SELECT v.cID, MAX(v.cvID) AS cvID, MAX(v.bID) AS bID, MAX(v.arHandle) AS arHandle,
                    MAX(t.btHandle) AS btHandle
             FROM CollectionVersionBlocks v
             LEFT JOIN Blocks b ON b.bID = v.bID
             LEFT JOIN BlockTypes t ON t.btID = b.btID
             WHERE v.cID IN (?) AND (v.cbIncludeAll = 1 OR (v.cID, v.cvID) IN (" . implode(', ', $pairs) . "))
             GROUP BY v.cID
             HAVING COUNT(*) = 1 AND MAX(v.cbIncludeAll) = 0 AND MAX(v.isOriginal) = 1
                AND MAX(v.cbOverrideAreaPermissions) = 0 AND MAX(t.btHandle) IN ('content', 'image')",
            [array_keys($records), ...$params],
            [Connection::PARAM_INT_ARRAY],
        );
        return array_column($rows, null, 'cID');
    }

    public function blocks(Page $page, Area $area): ?array
    {
        $id = (int) $page->getCollectionID();
        $row = $this->rows[$id] ?? null;
        if (!$row || $page::class !== Page::class || $area::class !== Area::class
            || $area->getAreaCollectionObject() !== $page || $area->overrideCollectionPermissions()
            || $row['arHandle'] !== $area->getAreaHandle() || (int) $row['cvID'] !== (int) $page->getVersionID()) {
            return null;
        }
        $block = Block::getByID((int) $row['bID'], $page, $area);
        if (!$block || $block->getBlockCollectionObject() !== $page
            || $block->getBlockTypeHandle() !== $row['btHandle']) {
            throw new RuntimeException('Catalog block placement unavailable.');
        }
        $controller = $block->instance ?? null;
        if (!is_object($controller) || $controller::class !== match ($row['btHandle']) {
            'content' => \Concrete\Block\Content\Controller::class,
            'image' => \Concrete\Block\Image\Controller::class,
            default => null,
        }) {
            return null;
        }
        $current = Page::getCurrentPage();
        if ($current && $current->getCollectionID() != $id) {
            $block->setBlockActionCollectionID($id);
        }
        $this->used[$id] = $this->records[$id];
        return [$block];
    }

    public function assertCurrent(): void
    {
        $current = $this->load($this->used);
        foreach ($this->used as $id => $record) {
            if (($current[$id] ?? null) !== $this->rows[$id]) {
                throw new RuntimeException('Catalog block placements changed during verification.');
            }
        }
    }
}
