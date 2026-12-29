<?php

require __DIR__ . '/metrics.php';

[, $label, $path, $warm, $waves] = $argv;
$multi = curl_multi_init();

for ($i = 0; $i <= $warm + $waves; $i++) {
    $clients = $i > $warm ? 2 : 1;
    $handles = [];
    file_put_contents('/tmp/b/m', '');
    for ($j = 0; $j < $clients; $j++) {
        $h = curl_init("http://127.0.0.1:8901/$path");
        curl_setopt_array($h, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_TIMEOUT => 150,
            CURLOPT_PROXY => '',
        ]);
        $handles[] = $h;
        curl_multi_add_handle($multi, $h);
    }
    $q = sql();
    $u = cpu();
    do {
        curl_multi_exec($multi, $active);
        if ($active) {
            curl_multi_select($multi, 0.2);
        }
    } while ($active);
    $u = cpu() - $u;
    $q = sql() - $q - 1;
    $lat = [];
    foreach ($handles as $h) {
        $s = curl_multi_getcontent($h);
        $r = curl_getinfo($h);
        $body = substr($s, $r['header_size']);
        $hdr = substr($s, 0, $r['header_size']);
        $lat[] = round($r['total_time'] * 1000, 3);
        if ($r['http_code'] !== 200 || !$body || ($path !== 'station-1' && !str_contains(strtolower($hdr), 'no-store'))) {
            throw new RuntimeException("Unexpected response for $label $path $i " . $r['http_code']);
        }
        if (str_starts_with($path, 'station-') && !str_contains($body, 'Station sample 1.')) {
            throw new RuntimeException('Invalid article');
        }
        $count = match (true) {
            $path === 'markdown/pages' => count(json_decode($body, true, 512, JSON_THROW_ON_ERROR)['results']),
            str_starts_with($path, 'llms') => substr_count($body, '.md>'),
            default => 1,
        };
        curl_multi_remove_handle($multi, $h);
    }
    $samples = file('/tmp/b/m', FILE_IGNORE_NEW_LINES);
    $kind = $i === 0 ? 'cold' : ($clients === 2 ? 'pair' : 'warm');
    echo json_encode([$label, $path, $kind, $lat, $u, $q, $count, strlen($body), $samples], JSON_THROW_ON_ERROR) . "\n";
}
