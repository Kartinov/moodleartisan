<?php

declare(strict_types=1);

namespace MoodleArtisan\Console;

use MoodleArtisan\Generator\GeneratedFile;
use MoodleArtisan\Support\NameValidator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'make:scope',
    description: 'Create a Moodle OAuth2 scope class (classes/route/scope/) and merge lang strings',
)]
final class MakeScopeCommand extends AbstractMakeComponentCommand
{
    protected function configure(): void
    {
        $this->configureBaseArguments();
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
        $stem = $this->stripSuffix($rawName, '_scope');
        if (!$this->validateStem($stem, $io)) {
            return Command::FAILURE;
        }

        $plugin = $ctx['plugin'];
        $title = NameValidator::toTitle($stem);
        $tokens = [
            'COMPONENT' => $plugin['component'],
            'COPYRIGHT' => $ctx['copyright'],
            'STEM' => $stem,
            'CLASS_TITLE' => $title,
        ];

        $files = [
            new GeneratedFile(
                sprintf('classes/route/scope/%s.php', $stem),
                $this->renderer->renderFile('components/scope.php.stub', $tokens)
            ),
        ];

        $dryRun = (bool) $input->getOption('dry-run');
        $langMerge = $this->mergeLangStrings($plugin, [
            'scope_' . $stem . '_summary' => $title,
            'scope_' . $stem . '_desc' => sprintf('Allows access to %s endpoints.', strtolower($title)),
        ], $dryRun);

        $modified = $langMerge['modified'] ? [$langMerge['relativePath']] : [];
        $notes = [];
        if (!$langMerge['modified']) {
            $notes[] = sprintf(
                "Ensure scope_%s_summary and scope_%s_desc exist in %s.",
                $stem,
                $stem,
                $langMerge['relativePath']
            );
        }

        return $this->finalizeWrite($input, $io, $plugin, $files, $notes, $modified, $output);
    }
}