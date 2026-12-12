<?php

declare(strict_types=1);

namespace MoodleArtisan\Console;

use MoodleArtisan\Generator\GeneratedFile;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'make:settings',
    description: 'Create an admin settings.php page and merge starter setting strings',
)]
final class MakeSettingsCommand extends AbstractMakeComponentCommand
{
    protected function configure(): void
    {
        $this->configureBaseArguments(requireName: false);
        $this->addOption('category', null, InputOption::VALUE_REQUIRED, 'Admin tree parent category (e.g. localplugins, tools, reports)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $ctx = $this->resolvePluginContext($input, $io);
        if ($ctx === null) {
            return Command::FAILURE;
        }

        $plugin = $ctx['plugin'];
        $catOpt = $input->getOption('category');
        $category = is_string($catOpt) && trim($catOpt) !== ''
            ? trim($catOpt)
            : match ($plugin['type']) {
                'tool' => 'tools',
                'report' => 'reports',
                'block' => 'blocksettings',
                'mod' => 'modsettings',
                default => 'localplugins',
            };

        $tokens = [
            'COMPONENT' => $plugin['component'],
            'LANG_COMPONENT' => $this->langComponent($plugin),
            'COPYRIGHT' => $ctx['copyright'],
            'ADMIN_CATEGORY' => $category,
        ];

        $files = [
            new GeneratedFile(
                'settings.php',
                $this->renderer->renderFile('components/settings.php.stub', $tokens)
            ),
        ];

        $dryRun = (bool) $input->getOption('dry-run');
        $langMerge = $this->mergeLangStrings($plugin, [
            'setting_enabled' => 'Enable plugin',
            'setting_enabled_desc' => 'Enable or disable this plugin feature.',
        ], $dryRun);
        $modified = $langMerge['modified'] ? [$langMerge['relativePath']] : [];

        return $this->finalizeWrite($input, $io, $plugin, $files, [], $modified, $output);
    }
}