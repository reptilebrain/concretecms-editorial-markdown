<?php

declare(strict_types=1);

namespace Concrete\Core\Entity\File {
    final class Version
    {
        public function getTitle(): string
        {
            return 'Approved image title';
        }
        public function getDescription(): string
        {
            return 'Approved image description.';
        }
        public function getFileID(): int
        {
            return 12;
        }
        public function getURL(): string
        {
            return '/application/files/demo/original.jpg';
        }
        public static bool $approved = true;

        public function isApproved(): bool
        {
            return self::$approved;
        }
        public function getFileVersionID(): int
        {
            return 3;
        }
        public function getFileName(): string
        {
            return 'original.jpg';
        }
        public function getSize(): int
        {
            return 100;
        }

        public function getAttribute(string $handle): ?string
        {
            return match ($handle) {
                'editorial_creator' => 'Image Creator',
                'caption_alt' => 'Stored fallback alternative text.',
                default => null,
            };
        }
    }
}

namespace Concrete\Core\File {
    final class File
    {
        public const UUID = 'a0ab1234-1234-4123-a123-123456789abc';

        public static function getByUUID(string $uuid): ?self
        {
            return $uuid === self::UUID ? new self() : null;
        }

        public static function getByID(int $id): ?self
        {
            return $id === 12 ? new self() : null;
        }

        public function getApprovedVersion(): \Concrete\Core\Entity\File\Version
        {
            return new \Concrete\Core\Entity\File\Version();
        }
    }
}

namespace Concrete\Core\Permission {
    final class Checker
    {
        public static int $checks = 0;
        public static bool $allowed = true;

        public function __construct(\Concrete\Core\File\File $file) {}
        public function canViewFile(): bool
        {
            ++self::$checks;
            return self::$allowed;
        }
    }
}

namespace Concrete\Core\Database\Connection {
    final class Connection
    {
        public function fetchAllAssociative(string $query, array $parameters): array
        {
            if ($parameters === [17] && str_contains($query, 'btGalleryEntries')) {
                return [['fID' => 12, 'caption' => 'Gallery <label>', 'hover' => 'Hover label']];
            }
            if ($parameters === [17] && str_contains($query, 'btImageSliderEntries')) {
                return [['fID' => 12, 'title' => 'Slide', 'description' => '<p>Slide body</p>',
                    'internalLinkCID' => 0, 'linkURL' => 'javascript:alert(1)']];
            }
            if ($parameters !== [17] || !str_contains($query, 'btFaqEntries')) {
                throw new \LogicException('Unexpected FAQ query.');
            }
            return [
                ['title' => 'First question', 'description' => '<p>Answer</p>'],
                ['title' => '', 'linkTitle' => 'Guide', 'description' => '<a href="{CCM:FID_DL_12}">Download</a>'],
            ];
        }
    }
}

namespace Concrete\Core\Block {
    final class Block
    {
        public function __construct(public readonly string $template, private string $handle = '', private ?object $controller = null) {}
        public function getBlockID(): int
        {
            return 17;
        }

        public function getBlockTypeHandle(): string
        {
            return $this->handle;
        }
        public function getController(): object
        {
            return $this->controller;
        }

        public function getBlockFilename(): string
        {
            return 'byline.php';
        }
    }
}

namespace Concrete\Core\Block\View {
    final class BlockViewTemplate
    {
        public function __construct(private readonly \Concrete\Core\Block\Block $block) {}
        public function getTemplate(): string
        {
            return $this->block->template;
        }
    }
}

namespace Concrete\Core\Page {
    final class PageList
    {
        public int $limit = 0;
        public array $checked = [];

        public function getQueryObject(): self
        {
            return $this;
        }

        public function setMaxResults(int $limit): void
        {
            $this->limit = $limit;
        }

        public function executeGetResults(): array
        {
            return array_slice([7, 3, 5, 2, 1], 0, $this->limit);
        }

        public function getResult(int $id): ?object
        {
            $this->checked[] = $id;
            return $id === 3 ? null : (object) ['id' => $id];
        }
    }

    final class Page
    {
        public function __construct(private string $attribute = '', private int $owner = 7, private string $type = 'article') {}
        public function getCollectionTypeHandle(): string
        {
            return $this->type;
        }
        public function getAttribute(string $handle): string
        {
            return in_array($handle, ['writer', 'editorial_markdown_export'], true) ? $this->attribute : '';
        }
        public function getCollectionUserID(): int
        {
            return $this->owner;
        }
    }
}

namespace Concrete\Core\User {
    final class UserInfoRepository
    {
        public function getByID(int $id): ?object
        {
            return $id === 7 ? new class {
                public function getUserDisplayName(): string
                {
                    return 'Published Article Author';
                }
            } : null;
        }
    }
}

namespace {
    use Concrete\Core\Block\Block;
    use Concrete\Core\Database\Connection\Connection;
    use Concrete\Core\Page\Page;
    use Concrete\Core\Page\PageList;
    use Concrete\Core\Permission\Checker;
    use Concrete\Core\User\UserInfoRepository;
    use Concrete\Package\EditorialMarkdown\Src\ArticleSource;
    use Concrete\Package\EditorialMarkdown\Src\AtomikConverter;
    use Concrete\Package\EditorialMarkdown\Src\CoreBlockConverter;
    use Concrete\Package\EditorialMarkdown\Src\EditorialFileUnavailable;
    use Concrete\Package\EditorialMarkdown\Src\EditorialHtml;
    use Concrete\Package\EditorialMarkdown\Src\ExportReader;
    use Concrete\Package\EditorialMarkdown\Src\PageListConverter;
    use Concrete\Package\EditorialMarkdown\Src\PreviousExport;
    use Concrete\Package\EditorialMarkdown\Src\StaticHtmlConverter;
    use Concrete\Package\EditorialMarkdown\Src\TreeIndex;

    if ($argc > 2) {
        fwrite(STDERR, "Usage: php tests/editorial-output.php [/path/to/Concrete/vendor/autoload.php]\n");
        exit(2);
    }

    define('C5_EXECUTE', true);
    $autoload = dirname(__DIR__) . '/runtime/vendor/autoload.php';
    require_once $argv[1] ?? $autoload;
    require dirname(__DIR__) . '/editorial_markdown/src/ArticleSource.php';
    require dirname(__DIR__) . '/editorial_markdown/src/BlockConverter.php';
    require dirname(__DIR__) . '/editorial_markdown/src/CoreBlockConverter.php';
    require dirname(__DIR__) . '/editorial_markdown/src/AtomikConverter.php';
    require dirname(__DIR__) . '/editorial_markdown/src/PageListConverter.php';
    require dirname(__DIR__) . '/editorial_markdown/src/DirectCatalog.php';
    require dirname(__DIR__) . '/editorial_markdown/src/TreeIndex.php';
    require dirname(__DIR__) . '/editorial_markdown/src/StaticHtmlConverter.php';
    require dirname(__DIR__) . '/editorial_markdown/src/EditorialFileUnavailable.php';
    require dirname(__DIR__) . '/editorial_markdown/src/EditorialHtml.php';

