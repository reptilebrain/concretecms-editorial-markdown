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
if (count($blocks ?? []) !== 3 || count($native) !== 3) {
    throw new RuntimeException('Expected three grouped placements.');
}
$count = 0;
foreach ($blocks as $i => $block) {
    if ($block->getBlockID() != $native[$i]->getBlockID()
        || $block->getPermissionObjectIdentifier() !== $native[$i]->getPermissionObjectIdentifier()) {
        throw new RuntimeException('Placement order or permission identity changed.');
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

touch(getenv('MARKDOWN_TEST_DIR') . '/catalog-placements.ok');
return 0;
