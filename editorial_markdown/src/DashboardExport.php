<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

defined('C5_EXECUTE') or die('Access Denied.');

final class DashboardExport
{
    public static function available(): bool
    {
        return function_exists('proc_open') && function_exists('proc_get_status')
            && function_exists('proc_terminate') && function_exists('proc_close')
            && function_exists('is_executable') && is_executable(PHP_BINDIR . '/php');
    }

    // Never generate guest content in the administrator's session.
    public static function run(): bool
    {
        if (!self::available()) {
            return false;
        }
        $process = proc_open([PHP_BINDIR . '/php', DIR_BASE . '/concrete/bin/concrete', '--no-interaction',
            '--no-ansi', 'task:export-editorial-markdown'], [
                ['file', '/dev/null', 'r'], ['pipe', 'w'], ['file', '/dev/null', 'a'],
            ], $pipes, DIR_BASE);
        if (!is_resource($process)) {
            return false;
        }
        try {
            if (!stream_set_blocking($pipes[1], false)) {
                return false;
            }
            $deadline = hrtime(true) + 20_000_000_000;
            $out = '';
            do {
                $out .= stream_get_contents($pipes[1], 65536);
                if (strlen($out) > 65536 || hrtime(true) >= $deadline) {
                    return false;
                }
                $status = proc_get_status($process);
                if (!$status['running']) {
                    $out .= stream_get_contents($pipes[1], 65536);
                    if ($status['exitcode'] !== 0 || !preg_match('/Editorial Markdown (\{[^\r\n]+\})/', $out, $match)) {
                        return false;
                    }
                    $report = json_decode($match[1], true);
                    return ($report['dry_run'] ?? null) === false && ($report['errors'] ?? null) === 0;
                }
                usleep(20000);
            } while (true);
        } finally {
            fclose($pipes[1]);
            if (proc_get_status($process)['running']) {
                proc_terminate($process, 9);
            }
            proc_close($process);
        }
    }
}
