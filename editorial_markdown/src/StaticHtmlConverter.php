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
        'ul', 'ol', 'li', 'strong', 'em', 'b', 'i', 'a', 'div', 'span',
    ];

    private function __construct(private readonly string $fragment) {}

    public static function fromHtml(string $fragment): ?self
    {
        // Require balanced markup. Never repair mixed embeds into apparently public prose.
        if (str_contains($fragment, '<!') || str_contains($fragment, '<?') || str_contains($fragment, "\0")) {
            return null;
        }
        $xml = preg_replace('~<br\s*>~i', '<br/>', str_replace('&nbsp;', '&#160;', $fragment));
        $doc = new DOMDocument();
        if (!$doc->loadXML('<div>' . $xml . '</div>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            return null;
        }
        foreach ($doc->getElementsByTagName('*') as $node) {
            $tag = strtolower($node->tagName);
            if ($node->namespaceURI !== null || !in_array($tag, self::TAGS, true)) {
                return null;
            }
            foreach ($node->attributes as $attribute) {
                if ($tag !== 'a' || $attribute->name !== 'href' || $attribute->namespaceURI !== null) {
                    return null;
                }
                $url = trim($attribute->value);
                if (preg_match('/[\x00-\x20]/', $url)
                    || (preg_match('/^[a-z][a-z0-9+.-]*:/i', $url) && !preg_match('~^(?:https?://|mailto:|tel:)~i', $url))) {
                    return null;
                }
            }
        }
        return new self($fragment);
    }

    public function convert(Block $block, EditorialHtml $html): string
    {
        // Resolve native links and check file access using the same path as Content.
        $content = $html->content($this->fragment);
        return preg_match('/\S/u', html_entity_decode(strip_tags($content), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ? $content : '';
    }
}
