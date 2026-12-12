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
    name: 'make:event',
    description: 'Create a Moodle Event API class (classes/event/) and merge lang strings',
)]
final class MakeEventCommand extends AbstractMakeComponentCommand
{
    protected function configure(): void
    {
        $this->configureBaseArguments();
        $this
            ->addOption('crud', null, InputOption::VALUE_REQUIRED, 'CRUD action: c, r, u, or d', 'r')
            ->addOption('table', null, InputOption::VALUE_REQUIRED, 'Optional objecttable database table name');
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
        $stem = strtolower(trim($rawName));
        if (!$this->validateStem($stem, $io)) {
            return Command::FAILURE;
        }

        $crud = strtolower((string) ($input->getOption('crud') ?? 'r'));
        if (!in_array($crud, ['c', 'r', 'u', 'd'], true)) {
            $io->error(sprintf('Invalid --crud value "%s". Allowed values: c, r, u, d.', $crud));
            return Command::FAILURE;
        }

        $tableOpt = $input->getOption('table');
        $table = is_string($tableOpt) ? trim($tableOpt) : '';

        $plugin = $ctx['plugin'];
        $title = NameValidator::toTitle($stem);
        $tokens = [
            'COMPONENT' => $plugin['component'],
            'LANG_COMPONENT' => $this->langComponent($plugin),
            'COPYRIGHT' => $ctx['copyright'],
            'STEM' => $stem,
            'CLASS_TITLE' => $title,
            'CRUD' => $crud,
            'OBJECT_TABLE' => $table,
        ];
        $flags = ['HAS_TABLE' => $table !== ''];

        $files = [
            new GeneratedFile(
                sprintf('classes/event/%s.php', $stem),
                $this->renderer->renderFile('components/event.php.stub', $tokens, $flags)
            ),
        ];

        $dryRun = (bool) $input->getOption('dry-run');
        $langMerge = $this->mergeLangStrings($plugin, [
            'event_' . $stem => $title,
        ], $dryRun);
        $modified = $langMerge['modified'] ? [$langMerge['relativePath']] : [];

        return $this->finalizeWrite($input, $io, $plugin, $files, [], $modified, $output);
    }
}