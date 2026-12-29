<?php

declare(strict_types=1);

use Concrete\Core\Block\BlockType\BlockType;
use Concrete\Core\Page\Page;
use Concrete\Core\Page\Template;
use Concrete\Core\Page\Type\Type;

defined('C5_EXECUTE') or die('Access Denied.');

// Included after the CLI, disposable root and loopback checks in fixture.php.
$config = app('config/database');
$home = Page::getByID($site->getSiteHomePageID());
$package = 'editorial_markdown';
$version = $db->fetchOne('SELECT pkgVersion FROM Packages WHERE pkgHandle = ?', [$package]);
$path = $directory . '/tree-state';

if ($action === 'tree-before') {
    if ($version !== '0.6.4') {
        throw new RuntimeException('Unexpected previous package.');
    }
    app('config')->save('concrete.seo.url_rewriting', true);
    app('config')->save('concrete.permissions.model', 'advanced');
    app('config')->save('concrete.cache.pages', false);
    $config->save('editorial_markdown_test::pilot.index_path', '/unrelated.txt');
    $folder = $home->add(Type::getByHandle('page'), [
        'cName' => 'Optics', 'cHandle' => 'optics', 'cDescription' => 'Compare lenses.',
    ], Template::getByHandle('full'));
    $folder->addBlock(BlockType::getByHandle('content'), 'Main', ['content' => '<p>Optics catalogue.</p>']);
    $folder->addBlock(BlockType::getByHandle('html'), 'Main', ['content' => '<p>Static optics guide.</p>']);
    $folder->setAttribute('editorial_markdown_export', 'Include');
    $folder->getVersionObject()->approve();
    $other = $home->add(Type::getByHandle('page'), [
        'cName' => 'Tripods', 'cHandle' => 'tripods',
    ], Template::getByHandle('full'));
    $other->addBlock(BlockType::getByHandle('content'), 'Main', ['content' => '<p>Tripod catalogue.</p>']);
    $other->getVersionObject()->approve();
    $phone = $home->add(Type::getByHandle('page'), [
        'cName' => 'Phone', 'cHandle' => 'phone',
    ], Template::getByHandle('full'));
    $phone->addBlock(BlockType::getByHandle('content'), 'Main', [
        'content' => '<p>Telephone service. <a href="tel:+46 8 123">Call</a></p>',
    ]);
    $phone->getVersionObject()->approve();
    $code = $home->add(Type::getByHandle('page'), [
        'cName' => 'Code sample', 'cHandle' => 'code-sample',
    ], Template::getByHandle('full'));
    $code->addBlock(BlockType::getByHandle('content'), 'Main', [
        'content' => '<p>Text ~pair <code>~&lt;sample&gt;</code></p>',
    ]);
    $code->getVersionObject()->approve();
    $runtime = DIR_BASE . '/packages/editorial_markdown/runtime/vendor';
    $bundled = is_file($runtime . '/autoload.php');
    $config->save('editorial_markdown::pilot', [
        'enabled' => true, 'delivery' => 'stored', 'incremental' => true, 'text_index' => true,
        'index_path' => '/prior-index.txt', 'use_sitemap' => true, 'areas' => ['Main'],
        'store' => $directory . '/tree-store',
        'autoload' => $bundled ? $runtime . '/autoload.php' : $directory . '/tree-dependencies/vendor/autoload.php',
        'dependency_lock' => $bundled ? $runtime . '/composer/installed.php' : $directory . '/tree-dependencies/composer.lock',
        'catalog_key' => bin2hex(random_bytes(32)),
    ]);
    $config->save('editorial_markdown::delivery.incremental', true);
    $config->save('editorial_markdown::delivery.verifier', 'cli');
    $config->save('editorial_markdown::delivery.catalog', false);
    file_put_contents($path, json_encode([$folder->getCollectionID(), $config->get('editorial_markdown::pilot')], JSON_THROW_ON_ERROR));
    return 0;
}

