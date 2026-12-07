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
    name: 'make:scope',
    description: 'Create a Moodle 5.3 OAuth2 scope class (classes/route/scope/)',
)]
final class MakeScopeCommand extends AbstractMakeComponentCommand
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
        $stem = $this->stripSuffix($rawName, '_scope');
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
                sprintf('classes/route/scope/%s.php', $stem),
                $this->renderer->renderFile('components/scope.php.stub', $tokens)
            ),
        ];

        $notes = [
            sprintf(
                "Add these strings to lang/en/%s.php:\n\$string['scope_%s_summary'] = '%s';\n\$string['scope_%s_desc'] = 'Allows access to %s endpoints.';",
                $plugin['type'] === 'mod' ? $plugin['name'] : $plugin['component'],
                $stem,
                NameValidator::toTitle($stem),
                $stem,
                strtolower(NameValidator::toTitle($stem))
            ),
        ];

        return $this->finalizeWrite($input, $io, $plugin, $files, $notes);
    }
}
