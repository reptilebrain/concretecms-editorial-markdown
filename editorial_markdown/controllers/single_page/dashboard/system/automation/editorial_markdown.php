<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Controller\SinglePage\Dashboard\System\Automation;

use Concrete\Core\Page\Controller\DashboardPageController;
use Concrete\Core\Page\Page;
use Concrete\Core\Page\PageList;
use Concrete\Package\EditorialMarkdown\Src\ExportReader;
use Concrete\Core\User\User;
use Concrete\Package\EditorialMarkdown\Src\DirectCatalog;
use Concrete\Package\EditorialMarkdown\Src\TreeIndex;
use Concrete\Core\Database\Connection\Connection;
use Concrete\Package\EditorialMarkdown\Src\GuestVerifier;
use Concrete\Package\EditorialMarkdown\Src\ArticleSource;
use Concrete\Package\EditorialMarkdown\Src\ExportCollision;
use Concrete\Package\EditorialMarkdown\Src\ExportStore;
use Concrete\Package\EditorialMarkdown\Src\QueueAdministration;
use Concrete\Package\EditorialMarkdown\Src\DashboardExport;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

defined('C5_EXECUTE') or die('Access Denied.');

final class EditorialMarkdown extends DashboardPageController
{
    private function settings(): array
    {
        if (!$this->app->make(User::class)->isSuperUser()) {
            throw new AccessDeniedHttpException();
        }
        $root = dirname(DIR_BASE) . '/editorial-markdown';
        $settings = (array) $this->app->make('config/database')->get('editorial_markdown::pilot', []);
        if (!$settings) {
            $settings = [
                'unsupported_blocks' => 'tolerant',
                'use_sitemap' => true, 'areas' => ['Main'], 'ignored_blocks' => ['page_title', 'form'],
                'store' => $root . '/exports', 'autoload' => $root . '/dependencies/vendor/autoload.php',
                'dependency_lock' => $root . '/dependencies/composer.lock',
            ];
            $vendor = dirname(__DIR__, 5) . '/runtime/vendor';
            if (is_dir($vendor)) {
                $settings['autoload'] = $vendor . '/autoload.php';
                $settings['dependency_lock'] = $vendor . '/composer/installed.php';
                $settings['store'] = null;
                $settings['delivery'] = 'direct';
            }
        }
        return $settings + [
            'delivery' => 'stored',
            'enabled' => false, 'alternate' => false,
            'index_snapshot' => (bool) $this->app->make('config')->get('editorial_markdown_index.enabled', false),
        ];
    }

    private function checks(array $settings): array
    {
        $origin = rtrim((string) $this->app->make('site')->getDefault()->getSiteCanonicalURL(), '/');
        $checks = [
            t('Primary website address') => (bool) preg_match('~^https?://[^/]+$~D', $origin),
            t('Pretty URLs') => empty($settings['use_sitemap']) || (bool) $this->app->make('config')->get('concrete.seo.url_rewriting'),
            t('Converter and dependency metadata') => is_readable($settings['autoload'] ?? '') && is_readable($settings['dependency_lock'] ?? ''),
        ];
        if ($settings['delivery'] === 'direct') {
            unset($checks[t('Pretty URLs')]);
        }
        return $checks;
    }

    private function available(string $path, string $origin): bool
    {
        try {
            $this->app->make(ArticleSource::class)->checkCollision($path, $origin);
            return true;
        } catch (ExportCollision) {
            return false;
        }
    }

