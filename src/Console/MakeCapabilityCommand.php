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
    name: 'make:capability',
    description: 'Add a capability safely to db/access.php and merge its lang string',
)]
final class MakeCapabilityCommand extends AbstractMakeComponentCommand
{
    protected function configure(): void
    {
        $this->configureBaseArguments();
        $this
            ->addOption('captype', null, InputOption::VALUE_REQUIRED, 'Capability type: read or write', 'read')
            ->addOption('context', null, InputOption::VALUE_REQUIRED, 'Context level: system, course, module, block, user');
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
        $capAction = strtolower(trim($rawName));
        if (!$this->validateStem($capAction, $io)) {
            return Command::FAILURE;
        }

        $capType = strtolower((string) ($input->getOption('captype') ?? 'read'));
        if (!in_array($capType, ['read', 'write'], true)) {
            $io->error(sprintf('Invalid --captype "%s". Allowed values: read, write.', $capType));
            return Command::FAILURE;
        }

        $plugin = $ctx['plugin'];
        $defaultContext = match ($plugin['type']) {
            'mod' => 'module',
            'report' => 'course',
            'block' => 'block',
            default => 'system',
        };
        $contextOpt = strtolower((string) ($input->getOption('context') ?? $defaultContext));
        $contextConst = match ($contextOpt) {
            'system' => 'CONTEXT_SYSTEM',
            'course' => 'CONTEXT_COURSE',
            'module' => 'CONTEXT_MODULE',
            'block' => 'CONTEXT_BLOCK',
            'user' => 'CONTEXT_USER',
            default => '',
        };
        if ($contextConst === '') {
            $io->error(sprintf('Invalid --context "%s". Allowed: system, course, module, block, user.', $contextOpt));
            return Command::FAILURE;
        }

        $capKey = $plugin['type'] . '/' . $plugin['name'] . ':' . $capAction;
        $langKey = $plugin['name'] . ':' . $capAction;
        $title = NameValidator::toTitle($capAction);

        $files = [];
        $modified = [];
        $notes = [];
        $dryRun = (bool) $input->getOption('dry-run');
        $accessDb = $plugin['path'] . '/db/access.php';

        if (!is_file($accessDb)) {
            $files[] = new GeneratedFile(
                'db/access.php',
                $this->renderer->renderFile('components/access_db.php.stub', [
                    'COMPONENT' => $plugin['component'],
                    'COPYRIGHT' => $ctx['copyright'],
                    'CAP_KEY' => $capKey,
                    'CAP_TYPE' => $capType,
                    'CONTEXT_LEVEL' => $contextConst,
                ])
            );
        } else {
            $entry = sprintf(
                "    '%s' => [\n        'captype' => '%s',\n        'contextlevel' => %s,\n        'archetypes' => [\n            'manager' => CAP_ALLOW,\n        ],\n    ],",
                $capKey,
                $capType,
                $contextConst
            );
            $edit = $this->safeAppendPhpArrayEntry($plugin, 'db/access.php', 'capabilities', $entry, "'" . $capKey . "'", $dryRun);
            if ($edit['modified']) {
                $modified[] = 'db/access.php';
            } elseif ($edit['skippedDuplicate']) {
                $notes[] = 'db/access.php already defines ' . $capKey . '; skipped duplicate entry.';
            }
        }

        $langMerge = $this->mergeLangStrings($plugin, [
            $langKey => sprintf('%s %s', $title, NameValidator::toTitle($plugin['name'])),
        ], $dryRun);
        if ($langMerge['modified']) {
            $modified[] = $langMerge['relativePath'];
        }

        return $this->finalizeWrite($input, $io, $plugin, $files, $notes, $modified, $output);
    }
}