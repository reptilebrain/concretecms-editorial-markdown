<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

use Concrete\Core\Block\Block;
use Concrete\Core\Http\Request;
use Concrete\Core\Permission\Checker;

defined('C5_EXECUTE') or die('Access Denied.');

final class PageListConverter implements BlockConverter
{
    public function convert(Block $block, EditorialHtml $html): string
    {
        $controller = $block->getController();
        // Page List uses the current page for current-parent and related-topic filters.
        $original = Request::getInstance();
        $context = clone $original;
        $context->setCurrentPage($block->getBlockCollectionObject());
        Request::setInstance($context);
        try {
            $controller->on_start();
            $controller->view();
            $pages = $controller->get('pages', []);
        } finally {
            Request::setInstance($original);
        }
        $items = [];
        foreach ($pages as $page) {
            if (!$page->isActive() || !(new Checker($page))->canViewPage()) {
                continue;
            }
            $url = rtrim((string) $page->getSite()->getSiteCanonicalURL(), '/') . ($page->getCollectionPath() ?: '/');
            $item = '<a href="' . h($url) . '">' . h($page->getCollectionName()) . '</a>';
            if ($controller->includeDescription && $page->getCollectionDescription()) {
                $item .= ' — ' . h($page->getCollectionDescription());
            }
            $items[] = '<li>' . $item . '</li>';
        }
        return $items ? $html->content('<ul>' . implode('', $items) . '</ul>') : '';
    }
}
