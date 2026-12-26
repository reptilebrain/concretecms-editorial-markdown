<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

use Concrete\Core\User\User;

defined('C5_EXECUTE') or die('Access Denied.');

final class ExportStore
{
    public function __construct(private ArticleSource $source, private IndexRevision $indexRevision) {}

    public function build(bool $dryRun, bool $rebuild): string
    {
        if (PHP_SAPI !== 'cli' || app(User::class)->isRegistered()) {
            throw new \RuntimeException('Run the export Task through an anonymous CMS CLI process.');
        }
        $started = microtime(true);
        $settings = $this->source->settings();
        if (empty($settings['enabled'])) {
            return 'Markdown delivery disabled. Export skipped.';
        }
        $directory = $this->directory($settings);
        $lock = $this->lock($directory, 'build.lock', LOCK_EX | LOCK_NB);
        if (!$lock) {
            app('log')->info('Editorial Markdown skipped: another build holds the lock.');
            return 'Markdown export skipped because the lock is held.';
        }
        $request = $directory . '/rebuild.request';
        $pending = !$dryRun && is_file($request);
        $rebuild = $rebuild || $pending;
        try {
            $previous = $this->manifest($directory);
            $previousPages = $previous['pages'] ?? [];
            $inventory = $this->source->inventory($settings);
            $manifest = ['pages' => [], 'excluded' => []];
            $counts = array_fill_keys(['new', 'changed', 'unchanged', 'revoked', 'ineligible', 'errors'], 0);
            $files = [];
            $bytes = 0;
            foreach ($inventory as $path => $selection) {
                try {
                    $source = $this->source->read($selection);
                    if (!$source) {
                        $manifest['excluded'][$path] = 'Page or editorial content not available to guests.';
                        ++$counts['ineligible'];
                        continue;
                    }
                    $old = $previousPages[$path] ?? null;
                    $name = hash('sha256', $path) . (empty($settings['html_only']) ? '.md' : '.json');
                    $oldBody = null;
                    if (!$rebuild && $old && $old['fingerprint'] === $source['fingerprint']) {
                        $oldBody = $this->verifiedBody($directory, $previous, $name, $old['hash']);
                    }
                    $body = $oldBody ?? self::payload($source, $settings);
                    $hash = hash('sha256', $body);
                    $manifest['pages'][$path] = [
                        'fingerprint' => $source['fingerprint'], 'hash' => $hash,
                        'url' => $source['url'], 'title' => $source['title'],
                    ];
                    $files[$name] = $body;
                    $bytes += strlen($body);
                    ++$counts[!$old ? 'new' : ($old['hash'] === $hash ? 'unchanged' : 'changed')];
                } catch (\Throwable $error) {
                    $manifest['excluded'][$path] = $error->getMessage();
                    app('log')->warning('Editorial Markdown withheld ' . $path . ': ' . $error->getMessage());
                    ++$counts['errors'];
                }
            }
            $counts['revoked'] = count(array_diff_key($previousPages, $manifest['pages']));
            $manifest['hashes'] = array_map(static fn($body) => hash('sha256', $body), $files);
            if (!$dryRun && ($manifest['pages'] !== $previousPages
                || $manifest['hashes'] !== ($previous['hashes'] ?? null)
                || $manifest['excluded'] !== ($previous['excluded'] ?? null)
                || !$this->allFilesValid($directory, $previous, $manifest['hashes']))) {
                $this->publish($directory, $manifest, $files, $previous, $settings, $inventory);
            }
            $report = [
                'reviewed' => count($inventory), 'exported' => count($manifest['pages']), 'dry_run' => $dryRun,
            ] + $counts + ['bytes' => $bytes, 'ms' => (int) round((microtime(true) - $started) * 1000)];
            $line = 'Editorial Markdown ' . json_encode($report, JSON_THROW_ON_ERROR);
            if (!$dryRun) {
                $this->record($directory, $report);
                if ($pending) {
                    @unlink($request);
                }
            }
            app('log')->info($line);
            return $line;
        } catch (\Throwable $error) {
            if (!$dryRun) {
                $this->record($directory, ['failed' => true]);
            }
            throw $error;
        } finally {
            fclose($lock);
        }
    }

