<?php

declare(strict_types=1);

use Concrete\Core\Area\Area;
use Concrete\Core\Database\Connection\Connection;
use Concrete\Core\Page\Page;
use Concrete\Package\EditorialMarkdown\Src\GuestVerifier;
use Concrete\Package\EditorialMarkdown\Src\CatalogPlacements;

defined('C5_EXECUTE') or die('Access Denied.');

$db = app(Connection::class);
if (PHP_SAPI !== 'cli' || !getenv('MARKDOWN_TEST_DIR')
    || !str_starts_with((string) getenv('EDITORIAL_MARKDOWN_WARM_ORIGIN'), 'http://127.0.0.1:')
    || $db->fetchOne('SELECT DATABASE()') !== 'markdown_ci' || GuestVerifier::backend() !== 'fpm') {
    throw new RuntimeException('Expected an isolated FPM fixture.');
}
$page = Page::getByPath('/catalog-fixture', 'ACTIVE');
$id = (int) $page->getCollectionID();
$version = (int) $page->getVersionID();
$rows = [$id => ['page' => $id, 'versionID' => $version]];
$area = Area::get($page, 'Main');
$window = new CatalogPlacements($rows);
$blocks = $window->blocks($page, $area);
if (!$blocks || count($blocks) !== 1 || $blocks[0]->getBlockID() !== $area->getAreaBlocksArray($page)[0]->getBlockID()) {
    throw new RuntimeException('Unexpected fixture placement.');
}
$key = ['cID' => $id, 'cvID' => $version, 'bID' => $blocks[0]->getBlockID(), 'arHandle' => 'Main'];
foreach ([['cbOverrideAreaPermissions' => 1], ['cbIncludeAll' => 1], ['isOriginal' => 0], []] as $change) {
    $db->beginTransaction();
    try {
        if ($change) {
            $db->update('CollectionVersionBlocks', $change, $key);
        } else {
            $db->insert('CollectionVersionBlocks', ['arHandle' => 'Other'] + $key);
        }
        if ((new CatalogPlacements($rows))->blocks($page, $area) !== null) {
            throw new RuntimeException('Expected native block enumeration.');
        }
        try {
            $window->assertCurrent();
            throw new RuntimeException('Accepted a changed placement.');
        } catch (RuntimeException $error) {
            if ($error->getMessage() !== 'Catalog block placements changed during verification.') {
                throw $error;
            }
        }
    } finally {
        $db->rollBack();
    }
    $window->assertCurrent();
}

$page = Page::getByPath('/catalog-multiple', 'ACTIVE');
$id = (int) $page->getCollectionID();
$version = (int) $page->getVersionID();
$rows = [$id => ['page' => $id, 'versionID' => $version]];
$area = Area::get($page, 'Main');
$window = new CatalogPlacements($rows);
$blocks = $window->blocks($page, $area);
$native = $area->getAreaBlocksArray($page);
if (count($blocks ?? []) !== 7 || count($native) !== 7) {
    throw new RuntimeException('Expected seven grouped placements.');
}
$count = 0;
foreach ($blocks as $i => $block) {
    if ($block->getBlockID() != $native[$i]->getBlockID()
        || $block->getPermissionObjectIdentifier() !== $native[$i]->getPermissionObjectIdentifier()) {
        throw new RuntimeException('Placement order or permission identity changed.');
    }
    if ($block->getBlockTypeHandle() !== $native[$i]->getBlockTypeHandle()
        || $block->getBlockDisplayOrder() !== $native[$i]->getBlockDisplayOrder()
        || $block->getBlockFilename() !== $native[$i]->getBlockFilename()
        || $block->overrideAreaPermissions() !== $native[$i]->overrideAreaPermissions()
        || $block->getBlockCollectionObject() !== $page || $block->getBlockAreaObject() !== $area) {
        throw new RuntimeException('Unexpected grouped block metadata.');
    }
    if ($block->getBlockTypeHandle() !== 'content' && ($block === $native[$i]
        || $block->instance::class !== $native[$i]->instance::class || $block->instance->getBlockObject() !== $block)) {
        throw new RuntimeException('Stock controller was not bound to a separate grouped placement.');
    }
    if ($block->getBlockTypeHandle() === 'content') {
        if ($window->content($block) !== $native[$i]->getController()->content) {
            throw new RuntimeException('Grouped Content differs from native.');
        }
        ++$count;
    }
}
if ($count !== 3) {
    throw new RuntimeException('Expected three grouped bodies.');
}
$key = ['cID' => $id, 'cvID' => $version, 'bID' => $blocks[1]->getBlockID(), 'arHandle' => 'Main'];
foreach ([['cbOverrideAreaPermissions' => 1], ['cbIncludeAll' => 1], ['isOriginal' => 0],
    ['cbDisplayOrder' => $blocks[0]->getBlockDisplayOrder()], []] as $change) {
    $db->beginTransaction();
    try {
        if ($change) {
            $db->update('CollectionVersionBlocks', $change, $key);
            if ((new CatalogPlacements($rows))->blocks($page, $area) !== null) {
                throw new RuntimeException('Unsafe grouped placement.');
            }
        } else {
            $db->update('btContentLocal', ['content' => '<p>Updated</p>'], ['bID' => $key['bID']]);
        }
        try {
            $window->assertCurrent();
            throw new RuntimeException('Missed concurrent edit.');
        } catch (RuntimeException $error) {
            if ($error->getMessage() !== 'Catalog block placements changed during verification.') {
                throw $error;
            }
        }
    } finally {
        $db->rollBack();
    }
    $window->assertCurrent();
}