    private function indexGuidance(array &$settings): ?string
    {
        $origin = rtrim((string) $this->app->make('site')->getDefault()->getSiteCanonicalURL(), '/');
        $path = $settings['index_path'] ?? '/llms.txt';
        $notice = null;
        $link = null;
        $indexUrl = null;
        try {
            $free = $this->available($path, $origin);
            if (!$free && $path !== '/llms.txt') {
                $notice = t('This index path is in use. Choose another .txt path.');
            } elseif (!$free && !$this->available('/llms-index.txt', $origin)) {
                $notice = t('Both /llms.txt and /llms-index.txt are in use. Choose another .txt path.');
            } elseif (!$free) {
                $notice = t('/llms.txt is in use. We suggest /llms-index.txt to keep the existing content intact.');
                if (!isset($settings['index_path'])) {
                    $path = '/llms-index.txt';
                    $free = true;
                }
            }
            if ($free && str_ends_with($path, '.txt')
                && filter_var($origin, FILTER_VALIDATE_URL) && preg_match('~^https?://[a-z0-9.\[\]:_-]+$~iD', $origin)) {
                $indexUrl = $origin . $path;
                if ($path !== '/llms.txt') {
                    $link = '- [Website index](' . $indexUrl . '): Public pages.';
                }
            }
        } catch (\Throwable) {
            $notice = t('Could not verify the index path. Check the site configuration.');
        }
        $settings['index_path'] = $path;
        $this->set('indexUrl', $indexUrl);
        $this->set('indexNotice', $notice);
        $this->set('indexLink', $link);
        return $indexUrl;
    }

    private function mode(array $settings): string
    {
        if ($settings['delivery'] === 'direct') {
            return 'direct';
        }
        return $this->app->make('config/database')->get('editorial_markdown::delivery.incremental', false)
            ? 'incremental' : 'stored';
    }

    private function verifierIssue(string $backend): ?string
    {
        if ($backend === 'cli') {
            if (!DashboardExport::available()) {
                return t('Web PHP cannot start the CLI verifier. Check the PHP binary and process permissions.');
            }
            return GuestVerifier::probe('cli') ? null : t('The CLI guest check failed. Check the Concrete CLI installation.');
        }
        if ($backend !== 'fpm' || $this->app->make('config')->get('editorial_markdown_discovery.verifier') !== 'fpm') {
            return t('No private PHP-FPM pool configured. Ask the host to configure a dedicated guest pool.');
        }
        return GuestVerifier::probe('fpm') ? null : t('The private PHP-FPM check failed. Check the pool, socket and verifier configuration.');
    }

    private function storage(array $settings): array
    {
        if (empty($settings['store'])) {
            return [is_writable(dirname(DIR_BASE)), false, null, []];
        }
        try {
            return $this->app->make(ExportStore::class)->diagnostics($settings);
        } catch (\Throwable) {
            return [false, false, null, []];
        }
    }

    private function requirements(array $settings, bool $writable): array
    {
        $checks = $this->checks(['delivery' => 'stored'] + $settings);
        $common = [];
        if (!$checks[t('Primary website address')]) {
            $common[] = t('Set a canonical URL in Sites & Domains.');
        }
        if (!$checks[t('Converter and dependency metadata')]) {
            $common[] = t('Install the converter and its dependency metadata.');
        }
        $stored = $common;
        if (!$checks[t('Pretty URLs')]) {
            $stored[] = t('Enable Pretty URLs in URLs and Redirection.');
        }
        if (!$writable) {
            $stored[] = t('Provide writable private storage outside the web root and check the export manifest.');
        }

        return ['direct' => $common, 'stored' => $stored, 'incremental' => $stored];
    }

