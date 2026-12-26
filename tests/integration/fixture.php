<?php

declare(strict_types=1);

use Concrete\Core\Application\UserInterface\Dashboard\Navigation\FullNavigationFactory;
use Concrete\Core\Application\UserInterface\Dashboard\Navigation\Navigation;
use Concrete\Core\Application\UserInterface\Dashboard\Navigation\NavigationCache;
use Concrete\Core\Block\BlockType\BlockType;
use Concrete\Core\Page\Page;
use Concrete\Core\Page\Template;
use Concrete\Core\Page\Type\Type;
use Concrete\Core\Permission\Access\Access;
use Concrete\Core\Permission\Access\Entity\GroupEntity;
use Concrete\Core\Permission\Key\Key;
use Concrete\Core\User\Group\Group;
use Concrete\Core\User\User;

defined('C5_EXECUTE') or die('Access Denied.');

$directory = getenv('MARKDOWN_TEST_DIR');
$origin = getenv('EDITORIAL_MARKDOWN_WARM_ORIGIN');
$site = app('site')->getDefault();
if (PHP_SAPI !== 'cli' || !$directory || !str_starts_with((string) $origin, 'http://127.0.0.1:')
    || rtrim($site->getSiteCanonicalURL(), '/') !== $origin) {
    throw new RuntimeException('Expected an isolated loopback Concrete CLI instance.');
}

$action = $args[0] ?? '';
if ($action === 'request-cache') {
    require __DIR__ . '/request-cache.php';
    return;
}
if ($action === 'discovery-cache') {
    $request = Symfony\Component\HttpFoundation\Request::create($origin . '/example');
    $settings = app(Concrete\Package\EditorialMarkdown\Src\ArticleSource::class)->settings();
    $store = app(Concrete\Package\EditorialMarkdown\Src\ExportStore::class);
    foreach (['public, max-age=60', 'private, max-age=60', 'private, no-cache', 'private, no-store'] as $policy) {
        $html = '<!doctype html><html><head></head><body></body></html>';
        $response = new Symfony\Component\HttpFoundation\Response($html, 200, ['Cache-Control' => $policy]);
        $before = $response->headers->all();
        Concrete\Package\EditorialMarkdown\Src\Discovery::advertise($request, $response, $store, $settings);
        $expected = !str_contains($policy, 'max-age');
        if ($response->headers->all() !== $before || str_contains($response->getContent(), 'text/markdown') !== $expected) {
            throw new RuntimeException("Unexpected discovery policy for {$policy}");
        }
    }
    return 0;
}
app()->instance(User::class, User::getByUserID(USER_SUPER_ID));
$selections = $action === 'before-upgrade'
    ? ['automatic' => 'Automatisk', 'included' => 'Inkludera', 'excluded' => 'Exkludera']
    : ['automatic' => 'Automatic', 'included' => 'Include', 'excluded' => 'Exclude'];
