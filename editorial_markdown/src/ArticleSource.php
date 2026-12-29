<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

use Concrete\Core\Area\Area;
use Concrete\Core\Attribute\Category\PageCategory;
use Concrete\Core\Block\Block;
use Concrete\Core\Block\View\BlockViewTemplate;
use Concrete\Core\Database\Connection\Connection;
use Concrete\Core\Page\Page;
use Concrete\Core\Page\PageList;
use Concrete\Core\Page\Sitemap\PageListGenerator;
use Concrete\Core\Permission\Checker;
use Concrete\Core\Routing\RouterInterface;
use Concrete\Core\User\User;
use Concrete\Core\User\UserInfoRepository;
use Symfony\Component\Routing\Exception\MethodNotAllowedException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\RequestContext;

defined('C5_EXECUTE') or die('Access Denied.');

final class ArticleSource
{
    public const SELECTION_ATTRIBUTE = 'editorial_markdown_export';
    private const INCLUDE = 'Include';
    private const EXCLUDE = 'Exclude';
    public const SELECTION_OPTIONS = ['Automatic', self::INCLUDE, self::EXCLUDE];
    public const LEGACY_OPTIONS = ['Automatisk' => 'Automatic', 'Inkludera' => self::INCLUDE, 'Exkludera' => self::EXCLUDE];

    private ?CatalogPlacements $placements = null;
    private ?SelectionCheck $windowAttributes = null;
    private bool $scanning = false;
    private ?array $checkedIndex = null;

    private array $catalogPaths = [];

    private array $definitions = [];

    // Only paths and attribute definitions are shared within one verification pass.
    public function forDiscovery(array $ids): self
    {
        $reader = $this->forScan($ids);
        $reader->scanning = false;
        $reader->definitions = [];
        $handles = [self::SELECTION_ATTRIBUTE, 'exclude_search_index', 'exclude_sitemapxml'];
        $repository = app(PageCategory::class)->getAttributeKeyRepository();
        foreach ($repository->findBy(['akHandle' => $handles]) as $key) {
            $reader->definitions[$key->getAttributeKeyHandle()] = $key;
        }
        ksort($reader->definitions);

        return $reader;
    }

    public function changedDiscoveryPages(self $current): array
    {
        if ($this->definitions !== $current->definitions) {
            throw new \RuntimeException('Discovery attribute definitions changed.');
        }

        // A path may disappear, move to another page or acquire a conflicting .md path.
        return array_merge(
            array_values(array_diff_assoc($this->catalogPaths, $current->catalogPaths)),
            array_values(array_diff_assoc($current->catalogPaths, $this->catalogPaths)),
        );
    }

    // One bounded window. Never publish from this reader.
    public function forScan(
        array $ids = [],
        ?SelectionCheck $attributes = null,
        ?CatalogPlacements $placements = null,
    ): self {
        $reader = clone $this;
        $reader->scanning = true;
        $reader->windowAttributes = $attributes;
        $reader->placements = $placements;
        $reader->checkedIndex = null;
        $reader->catalogPaths = [];
        if ($ids) {
            if (count($ids) > 50) {
                throw new \InvalidArgumentException('Catalog window exceeded');
            }
            // Only unique canonical paths with no CMS-owned Markdown route qualify.
            // Compare across trees, as Concrete does in its unscoped getByPath lookup.
            $reader->catalogPaths = app(Connection::class)->fetchAllKeyValue(
                "SELECT p.cPath, p.cID FROM PagePaths p
                 WHERE p.cID IN (?) AND p.ppIsCanonical = 1 AND p.cPath <> ''
                   AND NOT EXISTS (SELECT 1 FROM PagePaths a WHERE a.cPath = p.cPath AND a.cID <> p.cID)
                   AND NOT EXISTS (SELECT 1 FROM PagePaths m WHERE m.cPath = CONCAT(p.cPath, '.md'))",
                [$ids],
                [Connection::PARAM_INT_ARRAY],
            );
        }
        return $reader;
    }

    // A rename or a new CMS-owned route during verification invalidates the window.
    public function assertScanPathsCurrent(array $ids): void
    {
        if (!$this->scanning || $this->changedDiscoveryPages($this->forScan($ids))) {
            throw new \RuntimeException('Catalog paths changed during verification.');
        }
        if ($this->checkedIndex !== null) {
            [$path, $origin] = $this->checkedIndex;
            if (app(Connection::class)->fetchOne('SELECT 1 FROM PagePaths WHERE cPath = ? LIMIT 1', [$path])) {
                throw new ExportCollision('Index path changed during verification.');
            }
            $this->checkCollision($path, $origin);
        }
    }

