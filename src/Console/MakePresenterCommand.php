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
    name: 'make:presenter',
    description: 'Create an output Presenter (classes/output/) and matching Mustache template',
)]
final class MakePresenterCommand extends AbstractMakeComponentCommand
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
        $stem = $this->stripSuffix($rawName, '_page');
        if (!$this->validateStem($stem, $io)) {
            return Command::FAILURE;
        }

        $plugin = $ctx['plugin'];
        $tokens = [
            'COMPONENT' => $plugin['component'],
            'CSS_PREFIX' => str_replace('_', '-', $plugin['component']),
            'COPYRIGHT' => $ctx['copyright'],
            'STEM' => $stem,
            'CLASS_TITLE' => NameValidator::toTitle($stem),
        ];

        $files = [
            new GeneratedFile(
                sprintf('classes/output/%s_page.php', $stem),
                $this->renderer->renderFile('components/presenter.php.stub', $tokens)
            ),
            new GeneratedFile(
                sprintf('templates/%s_page.mustache', $stem),
                $this->renderer->renderFile('components/presenter.mustache.stub', $tokens)
            ),
        ];

        return $this->finalizeWrite($input, $io, $plugin, $files, [], [], $output);
    }
}
