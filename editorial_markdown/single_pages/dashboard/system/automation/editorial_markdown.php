<?php

declare(strict_types=1);

use Concrete\Package\EditorialMarkdown\Src\ArticleSource;
use Concrete\Package\EditorialMarkdown\Src\EditorialHtml;

defined('C5_EXECUTE') or die('Access Denied.');

$direct = $settings['delivery'] === 'direct';
$incremental = $mode === 'incremental';
$modes = ['direct' => t('When requested (recommended)'), 'stored' => t('On a schedule'), 'incremental' => t('Update changed pages only')];
$verifierLabels = ['cli' => t('PHP CLI'), 'fpm' => t('Dedicated PHP-FPM pool')];
$enabled = (bool) $settings['enabled'];
$healthy = !in_array(false, $checks, true);
$failed = (int) ($queue['counts']['failed'] ?? 0);
$expanded = isset($review) || !$healthy || !empty($queueUnavailable) || $failed || !empty($queue['after']) || !empty($queue['failedOnly']);
$copy = static function (string $id, string $label): void {
    ?>
    <button type="button" class="btn btn-sm btn-outline-secondary" hidden
        data-markdown-copy="<?= h($id) ?>" data-success="<?= h(t('Copied to clipboard.')) ?>"
        data-manual="<?= h(t('Text selected. Use your device’s Copy command.')) ?>"><?= h($label) ?></button>
    <?php
};
?>
<section class="mb-4" aria-labelledby="markdown-overview">
    <h3 id="markdown-overview"><?= t('Overview') ?></h3>
    <div class="row g-2 mb-3">
        <div class="col-md-4"><dl class="border rounded p-3 h-100 mb-0">
            <dt class="text-muted"><?= t('Publishing') ?></dt>
            <dd class="mb-0 fs-5 <?= $enabled ? 'text-success' : '' ?>"><?= $enabled ? t('Enabled') : t('Disabled') ?></dd>
        </dl></div>
        <div class="col-md-4"><dl class="border rounded p-3 h-100 mb-0">
            <dt class="text-muted"><?= t('Update method') ?></dt>
            <dd class="mb-0 fs-5"><?= $modes[$mode] ?></dd>
        </dl></div>
        <div class="col-md-4"><dl class="border rounded p-3 h-100 mb-0">
            <dt class="text-muted"><?= t('Installation') ?></dt>
            <dd class="mb-0 fs-5 <?= $healthy ? 'text-success' : 'text-danger' ?>"><?= $healthy ? t('All checks passed') : t('Action required') ?></dd>
        </dl></div>
    </div>
    <p><?= t('Selected formats') ?> — <?= h(implode(' · ', array_filter([
        $pagesEnabled ? t('Markdown pages') : null, $indexEnabled ? t('Text index') : null,
        $catalogEnabled ? t('JSON list') : null,
    ])) ?: t('None')) ?></p>
    <?php if (!$healthy) { ?>
        <p class="alert alert-warning"><?= t('Review the checks under Diagnostics.') ?></p>
    <?php } ?>
