<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

use Concrete\Core\File\File;
use Concrete\Core\File\FileList;
use Concrete\Core\Entity\File\Version as FileVersion;
use Concrete\Core\Page\Page;
use Concrete\Core\Permission\Checker;
use DOMDocument;
use DOMElement;
use DOMXPath;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use League\HTMLToMarkdown\Converter\ConverterInterface;
use League\HTMLToMarkdown\Converter\TableConverter;
use League\HTMLToMarkdown\ElementInterface;
use League\HTMLToMarkdown\HtmlConverter;

defined('C5_EXECUTE') or die('Access Denied.');

final class EditorialHtml
{
    public const OMISSION = '> Some content is only available on the original page.';

    private array $fileMetadata = [];

    public function __construct(private string $articleUrl, private string $origin, private array $imageAttributes = []) {}

    public function files(): array
    {
        return $this->fileMetadata;
    }

    public function checkedFileUrl(int $id): string
    {
        return $this->resolve('{CCM:FID_' . $id . '}');
    }

    public function imageBlock(object $block): string
    {
        $link = $block->getFileLinkID() ? '{CCM:FID_DL_' . (int) $block->getFileLinkID() . '}' : $block->getLinkURL();
        return $this->imageFigure((int) $block->getFileID(), ['alt' => $block->getAltText()], (string) $link);
    }

    /**
     * Formats approved editorial fields and preserves explicitly supplied block values.
     * Attribute mappings must name fields that the site publishes.
     */
    public function imageFigure(int $id, array $metadata = [], string $link = '', array $attributes = []): string
    {
        $version = $this->approvedFileVersion((string) $id);
        $defaultTitle = $version->getTitle() === $version->getFileName() ? '' : $version->getTitle();
        $defaults = ['title' => $defaultTitle, 'description' => $version->getDescription()];
        $fields = [];
        $attributes += $this->imageAttributes;
        foreach (['alt', 'title', 'description', 'caption', 'creator', 'copyright', 'license'] as $name) {
            $value = trim((string) ($metadata[$name] ?? ''));
            foreach ((array) ($attributes[$name] ?? []) as $handle) {
                if ($value !== '') {
                    break;
                }
                $value = trim((string) $version->getAttribute($handle));
            }
            $fields[$name] = $value === '' ? trim((string) ($defaults[$name] ?? '')) : $value;
        }

        $image = '<img src="{CCM:FID_' . $id . '}" alt="' . h($fields['alt']) . '">';
        if ($link !== '') {
            $image = '<a href="' . h($link) . '">' . $image . '</a>';
        }
        $caption = '';
        foreach (array_unique([$fields['title'], $fields['description'], $fields['caption']]) as $text) {
            if ($text !== '') {
                $caption .= '<p>' . nl2br(h($text)) . '</p>';
            }
        }
        foreach (['creator' => 'Image credit', 'copyright' => 'Copyright', 'license' => 'License'] as $name => $label) {
            if ($fields[$name] === '') {
                continue;
            }
            $value = nl2br(h($fields[$name]));
            if ($name === 'license' && $this->isLicenseLink($fields[$name])) {
                $value = '<a href="' . h($fields[$name]) . '">License terms</a>';
            }
            $caption .= '<p>' . $label . ': ' . $value . '</p>';
        }
        return $this->renderContent('<figure>' . $image . ($caption === '' ? '' : '<figcaption>' . $caption . '</figcaption>') . '</figure>', $version);
    }

    public function content(string $html): string
    {
        return $this->renderContent($html, null);
    }

