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
            if (!$page->isActive() || $page->isAliasPageOrExternalLink() || $page->isInTrash()
                || !$page->getVersionObject()?->isApprovedNow() || !(new Checker($page))->canViewPage()) {
                continue;
            }
            $selection = (string) $page->getAttribute(ArticleSource::SELECTION_ATTRIBUTE);
            if ((ArticleSource::LEGACY_OPTIONS[$selection] ?? $selection) === 'Exclude') {
                continue;
            }
            $url = rtrim((string) $page->getSite()->getSiteCanonicalURL(), '/') . ($page->getCollectionPath() ?: '/');
            $fields = [];
            if ($controller->includeName) {
                $fields[] = '<a href="' . h($url) . '">' . h($page->getCollectionName()) . '</a>';
            }
            if ($controller->includeDescription && $page->getCollectionDescription()) {
                $description = $page->getCollectionDescription();
                if ($controller->truncateSummaries) {
                    $description = app('helper/text')->wordSafeShortText($description, $controller->truncateChars);
                }
                $fields[] = h($description);
            }
            if (!$controller->includeName && $controller->useButtonForLink && $controller->buttonLinkText) {
                $fields[] = '<a href="' . h($url) . '">' . h($controller->buttonLinkText) . '</a>';
            }
            if ($fields) {
                $items[] = '<li>' . implode(' — ', $fields) . '</li>';
            }
        }
        $title = $controller->pageListTitle ? '<h3>' . h($controller->pageListTitle) . '</h3>' : '';
        $list = $items ? '<ul>' . implode('', $items) . '</ul>' : '';
        return $html->content($title . $list);
    }
}
