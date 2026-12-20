<?php

declare(strict_types=1);

use Concrete\Core\User\User;
use Concrete\Package\EditorialMarkdown\Src\ArticleSource;
use Concrete\Package\EditorialMarkdown\Src\ExportStore;
use Concrete\Package\EditorialMarkdown\Src\IndexRevision;
use Concrete\Package\EditorialMarkdown\Src\IndexUnavailable;

defined('C5_EXECUTE') or die('Access Denied.');

$origin = getenv('EDITORIAL_MARKDOWN_WARM_ORIGIN');
if (PHP_SAPI !== 'cli' || app(User::class)->isRegistered() || !$origin
    || $origin !== rtrim((string) app('site')->getDefault()->getSiteCanonicalURL(), '/')) {
    throw new RuntimeException('Run the index warmer through the anonymous CLI for the configured site.');
}

$settings = app(ArticleSource::class)->settings();
if (empty($settings['enabled'])) {
    return 0;
}

$store = realpath($settings['store'] ?? '');
$webRoot = realpath(DIR_BASE);
if (!$store || !$webRoot || $store === $webRoot || str_starts_with($store, $webRoot . '/')) {
    throw new RuntimeException('The index warmer needs a private export store.');
}

$generation = @file_get_contents($store . '/active');
if ($generation === false) {
    return 0;
}

$revision = app(IndexRevision::class)->read($settings);
if ($revision === null) {
    return 0;
}

$snapshotPath = $store . '/index-snapshot.json';
$snapshot = json_decode((string) @file_get_contents($snapshotPath), true);
if (($snapshot['generation'] ?? null) === $generation && ($snapshot['revision'] ?? null) === $revision
    && is_array($snapshot['paths'] ?? null)) {
    return 0;
}

try {
    app(ExportStore::class)->read($settings['index_path']);
} catch (IndexUnavailable) {
    return 0;
}
$updated = json_decode((string) @file_get_contents($snapshotPath), true);
if (is_array($updated) && $updated !== $snapshot) {
    echo 'Editorial Markdown index snapshot refreshed.', PHP_EOL;
}
return 0;