    require dirname(__DIR__) . '/editorial_markdown/src/ExportReader.php';
    require dirname(__DIR__) . '/editorial_markdown/src/ExportStore.php';
    require dirname(__DIR__) . '/editorial_markdown/src/PreviousExport.php';
    $legacy = [
        ['html_only' => true], ['title' => 'Optics', 'url' => '/optics', 'version' => 3],
        ['faq' => '7fde97a01a6b70901663ccb406a61493bb29cd3629e5d2f41b5be44dad2885f7',
            'page_list' => '8e74335c04f1b645d447bd0fb3308468c28ea9b51cfe371daceb1d6f61433ec3', 'custom' => 'adapter'],
        '1237441c7d21ecb5873eaee5127a91a71001ce43ec447d8e2e50352fcdc54dc8', 'aa7a191d523b8b4c9492a8cc3ef1ae1cfed60fdb8333eea10015716ec0c288b6',
        '789c5b211ba88008bc9abcc4de9b48640668397a16a43dbf7ad6d06d832a3f17', 'lock',
    ];
    $fingerprint = hash('sha256', serialize($legacy));
    $digest = hash('sha256', json_encode(['Optics', '/optics'], JSON_THROW_ON_ERROR));
    $live = $legacy;
    $live[2]['faq'] = $live[2]['page_list'] = $live[3] = $live[5] = 'updated';
    $live[3] = '0dc4d8205bffb41fa3c2df33a3603ef66c41db1b5e61dac8bcda746959e4b8a9';
    $prior = $live;
    $live[4] = hash_file('sha256', dirname(__DIR__) . '/editorial_markdown/src/EditorialHtml.php');
    $v063 = $live;
    $v063[4] = '7133bf84d62b338eb204dc2a54149a670479a3d9283da24f497e05eccd069a56';
    $live[3] = hash_file('sha256', dirname(__DIR__) . '/editorial_markdown/src/ArticleSource.php');
    $hash063 = hash('sha256', serialize($v063));
    assertEditorialOutput(PreviousExport::matches($live, $hash063, $digest), 'Lost unchanged 0.6.3 export.');
    assertEditorialOutput(!PreviousExport::matches($live, $hash063, str_repeat('0', 64)), 'Changed 0.6.3 bytes accepted.');
    $changedNode = $live;
    $changedNode[1]['version']++;
    assertEditorialOutput(!PreviousExport::matches($changedNode, $hash063, $digest), 'Changed 0.6.3 version accepted.');
    $released = $prior;
    $released[4] = '8c16287b28d6f4f54e3898226ad089ab538ccf868c4799c67215d9bca3399a4d';
    assertEditorialOutput(PreviousExport::matches($live, hash('sha256', serialize($released)), $digest), 'Lost 0.6.1 export.');
    $released[2]['html'] = 'c55ea3e8e1913d54eb04a9cdc6d098918ad90dc90bbf652fc52d8c7d1a42de9a';
    $staticInputs = $live;
    $staticInputs[2]['html'] = hash_file('sha256', dirname(__DIR__) . '/editorial_markdown/src/StaticHtmlConverter.php');
    $previous = $staticInputs;
    $previous[3] = $v063[3];
    $previous[4] = 'ae2b6fb00c383314d63764ba6162060df3c134cfe6d5c05b54d0b6b4ca3aa46e';
    $previousHash = hash('sha256', serialize($previous));
    assertEditorialOutput(PreviousExport::matches($staticInputs, $previousHash, $digest), 'Lost unchanged 0.6.2 export.');
    assertEditorialOutput(!PreviousExport::matches($staticInputs, $previousHash, str_repeat('0', 64)), 'Changed 0.6.2 bytes accepted.');
    $changedLink = $staticInputs;
    $changedLink[1]['blocks'] = [[1, 'content', '<a href="/download_file/view_inline/12">Open</a>']];
    assertEditorialOutput(!PreviousExport::matches($changedLink, $previousHash, $digest), 'Changed 0.6.2 inputs accepted.');
    $releasedHash = hash('sha256', serialize($released));
    assertEditorialOutput(PreviousExport::matches($staticInputs, $releasedHash, $digest), 'Lost unchanged HTML export.');
    assertEditorialOutput(!PreviousExport::matches($staticInputs, $releasedHash, str_repeat('0', 64)), 'Changed HTML bytes accepted.');
    $changed = $staticInputs;
    $changed[1]['blocks'] = [[1, 'html', 'New content']];
    assertEditorialOutput(!PreviousExport::matches($changed, $releasedHash, $digest), 'Changed HTML inputs accepted.');
    $staticInputs[2]['html'] = 'unknown';
    assertEditorialOutput(!PreviousExport::matches($staticInputs, $releasedHash, $digest), 'Unknown HTML adapter accepted.');
    $staticInputs[0]['block_converters']['html'] = $released[0]['block_converters']['html'] = 'SiteHtml';
    $released[2]['html'] = 'unknown';
    assertEditorialOutput(PreviousExport::matches($staticInputs, hash('sha256', serialize($released)), $digest), 'Lost custom HTML adapter.');
    $priorFingerprint = hash('sha256', serialize($prior));
    assertEditorialOutput(PreviousExport::matches($live, $priorFingerprint, $digest), 'Unchanged 0.6.0 export lost.');
    assertEditorialOutput(!PreviousExport::matches($live, $priorFingerprint, str_repeat('0', 64)), 'Changed 0.6.0 body accepted.');
    assertEditorialOutput(PreviousExport::matches($live, $fingerprint, $digest), 'Unchanged export lost during upgrade.');
    assertEditorialOutput(!PreviousExport::matches($live, $fingerprint, str_repeat('0', 64)), 'Changed body accepted.');
    foreach ([0, 1, 2, 4, 6] as $i) {
        $modified = $live;
        if ($i < 3) {
            $modified[$i][['enabled', 'version', 'custom'][$i]] = 'different';
        } else {
            $modified[$i] = 'different';
        }
        assertEditorialOutput(!PreviousExport::matches($modified, $priorFingerprint, $digest), 'Changed 0.6.0 inputs accepted.');
        assertEditorialOutput(!PreviousExport::matches($modified, $fingerprint, $digest), 'Changed export inputs accepted.');
    }

    foreach ([null, '', '/'] as $root) {
        assertEditorialOutput(ExportReader::canonicalPath($root, 42, 42) === '/', 'Missing home export');
        assertEditorialOutput(ExportReader::canonicalPath($root, 7, 42) === null, 'Unexpected root alias');
    }
    assertEditorialOutput(ExportReader::canonicalPath('/post', 7, 42) === '/post', 'Unexpected path change');

    function h(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    function assertEditorialOutput(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new \RuntimeException($message);
        }
    }

    final class TreeRoutingConfig
    {
        public static bool $pretty = true;

        public function get(string $key): bool
        {
            if ($key !== 'concrete.seo.url_rewriting') {
                throw new LogicException('Unexpected routing setting.');
            }
            return self::$pretty;
        }
    }

    function app(string $class): UserInfoRepository|Connection|TreeRoutingConfig
    {
        if ($class === 'config') {
            return new TreeRoutingConfig();
        }
        if ($class === Connection::class) {
            return new Connection();
        }
        if ($class !== UserInfoRepository::class) {
            throw new \RuntimeException('Unexpected fixture dependency.');
        }
        return new UserInfoRepository();
    }

