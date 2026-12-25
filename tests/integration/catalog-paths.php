<?php

declare(strict_types=1);

use Concrete\Core\Database\Connection\Connection;
use Concrete\Package\EditorialMarkdown\Src\ArticleSource;

defined('C5_EXECUTE') or die('Access Denied.');

$db = app(Connection::class);
if (PHP_SAPI !== 'cli' || !getenv('MARKDOWN_TEST_DIR')
    || !str_starts_with((string) getenv('EDITORIAL_MARKDOWN_WARM_ORIGIN'), 'http://127.0.0.1:')
    || $db->fetchOne('SELECT DATABASE()') !== 'markdown_ci') {
    throw new RuntimeException('Expected an isolated fixture.');
}
$paths = $db->fetchAllKeyValue("SELECT cID, cPath FROM PagePaths WHERE ppIsCanonical = 1 AND cPath IN ('/catalog-fixture','/second','/about','/partners') ORDER BY cID LIMIT 2");
if (count($paths) !== 2) {
    throw new RuntimeException('Expected two fixture paths.');
}
[$first, $second] = array_keys($paths);
$ids = [$first];
$source = app(ArticleSource::class);
$window = $source->forScan($ids);
$window->assertScanPathsCurrent($ids);
foreach ([$first => '/renamed-fixture', $second => $paths[$first] . '.md'] as $id => $path) {
    $db->beginTransaction();
    try {
        $db->executeStatement('UPDATE PagePaths SET cPath = ? WHERE cID = ? AND ppIsCanonical = 1', [$path, $id]);
        try {
            $window->assertScanPathsCurrent($ids);
            throw new RuntimeException('A stale path window was accepted.');
        } catch (RuntimeException $error) {
            if ($error->getMessage() !== 'Catalog paths changed during verification.') {
                throw $error;
            }
        }
    } finally {
        $db->rollBack();
    }
    $window->assertScanPathsCurrent($ids);
}

touch(getenv('MARKDOWN_TEST_DIR') . '/catalog-paths.ok');
return 0;
