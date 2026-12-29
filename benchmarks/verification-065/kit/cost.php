<?php

require __DIR__ . '/metrics.php';

$command = ['concrete/bin/concrete', '--no-interaction', '--no-ansi', 'c5:exec', '/suite/noop.php'];
$cases = [
    'empty' => ['-r', ';'],
    'empty-bare' => ['-n', '-r', ';'],
    'autoload' => ['-r', 'require "../vendor/autoload.php";'],
    'bootstrap' => $command,
    'bootstrap-op' => ['-d', 'opcache.enable_cli=1', ...$command],
];

foreach (range(1, 10) as $round) {
    foreach ($cases as $type => $args) {
        $q = sql();
        $u = cpu();
        $t = hrtime(true);
        $proc = proc_open([PHP_BINARY, ...$args], [
            ['file', '/dev/null', 'r'],
            ['file', '/dev/null', 'w'],
            ['file', '/tmp/b/err', 'a'],
        ], $pipes);
        if (proc_close($proc) !== 0) {
            throw new RuntimeException($type);
        }
        echo implode(',', [$argv[1], $round, $type, (hrtime(true) - $t) / 1e6, (cpu() - $u) / 1000, sql() - $q - 1]) . "\n";
    }
}
