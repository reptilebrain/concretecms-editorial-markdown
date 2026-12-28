<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

use Concrete\Core\Block\Block;
use Concrete\Core\Http\Request;
use Concrete\Core\Permission\Checker;
use Concrete\Core\Summary\SummaryObject;
use Concrete\Core\Summary\SummaryObjectExtractor;
use Concrete\Core\Summary\Template\RendererFilterer;
use Concrete\Core\Summary\Template\TemplateLocator;

defined('C5_EXECUTE') or die('Access Denied.');

final class AtomikConverter implements BlockConverter
{
    // Reviewed Concrete 9.5.8 files. A matching filename alone cannot establish field visibility.
    private const FILES = [
        'blocks/feature/templates/stacked.php' => '4d5db6983f63a282a9a89f9bec19755ba22a7aa35e5aa8d9189f14203710bf7d',
        'blocks/feature/templates/stacked_primary.php' => '36a81f11a6f9661490a6eae3c3361258c72b23713dbfd8e75acf97d48c7a9b24',
        'blocks/feature_link/view.php' => 'c66bebde776debf30c619c0ce5cbee2b99885df91a96382e6f98df10eccd120c',
        'blocks/page_list/templates/blog_entry_grid.php' => '4d53a0cf992de6467e4887ad16e6f6a79b382f426faed209934f1865fe355f04',
        'blocks/page_list/templates/resource_list.php' => '8e4c9ae9ea3ea856d78ba0bfa0c51d19f7f1e16d94df67d0c96b2cc4c19e2050',
        'blocks/testimonial/templates/hero_testimonial.php' => '81800000eaf570d281d7b33c05aafdfcddbb6d1c8bb9946c298b73900743d75e',
        'blocks/testimonial/templates/testimonial_circle.php' => '3e012d534342e849634bce1f32f54fccfda70aaf6ab1169544c398e2adae87c2',
        'elements/summary/templates/blog_entry_card.php' => '4f11b07f689457ef5dbd08da1c483c18888ba16d0189dd11405e5a7c2d0a7137',
        'elements/summary/templates/resource_page.php' => '0f805a00194804df8896fb5f7fa06d338b49c844c1c9826923c712d618251030',
    ];

    private function __construct(private string $template, private object $controller) {}

    private static function stock(string $file, string $relative): bool
    {
        return isset(self::FILES[$relative]) && is_file($file)
            && realpath($file) === realpath(DIR_BASE_CORE . '/themes/atomik/' . $relative)
            && hash_file('sha256', $file) === self::FILES[$relative];
    }

    public static function resolve(Block $block, string $type, string $file): ?self
    {
        $class = match ($type) {
            'feature' => \Concrete\Block\Feature\Controller::class,
            'feature_link' => \Concrete\Block\FeatureLink\Controller::class,
            'testimonial' => \Concrete\Block\Testimonial\Controller::class,
            'page_list' => \Concrete\Block\PageList\Controller::class,
            default => null,
        };
        $template = basename($file);
        $relative = "blocks/$type/" . ($type === 'feature_link' ? '' : 'templates/') . $template;
        if (!$class || !self::stock($file, $relative)) {
            return null;
        }
        $controller = $block->getController();
        if (get_class($controller) !== $class || ($type === 'page_list' && $controller->orderBy === 'random')) {
            return null;
        }
        return new self($template, $controller);
    }

    public function convert(Block $block, EditorialHtml $html): string
    {
        if ($block->getBlockTypeHandle() === 'page_list') {
            return $this->cards($block, $html);
        }
        $record = $this->controller->getBlockControllerData();
        return match ($this->template) {
            'stacked.php', 'stacked_primary.php' => $this->feature($record, $html, false),
            'view.php' => $this->feature($record, $html, true),
            'hero_testimonial.php', 'testimonial_circle.php' => $this->testimonial($record, $html),
        };
    }