    public function view()
    {
        $settings = $this->settings();
        $checks = $this->checks($settings);
        $origin = rtrim((string) $this->app->make('site')->getDefault()->getSiteCanonicalURL(), '/');
        $valid = filter_var($origin, FILTER_VALIDATE_URL) && preg_match('~^https?://[a-z0-9.\[\]:_-]+$~iD', $origin);
        $mode = $this->mode($settings);
        $direct = $mode === 'direct';
        $pagesEnabled = empty($settings['html_only']);
        $indexEnabled = $settings['text_index'] ?? !$direct;
        $prefix = $this->app->make('config')->get('editorial_markdown_discovery.prefix');
        $custom = $mode === 'incremental' && is_string($prefix) && preg_match('~^/(?:[a-z0-9_-]+/)*[a-z0-9_-]+$~D', $prefix);
        $catalogEnabled = ($direct || $custom || !empty($settings['front_catalog'])) && (bool) $this->app->make('config/database')->get('editorial_markdown::delivery.catalog', true);
        foreach (compact('pagesEnabled', 'indexEnabled', 'catalogEnabled') as $key => $value) {
            $this->set($key, $value);
        }
        $this->set('mode', $mode);
        $backend = GuestVerifier::backend();
        [$writable, $pending, $report, $excluded] = $this->storage($settings);
        $issues = $this->requirements($settings, $writable);
        $verifiers = ['cli' => $this->verifierIssue('cli'), 'fpm' => $this->verifierIssue('fpm')];
        if ($verifiers['cli'] && $verifiers['fpm']) {
            $issues['incremental'][] = t('A working PHP CLI or private PHP-FPM guest verifier is required.');
        }
        if ($mode === 'incremental') {
            $checks[t('Selected guest verifier')] = array_key_exists($backend, $verifiers) && $verifiers[$backend] === null;
        }
        $this->set('backend', $backend);
        $this->set('issues', $issues);
        $this->set('verifiers', $verifiers);
        $this->set('canExport', DashboardExport::available());
        $this->set('homeUrl', $pagesEnabled && $valid && !empty($settings['use_sitemap'])
            ? $origin . ($direct ? DirectCatalog::route('/index.md') : '/index.md')
            : null);
        $savedPath = $settings['index_path'] ?? null;
        $availableIndex = $this->indexGuidance($settings);
        $treeUrl = $mode === 'incremental' && $savedPath === DirectCatalog::INDEX && $availableIndex
            ? TreeIndex::rootUrl($origin, $settings) : null;
        $this->set('treeUrl', $treeUrl);
        $this->set('treeEntry', $treeUrl ? TreeIndex::entry($treeUrl) : null);
        $this->set('treeDiscovery', (bool) $this->app->make('config/database')->get('editorial_markdown::delivery.tree_discovery', false));
        $this->set('llmsUrl', $origin . '/llms.txt');
        try {
            $this->set('llmsFree', $valid && $this->available('/llms.txt', $origin));
        } catch (\Throwable) {
            $this->set('llmsFree', false);
        }
        $frontReady = $valid && extension_loaded('sodium') && !empty($settings['catalog_key']);
        $catalog = $catalogEnabled && $valid && extension_loaded('sodium')
            && ($custom ? $this->app->make('config')->get('editorial_markdown_discovery.key') : $frontReady)
            ? $origin . ($custom ? $prefix . '/pages' : DirectCatalog::route(DirectCatalog::PATH)) : null;
        $this->set('catalogUrl', $catalog);
        if ($direct || !$indexEnabled) {
            $index = $direct && $indexEnabled && $frontReady ? $origin . DirectCatalog::route(DirectCatalog::INDEX) : null;
            $this->set('indexUrl', $index);
            $this->set('indexLink', $index ? '- [Website index](' . $index . '): Public pages.'
                : ($catalog ? '- [Page list](' . $catalog . '): Public pages in JSON.' : null));
        }
        if ($direct) {
            $this->set('checks', $checks);
            $this->set('settings', $settings);
            return;
        }
        if (!empty($settings['store'])) {
            $checks[t('Private storage for generated files')] = $writable;
        } else {
            $checks[t('Can create private storage when enabled')] = $writable;
        }
        foreach (compact('settings', 'checks', 'pending', 'report', 'excluded') as $key => $value) {
            $this->set($key, $value);
        }
        if (!empty($settings['incremental']) && $this->app->bound(QueueAdministration::class)) {
            $after = filter_var($this->request->query->get('after'), FILTER_VALIDATE_INT);
            $failedOnly = $this->request->query->get('failed') === '1';
            try {
                $this->set('queue', $this->app->make(QueueAdministration::class)->overview(max(0, (int) $after), $failedOnly));
            } catch (\Throwable) {
                $this->set('queueUnavailable', true);
            }
        }
    }