    $core = $argc === 2 ? realpath(dirname($argv[1], 2) . '/public/concrete') : __DIR__ . '/fixtures/concrete';
    assertEditorialOutput($core !== false, 'The supplied autoloader must belong to a Concrete Composer project.');
    define('DIR_BASE_CORE', $core);
    if ($argc === 2 && \Composer\InstalledVersions::getPrettyVersion('concrete5/core') === '9.5.8') {
        $pins = (new ReflectionClass(AtomikConverter::class))->getConstant('FILES');
        assertEditorialOutput(count($pins) === 14, 'Review the Atomik template set.');
        foreach ($pins as $path => $hash) {
            assertEditorialOutput(hash_file('sha256', $core . '/themes/atomik/' . $path) === $hash, "Unexpected Atomik template $path");
        }
    }
    $source = new ArticleSource();
    $areas = new \ReflectionMethod($source, 'areas');
    $resource = new Page(type: 'resource');
    $profile = ['use_sitemap' => true, 'areas' => ['Main']];
    $path = '/resources/one';
    assertEditorialOutput($areas->invoke($source, $resource, $path, $profile) === ['Main'], 'Resource Content must be opt-in.');
    foreach ([false, null, 0, '0', 'false', 'true', '01', 'yes', 2, ['1']] as $value) {
        $profile['resource_content'] = $value;
        assertEditorialOutput($areas->invoke($source, $resource, $path, $profile) === ['Main'], 'Unexpected Resource Content opt-in.');
    }
    foreach ([true, 1, '1'] as $value) {
        $profile['resource_content'] = $value;
        assertEditorialOutput($areas->invoke($source, $resource, $path, $profile) === ['Main', 'Resource Content'], 'Unexpected resource areas.');
    }
    assertEditorialOutput($areas->invoke($source, new Page(), $path, $profile) === ['Main'], 'Expanded a different page type.');
    $profile['area_profiles']['type:resource'] = ['Custom'];
    assertEditorialOutput(!ArticleSource::canChooseResourceContent($profile), 'Custom type profile was editable.');
    assertEditorialOutput($areas->invoke($source, $resource, $path, $profile) === ['Custom'], 'Custom type profile lost.');
    $profile['area_profiles'][$path] = ['Local'];
    assertEditorialOutput($areas->invoke($source, $resource, $path, $profile) === ['Local'], 'Path must override the page type.');
    unset($profile['area_profiles']['type:resource']);
    assertEditorialOutput($areas->invoke($source, $resource, $path, $profile) === ['Local'], 'Path must override the Dashboard choice.');
    unset($profile['resource_content']);
    assertEditorialOutput($areas->invoke($source, $resource, '/resources/two', $profile) === ['Main'], 'Resource Content remained enabled.');
    $profile['areas'][] = 'Resource Content';
    assertEditorialOutput(!ArticleSource::canChooseResourceContent($profile), 'Duplicate area choice.');
    $fingerprintSettings = new \ReflectionMethod($source, 'fingerprintSettings');
    $effective = static function (Page $page, array $settings) use ($fingerprintSettings, $source, $areas, $path): array {
        $selected = $areas->invoke($source, $page, $path, $settings);
        return $fingerprintSettings->invoke($source, $page, $path, $settings, $selected);
    };
    $base = ['use_sitemap' => true, 'areas' => ['Main'], 'unsupported_blocks' => 'strict'];
    foreach ([$base, $base + ['area_profiles' => [$path => ['Resource Content']]],
        $base + ['area_profiles' => ['type:resource' => ['Main']]], $profile] as $settings) {
        foreach ([new Page(), $resource] as $page) {
            $changes = $page === $resource && $settings === $base;
            foreach (['0', false, 'false', '1', 1, true] as $flag) {
                $expected = $changes && in_array($flag, ['1', 1, true], true)
                    ? $settings + ['resource_content' => true] : $settings;
                assertEditorialOutput(
                    $effective($page, ['resource_content' => $flag] + $settings) === $expected,
                    'Resource switch must affect only documents whose selected areas change.',
                );
            }
        }
    }
    $byline = new \ReflectionMethod($source, 'publicByline');
    $author = $byline->invoke($source, new Page(), new Block($core . '/blocks/page_title/templates/byline.php'));
    assertEditorialOutput($author === 'Published Article Author', 'The public Concrete byline was not used.');
    assertEditorialOutput($byline->invoke($source, new Page(), new Block(__FILE__)) === '', 'An overridden template must not expose the owner name.');

    $atomik = new Block($core . '/themes/atomik/blocks/page_title/templates/byline.php');
    assertEditorialOutput($byline->invoke($source, new Page(), $atomik) === $author, 'The public Atomik byline was not used.');
    assertEditorialOutput($byline->invoke($source, new Page(), new Block('/missing/byline.php')) === '', 'An unresolved template exposed the owner.');
    $configured = new \ReflectionMethod($source, 'configuredAuthor');
    $settings = ['public_author_attribute' => 'writer', 'public_author_page_types' => ['article']];
    assertEditorialOutput($configured->invoke($source, new Page(' Guest Writer '), $settings) === 'Guest Writer', 'Attribute must take precedence.');
    assertEditorialOutput($configured->invoke($source, new Page(), $settings) === $author, 'Explicit page type opt-in was ignored.');
    assertEditorialOutput($configured->invoke($source, new Page('', 0), $settings) === '', 'A missing owner supplied a name.');
    foreach ([[], ['other'], [true], 'article'] as $types) {
        assertEditorialOutput($configured->invoke($source, new Page(), ['public_author_page_types' => $types]) === '', 'Unlisted page type exposed the owner.');
    }
    assertEditorialOutput($configured->invoke($source, new Page(), []) === '', 'Owner was exposed by default.');

    $selected = new \ReflectionMethod($source, 'isSelected');
    foreach (['Exkludera', 'Exclude'] as $choice) {
        assertEditorialOutput(!$selected->invoke($source, new Page($choice), []), 'A saved exclusion was ignored.');
    }
    foreach (['Inkludera', 'Include'] as $choice) {
        assertEditorialOutput($selected->invoke($source, new Page($choice), ['use_sitemap' => true]), 'A saved inclusion was ignored.');
    }
    $sourceUrl = 'https://example.test/blog/sample';
    $html = new EditorialHtml($sourceUrl, 'https://example.test', ['creator' => 'editorial_creator']);
    $alt = str_repeat('This is the original editorial alternative text. ', 5) . 'The complete ending.';
    $image = $html->imageFigure(12, [
        'alt' => $alt,
        'copyright' => '© Image Rights Holder',
        'license' => 'All rights reserved. Contact the rights holder.',
    ]);
    assertEditorialOutput(Checker::$checks === 1, 'Expected one authorization per image.');
    $html->imageFigure(12, [], '{CCM:FID_DL_12}');
    assertEditorialOutput(Checker::$checks === 3, 'A download link must receive a separate check.');
    Checker::$allowed = false;
    try {
        $html->imageFigure(12);
        throw new RuntimeException('An earlier figure authorized a later one.');
    } catch (EditorialFileUnavailable) {
        assertEditorialOutput(Checker::$checks === 4, 'Missing live permission check.');
    } finally {
        Checker::$allowed = true;
    }
    $htmlBlock = $html->content(
        '<h2><strong>Whole heading</strong></h2><h2>Partial <strong>emphasis</strong></h2>'
        . '<h3><b><em>Nested emphasis</em></b></h3>'
        . '<p><a href="All rights reserved. Reproduction requires permission.">Copyright notice</a></p>'
        . '<p><a href="../reference">Relative link</a></p>',
    );

