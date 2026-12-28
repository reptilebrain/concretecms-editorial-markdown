<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

use Concrete\Core\Block\Block;
use DOMDocument;

defined('C5_EXECUTE') or die('Access Denied.');

final class StaticHtmlConverter implements BlockConverter
{
    private const TAGS = [
        'p', 'br', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'pre', 'code',
        'table', 'caption', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td',
        'ul', 'ol', 'li', 'strong', 'em', 'b', 'i', 'a', 'div', 'span',
    ];

    private const PRESENTATION = [
        'lead', 'text-start', 'text-center', 'text-end', 'text-left', 'text-right',
        'table', 'table-striped', 'table-bordered', 'table-hover', 'table-sm',
    ];

    private function __construct(private readonly string $fragment) {}

    public static function fromHtml(string $fragment): ?self
    {
        // Require balanced markup. Never repair mixed embeds into apparently public prose.
        if (preg_match('/<!(?!--)|<\?|\x00/', $fragment)) {
            return null;
        }
        $xml = preg_replace_callback('/&[a-z][a-z0-9]+;/i', static function (array $match): string {
            $text = html_entity_decode($match[0], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            return $text === $match[0] ? $text : htmlspecialchars($text, ENT_QUOTES | ENT_XML1, 'UTF-8');
        }, $fragment);
        $xml = preg_replace('~<br\s*>~i', '<br/>', $xml);
        $doc = new DOMDocument();
        if (!$doc->loadXML('<div>' . $xml . '</div>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            return null;
        }
        foreach (iterator_to_array((new \DOMXPath($doc))->query('//comment()')) as $comment) {
            if (str_starts_with(ltrim($comment->nodeValue), '[')) {
                return null;
            }
            $comment->parentNode->removeChild($comment);
        }
        if (!$doc->documentElement->hasChildNodes()) {
            return null;
        }
        foreach ($doc->getElementsByTagName('*') as $node) {
            $tag = strtolower($node->tagName);
            if ($node->namespaceURI !== null || !in_array($tag, self::TAGS, true)) {
                return null;
            }
            foreach ($node->attributes as $attribute) {
                if ($attribute->namespaceURI !== null) {
                    return null;
                }
                $value = trim($attribute->value);
                if ($attribute->name === 'class' && !array_diff(preg_split('/\s+/', $value), self::PRESENTATION)) {
                    continue;
                }
                if ($tag === 'a' && (($attribute->name === 'target' && in_array($value, ['_blank', '_self'], true))
                    || ($attribute->name === 'rel' && !array_diff(preg_split('/\s+/', $value), ['noopener', 'noreferrer', 'nofollow'])))) {
                    continue;
                }
                if ($tag !== 'a' || $attribute->name !== 'href') {
                    return null;
                }
                if (EditorialHtml::telephone($value) !== null) {
                    continue;
                }
                if (preg_match('/[\x00-\x20]/', $value)
                    || (preg_match('/^[a-z][a-z0-9+.-]*:/i', $value) && !preg_match('~^(?:https?://|mailto:|tel:)~i', $value))) {
                    return null;
                }
            }
        }
        $content = '';
        foreach ($doc->documentElement->childNodes as $child) {
            $content .= $doc->saveXML($child, LIBXML_NOEMPTYTAG);
        }
        return new self($content);
    }

    public function convert(Block $block, EditorialHtml $html): string
    {
        // Resolve native links and check file access using the same path as Content.
        $content = $html->content($this->fragment);
        return preg_match('/\S/u', html_entity_decode(strip_tags($content), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ? $content : '';
    }
}