    private function renderContent(string $html, ?FileVersion $figure): string
    {
        $html = preg_replace('~(<concrete-picture\b[^>]*?)/>~i', '$1></concrete-picture>', $html);
        $doc = new DOMDocument('1.0', 'UTF-8');
        if (!$doc->loadHTML(
            '<!doctype html><html><head><meta charset="utf-8"></head><body>' . $html . '</body></html>',
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING,
        )) {
            throw new \RuntimeException('Invalid editorial HTML.');
        }
        $xpath = new DOMXPath($doc);
        foreach (iterator_to_array($xpath->query('//script|//style|//link|//form|//button|//object|//embed|//template|//noscript|//svg|//nav|//*[@hidden]|//*[@aria-hidden="true"]')) as $element) {
            $element->parentNode?->removeChild($element);
        }
        foreach (iterator_to_array($xpath->query('//iframe')) as $frame) {
            // Embed URLs may contain private player parameters. Keep only the public label.
            $title = trim($frame->getAttribute('title') ?: $frame->getAttribute('aria-label'));
            $notice = 'Embedded content' . ($title !== '' ? ': ' . $title : '') . ' (see original article)';
            $frame->parentNode->replaceChild($doc->createTextNode($notice), $frame);
        }
        foreach (iterator_to_array($xpath->query('//dt|//dd')) as $entry) {
            $group = $doc->createElement('div');
            if ($entry->hasAttribute('id')) {
                $group->setAttribute('id', $entry->getAttribute('id'));
            }
            while ($entry->firstChild) {
                $group->appendChild($entry->firstChild);
            }
            $entry->parentNode->replaceChild($group, $entry);
        }
        foreach ($xpath->query('//concrete-picture') as $picture) {
            // DOMDocument normalizes the editor's fID attribute to lowercase.
            $id = $picture->getAttribute('fid');
            if (!self::validFileId($id)) {
                throw new EditorialFileUnavailable('Invalid editorial picture reference.');
            }
            $image = $doc->createElement('img');
            $image->setAttribute('src', '{CCM:FID_' . $id . '}');
            $image->setAttribute('alt', $picture->getAttribute('alt'));
            if ($picture->hasAttribute('title')) {
                $image->setAttribute('title', $picture->getAttribute('title'));
            }
            $picture->parentNode->replaceChild($image, $picture);
        }
        foreach (iterator_to_array($xpath->query('//audio|//video')) as $media) {
            $source = $media->getAttribute('src') ?: $xpath->query('./source[@src]', $media)->item(0)?->getAttribute('src');
            $label = $media->getAttribute('aria-label') ?: ($media->getAttribute('title') ?: trim($media->textContent));
            if (trim($label) === '') {
                $label = ucfirst($media->tagName);
            }
            if (trim((string) $source) === '') {
                $media->parentNode->replaceChild($doc->createTextNode($label . ' (see original article)'), $media);
                continue;
            }
            $link = $doc->createElement('a');
            $link->setAttribute('href', $source);
            $link->appendChild($doc->createTextNode($label));
            $media->parentNode->replaceChild($link, $media);
        }
        foreach ($xpath->query('//a[@href]|//img[@src]') as $element) {
            $attr = $element->tagName === 'a' ? 'href' : 'src';
            if ($attr === 'href' && ($phone = self::telephone($element->getAttribute('href'))) !== null) {
                $element->setAttribute('href', $phone);
                continue;
            }
            $value = $this->resolve($element->getAttribute($attr), $attr === 'src' ? $figure : null);
            if ($value === '') {
                $element->removeAttribute($attr);
            } else {
                $element->setAttribute($attr, $value);
            }
            $element->removeAttribute('srcset');
        }
        $body = $doc->getElementsByTagName('body')->item(0);
        $result = '';
        foreach ($body->childNodes as $child) {
            $result .= $doc->saveHTML($child);
        }
        return $result;
    }

    public static function telephone(string $url): ?string
    {
        if (!preg_match('~^tel:(\+?[0-9](?:[0-9.() -]|%20|\x{00A0})*)((?:;ext=[0-9]+)?)$~iuD', $url, $parts)) {
            return null;
        }
        return 'tel:' . str_replace([' ', '%20', "\u{00A0}"], '', $parts[1]) . $parts[2];
    }

    private static function validFileId(string $id): bool
    {
        if (ctype_digit($id)) {
            return (int) $id > 0 && (string) (int) $id === $id;
        }
        return (bool) preg_match('~^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$~iD', $id);
    }

