<?php

declare(strict_types=1);

namespace MoodleArtisan\Console;

use MoodleArtisan\Generator\GeneratedFile;
use MoodleArtisan\Support\ConfigLoader;
use MoodleArtisan\Support\DiskWriter;
use MoodleArtisan\Support\ExistingPluginLocator;
use MoodleArtisan\Support\MoodleRootDetector;
use MoodleArtisan\Support\NameValidator;
use MoodleArtisan\Support\PluginTypeRegistry;
use MoodleArtisan\Support\StubRenderer;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Shared base command for incremental make:* component sub-generators.
 */
abstract class AbstractMakeComponentCommand extends Command
{
    public function __construct(
        protected readonly MoodleRootDetector $detector,
        protected readonly NameValidator $validator,
        protected readonly StubRenderer $renderer,
        protected readonly DiskWriter $writer,
        protected readonly ExistingPluginLocator $locator,
        protected readonly ConfigLoader $configLoader,
    ) {
        parent::__construct();
    }

    protected function configureBaseArguments(): void
    {
        $this
            ->addArgument('component', InputArgument::REQUIRED, 'Target plugin component (e.g. local_inventory)')
            ->addArgument('name', InputArgument::REQUIRED, 'Component stem in snake_case (e.g. order)')
            ->addOption('path', null, InputOption::VALUE_REQUIRED, 'Explicit path to target plugin directory')
            ->addOption('moodle-root', null, InputOption::VALUE_REQUIRED, 'Path to the Moodle 5.3+ root directory')
            ->addOption('author', null, InputOption::VALUE_REQUIRED, 'Copyright line override')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Overwrite existing file(s)')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Preview planned files without writing');
    }

    protected function stripSuffix(string $name, string $suffix): string
    {
        $clean = strtolower(trim($name));
        if (str_ends_with($clean, $suffix) && strlen($clean) > strlen($suffix)) {
            return substr($clean, 0, -strlen($suffix));
        }

        return $clean;
    }

    /**
     * @param array{component: string, type: string, name: string, path: string} $plugin
     * @param list<GeneratedFile> $files
     * @param list<string> $notes
     */
    protected function finalizeWrite(
        InputInterface $input,
        SymfonyStyle $io,
        array $plugin,
        array $files,
        array $notes = [],
    ): int {
        $force = (bool) $input->getOption('force');
        $dryRun = (bool) $input->getOption('dry-run');

        try {
            $written = $this->writer->writeFiles($plugin['path'], $files, $force, $dryRun);
        } catch (RuntimeException $e) {
            $io->error($e->getMessage());
            return Command::FAILURE;
        }

        if ($dryRun) {
            $io->note(sprintf('DRY RUN — planned %d file(s) in %s:', count($written), $plugin['component']));
        } else {
            $io->success(sprintf('Created %d file(s) in %s (%s)', count($written), $plugin['component'], $plugin['path']));
        }

        $io->listing($written);

        foreach ($notes as $note) {
            $io->block($note, null, 'fg=yellow', ' ', true);
        }

        $io->text('Reminder: run <comment>php admin/cli/purge_caches.php</comment> if you added routes, hooks, or templates.');

        return Command::SUCCESS;
    }

    /**
     * @return array{plugin: array{component: string, type: string, name: string, path: string}, copyright: string}|null
     */
    protected function resolvePluginContext(InputInterface $input, SymfonyStyle $io): ?array
    {
        $explicitRoot = $input->getOption('moodle-root');
        $explicitRoot = is_string($explicitRoot) && $explicitRoot !== '' ? $explicitRoot : null;
        $explicitPath = $input->getOption('path');
        $explicitPath = is_string($explicitPath) && $explicitPath !== '' ? $explicitPath : null;
        $componentArg = $input->getArgument('component');
        $component = is_string($componentArg) ? $componentArg : null;

        try {
            $moodleRoot = $explicitPath !== null
                ? $this->detector->tryDetect($explicitRoot)
                : $this->detector->detect($explicitRoot);
            $registry = PluginTypeRegistry::fromMoodleRoot($moodleRoot);
            $plugin = $this->locator->locate($component, $registry, $moodleRoot, $explicitPath);
        } catch (RuntimeException $e) {
            $io->error($e->getMessage());
            return null;
        }

        $config = $this->configLoader->load($moodleRoot?->rootPath);
        $authorOpt = $input->getOption('author');
        $author = is_string($authorOpt) && trim($authorOpt) !== ''
            ? trim($authorOpt)
            : $this->configLoader->defaultAuthor($config);

        $copyright = preg_match('/^\d{4}\b/', $author) === 1 ? $author : date('Y') . ' ' . $author;

        return ['plugin' => $plugin, 'copyright' => $copyright];
    }

    protected function validateStem(string $stem, SymfonyStyle $io): bool
    {
        $res = $this->validator->validateIdentifier($stem);
        if (!$res->valid) {
            $io->error($res->errors);
            return false;
        }

        return true;
    }
}
