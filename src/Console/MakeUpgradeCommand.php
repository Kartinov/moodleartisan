<?php

declare(strict_types=1);

namespace MoodleArtisan\Console;

use MoodleArtisan\Generator\GeneratedFile;
use MoodleArtisan\Support\SafePhpFileEditor;
use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'make:upgrade',
    description: 'Create db/upgrade.php or safely append an incremental upgrade step with savepoint',
)]
final class MakeUpgradeCommand extends AbstractMakeComponentCommand
{
    protected function configure(): void
    {
        $this->configureBaseArguments(requireName: false);
        $this->addOption('target-version', null, InputOption::VALUE_REQUIRED, '10-digit YYYYMMDDXX savepoint version (defaults to today + 01)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $ctx = $this->resolvePluginContext($input, $io);
        if ($ctx === null) {
            return Command::FAILURE;
        }

        $verOpt = $input->getOption('target-version');
        $targetVersion = is_string($verOpt) && trim($verOpt) !== '' ? trim($verOpt) : date('Ymd') . '01';
        if (preg_match('/^\d{10}$/', $targetVersion) !== 1) {
            $io->error(sprintf('Invalid --target-version "%s". Expected 10 digits (YYYYMMDDXX).', $targetVersion));
            return Command::FAILURE;
        }

        $plugin = $ctx['plugin'];
        $upgradeFn = $plugin['type'] === 'mod' ? $plugin['name'] : $plugin['component'];
        $savepoint = $plugin['type'] === 'mod'
            ? sprintf("upgrade_mod_savepoint(true, %s, '%s')", $targetVersion, $plugin['name'])
            : sprintf("upgrade_plugin_savepoint(true, %s, '%s', '%s')", $targetVersion, $plugin['type'], $plugin['name']);

        $files = [];
        $modified = [];
        $notes = [];
        $dryRun = (bool) $input->getOption('dry-run');
        $upgradePath = $plugin['path'] . '/db/upgrade.php';

        if (!is_file($upgradePath)) {
            $files[] = new GeneratedFile(
                'db/upgrade.php',
                $this->renderer->renderFile('components/upgrade_db.php.stub', [
                    'COMPONENT' => $plugin['component'],
                    'COPYRIGHT' => $ctx['copyright'],
                    'UPGRADE_FN' => $upgradeFn,
                    'TARGET_VERSION' => $targetVersion,
                    'SAVEPOINT_CALL' => $savepoint,
                ])
            );
        } else {
            $existing = file_get_contents($upgradePath);
            if ($existing === false) {
                $io->error('Unable to read existing db/upgrade.php.');
                return Command::FAILURE;
            }
            $stepBlock = sprintf(
                "    if (\$oldversion < %s) {\n        // TODO: Add XMLDB schema or data migration steps for %s.\n        %s;\n    }",
                $targetVersion,
                $targetVersion,
                $savepoint
            );
            try {
                $edit = (new SafePhpFileEditor())->appendUpgradeStep($existing, $targetVersion, $stepBlock);
            } catch (RuntimeException $e) {
                $io->error($e->getMessage());
                return Command::FAILURE;
            }

            if ($edit['modified']) {
                if (!$dryRun) {
                    file_put_contents($upgradePath, $edit['content']);
                }
                $modified[] = 'db/upgrade.php';
            } else {
                $notes[] = sprintf('db/upgrade.php already contains an upgrade step for %s; skipped duplicate.', $targetVersion);
            }
        }

        $notes[] = sprintf('Remember to bump $plugin->version = %s; in version.php.', $targetVersion);

        return $this->finalizeWrite($input, $io, $plugin, $files, $notes, $modified, $output);
    }
}