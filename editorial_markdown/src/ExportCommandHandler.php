<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

use Concrete\Core\Command\Task\Output\OutputAwareInterface;
use Concrete\Core\Command\Task\Output\OutputAwareTrait;

defined('C5_EXECUTE') or die('Access Denied.');

final class ExportCommandHandler implements OutputAwareInterface
{
    use OutputAwareTrait;

    public function __construct(private ExportStore $store) {}

    public function __invoke(ExportCommand $command): void
    {
        if (app('config/database')->get('editorial_markdown::pilot.delivery') === 'direct') {
            $this->output->write('Direct delivery is active. No export needed.');
            return;
        }
        $settings = app('config/database')->get('editorial_markdown::pilot', []);
        if (empty($settings['enabled']) || (!$command->incremental && !empty($settings['incremental']) && !($settings['text_index'] ?? true))) {
            $this->output->write('No scheduled export needed.');
            return;
        }
        try {
            if ($command->incremental) {
                if ($command->dryRun || $command->rebuild || !app('config/database')->get('editorial_markdown::pilot.incremental', false)) {
                    throw new \RuntimeException('Enable the incremental pilot and run --incremental alone.');
                }
                $queue = new ExportQueue(new Metadata(app(\Concrete\Core\Database\Connection\Connection::class)));
                $results = $queue->drain();
                $this->output->write(sprintf('Incremental jobs: %d, checked: %d', count($results), $queue->checked));
                return;
            }
            $this->output->write($this->store->build($command->dryRun, $command->rebuild));
        } catch (\Throwable $error) {
            app('log')->error('Editorial Markdown build failed: ' . $error->getMessage());
            $this->output->writeError('Editorial Markdown: ' . $error->getMessage());
            throw $error;
        }
    }
}
