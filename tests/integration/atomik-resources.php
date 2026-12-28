<?php

declare(strict_types=1);

// Anonymous, loopback-only assertions against the complete Atomik demo.
$phase = $argv[1] ?? '';
$base = getenv('EDITORIAL_MARKDOWN_WARM_ORIGIN');
if (PHP_SAPI !== 'cli' || $base !== 'http://127.0.0.1:8901' || !in_array($phase, [
    'default', 'direct', 'disabled', 'incremental', 'deny-page', 'restore-page',
    'deny-area', 'restore-area', 'deny-block', 'restore-block', 'removed', 'refreshed',
], true)) {
    throw new RuntimeException('Unexpected resource test context.');
}
function requestResource(string $path, int $status): string
{
    global $base, $phase;
    $body = @file_get_contents($base . $path, false, stream_context_create(['http' => [
        'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 30,
    ]]));
    $actual = (int) explode(' ', $http_response_header[0] ?? ' 0')[1];
    $noStore = (bool) preg_grep('/^Cache-Control:.*\bno-store\b/i', $http_response_header ?? []);
    $bytes = is_string($body) ? strlen($body) : -1;
    $line = sprintf("Resource HTTP %s %s %d %d %d", $phase, $path, $actual, $noStore, $bytes);
    echo $line . PHP_EOL;
    if (!is_string($body) || $actual !== $status || !$noStore || ($status === 404 && $body !== '')) {
        throw new RuntimeException("Expected $status and no-store for $path");
    }
    return $body;
}

function documentLinks(string $body): array
{
    global $base;
    preg_match_all('~\]\(<?' . preg_quote($base, '~') . '(/[a-zA-Z0-9_./-]+\.md)>?\)~', $body, $matches);
    return $matches[1];
}

$afterRemoval = in_array($phase, ['removed', 'refreshed'], true);
$enabled = !$afterRemoval && !in_array($phase, ['default', 'disabled'], true);
$tree = $enabled && $phase !== 'direct';
requestResource('/resources.md', 404);
$visibility = [];
foreach (['one', 'two', 'three', 'four', 'five', 'six'] as $name) {
    $path = '/resources/resource-' . $name . '.md';
    $visible = $enabled && !($name === 'one' && str_starts_with($phase, 'deny-'));
    $body = requestResource($path, $visible ? 200 : 404);
    $visibility[$path] = $visible;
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
$index = requestResource('/llms-index.txt', 200);
$section = $tree ? requestResource('/llms-index.txt?tree=resources', 200) : '';
if (str_contains($section, '[Read page]') || str_contains($section, '/resources.md')) {
    throw new RuntimeException('Unexpected Resource parent document');
}
foreach ($visibility as $path => $visible) {
    if (str_contains($index, $path) !== $visible || ($tree && str_contains($section, $path) !== $visible)) {
        throw new RuntimeException("Index disagreement $path");
    }
}
if ($afterRemoval) {
    $reference = json_decode(file_get_contents(getenv('MARKDOWN_TEST_DIR') . '/enabled.json'), true, 512, JSON_THROW_ON_ERROR);
    $expected = array_values(array_diff($reference['listed'], array_keys($visibility)));
    $actual = documentLinks($index);
    sort($expected);
    sort($actual);
    if (count($expected) !== 12 || $actual !== $expected) {
        throw new RuntimeException('Unexpected remaining index membership');
    }
    foreach ($expected as $url) {
        $path = $url === '/index.md' ? '/' : substr($url, 0, -3);
        if (hash('sha256', requestResource($url, 200)) !== $reference['rows'][$path][10]) {
            throw new RuntimeException("Document changed $url");
        }
    }
    $root = '/llms-index.txt?tree=';
    $home = requestResource($root . '@', 200);
    $about = requestResource($root . 'about', 200);
    $blog = requestResource($root . 'about/blog', 200);
    $articles = documentLinks($blog);
    sort($articles);
    if (!str_contains($home, 'tree=about>)') || !str_contains($about, 'tree=about/blog>)')
        || count($articles) !== 6 || str_contains($blog, '/about/blog.md')
        || $articles !== array_values(preg_grep('~^/about/blog/~', $expected))) {
        throw new RuntimeException('Blog navigation changed');
    }
}
echo "Verified Atomik resources $phase\n";
