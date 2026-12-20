<?php

declare(strict_types=1);

use Concrete\Core\Database\Connection\Connection;
use Concrete\Package\EditorialMarkdown\Src\ExportQueue;
use Concrete\Package\EditorialMarkdown\Src\Metadata;

defined('C5_EXECUTE') or die('Access Denied.');

$db = app(Connection::class);
$store = new Metadata($db);
$root = getenv('MARKDOWN_TEST_DIR');
if (!$root || $store->dir !== realpath($root) . '/exports/objects'
    || !str_starts_with(app('site')->getDefault()->getSiteCanonicalURL(), 'http://127.0.0.1:')) {
    throw new RuntimeException('Expected disposable export storage.');
}
$path = '/always-public.md';
$row = $store->lookup($path);
$id = (int) $row['page'];
$key = $row['digest'];
$file = $store->dir . '/' . substr($key, 0, 2) . '/' . $key;
if (!$store->verified($id, $path, $row)) {
    throw new RuntimeException('Missing public fixture.');
}
$queue = new ExportQueue($store);
$run = static function (int $page, string $expected) use ($queue): void {
    $queue->changed('page', $page);
    if ($queue->drain(1, false) !== [$page => $expected]) {
        throw new RuntimeException('Unexpected recovery result: ' . $expected);
    }
};
$db->beginTransaction();
try {
    $db->executeStatement('DELETE FROM EditorialMarkdownJobs');
    $db->executeStatement('DELETE FROM EditorialMarkdownSignals');
    file_put_contents($file, 'invalid');
    if ($store->verified($id, $path, $row) !== null) {
        throw new RuntimeException('Corrupt document accepted.');
    }
    $run($id, 'published');
    if (hash_file('sha256', $file) !== $key || !$store->verified($id, $path, $store->lookup($path))) {
        throw new RuntimeException('Worker did not repair the object.');
    }
    // Simulate a deleted owner of the path now assigned to the live fixture.
    $missing = 999999;
    $db->executeStatement('UPDATE EditorialMarkdownExports SET page=? WHERE page=?', [$missing, $id]);
    $run($missing, 'withdrawn');
    $old = $db->fetchAssociative('SELECT * FROM EditorialMarkdownExports WHERE page=?', [$missing]);
    if ($old['ready'] || $old['pathHash'] === $row['pathHash'] || $store->lookup($path)) {
        throw new RuntimeException('Withdrawal kept the active path.');
    }
    $run($id, 'published');
    if ((int) $store->lookup($path)['page'] !== $id) {
        throw new RuntimeException('Replacement did not acquire the path.');
    }
    // Simulate a withdrawal written by an earlier 0.4 development build.
    $db->executeStatement('DELETE FROM EditorialMarkdownExports WHERE page=?', [$id]);
    $db->executeStatement('UPDATE EditorialMarkdownExports SET pathHash=? WHERE page=?', [$row['pathHash'], $missing]);
    $run($id, 'published');
    if (!$store->verified($id, $path, $store->lookup($path))) {
        throw new RuntimeException('Legacy withdrawal blocked replacement.');
    }
} finally {
    $db->rollBack();
}
echo "PASS: corrupt object repaired and withdrawn paths reused.\n";
return 0;
