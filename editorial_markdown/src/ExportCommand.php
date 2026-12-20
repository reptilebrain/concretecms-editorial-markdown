<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

use Concrete\Core\Foundation\Command\HandlerAwareCommandInterface;

defined('C5_EXECUTE') or die('Access Denied.');

final class ExportCommand implements HandlerAwareCommandInterface
{
    public function __construct(public bool $dryRun, public bool $rebuild, public bool $incremental = false) {}

    public static function getHandler(): string
    {
        return ExportCommandHandler::class;
    }
}
