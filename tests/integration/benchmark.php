<?php

declare(strict_types=1);

use Concrete\Core\Block\BlockType\BlockType;
use Concrete\Core\Database\Connection\Connection;
use Concrete\Core\Page\Page;
use Concrete\Core\Page\Template;
use Concrete\Core\Page\Type\Type;
use Concrete\Core\User\User;
use Concrete\Package\EditorialMarkdown\Src\ArticleSource;
use Concrete\Package\EditorialMarkdown\Src\ExportStore;
use Concrete\Package\EditorialMarkdown\Src\IndexRevision;

defined('C5_EXECUTE') or die('Access Denied.');

$origin = getenv('EDITORIAL_MARKDOWN_WARM_ORIGIN');
$db = app(Connection::class);
if (PHP_SAPI !== 'cli' || !getenv('MARKDOWN_TEST_DIR') || !$origin || !str_starts_with($origin, 'http://127.0.0.1:')
    || rtrim(app('site')->getDefault()->getSiteCanonicalURL(), '/') !== $origin
    || $db->fetchOne('SELECT DATABASE()') !== 'markdown_ci' || app(User::class)->isRegistered()) {
    throw new RuntimeException('Run only in the disposable integration database.');
}

if ($args[0] === 'capacity') {
    $settings = ['index_snapshot' => true] + app(ArticleSource::class)->settings();
    $revision = app(IndexRevision::class);
    $db->executeStatement('CREATE TABLE SnapshotCapacity (id INT PRIMARY KEY) ENGINE=InnoDB');
    try {
        $db->executeStatement('INSERT INTO SnapshotCapacity SELECT seq FROM seq_1_to_65536');
        if ($revision->read($settings) === null) {
            throw new RuntimeException('An exact-fit table must allow a snapshot.');
        }
        $db->executeStatement('INSERT INTO SnapshotCapacity VALUES (65537)');
        if ($revision->read($settings) !== null) {
            throw new RuntimeException('An oversized table must disable snapshot reuse.');
        }
    } finally {
        $db->executeStatement('DROP TABLE SnapshotCapacity');
    }
    return 0;
}

[$mode, $pages, $rows] = $args;
$pages = (int) $pages;
$rows = (int) $rows;
if ($mode === 'prepare') {
    app()->instance(User::class, User::getByUserID(USER_SUPER_ID));
    $home = Page::getByID(app('site')->getDefault()->getSiteHomePageID());
    for ($i = 3; $i <= $pages; ++$i) {
        $handle = 'sample-' . $i;
        if (!Page::getByPath('/' . $handle)->isError()) {
            continue;
        }
        $page = $home->add(Type::getByHandle('page'), ['cName' => $handle, 'cHandle' => $handle], Template::getByHandle('full'));
        $page->addBlock(BlockType::getByHandle('content'), 'Main', ['content' => "<p>Public sample $i.</p>"]);
        $page->getVersionObject()->approve();
    }
    $db->executeStatement('CREATE TABLE IF NOT EXISTS BenchmarkPayload (id INT PRIMARY KEY, payload VARBINARY(512)) ENGINE=InnoDB');
    $db->executeStatement('TRUNCATE TABLE BenchmarkPayload');
    if ($rows > 0) {
        $db->executeStatement("INSERT INTO BenchmarkPayload SELECT seq, REPEAT('x', 512) FROM seq_1_to_65537 WHERE seq <= ?", [$rows]);
    }
    return 0;
}

app('config')->set('editorial_markdown_index.enabled', $mode !== 'live');
$settings = app(ArticleSource::class)->settings();
if (!empty($settings['index_snapshot'])) {
    throw new RuntimeException('Unexpected snapshot mode.');
}
$stats = static fn() => $db->fetchAllKeyValue("SHOW SESSION STATUS WHERE Variable_name IN ('Rows_read','Questions','Created_tmp_disk_tables')");
$before = $stats();
memory_reset_peak_usage();
$baseline = memory_get_usage();
$start = hrtime(true);
$result = $mode === 'revision' ? app(IndexRevision::class)->read($settings) : app(ExportStore::class)->read('/llms.txt');
$ms = (hrtime(true) - $start) / 1e6;
$peak = memory_get_peak_usage() - $baseline;
$after = $stats();
if ($mode !== 'revision' && substr_count((string) $result, '.md>') !== $pages) {
    throw new RuntimeException('Unexpected index contents.');
}
echo json_encode([
    'mode' => $mode, 'pages' => $pages, 'rows' => $rows, 'ms' => $ms, 'peak' => $peak,
    'queries' => $after['Questions'] - $before['Questions'] - 1,
    'reads' => $after['Rows_read'] - $before['Rows_read'],
    'disk_tmp' => $after['Created_tmp_disk_tables'] - $before['Created_tmp_disk_tables'],
    'digest' => $result === null ? null : hash('sha256', $result),
], JSON_THROW_ON_ERROR), PHP_EOL;
return 0;
