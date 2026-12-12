<?php

declare(strict_types=1);

namespace MoodleArtisan\Console;

use InvalidArgumentException;
use MoodleArtisan\Generator\PluginSpec;
use MoodleArtisan\Generator\ScaffoldService;
use MoodleArtisan\Support\BlueprintLoader;
use MoodleArtisan\Support\ConfigLoader;
use MoodleArtisan\Support\DiskWriter;
use MoodleArtisan\Support\MoodleRootDetector;
use MoodleArtisan\Support\NameValidator;
use MoodleArtisan\Support\PluginType;
use MoodleArtisan\Support\PluginTypeRegistry;
use MoodleArtisan\Support\TargetProfile;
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
 * Interactive & scriptable Moodle plugin generator.
 */
#[AsCommand(
    name: 'make:plugin',
    description: 'Scaffold a new Moodle plugin (all core types & discovered subplugins)',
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
            ->addOption('type', 't', InputOption::VALUE_REQUIRED, 'Plugin type (e.g. local, block, theme, mod, tool, report, enrol, tiny)')
            ->addOption('name', null, InputOption::VALUE_REQUIRED, 'Short plugin name (e.g. inventory, courseprogress)')
            ->addOption('title', null, InputOption::VALUE_REQUIRED, 'Human-readable plugin title')
            ->addOption('profile', null, InputOption::VALUE_REQUIRED, 'Architecture profile: layered (default) or minimal')
            ->addOption('mode', 'm', InputOption::VALUE_REQUIRED, 'Architecture mode: ssr, api, hybrid, or none')
            ->addOption('transport', null, InputOption::VALUE_REQUIRED, 'API transport when mode includes API: rest, ajax, both, or none')
            ->addOption('presenter-style', null, InputOption::VALUE_REQUIRED, 'Presenter style: templatable (default) or plain')
            ->addOption('nav', null, InputOption::VALUE_NEGATABLE, 'Register a Primary Navigation link hook (local plugins)')
            ->addOption('with-tests', null, InputOption::VALUE_NEGATABLE, 'Include starter PHPUnit test', true)
            ->addOption('with-composer', null, InputOption::VALUE_NEGATABLE, 'Include composer.json in generated plugin', true)
            ->addOption('with-ci', null, InputOption::VALUE_NEGATABLE, 'Include .github/workflows/moodle-ci.yml', true)
            ->addOption('no-ci', null, InputOption::VALUE_NONE, 'Shorthand to omit .github/workflows/moodle-ci.yml')
            ->addOption('with-agents', null, InputOption::VALUE_NEGATABLE, 'Include AGENTS.md developer & AI guide', true)
            ->addOption('no-agents', null, InputOption::VALUE_NONE, 'Shorthand to omit AGENTS.md')
            ->addOption('agents-template', null, InputOption::VALUE_REQUIRED, 'Path to a custom AGENTS.md stub template')
            ->addOption('langs', null, InputOption::VALUE_REQUIRED, 'Comma-separated language codes to scaffold (e.g. en,pt_br,es)')
            ->addOption('mod-features', null, InputOption::VALUE_REQUIRED, 'Comma-separated activity module features (backup,events,generator,completion,gradebook,groups,calendar,files,reset,behat,privacy_data, or all/none)')
            ->addOption('moodle', null, InputOption::VALUE_REQUIRED, 'Target Moodle release: 5.3, 5.1, or 4.5')
            ->addOption('php', null, InputOption::VALUE_REQUIRED, 'Minimum PHP version for generated code: 8.3, 8.2, or 8.1')
            ->addOption('property-style', null, InputOption::VALUE_REQUIRED, 'Property syntax in generated classes: promoted or explicit', 'promoted')
            ->addOption('covers-style', null, InputOption::VALUE_REQUIRED, 'PHPUnit coverage metadata: auto, attribute, or annotation', 'auto')
            ->addOption('blueprint', null, InputOption::VALUE_REQUIRED, 'Load plugin options from a JSON blueprint file')
            ->addOption('save-blueprint', null, InputOption::VALUE_REQUIRED, 'Save resolved plugin options to a JSON blueprint file')
            ->addOption('format', null, InputOption::VALUE_REQUIRED, 'Output format: text or json', 'text')
            ->addOption('author', null, InputOption::VALUE_REQUIRED, 'Copyright holder (e.g. "Your Name <you@example.com>")')
            ->addOption('vendor', null, InputOption::VALUE_REQUIRED, 'Composer vendor for generated plugin composer.json')
            ->addOption('release', null, InputOption::VALUE_REQUIRED, 'Initial plugin release string', '0.1.0')
            ->addOption('moodle-root', null, InputOption::VALUE_REQUIRED, 'Path to the Moodle root directory')
            ->addOption('output', 'o', InputOption::VALUE_REQUIRED, 'Standalone output directory (no Moodle root required)')
            ->addOption('zip', null, InputOption::VALUE_REQUIRED, 'Export a Moodle-installable <name>.zip instead of writing files')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Overwrite existing target directory or ZIP file')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Preview planned files without writing anything to disk');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $format = strtolower((string) ($input->getOption('format') ?? 'text'));
        $interactive = $input->isInteractive() && $format !== 'json';

        $blueprintPath = $this->stringOption($input, 'blueprint');
        $blueprint = [];
        if ($blueprintPath !== null) {
            try {
                $blueprint = (new BlueprintLoader())->load($blueprintPath);
            } catch (RuntimeException $e) {
                return $this->fail($e->getMessage(), $format, $io, $output);
            }
        }

        $explicitRoot = $this->stringOption($input, 'moodle-root');
        $outputDir = $this->stringOption($input, 'output');
        $zipPath = $this->stringOption($input, 'zip');
        $force = (bool) $input->getOption('force');
        $dryRun = (bool) $input->getOption('dry-run');

        if ($outputDir !== null && $zipPath !== null) {
            return $this->fail('Cannot combine --output and --zip in the same invocation.', $format, $io, $output);
        }

        $isStandalone = $outputDir !== null || $zipPath !== null;

        try {
            $moodleRoot = $isStandalone
                ? $this->detector->tryDetect($explicitRoot)
                : $this->detector->detect($explicitRoot);
        } catch (RuntimeException $e) {
            return $this->fail($e->getMessage(), $format, $io, $output);
        }

        $registry = PluginTypeRegistry::fromMoodleRoot($moodleRoot);
        $config = $this->configLoader->load($moodleRoot?->rootPath);

        if ($interactive) {
            $io->title('moodleartisan — Moodle Plugin Generator');
            if ($moodleRoot !== null) {
                $io->text(sprintf('Moodle root: <info>%s</info> (%s)', $moodleRoot->rootPath, $moodleRoot->release));
            } else {
                $io->note('Running in standalone mode using built-in Moodle plugin type registry.');
            }
        }

        // 1. Plugin type
        $typeName = $this->stringOption($input, 'type') ?? $this->blueprintString($blueprint, 'type');
        if ($typeName === null) {
            if (!$interactive) {
                return $this->fail('Missing required option --type in non-interactive mode.', $format, $io, $output);
            }
            $typeName = $this->promptPluginType($io);
        }
        $typeName = strtolower($typeName);

        if ($registry->isDeprecated($typeName)) {
            return $this->fail(sprintf('Plugin type "%s" is deprecated in Moodle 5.3 and cannot be generated.', $typeName), $format, $io, $output);
        }

        $pluginType = $registry->get($typeName);
        if ($pluginType === null) {
            return $this->fail(sprintf(
                'Unknown plugin type "%s". Run "moodleartisan list:types --subplugins" to see available types.',
                $typeName
            ), $format, $io, $output);
        }

        // 2. Short plugin name
        $pluginName = $this->stringOption($input, 'name') ?? $this->blueprintString($blueprint, 'name');
        if ($pluginName === null) {
            if (!$interactive) {
                return $this->fail('Missing required option --name in non-interactive mode.', $format, $io, $output);
            }
            $pluginName = $this->promptPluginName($io, $pluginType, $registry);
        } else {
            $pluginName = strtolower($pluginName);
            $check = $this->validator->validate($pluginType->name, $pluginName, $registry->subsystems());
            if (!$check->valid) {
                return $this->fail(implode(' ', $check->errors), $format, $io, $output);
            }
        }

        // 3. Profile (layered vs minimal)
        $profile = $this->stringOption($input, 'profile') ?? $this->blueprintString($blueprint, 'profile');
        if ($profile === null) {
            if ($interactive && $pluginType->name !== 'theme') {
                $profile = $this->promptProfile($io);
            } else {
                $profile = is_string($config['default_profile'] ?? null) ? strtolower($config['default_profile']) : 'layered';
            }
        }
        $profile = strtolower($profile);

        // 4. Mode
        $mode = $this->stringOption($input, 'mode') ?? $this->blueprintString($blueprint, 'mode');
        if ($mode === null) {
            if ($profile === 'minimal' && in_array('ssr', $pluginType->supportedModes, true)) {
                $mode = 'ssr';
            } elseif (count($pluginType->supportedModes) === 1) {
                $mode = $pluginType->supportedModes[0];
            } elseif ($interactive) {
                $mode = $this->promptArchitectureMode($io, $pluginType);
            } else {
                $mode = $pluginType->defaultMode();
            }
        }
        $mode = strtolower($mode);

        // 5. Transport (rest | ajax | both | none)
        $transport = $this->stringOption($input, 'transport')
            ?? $this->blueprintString($blueprint, 'transport')
            ?? (is_string($config['default_transport'] ?? null) ? strtolower($config['default_transport']) : 'rest');
        $transport = strtolower($transport);

        // 6. Presenter style
        $presenterStyle = strtolower(
            $this->stringOption($input, 'presenter-style')
                ?? $this->blueprintString($blueprint, 'presenter_style')
                ?? 'templatable'
        );

        // 7. Target Moodle / PHP profile
        $moodleVer = $this->stringOption($input, 'moodle') ?? $this->blueprintString($blueprint, 'moodle');
        $minPhp = $this->stringOption($input, 'php') ?? $this->blueprintString($blueprint, 'php');
        $propertyStyle = strtolower(
            $this->stringOption($input, 'property-style')
                ?? $this->blueprintString($blueprint, 'property_style')
                ?? 'promoted'
        );
        $coversStyle = strtolower(
            $this->stringOption($input, 'covers-style')
                ?? $this->blueprintString($blueprint, 'covers_style')
                ?? 'auto'
        );

        try {
            $targetProfile = TargetProfile::create(
                moodleVersion: $moodleVer,
                minPhp: $minPhp,
                propertyStyle: $propertyStyle,
                coversStyle: $coversStyle,
            );
        } catch (InvalidArgumentException $e) {
            return $this->fail($e->getMessage(), $format, $io, $output);
        }

        // 8. Primary navigation hook (only for types that support it)
        $navOption = $input->getOption('nav');
        $addNav = false;
        if ($pluginType->supportsNav) {
            if (is_bool($navOption)) {
                $addNav = $navOption;
            } elseif (isset($blueprint['nav']) && is_bool($blueprint['nav'])) {
                $addNav = $blueprint['nav'];
            } elseif ($interactive) {
                $io->text([
                    '<comment>Primary Navigation is Moodle\'s top menu bar (Home, Dashboard, My courses, Site administration).</comment>',
                    '<comment>Choose "yes" to generate db/hooks.php + classes/hook_listener.php and show a link there for authorised users.</comment>',
                ]);
                $addNav = $io->confirm('Add a link to Primary Navigation?', true);
            } else {
                $addNav = true;
            }
        }

        // 9. Languages
        $langs = ['en'];
        $langsOpt = $this->stringOption($input, 'langs');
        if ($langsOpt !== null) {
            $langs = array_values(array_filter(array_map('trim', explode(',', $langsOpt)), static fn (string $v): bool => $v !== ''));
        } elseif (isset($blueprint['langs']) && is_array($blueprint['langs'])) {
            $langs = array_values(array_filter(array_map(static fn (mixed $v): string => is_string($v) ? trim($v) : '', $blueprint['langs'])));
        }

        // 10. Activity module features
        $modFeatures = PluginSpec::DEFAULT_MOD_FEATURES;
        $modFeaturesOpt = $this->stringOption($input, 'mod-features');
        if ($modFeaturesOpt !== null) {
            $normalized = strtolower(trim($modFeaturesOpt));
            if ($normalized === 'none') {
                $modFeatures = [];
            } elseif ($normalized === 'all') {
                $modFeatures = PluginSpec::ALL_MOD_FEATURES;
            } else {
                $modFeatures = array_values(array_filter(
                    array_map(static fn (string $v): string => strtolower(trim($v)), explode(',', $normalized)),
                    static fn (string $v): bool => $v !== ''
                ));
            }
        } elseif (isset($blueprint['mod_features']) && is_array($blueprint['mod_features'])) {
            $modFeatures = array_values(array_filter(array_map(static fn (mixed $v): string => is_string($v) ? strtolower(trim($v)) : '', $blueprint['mod_features'])));
        }

        $title = $this->stringOption($input, 'title') ?? $this->blueprintString($blueprint, 'title') ?? NameValidator::toTitle($pluginName);
        $defaultAuthor = $this->configLoader->defaultAuthor($config);
        $author = $this->stringOption($input, 'author') ?? $this->blueprintString($blueprint, 'author');
        if ($author === null) {
            if ($interactive) {
                $author = (string) $io->ask('Copyright author (Name <email>)', $defaultAuthor);
            } else {
                $author = $defaultAuthor;
            }
        }
        $vendor = $this->stringOption($input, 'vendor') ?? $this->blueprintString($blueprint, 'vendor') ?? $this->configLoader->defaultVendor($config);
        $release = $this->stringOption($input, 'release') ?? $this->blueprintString($blueprint, 'release') ?? '0.1.0';
        $withTests = (bool) ($input->getOption('with-tests') ?? ($blueprint['with_tests'] ?? ($config['with_tests'] ?? true)));
        $withComposer = (bool) ($input->getOption('with-composer') ?? ($blueprint['with_composer'] ?? ($config['with_composer'] ?? true)));
        $withCi = !(bool) $input->getOption('no-ci') && (bool) ($input->getOption('with-ci') ?? ($blueprint['with_ci'] ?? ($config['with_ci'] ?? true)));
        $withAgents = !(bool) $input->getOption('no-agents') && (bool) ($input->getOption('with-agents') ?? ($blueprint['with_agents'] ?? ($config['with_agents'] ?? true)));
        $agentsTemplate = $this->stringOption($input, 'agents-template') ?? $this->blueprintString($blueprint, 'agents_template');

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
            requires: $targetProfile->requires(),
            profile: $profile,
            transport: $transport,
            presenterStyle: $presenterStyle,
            withCi: $withCi,
            withAgents: $withAgents,
            agentsTemplate: $agentsTemplate,
            langs: $langs,
            modFeatures: $modFeatures,
            target: $targetProfile,
        );

        try {
            $result = $this->scaffold->scaffold($spec, $registry);
        } catch (InvalidArgumentException|RuntimeException $e) {
            return $this->fail($e->getMessage(), $format, $io, $output);
        }

        $saveBlueprintPath = $this->stringOption($input, 'save-blueprint');
        if ($saveBlueprintPath !== null && !$dryRun) {
            try {
                (new BlueprintLoader())->save($saveBlueprintPath, $spec->toBlueprint());
            } catch (RuntimeException $e) {
                return $this->fail($e->getMessage(), $format, $io, $output);
            }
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
                        $io->warning('Aborted.');
                        return Command::SUCCESS;
                    }
                }
                $written = $this->writer->writePlugin($targetDir, $result->files, $force, $dryRun);
                $destinationLabel = $targetDir;
            }
        } catch (RuntimeException $e) {
            return $this->fail($e->getMessage(), $format, $io, $output);
        }

        if ($format === 'json') {
            $payload = [
                'success' => true,
                'dry_run' => $dryRun,
                'component' => $spec->component(),
                'type' => $spec->type->name,
                'name' => $spec->name,
                'profile' => $spec->profile,
                'mode' => $spec->mode,
                'transport' => $spec->transport,
                'target' => $targetProfile->toArray(),
                'destination' => $destinationLabel,
                'files' => $written,
                'urls' => $result->urls,
                'warnings' => $result->warnings,
            ];
            $output->writeln((string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            return Command::SUCCESS;
        }

        foreach ($result->warnings as $warning) {
            $io->warning($warning);
        }

        if ($dryRun) {
            $io->note(sprintf('DRY RUN — planned %d file(s) for %s at %s:', count($written), $spec->component(), $destinationLabel));
        } else {
            $io->success(sprintf('Scaffolded %s (%d files) -> %s', $spec->component(), count($written), $destinationLabel));
        }

        $io->listing($written);

        if ($result->urls !== []) {
            $io->section('Endpoints & Entrypoints');
            $io->listing($result->urls);
        }

        if (!$dryRun && $zipPath === null) {
            $io->section('Next Steps');
            $nextSteps = [
                'php admin/cli/upgrade.php --non-interactive',
                'php admin/cli/purge_caches.php',
            ];
            if ($spec->type->name === 'theme') {
                $nextSteps[] = sprintf('php admin/cli/build_theme_css.php --themes=%s', $spec->name);
            }
            $io->listing($nextSteps);
        }

        return Command::SUCCESS;
    }

    private function fail(string $message, string $format, SymfonyStyle $io, OutputInterface $output): int
    {
        if ($format === 'json') {
            $output->writeln((string) json_encode([
                'success' => false,
                'error' => $message,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        } else {
            $io->error($message);
        }

        return Command::FAILURE;
    }

    private function promptPluginType(SymfonyStyle $io): string
    {
        $choices = [
            'local' => 'local  — General utility / custom page / hooks',
            'block' => 'block  — Dashboard / course sidebar widget',
            'theme' => 'theme  — Boost child theme (SCSS + config)',
            'mod' => 'mod    — Course activity module (install.xml, backup, events, form)',
            'tool' => 'tool   — Site administration tool',
            'report' => 'report — Course or site report',
        ];

        return $this->promptIndexedChoice($io, 'Select plugin type:', $choices, 'local');
    }

    private function promptProfile(SymfonyStyle $io): string
    {
        $choices = [
            'layered' => 'layered — Services, DTOs, Presenters, optional API & tests (recommended for rich plugins)',
            'minimal' => 'minimal — Lightweight Moodle conventions without extra service/DTO layers',
        ];

        return $this->promptIndexedChoice($io, 'Select architecture profile:', $choices, 'layered');
    }

    private function promptArchitectureMode(SymfonyStyle $io, PluginType $type): string
    {
        $descriptions = [
            'ssr' => 'ssr    — Server-rendered pages only (Mustache templates, no API endpoints)',
            'api' => 'api    — REST v2 JSON API or External API endpoints only',
            'hybrid' => 'hybrid — Server-rendered pages + REST v2 JSON API / External API + AMD JS',
            'none' => 'none   — Pure Moodle contract (no UI/API layer)',
        ];

        $choices = [];
        foreach ($type->supportedModes as $mode) {
            $choices[$mode] = $descriptions[$mode] ?? $mode;
        }

        return $this->promptIndexedChoice($io, 'Select architecture mode:', $choices, $type->defaultMode());
    }

    /**
     * @param array<string, string> $choices
     */
    private function promptIndexedChoice(SymfonyStyle $io, string $prompt, array $choices, string $defaultKey): string
    {
        $keys = array_keys($choices);
        $labels = array_values($choices);
        $defaultIndex = array_search($defaultKey, $keys, true);
        if ($defaultIndex === false) {
            $defaultIndex = 0;
        }

        $lines = [sprintf('<info>%s</info>', $prompt)];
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

    /**
     * @param array<string, mixed> $blueprint
     */
    private function blueprintString(array $blueprint, string $key): ?string
    {
        $val = $blueprint[$key] ?? null;
        if (!is_string($val)) {
            return null;
        }
        $trimmed = trim($val);
        return $trimmed === '' ? null : $trimmed;
    }
}