    private function resolve(string $value, ?FileVersion $figure = null): string
    {
        if (preg_match('~^\{CCM:FID_(?:DL_)?([0-9]+|[a-f0-9-]{36})\}$~iD', $value, $match)) {
            // Only the generated figure source may reuse its already authorized version.
            $version = $figure && (string) $figure->getFileID() === $match[1]
                ? $figure : $this->approvedFileVersion($match[1]);
            $url = $this->absolute((string) $version->getURL());
            if (!$url) {
                throw new \RuntimeException('Editorial file has no public URL.');
            }
            $this->fileMetadata[$version->getFileID()] = [
                $url, $version->getFileVersionID(), $version->getTitle(), $version->getDescription(),
                $version->getSize(), $version->getFileName(),
            ];
            return $url;
        }
        if (preg_match('~^(?:\{CCM:CID_(\d+)\}|(?:\{CCM:BASE_URL\})?/index\.php\?cID=(\d+))(#.*)?$~iD', $value, $match)) {
            $page = Page::getByID((int) ($match[1] ?: $match[2]), 'ACTIVE');
            if (!$page || $page->isError() || !$page->isActive() || !(new Checker($page))->canViewPage()) {
                throw new \RuntimeException('Internal link target unavailable to guests.');
            }
            return rtrim((string) $page->getSite()->getSiteCanonicalURL(), '/') . ($page->getCollectionPath() ?: '/') . ($match[3] ?? '');
        }
        $value = str_replace('{CCM:BASE_URL}', $this->origin, $value);
        // Concrete stores inline file links separately from the enclosed picture.
        $path = str_starts_with($value, $this->origin . '/') ? substr($value, strlen($this->origin)) : $value;
        if (preg_match('~^/(?:index[.]php/)?download_file/view_inline/([^/]+)$~D', $path, $match)
            && self::validFileId($match[1])) {
            return $this->resolve('{CCM:FID_' . $match[1] . '}');
        }
        $url = $this->absolute($value);
        // Upload links must carry a native file ID so inherited permissions can be checked.
        $uri = new Uri($url);
        $localPath = strtolower(rawurldecode($uri->getPath()));
        if ($uri->getHost() === (new Uri($this->origin))->getHost()
            && preg_match('~/(?:application/files|download_file|file/download)(?:/|$)~', $localPath)) {
            if (str_starts_with($localPath, '/application/files/')) {
                $files = new FileList();
                $files->ignorePermissions();
                $files->filter('fvFilename', basename(rawurldecode($uri->getPath())));
                foreach ($files->getResults() as $file) {
                    $approved = $file->getApprovedVersion();
                    if ($approved && rawurldecode((new Uri($approved->getURL()))->getPath()) === rawurldecode($uri->getPath())) {
                        return $this->checkedFileUrl((int) $file->getFileID());
                    }
                }
            }
            throw new \RuntimeException('Local file URL could not be matched to an approved File Manager file.');
        }
        return $url;
    }

    private function approvedFileVersion(string $id): FileVersion
    {
        $file = ctype_digit($id) ? File::getByID((int) $id) : File::getByUUID($id);
        if (!$file || !(new Checker($file))->canViewFile() || !($version = $file->getApprovedVersion()) || !$version->isApproved()) {
            throw new EditorialFileUnavailable('Editorial file unavailable to guests.');
        }
        return $version;
    }

    private function absolute(string $value): string
    {
        $value = trim($value);
        if ($value === '' || str_contains($value, '{CCM:') || preg_match('/\s/u', $value)) {
            return '';
        }
        try {
            $url = UriResolver::resolve(new Uri($this->articleUrl), new Uri($value));
        } catch (\InvalidArgumentException) {
            return '';
        }
        if (!in_array($url->getScheme(), ['http', 'https', 'mailto'], true) || $url->getUserInfo() !== ''
            || ($url->getScheme() !== 'mailto' && $url->getHost() === '')) {
            return '';
        }
        return (string) $url;
    }

    private function isLicenseLink(string $value): bool
    {
        if (preg_match('~^/(?!/)[^\s]+$~uD', $value)) {
            return true;
        }
        if (str_starts_with($value, '//')) {
            $value = 'https:' . $value;
        }
        return preg_match('~^https?://~i', $value) && filter_var($value, FILTER_VALIDATE_URL) !== false;
    }

