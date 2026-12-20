<?php

declare(strict_types=1);

use Concrete\Package\EditorialMarkdown\Src\ArticleSource;
use Concrete\Package\EditorialMarkdown\Src\PageAttributeConverter;
use Concrete\Package\EditorialMarkdown\Src\PageListConverter;

defined('C5_EXECUTE') or die('Access Denied.');

$origin = 'https://dev.example.org';
$dependencies = '/private/editorial-markdown/dependencies';
$settings = [
    'enabled' => true,
    'incremental' => false, // Optional private queue experiment on an isolated site.
    'use_sitemap' => true,
    'index_path' => '/llms.txt',
    'areas' => ['Main'],
    'area_profiles' => [
        // Add site-specific paths and page types with their editorial areas in display order.
    ],
    'ignored_blocks' => ['page_title', 'form'],
    'block_converters' => [
        'page_list' => PageListConverter::class,
        'page_attribute_display' => PageAttributeConverter::class,
    ],
    'attribute_profiles' => [
        'rpv_pageDescription' => 'summary',
        'rpv_pageDatePublic' => 'date',
    ],
    'store' => '/private/editorial-markdown/exports',
    'autoload' => $dependencies . '/vendor/autoload.php',
    'dependency_lock' => $dependencies . '/composer.lock',
];

if (PHP_SAPI !== 'cli' || rtrim(app('site')->getDefault()->getSiteCanonicalURL(), '/') !== rtrim($origin, '/')) {
    throw new RuntimeException('Run this configuration only on the intended Concrete site.');
}
if (!is_dir($settings['store']) || !is_readable($settings['autoload']) || !is_readable($settings['dependency_lock'])) {
    throw new RuntimeException('Create the private store and install the locked converter first.');
}
$source = app(ArticleSource::class);
$source->checkCollision($settings['index_path'], $origin);
$source->inventory($settings);
app('config/database')->save('editorial_markdown::pilot', $settings);
echo "Editorial Markdown settings saved.\n";

return 0;