</section>
<section class="mb-4 border-top pt-3" aria-labelledby="markdown-settings">
    <h3 id="markdown-settings"><?= t('Publishing') ?></h3>
    <form method="post" id="markdown-save" action="<?= h($view->action('save')) ?>">
        <?php $token->output('editorial_markdown_save'); ?>
        <input type="hidden" name="operation" value="save">
        <div class="form-check mb-3">
            <?= $form->checkbox('enabled', '1', $enabled) ?>
            <?= $form->label('enabled', t('Publish the selected formats')) ?>
            <p class="form-text"><?= t('Turn this off to pause everything and keep your choices. Only public pages that visitors can access are eligible.') ?></p>
        </div>
        <input type="hidden" name="publishing" value="1">
        <?php foreach ([
            'pages' => [$pagesEnabled, t('Markdown versions of your pages'), t('Let visitors read a clean text version of each page with Markdown formatting.')],
            'text_index' => [$indexEnabled, t('Website content index'), t('Publish a text list of page titles and links. Links open Markdown when available, otherwise the original web pages.')],
            'catalog' => [$catalogEnabled, t('Page list for apps (JSON)'), t('Give apps a list of public pages in small batches. Leave this off if you only need a readable index.')],
        ] as $field => [$checked, $title, $description]) { ?>
            <div class="form-check mb-3">
                <?= $form->checkbox($field, '1', $checked) ?>
                <?= $form->label($field, $title) ?>
                <p class="form-text"><?= h($description) ?></p>
            </div>
        <?php } ?>
        <div class="form-check mb-3" data-requires="pages">
            <?= $form->checkbox('alternate', '1', $settings['alternate']) ?>
            <?= $form->label('alternate', t('Help apps find Markdown from your web pages')) ?>
            <p class="form-text"><?= t('Only signed-out visitors on eligible pages get the link. Shared cache responses are skipped. Leave this off if your proxy ignores cache rules.') ?></p>
            <?php if (app('config')->get('concrete.cache.pages')) { ?>
                <p class="alert alert-warning"><?= t('Full-page caching is on. Pages served from the cache skip this link. To show it consistently on a specific page, turn off full-page caching for that page and clear its cached copy.') ?></p>
            <?php } ?>
        </div>
        <div class="mb-3">
            <?= $form->label('unsupported_blocks', t('When a block cannot be converted to Markdown')) ?>
            <?= $form->select('unsupported_blocks', [
                'tolerant' => t('Keep the rest of the page and mark missing content (tolerant)'),
                'strict' => t('Withhold the entire page (strict)'),
            ], $settings['unsupported_blocks'] ?? 'strict') ?>
            <p class="form-text"><?= t('This applies to blocks without a converter. Access restrictions and conversion errors still stop publication. A notice alone cannot be published.') ?></p>
        </div>
        <?php if (ArticleSource::canChooseResourceContent($settings)) { ?>
            <div class="mb-3">
                <?= $form->label('resource_content', t('Include Resource Content')) ?>
                <select id="resource_content" name="resource_content" class="form-select" aria-describedby="resource-content-help">
                    <option value="0"<?= !ArticleSource::resourceContentEnabled($settings) ? ' selected' : '' ?>><?= t('Use selected areas only') ?></option>
                    <option value="1"<?= ArticleSource::resourceContentEnabled($settings) ? ' selected' : '' ?>><?= t('Also include Resource Content on Resource pages') ?></option>
                </select>
                <p id="resource-content-help" class="form-text"><?= t('Review the text before enabling this for all Resource pages. Page-specific area profiles take precedence. Guest permissions still apply.') ?></p>
            </div>
        <?php } ?>
        <h3><?= t('Content updates') ?></h3>
        <?php if (!empty($settings['use_sitemap'])) { ?>
            <div class="mb-3">
                <?= $form->label('delivery_mode', t('Update method')) ?>
                <select id="delivery_mode" name="delivery_mode" class="form-select" aria-describedby="markdown-availability">
                    <?php foreach ($modes as $key => $label) { ?>
                        <option value="<?= h($key) ?>"<?= $key === $mode ? ' selected' : '' ?><?= $issues[$key] ? ' disabled' : '' ?>><?= h($issues[$key] ? t('%s (unavailable)', $label) : $label) ?></option>
                    <?php } ?>
                </select>
                <div id="markdown-availability" class="form-text">
                    <?php foreach (array_unique(array_merge(...array_values($issues))) as $reason) { ?>
                        <?php $affected = array_filter($modes, static fn($key) => in_array($reason, $issues[$key], true), ARRAY_FILTER_USE_KEY); ?>
                        <p class="mb-1"><strong><?= h(implode(' / ', $affected)) ?></strong> — <?= h($reason) ?></p>
                    <?php } ?>
                    <p class="mb-1"><?= t('Both background options need a scheduled task on your server. Ask your host if this is available. Dashboard cannot detect external jobs.') ?></p>
                </div>
                <p class="form-text" data-modes="direct"><?= t('Create the selected formats when a visitor asks for them. No worker or private storage needed.') ?></p>
                <p class="form-text" data-modes="stored incremental"><?= t('After changing these settings, run the background tasks before sharing links. Pages may be unavailable until the update finishes.') ?></p>
            </div>
        <?php } ?>
            <div class="mb-3" data-requires="text_index" data-modes="stored incremental">
                <?= $form->label('index_path', t('Web address for the text index (.txt)')) ?>
                <?= $form->text('index_path', $settings['index_path']) ?>
                <p class="form-text"><?= t('Use a free path such as /llms-index.txt. Save and export again after changing it.') ?></p>
                <?php if ($indexNotice) { ?>
                    <p class="alert alert-warning"><?= h($indexNotice) ?></p>
                <?php } ?>
                <?php if (empty($settings['store'])) { ?>
                    <p><?= t('Enabling delivery creates a directory beside the web root. Confirm that it is private and persistent.') ?></p>
                <?php } ?>
            </div>
        <div data-modes="incremental" data-requires="text_index" class="mb-3">
            <div data-requires="pages">
                <strong><?= t('Browse by section') ?></strong>
                <p class="form-text"><?= t('Use /llms-index.txt to offer a section-by-section index with breadcrumbs. Each group checks up to 50 pages. The complete index stays available.') ?></p>
                <?php if ($llmsFree) { ?>
                    <div class="form-check">
                        <?= $form->checkbox('tree_discovery', '1', $treeDiscovery) ?>
                        <?= $form->label('tree_discovery', t('Publish links to both indexes at /llms.txt')) ?>
                        <p class="form-text"><?= t('Optional. No file is written. Leave off if your host already serves /llms.txt.') ?></p>
                    </div>
                <?php } else { ?>
                    <p class="form-text"><?= t('/llms.txt is in use. Copy the section link under Your links into your existing file after testing it.') ?></p>
                <?php } ?>
            </div>
        </div>
        <details class="mb-3" <?= $expanded ? 'open' : '' ?>>
            <summary class="h5" data-server-info="<?= h(t('Server information')) ?>"><?= t('Advanced settings') ?></summary>
            <?php if (!empty($settings['use_sitemap'])) { ?>
            <div id="markdown-verifiers" class="form-text mb-3">
                <strong><?= t('Server support for visitor access checks') ?></strong>
                <?php foreach ($verifierLabels as $key => $label) { ?>
                    <div><?= h($label) ?> — <?= h($verifiers[$key] ?? t('Verified')) ?></div>
                <?php } ?>
            </div>
            <div class="mb-3" data-modes="incremental">
                <?= $form->label('verifier', t('Visitor access checks')) ?>
                <?php
                $selected = $backend;
                if (!$incremental && !empty($verifiers[$backend])) {
                    $selected = array_search(null, $verifiers, true) ?: $backend;
                }
                ?>
                <select id="verifier" name="verifier" class="form-select" aria-describedby="markdown-verifiers">
                    <?php foreach ($verifierLabels as $key => $label) { ?>
                        <option value="<?= h($key) ?>"<?= $key === $selected ? ' selected' : '' ?><?= $verifiers[$key] ? ' disabled' : '' ?>><?= h($verifiers[$key] ? t('%s (unavailable)', $label) : $label) ?></option>
                    <?php } ?>
                </select>
                <p class="form-text"><?= t('Saving tests the selected verifier again. No automatic switching occurs.') ?></p>
                <p><?= t('Schedule the worker and run a complete scan after changing settings. The text index uses the same updates as your pages.') ?></p>
                <code>task:export-editorial-markdown --incremental</code>
            </div>
        <?php } ?>
    <?php if (!$direct) { ?>
        <div class="mb-3" data-requires="text_index" data-modes="stored">
            <?= $form->label('index_snapshot', t('Saved index checks')) ?>
            <?= $form->select('index_snapshot', [t('Live validation'), t('MariaDB snapshot with live fallback')], (int) $settings['index_snapshot'], ['form' => 'markdown-save']) ?>
            <p class="form-text"><?= t('Use snapshots only after reviewing all code, permissions and external inputs. Apply this choice with Save settings.') ?></p>
        </div>
            <?php } ?>
        </details>
        <button class="btn btn-primary" type="submit"><?= t('Save settings') ?></button>
    </form>
