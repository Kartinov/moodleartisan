<?php

declare(strict_types=1);

namespace MoodleArtisan\Console;

use InvalidArgumentException;
use MoodleArtisan\Generator\PluginSpec;
use MoodleArtisan\Generator\ScaffoldService;
use MoodleArtisan\Support\ConfigLoader;
use MoodleArtisan\Support\DiskWriter;
use MoodleArtisan\Support\MoodleRootDetector;
use MoodleArtisan\Support\NameValidator;
use MoodleArtisan\Support\PluginType;
use MoodleArtisan\Support\PluginTypeRegistry;
use MoodleArtisan\Support\ZipExporter;
use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Interactive and flag-driven Moodle 5.3+ plugin generator.
 */
#[AsCommand(
    name: 'make:plugin',
    description: 'Scaffold a new Moodle 5.3+ plugin with Laravel-style layering and embedded AGENTS.md rules',
)]
final class MakePluginCommand extends Command
{
    public function __construct(
        private readonly MoodleRootDetector $detector,
        private readonly NameValidator $validator,
        private readonly ScaffoldService $scaffold,
        private readonly DiskWriter $writer,
        private readonly ZipExporter $zipExporter,
        private readonly ConfigLoader $configLoader,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('type', 't', InputOption::VALUE_REQUIRED, 'Plugin or subplugin type (e.g. local, block, theme, mod, tool, report)')
            ->addOption('name', null, InputOption::VALUE_REQUIRED, 'Short Frankenstyle plugin name (e.g. inventory)')
            ->addOption('title', null, InputOption::VALUE_REQUIRED, 'Human-readable plugin title')
            ->addOption('mode', 'm', InputOption::VALUE_REQUIRED, 'Architecture mode: ssr (PHP + Mustache only), api (REST v2 JSON API), hybrid (both SSR + API), or none (minimal/theme)')
            ->addOption('nav', null, InputOption::VALUE_NEGATABLE, 'Add a link in Moodle\'s top menu bar via db/hooks.php (local plugins only)', null)
            ->addOption('with-tests', null, InputOption::VALUE_NEGATABLE, 'Include starter PHPUnit test', true)
            ->addOption('with-composer', null, InputOption::VALUE_NEGATABLE, 'Include composer.json in generated plugin', true)
            ->addOption('author', null, InputOption::VALUE_REQUIRED, 'Copyright holder (e.g. "Dimche Kartinov <dimchekartinov@gmail.com>")')
            ->addOption('vendor', null, InputOption::VALUE_REQUIRED, 'Composer vendor for generated plugin composer.json')
            ->addOption('release', null, InputOption::VALUE_REQUIRED, 'Initial plugin release string', '0.1.0')
            ->addOption('moodle-root', null, InputOption::VALUE_REQUIRED, 'Path to the Moodle 5.3+ root directory')
            ->addOption('output', 'o', InputOption::VALUE_REQUIRED, 'Standalone output directory (no Moodle root required)')
            ->addOption('zip', null, InputOption::VALUE_REQUIRED, 'Export a Moodle-installable <name>.zip instead of writing files')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Overwrite existing target directory or ZIP file')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Preview planned files without writing anything to disk');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $interactive = $input->isInteractive();

        $explicitRoot = $this->stringOption($input, 'moodle-root');
        $outputDir = $this->stringOption($input, 'output');
        $zipPath = $this->stringOption($input, 'zip');
        $force = (bool) $input->getOption('force');
        $dryRun = (bool) $input->getOption('dry-run');

        if ($outputDir !== null && $zipPath !== null) {
            $io->error('Cannot combine --output and --zip in the same invocation.');
            return Command::FAILURE;
        }

        $isStandalone = $outputDir !== null || $zipPath !== null;

        try {
            $moodleRoot = $isStandalone
                ? $this->detector->tryDetect($explicitRoot)
                : $this->detector->detect($explicitRoot);
        } catch (RuntimeException $e) {
            $io->error($e->getMessage());
            return Command::FAILURE;
        }

        $registry = PluginTypeRegistry::fromMoodleRoot($moodleRoot);
        $config = $this->configLoader->load($moodleRoot?->rootPath);

        if ($interactive) {
            $io->title('moodle-artisan — Moodle 5.3+ Plugin Generator');
            if ($moodleRoot !== null) {
                $io->text(sprintf('Moodle root: <info>%s</info> (%s)', $moodleRoot->rootPath, $moodleRoot->release));
            } else {
                $io->note('Running in standalone mode using built-in Moodle 5.3 plugin type registry.');
            }
        }

        // 1. Plugin type
        $typeName = $this->stringOption($input, 'type');
        if ($typeName === null) {
            if (!$interactive) {
                $io->error('Missing required option --type in non-interactive mode.');
                return Command::FAILURE;
            }
            $typeName = $this->promptPluginType($io);
        }
        $typeName = strtolower($typeName);

        if ($registry->isDeprecated($typeName)) {
            $io->error(sprintf('Plugin type "%s" is deprecated in Moodle 5.3 and cannot be generated.', $typeName));
            return Command::FAILURE;
        }