    $data = [
        'title' => 'Article title',
        'url' => $sourceUrl,
        'language' => 'en-US',
        'date' => '2026-12-14',
        'author' => $author,
        'blocks' => [[1, 'content', $htmlBlock], [2, 'image', $image]],
    ];
    $prior[0] = ['autoload' => $autoload];
    $prior[1] = $data;
    $prior[1]['blocks'] = [[1, 'content', '<p><code><span>example</span></code></p>']];
    $live = $prior;
    $live[4] = hash_file('sha256', dirname(__DIR__) . '/editorial_markdown/src/EditorialHtml.php');
    $priorFingerprint = hash('sha256', serialize($prior));
    $currentBody = EditorialHtml::markdown($live[1], $autoload);
    foreach ([
        ['62f27b82fb0097cf1cd5c9f40d5759c563568704e7b23792644cd29e1676efbf', 'cbf73672c3e2604774b199553ca29a58b7b032a8dd693e298b709fb14a28f7ac'],
        ['6f021bee48d464d30b4086e25a12123334f51f2923ebe9695118ab6c32b60fbd', 'ba0b5463d2c7919ca97e6e66f47b114fab765c48b7fcc7797682481129aac9d2'],
        ['9df8a4796e148bd5567e895f72b70bbe0c155d32039cdac42edf59244740b6e8', 'cbf73672c3e2604774b199553ca29a58b7b032a8dd693e298b709fb14a28f7ac'],
        ['9205b852cf6ec847a811d79b376e0a92a015de60b95514af25d619fdfc74accb', 'ba0b5463d2c7919ca97e6e66f47b114fab765c48b7fcc7797682481129aac9d2'],
    ] as [$currentLock, $previousLock]) {
        $oldInputs = $v063;
        $oldInputs[0] = $live[0];
        $oldInputs[1] = $live[1];
        $oldInputs[6] = $previousLock;
        $oldHash = hash('sha256', serialize($oldInputs));
        $newInputs = $live;
        $newInputs[3] = hash_file('sha256', dirname(__DIR__) . '/editorial_markdown/src/ArticleSource.php');
        $newInputs[6] = $currentLock;
        assertEditorialOutput(PreviousExport::matches($newInputs, $oldHash, hash('sha256', $currentBody)), 'Unchanged conversion lost.');
        assertEditorialOutput(!PreviousExport::matches($newInputs, $oldHash, hash('sha256', $currentBody . 'old')), 'Previous conversion leaked.');
        $newInputs[6] = 'unknown';
        assertEditorialOutput(!PreviousExport::matches($newInputs, $oldHash, hash('sha256', $currentBody)), 'Unknown dependency accepted.');
    }
    // A converter-only update can retain a document only if fresh bytes still agree.
    foreach ([
        [hash_file('sha256', dirname(__DIR__) . '/runtime/composer.lock'), '9df8a4796e148bd5567e895f72b70bbe0c155d32039cdac42edf59244740b6e8'],
        ['14580b148bfd10c62a14fb1c6669a4bc26e35349f11aa30d194c14891acdd766', '9205b852cf6ec847a811d79b376e0a92a015de60b95514af25d619fdfc74accb'],
        [hash_file('sha256', dirname(__DIR__) . '/runtime/composer.lock'), '62f27b82fb0097cf1cd5c9f40d5759c563568704e7b23792644cd29e1676efbf'],
        ['14580b148bfd10c62a14fb1c6669a4bc26e35349f11aa30d194c14891acdd766', '6f021bee48d464d30b4086e25a12123334f51f2923ebe9695118ab6c32b60fbd'],
    ] as [$currentLock, $previousLock]) {
        $oldInputs = $live;
        $oldInputs[6] = $previousLock;
        $newInputs = $oldInputs;
        $newInputs[6] = $currentLock;
        $oldHash = hash('sha256', serialize($oldInputs));
        $bodyHash = hash('sha256', $currentBody);
        assertEditorialOutput(PreviousExport::matches($newInputs, $oldHash, $bodyHash), 'Lost unchanged converter upgrade export.');
        $newInputs[1]['version'] = 999;
        assertEditorialOutput(!PreviousExport::matches($newInputs, $oldHash, $bodyHash), 'Changed version accepted.');
        $newInputs[1] = $oldInputs[1];
        $newInputs[6] = 'unknown';
        assertEditorialOutput(!PreviousExport::matches($newInputs, $oldHash, $bodyHash), 'Unexpected converter accepted.');
        $newInputs[6] = $currentLock;
        $oldInputs[1]['blocks'] = $newInputs[1]['blocks'] = [[1, 'content', '<p>Text ~pair <code>~&lt;sample&gt;</code></p>']];
        $oldBody = str_replace('`example`', 'Text ~pair `~<sample>`', $currentBody);
        assertEditorialOutput(!PreviousExport::matches($newInputs, hash('sha256', serialize($oldInputs)), hash('sha256', $oldBody)), 'Changed converter output accepted.');
    }
    $oldBody = str_replace('`example`', '`<span>example</span>`', $currentBody);
    assertEditorialOutput(!PreviousExport::matches($live, $priorFingerprint, hash('sha256', $oldBody)), 'Stale inline code accepted.');

    $partial = $data;
    $partial['blocks'] = [[1, 'content', '<p>Before</p>'], [2, 'private_handle', null], [3, 'content', '<p>After</p>']];
    $notice = '> Some content is only available on the original page.';
    $output = EditorialHtml::markdown($partial, $autoload);
    assertEditorialOutput(str_contains($output, "Before\n\n$notice\n\nAfter"), 'Omission position changed.');
    assertEditorialOutput(!str_contains($output, 'private_handle'), 'Internal block handle exposed.');
    $partial['blocks'] = [[1, 'x', null], [2, 'y', null], [3, 'content', '<p>Visible</p>'], [4, 'x', null]];
    $compact = EditorialHtml::markdown($partial, $autoload);
    assertEditorialOutput(substr_count($compact, $notice) === 2 && count($partial['blocks']) === 4
        && str_contains($compact, "$notice\n\nVisible\n\n$notice"), 'Incorrect adjacent omission grouping.');
    $partial['blocks'] = [[1, 'testimonial', '<blockquote><p>  </p></blockquote><p>Guest</p>'],
        [2, 'testimonial', '<blockquote><p>Public quote</p></blockquote>']];
    $quotes = EditorialHtml::markdown($partial, $autoload);
    assertEditorialOutput(substr_count($quotes, '> ') === 1 && str_contains($quotes, 'Guest')
        && str_contains($quotes, '> Public quote'), 'Empty quote or missing credit.');
    $partial['blocks'] = [[1, 'testimonial', '<blockquote><p></p></blockquote>']];
    try {
        EditorialHtml::markdown($partial, $autoload);
        throw new LogicException('Empty quote produced a document.');
    } catch (RuntimeException $error) {
        assertEditorialOutput(str_contains($error->getMessage(), 'No readable content'), 'Unexpected empty document error.');
    }
    $partial['blocks'] = [[1, 'content', '<p> </p>'], [2, 'private_handle', null]];
    try {
        EditorialHtml::markdown($partial, $autoload);
        throw new \LogicException('Published a notice without readable content.');
    } catch (\RuntimeException $error) {
        assertEditorialOutput(str_contains($error->getMessage(), 'No readable content'), 'Unexpected conversion failure.');
    }

    $markdown = EditorialHtml::markdown($data, $autoload);
    assertEditorialOutput($markdown === EditorialHtml::markdown($data, $autoload), 'The output must be deterministic.');
    assertEditorialOutput(str_contains($markdown, "## Whole heading\n"), 'Redundant heading bold was retained.');
    assertEditorialOutput(str_contains($markdown, '## Partial **emphasis**'), 'Partial heading emphasis was removed.');
    assertEditorialOutput(str_contains($markdown, '### *Nested emphasis*'), 'Nested emphasis was removed.');
    assertEditorialOutput(str_contains($markdown, "![{$alt}](https://example.test/application/files/demo/original.jpg)"), 'The complete alt text was not retained.');
    assertEditorialOutput(str_contains($markdown, 'Approved image title') && str_contains($markdown, 'Approved image description.'), 'Approved image metadata is missing.');
    assertEditorialOutput(str_contains($markdown, 'By Published Article Author') && str_contains($markdown, 'Image credit: Image Creator'), 'Article and image attribution were not kept separate.');
    assertEditorialOutput(str_contains($markdown, 'Copyright: © Image Rights Holder') && str_contains($markdown, 'License: All rights reserved. Contact the rights holder.'), 'Rights text is missing.');
    assertEditorialOutput(str_contains($markdown, 'Copyright notice') && !str_contains($markdown, '[Copyright notice]') && !str_contains($markdown, 'All%20rights'), 'Copyright prose became a URL.');
    assertEditorialOutput(str_contains($markdown, '[Relative link](https://example.test/reference)'), 'A valid relative URL was lost.');

