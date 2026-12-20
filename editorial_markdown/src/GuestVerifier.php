<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

defined('C5_EXECUTE') or die('Access Denied.');

final class GuestVerifier
{
    // Called only inside the independent guest request. Never dispatch recursively.
    public static function evaluate(array $params, int $after, array $ids): array
    {
        if (!$ids || count($ids) > 51) {
            throw new \RuntimeException('Invalid verification window.');
        }
        if (isset($params['document'])) {
            $reader = app(ExportReader::class);
            $path = $params['document'];
            $row = $reader->lookup($path);
            if (!$row || $ids !== [(int) $row['page']] || $reader->verified($ids[0], $path, $row) === null) {
                return [];
            }

            return self::identity($row);
        }
        [$items] = CatalogScan::scan($params, $after, $ids);

        return $items;
    }

    public static function identity(array $row): array
    {
        return [(int) $row['site'], (int) $row['page'], (string) $row['generation'], $row['fingerprint'], $row['digest']];
    }

    public static function recheck(array $params, int $after, array $ids): array
    {
        return self::dispatch(self::backend(), $params, $after, $ids);
    }

    public static function backend(): string
    {
        return app('config/database')->get(
            'editorial_markdown::delivery.verifier',
            app('config')->get('editorial_markdown_discovery.verifier', 'cli'),
        );
    }

    public static function probe(string $backend): bool
    {
        try {
            return self::dispatch($backend, ['probe' => true], 0, []) === self::runtime();
        } catch (\Throwable) {
            return false;
        }
    }

    public static function runtime(): array
    {
        $site = app('site')->getDefault();
        return [(int) $site->getSiteID(), (string) $site->getSiteCanonicalURL(), hash_file('sha256', __FILE__)];
    }

    private static function dispatch(string $backend, array $params, int $after, array $ids): array
    {
        if ($backend === 'fpm') {
            return FpmVerifier::verify($params, $after, $ids);
        }
        if ($backend !== 'cli') {
            throw new \RuntimeException('Unknown guest verifier.');
        }
        $process = proc_open([PHP_BINDIR . '/php', DIR_BASE . '/concrete/bin/concrete', '--no-interaction',
            '--no-ansi', 'c5:exec', dirname(__DIR__) . '/cli/verifyCatalog.php'], [
                ['pipe', 'r'], ['pipe', 'w'], ['file', '/dev/null', 'a'],
            ], $pipes, DIR_BASE);
        if (!is_resource($process)) {
            throw new \RuntimeException('Cannot start guest verification.');
        }
        try {
            $input = json_encode([$params, $after, $ids], JSON_THROW_ON_ERROR);
            if (fwrite($pipes[0], $input) !== strlen($input)) {
                throw new \RuntimeException('Incomplete verification request.');
            }
            fclose($pipes[0]);
            stream_set_blocking($pipes[1], false);
            $deadline = hrtime(true) + 10_000_000_000;
            $out = '';
            while (true) {
                $out .= stream_get_contents($pipes[1], 65536);
                if (strlen($out) > 4_000_000 || hrtime(true) >= $deadline) {
                    throw new \RuntimeException('Guest verification exceeded budget.');
                }
                if (feof($pipes[1])) {
                    $status = proc_get_status($process);
                    if (!$status['running']) {
                        if ($status['exitcode'] !== 0) {
                            throw new \RuntimeException('Guest verification failed.');
                        }
                        break;
                    }
                }
                usleep(5000);
            }
            return json_decode($out, true, 8, JSON_THROW_ON_ERROR)['verified'];
        } finally {
            foreach ($pipes as $pipe) {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
            }
            if (proc_get_status($process)['running']) {
                proc_terminate($process, 9);
            }
            proc_close($process);
        }
    }
}