$db = app(\Concrete\Core\Database\Connection\Connection::class);
if (in_array($action, ['tree-deny-leaf', 'tree-restore-leaf', 'tree-deny-parent', 'tree-restore-parent'], true)) {
    $treeLeaf = str_ends_with($action, '-leaf');
    $action = str_contains($action, '-deny-') ? 'deny' : 'restore';
} elseif (str_starts_with($action, 'tree-')) {
    return require __DIR__ . '/tree.php';
}
if (in_array($action, ['clean-install', 'reinstalled', 'uninstalled', 'after-upgrade', 'before-upgrade'], true)) {
    $expected = in_array($action, ['uninstalled', 'before-upgrade'], true) ? 0 : 5;
    $tables = $db->fetchFirstColumn("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME IN ('EditorialMarkdownJobs','EditorialMarkdownSignals','EditorialMarkdownScan','EditorialMarkdownExports','EditorialMarkdownEdges')");
    if (count($tables) !== $expected) {
        throw new RuntimeException("Unexpected queue schema after $action.");
    }
    if (app('config/database')->get('editorial_markdown::delivery.incremental', false)) {
        throw new RuntimeException('Unexpected incremental delivery mode.');
    }
    if ($expected) {
        $backend = app(\Concrete\Package\EditorialMarkdown\Src\QueueAdministration::class);
        $overview = $backend->overview(0, false);
        if ($overview['rows'] || $overview['signals'] || (int) $db->fetchOne('SELECT COUNT(*) FROM EditorialMarkdownExports')
            || (int) $db->fetchOne('SELECT COUNT(*) FROM EditorialMarkdownEdges')
            || (int) $db->fetchOne('SELECT COUNT(*) FROM EditorialMarkdownScan WHERE afterID=0 AND revision=0') !== 1) {
            throw new RuntimeException('Expected an empty queue with a new checkpoint.');
        }
    }
}
if ($action === 'reinstalled') {
    // Replace one empty table with an unrelated table on this disposable site.
    $db->executeStatement('RENAME TABLE EditorialMarkdownJobs TO SavedMarkdownJobs');
    $db->executeStatement('CREATE TABLE EditorialMarkdownJobs (marker INT)');
    $db->executeStatement('INSERT INTO EditorialMarkdownJobs VALUES (42)');
    $schema = app(\Concrete\Package\EditorialMarkdown\Src\QueueSchema::class);
    foreach (['install', 'uninstall'] as $method) {
        try {
            $schema->$method();
            throw new RuntimeException("Unexpected success during $method.");
        } catch (RuntimeException $error) {
            if ($error->getMessage() !== 'Conflicting Markdown queue table: EditorialMarkdownJobs') {
                throw $error;
            }
        }
        if ((int) $db->fetchOne('SELECT marker FROM EditorialMarkdownJobs') !== 42
            || (int) $db->fetchOne('SELECT COUNT(*) FROM EditorialMarkdownScan') !== 1) {
            throw new RuntimeException('Queue schema collision changed data.');
        }
    }
    $db->executeStatement('DROP TABLE EditorialMarkdownJobs');
    $db->executeStatement('RENAME TABLE SavedMarkdownJobs TO EditorialMarkdownJobs');
    echo "PASS: unrelated table protected during migration and removal.\n";
}
if (in_array($action, ['delivery-on', 'delivery-off'], true)) {
    app('config/database')->save('editorial_markdown::delivery.incremental', $action === 'delivery-on');
    return 0;
}
if ($action === 'queue-enable') {
    app('config/database')->save('editorial_markdown::pilot.incremental', true);
    return 0;
}
if ($action === 'queue-update') {
    $changed = Page::getByPath('/always-public');
    $changed->update(['cName' => 'New public heading', 'cHandle' => 'always-public']);
    $changed->getVersionObject()->approve();
    return 0;
}
if ($action === 'queue-event') {
    $page = Page::getByPath('/always-public');
    $page->update(['cDescription' => 'Incremental event']);
    $id = (int) $page->getCollectionID();
    if (!$db->fetchOne("SELECT 1 FROM EditorialMarkdownSignals WHERE kind='page' AND resourceID=?", [$id])) {
        throw new RuntimeException('Missing package event.');
    }
    $db->executeStatement('INSERT INTO EditorialMarkdownJobs(site,page,revision) VALUES(?,?,7)', [$site->getSiteID(), $id]);
    app(\Concrete\Package\EditorialMarkdown\Src\QueueSchema::class)->install();
    if ((int) $db->fetchOne('SELECT revision FROM EditorialMarkdownJobs WHERE page=?', [$id]) !== 7) {
        throw new RuntimeException('Repeated migration reset the job.');
    }
    return 0;
}
if ($action === 'queue-processed') {
    if (!$db->fetchOne('SELECT ready FROM EditorialMarkdownExports WHERE page=?', [Page::getByPath('/always-public')->getCollectionID()])
        || $db->fetchOne('SELECT COUNT(*) FROM EditorialMarkdownJobs') || $db->fetchOne('SELECT COUNT(*) FROM EditorialMarkdownSignals')) {
        throw new RuntimeException('Incremental worker did not publish and drain.');
    }
    app('config/database')->save('editorial_markdown::pilot.incremental', false);
    return 0;
}
if ($action === 'clean-install') {
    $checkIndex = static function (string $expected, bool $notice, bool $link) use ($origin): void {
        $controller = Page::getByPath('/dashboard/system/automation/editorial_markdown')->getPageController();
        $controller->view();
        if ($controller->get('settings')['index_path'] !== $expected
            || (bool) $controller->get('indexNotice') !== $notice
            || $controller->get('indexLink') !== ($link ? "- [Website index]({$origin}{$expected}): Public pages." : null)) {
            throw new RuntimeException("Unexpected Dashboard guidance for {$expected}.");
        }
    };
    $checkIndex('/llms.txt', false, false);
    if (file_put_contents(DIR_BASE . "/llms.txt", "Curated", LOCK_EX) !== 7) {
        throw new RuntimeException("Cannot create the llms.txt fixture.");
    }
    $checkIndex('/llms-index.txt', true, true);
    if (file_put_contents(DIR_BASE . "/llms-index.txt", "Reserved", LOCK_EX) !== 8) {
        throw new RuntimeException("Cannot create the fallback fixture.");
    }
    $checkIndex('/llms.txt', true, false);
    if (file_get_contents(DIR_BASE . '/llms.txt') !== 'Curated'
        || file_get_contents(DIR_BASE . '/llms-index.txt') !== 'Reserved'
        || app('config/database')->get('editorial_markdown::pilot.index_path') !== null) {
        throw new RuntimeException('Dashboard changed an existing file or persisted a suggestion.');
    }
    unlink(DIR_BASE . '/llms-index.txt');
    unlink(DIR_BASE . '/llms.txt');
    app('config/database')->save('editorial_markdown_test::pilot.index_path', '/unrelated.txt');
    $action = 'reinstalled';
}
if ($action === 'before-upgrade') {
    $home = Page::getByID($site->getSiteHomePageID());
    foreach ($selections as $handle => $selection) {
        $page = $home->add(
            Type::getByHandle('page'),
            ['cName' => $handle, 'cHandle' => $handle],
            Template::getByHandle('full'),
        );
        $page->setAttribute('editorial_markdown_export', $selection);
        $page->getVersionObject()->approve();
    }
    app('config/database')->save('editorial_markdown::pilot.enabled', true);
    app('config/database')->save('editorial_markdown::pilot.index_path', '/prior-index.txt');
    app('config/database')->save('editorial_markdown_test::pilot.index_path', '/unrelated.txt');
    return 0;
}
if (in_array($action, ['after-upgrade', 'uninstalled', 'reinstalled'], true)) {
    $db = app(\Concrete\Core\Database\Connection\Connection::class);
    $version = $db->fetchOne('SELECT pkgVersion FROM Packages WHERE pkgHandle = ?', ['editorial_markdown']);
    $keys = (int) $db->fetchOne('SELECT COUNT(*) FROM AttributeKeys WHERE akHandle = ?', ['editorial_markdown_export']);
    $installed = $action !== 'uninstalled';
    $dashboard = Page::getByPath('/dashboard/system/automation/editorial_markdown');
    if ($dashboard->isError() === $installed) {
        throw new RuntimeException("Unexpected Dashboard registration after {$action}.");
    }
    if (($installed ? $version !== getenv('MARKDOWN_VERSION') : $version !== false) || $keys !== (int) $installed) {
        throw new RuntimeException("Unexpected package or attribute state after {$action}.");
    }
    $config = app('config/database');
    if ($config->get('editorial_markdown_test::pilot.index_path') !== '/unrelated.txt') {
        throw new RuntimeException('An unrelated configuration namespace changed.');
    }
    if ($action === 'after-upgrade') {
        // Simulate a browser that cached the Dashboard before the CLI upgrade.
        $cache = app(NavigationCache::class);
        $cache->set(new Navigation());
        $tree = app(FullNavigationFactory::class)->createNavigation();
        $items = $tree->getItems();
        $found = false;
        while ($items) {
            $item = array_pop($items);
            if ((int) $item->getPageID() === (int) $dashboard->getCollectionID()) {
                $found = true;
                break;
            }
            array_push($items, ...$item->getChildren());
        }
        if (!$found || app(FullNavigationFactory::class)->createNavigation() !== $tree) {
            throw new RuntimeException('Expected one Dashboard refresh followed by cache reuse.');
        }
        if (!$config->get('editorial_markdown::pilot.enabled')
            || $config->get('editorial_markdown::pilot.index_path') !== '/prior-index.txt') {
            throw new RuntimeException('Upgrade lost existing settings.');
        }
        foreach ($selections as $handle => $selection) {
            $page = Page::getByPath('/' . $handle);
            if ($page->isError() || (string) $page->getAttribute('editorial_markdown_export') !== $selection) {
                throw new RuntimeException("Upgrade changed the Markdown selection for /{$handle}.");
            }
        }
    } elseif ($db->fetchOne('SELECT COUNT(*) FROM Config WHERE configNamespace = ?', ['editorial_markdown'])) {
        throw new RuntimeException("Stale package settings after {$action}.");
    }
    return 0;
}
if (in_array($action, ['cache-all', 'cache-blocks', 'cache-reset'], true)) {
    $example = Page::getByPath('/example');
    app('config')->save('concrete.cache.pages', ['cache-all' => 'all', 'cache-blocks' => 'blocks', 'cache-reset' => false][$action]);
    $db->update('Pages', ['cCacheFullPageContent' => $action === 'cache-blocks' ? 0 : -1], ['cID' => $example->getCollectionID()]);
    Concrete\Core\Cache\Page\PageCache::getLibrary()->purge($example);
    return 0;
}
if ($action === 'queue') {
    app(\Concrete\Package\EditorialMarkdown\Src\ExportStore::class)->requestRebuild();
    return 0;
}
if ($action === 'dashboard-retained') {
    $router = app(\Concrete\Core\Routing\RouterInterface::class);
    $router->addRoute(new \Concrete\Core\Routing\Route('/other.md'));
    $router->addRoute(new \Concrete\Core\Routing\Route('/submit.md', [], [], [], '', [], ['POST']));
    $delegate = new class implements \Concrete\Core\Http\Middleware\DelegateInterface {
        public function next(\Symfony\Component\HttpFoundation\Request $request)
        {
            return new \Symfony\Component\HttpFoundation\Response('Another package');
        }
    };
    $middleware = app(\Concrete\Package\EditorialMarkdown\Src\ExportMiddleware::class);
    foreach (['/submit.md' => 200, '/other.md' => 200, '/other.md?utm=example' => 200, '/example.md' => 404, '/example.md?utm=example' => 404] as $path => $status) {
        $request = \Symfony\Component\HttpFoundation\Request::create($origin . $path);
        $response = $middleware->process($request, $delegate);
        if ($response->getStatusCode() !== $status || ($status === 200 && $response->getContent() !== 'Another package')) {
            throw new RuntimeException('Incorrect direct route ownership for ' . $path);
        }
    }
    $repository = app('config/database');
    $settings = $repository->get('editorial_markdown::pilot');
    $settings['retain_original_pilot'] = true;
    $settings['article_path'] = '/example';
    $repository->save('editorial_markdown::pilot', $settings);
    $active = app(\Concrete\Package\EditorialMarkdown\Src\ArticleSource::class)->settings();
    $changed = $active;
    $changed['enabled'] = false;
    if (($active['legacy_pilot_path'] ?? null) !== '/example'
        || !\Concrete\Package\EditorialMarkdown\Src\DirectReader::current($active)
        || \Concrete\Package\EditorialMarkdown\Src\DirectReader::current($changed)) {
        throw new RuntimeException('Derived pilot settings or live revision comparison failed.');
    }
    return 0;
}
if ($action === 'dashboard-pretty') {
    app('config')->save('concrete.seo.url_rewriting', true);
    return 0;
}
if ($action === 'catalog-seed') {
    $home = Page::getByID($site->getSiteHomePageID());
    $page = $home->add(Type::getByHandle('page'), ['cName' => 'Catalog fixture', 'cHandle' => 'catalog-fixture'], Template::getByHandle('full'));
    $page->addBlock(BlockType::getByHandle('content'), 'Main', ['content' => '<p>Catalog probe sample.</p>']);
    $page->getVersionObject()->approve();
    $multi = $home->add(Type::getByHandle('page'), ['cName' => 'Multiple placements', 'cHandle' => 'catalog-multiple'], Template::getByHandle('full'));
    foreach (['First', 'Second', 'Third'] as $label) {
        $multi->addBlock(BlockType::getByHandle('content'), 'Main', ['content' => "<p>$label placement.</p>"]);
    }
    $multi->addBlock(BlockType::getByHandle('html'), 'Main', ['content' => '<p>Static HTML placement.</p>']);
    $multi->addBlock(BlockType::getByHandle('faq'), 'Main', [
        'sortOrder' => [0], 'title' => ['Delivery?'], 'linkTitle' => ['Delivery'], 'description' => ['<p>Ten days.</p>'],
    ]);
    $multi->addBlock(BlockType::getByHandle('youtube'), 'Main', [
        'videoURL' => 'https://www.youtube.com/watch?v=Example0001', 'title' => 'Assembly',
    ]);
    $multi->addBlock(BlockType::getByHandle('testimonial'), 'Main', [
        'name' => 'Alex', 'paragraph' => 'Easy assembly.',
    ]);
    $multi->getVersionObject()->approve();
    return 0;
}
if ($action === 'catalog-clean') {
    Page::getByPath('/catalog-multiple')->delete();
    Page::getByPath('/catalog-fixture')->delete();
    return 0;
}
if ($action === 'dashboard-seed') {
    app('config')->save('concrete.permissions.model', 'advanced');
    app('config')->save('concrete.seo.url_rewriting', false);
    $home = Page::getByID($site->getSiteHomePageID());
    $example = $home->add(Type::getByHandle('page'), ['cName' => 'Example', 'cHandle' => 'example'], Template::getByHandle('full'));
    $example->addBlock(BlockType::getByHandle('content'), 'Main', ['content' => '<p>Dashboard sample.</p>']);
    $second = $home->add(Type::getByHandle('page'), ['cName' => 'Second', 'cHandle' => 'second'], Template::getByHandle('full'));
    $second->addBlock(BlockType::getByHandle('content'), 'Main', ['content' => '<p>Second sample.</p>']);
    return 0;
}
if ($action === 'dashboard-unsupported') {
    $second = Page::getByPath('/second');
    $second->addBlock(BlockType::getByHandle('horizontal_rule'), 'Main', []);
    $second->addBlock(BlockType::getByHandle('google_map'), 'Main', [
        'title' => 'Workshop', 'location' => 'Saved address', 'latitude' => 0, 'longitude' => -12.5,
    ]);
    $second->addBlock(BlockType::getByHandle('html'), 'Main', ['content' => '<p>Static HTML</p>']);
    $second->addBlock(BlockType::getByHandle('search'), 'Main', ['title' => 'Search widget']);
    $second->addBlock(BlockType::getByHandle('html'), 'Main', ['content' => '<p>Unmapped HTML</p><form></form>']);
    $second->getVersionObject()->approve();
    return 0;
}
if ($action === 'dashboard-edit') {
    $example = Page::getByPath('/example');
    $example->addBlock(BlockType::getByHandle('content'), 'Main', ['content' => '<p>Updated from Dashboard.</p>']);
    $example->getVersionObject()->approve();
    return 0;
}
if ($action === 'dashboard-exclude' || $action === 'dashboard-restore') {
    $example = Page::getByPath('/example');
    $example->setAttribute('editorial_markdown_export', $action === 'dashboard-exclude' ? 'Exclude' : 'Automatic');
    $example->getVersionObject()->approve();
    return 0;
}
if (in_array($action, ['dashboard-unlist', 'dashboard-relist'], true)) {
    $example = Page::getByPath('/example');
    $example->setAttribute('exclude_search_index', $action === 'dashboard-unlist' ? 1 : 0);
    $example->getVersionObject()->approve();
    return 0;
}
if ($action === 'dashboard-clean') {
    Page::getByPath('/second')->delete();
    Page::getByPath('/example')->delete();
    return 0;
}
if (in_array($action, ['choices-reset', 'choices-exclude', 'choices-unlist'], true)) {
    $config = app('config/database');
    if ($action === 'choices-reset') {
        if (!$config->get('editorial_markdown::pilot.catalog_key')) {
            $config->save('editorial_markdown::pilot.catalog_key', bin2hex(random_bytes(32)));
        }
        $config->save('editorial_markdown::delivery.incremental', false);
        $config->save('editorial_markdown::pilot.incremental', false);
        // The test converter uses page_title, which Dashboard defaults may ignore.
        $config->save('editorial_markdown::pilot.ignored_blocks.0', 'form');
        $config->save('editorial_markdown::pilot.delivery', 'direct');
        $config->save('editorial_markdown::pilot.text_index', true);
        $config->save('editorial_markdown::pilot.catalog', true);
    }
    $page = Page::getByPath('/revocable', 'ACTIVE');
    if ($action !== 'choices-unlist') {
        $page->setAttribute('editorial_markdown_export', $action === 'choices-exclude' ? 'Exclude' : 'Automatic');
    }
    if ($action !== 'choices-exclude') {
        $page->setAttribute('exclude_search_index', $action === 'choices-unlist' ? 1 : 0);
    }
    return 0;
}
if ($action === 'seed') {
    app('config')->save('concrete.seo.url_rewriting', true);
    app('config')->save('concrete.permissions.model', 'advanced');
    app('config')->save('concrete.cache.pages', false);
    $home = Page::getByID($site->getSiteHomePageID());
    $type = Type::getByHandle('page');
    $template = Template::getByHandle('full');
    $revocable = $home->add($type, ['cName' => 'Revocable', 'cHandle' => 'revocable'], $template);
    $revocable->addBlock(BlockType::getByHandle('page_title'), 'Main', []);
    $revocable->getVersionObject()->approve();
    $public = $home->add($type, ['cName' => 'Always public', 'cHandle' => 'always-public'], $template);
    $public->addBlock(BlockType::getByHandle('content'), 'Main', ['content' => '<p>Public content.</p>']);
    $public->getVersionObject()->approve();

    $adapter = __DIR__ . '/PauseConverter.php';
    $dependencies = getenv('MARKDOWN_DEPENDENCIES') ?: getenv('MARKDOWN_BUNDLE') . '/dependencies';
    app('config/database')->save('editorial_markdown::pilot', [
        'enabled' => true,
        'use_sitemap' => true,
        'index_path' => '/llms.txt',
        'areas' => ['Main'],
        'adapter_autoload' => $adapter,
        'block_converters' => ['page_title' => PauseConverter::class],
        'store' => $directory . '/exports',
        'autoload' => $dependencies . '/vendor/autoload.php',
        'dependency_lock' => $dependencies . '/composer.lock',
        ...(getenv('MARKDOWN_BENCHMARK') === '1' ? [] : ['index_snapshot' => true]),
        'alternate' => true,
        'index_snapshot_files' => [$adapter],
    ]);

    return 0;
}