</section>
<section class="mb-4 border-top pt-3" aria-labelledby="markdown-links">
    <h3 id="markdown-links"><?= t('Your links') ?></h3>
    <?php if (!$enabled) { ?>
        <p><?= $direct ? t('Turn on publishing and save to see your links.') : t('Turn on publishing, save and run the first export to publish your links.') ?></p>
    <?php } else { ?>
        <p><?= t('Copy a URL into a private window to test it as a guest. Signed-in requests may return a 404.') ?></p>
        <?php if ($mode === 'stored' && !$report) { ?>
            <p><?= t('These addresses require a successful export.') ?></p>
        <?php } ?>
        <?php foreach (['home' => [$homeUrl, t('Home page'), t('Copy home URL')], 'index' => [$indexUrl, t('Website content index'), t('Copy index URL')], 'tree' => [$treeUrl, t('Browse by section'), t('Copy section index URL')], 'catalog' => [$catalogUrl, t('Page list for apps (JSON)'), t('Copy list URL')]] as $key => [$target, $label, $button]) { ?>
            <?php if ($target) { ?>
                <div class="mb-3">
                    <strong class="d-block"><?= h($label) ?></strong>
                    <div class="d-flex flex-wrap gap-2 align-items-center">
                        <a class="text-break" id="markdown-<?= $key ?>" target="_blank" rel="noopener noreferrer" href="<?= h($target) ?>"><?= h($target) ?></a>
                        <?php $copy('markdown-' . $key, $button); ?>
                    </div>
                </div>
            <?php } ?>
        <?php } ?>
        <?php if ($homeUrl) { ?>
            <p class="form-text"><?= t('The home page must have eligible public content. For example, a page at /example uses') ?> <code><?= $direct ? h(\Concrete\Package\EditorialMarkdown\Src\DirectCatalog::route('/example.md')) : '/example.md' ?></code>.</p>
        <?php } ?>
        <?php if ($catalogEnabled && !$catalogUrl) { ?>
            <p><?= extension_loaded('sodium') ? t('Check the canonical URL and save settings to activate the catalogue.') : t('The catalogue requires PHP Sodium. Individual pages remain available.') ?></p>
        <?php } ?>
        <?php if ($treeUrl) { ?>
            <p class="form-text"><?= t('Test the section index after export. The home page and each parent must have public Markdown content.') ?></p>
        <?php } ?>
        <?php if ($treeUrl && $treeDiscovery && $llmsFree) { ?>
            <p><?= t('Both index links are published at') ?> <a href="<?= h($llmsUrl) ?>" target="_blank" rel="noopener noreferrer">/llms.txt</a></p>
        <?php } elseif ($indexLink) { ?>
            <?php if ($treeEntry) { ?>
                <label for="markdown-tree-link" class="form-label"><?= t('Section index entry for /llms.txt') ?></label>
                <textarea id="markdown-tree-link" class="form-control mb-2" rows="2" readonly><?= h($treeEntry) ?></textarea>
                <?php $copy('markdown-tree-link', t('Copy section entry')); ?>
            <?php } ?>
            <label for="markdown-index-link" class="form-label"><?= $treeEntry ? t('Complete index entry for /llms.txt') : t('Optional entry for /llms.txt') ?></label>
            <textarea id="markdown-index-link" class="form-control mb-2" rows="2" readonly><?= h($indexLink) ?></textarea>
            <?php $copy('markdown-index-link', t('Copy entry')); ?>
            <span class="form-text"><?= t('Verify the link before adding it. The package never edits your existing file.') ?></span>
        <?php } ?>
        <p id="markdown-copy-status" role="status" class="mt-2"></p>
    <?php } ?>
