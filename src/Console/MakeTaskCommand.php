<?php

declare(strict_types=1);

namespace MoodleArtisan\Console;

use MoodleArtisan\Generator\GeneratedFile;
use MoodleArtisan\Support\NameValidator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'make:task',
    description: 'Create a Moodle scheduled or adhoc task (classes/task/) and register it in db/tasks.php',
)]
final class MakeTaskCommand extends AbstractMakeComponentCommand
{
    protected function configure(): void
    {
        $this->configureBaseArguments();
        $this
            ->addOption('adhoc', null, InputOption::VALUE_NONE, 'Create an adhoc_task instead of a scheduled_task')
            ->addOption('minute', null, InputOption::VALUE_REQUIRED, 'Cron minute expression for scheduled task', '*/15')
            ->addOption('hour', null, InputOption::VALUE_REQUIRED, 'Cron hour expression for scheduled task', '*');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $ctx = $this->resolvePluginContext($input, $io);
        if ($ctx === null) {
            return Command::FAILURE;
        }

        /** @var string $rawName */
        $rawName = $input->getArgument('name');
        $stem = $this->stripSuffix($rawName, '_task');
        if (!$this->validateStem($stem, $io)) {
            return Command::FAILURE;
        }

        $isAdhoc = (bool) $input->getOption('adhoc');
        $minute = is_string($input->getOption('minute')) ? trim($input->getOption('minute')) : '*/15';
        $hour = is_string($input->getOption('hour')) ? trim($input->getOption('hour')) : '*';

        $plugin = $ctx['plugin'];
        $title = NameValidator::toTitle($stem);
        $tokens = [
            'COMPONENT' => $plugin['component'],
            'LANG_COMPONENT' => $this->langComponent($plugin),
            'COPYRIGHT' => $ctx['copyright'],
            'STEM' => $stem,
            'CLASS_TITLE' => $title,
            'MINUTE' => $minute !== '' ? $minute : '*/15',
            'HOUR' => $hour !== '' ? $hour : '*',
        ];

        $stub = $isAdhoc ? 'components/adhoc_task.php.stub' : 'components/task.php.stub';
        $files = [
            new GeneratedFile(
                sprintf('classes/task/%s.php', $stem),
                $this->renderer->renderFile($stub, $tokens)
            ),
        ];

        $modified = [];
        $notes = [];
        $dryRun = (bool) $input->getOption('dry-run');

        if (!$isAdhoc) {
            $tasksDb = $plugin['path'] . '/db/tasks.php';
            if (!is_file($tasksDb)) {
                $files[] = new GeneratedFile(
                    'db/tasks.php',
                    $this->renderer->renderFile('components/tasks_db.php.stub', $tokens)
                );
            } else {
                $className = sprintf('%s\\task\\%s', $plugin['component'], $stem);
                $entry = sprintf(
                    "    [\n        'classname' => '%s',\n        'blocking' => 0,\n        'minute' => '%s',\n        'hour' => '%s',\n        'day' => '*',\n        'month' => '*',\n        'dayofweek' => '*',\n    ],",
                    $className,
                    $tokens['MINUTE'],
                    $tokens['HOUR']
                );
                $edit = $this->safeAppendPhpArrayEntry($plugin, 'db/tasks.php', 'tasks', $entry, $className, $dryRun);
                if ($edit['modified']) {
                    $modified[] = 'db/tasks.php';
                } elseif ($edit['skippedDuplicate']) {
                    $notes[] = 'db/tasks.php already registers ' . $className . '; skipped duplicate entry.';
                }
            }

            $langMerge = $this->mergeLangStrings($plugin, [
                'task_' . $stem => $title,
            ], $dryRun);
            if ($langMerge['modified']) {
                $modified[] = $langMerge['relativePath'];
            }
        }

        return $this->finalizeWrite($input, $io, $plugin, $files, $notes, $modified, $output);
    }
}