    public function review()
    {
        $settings = $this->settings();
        $after = filter_var($this->post('boundary'), FILTER_VALIDATE_INT);
        if (!$this->request->isMethod('POST') || $after === false || $after < 0
            || !$this->token->validate('editorial_markdown_review')) {
            throw new AccessDeniedHttpException();
        }
        $batch = $this->post('batch') === '1';
        $skipped = 0;
        $site = $this->app->make('site')->getDefault();
        $source = $this->app->make(ArticleSource::class);
        $items = [];
        $errors = 0;
        $next = null;
        $list = new PageList();
        $list->filterBySite($site);
        $query = $list->deliverQueryObject()->andWhere('p.cID > :boundary')
            ->setParameter('boundary', $after)->orderBy('p.cID', 'ASC');
        if (empty($settings['use_sitemap'])) {
            $query->andWhere('p.cID = :pilot')->setParameter('pilot', (int) ($settings['page_id'] ?? 0));
        }
        // Match PageList's candidate count without loading the entire site.
        $total = $after === 0 ? (int) (clone $query)->resetQueryParts(['groupBy', 'orderBy'])
            ->select('COUNT(DISTINCT p.cID)')->execute()->fetchOne() : null;
        $rows = $query->setMaxResults(26)->execute()->fetchAllAssociative();
        foreach ($rows as $offset => $row) {
            if ($offset === 25) {
                $next = $after;
                break;
            }
            $after = (int) $row['cID'];
            try {
                $page = Page::getByID($after, 'ACTIVE');
                if (!$page || $page->isError() || !$page->isActive() || $page->isAliasPageOrExternalLink()
                    || $page->isInTrash() || $page->isSystemPage() || $page->isMasterCollection()
                    || !$page->getVersionObject()?->isApprovedNow() || $page->getSite()?->getSiteID() !== $site->getSiteID()) {
                    ++$skipped;
                    continue;
                }
                $path = ExportReader::canonicalPath($page->getCollectionPath(), $after, (int) $site->getSiteHomePageID());
                if (!$path || $path === '/index') {
                    ++$skipped;
                    continue;
                }
                $missing = $source->unsupportedBlocks($page, $path, $settings);
                $areaWarning = null;
                if ($source->missedResourceContent($page, $path, $settings)) {
                    $areaWarning = ArticleSource::canChooseResourceContent($settings) && !isset($settings['area_profiles'][$path])
                        ? t('Resource Content contains blocks outside the selected areas. Review Include Resource Content under Publishing.')
                        : t('Resource Content contains blocks outside the selected areas. Review the configured area profile.');
                }
                if ($missing || $areaWarning !== null) {
                    $export = ($path === '/' ? '/index' : $path) . '.md';
                    $route = $settings['delivery'] === 'direct' ? DirectCatalog::route($export) : $export;
                    $items[] = ['name' => $page->getCollectionName(), 'path' => $path, 'blocks' => $missing, 'route' => $route, 'areaWarning' => $areaWarning];
                }
            } catch (\Throwable) {
                ++$errors;
            }
        }
        $review = compact('items', 'next', 'errors', 'skipped', 'total') + ['count' => min(count($rows), 25)];
        if ($batch) {
            $review['visitor'] = !$settings['enabled'] || !empty($settings['html_only'])
                ? t('Markdown is off')
                : null;
            $review['strict'] = ($settings['unsupported_blocks'] ?? 'strict') !== 'tolerant'
                ? t('Withheld by strict mode') : null;
            return new JsonResponse($review, 200, ['Cache-Control' => 'private, no-store']);
        }
        $this->view();
        $this->set('review', $review);
    }

    public function retry()
    {
        $settings = $this->settings();
        $job = filter_var($this->post('job'), FILTER_VALIDATE_INT);
        $revision = filter_var($this->post('revision'), FILTER_VALIDATE_INT);
        if (!$this->request->isMethod('POST') || $settings['delivery'] === 'direct' || empty($settings['incremental']) || !$settings['enabled'] || $job < 1 || $revision < 1
            || !$this->app->bound(QueueAdministration::class)
            || !$this->token->validate('editorial_markdown_retry_' . $job . '_' . $revision)) {
            throw new AccessDeniedHttpException();
        }
        try {
            if ($this->app->make(QueueAdministration::class)->retry($job, $revision)) {
                $this->flash('success', t('Retry queued for the next export worker.'));
            } else {
                $this->flash('warning', t('This job has changed or is no longer eligible for retry.'));
            }
        } catch (\Throwable) {
            $this->error->add(t('Could not queue the retry. Check the queue connection.'));
            $this->view();
            return;
        }
        return $this->buildRedirect($this->action('view'));
    }

