<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

defined('C5_EXECUTE') or die('Access Denied.');

// Optional site-scoped backend. Never render content from the dashboard.
interface QueueAdministration
{
    public function overview(int $after, bool $failedOnly): array;

    public function retry(int $job, int $revision): bool;
}
