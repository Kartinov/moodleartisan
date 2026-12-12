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
    name: 'make:external',
    description: 'Create a Moodle External API class (classes/external/) and register it in db/services.php',
)]
final class MakeExternalCommand extends AbstractMakeComponentCommand
{
    protected function configure(): void
    {
        $this->configureBaseArguments();
        $this
            ->addOption('type', null, InputOption::VALUE_REQUIRED, 'Service type: read or write', 'read')
            ->addOption('ajax', null, InputOption::VALUE_NEGATABLE, 'Expose function to core/ajax', true)
            ->addOption('capability', null, InputOption::VALUE_REQUIRED, 'Optional required capability');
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

        $serviceType = strtolower((string) ($input->getOption('type') ?? 'read'));
        if (!in_array($serviceType, ['read', 'write'], true)) {
            $io->error(sprintf('Invalid --type "%s". Allowed values: read, write.', $serviceType));
            return Command::FAILURE;
        }

        $isAjax = (bool) ($input->getOption('ajax') ?? true);
        $plugin = $ctx['plugin'];
        $capOpt = $input->getOption('capability');
        $capability = is_string($capOpt) && trim($capOpt) !== ''
            ? trim($capOpt)
            : (in_array($plugin['type'], ['local', 'mod', 'tool', 'report'], true)
                ? $plugin['type'] . '/' . $plugin['name'] . ':view'
                : '');

        $title = NameValidator::toTitle($stem);
        $tokens = [
            'COMPONENT' => $plugin['component'],
            'COPYRIGHT' => $ctx['copyright'],
            'STEM' => $stem,
            'CLASS_TITLE' => $title,
            'SERVICE_TYPE' => $serviceType,
            'AJAX_BOOL' => $isAjax ? 'true' : 'false',
            'CAPABILITY' => $capability,
        ];
        $flags = ['HAS_CAP' => $capability !== ''];

        $files = [
            new GeneratedFile(
                sprintf('classes/external/%s.php', $stem),
                $this->renderer->renderFile('components/external.php.stub', $tokens, $flags)
            ),
        ];

        $modified = [];
        $notes = [];
        $dryRun = (bool) $input->getOption('dry-run');
        $servicesDb = $plugin['path'] . '/db/services.php';
        $methodKey = $plugin['component'] . '_' . $stem;

        if (!is_file($servicesDb)) {
            $files[] = new GeneratedFile(
                'db/services.php',
                $this->renderer->renderFile('components/services_db.php.stub', $tokens, $flags)
            );
        } else {
            $capLine = $capability !== '' ? sprintf("\n        'capabilities' => '%s',", $capability) : '';
            $entry = sprintf(
                "    '%s' => [\n        'classname' => '%s\\external\\%s',\n        'description' => '%s external function for %s.',\n        'type' => '%s',\n        'ajax' => %s,\n        'loginrequired' => true,%s\n    ],",
                $methodKey,
                $plugin['component'],
                $stem,
                $title,
                $plugin['component'],
                $serviceType,
                $isAjax ? 'true' : 'false',
                $capLine
            );
            $edit = $this->safeAppendPhpArrayEntry($plugin, 'db/services.php', 'functions', $entry, "'" . $methodKey . "'", $dryRun);
            if ($edit['modified']) {
                $modified[] = 'db/services.php';
            } elseif ($edit['skippedDuplicate']) {
                $notes[] = 'db/services.php already defines ' . $methodKey . '; skipped duplicate entry.';
            }
        }

        return $this->finalizeWrite($input, $io, $plugin, $files, $notes, $modified, $output);
    }
}