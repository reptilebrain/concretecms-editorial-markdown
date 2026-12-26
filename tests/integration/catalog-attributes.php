<?php

declare(strict_types=1);

use Concrete\Core\Database\Connection\Connection;
use Concrete\Core\Page\Page;
use Concrete\Package\EditorialMarkdown\Src\GuestVerifier;
use Concrete\Package\EditorialMarkdown\Src\SelectionCheck;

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
$rows = [['page' => $id, 'versionID' => $version]];
$handle = 'exclude_search_index';
$before = SelectionCheck::forWindow($rows);
$other = SelectionCheck::forWindow([['page' => $id, 'versionID' => $version + 1]]);
if (!$before || !$before->missing($page, $handle) || $before->missing($page, 'custom')
    || !$other || $other->missing($page, $handle) || $before->changedPages()) {
    throw new RuntimeException('Unexpected fixture attribute scope.');
}
$db->beginTransaction();
try {
    $page->setAttribute($handle, true);
    $during = SelectionCheck::forWindow($rows);
    if ($before->changedPages() !== [$id] || !$during || $during->missing($page, $handle) || $during->changedPages()) {
        throw new RuntimeException('Failed to detect a newly assigned exclusion.');
    }
    $key = $db->fetchOne(
        'SELECT k.akID FROM AttributeKeys k JOIN CollectionAttributeValues v ON v.akID = k.akID
         WHERE v.cID = ? AND v.cvID = ? AND k.akHandle = ?',
        [$id, $version, $handle],
    );
    $db->update('AttributeKeys', ['akHandle' => strtoupper($handle)], ['akID' => $key]);
    if ($db->fetchOne('SELECT 1 FROM AttributeKeys WHERE akID = ? AND akHandle = ?', [$key, $handle])
        && SelectionCheck::forWindow($rows) !== null) {
        throw new RuntimeException('An ambiguous attribute handle did not fall back to Concrete.');
    }
} finally {
    $db->rollBack();
}
if ($before->changedPages() || $during->changedPages() !== [$id]) {
    throw new RuntimeException('Failed to detect removal of an exclusion.');
}

touch(getenv('MARKDOWN_TEST_DIR') . '/catalog-attributes.ok');
return 0;
