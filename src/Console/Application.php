<?php

declare(strict_types=1);

namespace MoodleArtisan\Console;

use MoodleArtisan\Generator\BlockPluginGenerator;
use MoodleArtisan\Generator\GenericPluginGenerator;
use MoodleArtisan\Generator\LocalPluginGenerator;
use MoodleArtisan\Generator\ModPluginGenerator;
use MoodleArtisan\Generator\PluginGeneratorResolver;
use MoodleArtisan\Generator\ReportPluginGenerator;
use MoodleArtisan\Generator\ScaffoldService;
use MoodleArtisan\Generator\ThemePluginGenerator;
use MoodleArtisan\Generator\ToolPluginGenerator;
use MoodleArtisan\Support\ConfigLoader;
use MoodleArtisan\Support\DiskWriter;
use MoodleArtisan\Support\ExistingPluginLocator;
use MoodleArtisan\Support\MoodleRootDetector;
use MoodleArtisan\Support\NameValidator;
use MoodleArtisan\Support\PluginValidator;
use MoodleArtisan\Support\StubRenderer;
use MoodleArtisan\Support\ZipExporter;
use Symfony\Component\Console\Application as BaseApplication;

/**
 * Main CLI application wiring all moodleartisan commands.
 */
final class Application extends BaseApplication
{
    public const string VERSION = '0.2.0';

    public function __construct(?string $stubsDir = null)
    {
        parent::__construct('moodleartisan', self::VERSION);

        $resolvedStubsDir = $stubsDir ?? dirname(__DIR__, 2) . '/stubs';

        $detector = new MoodleRootDetector();
        $validator = new NameValidator();
        $renderer = new StubRenderer($resolvedStubsDir);
        $writer = new DiskWriter();
        $zipExporter = new ZipExporter();
        $locator = new ExistingPluginLocator();
        $configLoader = new ConfigLoader();
        $pluginValidator = new PluginValidator();

        $resolver = new PluginGeneratorResolver([
            new LocalPluginGenerator($renderer),
            new BlockPluginGenerator($renderer),
            new ThemePluginGenerator($renderer),
            new ModPluginGenerator($renderer),
            new ToolPluginGenerator($renderer),
            new ReportPluginGenerator($renderer),
            new GenericPluginGenerator($renderer),
        ]);

        $scaffold = new ScaffoldService($validator, $resolver);

        $this->addCommands([
            new ListTypesCommand($detector),
            new MakePluginCommand($detector, $validator, $scaffold, $writer, $zipExporter, $configLoader),
            new ValidateCommand($pluginValidator, $detector, $locator),
            new McpServeCommand(),
            // Core architecture component generators
            new MakeServiceCommand($detector, $validator, $renderer, $writer, $locator, $configLoader),
            new MakeDtoCommand($detector, $validator, $renderer, $writer, $locator, $configLoader),
            new MakePresenterCommand($detector, $validator, $renderer, $writer, $locator, $configLoader),
            new MakeRouteCommand($detector, $validator, $renderer, $writer, $locator, $configLoader),
            new MakeScopeCommand($detector, $validator, $renderer, $writer, $locator, $configLoader),
            new MakeHookCommand($detector, $validator, $renderer, $writer, $locator, $configLoader),
            new MakeTestCommand($detector, $validator, $renderer, $writer, $locator, $configLoader),
            // Moodle-native component generators
            new MakeTaskCommand($detector, $validator, $renderer, $writer, $locator, $configLoader),
            new MakeEventCommand($detector, $validator, $renderer, $writer, $locator, $configLoader),
            new MakeObserverCommand($detector, $validator, $renderer, $writer, $locator, $configLoader),
            new MakeExternalCommand($detector, $validator, $renderer, $writer, $locator, $configLoader),
            new MakeFormCommand($detector, $validator, $renderer, $writer, $locator, $configLoader),
            new MakeSettingsCommand($detector, $validator, $renderer, $writer, $locator, $configLoader),
            new MakeCapabilityCommand($detector, $validator, $renderer, $writer, $locator, $configLoader),
            new MakeUpgradeCommand($detector, $validator, $renderer, $writer, $locator, $configLoader),
            new MakeGeneratorCommand($detector, $validator, $renderer, $writer, $locator, $configLoader),
            new MakePrivacyCommand($detector, $validator, $renderer, $writer, $locator, $configLoader),
            new MakeBackupCommand($detector, $validator, $renderer, $writer, $locator, $configLoader),
            new MakeReportCommand($detector, $validator, $renderer, $writer, $locator, $configLoader),
        ]);
    }
}