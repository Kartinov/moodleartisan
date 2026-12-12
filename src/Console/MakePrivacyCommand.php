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
    name: 'make:privacy',
    description: 'Generate a Privacy API provider (null or full userdata provider) and merge lang strings',
)]
final class MakePrivacyCommand extends AbstractMakeComponentCommand
{
    protected function configure(): void
    {
        $this->configureBaseArguments(requireName: false);
        $this->addOption('mode', null, InputOption::VALUE_REQUIRED, 'Provider mode: null or userdata', 'userdata');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $ctx = $this->resolvePluginContext($input, $io);
        if ($ctx === null) {
            return Command::FAILURE;
        }

        $mode = strtolower((string) ($input->getOption('mode') ?? 'userdata'));
        if (!in_array($mode, ['null', 'userdata'], true)) {
            $io->error(sprintf('Invalid --mode "%s". Allowed values: null, userdata.', $mode));
            return Command::FAILURE;
        }

        $plugin = $ctx['plugin'];
        $stub = $mode === 'null'
            ? 'common/classes/privacy/provider.php.stub'
            : 'common/classes/privacy/user_data_provider.php.stub';

        $files = [
            new GeneratedFile(
                'classes/privacy/provider.php',
                $this->renderer->renderFile($stub, [
                    'COMPONENT' => $plugin['component'],
                    'COPYRIGHT' => $ctx['copyright'],
                ])
            ),
        ];

        $dryRun = (bool) $input->getOption('dry-run');
        $title = NameValidator::toTitle($plugin['name']);
        $strings = $mode === 'null'
            ? ['privacy:metadata' => sprintf('The %s plugin does not store any personal data.', $title)]
            : [
                'privacy:metadata:' . $plugin['component'] => sprintf('Stores personal data for %s.', $title),
                'privacy:metadata:' . $plugin['component'] . ':userid' => 'The ID of the user associated with the record.',
                'privacy:metadata:' . $plugin['component'] . ':timemodified' => 'The time when the record was last modified.',
            ];

        $langMerge = $this->mergeLangStrings($plugin, $strings, $dryRun);
        $modified = $langMerge['modified'] ? [$langMerge['relativePath']] : [];

        return $this->finalizeWrite($input, $io, $plugin, $files, [], $modified, $output);
    }
}