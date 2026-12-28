<?php

declare(strict_types=1);

use Concrete\Package\EditorialMarkdown\Src\EditorialHtml;

// Run separately until #12 and #13 land, with the same optional Core autoloader as editorial-output.php.
define('C5_EXECUTE', true);
$autoload = dirname(__DIR__) . '/dependencies/vendor/autoload.php';
require_once $argv[1] ?? $autoload;
require dirname(__DIR__) . '/editorial_markdown/src/EditorialHtml.php';

$url = 'https://example.test/panel.png';
$image = '<img src="' . $url . '" alt="Panel">';
$md = "![Panel]($url)";
$cases = [
    '12 adjacent' => ["<figure>$image<figcaption>Caption</figcaption></figure>", "$md\n\nCaption"],
    '12 whitespace' => ["<figure>$image \n <figcaption>Caption</figcaption></figure>", "$md\n\nCaption"],
    '12 formatted' => ["<figure>$image<figcaption><strong>Caption</strong></figcaption></figure>", "$md\n\n**Caption**"],
    '12 link' => ["<figure><a href=\"/detail\">$image</a><figcaption>Caption</figcaption></figure>", "[$md](https://example.test/detail)\n\nCaption"],
    '12 no caption' => ["<figure>$image</figure>", $md],
    '13 inline' => ['<p>Install <code><span>example-package</span></code> today.</p>', 'Install `example-package` today.'],
    '13 nested' => ['<code><span><b>one</b> two</span></code>', '`one two`'],
    '13 spaces' => ['<code><span>a  b</span></code>', '`a  b`'],
    '13 entities' => ['<code><span>a &amp; b</span></code>', '`a & b`'],
    '13 ticks' => ['<code><span>a`b</span></code>', '``a`b``'],
    '13 literal' => ['<code>&lt;span&gt;</code>', '`<span>`'],
    '13 fence' => ['<pre><code class="language-php">echo 1;</code></pre>', "```php\necho 1;\n```"],
];
$failures = 0;
foreach ($cases as $name => [$input, $expected]) {
    $parser = new EditorialHtml('https://example.test/post', 'https://example.test');
    $output = EditorialHtml::markdown([
        'title' => 'Test', 'url' => 'https://example.test/post', 'language' => 'en', 'date' => '2026-12-28',
        'author' => '', 'blocks' => [[1, 'content', $parser->content($input)]],
    ], $autoload);
    $actual = explode("\n\n", $output, 4)[3];
    if ($actual !== $expected . "\n") {
        ++$failures;
        fwrite(STDERR, "$name failed: " . json_encode($actual) . "\n");
    }
}
exit($failures ? 1 : 0);