$folder = Page::getByPath('/optics');
if ($action === 'tree-record' || $action === 'tree-refreshed') {
    $row = $db->fetchAssociative('SELECT fingerprint, digest, generation FROM EditorialMarkdownExports WHERE page=? AND ready=1', [
        $folder->getCollectionID(),
    ]);
    if (!$row) {
        throw new RuntimeException('Missing incremental export.');
    }
    if ($action === 'tree-record') {
        file_put_contents($path . '.prior', json_encode($row, JSON_THROW_ON_ERROR));
    } else {
        $prior = json_decode(file_get_contents($path . '.prior'), true, 16, JSON_THROW_ON_ERROR);
        if ($row['fingerprint'] !== $prior['fingerprint'] && $row['digest'] === $prior['digest']
            && (int) $row['generation'] > (int) $prior['generation']) {
            touch($path . '.refreshed');
        }
    }
    return 0;
}
if ($version !== getenv('MARKDOWN_VERSION') || !$folder || $folder->isError()) {
    throw new RuntimeException('Missing current package or branch.');
}
if ($action === 'tree-scheduled' || $action === 'tree-incremental') {
    $config->save('editorial_markdown::delivery.incremental', $action === 'tree-incremental');
    return 0;
}
if ($action === 'tree-after') {
    [$id, $saved] = json_decode(file_get_contents($path), true, 16, JSON_THROW_ON_ERROR);
    if ((int) $id !== (int) $folder->getCollectionID() || (string) $folder->getAttribute('editorial_markdown_export') !== 'Include'
        || $config->get('editorial_markdown::pilot') != $saved || !$config->get('editorial_markdown::delivery.incremental')
        || $config->get('editorial_markdown::delivery.catalog', true) || $config->get('editorial_markdown::delivery.verifier') !== 'cli'
        || $config->get('editorial_markdown::delivery.tree_discovery', false)) {
        throw new RuntimeException('Upgrade changed settings, discovery or page selection.');
    }
    file_put_contents($path . '.ok', 'verified');
    return 0;
}
if ($action === 'tree-seed') {
    $config->save('editorial_markdown::pilot.index_path', '/llms-index.txt');
    $config->save('editorial_markdown::delivery.tree_discovery', true);
    $content = BlockType::getByHandle('content');
    $home->addBlock($content, 'Main', ['content' => '<p>Section introduction.</p>']);
    $home->getVersionObject()->approve();
    for ($i = 1; $i <= 51; ++$i) {
        $child = $folder->add(Type::getByHandle('page'), [
            'cName' => 'Lens ' . $i, 'cHandle' => 'lens-' . $i,
        ], Template::getByHandle('full'));
        $child->addBlock($content, 'Main', ['content' => "<p>Lens manual {$i}.</p>"]);
        if ($i === 51) {
            $child->addBlock(BlockType::getByHandle('html'), 'Main', [
                'content' => '<!-- internal note --><table class="table"><tr><th>Place</th></tr>'
                    . '<tr><td>Sm&aring;land</td></tr></table><p><a target="_blank" href="tel:+46%208%20123">Desk</a></p>',
            ]);
        }
        $child->getVersionObject()->approve();
    }
    return 0;
}
if ($action === 'tree-exclude-window') {
    for ($i = 1; $i <= 50; ++$i) {
        $child = Page::getByPath('/optics/lens-' . $i);
        $child->setAttribute('editorial_markdown_export', 'Exclude');
        $child->getVersionObject()->approve();
    }
    return 0;
}
if ($action === 'tree-ready') {
    $ready = (int) $db->fetchOne('SELECT COUNT(*) FROM EditorialMarkdownExports e JOIN Pages p ON e.page=p.cID
        WHERE e.ready=1 AND (p.cParentID=? OR p.cID IN (?, ?))', [$folder->getCollectionID(), $folder->getCollectionID(), $home->getCollectionID()]);
    if ($ready === 53 && !$db->fetchOne('SELECT COUNT(*) FROM EditorialMarkdownJobs')
        && !$db->fetchOne('SELECT COUNT(*) FROM EditorialMarkdownSignals')) {
        touch($path . '.ready');
    }
    return 0;
}

throw new RuntimeException('Unexpected tree action.');
