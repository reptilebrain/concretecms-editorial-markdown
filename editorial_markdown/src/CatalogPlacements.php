<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

use Concrete\Block\Content\Controller as ContentController;
use Concrete\Block\Html\Controller as HtmlController;
use Concrete\Core\Area\Area;
use Concrete\Core\Block\Block;
use Concrete\Core\Block\BlockType\BlockType;
use Concrete\Core\Database\Connection\Connection;
use Concrete\Core\Page\Page;
use RuntimeException;

defined('C5_EXECUTE') or die('Access Denied.');

// One verification window only. No block or permission state is shared between passes.
final class CatalogPlacements
{
    private array $records = [];
    private array $rows;
    private \WeakMap $bodies;
    private array $used = [];
    private \WeakMap $controllers;
    private array $expected = [];

    private const STOCK = [
        'faq' => \Concrete\Block\Faq\Controller::class,
        'youtube' => \Concrete\Block\Youtube\Controller::class,
        'testimonial' => \Concrete\Block\Testimonial\Controller::class,
    ];

    private const PLACEMENT_CONTROLLERS = self::STOCK + [
        'content' => ContentController::class,
        'html' => HtmlController::class,
        'horizontal_rule' => \Concrete\Block\HorizontalRule\Controller::class,
        'image' => \Concrete\Block\Image\Controller::class,
    ];

    private const FIELDS = [
        'youtube' => ['title', 'videoURL'],
        'testimonial' => ['name', 'position', 'company', 'companyURL', 'paragraph', 'fID', 'awardImageID'],
    ];

    public function __construct(array $records)
    {
        if (count($records) > 50) {
            throw new \InvalidArgumentException('Catalog window exceeded.');
        }
        $this->bodies = new \WeakMap();
        $this->controllers = new \WeakMap();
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
        // Include every placement before filtering. Bound both the row count and body bytes.
        $rows = app(Connection::class)->fetchAllAssociative(
            "SELECT v.cID, v.cvID, v.bID, v.arHandle, v.cbDisplayOrder, v.cbIncludeAll,
                    v.isOriginal, v.cbOverrideAreaPermissions, v.cbRelationID,
                    v.cbOverrideBlockTypeCacheSettings, v.cbOverrideBlockTypeContainerSettings,
                    v.cbEnableBlockContainer, b.btID, b.bName, b.bIsActive, b.uID,
                    b.bDateAdded, b.bDateModified, b.bFilename, t.btHandle, t.pkgID,
                    CASE WHEN OCTET_LENGTH(c.content) <= 8192 THEN c.content END AS body
             FROM CollectionVersionBlocks v
             LEFT JOIN Blocks b ON b.bID = v.bID
             LEFT JOIN BlockTypes t ON t.btID = b.btID
             LEFT JOIN btContentLocal c ON c.bID = v.bID AND t.btHandle IN ('content', 'html')
             WHERE v.cID IN (?) AND (v.cbIncludeAll = 1 OR (v.cID, v.cvID) IN (" . implode(', ', $pairs) . "))
             ORDER BY v.cID, v.cbDisplayOrder LIMIT 801",
            [array_keys($records), ...$params],
            [Connection::PARAM_INT_ARRAY],
        );
        if (count($rows) > 800) {
            return [];
        }
        $pages = [];
        foreach ($rows as $row) {
            $pages[$row['cID']][] = $row;
        }
        return $pages;
    }

    public function blocks(Page $page, Area $area, array $converters = []): ?array
    {
        $id = (int) $page->getCollectionID();
        $rows = $this->rows[$id] ?? [];
        if (!$rows || $page::class !== Page::class || $area::class !== Area::class
            || $area->getAreaCollectionObject() !== $page || $area->overrideCollectionPermissions()) {
            return null;
        }
        $multiple = count($rows) > 1;
        $previous = null;
        foreach ($rows as $row) {
            if ($row['arHandle'] !== $area->getAreaHandle() || (int) $row['cvID'] !== (int) $page->getVersionID()
                || (int) $row['isOriginal'] !== 1 || (string) $row['cbIncludeAll'] !== '0'
                || (string) $row['cbOverrideAreaPermissions'] !== '0' || !$row['btHandle']
                || $row['cbDisplayOrder'] === null || $previous === (int) $row['cbDisplayOrder']
                || in_array($row['btHandle'], ['core_container', 'core_area_layout'], true)) {
                return null;
            }
            $previous = (int) $row['cbDisplayOrder'];
        }
        $blocks = [];
        $current = Page::getCurrentPage();
        foreach ($rows as $row) {
            $block = $multiple && !array_key_exists($row['btHandle'], $converters)
                ? $this->placedBlock($row, $page, $area)
                : null;
            $block ??= Block::getByID((int) $row['bID'], $page, $area);
            if (!$block || $block->getBlockCollectionObject() !== $page
                || $block->getBlockTypeHandle() !== $row['btHandle']) {
                throw new RuntimeException('Catalog block placement unavailable.');
            }
            if (!$multiple) {
                $controller = $block->instance ?? null;
                if (!is_object($controller) || $controller::class !== match ($row['btHandle']) {
                    'content' => ContentController::class,
                    'image' => \Concrete\Block\Image\Controller::class,
                    default => null,
                }) {
                    return null;
                }
            }
            if ($current && $current->getCollectionID() != $id) {
                $block->setBlockActionCollectionID($id);
            }
            if ($row['btHandle'] === 'html' && !$row['pkgID'] && is_string($row['body'])) {
                $this->bodies[$block] = $row['body'];
            }
            if (!$row['pkgID'] && isset(self::STOCK[$row['btHandle']]) && is_object($block->instance)) {
                $this->controllers[$block] = $block->instance;
            }
            $blocks[] = $block;
        }
        $this->used[$id] = $this->records[$id];
        return $blocks;
    }