    public function settings(): array
    {
        $settings = (array) app('config/database')->get('editorial_markdown::pilot', []);
        return self::normalizeSettings($settings);
    }

    public static function normalizeSettings(array $settings): array
    {
        if (!empty($settings['retain_original_pilot'])) {
            $settings['legacy_pilot_path'] = $settings['article_path'] ?? null;
        }
        return $settings;
    }

    public function inventory(array $settings): array
    {
        if (empty($settings['use_sitemap'])) {
            $export = $this->exportPath($settings['article_path']);
            $this->checkIndexPath($export, $settings);
            return [$export => $settings];
        }
        if (!app('config')->get('concrete.seo.url_rewriting')) {
            throw new \RuntimeException('Enable Pretty URLs in Concrete before exporting.');
        }
        $pages = new PageList();
        $pages->filterBySite(app('site')->getDefault());
        $inventory = [];
        foreach ($pages->getResults() as $page) {
            $path = $page->getCollectionPath() ?: '/';
            $selection = ['article_path' => $path] + $settings;
            if (!$this->isSelected($page, $selection)) {
                continue;
            }
            $export = $this->exportPath($path);
            $this->checkIndexPath($export, $settings);
            if ($export === '/index.md' && $path !== '/') {
                throw new ExportCollision('The Markdown path /index.md is reserved for the home page.');
            }
            $inventory[$export] = $selection;
        }
        ksort($inventory, SORT_STRING);
        return $inventory;
    }

    public function exportSettings(string $export, array $settings): ?array
    {
        if (empty($settings['use_sitemap'])) {
            return $this->exportPath($settings['article_path']) === $export ? $settings : null;
        }
        if (!str_ends_with($export, '.md')) {
            return null;
        }
        return ['article_path' => $export === '/index.md' ? '/' : substr($export, 0, -3)] + $settings;
    }

    private function exportPath(string $path): string
    {
        return $path === '/' ? '/index.md' : $path . '.md';
    }

    private function checkIndexPath(string $export, array $settings): void
    {
        if ($export === $settings['index_path']) {
            throw new ExportCollision('The index and a page export share this path: ' . $export);
        }
    }

    private function isSelected(Page $page, array $settings): bool
    {
        $mode = $this->windowAttributes?->missing($page, self::SELECTION_ATTRIBUTE)
            ? '' : (string) $page->getAttribute($this->definitions[self::SELECTION_ATTRIBUTE] ?? self::SELECTION_ATTRIBUTE);
        $mode = self::LEGACY_OPTIONS[$mode] ?? $mode;
        if ($mode === self::EXCLUDE) {
            return false;
        }
        return $mode === self::INCLUDE || empty($settings['use_sitemap'])
            || ($mode === '' && !empty($settings['retain_original_pilot'])
                && $settings['article_path'] === ($settings['legacy_pilot_path'] ?? null))
            || app(PageListGenerator::class)->canIncludePageInSitemap($page);
    }

    /** @return array|null Null means this article is no longer eligible. */
    public function read(
        ?array $settings = null,
        bool $discovery = false,
        ?SelectionCheck $selection = null,
        ?array $published = null,
    ): ?array {
        return $this->inspect($settings, $discovery, $selection, $published, false);
    }

    // Only the explicit no-content outcome can supply a section. A failed
    // permission, file, selection or collision check must never supply a label.
    public function navigationNode(string $path): ?array
    {
        $settings = $this->settings();
        if (empty($settings['use_sitemap']) || !empty($settings['html_only'])) {
            return null;
        }
        try {
            return $this->inspect(['article_path' => $path] + $settings, true, null, null, true);
        } catch (EditorialFileUnavailable | ExportCollision) {
            return null;
        }
    }

