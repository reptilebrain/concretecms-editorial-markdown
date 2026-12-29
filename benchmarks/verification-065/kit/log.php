<?php

register_shutdown_function(static function () {
    $usage = getrusage();
    $values = [
        PHP_SAPI,
        getmypid(),
        memory_get_peak_usage(true),
        $usage['ru_maxrss'],
        (int) ini_get('opcache.enable_cli'),
        (int) (bool) opcache_get_status(false),
        round(1000 * (microtime(true) - $_SERVER['REQUEST_TIME_FLOAT']), 2),
    ];
    file_put_contents('/tmp/b/m', implode(' ', $values) . "\n", FILE_APPEND | LOCK_EX);
});
