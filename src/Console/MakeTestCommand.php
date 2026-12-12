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
    name: 'make:test',
    description: 'Create a Moodle 5.3 PHPUnit test class inside an existing plugin',
)]
final class MakeTestCommand extends AbstractMakeComponentCommand
{
    protected function configure(): void
    {
        $this->configureBaseArguments();
        $this->addOption('route', null, InputOption::VALUE_NONE, 'Extend route_testcase for REST v2 API route tests');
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
        $stem = $this->stripSuffix($rawName, '_test');
        if (!$this->validateStem($stem, $io)) {
            return Command::FAILURE;
        }

        $isRoute = (bool) $input->getOption('route');
        $plugin = $ctx['plugin'];
        $tokens = [
            'COMPONENT' => $plugin['component'],
            'COPYRIGHT' => $ctx['copyright'],
            'STEM' => $stem,
            'CLASS_TITLE' => NameValidator::toTitle($stem),
        ];

        $stub = $isRoute ? 'components/route_test.php.stub' : 'components/unit_test.php.stub';
        $target = $isRoute
            ? sprintf('tests/route/%s_test.php', $stem)
            : sprintf('tests/%s_test.php', $stem);

        $files = [
            new GeneratedFile($target, $this->renderer->renderFile($stub, $tokens)),
        ];

        return $this->finalizeWrite($input, $io, $plugin, $files, [], [], $output);
    }
}