$target = 'Revocable';
if (in_array($action, ['dashboard-deny', 'dashboard-grant'], true)) {
    $target = 'Example';
    $action = $action === 'dashboard-deny' ? 'deny' : 'restore';
}
$targetPath = '/' . strtolower($target);
if (isset($treeLeaf)) {
    $target = $treeLeaf ? 'Lens 51' : 'Optics';
    $targetPath = $treeLeaf ? '/optics/lens-51' : '/optics';
}
$page = Page::getByPath($targetPath, 'RECENT');
if ($page->isError() || $page->getCollectionName() !== $target) {
    throw new RuntimeException('Expected the revocation fixture page.');
}
if ($action === 'deny') {
    $page->setPermissionsToManualOverride();
}
$key = Key::getByHandle('view_page');
$key->setPermissionObject($page);
$assignment = $key->getPermissionAssignmentObject();
$originalPath = $directory . '/original-permission';
if ($action === 'deny') {
    $original = $key->getPermissionAccessObject();
    file_put_contents($originalPath, (string) $original->getPermissionAccessID());
    $access = $original->duplicate();
    $guest = GroupEntity::getOrCreate(Group::getByID(GUEST_GROUP_ID));
    $access->removeListItem($guest);
    $access->addListItem($guest, false, Key::ACCESS_TYPE_EXCLUDE);
    $assignment->assignPermissionAccess($access);
} elseif ($action === 'restore') {
    $assignment->assignPermissionAccess(Access::getByID((int) file_get_contents($originalPath), $key));
} else {
    throw new RuntimeException('Unknown fixture action.');
}

return 0;