    $linkedSections = $data;
    $linkedSections['blocks'] = [
        [1, 'content', $html->content('<h1 id="article">Article title</h1><h2><a id="notes" name="notes"></a>Notes</h2>'
            . '<ol><li id="source-1">First source</li></ol><p><a href="#notes">Go to notes</a></p>')],
        [2, 'content', $html->content('<a name="notes"></a><p><a id="reference" name="legacy-reference" href="/reference">Reference</a></p>')],
    ];
    $sections = EditorialHtml::markdown($linkedSections, $autoload);
    assertEditorialOutput(substr_count($sections, 'id="notes"') === 1 && !str_contains($sections, 'name="notes"'), 'A section anchor was duplicated.');
    assertEditorialOutput(str_contains($sections, "<a id=\"notes\"></a>\n\n## Notes"), 'An anchor interrupted its Markdown heading.');
    assertEditorialOutput(substr_count($sections, 'Article title') === 1 && str_contains($sections, '<a id="article"></a>'), 'Removing the duplicate title lost its anchor.');
    assertEditorialOutput(preg_match('/^1\.\s+<a id="source-1"><\/a>\s+First source/m', $sections) === 1, 'An anchor broke a numbered list item.');
    assertEditorialOutput(str_contains($sections, '[Go to notes](https://example.test/blog/sample#notes)'), 'A fragment link was lost.');
    assertEditorialOutput(str_contains($sections, '<a id="reference"></a>') && str_contains($sections, '<a id="legacy-reference"></a>')
        && str_contains($sections, '[Reference](https://example.test/reference)'), 'Distinct targets or visible link content were lost.');

    $linkedSections['blocks'] = [
        [1, 'content', $html->content('<h2><a name="foo/bar"></a>Guide</h2><p><a href="#foo/bar">Read</a></p>'
            . '<a id="foo/bar"></a><a id="part&amp;one"></a><a id="bad id"></a>')],
    ];
    $sections = EditorialHtml::markdown($linkedSections, $autoload);
    assertEditorialOutput(substr_count($sections, 'id="foo/bar"') === 1 && str_contains($sections, '[Read](https://example.test/blog/sample#foo/bar)'), 'A fragment containing a slash lost its target.');
    assertEditorialOutput(str_contains($sections, 'id="part&amp;one"') && !str_contains($sections, 'bad id'), 'Anchor escaping or whitespace validation failed.');

    try {
        $html->imageFigure(99);
        throw new RuntimeException('An unavailable file was accepted.');
    } catch (EditorialFileUnavailable $exception) {
        assertEditorialOutput($exception instanceof RuntimeException, 'File errors must remain runtime exceptions.');
    }

    $licensed = $html->imageFigure(12, ['license' => '/licensing']);
    assertEditorialOutput(str_contains($licensed, '<a href="https://example.test/licensing">License terms</a>'), 'A valid license link was lost.');
    $fallback = $html->imageFigure(12, [], '', ['alt' => ['missing_alt', 'caption_alt']]);
    assertEditorialOutput(str_contains($fallback, 'alt="Stored fallback alternative text."'), 'An approved alt-text fallback was lost.');

    $uncredited = (new EditorialHtml($sourceUrl, 'https://example.test'))->imageFigure(12);
    assertEditorialOutput(!str_contains($uncredited, 'Image credit:') && !str_contains($uncredited, 'License:'), 'Unavailable image metadata was invented.');
    foreach ([
        'code after backslash' => ['<p>Path \\<code>&lt;sample&gt;</code></p>', 'Path \\\\<code>&#60;sample&#62;</code>'],
        'code with tilde' => ['<p>Text ~pair <code>~&lt;sample&gt;</code></p>', 'Text ~pair <code>&#126;&#60;sample&#62;</code>'],
        'code inside link' => ['<p><a href="https://example.test/">Guide <code>](two)</code></a></p>', '[Guide <code>&#93;&#40;two&#41;</code>](https://example.test/)'],
        'link label' => ['<p><a href="https://example.test/">Guide [part](two)</a></p>', '[Guide &#91;part&#93;(two)](https://example.test/)'],
        'inline' => ['<p>Install <code><span>example-package</span></code> today.</p>', 'Install `example-package` today.'],
        'nested' => ['<code><span><b>one</b> two</span></code>', '`one two`'],
        'spaces' => ['<code><span>a  b</span></code>', '`a  b`'],
        'entities' => ['<code><span>a &amp; b</span></code>', '`a & b`'],
        'ticks' => ['<code><span>a`b</span></code>', '``a`b``'],
        'literal' => ['<code>&lt;span&gt;</code>', '`<span>`'],
        'fence' => ['<pre><code class="language-php">echo 1;</code></pre>', "```php\necho 1;\n```"],
        'wrapped literal' => ['<code><span>&lt;span&gt;x&lt;/span&gt;</span></code>', '`<span>x</span>`'],
        'hidden' => ['<code><span>a<em hidden>hidden</em><strong>b</strong></span></code>', '`ab`'],
        'fenced markup' => ['<pre><code><span>one</span></code></pre>', "```\n<span>one</span>\n```"],
    ] as $case => [$input, $expected]) {
        $sample = $data;
        $sample['author'] = '';
        $sample['blocks'] = [[1, 'content', $html->content($input)]];
        $actual = explode("\n\n", EditorialHtml::markdown($sample, $autoload), 4)[3];
        assertEditorialOutput($actual === $expected . "\n", "Unexpected code output for $case.");
    }

    $panelUrl = 'https://example.test/panel.png';
    $panel = '<img src="' . $panelUrl . '" alt="Panel">';
    $panelMd = "![Panel]($panelUrl)";
    foreach ([
        'adjacent' => ["<figure>$panel<figcaption>Caption</figcaption></figure>", "$panelMd\n\nCaption"],
        'whitespace' => ["<figure>$panel \n <figcaption>Caption</figcaption></figure>", "$panelMd\n\nCaption"],
        'formatted' => ["<figure>$panel<figcaption><strong>Caption</strong></figcaption></figure>", "$panelMd\n\n**Caption**"],
        'link' => ["<figure><a href=\"/detail\">$panel</a><figcaption>Caption</figcaption></figure>", "[$panelMd](https://example.test/detail)\n\nCaption"],
        'no caption' => ["<figure>$panel</figure>", $panelMd],
        'caption first' => ["<figure><figcaption>Caption</figcaption> \n $panel</figure>", "Caption\n\n$panelMd"],
    ] as $case => [$input, $expected]) {
        $sample = $data;
        $sample['author'] = '';
        $sample['blocks'] = [[1, 'content', $html->content($input)]];
        $actual = explode("\n\n", EditorialHtml::markdown($sample, $autoload), 4)[3];
        assertEditorialOutput($actual === $expected . "\n", "Unexpected figure output for $case.");
    }

    $pictureUrl = 'https://example.test/application/files/demo/original.jpg';
    // The rich-text editor can wrap a picture in a separate inline file link.
    $uuid = \Concrete\Core\File\File::UUID;
    $route = '/download_file/view_inline/';
    foreach (['{CCM:BASE_URL}' . $route . $uuid, $route . '12', 'https://example.test/index.php' . $route . $uuid] as $href) {
        $parser = new EditorialHtml($sourceUrl, 'https://example.test');
        $anchor = '<a href="' . $href . '">Open</a>';
        $link = $parser->content($anchor);
        assertEditorialOutput($link === '<a href="' . $pictureUrl . '">Open</a>', 'Wrong inline link.');
        assertEditorialOutput(($parser->files()[12][1] ?? null) === 3, 'Missing inline link dependency.');
        $markup = '<figure><a href="' . $href . '"><concrete-picture fID="' . $uuid . '" alt="Diagram" /></a></figure>';
        $sample = $data;
        $checks = Checker::$checks;
        $sample['blocks'] = [[1, 'content', $parser->content($markup)]];
        assertEditorialOutput(Checker::$checks === $checks + 2, 'The picture and its link each require guest access.');
        $expected = '[![Diagram](' . $pictureUrl . ')](' . $pictureUrl . ')';
        assertEditorialOutput(str_contains(EditorialHtml::markdown($sample, $autoload), $expected), 'Lost linked picture.');
        foreach (['denied', 'unapproved'] as $state) {
            Checker::$allowed = $state !== 'denied';
            \Concrete\Core\Entity\File\Version::$approved = $state !== 'unapproved';
            try {
                $parser->content($anchor);
                throw new RuntimeException('Unavailable inline link exported.');
            } catch (EditorialFileUnavailable) {
                // Both checks must work even without a nested image.
            } finally {
                Checker::$allowed = \Concrete\Core\Entity\File\Version::$approved = true;
            }
            assertEditorialOutput($parser->content($anchor) === $link, 'Changed restored link.');
        }
    }
    foreach (['99', '11111111-2222-4333-8444-555555555555'] as $missing) {
        try {
            $parser->content('<a href="' . $route . $missing . '"><concrete-picture fID="12" /></a>');
            throw new RuntimeException('Missing link target accepted with a public image.');
        } catch (EditorialFileUnavailable) {
            // The link and the picture need independent checks.
        }
    }
    foreach ([
        '12/extra', '12?token=private', '12#fragment', '%31%32', '012', '12x', '0',
        '99999999999999999999999', 'a0ab1234-1234-4123-a123-123456789abz', '',
    ] as $suffix) {
        try {
            $parser->content('<a href="' . $route . $suffix . '">Open</a>');
        } catch (RuntimeException $error) {
            assertEditorialOutput($error->getMessage() === 'Local file URL could not be matched to an approved File Manager file.', 'Unexpected local link error.');
            continue;
        }
        throw new RuntimeException('Ambiguous inline file route accepted.');
    }
    $staticLink = StaticHtmlConverter::fromHtml('<a href="' . $route . $uuid . '">Open</a>');
    assertEditorialOutput($staticLink?->convert(new Block(__FILE__), $parser) === '<a href="' . $pictureUrl . '">Open</a>', 'Static inline link differs from Content.');
    $external = '<a href="https://elsewhere.test' . $route . '12">Remote</a>';
    assertEditorialOutput($parser->content($external) === $external, 'Rewrote a remote inline link.');

