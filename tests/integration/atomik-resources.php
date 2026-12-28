<?php

declare(strict_types=1);

// Anonymous, loopback-only assertions against the complete Atomik demo.
$phase = $argv[1] ?? '';
$base = getenv('EDITORIAL_MARKDOWN_WARM_ORIGIN');
if (PHP_SAPI !== 'cli' || $base !== 'http://127.0.0.1:8901' || !in_array($phase, [
    'default', 'direct', 'disabled', 'incremental', 'deny-page', 'restore-page',
    'deny-area', 'restore-area', 'deny-block', 'restore-block', 'removed',
], true)) {
    throw new RuntimeException('Unexpected resource test context.');
}
function requestResource(string $path, int $status): string
{
    global $base;
    $body = @file_get_contents($base . $path, false, stream_context_create(['http' => [
        'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 30,
    ]]));
    if (!is_string($body) || (int) explode(' ', $http_response_header[0] ?? ' 0')[1] !== $status
        || !preg_grep('/^Cache-Control:.*no-store/i', $http_response_header)
        || ($status === 404 && $body !== '')) {
        throw new RuntimeException("Expected $status and no-store for $path");
    }
    return $body;
}

$enabled = !in_array($phase, ['default', 'disabled', 'removed'], true);
$tree = !in_array($phase, ['default', 'direct', 'disabled', 'removed'], true);
requestResource('/resources.md', 404);
$index = requestResource('/llms-index.txt', 200);
$section = $tree ? requestResource('/llms-index.txt?tree=resources', 200) : '';
if (str_contains($section, '[Read page]') || str_contains($section, '/resources.md')) {
    throw new RuntimeException('Unexpected Resource parent document');
}
foreach (['one', 'two', 'three', 'four', 'five', 'six'] as $name) {
    $path = '/resources/resource-' . $name . '.md';
    $visible = $enabled && !($name === 'one' && str_starts_with($phase, 'deny-'));
    $body = requestResource($path, $visible ? 200 : 404);
    if (str_contains($index, $path) !== $visible || ($tree && str_contains($section, $path) !== $visible)) {
        throw new RuntimeException("Index disagreement $path");
    }
    if (!$visible) {
        continue;
    }
    if (!str_contains($body, 'Curabitur dictum luctus nulla ut volutpat')
        || str_contains($body, 'Accordion Item') || str_contains($body, 'Sed consequat lectus eget arcu')
        || str_contains($body, 'Some content is only available')) {
        throw new RuntimeException("Unexpected areas $path");
    }
    $ref = getenv('MARKDOWN_TEST_DIR') . '/resource-' . $name;
    if ($phase === 'direct') {
        if (file_put_contents($ref, hash('sha256', $body)) !== 64) {
            throw new RuntimeException('Missing reference');
        }
    } elseif (file_get_contents($ref) !== hash('sha256', $body)) {
        throw new RuntimeException("Changed document $path");
    }
}
echo "Verified Atomik resources $phase\n";
