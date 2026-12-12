<?php

declare(strict_types=1);

namespace MoodleArtisan\Console;

use MoodleArtisan\Support\ExistingPluginLocator;
use MoodleArtisan\Support\MoodleRootDetector;
use MoodleArtisan\Support\PluginTypeRegistry;
use MoodleArtisan\Support\PluginValidator;
use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Static Moodle plugin validator (syntax, headers, XML, Mustache, strings, security checks).
 */
#[AsCommand(
    name: 'validate',
    description: 'Validate a Moodle plugin directory against Moodle standards and security rules',
)]
final class ValidateCommand extends Command
{
    public function __construct(
        private readonly PluginValidator $validator,
        private readonly MoodleRootDetector $detector,
        private readonly ExistingPluginLocator $locator,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('target', InputArgument::REQUIRED, 'Plugin directory path or Frankenstyle component name (e.g. local_demo)')
            ->addOption('moodle-root', null, InputOption::VALUE_REQUIRED, 'Path to the Moodle root directory')
            ->addOption('strict', null, InputOption::VALUE_NONE, 'Fail on warnings as well as errors')
            ->addOption('format', null, InputOption::VALUE_REQUIRED, 'Output format: text or json', 'text');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $format = strtolower((string) ($input->getOption('format') ?? 'text'));
        $strict = (bool) $input->getOption('strict');

        /** @var string $target */
        $target = trim((string) $input->getArgument('target'));
        $pluginDir = $target;

        if (!is_dir($pluginDir)) {
            $explicitRoot = $input->getOption('moodle-root');
            $explicitRoot = is_string($explicitRoot) && $explicitRoot !== '' ? $explicitRoot : null;
            try {
                $moodleRoot = $this->detector->detect($explicitRoot);
                $registry = PluginTypeRegistry::fromMoodleRoot($moodleRoot);
                $located = $this->locator->locate($target, $registry, $moodleRoot, null);
                $pluginDir = $located['path'];
            } catch (RuntimeException $e) {
                if ($format === 'json') {
                    $output->writeln((string) json_encode([
                        'valid' => false,
                        'error' => $e->getMessage(),
                    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
                } else {
                    $io->error($e->getMessage());
                }
                return Command::FAILURE;
            }
        }

        $result = $this->validator->validate($pluginDir);
        $errors = $result['errors'];
        $warnings = $result['warnings'];
        $filesChecked = $result['files_checked'];
        $component = $result['component'];
        $isValid = $result['valid'];
        $passed = $isValid && (!$strict || $warnings === []);

        if ($format === 'json') {
            $payload = [
                'valid' => $isValid,
                'passed' => $passed,
                'strict' => $strict,
                'component' => $component,
                'path' => $pluginDir,
                'files_checked' => $filesChecked,
                'errors' => $errors,
                'warnings' => $warnings,
            ];
            $output->writeln((string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

            return $passed ? Command::SUCCESS : Command::FAILURE;
        }

        $io->title(sprintf('Validation Report: %s (%s)', $component !== '' ? $component : basename($pluginDir), $pluginDir));
        $io->text(sprintf('Files checked: <info>%d</info>', $filesChecked));

        if ($errors !== []) {
            $io->section(sprintf('Errors (%d)', count($errors)));
            $io->listing($errors);
        }

        if ($warnings !== []) {
            $io->section(sprintf('Warnings (%d)', count($warnings)));
            $io->listing($warnings);
        }

        if ($passed) {
            $io->success(sprintf('Validation passed (%d files checked, 0 errors, %d warning(s)).', $filesChecked, count($warnings)));
            return Command::SUCCESS;
        }

        $io->error(sprintf('Validation failed (%d error(s), %d warning(s)).', count($errors), count($warnings)));
        return Command::FAILURE;
    }
}