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
    name: 'make:report',
    description: 'Create a Moodle Report Builder entity and datasource with lang strings',
)]
final class MakeReportCommand extends AbstractMakeComponentCommand
{
    protected function configure(): void
    {
        $this->configureBaseArguments();
        $this->addOption('table', null, InputOption::VALUE_REQUIRED, 'Main Moodle database table name (without prefix)');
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

        $plugin = $ctx['plugin'];
        $tableOpt = $input->getOption('table');
        $tableName = is_string($tableOpt) && trim($tableOpt) !== ''
            ? strtolower(trim($tableOpt))
            : ($plugin['type'] === 'mod' ? $plugin['name'] : $plugin['component']);

        $title = NameValidator::toTitle($stem);
        $tokens = [
            'COMPONENT' => $plugin['component'],
            'LANG_COMPONENT' => $this->langComponent($plugin),
            'COPYRIGHT' => $ctx['copyright'],
            'STEM' => $stem,
            'CLASS_TITLE' => $title,
            'TABLE_NAME' => $tableName,
        ];

        $files = [
            new GeneratedFile(
                sprintf('classes/reportbuilder/local/entities/%s.php', $stem),
                $this->renderer->renderFile('components/reportbuilder_entity.php.stub', $tokens)
            ),
            new GeneratedFile(
                sprintf('classes/reportbuilder/datasource/%s.php', $stem),
                $this->renderer->renderFile('components/reportbuilder_datasource.php.stub', $tokens)
            ),
        ];

        $dryRun = (bool) $input->getOption('dry-run');
        $langMerge = $this->mergeLangStrings($plugin, [
            'report_entity_' . $stem => $title,
            'report_datasource_' . $stem => $title . ' report',
        ], $dryRun);
        $modified = $langMerge['modified'] ? [$langMerge['relativePath']] : [];

        return $this->finalizeWrite($input, $io, $plugin, $files, [], $modified, $output);
    }
}