    foreach (['fID="12"', 'fid="12"', 'FID="' . \Concrete\Core\File\File::UUID . '"'] as $reference) {
        $parser = new EditorialHtml($sourceUrl, 'https://example.test');
        $markup = '<concrete-picture ' . $reference . ' alt="Editorial alt" title="Editorial title" />';
        $inline = $parser->content($markup);
        assertEditorialOutput(str_contains($inline, 'src="' . $pictureUrl . '"'), 'Missing picture URL for ' . $reference);
        assertEditorialOutput(($parser->files()[12][0] ?? null) === $pictureUrl, 'Missing approved file dependency.');
        $sample = $data;
        $sample['blocks'] = [[1, 'content', $inline]];
        $expected = '![Editorial alt](' . $pictureUrl . ' "Editorial title")';
        assertEditorialOutput(str_ends_with(EditorialHtml::markdown($sample, $autoload), $expected . "\n"), 'Wrong picture Markdown.');
        Checker::$allowed = false;
        try {
            $parser->content($markup);
            throw new RuntimeException('Revoked file remained available.');
        } catch (EditorialFileUnavailable) {
            // Access must be checked again even for the same parser.
        } finally {
            Checker::$allowed = true;
        }
        assertEditorialOutput($parser->content($markup) === $inline, 'Restored picture changed.');
    }
    \Concrete\Core\Entity\File\Version::$approved = false;
    try {
        $parser->content('<concrete-picture fID="12" />');
        throw new RuntimeException('Unapproved picture exported.');
    } catch (EditorialFileUnavailable) {
        // A readable file still needs an approved version.
    } finally {
        \Concrete\Core\Entity\File\Version::$approved = true;
    }
    foreach (['99', '11111111-2222-4333-8444-555555555555', '', 'DL_12', '12}'] as $missing) {
        try {
            $parser->content('<concrete-picture fid="' . $missing . '"></concrete-picture>');
            throw new RuntimeException('Unavailable picture accepted.');
        } catch (EditorialFileUnavailable) {
            // Missing and malformed references must not produce a destination.
        }
    }
    $data['author'] = '';
    assertEditorialOutput(!preg_match('/^By /m', EditorialHtml::markdown($data, $autoload)), 'Image credit was used as the article author.');
    $data['blocks'] = [[1, 'content', $html->content(
        '<iframe title="Guest talk" src="https://example.test/player?private=1"></iframe>'
        . '<iframe hidden title="Hidden"></iframe><p><a href="tel:+4612345678">Call</a></p>'
        . '<dl><dt>Term</dt><dd>Definition</dd><dd>Second definition</dd></dl>'
        . '<video src="/film.mp4"></video><audio><source src="/track.mp3"></audio>'
        . '<video title="Recording"></video><p>End of article.</p>',
    )]];
    $media = EditorialHtml::markdown($data, $autoload);
    foreach (['Guest talk', 'tel:+4612345678', "Term\n\nDefinition\n\nSecond definition", '[Video](https://example.test/film.mp4)', '[Audio](https://example.test/track.mp3)', 'Recording', 'End of article.'] as $expected) {
        assertEditorialOutput(str_contains($media, $expected), 'Missing converted content: ' . $expected);
    }
    assertEditorialOutput(!str_contains($media, 'private=1') && !str_contains($media, 'Hidden'), 'Unexpected embed data.');
    $lookup = new ReflectionMethod($source, 'converter');
    $custom = new Block(__FILE__);
    assertEditorialOutput($lookup->invoke($source, $custom, 'feature', []) === null, 'Custom views require review.');
    $settings = ['block_converters' => ['feature' => 'SiteConverter']];
    assertEditorialOutput($lookup->invoke($source, $custom, 'feature', $settings) === 'SiteConverter', 'Custom mapping lost precedence.');