</section>
<details class="border rounded p-3" <?= $expanded ? 'open' : '' ?>>
    <summary class="h4"><?= t('Diagnostics') ?></summary>
    <h4 class="mt-3" id="block-review"><?= t('Markdown coverage') ?></h4>
    <p><?= t('Check pages in groups of 25 using saved settings. Affected pages are also checked as a signed-out visitor. Keep this tab open to retain your progress.') ?></p>
    <div id="markdown-review">
        <div data-progress hidden>
            <strong><span data-reviewed>0</span> <?= t('of') ?> <span data-total>0</span> <?= t('pages reviewed') ?> (<span data-percent>0</span>%)</strong>
            <progress class="w-100" max="100" value="0" aria-label="<?= h(t('Review progress')) ?>"></progress>
            <p class="mb-1"><?= t('Last group') ?> <span data-range></span></p>
            <dl class="row gx-0 mt-2 mb-0">
                <?php foreach (['remaining' => t('Pages remaining'), 'affected' => t('Pages to review'), 'skipped' => t('Skipped'), 'errors' => t('Errors')] as $key => $label) { ?>
                    <div class="col-6 col-lg-3 pe-2 text-break"><dt><?= h($label) ?></dt><dd data-<?= $key ?>>0</dd></div>
                <?php } ?>
            </dl>
        </div>
        <p role="status" data-review-status
            data-working="<?= h(t('Checking pages…')) ?>" data-pausing="<?= h(t('Pausing after this group…')) ?>"
            data-paused="<?= h(t('Paused. Continue when ready.')) ?>" data-complete="<?= h(t('Review complete.')) ?>"
            data-failed="<?= h(t('Check interrupted. Try again or reload if your session expired.')) ?>"
            data-warning="<?= h(t('Review complete with errors. Some pages could not be inspected.')) ?>"></p>
        <?php if (isset($review)) { ?>
            <p><?= t('This group of %d pages had %d affected pages, %d skipped and %d errors.', $review['count'], count($review['items']), $review['skipped'], $review['errors']) ?></p>
        <?php } ?>
        <form method="post" class="d-flex flex-wrap gap-2 mb-3" action="<?= h($view->action('review')) ?>#block-review">
            <?php $token->output('editorial_markdown_review'); ?>
            <?php if (!isset($review) || $review['next']) { ?>
                <button type="submit" class="btn btn-primary" name="boundary" value="<?= (int) ($review['next'] ?? 0) ?>"><?= t('Check next 25 pages') ?></button>
            <?php } ?>
            <?php if (!isset($review)) { ?>
                <button type="button" class="btn btn-outline-primary" hidden data-all><?= t('Check all remaining') ?></button>
                <button type="button" class="btn btn-outline-primary" hidden data-pause><?= t('Pause') ?></button>
            <?php } ?>
            <button type="submit" class="btn btn-outline-secondary" name="boundary" value="0" data-reset <?= isset($review) ? '' : 'hidden' ?>><?= t('Start over') ?></button>
        </form>
        <div class="table-responsive" data-results <?= empty($review['items']) ? 'hidden' : '' ?>>
            <table class="table" aria-labelledby="block-review" data-unverified="<?= h(t('Not verified')) ?>" data-omission="<?= h(EditorialHtml::OMISSION) ?>"
                data-partial="<?= h(t('Partially converted')) ?>" data-unavailable="<?= h(t('Unavailable to visitors')) ?>"
                data-other="<?= h(t('No omission notice found')) ?>">
                <thead><tr><th><?= t('Page') ?></th><th><?= t('Blocks and areas to review') ?></th><th><?= t('Markdown for visitors') ?></th></tr></thead>
                <tbody>
                <?php foreach ($review['items'] ?? [] as $item) { ?>
                    <tr>
                        <td><?= h($item['name']) ?><br><small><?= h($item['path']) ?></small></td>
                        <td>
                            <?php if (!empty($item['areaWarning'])) { ?>
                                <div><?= h($item['areaWarning']) ?></div>
                            <?php } ?>
                            <?php foreach ($item['blocks'] as $handle => $name) { ?>
                                <div><?= h($name) ?> <code><?= h($handle) ?></code></div>
                            <?php } ?>
                        </td>
                        <?php if (!$enabled || !$pagesEnabled) { ?>
                            <td><?= t('Markdown is off') ?></td>
                        <?php } elseif ($item['blocks'] && ($settings['unsupported_blocks'] ?? 'strict') !== 'tolerant') { ?>
                            <td><?= t('Withheld by strict mode') ?></td>
                        <?php } else { ?>
                            <td data-guest-check="<?= h($item['route']) ?>"><?= t('Not verified') ?></td>
                        <?php } ?>
                    </tr>
                <?php } ?>
                </tbody>
            </table>
        </div>
    </div>
    <h4 class="mt-3"><?= t('Installation checks') ?></h4>
    <ul>
        <?php foreach ($checks as $label => $ok) { ?>
            <li><?= h($label) ?> — <?= $ok ? t('OK') : t('Check required') ?></li>
        <?php } ?>
    </ul>
    <?php if (!$healthy) { ?>
        <p><?= t('Check the canonical URL in Sites & Domains and verify that the package dependencies are installed.') ?>
            <?php if (!$direct) { ?>
                <?= t('Check Pretty URLs in URLs and Redirection and confirm private storage is writable.') ?>
            <?php } ?>
        </p>
    <?php } ?>
    <?php if ($mode === 'stored') { ?>
        <h4><?= t('Last export') ?></h4>
        <?php if (!$report) { ?>
            <p><?= t('No recorded export yet.') ?></p>
        <?php } else { ?>
            <p><?= h($report['time']) ?> · <?= !empty($report['failed']) ? t('Failed. Check the Concrete log.') : t('Exported %d of %d in %d ms. Ineligible %d, errors %d, withdrawn %d.', $report['exported'], $report['reviewed'], $report['ms'], $report['ineligible'], $report['errors'], $report['revoked']) ?></p>
        <?php } ?>
        <?php if ($pending) { ?>
            <p><?= t('Waiting for the next scheduled CLI export.') ?></p>
        <?php } ?>
        <?php if ($enabled && $canExport) { ?>
            <form method="post" action="<?= h($view->action('save')) ?>">
                <?php $token->output('editorial_markdown_save'); ?>
                <button class="btn btn-outline-primary" name="operation" value="export"><?= t('Run export now') ?></button>
                <span class="form-text"><?= t('Manual exports have a 20-second limit.') ?></span>
            </form>
        <?php } elseif ($enabled) { ?>
            <p><?= t('Manual export requires PHP CLI and process execution. Use the scheduled task on this host.') ?></p>
        <?php } ?>
    <?php } ?>
    <?php if (!$direct) { ?>
        <?php if ($failed) { ?>
            <a class="text-danger" href="#markdown-queue"><?= t('Failed jobs (%d). Review the queue.', $failed) ?></a>
        <?php } ?>
        <?php if (!$pending && $enabled && !$incremental) { ?>
            <form method="post" action="<?= h($view->action('save')) ?>">
                <?php $token->output('editorial_markdown_save'); ?>
                <button class="btn btn-outline-secondary" name="operation" value="rebuild"><?= t('Queue a full rebuild') ?></button>
            </form>
        <?php } ?>
<?php if (!empty($queueUnavailable)) { ?>
    <div class="alert alert-warning"><?= t('Export queue unavailable.') ?></div>
<?php } elseif (isset($queue)) {
    $labels = ['ready' => t('Waiting'), 'active' => t('Running'), 'delayed' => t('Retry scheduled'), 'failed' => t('Failed')];
    $stages = [
        'source' => t('Could not read the page content.'),
        'validation' => t('Could not validate the current export.'),
        'publication' => t('Could not generate or store Markdown.'),
        'dependencies' => t('Could not update page dependencies.'),
        'acknowledgement' => t('Could not commit the job result.'),
    ];
    $url = (string) $view->action('view');
    $separator = str_contains($url, '?') ? '&' : '?';
    ?>
    <section aria-labelledby="markdown-queue">
        <h3 id="markdown-queue"><?= t('Pending updates') ?></h3>
        <div class="row g-2 mb-3">
            <?php foreach ($labels as $key => $label) { ?>
                <div class="col-6 col-lg-3"><div class="border rounded p-3">
                    <?= h($label) ?>
                    <strong class="d-block fs-4" data-queue-count="<?= h($key) ?>"><?= (int) ($queue['counts'][$key] ?? 0) ?></strong>
                </div></div>
            <?php } ?>
        </div>
        <p><?= t('Pending change signals: %d', $queue['signals']) ?>
            · <a href="<?= h($url) ?>"><?= t('All jobs') ?></a>
            · <a href="<?= h($url . $separator . 'failed=1') ?>"><?= t('Failed jobs') ?></a>
        </p>
        <?php if (!$queue['rows']) { ?>
            <p><?= $queue['after'] ? t('No more jobs.') : ($queue['failedOnly'] ? t('No failed jobs.') : t('No queued jobs.')) ?></p>
        <?php } else { ?>
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead><tr>
                        <th scope="col"><?= t('Page') ?></th>
                        <th scope="col"><?= t('Status') ?></th>
                        <th scope="col"><?= t('Attempts') ?></th>
                        <th scope="col"><?= t('Last failure') ?></th>
                        <th scope="col"><?= t('Action') ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($queue['rows'] as $row) { ?>
                        <tr data-queue-page="<?= (int) $row['page'] ?>">
                            <th scope="row"><?= h((string) $row['title']) ?> <small class="text-muted">#<?= (int) $row['page'] ?></small></th>
                            <td>
                                <?= h($labels[$row['state']]) ?>
                                <?php if ($row['state'] === 'delayed') { ?>
                                    <small class="d-block text-muted"><?= h(t('Next attempt from %s', gmdate('Y-m-d H:i:s', (int) $row['due']) . ' UTC')) ?></small>
                                <?php } ?>
                            </td>
                            <td><?= (int) $row['attempts'] ?></td>
                            <td>
                                <?php if (!empty($row['expired'])) { ?>
                                    <?= t('Worker lease expired.') ?>
                                    <small class="d-block text-muted"><?= gmdate('Y-m-d H:i:s', (int) $row['due']) ?> UTC</small>
                                <?php } elseif (!empty($row['failedAt'])) { ?>
                                    <?= h($stages[$row['failureStage']] ?? t('Check the worker log.')) ?>
                                    <small class="d-block text-muted"><?= gmdate('Y-m-d H:i:s', (int) $row['failedAt']) ?> UTC</small>
                                <?php } else { ?>
                                    —
                                <?php } ?>
                            </td>
                            <td>
                                <?php if ($row['state'] === 'failed' && $settings['enabled']) { ?>
                                    <form method="post" action="<?= h($view->action('retry')) ?>">
                                        <?php $token->output('editorial_markdown_retry_' . $row['jobID'] . '_' . $row['revision']); ?>
                                        <input type="hidden" name="job" value="<?= (int) $row['jobID'] ?>">
                                        <input type="hidden" name="revision" value="<?= (int) $row['revision'] ?>">
                                        <button class="btn btn-sm btn-outline-primary" type="submit"><?= t('Queue retry') ?></button>
                                    </form>
                                <?php } ?>
                            </td>
                        </tr>
                    <?php } ?>
                    </tbody>
                </table>
            </div>
            <?php if ($queue['more']) { ?>
                <a href="<?= h($url . $separator . http_build_query(['failed' => (int) $queue['failedOnly'], 'after' => $row['jobID']])) ?>"><?= t('Next 25 jobs') ?></a>
            <?php } ?>
            <p class="form-text"><?= t('Retries run in the background with guest permissions. Refresh this page to see the latest status.') ?></p>
        <?php } ?>
    </section>
    <hr>
<?php } ?>
<?php if ($excluded) { ?>
    <details>
        <summary><?= t('Withheld pages in the active generation') ?></summary>
        <ul>
            <?php foreach ($excluded as $path => $reason) { ?>
                <li><?= h($path) ?> — <?= h($reason) ?></li>
            <?php } ?>
        </ul>
    </details>
<?php } ?>
<?php } ?>
</details>

<?= app('helper/html')->javascript('editorial-markdown.js', 'editorial_markdown') ?>
