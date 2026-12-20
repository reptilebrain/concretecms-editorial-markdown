<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

use Concrete\Core\Block\Events\BlockEdit;

defined('C5_EXECUTE') or die('Access Denied.');

final class QueueEvents
{
    public static function listen(callable $signal): void
    {
        $events = app('director');
        foreach (['on_page_update', 'on_page_version_approve', 'on_page_move'] as $name) {
            $events->addListener($name, static function ($event) use ($signal) {
                $signal('page', (int) $event->getPageObject()->getCollectionID());
            });
        }
        foreach (['on_file_version_update_title', 'on_file_version_update_description'] as $name) {
            $events->addListener($name, static function ($event) use ($signal) {
                $signal('file', (int) $event->getFileVersionObject()->getFileID());
            });
        }
        $events->addListener('on_block_edit', static function (BlockEdit $event) use ($signal) {
            $signal('block', (int) $event->getSubject()->getBlockID());
        });
    }
}