    private function record(string $directory, array $report): void
    {
        $file = $directory . '/report.json';
        if (@file_put_contents($file . '.tmp', json_encode(['time' => gmdate('c')] + $report)) === false
            || !@rename($file . '.tmp', $file)) {
            app('log')->warning('Editorial Markdown could not update the build report.');
        }
    }

    public function requestRebuild(): void
    {
        $directory = $this->directory($this->source->settings());
        $lock = $this->lock($directory, 'build.lock', LOCK_EX | LOCK_NB);
        if (!$lock) {
            throw new \RuntimeException('A build is running.');
        }
        try {
            $this->write($directory . '/rebuild.request', 'rebuild');
        } finally {
            fclose($lock);
        }
    }

    public function diagnostics(array $settings): array
    {
        $directory = $this->directory($settings);
        $report = json_decode((string) @file_get_contents($directory . '/report.json'), true);
        $excluded = [];
        foreach ($this->manifest($directory)['excluded'] ?? [] as $path => $reason) {
            $excluded[$path] = preg_match('/^Unsupported editorial block: [a-z0-9_]+$/D', $reason)
                || $reason === 'Page or editorial content not available to guests.'
                ? $reason : 'Export failed. Check the private Concrete log.';
        }
        return [is_writable($directory), is_file($directory . '/rebuild.request'), $report, $excluded];
    }

    public function read(string $path): ?string
    {
        return $this->validated($path, false);
    }

    public function canList(string $path): bool
    {
        return $this->validated($path, true) !== null;
    }

    private function validated(string $path, bool $listing): ?string
    {
        $settings = $this->source->settings();
        if (empty($settings['enabled'])) {
            return null;
        }
        $isIndex = $path === $settings['index_path'];
        if ($isIndex ? !($settings['text_index'] ?? true) : !$listing && !empty($settings['html_only'])) {
            return null;
        }
        if (app('config/database')->get('editorial_markdown::delivery.incremental', false)) {
            if ($isIndex) {
                return $this->incrementalIndex(!empty($settings['html_only']));
            }
            $reader = app(ExportReader::class);
            return $listing ? ($reader->canList($path) ? '' : null) : $reader->read($path);
        }
        $directory = $this->directory($settings);
        $lock = $this->lock($directory, 'lock', LOCK_SH);
        $candidates = [];
        try {
            $manifest = $this->manifest($directory);
            if (!$manifest || empty($manifest['pages'])) {
                return null;
            }
            $required = $isIndex ? $manifest['pages'] : array_intersect_key($manifest['pages'], [$path => true]);
            foreach ($required as $export => $entry) {
                $name = hash('sha256', $export) . (empty($settings['html_only']) ? '.md' : '.json');
                $body = $this->verifiedBody($directory, $manifest, $name, $entry['hash']);
                if ($body !== null) {
                    $candidates[$export] = [$entry, $isIndex ? null : $body];
                }
            }
        } finally {
            fclose($lock);
        }

        $revision = $isIndex ? $this->indexRevision->read($settings) : null;
        $available = hash('sha256', serialize(array_keys($candidates)));
        if ($revision !== null) {
            $cached = $this->readIndexSnapshot($directory, $manifest['generation'], $revision, $available, $candidates);
            if ($cached !== null) {
                return $cached ? $this->index(app('site')->getDefault()->getSiteName(), $cached, !empty($settings['html_only'])) : null;
            }
        }

        $pages = [];
        $cacheable = true;
        foreach ($candidates as $export => [$entry, $body]) {
            try {
                $selection = $this->source->exportSettings($export, $settings);
                $source = $selection ? $this->source->read($selection, published: [
                    'fingerprint' => $entry['fingerprint'], 'digest' => $entry['hash'],
                ]) : null;
            } catch (\Throwable $error) {
                $cacheable = false;
                app('log')->warning('Editorial Markdown withheld ' . $export . ': ' . $error->getMessage());
                continue;
            }
            if (!$source || $source['title'] !== $entry['title'] || $source['url'] !== $entry['url']) {
                continue;
            }
            if (!$isIndex) {
                return $body;
            }
            $pages[$export] = $entry;
        }
        if ($revision !== null) {
            $currentRevision = $this->indexRevision->read($settings);
            if ($currentRevision !== $revision) {
                // A concurrent request or warmer may have already verified the new revision.
                $pages = $currentRevision === null ? null
                    : $this->readIndexSnapshot($directory, $manifest['generation'], $currentRevision, $available, $candidates);
                if ($pages === null) {
                    throw new IndexUnavailable('The export index changed during verification.');
                }
            } elseif ($cacheable) {
                $this->writeIndexSnapshot($directory, $manifest['generation'], $revision, $available, $pages);
            }
        }
        return $pages ? $this->index(app('site')->getDefault()->getSiteName(), $pages, !empty($settings['html_only'])) : null;
    }

