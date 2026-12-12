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
    name: 'make:dto',
    description: 'Create an immutable readonly DTO class inside an existing Moodle 5.3 plugin',
)]
final class MakeDtoCommand extends AbstractMakeComponentCommand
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
        $stem = $this->stripSuffix($rawName, '_dto');
        if (!$this->validateStem($stem, $io)) {
            return Command::FAILURE;
        }

        $plugin = $ctx['plugin'];
        $tokens = [
            'COMPONENT' => $plugin['component'],
            'COPYRIGHT' => $ctx['copyright'],
            'STEM' => $stem,
            'CLASS_TITLE' => NameValidator::toTitle($stem),
        ];

        $files = [
            new GeneratedFile(
                sprintf('classes/dto/%s_dto.php', $stem),
                $this->renderer->renderFile('components/dto.php.stub', $tokens)
            ),
        ];

        return $this->finalizeWrite($input, $io, $plugin, $files, [], [], $output);
    }
}