        $pluginType = $registry->get($typeName);
        if ($pluginType === null) {
            $io->error(sprintf(
                'Unknown plugin type "%s". Run "moodleartisan list:types --subplugins" to see available types.',
                $typeName
            ));
            return Command::FAILURE;
        }

        // 2. Short plugin name
        $pluginName = $this->stringOption($input, 'name');
        if ($pluginName === null) {
            if (!$interactive) {
                $io->error('Missing required option --name in non-interactive mode.');
                return Command::FAILURE;
            }
            $pluginName = $this->promptPluginName($io, $pluginType, $registry);
        } else {
            $pluginName = strtolower($pluginName);
            $check = $this->validator->validate($pluginType->name, $pluginName, $registry->subsystems());
            if (!$check->valid) {
                $io->error($check->errors);
                return Command::FAILURE;
            }
        }

        // 3. Mode
        $mode = $this->stringOption($input, 'mode');
        if ($mode === null) {
            if (count($pluginType->supportedModes) === 1) {
                $mode = $pluginType->supportedModes[0];
            } elseif ($interactive) {
                $mode = $this->promptArchitectureMode($io, $pluginType);
            } else {
                $mode = $pluginType->defaultMode();
            }
        }
        $mode = strtolower($mode);

        // 4. Primary navigation hook (only for types that support it)
        $navOption = $input->getOption('nav');
        $addNav = false;
        if ($pluginType->supportsNav) {
            if (is_bool($navOption)) {
                $addNav = $navOption;
            } elseif ($interactive) {
                $io->text([
                    '<comment>Primary Navigation is Moodle\'s top menu bar (Home, Dashboard, My courses, Site administration).</comment>',
                    '<comment>Choose "yes" to generate db/hooks.php + classes/hook_listener.php and show a link there for authorized users.</comment>',
                ]);
                $addNav = $io->confirm('Add a link to Primary Navigation?', true);
            } else {
                $addNav = true;
            }
        }

        $title = $this->stringOption($input, 'title') ?? NameValidator::toTitle($pluginName);
        $author = $this->stringOption($input, 'author') ?? $this->configLoader->defaultAuthor($config);
        $vendor = $this->stringOption($input, 'vendor') ?? $this->configLoader->defaultVendor($config);
        $release = $this->stringOption($input, 'release') ?? '0.1.0';
        $withTests = (bool) ($input->getOption('with-tests') ?? ($config['with_tests'] ?? true));
        $withComposer = (bool) ($input->getOption('with-composer') ?? ($config['with_composer'] ?? true));

        $spec = new PluginSpec(
            type: $pluginType,
            name: $pluginName,
            title: $title,
            mode: $mode,
            addNav: $addNav,
            withTests: $withTests,
            withComposer: $withComposer,
            author: $author,
            composerVendor: $vendor,
            version: date('Ymd') . '00',
            release: $release,
        );

        try {
            $result = $this->scaffold->scaffold($spec, $registry);
        } catch (InvalidArgumentException|RuntimeException $e) {
            $io->error($e->getMessage());
            return Command::FAILURE;
        }

        // Write files or export ZIP
        $destinationLabel = '';
        try {
            if ($zipPath !== null) {
                if ($dryRun) {
                    $written = array_map(static fn ($f): string => $f->relativePath, $result->files);
                    $destinationLabel = $zipPath . ' (ZIP — dry-run)';
                } else {
                    $exported = $this->zipExporter->export($zipPath, $spec->name, $result->files, $force);
                    $written = array_map(static fn ($f): string => $spec->name . '/' . $f->relativePath, $result->files);
                    $destinationLabel = $exported;
                }
            } else {
                $targetDir = $outputDir ?? ($moodleRoot?->rootPath . '/' . $spec->relativePath());
                if ($force && $interactive && !$dryRun && is_dir($targetDir)) {
                    if (!$io->confirm(sprintf('Overwrite existing directory "%s"?', $targetDir), false)) {
                        $io->warning('Aborted — no files were written.');
                        return Command::SUCCESS;
                    }
                }
                $written = $this->writer->writePlugin($targetDir, $result->files, $force, $dryRun);
                $destinationLabel = $targetDir;
            }
        } catch (RuntimeException $e) {
            $io->error($e->getMessage());
            return Command::FAILURE;
        }

        // Summary output
        if ($dryRun) {
            $io->note(sprintf('DRY RUN — no files were written. Planned %d file(s) for %s:', count($written), $spec->component()));
        } else {
            $io->success(sprintf('Scaffolded %s (%s, mode: %s)', $spec->component(), strtoupper($pluginType->tier), $spec->mode));
        }

        $io->definitionList(
            ['Component' => $spec->component()],
            ['Tier' => strtoupper($pluginType->tier)],
            ['Mode' => $spec->mode],
            ['Destination' => $destinationLabel],
            ['Files' => (string) count($written)],
        );

        $io->section($dryRun ? 'Planned Files' : 'Generated Files');
        $io->listing($written);

