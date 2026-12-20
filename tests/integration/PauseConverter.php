<?php

declare(strict_types=1);

use Concrete\Core\Block\Block;
use Concrete\Package\EditorialMarkdown\Src\BlockConverter;
use Concrete\Package\EditorialMarkdown\Src\EditorialHtml;

defined('C5_EXECUTE') or die('Access Denied.');

final class PauseConverter implements BlockConverter
{
    public function convert(Block $block, EditorialHtml $html): string
    {
        $directory = getenv('MARKDOWN_TEST_DIR');
        if (in_array(PHP_SAPI, ['cli-server', 'fpm-fcgi'], true) && $directory && @rename($directory . '/arm', $directory . '/reading')) {
            $deadline = hrtime(true) + 15_000_000_000;
            do {
                clearstatcache(true, $directory . '/resume');
                if (is_file($directory . '/resume')) {
                    return '<p>Revocable content.</p>';
                }
                usleep(20_000);
            } while (hrtime(true) < $deadline);
            throw new RuntimeException('Timed out waiting for the test to resume index validation.');
        }

        return '<p>Revocable content.</p>';
    }
}