    private function inspect(
        ?array $settings,
        bool $discovery,
        ?SelectionCheck $selection,
        ?array $published,
        bool $navigation,
    ): ?array {
        $settings ??= $this->settings();
        if (empty($settings['enabled']) || app(User::class)->isRegistered()) {
            throw new \RuntimeException('Export requires an enabled pilot and an anonymous context.');
        }
        if (app('config')->get('concrete.maintenance_mode')) {
            return null;
        }
        $sitemap = !empty($settings['use_sitemap']);
        $path = $settings['article_path'];
        if (!$sitemap) {
            $page = Page::getByID((int) $settings['page_id'], 'ACTIVE');
        } elseif ($path === '/') {
            $page = Page::getByID(app('site')->getDefault()->getSiteHomePageID(), 'ACTIVE');
        } elseif (isset($this->catalogPaths[$path])) {
            $page = Page::getByID((int) $this->catalogPaths[$path], 'ACTIVE');
        } else {
            $page = Page::getByPath($path, 'ACTIVE');
        }
        if (!$page || $page->isError() || !$page->isActive() || $page->isAliasPageOrExternalLink()
            || $page->isSystemPage() || $page->isMasterCollection() || $page->isInTrash()
            || $page->getSite()?->getSiteID() !== app('site')->getDefault()->getSiteID()
            || (!$sitemap && ($page->isGeneratedCollection() || $page->getCollectionTypeHandle() !== $settings['page_type']))) {
            return null;
        }
        if ($discovery && $page->getAttribute($this->definitions['exclude_search_index'] ?? 'exclude_search_index')) {
            return null;
        }
        $rights = new Checker($page);
        $version = $page->getVersionObject();
        if (!$rights->canViewPage() || $rights->canViewPageVersions() || $rights->canEditPageContents()
            || $rights->canEditPageProperties() || !$version || !$version->isApprovedNow() || !$this->isSelected($page, $settings)) {
            return null;
        }
        if (($page->getCollectionPath() ?: '/') !== $path) {
            return null;
        }
        $selection?->record($page, $this->definitions);
        $site = $page->getSite();
        $base = rtrim((string) $site->getSiteCanonicalURL(), '/');
        if (!preg_match('~^https?://[^/]+$~D', $base)) {
            throw new \RuntimeException('Expected an explicit canonical site origin.');
        }
        $export = $this->exportPath($path);
        $direct = ($settings['delivery'] ?? '') === 'direct';
        $this->checkCollision($export, $base);
        if (!$direct && ($settings['text_index'] ?? true)) {
            $this->checkIndexPath($export, $settings);
            $this->checkIndexCollision($settings['index_path'], $base);
        }
        $url = $base . ($direct && $path !== '/' && !app('config')->get('concrete.seo.url_rewriting') ? '/index.php' : '') . $path;
        $parser = new EditorialHtml($url, $base, $settings['public_image_attributes'] ?? []);
        $inputs = [];
        $adapterHashes = [];
        $author = $this->configuredAuthor($page, $settings);
        $areas = $this->areas($page, $path, $settings);
        foreach ($areas as $handle) {
            $area = Area::get($page, $handle);
            if (!$area) {
                continue;
            }
            if (!$this->readArea($page, $area, $settings, $parser, $inputs, $adapterHashes, $author, 0)) {
                return null;
            }
        }
        // Neither separators nor omission markers make a page readable.
        $empty = $inputs
            ? !array_filter(array_column($inputs, 2), static fn($html) => $html !== null && $html !== '<hr>')
            : !in_array($path, $settings['metadata_only_paths'] ?? [], true);
        if ($navigation) {
            return $empty ? [
                'id' => (int) $page->getCollectionID(),
                'version' => (int) $page->getVersionID(),
                'up' => (int) $page->getCollectionParentID(),
                'title' => $page->getCollectionName(),
                'url' => $url,
            ] : null;
        }
        if ($empty) {
            return null;
        }
        $data = [
            'id' => $page->getCollectionID(),
            'version' => $page->getVersionID(),
            'url' => $url,
            'title' => $page->getCollectionName(),
            'summary' => (string) $page->getCollectionDescription(),
            'site' => $site->getSiteName(),
            'language' => str_replace('_', '-', $page->getSiteTreeObject()->getLocale()->getLocale()),
            'date' => $page->getCollectionDatePublicObject()->format('Y-m-d'),
            'author' => $author,
            'blocks' => $inputs,
            'files' => $parser->files(),
        ];
        $fingerprintSettings = $this->fingerprintSettings($page, $path, $settings, $areas);
        $inputsForHash = [$fingerprintSettings, $data, $adapterHashes, hash_file('sha256', __FILE__),
            hash_file('sha256', __DIR__ . '/EditorialHtml.php'), hash_file('sha256', __DIR__ . '/ExportStore.php'),
            hash_file('sha256', $settings['dependency_lock'])];
        $fingerprint = hash('sha256', serialize($inputsForHash));
        if ($published !== null && $published['fingerprint'] !== $fingerprint
            && !PreviousExport::matches($inputsForHash, $published['fingerprint'], $published['digest'])) {
            return null;
        }
        return $data + ['fingerprint' => $fingerprint];
    }