    $ignored = new ReflectionMethod($source, 'ignored');
    assertEditorialOutput($ignored->invoke($source, 'search', ['ignored_blocks' => ['form']]), 'Search should be ignored by default.');
    assertEditorialOutput(!$ignored->invoke($source, 'company_spec', []), 'Custom block ignored by default.');
    $settings = ['block_converters' => ['html' => 'SiteHtml', 'search' => 'SiteSearch']];
    assertEditorialOutput(!$ignored->invoke($source, 'search', $settings), 'Explicit search converter ignored.');
    assertEditorialOutput($ignored->invoke($source, 'search', ['ignored_blocks' => ['search']] + $settings), 'Explicit ignore lost precedence.');
    assertEditorialOutput($lookup->invoke($source, $custom, 'html', $settings) === 'SiteHtml', 'HTML mapping lost precedence.');
    assertEditorialOutput($lookup->invoke($source, $custom, 'html', []) === null, 'Custom HTML template accepted.');
    foreach (['+46 8 123', '+46%208%20123', '+46&nbsp;8 123', '+468123'] as $number) {
        $phone = '<p><a href="tel:' . $number . '">Call</a></p>';
        foreach ([$html->content($phone), StaticHtmlConverter::fromHtml($phone)?->convert($custom, $html)] as $body) {
            $data['blocks'] = [[1, 'html', $body ?? '']];
            assertEditorialOutput(str_contains(EditorialHtml::markdown($data, $autoload), '[Call](tel:+468123)'), 'Lost phone ' . $number);
        }
    }
    assertEditorialOutput(EditorialHtml::telephone('tel:+46 8-123;ext=42') === 'tel:+468-123;ext=42', 'Lost phone extension.');
    foreach (['tel:+46%0A123', 'tel:+46%2520123', 'tel:+46 12?x', 'tel:+46 12;ext=1 2'] as $invalid) {
        assertEditorialOutput(!str_contains($html->content('<a href="' . $invalid . '">Call</a>'), 'href='), 'Invalid phone accepted.');
    }
    $table = '<!-- internal note --><p class="lead text-center">Sm&aring;land &amp; &Ouml;land</p>'
        . '<table class="table table-striped"><thead><tr><th>Place</th></tr></thead>'
        . '<tbody><tr><td><a target="_blank" rel="noopener noreferrer" href="/map">Map</a></td></tr></tbody></table>';
    $body = StaticHtmlConverter::fromHtml($table)?->convert($custom, $html);
    assertEditorialOutput($body !== null && !str_contains($body, 'internal note'), 'Rejected table or exposed comment.');
    $data['blocks'] = [[1, 'html', $body]];
    $converted = EditorialHtml::markdown($data, $autoload);
    foreach (['Småland &amp; Öland', '| Place |', '|---|', '[Map](https://example.test/map)'] as $text) {
        assertEditorialOutput(str_contains($converted, $text), 'Static table lost ' . $text);
    }
    assertEditorialOutput(StaticHtmlConverter::fromHtml('<!-- note -->') === null, 'Comment-only block accepted.');
    $fragment = '<h2>Guide</h2><p>Steel &amp; wood<br>Size</p><ul><li><a href="/sizes">Specs</a></li></ul>';
    $adapter = StaticHtmlConverter::fromHtml($fragment);
    $data['blocks'] = [[1, 'html', $adapter->convert($custom, $html)]];
    $static = EditorialHtml::markdown($data, $autoload);
    foreach (['## Guide', 'Steel', 'Size', '[Specs](https://example.test/sizes)'] as $label) {
        assertEditorialOutput(str_contains($static, $label), 'Static HTML lost ' . $label);
    }
    assertEditorialOutput(StaticHtmlConverter::fromHtml('<p>&nbsp;</p>')->convert($custom, $html) === '', 'Empty HTML counted as content.');
    foreach ([
        '<script>hidden</script>', '<form></form>', '<iframe></iframe>', '<style>p{display:none}</style>',
        '<p hidden="hidden">Hidden</p>', '<div class="private">Private</div>', '<span aria-hidden="true">Hidden</span>',
        '<p onclick="go()">Run</p>', '<p style="display:none">Hidden</p>', '<template>Text</template>',
        '<a href="java&#115;cript:go()">Run</a>', '<a href="javascript&colon;alert(1)">Run</a>',
        '<div class="lead private">Secret</div>', '<p class="d-none">Hidden</p>', '<p>&bogus;</p>',
        '<a xmlns:x="urn:x" x:target="_blank">X</a>', '<a target="_blank" onclick="go()">Run</a>',
        '<!-- unclosed', '<!--[if IE]>hidden<![endif]-->', '<![CDATA[hidden]]>', '<td onclick="go()">X</td>', '<p>Unclosed', '<svg/>', '<img src="/test.jpg">',
        '<!DOCTYPE html>', '<?example test?>',
    ] as $unsafe) {
        assertEditorialOutput(StaticHtmlConverter::fromHtml('<p>Before</p>' . $unsafe) === null, 'Mixed HTML accepted.');
    }
    $download = StaticHtmlConverter::fromHtml('<a href="{CCM:FID_DL_12}">Guide</a>');
    assertEditorialOutput(str_contains($download->convert($custom, $html), 'original.jpg'), 'Native HTML file link lost.');
    Checker::$allowed = false;
    try {
        $download->convert($custom, $html);
        throw new RuntimeException('Restricted HTML download exported.');
    } catch (EditorialFileUnavailable) {
        // File failures must still withhold the page.
    } finally {
        Checker::$allowed = true;
    }