    private function placedBlock(array $row, Page $page, Area $area): ?Block
    {
        // Reuse only the placement metadata. Leave cached records and custom loaders to Core.
        $class = self::PLACEMENT_CONTROLLERS[$row['btHandle']] ?? null;
        $content = $class === ContentController::class;
        if (!$class || $row['pkgID'] || $row['bFilename'] || app()->bound($class)
            || ($content ? !is_string($row['body']) : app('config')->get('concrete.cache.blocks'))
            || app('director')->getEventDispatcher()->hasListeners('on_block_load')
            || ltrim((string) BlockType::getByID($row['btID'])?->getBlockTypeClass(), '\\') !== $class) {
            return null;
        }
        $body = $row['body'];
        unset($row['body'], $row['cvID'], $row['cID'], $row['arHandle']);
        $block = new Block();
        $block->setPropertiesFromArray($row);
        $block->setBlockCollectionObject($page);
        $block->setBlockAreaObject($area);
        if ($content) {
            $this->bodies[$block] = $body;
        } else {
            // Same controller construction as Block::getByID, without populating the request cache.
            $block->instance = app($class, ['obj' => $block]);
            if ($block->instance::class !== $class || $block->instance->getBlockObject() !== $block) {
                throw new RuntimeException('Unexpected catalog block controller.');
            }
        }
        return $block;
    }

    // ArticleSource reads this only after the normal area and block access checks.
    public function content(Block $block): ?string
    {
        return $this->bodies[$block] ?? null;
    }

    // Match the native controller against this window's placement and live body.
    // The final placement check also detects edits made after the controller was loaded.
    public function htmlController(Block $block): ?HtmlController
    {
        $instance = $block->instance ?? null;
        if (!isset($this->bodies[$block]) || !is_object($instance) || $instance::class !== HtmlController::class
            || $instance->getBlockObject() !== $block || app()->bound(HtmlController::class)
            || app('director')->getEventDispatcher()->hasListeners('on_block_load')) {
            return null;
        }
        if ($instance->content !== $this->bodies[$block]) {
            throw new RuntimeException('Catalog HTML changed during verification.');
        }
        return $instance;
    }

    // Only the default converter can opt in, after access and template checks.
    public function coreController(Block $block): ?object
    {
        $instance = $this->controllers[$block] ?? null;
        $type = $block->getBlockTypeHandle();
        if (!$instance || $instance !== $block->instance || $instance::class !== (self::STOCK[$type] ?? null)
            || $instance->getBlockObject() !== $block || app()->bound($instance::class)
            || app('director')->getEventDispatcher()->hasListeners('on_block_load')) {
            return null;
        }
        if ($type === 'faq') {
            return $instance;
        }
        $record = $instance->getBlockControllerData();
        if (!$record || (int) $record->bID !== (int) $block->getBlockID()) {
            return null;
        }
        $values = [];
        foreach (self::FIELDS[$type] as $field) {
            $values[$field] = (string) $record->{$field};
        }
        if ($type === 'youtube' && ((string) $instance->videoURL !== $values['videoURL']
            || (string) ($instance->getSets()['title'] ?? '') !== $values['title'])) {
            return null;
        }
        $this->expected[$type][$block->getBlockID()] = $values;
        // YouTube view() writes derived video and playlist IDs to the controller.
        return $type === 'youtube' ? clone $instance : $instance;
    }

    private function checkRecords(): void
    {
        foreach ($this->expected as $type => $expected) {
            $table = $type === 'youtube' ? 'btYouTube' : 'btTestimonial';
            $fields = implode(', ', self::FIELDS[$type]);
            $rows = app(Connection::class)->fetchAllAssociative(
                "SELECT bID, $fields FROM $table WHERE bID IN (?)",
                [array_keys($expected)],
                [Connection::PARAM_INT_ARRAY],
            );
            foreach ($rows as $row) {
                $id = $row['bID'];
                unset($row['bID']);
                if (($expected[$id] ?? null) !== array_map('strval', $row)) {
                    throw new RuntimeException('Catalog block record changed during verification.');
                }
                unset($expected[$id]);
            }
            if ($expected) {
                throw new RuntimeException('Catalog block record missing during verification.');
            }
        }
    }

    public function assertCurrent(): void
    {
        $this->checkRecords();
        $current = $this->load($this->used);
        foreach ($this->used as $id => $record) {
            if (($current[$id] ?? null) !== $this->rows[$id]) {
                throw new RuntimeException('Catalog block placements changed during verification.');
            }
        }
    }
}
