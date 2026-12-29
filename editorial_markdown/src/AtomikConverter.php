<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

use Concrete\Core\Block\Block;
use Concrete\Core\Database\Connection\Connection;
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
        'blocks/gallery/view.php' => '631d49692937f2460f83309571db1dfcc6daf96563f51d744945586fa6e062db',
        'blocks/gallery/templates/logos.php' => '8c1205149b34cdde078ac21a414ece4f998caef1bc876a1259dafab1eab584b4',
        'blocks/hero_image/templates/offset_title.php' => 'fb220ff8dd0c0f7e5c87321e9c4dc809af7fa00b51af53936e011ce8ca31e3d8',
        'blocks/image_slider/view.php' => '08bba5ec7baab3c7c28b4a54509482a99aac05f82710ff00b975935a8a2a804b',
        'blocks/image_slider/templates/hero_slider.php' => 'f298ebcfa668ee75fe2c21b277f6b29973a1c168eccfed3abc1ed1ddb3748f46',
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
            'gallery' => \Concrete\Block\Gallery\Controller::class,
            'hero_image' => \Concrete\Block\HeroImage\Controller::class,
            'image_slider' => \Concrete\Block\ImageSlider\Controller::class,
            'feature' => \Concrete\Block\Feature\Controller::class,
            'feature_link' => \Concrete\Block\FeatureLink\Controller::class,
            'testimonial' => \Concrete\Block\Testimonial\Controller::class,
            'page_list' => \Concrete\Block\PageList\Controller::class,
            default => null,
        };
        $template = basename($file);
        $relative = "blocks/$type/" . ($template === 'view.php' ? '' : 'templates/') . $template;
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
        switch ($block->getBlockTypeHandle()) {
            case 'page_list':
                return $this->cards($block, $html);
            case 'gallery':
                return $this->gallery($block->getBlockID(), $html);
            case 'image_slider':
                return $this->slides($block->getBlockID(), $html);
            case 'hero_image':
                $hero = $this->controller->getBlockControllerData();
                if (!$hero->image) {
                    return '';
                }
                return $this->image($html, (int) $hero->image) . $this->feature($hero, $html, true);
        }
        $record = $this->controller->getBlockControllerData();
        return match ($this->template) {
            'stacked.php', 'stacked_primary.php' => $this->feature($record, $html, false),
            'view.php' => $this->feature($record, $html, true),
            'hero_testimonial.php', 'testimonial_circle.php' => $this->testimonial($record, $html),
        };
    }

    // Resolve each file through the guest parser without adding File Manager metadata.
    private function image(EditorialHtml $html, int $id, string $alt = '', string $link = ''): string
    {
        $tag = '<img src="{CCM:FID_' . $id . '}" alt="' . h($alt) . '">';
        if ($link !== '') {
            $tag = '<a href="' . h($link) . '">' . $tag . '</a>';
        }
        return $html->content('<p>' . $tag . '</p>');
    }

    private function gallery(int $id, EditorialHtml $html): string
    {
        // Gallery::view also builds editor metadata and thumbnails. Only read the
        // ordered file IDs and the two public labels used by the regular view.
        $logos = $this->template === 'logos.php';
        $query = $logos
            ? 'SELECT fID FROM btGalleryEntries WHERE bID = ? ORDER BY idx, eID'
            : "SELECT e.fID, c.value AS caption, h.value AS hover
                FROM btGalleryEntries e
                LEFT JOIN btGalleryEntryDisplayChoices c ON c.entryID = e.eID AND c.dcKey = 'caption'
                LEFT JOIN btGalleryEntryDisplayChoices h ON h.entryID = e.eID AND h.dcKey = 'hover_caption'
                WHERE e.bID = ? ORDER BY e.idx, e.eID";
        $out = '';
        foreach (app(Connection::class)->fetchAllAssociative($query, [$id]) as $row) {
            $out .= $this->image($html, (int) $row['fID']);
            if (!$logos) {
                foreach (array_unique([(string) $row['caption'], (string) $row['hover']]) as $label) {
                    if (trim($label) !== '') {
                        $out .= '<p>' . h($label) . '</p>';
                    }
                }
            }
        }
        return $out;
    }

    private function slides(int $id, EditorialHtml $html): string
    {
        // Preserve Concrete placeholders until the guest parser checks their targets.
        $rows = app(Connection::class)->fetchAllAssociative(
            'SELECT fID, linkURL, internalLinkCID, title, description FROM btImageSliderEntries WHERE bID = ? ORDER BY sortOrder',
            [$id],
        );
        $out = '';
        foreach ($rows as $row) {
            $url = (string) $row['linkURL'];
            if ($url === '' && $row['internalLinkCID']) {
                $url = '{CCM:CID_' . (int) $row['internalLinkCID'] . '}';
            }
            $title = trim((string) $row['title']);
            $out .= $this->image($html, (int) $row['fID'], $title ?: 'slide', $url);
            if ($title !== '') {
                $out .= '<h2>' . h($title) . '</h2>';
            }
            if ($row['description']) {
                $out .= $html->content((string) $row['description']);
            }
        }
        return $out;
    }

    private function feature(object $record, EditorialHtml $html, bool $button): string
    {
        $tag = in_array($record->titleFormat, ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p'], true) ? $record->titleFormat : 'h3';
        if ($this->template === 'offset_title.php') {
            $tag = 'h1';
        }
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
                $page->getSummaryCategoryHandle(),
                $page->getSummaryIdentifier(),
                $template,
                $entry->getData(),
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