    private function incrementalIndex(bool $htmlOnly): ?string
    {
        $pages = [];
        $after = 0;
        try {
            // Reserve one slot for the lookahead within the 50-ID FPM path window.
            $limit = GuestVerifier::backend() === 'fpm' ? 49 : 25;
            do {
                // Consume the lookahead row too. The cursor advances even across withheld pages.
                [$items, $after, $more] = CatalogScan::verified(['limit' => $limit], $after);
                foreach ($items as $item) {
                    $pages[parse_url($item['markdown'], PHP_URL_PATH)] = $item;
                }
            } while ($more);
        } catch (\Throwable $error) {
            throw new IndexUnavailable('Could not verify the incremental index.', 0, $error);
        }
        return $pages ? $this->index(app('site')->getDefault()->getSiteName(), $pages, $htmlOnly) : null;
    }

    private function readIndexSnapshot(string $directory, string $generation, string $revision, string $available, array $candidates): ?array
    {
        $snapshot = json_decode((string) @file_get_contents($directory . '/index-snapshot.json'), true);
        if (($snapshot['revision'] ?? null) !== $revision || ($snapshot['generation'] ?? null) !== $generation
            || ($snapshot['available'] ?? null) !== $available
            || !is_array($snapshot['paths'] ?? null) || array_diff_key($snapshot['paths'], $candidates)) {
            return null;
        }
        $pages = [];
        $origin = rtrim((string) app('site')->getDefault()->getSiteCanonicalURL(), '/');
        foreach ($candidates as $path => [$entry]) {
            try {
                $this->source->checkCollision($path, $origin);
            } catch (\Throwable) {
                return null;
            }
            if (isset($snapshot['paths'][$path])) {
                $pages[$path] = $entry;
            }
        }
        return $pages;
    }

