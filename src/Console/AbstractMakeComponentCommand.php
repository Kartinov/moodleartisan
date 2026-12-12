<?php

declare(strict_types=1);

namespace MoodleArtisan\Console;

use MoodleArtisan\Generator\GeneratedFile;
use MoodleArtisan\Support\ConfigLoader;
use MoodleArtisan\Support\DiskWriter;
use MoodleArtisan\Support\ExistingPluginLocator;
use MoodleArtisan\Support\LangFileManager;
use MoodleArtisan\Support\MoodleRootDetector;
use MoodleArtisan\Support\NameValidator;
use MoodleArtisan\Support\PluginTypeRegistry;
use MoodleArtisan\Support\SafePhpFileEditor;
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

    protected function configureBaseArguments(bool $requireName = true): void
    {
        $this->addArgument('component', InputArgument::REQUIRED, 'Target plugin component (e.g. local_inventory)');
        if ($requireName) {
            $this->addArgument('name', InputArgument::REQUIRED, 'Component stem in snake_case (e.g. order)');
        }
        $this
            ->addOption('path', null, InputOption::VALUE_REQUIRED, 'Explicit path to target plugin directory')
            ->addOption('moodle-root', null, InputOption::VALUE_REQUIRED, 'Path to the Moodle root directory')
            ->addOption('author', null, InputOption::VALUE_REQUIRED, 'Copyright line override')
            ->addOption('format', null, InputOption::VALUE_REQUIRED, 'Output format: text or json', 'text')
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
     */
    protected function langComponent(array $plugin): string
    {
        return $plugin['type'] === 'mod' ? $plugin['name'] : $plugin['component'];
    }

    /**
     * @param array{component: string, type: string, name: string, path: string} $plugin
     */
    protected function langFileRelativePath(array $plugin): string
    {
        return 'lang/en/' . $this->langComponent($plugin) . '.php';
    }

    /**
     * Non-destructively merge missing lang strings into lang/en/<component>.php in alphabetical order.
     *
     * @param array{component: string, type: string, name: string, path: string} $plugin
     * @param array<string, string> $strings Key => value map.
     * @return array{modified: bool, relativePath: string, addedKeys: list<string>}
     */
    protected function mergeLangStrings(array $plugin, array $strings, bool $dryRun): array
    {
        $rel = $this->langFileRelativePath($plugin);
        $abs = rtrim($plugin['path'], '/') . '/' . $rel;
        if (!is_file($abs) || $strings === []) {
            return ['modified' => false, 'relativePath' => $rel, 'addedKeys' => []];
        }

        $existing = file_get_contents($abs);
        if ($existing === false) {
            return ['modified' => false, 'relativePath' => $rel, 'addedKeys' => []];
        }

        $langManager = new LangFileManager();
        $merged = $langManager->mergeMissingStrings($existing, $strings);
        if ($merged['added'] === []) {
            return ['modified' => false, 'relativePath' => $rel, 'addedKeys' => []];
        }

        if (!$dryRun) {
            file_put_contents($abs, $merged['content']);
        }

        return ['modified' => true, 'relativePath' => $rel, 'addedKeys' => $merged['added']];
    }

    /**
     * Safely append a PHP array entry to an existing db/*.php file.
     *
     * @param array{component: string, type: string, name: string, path: string} $plugin
     * @return array{modified: bool, skippedDuplicate: bool, relativePath: string}
     */
    protected function safeAppendPhpArrayEntry(
        array $plugin,
        string $relativePath,
        string $variableName,
        string $entryPhp,
        string $duplicateFingerprint,
        bool $dryRun,
    ): array {
        $abs = rtrim($plugin['path'], '/') . '/' . $relativePath;
        if (!is_file($abs)) {
            return ['modified' => false, 'skippedDuplicate' => false, 'relativePath' => $relativePath];
        }

        $existing = file_get_contents($abs);
        if ($existing === false) {
            throw new RuntimeException(sprintf('Unable to read "%s".', $abs));
        }

        $editor = new SafePhpFileEditor();
        $varWithDollar = str_starts_with($variableName, '$') ? $variableName : '$' . $variableName;
        $res = $editor->appendArrayEntry($existing, $varWithDollar, $duplicateFingerprint, $entryPhp);
        if ($res['modified'] && !$dryRun) {
            file_put_contents($abs, $res['content']);
        }

        return [
            'modified' => $res['modified'],
            'skippedDuplicate' => !$res['modified'],
            'relativePath' => $relativePath,
        ];
    }

    /**
     * @param array{component: string, type: string, name: string, path: string} $plugin
     * @param list<GeneratedFile> $files
     * @param list<string> $notes
     * @param list<string> $modifiedFiles
     */
    protected function finalizeWrite(
        InputInterface $input,
        SymfonyStyle $io,
        array $plugin,
        array $files,
        array $notes = [],
        array $modifiedFiles = [],
        ?OutputInterface $rawOutput = null,
    ): int {
        $force = (bool) $input->getOption('force');
        $dryRun = (bool) $input->getOption('dry-run');
        $format = strtolower((string) ($input->getOption('format') ?? 'text'));

        try {
            $written = $files !== []
                ? $this->writer->writeFiles($plugin['path'], $files, $force, $dryRun)
                : [];
        } catch (RuntimeException $e) {
            if ($format === 'json' && $rawOutput !== null) {
                $rawOutput->writeln((string) json_encode([
                    'success' => false,
                    'error' => $e->getMessage(),
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            } else {
                $io->error($e->getMessage());
            }
            return Command::FAILURE;
        }

        if ($format === 'json') {
            $payload = [
                'success' => true,
                'dry_run' => $dryRun,
                'component' => $plugin['component'],
                'path' => $plugin['path'],
                'created' => $written,
                'modified' => $modifiedFiles,
                'notes' => $notes,
            ];
            $json = (string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            if ($rawOutput !== null) {
                $rawOutput->writeln($json);
            } else {
                $io->writeln($json);
            }

            return Command::SUCCESS;
        }

        if ($dryRun) {
            $io->note(sprintf(
                'DRY RUN — planned %d new file(s) and %d modified file(s) in %s:',
                count($written),
                count($modifiedFiles),
                $plugin['component']
            ));
        } else {
            $io->success(sprintf(
                'Updated %s (%s): %d created, %d modified',
                $plugin['component'],
                $plugin['path'],
                count($written),
                count($modifiedFiles)
            ));
        }

        if ($written !== []) {
            $io->section('Created');
            $io->listing($written);
        }
        if ($modifiedFiles !== []) {
            $io->section('Modified');
            $io->listing($modifiedFiles);
        }

        foreach ($notes as $note) {
            $io->block($note, null, 'fg=yellow', ' ', true);
        }

        $io->text('Reminder: run <comment>php admin/cli/purge_caches.php</comment> (and <comment>php admin/cli/upgrade.php --non-interactive</comment> if db/* or version.php changed).');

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