<?php

declare(strict_types=1);

namespace MoodleArtisan\Console;

use MoodleArtisan\Generator\GeneratedFile;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'make:backup',
    description: 'Create Moodle 2 backup/restore classes (backup/moodle2/) for an activity module',
)]
final class MakeBackupCommand extends AbstractMakeComponentCommand
{
    protected function configure(): void
    {
        $this->configureBaseArguments(requireName: false);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $ctx = $this->resolvePluginContext($input, $io);
        if ($ctx === null) {
            return Command::FAILURE;
        }

        $plugin = $ctx['plugin'];
        if ($plugin['type'] !== 'mod') {
            $io->error(sprintf('make:backup applies to activity modules (mod_*); "%s" is type "%s".', $plugin['component'], $plugin['type']));
            return Command::FAILURE;
        }

        $tokens = [
            'COMPONENT' => $plugin['component'],
            'NAME' => $plugin['name'],
            'NAME_UPPER' => strtoupper($plugin['name']),
            'COPYRIGHT' => $ctx['copyright'],
        ];

        $files = [
            new GeneratedFile(
                sprintf('backup/moodle2/backup_%s_activity_task.class.php', $plugin['name']),
                $this->renderer->renderFile('mod/backup/moodle2/backup_activity_task.class.php.stub', $tokens)
            ),
            new GeneratedFile(
                sprintf('backup/moodle2/backup_%s_stepslib.php', $plugin['name']),
                $this->renderer->renderFile('mod/backup/moodle2/backup_stepslib.php.stub', $tokens)
            ),
            new GeneratedFile(
                sprintf('backup/moodle2/restore_%s_activity_task.class.php', $plugin['name']),
                $this->renderer->renderFile('mod/backup/moodle2/restore_activity_task.class.php.stub', $tokens)
            ),
            new GeneratedFile(
                sprintf('backup/moodle2/restore_%s_stepslib.php', $plugin['name']),
                $this->renderer->renderFile('mod/backup/moodle2/restore_stepslib.php.stub', $tokens)
            ),
        ];

        $notes = [
            sprintf('Ensure %s_supports() in lib.php returns true for FEATURE_BACKUP_MOODLE2.', $plugin['name']),
        ];

        return $this->finalizeWrite($input, $io, $plugin, $files, $notes, [], $output);
    }
}