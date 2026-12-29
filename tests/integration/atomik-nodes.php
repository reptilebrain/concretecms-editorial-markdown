<?php

declare(strict_types=1);

// Standalone anonymous checks for the disposable Atomik Full installation.
// The operator changes the fixture between invocations, without exporting again.
$phase = $argv[1] ?? '';
$origin = getenv('EDITORIAL_MARKDOWN_WARM_ORIGIN');
if (PHP_SAPI !== 'cli' || $origin !== 'http://127.0.0.1:8901'
    || !in_array($phase, ['initial', 'deny', 'restore', 'withdraw', 'publish', 'exclude', 'include', 'deny-child', 'restore-child'], true)) {
    throw new RuntimeException('Unexpected Atomik test context.');
}
function checkNode(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}
function nodeGet(string $path, ?int $expected): string
{
    global $origin;
    $body = @file_get_contents($origin . $path, false, stream_context_create(['http' => [
        'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 30,
    ]]));
    $status = (int) explode(' ', $http_response_header[0] ?? ' 0')[1];
    if ($expected === null) {
        checkNode(in_array($status, [200, 404], true), "Unexpected home status $status");
        $expected = $status;
    }
    checkNode(
        is_string($body) && (int) explode(' ', $http_response_header[0] ?? ' 0')[1] === $expected,
        "Expected HTTP $expected on $path",
    );
    checkNode((bool) preg_grep('/^Cache-Control:.*no-store/i', $http_response_header), "Cacheable $path");
    checkNode($expected !== 404 || $body === '', "Nonempty 404 on $path");
    return $body;
}

$hidden = in_array($phase, ['deny', 'withdraw', 'exclude'], true);
$childHidden = $phase === 'deny-child';
$tree = '/llms-index.txt?tree=';
// A changed blog grid can invalidate the saved home document. Never reuse its stale trail.
if ($phase === 'initial' || $phase === 'restore-child') {
    $cards = nodeGet('/blog-search.md', 200);
    checkNode(str_contains($cards, '/about/blog/new-product-launch'), 'Blog card missing');
}
if ($hidden || $childHidden) {
    if ($childHidden) {
        nodeGet('/blog-search.md', 404);
        nodeGet('/about/blog/new-product-launch.md', 404);
    }
    $home = nodeGet('/index.md', null);
    if ($home === '') {
        foreach (['@', 'about', 'about/blog'] as $branch) {
            nodeGet($tree . $branch, 404);
        }
        nodeGet('/about/blog.md', 404);
        echo "Verified stale home withheld $phase\n";
        echo "Verified Atomik navigation $phase\n";
        exit(0);
    }
    checkNode(!$childHidden || !str_contains($home, '/about/blog/new-product-launch'), 'Hidden blog card leaked');
}
$about = nodeGet($tree . 'about', 200);
$blog = nodeGet($tree . 'about/blog', $hidden ? 404 : 200);
nodeGet('/about/blog.md', 404);
checkNode(!str_contains($about, '/about/blog.md') && !str_contains($blog, '/about/blog.md'), 'Phantom document');
checkNode(!str_contains($blog, '[Read page]'), 'Read link without a document');
if ($hidden) {
    checkNode(!str_contains($about, 'tree=about/blog') && !str_contains($about, 'Blog'), 'Hidden section leaked');
} else {
    checkNode(str_contains($about, 'Blog · [Explore](<' . $origin . $tree . 'about/blog>)'), 'Missing navigation node');
    checkNode(str_contains($blog, '[About](<' . $origin . $tree . 'about>) > [Blog]('), 'Missing breadcrumb');
    $document = '/about/blog/new-product-launch.md';
    nodeGet($document, $childHidden ? 404 : 200);
    checkNode(str_contains($blog, $document) === !$childHidden, 'Unexpected child access');
    checkNode(substr_count($blog, '.md>)') === ($childHidden ? 5 : 6), 'Unexpected article count');
    $hash = hash('sha256', $about . "\n" . $blog);
    $reference = getenv('MARKDOWN_TEST_DIR') . '/node-reference';
    if ($phase === 'initial') {
        checkNode(file_put_contents($reference, $hash) === 64, 'Cannot save reference');
    } elseif (!$childHidden) {
        checkNode(file_get_contents($reference) === $hash, 'Tree changed after recovery');
    }
}
echo "Verified Atomik navigation $phase\n";
