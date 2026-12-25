<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

use Concrete\Core\Block\Block;
use Concrete\Core\Database\Connection\Connection;

defined('C5_EXECUTE') or die('Access Denied.');

final class CoreBlockConverter implements BlockConverter
{
    public function convert(Block $block, EditorialHtml $html, ?CatalogPlacements $placements = null): string
    {
        // FAQ entries are read separately below. A verified FAQ needs no second controller load.
        $controller = $placements?->coreController($block) ?? $block->getController();
        return match ($block->getBlockTypeHandle()) {
            'google_map' => $this->map($controller->getBlockControllerData(), $html),
            'horizontal_rule' => $html->content('<hr>'),
            'faq' => $this->faq((int) $block->getBlockID(), $html),
            'youtube' => $this->youtube($controller, $html),
            'file' => $this->file($controller, $html),
            'feature' => $this->feature($controller->getBlockControllerData(), $html),
            'testimonial' => $this->testimonial($controller->getBlockControllerData(), $html),
        };
    }

    private function map(object $record, EditorialHtml $html): string
    {
        // The default view exposes the coordinates but not the original address.
        $lat = $record->latitude;
        $lng = $record->longitude;
        if (!is_numeric($lat) || !is_numeric($lng) || !(abs((float) $lat) <= 90 && abs((float) $lng) <= 180)) {
            throw new \RuntimeException('Invalid map coordinates.');
        }
        $title = trim((string) $record->title);
        $url = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($lat . ',' . $lng);
        return $html->content('<p><a href="' . h($url) . '">' . h($title !== '' ? $title : 'Google Maps') . '</a></p>');
    }

    private function faq(int $id, EditorialHtml $html): string
    {
        // Keep native file and page references intact until the permission checks.
        $entries = app(Connection::class)->fetchAllAssociative(
            'SELECT title, linkTitle, description FROM btFaqEntries WHERE bID = ? ORDER BY sortOrder, id',
            [$id],
        );
        $parts = [];
        foreach ($entries as $entry) {
            $title = trim((string) $entry['title']) ?: trim((string) $entry['linkTitle']);
            $parts[] = $html->content('<h3>' . h($title) . '</h3>' . $entry['description']);
        }
        return implode("\n", $parts);
    }

    private function youtube(object $controller, EditorialHtml $html): string
    {
        $controller->view();
        $list = (string) $controller->get('playListID');
        $video = (string) $controller->get('videoID');
        $title = trim((string) $controller->get('title'));
        if (preg_match('/^[a-zA-Z0-9_-]+$/D', $list)) {
            $url = 'https://www.youtube.com/playlist?list=' . $list;
        } elseif (preg_match('/^[a-zA-Z0-9_-]{11}$/D', $video)) {
            $url = 'https://www.youtube.com/watch?v=' . $video;
        } else {
            throw new \RuntimeException('Invalid YouTube video or playlist.');
        }
        return $html->content('<p><a href="' . $url . '">' . h($title ?: 'YouTube') . '</a></p>');
    }

    private function file(object $controller, EditorialHtml $html): string
    {
        $id = (int) $controller->getFileID();
        $label = trim((string) $controller->getLinkText());
        return $html->content('<p><a href="{CCM:FID_DL_' . $id . '}">' . h($label ?: 'Download') . '</a></p>');
    }

    private function feature(object $record, EditorialHtml $html): string
    {
        $tag = in_array($record->titleFormat, ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p'], true) ? $record->titleFormat : 'h3';
        $url = (string) $record->externalLink;
        if ($url === '' && $record->internalLinkCID) {
            $url = '{CCM:CID_' . (int) $record->internalLinkCID . '}';
        }
        $title = h((string) $record->title);
        if ($url !== '' && $title !== '') {
            $title = '<a href="' . h($url) . '">' . $title . '</a>';
        }
        $image = $record->fID ? $html->imageFigure((int) $record->fID, [], $url) : '';
        return $image . $html->content("<$tag>$title</$tag>" . $record->paragraph);
    }

    private function testimonial(object $record, EditorialHtml $html): string
    {
        $text = '<blockquote><p>' . nl2br(h((string) $record->paragraph)) . '</p></blockquote>';
        $name = h((string) $record->name);
        // The standard template only displays company details alongside a position.
        if ($record->position) {
            $label = h((string) ($record->company ?: $record->position));
            if ($record->companyURL) {
                $label = '<a href="' . h($record->companyURL) . '">' . $label . '</a>';
            }
            $name .= ($name !== '' ? ', ' : '') . ($record->company ? h($record->position) . ', ' : '') . $label;
        }
        $portrait = $record->fID ? $html->imageFigure((int) $record->fID) : '';
        $award = $record->awardImageID ? $html->imageFigure((int) $record->awardImageID) : '';
        return $portrait . $html->content($text . '<p>' . $name . '</p>') . $award;
    }
}