    public static function canChooseResourceContent(array $settings): bool
    {
        return !empty($settings['use_sitemap'])
            && !isset($settings['area_profiles']['type:resource'])
            && !in_array('Resource Content', $settings['areas'] ?? [], true);
    }

    public static function resourceContentEnabled(array $settings): bool
    {
        // Concrete stores scalar configuration in a text column. Only explicit opt-in counts.
        return in_array($settings['resource_content'] ?? null, [true, 1, '1'], true);
    }

    private function fingerprintSettings(Page $page, string $path, array $settings, array $areas): array
    {
        // Keep the pre-option fingerprint unless the switch actually adds an area.
        // Selection and guest checks above always use the full, live configuration.
        if (array_key_exists('resource_content', $settings)) {
            unset($settings['resource_content']);
            if ($areas !== $this->areas($page, $path, $settings)) {
                $settings['resource_content'] = true;
            }
        }
        return $settings;
    }

    private function areas(Page $page, string $path, array $settings): array
    {
        $type = $page->getCollectionTypeHandle();
        $profile = $settings['area_profiles'][$path] ?? $settings['area_profiles']['type:' . $type] ?? null;
        if ($profile !== null) {
            return $profile;
        }
        $areas = $settings['areas'];
        if ($type === 'resource' && self::resourceContentEnabled($settings)
            && self::canChooseResourceContent($settings)) {
            $areas[] = 'Resource Content';
        }
        return $areas;
    }

    // Only inspect placement metadata. Never convert an unselected block as the administrator.
    public function missedResourceContent(Page $page, string $path, array $settings): bool
    {
        if (!app(User::class)->isSuperUser() || $page->getCollectionTypeHandle() !== 'resource'
            || in_array('Resource Content', $this->areas($page, $path, $settings), true)
            || !$this->isSelected($page, ['article_path' => $path] + $settings)) {
            return false;
        }
        $area = Area::get($page, 'Resource Content');
        return $area && !$area->isGlobalArea() && (bool) app(Connection::class)->fetchOne(
            'SELECT 1 FROM CollectionVersionBlocks WHERE cID=? AND arHandle=? AND (cvID=? OR cbIncludeAll=1) LIMIT 1',
            [$page->getCollectionID(), 'Resource Content', $page->getVersionID()],
        );
    }

    private function ignored(string $type, array $settings): bool
    {
        return in_array($type, $settings['ignored_blocks'] ?? [], true)
            || ($type === 'search' && !array_key_exists($type, $settings['block_converters'] ?? []));
    }

    private function converter(Block $block, string $type, array $settings): string|BlockConverter|null
    {
        if (array_key_exists($type, $settings['block_converters'] ?? [])) {
            return $settings['block_converters'][$type] ?? '';
        }
        $class = match ($type) {
            'faq', 'youtube', 'file', 'feature', 'testimonial', 'google_map', 'horizontal_rule' => CoreBlockConverter::class,
            'page_list' => PageListConverter::class,
            'html' => StaticHtmlConverter::class,
            default => null,
        };
        if (!$class && !in_array($type, ['feature_link', 'hero_image', 'gallery', 'image_slider'], true)) {
            return null;
        }
        // Custom views may deliberately withhold fields shown by the default template.
        $view = (new BlockViewTemplate($block))->getTemplate();
        if (!$view || !realpath($view)) {
            return null;
        }
        if (!$class || realpath($view) !== realpath(DIR_BASE_CORE . '/blocks/' . $type . '/view.php')) {
            return AtomikConverter::resolve($block, $type, $view);
        }
        if ($type === 'html') {
            $controller = $this->scanning ? $this->placements?->htmlController($block) : null;
            if ($controller !== null) {
                $controller->setAreaObject($block->getBlockAreaObject());
            }
            return StaticHtmlConverter::fromHtml((string) ($controller ?? $block->getController())->content);
        }
        if ($type === 'page_list' && $block->getController()->orderBy === 'random') {
            return null;
        }
        return $class;
    }

