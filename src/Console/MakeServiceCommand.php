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
    name: 'make:service',
    description: 'Create a Domain Service class inside an existing Moodle 5.3 plugin',
)]
final class MakeServiceCommand extends AbstractMakeComponentCommand
{
    protected function configure(): void
    {
        $this->configureBaseArguments();
        $this->addOption('with-test', null, InputOption::VALUE_NEGATABLE, 'Also generate matching PHPUnit test', true);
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
        $stem = $this->stripSuffix($rawName, '_service');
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
                sprintf('classes/service/%s_service.php', $stem),
                $this->renderer->renderFile('components/service.php.stub', $tokens)
            ),
        ];

        if ((bool) $input->getOption('with-test')) {
            $files[] = new GeneratedFile(
                sprintf('tests/service/%s_service_test.php', $stem),
                $this->renderer->renderFile('components/service_test.php.stub', $tokens)
            );
        }

        return $this->finalizeWrite($input, $io, $plugin, $files, [], [], $output);
    }
}