$db->beginTransaction();
try {
    $db->update('Blocks', ['bFilename' => 'changed_template.php'], ['bID' => $blocks[3]->getBlockID()]);
    try {
        $window->assertCurrent();
        throw new RuntimeException('Missed template change.');
    } catch (RuntimeException $error) {
        if ($error->getMessage() !== 'Catalog block placements changed during verification.') {
            throw $error;
        }
    }
} finally {
    $db->rollBack();
}
$window->assertCurrent();
$custom = new CatalogPlacements($rows);
$customBlocks = $custom->blocks($page, $area, ['content' => null]);
if (!$customBlocks || !$customBlocks[0]->instance || $custom->content($customBlocks[0]) !== null) {
    throw new RuntimeException('Configured converter did not use Core placement.');
}

$html = $blocks[3];
$other = new CatalogPlacements($rows);
if ($html->getBlockTypeHandle() !== 'html' || !$html->instance
    || $window->htmlController($html) !== $html->instance || $other->htmlController($html) !== null) {
    throw new RuntimeException('Unexpected HTML controller scope.');
}
$body = $html->instance->content;
try {
    $html->instance->content = '<p>Changed in memory.</p>';
    $window->htmlController($html);
    throw new RuntimeException('Accepted a modified HTML controller.');
} catch (RuntimeException $error) {
    if ($error->getMessage() !== 'Catalog HTML changed during verification.') {
        throw $error;
    }
} finally {
    $html->instance->content = $body;
}
$read = static fn(): array => GuestVerifier::recheck(['limit' => 25], 0, [$id]);
$initial = $read();
if (array_keys($initial) !== [$id]) {
    throw new RuntimeException('Missing HTML fixture in guest verification.');
}
$key = ['bID' => $html->getBlockID()];
try {
    $db->update('btContentLocal', ['content' => '<p>Changed HTML fixture.</p>'], $key);
    if ($read() !== []) {
        throw new RuntimeException('Guest verifier reused a stale HTML controller.');
    }
    try {
        $window->assertCurrent();
        throw new RuntimeException('Accepted a mid-window HTML edit.');
    } catch (RuntimeException $error) {
        if ($error->getMessage() !== 'Catalog block placements changed during verification.') {
            throw $error;
        }
    }
} finally {
    $db->update('btContentLocal', ['content' => $body], $key);
}
$window->assertCurrent();
if ($read() !== $initial) {
    throw new RuntimeException('HTML fixture failed to recover.');
}

// Area::get caches its original Page. A second lookup can return a cached clone.
// Mixed instances must fall back to Core even when their collection IDs match.
if ((new CatalogPlacements($rows))->blocks(clone $page, $area) !== null) {
    throw new RuntimeException('Accepted a placement bound to another page instance.');
}
foreach ([
    ['faq', 'btFaqEntries', 'description', '<p>Changed answer.</p>'],
    ['youtube', 'btYouTube', 'videoURL', 'https://www.youtube.com/watch?v=Example0002'],
    ['testimonial', 'btTestimonial', 'paragraph', 'Changed quote.'],
] as [$type, $table, $field, $replacement]) {
    // All three stock blocks belong to the same approved page and Main area.
    $window = new CatalogPlacements($rows);
    $placements = $window->blocks($page, $area);
    if ($placements === null) {
        throw new RuntimeException("Unexpected native fallback for $type.");
    }
    $matches = array_filter($placements, static fn($b) => $b->getBlockTypeHandle() === $type);
    if (count($matches) !== 1) {
        throw new RuntimeException("Expected one $type placement.");
    }
    $block = reset($matches);
    if ((new CatalogPlacements($rows))->coreController($block) !== null) {
        throw new RuntimeException("Shared $type controller between windows.");
    }
    $controller = $window->coreController($block);
    if (!$controller || $controller->getBlockObject() !== $block) {
        throw new RuntimeException('Missing scoped core controller.');
    }
    if ($type === 'youtube') {
        $sets = $block->instance->getSets();
        $controller->view();
        if ($controller === $block->instance || $sets !== $block->instance->getSets()
            || $controller->get('videoID') !== 'Example0001') {
            throw new RuntimeException('YouTube view state was not isolated.');
        }
    }
    $window->assertCurrent();
    $read = static fn(): array => GuestVerifier::recheck(['limit' => 25], 0, [$id]);
    $initial = $read();
    $key = ['bID' => $block->getBlockID()];
    $original = $db->fetchFirstColumn("SELECT $field FROM $table WHERE bID = ?", array_values($key));
    if (array_keys($initial) !== [$id] || count($original) !== 1 || $original[0] === $replacement) {
        throw new RuntimeException('Unexpected core block fixture.');
    }
    try {
        $db->update($table, [$field => $replacement], $key);
        if ($read() !== []) {
            throw new RuntimeException('Stale core block accepted.');
        }
        if ($type !== 'faq') {
            try {
                $window->assertCurrent();
                throw new RuntimeException('Missed core record edit.');
            } catch (RuntimeException $error) {
                if ($error->getMessage() !== 'Catalog block record changed during verification.') {
                    throw $error;
                }
            }
        }
    } finally {
        $db->update($table, [$field => $original[0]], $key);
    }
    $window->assertCurrent();
    if ($read() !== $initial) {
        throw new RuntimeException('Core block recovery failed.');
    }
}

touch(getenv('MARKDOWN_TEST_DIR') . '/catalog-placements.ok');
return 0;