    private function childHandles(string $type, object $controller): array
    {
        $handles = [];
        if ($type === 'core_container') {
            $instance = $controller->getContainerInstanceObject();
            if (!$instance) {
                throw new \RuntimeException('Expected an existing container.');
            }
            foreach ($instance->getInstanceAreas() as $instanceArea) {
                $handles[] = $instance->getContainerInstanceID() . ' : ' . $instanceArea->getContainerAreaName();
            }
        } else {
            $layout = $controller->getAreaLayoutObject();
            if (!$layout) {
                throw new \RuntimeException('Expected an existing area layout.');
            }
            foreach ($layout->getAreaLayoutColumns() as $column) {
                $handles[] = (string) $column->getAreaLayoutColumnDisplayID();
            }
        }
        return $handles;
    }

    // Inspect structure only. Never invoke converters in the administrator's session.
    public function unsupportedBlocks(Page $page, string $path, array $settings): array
    {
        if (!app(User::class)->isSuperUser() || !$this->isSelected($page, ['article_path' => $path] + $settings)) {
            return [];
        }
        $missing = [];
        foreach ($this->areas($page, $path, $settings) as $handle) {
            $this->inspectArea($page, $handle, $settings, $missing, 0);
        }
        return $missing;
    }

    private function inspectArea(Page $page, string $handle, array $settings, array &$missing, int $depth): void
    {
        $area = Area::get($page, $handle);
        if (!$area) {
            return;
        }
        if ($depth > 8 || $area->isGlobalArea()) {
            throw new \RuntimeException('Area cannot be inspected.');
        }
        foreach ($area->getAreaBlocksArray($page) as $block) {
            $type = $block->getBlockTypeHandle();
            if ($this->ignored($type, $settings)) {
                continue;
            }
            $block->setBlockAreaObject($area);
            if (!in_array($type, ['content', 'image', 'core_area_layout', 'core_container'], true)
                && $this->converter($block, $type, $settings) === null) {
                $missing[$type] ??= $block->getBlockTypeObject()?->getBlockTypeName() ?: $type;
            } elseif ($type === 'core_container' || $type === 'core_area_layout') {
                foreach ($this->childHandles($type, $this->controllerFor($block, $type, $area)) as $child) {
                    $this->inspectArea($page, $handle . ' : ' . $child, $settings, $missing, $depth + 1);
                }
            }
        }
    }

    private function readArea(Page $page, Area $area, array $settings, EditorialHtml $parser, array &$inputs, array &$adapterHashes, string &$author, int $depth): bool
    {
        if ($depth > 8 || $area->isGlobalArea() || !(new Checker($area))->canViewArea()) {
            return false;
        }
        $blocks = $depth === 0
            ? $this->placements?->blocks($page, $area, $settings['block_converters'] ?? [])
            : null;
        foreach ($blocks ?? $area->getAreaBlocksArray($page) as $block) {
            $block->setBlockAreaObject($area);
            if (!(new Checker($block))->canViewBlock()) {
                return false;
            }
            $type = $block->getBlockTypeHandle();
            if ($type === 'page_title' && $author === '') {
                $author = $this->publicByline($page, $block);
            }
            if ($this->ignored($type, $settings)) {
                continue;
            }
            if ($type === 'core_container' || $type === 'core_area_layout') {
                $handles = $this->childHandles($type, $this->controllerFor($block, $type, $area));
                foreach ($handles as $handle) {
                    $child = Area::get($page, $area->getAreaHandle() . ' : ' . $handle);
                    if ($child && !$this->readArea($page, $child, $settings, $parser, $inputs, $adapterHashes, $author, $depth + 1)) {
                        return false;
                    }
                }
                continue;
            }
            if ($type === 'content') {
                $body = $this->placements?->content($block) ?? (string) $this->controllerFor($block, $type, $area)->content;
                $html = $parser->content($body);
            } elseif ($type === 'image') {
                $html = $parser->imageBlock($this->controllerFor($block, $type, $area));
            } else {
                $converter = $this->converter($block, $type, $settings);
                if ($converter === null) {
                    if (($settings['unsupported_blocks'] ?? 'strict') !== 'tolerant') {
                        // A policy decision cannot be resolved by retrying the same job.
                        return false;
                    }
                    // Keep placement and dependency tracking without rendering unknown code.
                    $inputs[] = [$block->getBlockID(), $type, null];
                    continue;
                }
                if (is_string($converter)) {
                    $class = $converter;
                    if ($class && !class_exists($class) && isset($settings['adapter_autoload'])) {
                        require_once $settings['adapter_autoload'];
                    }
                    if (!$class || !is_subclass_of($class, BlockConverter::class)) {
                        throw new \RuntimeException('Unsupported editorial block: ' . $type);
                    }
                    $converter = app($class);
                } else {
                    $class = $converter::class;
                }
                $html = $this->scanning && $converter instanceof CoreBlockConverter
                    && !array_key_exists($type, $settings['block_converters'] ?? [])
                    ? $converter->convert($block, $parser, $this->placements)
                    : $converter->convert($block, $parser);
                $adapterHashes[$type] = hash_file('sha256', (new \ReflectionClass($class))->getFileName());
            }
            if ($html !== '') {
                $inputs[] = [$block->getBlockID(), $type, $html];
            }
        }
        return true;
    }

