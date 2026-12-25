<?php

declare(strict_types=1);

use Concrete\Core\Area\Area;
use Concrete\Core\Database\Connection\Connection;
use Concrete\Core\Page\Page;
use Concrete\Package\EditorialMarkdown\Src\GuestVerifier;

defined('C5_EXECUTE') or die('Access Denied.');

$db = app(Connection::class);
if (PHP_SAPI !== 'cli' || !getenv('MARKDOWN_TEST_DIR')
    || !str_starts_with((string) getenv('EDITORIAL_MARKDOWN_WARM_ORIGIN'), 'http://127.0.0.1:')
    || $db->fetchOne('SELECT DATABASE()') !== 'markdown_ci' || GuestVerifier::backend() !== 'fpm') {
    throw new RuntimeException('Expected an isolated FPM fixture.');
}
$page = Page::getByPath('/catalog-fixture', 'ACTIVE');
$id = (int) $page->getCollectionID();
$read = static fn(): array => GuestVerifier::recheck(['limit' => 25], 0, [$id]);
$initial = $read();
if (array_keys($initial) !== [$id]) {
    throw new RuntimeException('Missing initial guest verification.');
}
$blocks = Area::get($page, 'Main')->getAreaBlocksArray($page);
$block = reset($blocks);
if (!$block || $block->getBlockTypeHandle() !== 'content') {
    throw new RuntimeException('Expected a Content block.');
}
$key = ['bID' => $block->getBlockID()];
$original = $db->fetchOne('SELECT content FROM btContentLocal WHERE bID = ?', array_values($key));
if (!is_string($original) || $original === '') {
    throw new RuntimeException('Missing fixture content.');
}
// Change only the block body, leaving the page version and export unchanged.
try {
    $db->update('btContentLocal', ['content' => '<p>Changed fixture text.</p>'], $key);
    if ($read() !== []) {
        throw new RuntimeException('Accepted a stale block in a subsequent FPM request.');
    }
} finally {
    $db->update('btContentLocal', ['content' => $original], $key);
}
if ($read() !== $initial) {
    throw new RuntimeException('Failed to recover the original block.');
}

touch(getenv('MARKDOWN_TEST_DIR') . '/catalog-blocks.ok');
return 0;
