<?php

declare(strict_types=1);

// Send a guest GET to the disposable web pool, independently of the verification pool.
$root = getcwd();
$uri = $argv[1];
if (PHP_SAPI !== 'cli' || !in_array($uri, ['/index.php?editorial_markdown=example.md', '/example.md'], true)) {
    throw new RuntimeException('Unexpected test URL.');
}
$env = '';
foreach ([
    'SCRIPT_FILENAME' => $root . '/index.php',
    'DOCUMENT_ROOT' => $root,
    'SCRIPT_NAME' => '/index.php',
    'REQUEST_URI' => $uri,
    'QUERY_STRING' => parse_url($uri, PHP_URL_QUERY) ?? '',
    'REQUEST_METHOD' => 'GET',
    'SERVER_PROTOCOL' => 'HTTP/1.1',
    'SERVER_NAME' => '127.0.0.1',
    'HTTP_HOST' => '127.0.0.1:8901',
    'SERVER_PORT' => '8901',
    'REMOTE_ADDR' => '127.0.0.1',
] as $name => $value) {
    if (strlen($value) > 127) {
        throw new RuntimeException('Test path too long.');
    }
    $env .= chr(strlen($name)) . chr(strlen($value)) . $name . $value;
}
$socket = stream_socket_client('unix://' . getenv('MARKDOWN_TEST_DIR') . '/web.sock');
stream_set_timeout($socket, 15);
$record = static fn(int $type, string $body): string => pack('CCnnxx', 1, $type, 1, strlen($body)) . $body;
fwrite($socket, $record(1, pack('nCxxxxx', 1, 0)) . $record(4, $env) . $record(4, '') . $record(5, ''));
$response = '';
do {
    $header = stream_get_contents($socket, 8);
    if (strlen($header) !== 8) {
        throw new RuntimeException('Incomplete FastCGI response.');
    }
    $h = unpack('x/Ctype/x2/nsize/Cpad', $header);
    $body = stream_get_contents($socket, $h['size'] + $h['pad']);
    if ($h['type'] === 6) {
        $response .= substr($body, 0, $h['size']);
    }
} while ($h['type'] !== 3);
fclose($socket);
if (!preg_match('~^Content-Type: text/markdown~mi', $response) || !str_contains($response, 'Dashboard sample.')) {
    throw new RuntimeException('Expected guest Markdown from the web pool.');
}
