<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

use Concrete\Core\Block\Block;
use Concrete\Core\Entity\File\File;
use Concrete\Core\Permission\Checker;

defined('C5_EXECUTE') or die('Access Denied.');

final class PageAttributeConverter implements BlockConverter
{
    public function convert(Block $block, EditorialHtml $html): string
    {
        $page = $block->getBlockCollectionObject();
        $controller = $block->getController();
        $handle = $controller->attributeHandle;
        $settings = (array) app('config/database')->get('editorial_markdown::pilot', []);
        $profiles = $settings['attribute_profiles'] ?? [];
        $type = $profiles[$handle] ?? null;
        if ($type === 'summary') {
            return $html->content('<p>' . h($page->getCollectionDescription()) . '</p>');
        }
        if ($type === 'date') {
            // The export already includes the public date.
            return '';
        }
        if (!$type) {
            throw new \RuntimeException('Unreviewed editorial attribute: ' . $handle);
        }
        $value = $page->getAttribute($handle);
        if ($type === 'image') {
            if (!$value instanceof File || !(new Checker($value))->canViewFile()) {
                return '';
            }
            $alt = empty($settings['image_alt_attribute']) ? ''
                : (string) $page->getAttribute($settings['image_alt_attribute']);
            return $html->content('<img src="{CCM:FID_' . (int) $value->getFileID() . '}" alt="' . h($alt) . '">');
        }
        if (is_array($value)) {
            $value = implode(', ', array_map(static fn($topic) => $topic->getTreeNodeName(), $value));
        }
        if (!is_scalar($value) || (string) $value === '') {
            return '';
        }
        $label = (string) $controller->attributeTitleText;
        $output = $type === 'link' ? '<a href="' . h((string) $value) . '">' . h($label) . '</a>'
            : h($label ? $label . ' — ' . $value : (string) $value);
        return $html->content('<p>' . $output . '</p>');
    }
}