    private function configure(array $settings): bool
    {
        $database = $this->app->make('config/database');
        $current = $this->mode($settings);
        $mode = $this->post('delivery_mode') ?: $current;
        if (!in_array($mode, ['direct', 'stored', 'incremental'], true)
            || ($mode !== $current && empty($settings['use_sitemap']))) {
            throw new \RuntimeException();
        }
        $enabled = $this->post('enabled') === '1';
        $direct = $mode === 'direct';
        $incremental = $mode === 'incremental';
        $publishing = $this->post('publishing') === '1';
        $pages = $publishing ? $this->post('pages') === '1' : empty($settings['html_only']);
        $index = $publishing ? $this->post('text_index') === '1' : ($settings['text_index'] ?? !$direct);
        $catalog = $publishing ? $this->post('catalog') === '1'
            : ($this->post('catalog') ?? (string) (int) $database->get('editorial_markdown::delivery.catalog', true)) === '1';
        if ($publishing) {
            $policy = $this->post('unsupported_blocks') ?? $settings['unsupported_blocks'] ?? 'strict';
            if (!in_array($policy, ['strict', 'tolerant'], true)) {
                throw new \RuntimeException('Invalid unsupported block policy.');
            }
            $choice = $this->post('resource_content');
            if ($choice !== null) {
                if (!ArticleSource::canChooseResourceContent($settings) || !in_array($choice, ['0', '1'], true)) {
                    throw new \RuntimeException('Invalid Resource Content selection.');
                }
                if ($choice === '1') {
                    $settings['resource_content'] = true;
                } else {
                    unset($settings['resource_content']);
                }
            }
            $settings['unsupported_blocks'] = $policy;
            $settings['html_only'] = !$pages;
            $settings['text_index'] = $index;
            $settings['front_catalog'] = !$direct && $catalog && !($incremental && $this->app->make('config')->get('editorial_markdown_discovery.prefix'));
            $enabled = $enabled && ($pages || $index || $catalog);
            if ($enabled && ($catalog || ($direct && $index)) && !extension_loaded('sodium')) {
                $this->error->add(t('Ask your host to enable PHP Sodium or turn off the JSON list and on-demand index.'));
                $this->view();
                return false;
            }
        }
        $verifier = $this->post('verifier') ?: GuestVerifier::backend();
        if ($incremental && ($enabled || $mode !== $current)) {
            if (!in_array($verifier, ['cli', 'fpm'], true)
                || $this->verifierIssue($verifier) !== null) {
                $this->error->add(t('The selected guest verifier did not respond correctly. Settings have not changed.'));
                $this->view();
                return false;
            }
        }
        $settings['enabled'] = $enabled;
        $settings['delivery'] = $direct ? 'direct' : 'stored';
        $settings['alternate'] = $pages && $this->post('alternate') === '1';
        if ($mode !== $current || $incremental) {
            $settings['incremental'] = $incremental;
        }
        // An unavailable active mode must still be possible to pause.
        if ($enabled || $mode !== $current) {
            $issues = $this->requirements($settings, $direct || $this->storage($settings)[0]);
            if ($issues[$mode]) {
                $this->error->add(implode(' ', $issues[$mode]));
                $this->view();
                return false;
            }
        }
        if (($direct || !empty($settings['front_catalog']) || ($incremental && $index && $pages)) && $enabled && empty($settings['catalog_key'])) {
            $settings['catalog_key'] = bin2hex(random_bytes(32));
        }
        if (!$direct && $enabled) {
            $settings['index_path'] ??= '/llms-index.txt';
            if ($index) {
                $settings['index_path'] = trim((string) $this->post('index_path'));
                if (!$incremental && $current !== 'direct') {
                    $settings['index_snapshot'] = $this->post('index_snapshot') === '1';
                }
                $origin = (string) $this->app->make('site')->getDefault()->getSiteCanonicalURL();
                $this->app->make(ArticleSource::class)->checkCollision($settings['index_path'], $origin);
                if (!str_ends_with($settings['index_path'], '.txt')) {
                    throw new \RuntimeException();
                }
            }
            if (empty($settings['store'])) {
                $settings['store'] = dirname(DIR_BASE) . '/editorial-markdown-' . bin2hex(random_bytes(12));
                if (!is_writable(dirname(DIR_BASE)) || !mkdir($settings['store'], 0700)) {
                    throw new \RuntimeException();
                }
            }
            if (!$this->app->make(ExportStore::class)->diagnostics($settings)[0]) {
                throw new \RuntimeException();
            }
        }
        if ($enabled && $publishing && $incremental && $index && $pages && $this->post('tree_discovery') === '1'
            && $settings['index_path'] !== DirectCatalog::INDEX) {
            $this->error->add(t('Set the index path to /llms-index.txt to publish both links at /llms.txt.'));
            $this->view();
            return false;
        }
        $discover = $incremental && $pages && $index && ($settings['index_path'] ?? null) === DirectCatalog::INDEX
            && ($publishing ? $this->post('tree_discovery') === '1' : $database->get('editorial_markdown::delivery.tree_discovery', false));
        if ($discover && $enabled) {
            $origin = rtrim((string) $this->app->make('site')->getDefault()->getSiteCanonicalURL(), '/');
            $this->app->make(ArticleSource::class)->checkCollision('/llms.txt', $origin);
            if (!TreeIndex::rootUrl($origin, $settings)) {
                $this->error->add(t('Check Pretty URLs, the primary address and PHP Sodium before publishing /llms.txt.'));
                $this->view();
                return false;
            }
        }
        $this->app->make(Connection::class)->transactional(function () use ($database, $settings, $incremental, $verifier, $enabled, $mode, $current, $catalog, $discover): void {
            $database->save('editorial_markdown::delivery.tree_discovery', $discover);
            $database->save('editorial_markdown::pilot', $settings);
            $database->save('editorial_markdown::delivery.incremental', $incremental);
            if ($incremental && ($enabled || $mode !== $current)) {
                $database->save('editorial_markdown::delivery.verifier', $verifier);
            }
            $database->save('editorial_markdown::delivery.catalog', $catalog);
        });
        $this->flash('success', !$enabled ? t('Delivery disabled.') : ($direct ? t('Direct delivery settings saved.')
            : ($incremental ? t('Run the incremental worker through a complete scan to update the selected pages.') : t('Delivery settings saved. Run an export.'))));
        return true;
    }

