<?php

declare(strict_types=1);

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
    throw new RuntimeException('Missing published fixture.');
}
$version = (int) $db->fetchOne('SELECT MAX(cvID) FROM CollectionVersions WHERE cID = ?', [$id]) + 1;
$key = ['cID' => $id, 'cvID' => $version];
$db->insert('CollectionVersions', $key + ['cvName' => 'Private fixture draft', 'cvIsApproved' => 0]);
try {
    if ($read() !== $initial) {
        throw new RuntimeException('A draft changed the published guest result.');
    }
    $db->update('CollectionVersions', ['cvIsApproved' => 1, 'cvPublishDate' => '2099-01-01 00:00:00'], $key);
    if ($read() !== $initial) {
        throw new RuntimeException('A future version changed the published guest result.');
    }
    $db->update('CollectionVersions', ['cvPublishDate' => app('date')->getOverridableNow()], $key);
    if ($read() !== []) {
        throw new RuntimeException('Accepted a superseded export.');
    }
} finally {
    $db->delete('CollectionVersions', $key);
}
if ($read() !== $initial) {
    throw new RuntimeException('Failed to recover the published fixture.');
}

touch(getenv('MARKDOWN_TEST_DIR') . '/catalog-versions.ok');
return 0;