    private function feature(object $record, EditorialHtml $html, bool $button): string
    {
        $tag = in_array($record->titleFormat, ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p'], true) ? $record->titleFormat : 'h3';
        $url = (string) ($button ? $record->buttonExternalLink : $record->externalLink);
        $id = (int) ($button ? $record->buttonInternalLinkCID : $record->internalLinkCID);
        if ($url === '' && $id) {
            $url = '{CCM:CID_' . $id . '}';
        } elseif ($url === '' && $button && $record->buttonFileLinkID) {
            $url = '{CCM:FID_DL_' . (int) $record->buttonFileLinkID . '}';
        }
        $title = $record->title ? h((string) $record->title) : '';
        $label = $button ? h((string) $record->buttonText) : $title;
        if ($url !== '' && $label !== '') {
            $label = '<a href="' . h($url) . '">' . $label . '</a>';
        }
        $heading = $title === '' ? '' : "<$tag>" . ($button ? $title : $label) . "</$tag>";
        $text = $button ? $record->body : $record->paragraph;
        return $html->content($heading . ($text ?: '') . ($button && $label !== '' ? "<p>$label</p>" : ''));
    }

    private function testimonial(object $record, EditorialHtml $html): string
    {
        $hero = $this->template === 'hero_testimonial.php';
        $quote = trim((string) $record->paragraph);
        $text = $quote === '' ? '' : '<blockquote><p>' . h($quote) . '</p></blockquote>';
        $parts = [h((string) $record->name)];
        if ($record->position) {
            if ($record->company) {
                $parts[] = h($record->position);
            }
            $label = h($record->company ?: $record->position);
            $parts[] = $record->companyURL ? '<a href="' . h($record->companyURL) . '">' . $label . '</a>' : $label;
        }
        $name = implode(', ', array_filter($parts, 'strlen'));
        $credit = $name === '' ? '' : "<p>$name</p>";
        $portrait = $record->fID ? $html->imageFigure((int) $record->fID) : '';
        $award = $hero && $record->awardImageID ? $html->imageFigure((int) $record->awardImageID) : '';
        return $award . ($hero ? $html->content($text) : '') . $portrait . $html->content($credit . ($hero ? '' : $text));
    }

    private function cards(Block $block, EditorialHtml $html): string
    {
        $controller = $this->controller;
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
        $handle = $this->template === 'resource_list.php' ? 'resource_page' : 'blog_entry_card';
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
            // Follow Renderer::renderSummaryForObject but never execute the summary view.
            $entry = app(RendererFilterer::class)->getSpecificTemplateIfExists($page, $handle);
            if (!$entry || !($template = $entry->getTemplate())) {
                continue;
            }
            $file = app(TemplateLocator::class)->getFileToRender($template);
            if (!$file || !self::stock($file, "elements/summary/templates/$handle.php")) {
                continue;
            }
            $fields = app(SummaryObjectExtractor::class)->getData(new SummaryObject(
                $page->getSummaryCategoryHandle(), $page->getSummaryIdentifier(), $template, $entry->getData(),
            ));
            foreach ($template->getRequiredFields() as $required) {
                if (!isset($fields[$required->getFieldIdentifier()])) {
                    continue 2;
                }
            }
            $title = trim((string) ($fields['title'] ?? ''));
            $link = (string) ($fields['link'] ?? '');
            if ($title === '' || $link === '') {
                continue;
            }
            $description = $handle === 'resource_page' ? trim((string) ($fields['description'] ?? '')) : '';
            $items[] = '<li><a href="' . h($link) . '">' . h($title) . '</a>'
                . ($description === '' ? '' : ' — ' . h($description)) . '</li>';
        }
        $title = $controller->pageListTitle ? '<h3>' . h($controller->pageListTitle) . '</h3>' : '';
        return $html->content($title . ($items ? '<ul>' . implode('', $items) . '</ul>' : ''));
    }
}
