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
    name: 'make:hook',
    description: 'Create a Moodle 5.3 hook listener class (and db/hooks.php if missing)',
)]
final class MakeHookCommand extends AbstractMakeComponentCommand
{
    protected function configure(): void
    {
        $this->configureBaseArguments();
        $this->addOption(
            'hook-class',
            null,
            InputOption::VALUE_REQUIRED,
            'FQCN of the Moodle hook to listen to',
            'core\\hook\\navigation\\primary_extend'
        );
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
        $stem = $this->stripSuffix($rawName, '_listener');
        if (!$this->validateStem($stem, $io)) {
            return Command::FAILURE;
        }

        $hookOpt = $input->getOption('hook-class');
        $hookFqcn = ltrim(is_string($hookOpt) && trim($hookOpt) !== '' ? trim($hookOpt) : 'core\\hook\\navigation\\primary_extend', '\\');
        $hookParts = explode('\\', $hookFqcn);
        $hookShort = end($hookParts);

        $plugin = $ctx['plugin'];
        $tokens = [
            'COMPONENT' => $plugin['component'],
            'COPYRIGHT' => $ctx['copyright'],
            'STEM' => $stem,
            'CLASS_TITLE' => NameValidator::toTitle($stem),
            'HOOK_FQCN' => $hookFqcn,
            'HOOK_SHORT' => $hookShort,
        ];

        $files = [
            new GeneratedFile(
                sprintf('classes/hook/%s_listener.php', $stem),
                $this->renderer->renderFile('components/hook_listener.php.stub', $tokens)
            ),
        ];

        $notes = [];
        $hooksDbFile = $plugin['path'] . '/db/hooks.php';
        if (!is_file($hooksDbFile)) {
            $files[] = new GeneratedFile(
                'db/hooks.php',
                $this->renderer->renderFile('components/hooks_db.php.stub', $tokens)
            );
        } else {
            $notes[] = sprintf(
                "db/hooks.php already exists and was NOT modified. Add this entry to \$callbacks:\n[\n    'hook' => \\%s::class,\n    'callback' => \\%s\\hook\\%s_listener::class . '::handle',\n    'priority' => 500,\n],",
                $hookFqcn,
                $plugin['component'],
                $stem
            );
        }

        return $this->finalizeWrite($input, $io, $plugin, $files, $notes);
    }
}