    public function save()
    {
        $settings = $this->settings();
        if (!$this->request->isMethod('POST') || !$this->token->validate('editorial_markdown_save')) {
            throw new AccessDeniedHttpException();
        }
        $action = $this->post('operation');
        try {
            if ($action === 'save') {
                return $this->configure($settings) ? $this->buildRedirect($this->action('view')) : null;
            }
            if ($this->mode($settings) !== 'stored') {
                throw new AccessDeniedHttpException();
            }
            $store = $this->app->make(ExportStore::class);
            if ($action === 'export' && $settings['enabled']) {
                if (DashboardExport::run()) {
                    $this->flash('success', t('Export completed. Review the report and check the index as a guest.'));
                } else {
                    $this->flash('warning', t('Could not confirm a complete export. Check the report, Concrete logs and task schedule.'));
                }
            } elseif ($action === 'rebuild' && $settings['enabled']) {
                $store->requestRebuild();
                $this->flash('success', t('Full rebuild requested for the next scheduled CLI export.'));
            } else {
                throw new \RuntimeException();
            }
        } catch (ExportCollision) {
            $this->error->add(t('The requested index path is already in use. Choose a free .txt path. Existing content was not changed.'));
            $this->view();
            $this->set('indexLink', null);
            return;
        } catch (\Throwable) {
            $this->error->add(t('Check the delivery mode, canonical URL and converter. Stored exports also need Pretty URLs, private writable storage and a free .txt path.'));
            $this->view();
            $this->set('indexLink', null);
            return;
        }
        return $this->buildRedirect($this->action('view'));
    }
}
