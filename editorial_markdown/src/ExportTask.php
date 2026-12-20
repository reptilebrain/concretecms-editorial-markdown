<?php

declare(strict_types=1);

namespace Concrete\Package\EditorialMarkdown\Src;

use Concrete\Core\Command\Task\Controller\AbstractController;
use Concrete\Core\Command\Task\Input\Definition\BooleanField;
use Concrete\Core\Command\Task\Input\Definition\Definition;
use Concrete\Core\Command\Task\Input\InputInterface;
use Concrete\Core\Command\Task\Runner\ProcessTaskRunner;
use Concrete\Core\Command\Task\Runner\TaskRunnerInterface;
use Concrete\Core\Command\Task\TaskInterface;

defined('C5_EXECUTE') or die('Access Denied.');

final class ExportTask extends AbstractController
{
    public function getName(): string
    {
        return t('Export Editorial Markdown');
    }

    public function getDescription(): string
    {
        return t('Builds the configured Markdown pilot from public article content. Run from the CLI.');
    }

    public function getInputDefinition(): ?Definition
    {
        $definition = new Definition();
        $definition->addField(new BooleanField('dry-run', t('Dry run'), t('Inspect and convert without publishing.')));
        $definition->addField(new BooleanField('rebuild', t('Rebuild'), t('Convert even when the source fingerprint matches.')));
        $definition->addField(new BooleanField('incremental', t('Incremental'), t('Process one experimental queue window in the private store.')));
        return $definition;
    }

    public function getTaskRunner(TaskInterface $task, InputInterface $input): TaskRunnerInterface
    {
        return new ProcessTaskRunner(
            $task,
            new ExportCommand($input->hasField('dry-run'), $input->hasField('rebuild'), $input->hasField('incremental')),
            $input,
            t('Inspecting public Markdown export.'),
        );
    }
}
