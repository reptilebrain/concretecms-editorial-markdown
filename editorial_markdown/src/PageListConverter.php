<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

use Concrete\Block\PageList\Controller as PageListController;
use Concrete\Core\Block\Block;
use Concrete\Core\Http\Request;
use Concrete\Core\Page\PageList;
use Concrete\Core\Permission\Checker;
use Concrete\Core\Search\Pagination\PaginationFactory;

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
            $list = $controller->on_start();
            if (get_class($controller) !== PageListController::class) {
                // A site override can change the selection in view().
                $controller->view();
                $pages = $controller->get('pages', []);
            } elseif ($controller->num > 0) {
                // Mirror Core's selection, without probing for a next page or building a pager view.
                $list->setItemsPerPage($controller->num);
                $list->getPagerManager()->sortListByCursor($list, $list->getActiveSortDirection());
                $style = $controller->paginate
                    ? PaginationFactory::PERMISSIONED_PAGINATION_STYLE_FULL
                    : PaginationFactory::PERMISSIONED_PAGINATION_STYLE_PAGER;
                $request = $controller->getRequest();
                if ($controller->paginate && $list instanceof PageList && $list->getPermissionsChecker() === null
                    && !$request->query->has($list->getQueryPaginationPageParameter())) {
                    $pages = $this->firstPage($list, (int) $controller->num);
                } else {
                    $factory = new PaginationFactory($request);
                    $pages = $factory->createPaginationObject($list, $style)->getCurrentPageResults();
                }
            } else {
                $pages = $list->getResults();
            }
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

    private function firstPage(PageList $list, int $size): array
    {
        // Keep the 1,000 candidate ceiling and ordering of Core 9.5's PermissionablePagination.
        // Limiting SQL to $size would lose later matches when a guest cannot read an early row.
        $list->getQueryObject()->setMaxResults(1000);
        $pages = [];
        foreach ($list->executeGetResults() as $row) {
            // Core performs its own permission and version checks before counting a match.
            $page = $list->getResult($row);
            if ($page !== null) {
                $pages[] = $page;
                if (count($pages) === $size) {
                    break;
                }
            }
        }
        return $pages;
    }
}