    public static function markdown(array $data, string $autoload): string
    {
        require_once $autoload;
        $converter = new HtmlConverter(['header_style' => 'atx', 'strip_tags' => true, 'remove_nodes' => 'script style']);
        $converter->getEnvironment()->addConverter(new TableConverter());
        $converter->getEnvironment()->addConverter(new class implements ConverterInterface {
            public function getSupportedTags(): array
            {
                return ['figcaption'];
            }

            public function convert(ElementInterface $element): string
            {
                return "\n\n" . trim($element->getValue()) . "\n\n";
            }
        });
        $title = self::label($data['title']);
        $parts = [
            '# ' . $title,
            '[Original article](<' . $data['url'] . '>)',
            'Language: ' . $data['language'] . ' · Published: ' . $data['date'],
        ];
        if ($data['author'] !== '') {
            $parts[] = 'By ' . self::label($data['author']);
        }
        $anchors = [];
        $hasContent = false;
        $previousOmission = false;
        foreach ($data['blocks'] as [, $type, $html]) {
            if ($html === null) {
                if (!$previousOmission) {
                    $parts[] = self::OMISSION;
                }
                $previousOmission = true;
                continue;
            }
            $doc = new DOMDocument('1.0', 'UTF-8');
            $doc->loadHTML(
                '<!doctype html><html><head><meta charset="utf-8"></head><body>' . $html . '</body></html>',
                LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING,
            );
            $xpath = new DOMXPath($doc);
            if ($type === 'testimonial') {
                foreach (iterator_to_array($xpath->query('//blockquote[not(normalize-space()) and not(.//img or .//a)]')) as $quote) {
                    $quote->remove();
                }
            }
            // League treats markup inside code as literal HTML. Unwrap only editor formatting
            // so escaped tags stay text and preformatted examples retain their original markup.
            $formatting = '//code[not(ancestor::pre)]//*[self::span or self::b or self::strong or self::i'
                . ' or self::em or self::u or self::s or self::mark or self::small or self::sub or self::sup]';
            foreach ($xpath->query($formatting) as $wrapper) {
                while ($wrapper->firstChild) {
                    $wrapper->parentNode->insertBefore($wrapper->firstChild, $wrapper);
                }
                $wrapper->remove();
            }
            foreach (iterator_to_array($xpath->query('//*[@id]|//a[@name]')) as $node) {
                $ids = [$node->getAttribute('id')];
                $node->removeAttribute('id');
                if ($node->tagName === 'a') {
                    $ids[] = $node->getAttribute('name');
                    $node->removeAttribute('name');
                }
                foreach ($ids as $id) {
                    if (!preg_match('~^[^\x00-\x20\x7f]+$~uD', $id)) {
                        continue;
                    }
                    $token = 'ZZMDANCHOR' . hash('sha256', $id) . 'ZZ';
                    if (isset($anchors[$token])) {
                        continue;
                    }
                    $anchor = $doc->createTextNode($token . "\n");
                    $heading = $xpath->query('ancestor-or-self::*[self::h1 or self::h2 or self::h3 or self::h4 or self::h5 or self::h6][1]', $node)->item(0);
                    if ($heading) {
                        $paragraph = $doc->createElement('p');
                        $paragraph->appendChild($anchor);
                        $heading->parentNode->insertBefore($paragraph, $heading);
                    } elseif ($node->tagName === 'li') {
                        $node->insertBefore($anchor, $node->firstChild);
                    } else {
                        $node->parentNode->insertBefore($anchor, $node);
                    }
                    $anchors[$token] = '<a id="' . h($id) . '"></a>';
                }
                if ($node->tagName === 'a' && !$node->hasAttribute('href') && !$node->hasChildNodes()) {
                    $node->parentNode->removeChild($node);
                }
            }
            foreach (iterator_to_array($xpath->query('//h1')) as $heading) {
                if (trim($heading->textContent) === trim($data['title'])) {
                    $heading->parentNode->removeChild($heading);
                } else {
                    $new = $doc->createElement('h2');
                    while ($heading->firstChild) {
                        $new->appendChild($heading->firstChild);
                    }
                    $heading->parentNode->replaceChild($new, $heading);
                }
            }
            foreach ($xpath->query('//h2|//h3|//h4|//h5|//h6') as $heading) {
                $children = $xpath->query('./node()[self::* or self::text()[normalize-space()]]', $heading);
                $wrapper = $children->item(0);
                if ($children->length === 1 && $wrapper instanceof DOMElement
                    && in_array($wrapper->tagName, ['b', 'strong'], true) && !$wrapper->hasAttribute('id')) {
                    while ($wrapper->firstChild) {
                        $heading->insertBefore($wrapper->firstChild, $wrapper);
                    }
                    $heading->removeChild($wrapper);
                }
            }
            // Indentation between the media and caption would become a literal Markdown space.
            foreach ($xpath->query('//figure/figcaption') as $caption) {
                foreach ([$caption->previousSibling, $caption->nextSibling] as $space) {
                    if ($space instanceof \DOMText && trim($space->data) === '') {
                        $space->remove();
                    }
                }
            }
            $body = $doc->getElementsByTagName('body')->item(0);
            $markdown = $converter->convert($doc->saveHTML($body));
            $section = trim(strtr($markdown, $anchors));
            if ($section !== '') {
                $previousOmission = false;
                $hasContent = true;
            }
            $parts[] = $section;
        }
        if ($data['blocks'] && !$hasContent) {
            throw new \RuntimeException('No readable content remains after conversion.');
        }
        return implode("\n\n", array_filter($parts, static fn($section) => $section !== '')) . "\n";
    }

    public static function label(string $text): string
    {
        return strtr(trim(preg_replace('/\s+/u', ' ', $text)), [
            '\\' => '\\\\', '[' => '\\[', ']' => '\\]', '<' => '&lt;', '>' => '&gt;',
            '*' => '\\*', '_' => '\\_', '`' => '\\`', '#' => '\\#',
        ]);
    }
}