        foreach ($result->warnings as $warning) {
            $io->warning($warning);
        }

        $io->section('Next Steps');
        $steps = [
            'php admin/cli/upgrade.php --non-interactive',
            'php admin/cli/purge_caches.php',
        ];
        if ($zipPath !== null) {
            array_unshift($steps, sprintf('Upload "%s" via Site administration → Plugins → Install plugins (or unzip into %s)', $destinationLabel, $pluginType->relativeDir));
        }
        $io->listing($steps);

        if ($result->urls !== []) {
            $io->section('URLs');
            $io->listing($result->urls);
        }

        $io->text(sprintf(
            'AI agent rules ready at <info>%s/AGENTS.md</info>.',
            $zipPath !== null ? $spec->name : $destinationLabel
        ));

        return Command::SUCCESS;
    }

    private function promptPluginType(SymfonyStyle $io): string
    {
        $types = [
            'local' => 'local  — General-purpose plugin (custom pages, hooks, APIs)',
            'block' => 'block  — Dashboard or course sidebar widget',
            'theme' => 'theme  — Boost child theme (custom SCSS and styling)',
            'mod' => 'mod    — Course activity module (own DB table, shown in activity chooser)',
            'tool' => 'tool   — Admin tool page (under Site administration -> General)',
            'report' => 'report — Course or site report (under Course -> Reports)',
        ];

        return $this->promptDescribedChoice($io, 'Select plugin type', $types, 'local');
    }

    private function promptArchitectureMode(SymfonyStyle $io, PluginType $type): string
    {
        $descriptions = [
            'ssr' => 'ssr    — Server-rendered pages only (PHP + Mustache templates, no REST API)',
            'api' => 'api    — REST v2 JSON API focused (/api/rest/v2/<component>/...)',
            'hybrid' => 'hybrid — Both server-rendered pages AND REST v2 JSON API (recommended)',
            'none' => 'none   — Minimal boilerplate without service/API layer',
        ];

        $options = [];
        foreach ($type->supportedModes as $supported) {
            $options[$supported] = $descriptions[$supported] ?? $supported;
        }

        return $this->promptDescribedChoice($io, 'Select architecture mode', $options, $type->defaultMode());
    }

    /**
     * Render a numbered [0..N] choice prompt with human-friendly descriptions,
     * accepting a numeric index, short key (e.g. "local" / "hybrid"), or full label.
     *
     * @param array<string, string> $options Map of short key => display label.
     */
    private function promptDescribedChoice(
        SymfonyStyle $io,
        string $prompt,
        array $options,
        string $defaultKey,
    ): string {
        $keys = array_keys($options);
        $labels = array_values($options);
        $defaultIndex = array_search($defaultKey, $keys, true);
        if ($defaultIndex === false) {
            $defaultIndex = 0;
        }

        $lines = [sprintf('<info>%s</info> [<comment>%s</comment>]:', $prompt, $keys[$defaultIndex])];
        foreach ($labels as $idx => $label) {
            $lines[] = sprintf('  [<comment>%d</comment>] %s', $idx, $label);
        }
        $io->writeln($lines);

        $question = new Question('Enter number or name', (string) $defaultIndex);
        $question->setAutocompleterValues($keys);
        $question->setValidator(static function (mixed $value) use ($keys, $labels): string {
            $raw = strtolower(trim((string) $value));
            if (ctype_digit($raw)) {
                $index = (int) $raw;
                if (isset($keys[$index])) {
                    return $keys[$index];
                }
            }
            if (in_array($raw, $keys, true)) {
                return $raw;
            }
            foreach ($labels as $idx => $label) {
                if (strtolower($label) === $raw) {
                    return $keys[$idx];
                }
            }
            throw new RuntimeException(sprintf(
                'Invalid selection "%s". Enter a number (0-%d) or one of: %s.',
                (string) $value,
                count($keys) - 1,
                implode(', ', $keys)
            ));
        });

        /** @var string $selected */
        $selected = $io->askQuestion($question);
        return $selected;
    }

    private function promptPluginName(SymfonyStyle $io, PluginType $type, PluginTypeRegistry $registry): string
    {
        $hint = $type->name === 'mod'
            ? 'Short plugin name (lowercase letters & digits only, NO underscores)'
            : 'Short plugin name (lowercase letters, digits, single underscores)';

        $question = new Question($hint);
        $validator = $this->validator;
        $subsystems = $registry->subsystems();

        $question->setValidator(static function (mixed $value) use ($validator, $type, $subsystems): string {
            $val = strtolower(trim((string) $value));
            $res = $validator->validate($type->name, $val, $subsystems);
            if (!$res->valid) {
                throw new RuntimeException(implode(' ', $res->errors));
            }
            return $val;
        });

        /** @var string $name */
        $name = $io->askQuestion($question);
        return $name;
    }

    private function stringOption(InputInterface $input, string $name): ?string
    {
        $val = $input->getOption($name);
        if (!is_string($val)) {
            return null;
        }
        $trimmed = trim($val);
        return $trimmed === '' ? null : $trimmed;
    }
}