    private function controllerFor(Block $block, string $type, Area $area): object
    {
        // Block::getByID already constructed these core controllers for this exact placement.
        $instance = $block->instance ?? null;
        if ($this->scanning && is_object($instance) && $instance::class === match ($type) {
            'content' => \Concrete\Block\Content\Controller::class,
            'image' => \Concrete\Block\Image\Controller::class,
            default => null,
        } && $instance->getBlockObject() === $block) {
            $instance->setAreaObject($area);
            return $instance;
        }
        return $block->getController();
    }

    private function configuredAuthor(Page $page, array $settings): string
    {
        $author = empty($settings['public_author_attribute']) ? ''
            : trim((string) $page->getAttribute($settings['public_author_attribute']));
        $types = $settings['public_author_page_types'] ?? [];
        if ($author === '' && is_array($types) && in_array($page->getCollectionTypeHandle(), $types, true)) {
            return $this->pageAuthor($page);
        }
        return $author;
    }

    private function publicByline(Page $page, Block $block): string
    {
        if (basename((string) $block->getBlockFilename()) !== 'byline.php') {
            return '';
        }
        $template = (new BlockViewTemplate($block))->getTemplate();
        $relativePath = '/blocks/page_title/templates/byline.php';
        $publicTemplates = [
            DIR_BASE_CORE . $relativePath,
            DIR_BASE_CORE . '/themes/atomik' . $relativePath,
        ];
        $resolved = $template ? realpath($template) : false;
        if (!$resolved || !in_array($resolved, array_map('realpath', $publicTemplates), true)) {
            return '';
        }
        return $this->pageAuthor($page);
    }

    private function pageAuthor(Page $page): string
    {
        $user = app(UserInfoRepository::class)->getByID($page->getCollectionUserID());
        return trim((string) $user?->getUserDisplayName());
    }

    private function checkIndexCollision(string $path, string $origin): void
    {
        // Only reuse a successful CMS and router lookup within this scan window.
        if ($this->scanning && $this->checkedIndex === [$path, $origin]) {
            $this->checkFilesystem($path);
            return;
        }
        $this->checkCollision($path, $origin);
        if ($this->scanning) {
            $this->checkedIndex = [$path, $origin];
        }
    }

    private function checkFilesystem(string $path): void
    {
        if (file_exists(DIR_BASE . $path) || is_link(DIR_BASE . $path)) {
            throw new ExportCollision('Export path collision: ' . $path);
        }
    }

    public function checkCollision(string $path, string $origin): void
    {
        if (!preg_match('~^/(?:[a-z0-9_-]+/)*[a-z0-9_-]+\.(?:txt|md)$~D', $path)) {
            throw new \RuntimeException('Invalid configured export path.');
        }
        $this->checkRouteCollision($path, $origin);
    }

    public function checkRouteCollision(string $path, string $origin): void
    {
        $this->checkFilesystem($path);
        $checked = str_ends_with($path, '.md') && isset($this->catalogPaths[substr($path, 0, -3)]);
        if (!$checked && !Page::getByPath($path)->isError()) {
            throw new ExportCollision('Export path collision: ' . $path);
        }
        $context = new RequestContext();
        $context->setHost((string) parse_url($origin, PHP_URL_HOST));
        $context->setScheme((string) parse_url($origin, PHP_URL_SCHEME));
        try {
            app(RouterInterface::class)->getRouteByPath($path, $context);
        } catch (ResourceNotFoundException) {
            return;
        } catch (MethodNotAllowedException) {
            // Another route owns this path even if it only accepts other methods.
            throw new ExportCollision('Existing route at export path: ' . $path);
        }
        throw new ExportCollision('Existing route at export path: ' . $path);
    }
}
