<?php

use ConcreteCore\Block\BlockType\BlockType;
use ConcreteCore\Page\Page;
use ConcreteCore\Page\Template;
use ConcreteCore\Page\Type\Type;
use ConcreteCore\User\User;

if (PHP_SAPI !== 'cli' || DIR_BASE !== '/tmp/b/site/public'
    || app('database')->connection()->fetchOne('SELECT DATABASE()') !== 'markdown_ci'
    || rtrim(app('site')->getDefault()->getSiteCanonicalURL(), '/') !== 'http://127.0.0.1:8901') {
    throw new RuntimeException('Unexpected fixture');
}

app()->instance(User::class, User::getByUserID(USER_SUPER_ID));
[$mode, $n] = $args;
$c = app('config/database');

if ($mode === 'seed') {
    app('config')->save('concrete.permissions.model', 'advanced');
    app('config')->save('concrete.seo.url_rewriting', true);
    $home = Page::getByID(app('site')->getDefault()->getSiteHomePageID());
    $type = Type::getByHandle('page');
    $template = Template::getByHandle('full');
    $bt = BlockType::getByHandle('content');
    $s = (int) @file_get_contents('/tmp/b/size');
    for ($i = $s + 1; $i <= (int) $n; $i++) {
        $p = $home->add($type, ['cName' => 'Station ' . $i, 'cHandle' => 'station-' . $i], $template);
        if (!$p->addBlock($bt, 'Main', ['content' => "<p>Station sample $i.</p>"])) {
            throw new RuntimeException('Failed to add a content block');
        }
    }
    file_put_contents('/tmp/b/size', $n);
} else {
    $inc = in_array($mode, ['cli', 'fpm'], true);
    $rt = DIR_BASE . '/packages/editorial_markdown/runtime/vendor';
    $c->save('editorial_markdown::pilot', [
        'enabled' => true,
        'delivery' => $mode === 'direct' ? 'direct' : 'stored',
        'incremental' => $inc,
        'text_index' => true,
        'index_path' => '/llms-index.txt',
        'use_sitemap' => true,
        'areas' => ['Main'],
        'store' => '/tmp/b/store',
        'autoload' => $rt . '/autoload.php',
        'dependency_lock' => $rt . '/composer/installed.php',
        'catalog_key' => hash('sha256', app('config')->get('editorial_markdown_discovery.key')),
        'front_catalog' => !$inc,
        'unsupported_blocks' => 'tolerant',
    ]);
    $c->save('editorial_markdown::delivery.incremental', $inc);
    $c->save('editorial_markdown::delivery.verifier', $mode === 'fpm' ? 'fpm' : 'cli');
    $c->save('editorial_markdown::delivery.catalog', true);
    $c->save('editorial_markdown::delivery.tree_discovery', $inc);
}
echo "Fixture $mode $n\n";

return 0;
