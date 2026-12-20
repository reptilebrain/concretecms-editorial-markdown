<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

use Concrete\Core\Block\Block;

defined('C5_EXECUTE') or die('Access Denied.');

interface BlockConverter
{
    public function convert(Block $block, EditorialHtml $html): string;
}