    $treeUrl = 'https://example.test/llms-index.txt?tree=@';
    assertEditorialOutput(TreeIndex::entry($treeUrl) === '- [Browse by section](' . $treeUrl
        . '): Follow Explore into a section, Next pages for more results, and page titles to read Markdown.', 'Invalid tree discovery link.');
    assertEditorialOutput(TreeIndex::description("<p>Åäö</p>\n\t  [shop](bad)") === 'Åäö \\[shop\\](bad)', 'Unsafe section description.');
    assertEditorialOutput(TreeIndex::description(str_repeat('字', 141)) === str_repeat('字', 139) . '…', 'Incorrect section length.');
    assertEditorialOutput(TreeIndex::description('   ') === '', 'Empty section description.');
    $treeSettings = ['enabled' => true, 'text_index' => true, 'index_path' => '/llms-index.txt', 'catalog_key' => str_repeat('a', 64)];
    foreach ([
        ['enabled' => false], ['text_index' => false], ['html_only' => true],
        ['catalog_key' => ''], ['index_path' => '/llms.txt'], ['index_path' => '/prior-index.txt'],
    ] as $disabled) {
        assertEditorialOutput(TreeIndex::rootUrl('https://example.test', $disabled + $treeSettings) === null, 'Unavailable section link.');
    }
    foreach (['', 'https://example.test/path', 'https://user@example.test', 'https://example.test?x=1'] as $origin) {
        assertEditorialOutput(TreeIndex::rootUrl($origin, $treeSettings) === null, 'Invalid discovery origin.');
    }
    TreeRoutingConfig::$pretty = false;
    assertEditorialOutput(TreeIndex::rootUrl('https://example.test', $treeSettings) === null, 'Pretty URLs must be enabled.');
    TreeRoutingConfig::$pretty = true;
    $expectedRoot = extension_loaded('sodium') ? $treeUrl : null;
    assertEditorialOutput(TreeIndex::rootUrl('https://example.test', $treeSettings) === $expectedRoot, 'Tree discovery requires no JSON listing.');
    $requested = new ReflectionMethod(TreeIndex::class, 'requestedBranch');
    foreach (['@' => '@', '%40' => '@', 'one/two' => 'one/two'] as $value => $expected) {
        assertEditorialOutput($requested->invoke(null, $value) === $expected, 'Incorrect tree branch.');
    }
    foreach (['', '%4', '%2540', '%40/', '%40&tree=@', '%40&extra=1', 'one%2Ftwo', '%40%00', str_repeat('a', 513)] as $invalid) {
        assertEditorialOutput($requested->invoke(null, $invalid) === null, 'Invalid tree branch accepted.');
    }
    $branch = new ReflectionMethod(TreeIndex::class, 'branch');
    foreach (['/' => '@', '/one/two' => 'one/two', '/one//two' => null, '/one/../two' => null,
        '/a/b/c/d/e/f/g/h' => 'a/b/c/d/e/f/g/h', '/a/b/c/d/e/f/g/h/i' => null] as $path => $expected) {
        assertEditorialOutput($branch->invoke(null, ['url' => 'https://example.test' . $path]) === $expected, 'Invalid tree path.');
    }
    if (extension_loaded('sodium')) {
        $resume = new ReflectionMethod(TreeIndex::class, 'resume');
        $key = random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
        $cursor = static function (int $expiry, string $scope = 'branch') use ($key): string {
            $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            $payload = json_encode([$scope, $expiry, 51], JSON_THROW_ON_ERROR);
            return sodium_bin2base64($nonce . sodium_crypto_secretbox($payload, $nonce, $key), SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
        };
        $valid = $cursor(time() + 60);
        $rootCursor = $cursor(time() + 60, '@');
        assertEditorialOutput($resume->invoke(null, $rootCursor, $requested->invoke(null, '%40'), $key) === 51, 'Lost encoded root position.');
        assertEditorialOutput($resume->invoke(null, $valid, 'branch', $key) === 51, 'Lost tree position.');
        assertEditorialOutput($resume->invoke(null, $valid, 'other', $key) === null, 'Cross-branch cursor accepted.');
        foreach (['', 'broken', $cursor(time() - 1), $valid . '&tree=@'] as $invalid) {
            assertEditorialOutput($resume->invoke(null, $invalid, 'branch', $key) === null, 'Invalid tree cursor accepted.');
        }
    }

    $firstPage = new ReflectionMethod(PageListConverter::class, 'firstPage');
    $list = new PageList();
    $matches = $firstPage->invoke(new PageListConverter(), $list, 3);
    assertEditorialOutput($list->limit === 1000, 'Keep the permissioned pagination candidate limit.');
    assertEditorialOutput(array_column($matches, 'id') === [7, 5, 2], 'Skip denied pages and preserve Core order.');
    assertEditorialOutput($list->checked === [7, 3, 5, 2], 'Stop after the last visible match.');
    $matches = $firstPage->invoke(new PageListConverter(), new PageList(), 10);
    assertEditorialOutput(array_column($matches, 'id') === [7, 5, 2, 1], 'Keep partial pages at the end of the list.');

    $pageList = new Block($core . '/blocks/page_list/view.php', 'page_list', (object) ['orderBy' => 'random']);
    assertEditorialOutput($lookup->invoke($source, $pageList, 'page_list', []) === null, 'Random lists require a custom converter.');

    $controller = new class {
        public array $values = ['videoID' => 'Example0001', 'title' => 'Film & notes'];
        public object $record;
        public function getBlockControllerData(): object
        {
            return $this->record;
        }
        public function getFileID(): int
        {
            return 12;
        }
        public function getLinkText(): string
        {
            return 'Guide';
        }
        public function view(): void {}
        public function get(string $key): ?string
        {
            return $this->values[$key] ?? null;
        }
    };
    $convert = static fn(string $handle) => (new CoreBlockConverter())->convert(new Block('', $handle, $controller), $html);
    assertEditorialOutput(str_contains($convert('youtube'), 'watch?v=Example0001'), 'Video link missing.');
    $controller->values['playListID'] = 'PL_123';
    assertEditorialOutput(str_contains($convert('youtube'), 'playlist?list=PL_123'), 'Playlist link missing.');
    $controller->values = ['videoID' => 'Example0001&tracking=1'];
    try {
        $convert('youtube');
        throw new LogicException('Invalid video identifier accepted.');
    } catch (RuntimeException) {
        // Only canonical video IDs are accepted.
    }
    $controller->record = (object) [
        'titleFormat' => 'script', 'title' => 'Service', 'externalLink' => 'javascript:alert(1)',
        'fID' => 0, 'paragraph' => 'Workshop', 'name' => 'Sam', 'position' => '', 'company' => 'Hidden', 'awardImageID' => 0,
    ];
    $feature = $convert('feature');
    assertEditorialOutput(str_contains($feature, 'Service') && !str_contains($feature, 'script'), 'Unsafe feature markup.');
    assertEditorialOutput(!str_contains($convert('testimonial'), 'Hidden'), 'Hidden company exposed.');
    $atomikView = static function (string $template, string $type, array $fields) use ($controller, $html): string {
        $copy = clone $controller;
        $copy->record = (object) ($fields + (array) $controller->record);
        $class = new ReflectionClass(AtomikConverter::class);
        $adapter = $class->newInstanceWithoutConstructor();
        $class->getConstructor()->invoke($adapter, $template, $copy);
        return $adapter->convert(new Block('', $type, $copy), $html);
    };
    foreach (['stacked.php', 'stacked_primary.php'] as $name) {
        $stacked = $atomikView($name, 'feature', ['internalLinkCID' => 0, 'fID' => 99999]);
        assertEditorialOutput(str_contains($stacked, 'Workshop') && !str_contains($stacked, 'script')
            && !str_contains($stacked, '<img'), 'Incorrect stacked feature.');
    }
    $button = $atomikView('view.php', 'feature_link', [
        'buttonExternalLink' => 'https://example.org/details', 'buttonInternalLinkCID' => 0,
        'buttonText' => 'Learn more', 'body' => '<p>Topic</p>', 'fID' => 99999,
    ]);
    assertEditorialOutput(str_contains($button, 'Topic') && str_contains($button, 'Learn more')
        && str_contains($button, 'https://example.org/details') && !str_contains($button, 'Workshop'), 'Wrong feature link.');
    foreach (['testimonial_circle.php', 'hero_testimonial.php'] as $name) {
        $credit = $atomikView($name, 'testimonial', ['paragraph' => ' ', 'awardImageID' => $name === 'testimonial_circle.php' ? 99999 : 0]);
        assertEditorialOutput(str_contains($credit, 'Sam') && !str_contains($credit, 'Hidden')
            && !str_contains($credit, 'blockquote'), 'Empty or hidden testimonial fields.');
    }
    $mediaViews = [
        ['view.php', 'gallery', []], ['logos.php', 'gallery', []],
        ['hero_slider.php', 'image_slider', []], ['view.php', 'image_slider', []],
        ['offset_title.php', 'hero_image', ['image' => 12, 'body' => '<p>Hero body</p>',
            'buttonExternalLink' => '', 'buttonInternalLinkCID' => 0, 'buttonFileLinkID' => 0, 'buttonText' => '']],
    ];
    foreach ($mediaViews as [$template, $type, $fields]) {
        $media = $atomikView($template, $type, $fields);
        assertEditorialOutput(str_contains($media, $pictureUrl) && !str_contains($media, 'Approved image')
            && !str_contains($media, 'Image Creator') && !str_contains($media, 'javascript:'), "Unsafe media $template");
        if ($type === 'gallery') {
            assertEditorialOutput(str_contains($media, 'Gallery &lt;label&gt;') === ($template !== 'logos.php')
                && str_contains($media, 'Hover label') === ($template !== 'logos.php'), 'Gallery label scope.');
        } else {
            assertEditorialOutput(str_contains($media, $type === 'hero_image' ? 'Hero body' : 'Slide body'), 'Missing media text.');
        }
        foreach (['deny', 'unapproved'] as $failure) {
            Checker::$allowed = $failure !== 'deny';
            \Concrete\Core\Entity\File\Version::$approved = $failure !== 'unapproved';
            try {
                $atomikView($template, $type, $fields);
                throw new LogicException("Unavailable file accepted by $template");
            } catch (EditorialFileUnavailable) {
                // Withhold the complete document.
            } finally {
                Checker::$allowed = true;
                \Concrete\Core\Entity\File\Version::$approved = true;
            }
        }
        assertEditorialOutput($atomikView($template, $type, $fields) === $media, 'Media recovery changed output.');
    }
    assertEditorialOutput(
        AtomikConverter::resolve(new Block(__FILE__), 'feature_link', __FILE__) === null,
        'Site overrides must not inherit Atomik field visibility.',
    );
    assertEditorialOutput(str_contains($convert('file'), 'original.jpg'), 'File link missing.');
    $controller->record->latitude = 0;
    $controller->record->longitude = -12.5;
    $controller->record->location = 'Saved address';
    $controller->record->title = 'Field & forest';
    $data['blocks'] = [
        [1, 'content', '<p>Before</p>'],
        [2, 'horizontal_rule', $convert('horizontal_rule')],
        [3, 'google_map', $convert('google_map')],
    ];
    $map = EditorialHtml::markdown($data, $autoload);
    assertEditorialOutput(str_contains($map, "Before\n\n---\n\n[Field &amp; forest](https://www.google.com/maps/search/?api=1&query=0%2C-12.5)"), 'Map or separator missing.');
    assertEditorialOutput(!str_contains($map, 'Saved address'), 'Unpublished address exposed.');
    $controller->record->title = '';
    assertEditorialOutput(str_contains($convert('google_map'), '>Google Maps</a>'), 'Untitled map link has no label.');
    foreach ([[91, 0], [0, -181], [null, 1], ['0&key=test', 2], [NAN, 1]] as [$latitude, $longitude]) {
        $controller->record->latitude = $latitude;
        $controller->record->longitude = $longitude;
        try {
            $convert('google_map');
            throw new LogicException('Invalid map coordinates accepted.');
        } catch (RuntimeException) {
            // Invalid coordinates must not produce a link.
        }
    }
    $faq = $convert('faq');
    assertEditorialOutput(str_contains($faq, 'First question') && str_contains($faq, 'Guide') && str_contains($faq, 'original.jpg'), 'FAQ content missing.');
    $controller->record->fID = 12;
    Checker::$allowed = false;
    foreach (['feature', 'testimonial', 'file', 'faq'] as $handle) {
        try {
            $convert($handle);
            throw new RuntimeException('Restricted file exported for ' . $handle);
        } catch (EditorialFileUnavailable) {
            // All native file references require guest access.
        }
    }
    try {
        $html->content('<video src="{CCM:FID_12}"></video>');
        throw new RuntimeException('An unlabelled video bypassed file permissions.');
    } catch (EditorialFileUnavailable) {
        // The fallback label must not change file access.
    }
    echo "Editorial output regressions passed.\n";
}