    private function writeIndexSnapshot(string $directory, string $generation, string $revision, string $available, array $pages): void
    {
        $temporary = @tempnam($directory, 'index-snapshot-');
        if ($temporary === false) {
            return;
        }
        try {
            $this->write($temporary, json_encode([
                'generation' => $generation,
                'revision' => $revision,
                'available' => $available,
                'paths' => array_fill_keys(array_keys($pages), true),
            ], JSON_THROW_ON_ERROR));
            @rename($temporary, $directory . '/index-snapshot.json');
        } catch (\Throwable) {
            // A failed optimization must not affect live delivery.
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }

    public static function payload(array $source, array $settings): string
    {
        return !empty($settings['html_only'])
            ? json_encode([$source['title'], $source['url']], JSON_THROW_ON_ERROR)
            : EditorialHtml::markdown($source, $settings['autoload']);
    }

    private function index(string $site, array $pages, bool $htmlOnly): string
    {
        $lines = ['# ' . EditorialHtml::label($site), '', $htmlOnly ? '> Published pages.' : '> Editorial Markdown for published pages.', '', '## Pages', ''];
        foreach ($pages as $path => $entry) {
            $origin = rtrim($entry['url'], '/');
            $url = $htmlOnly ? $entry['url'] : ($path === '/index.md' ? $origin . '/index.md' : $origin . '.md');
            $lines[] = '- [' . EditorialHtml::label($entry['title']) . '](<' . $url . '>)';
        }
        return implode("\n", $lines) . "\n";
    }

    private function publish(string $directory, array $manifest, array $files, ?array $previous, array $settings, array $inventory): void
    {
        $generation = 'g-' . bin2hex(random_bytes(12));
        $staging = $directory . '/' . $generation;
        if (!mkdir($staging, 0700)) {
            throw new \RuntimeException('Cannot stage Markdown generation.');
        }
        $published = false;
        try {
            foreach ($files as $name => $body) {
                $this->write($staging . '/' . $name, $body);
                if (($previous['hashes'][$name] ?? '') === $manifest['hashes'][$name]) {
                    $mtime = @filemtime($directory . '/' . $previous['generation'] . '/' . $name);
                    if ($mtime !== false) {
                        touch($staging . '/' . $name, $mtime);
                    }
                }
            }
            $manifest['generation'] = $generation;
            $this->write($staging . '/manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR));
            app('cache/request')->flush();
            if ($this->source->settings() !== $settings || $this->source->inventory($settings) !== $inventory) {
                throw new \RuntimeException('Sitemap or settings changed during generation; retry on the next run.');
            }
            foreach ($manifest['pages'] as $path => $entry) {
                $current = $this->source->read($inventory[$path]);
                if (($current['fingerprint'] ?? null) !== $entry['fingerprint']) {
                    throw new \RuntimeException('Editorial source changed during generation; retry on the next run.');
                }
            }
            $this->write($staging . '/pointer', $generation);
            $lock = $this->lock($directory, 'lock', LOCK_EX);
            try {
                if (!rename($staging . '/pointer', $directory . '/active')) {
                    throw new \RuntimeException('Cannot activate Markdown generation.');
                }
                $published = true;
                foreach (glob($directory . '/g-*', GLOB_ONLYDIR) ?: [] as $old) {
                    if ($old !== $staging && preg_match('~^g-[a-f0-9]{24}$~D', basename($old))) {
                        $this->cleanup($old);
                    }
                }
            } finally {
                fclose($lock);
            }
        } finally {
            if (!$published) {
                $this->cleanup($staging);
            }
        }
    }

    public function directory(array $settings): string
    {
        $directory = realpath($settings['store'] ?? '');
        $webRoot = realpath(DIR_BASE);
        if (!$directory || !$webRoot || $directory === $webRoot || str_starts_with($directory, $webRoot . '/')) {
            throw new \RuntimeException('Markdown needs a private directory outside the web root.');
        }
        return $directory;
    }

    private function lock(string $directory, string $name, int $mode)
    {
        $handle = fopen($directory . '/' . $name, 'c+');
        if (!$handle) {
            throw new \RuntimeException('Cannot open Markdown lock.');
        }
        if (!flock($handle, $mode)) {
            fclose($handle);
            if ($mode & LOCK_NB) {
                return null;
            }
            throw new \RuntimeException('Cannot acquire Markdown lock.');
        }
        return $handle;
    }

    private function manifest(string $directory): ?array
    {
        if (!is_file($directory . '/active')) {
            return null;
        }
        $generation = file_get_contents($directory . '/active');
        if (!is_string($generation) || !preg_match('~^g-[a-f0-9]{24}$~D', $generation)) {
            throw new \RuntimeException('Invalid active export pointer.');
        }
        $manifest = json_decode(file_get_contents($directory . '/' . $generation . '/manifest.json'), true, 16, JSON_THROW_ON_ERROR);
        if (($manifest['generation'] ?? null) !== $generation || !is_array($manifest['hashes'] ?? null)) {
            throw new \RuntimeException('Invalid export manifest.');
        }
        return $manifest;
    }

    private function verifiedBody(string $directory, array $manifest, string $name, string $hash): ?string
    {
        $path = $directory . '/' . $manifest['generation'] . '/' . $name;
        $body = is_file($path) ? file_get_contents($path) : false;
        return is_string($body) && hash('sha256', $body) === $hash ? $body : null;
    }

    private function allFilesValid(string $directory, ?array $manifest, array $hashes): bool
    {
        foreach ($hashes as $name => $hash) {
            if (!$manifest || $this->verifiedBody($directory, $manifest, $name, $hash) === null) {
                return false;
            }
        }
        return true;
    }

    private function write(string $path, string $body): void
    {
        if (file_put_contents($path, $body) !== strlen($body) || !chmod($path, 0600)) {
            throw new \RuntimeException('Cannot write private Markdown export file.');
        }
    }

    private function cleanup(string $directory): void
    {
        foreach (scandir($directory) ?: [] as $name) {
            if (preg_match('~^(?:[a-f0-9]{64}\.(?:md|json)|article\.md|llms\.txt|manifest\.json|pointer)$~D', $name)) {
                unlink($directory . '/' . $name);
            }
        }
        rmdir($directory);
    }
}
