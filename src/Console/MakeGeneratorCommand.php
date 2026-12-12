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
    name: 'make:generator',
    description: 'Create a PHPUnit/Behat data generator (tests/generator/lib.php)',
)]
final class MakeGeneratorCommand extends AbstractMakeComponentCommand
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
        $stub = $plugin['type'] === 'mod'
            ? 'mod/tests/generator/lib.php.stub'
            : 'components/generator.php.stub';

        $tokens = [
            'COMPONENT' => $plugin['component'],
            'NAME' => $plugin['name'],
            'TITLE' => NameValidator::toTitle($plugin['name']),
            'COPYRIGHT' => $ctx['copyright'],
        ];

        $files = [
            new GeneratedFile(
                'tests/generator/lib.php',
                $this->renderer->renderFile($stub, $tokens)
            ),
        ];

        return $this->finalizeWrite($input, $io, $plugin, $files, [], [], $output);
    }
}