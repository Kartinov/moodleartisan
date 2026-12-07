<?php

declare(strict_types=1);

namespace MoodleArtisan\Console;

use Composer\InstalledVersions;
use MoodleArtisan\Generator\PluginGeneratorResolver;
use MoodleArtisan\Generator\ScaffoldService;
use MoodleArtisan\Support\ConfigLoader;
use MoodleArtisan\Support\DiskWriter;
use MoodleArtisan\Support\ExistingPluginLocator;
use MoodleArtisan\Support\MoodleRootDetector;
use MoodleArtisan\Support\NameValidator;
use MoodleArtisan\Support\StubRenderer;
use MoodleArtisan\Support\ZipExporter;
use OutOfBoundsException;
use Symfony\Component\Console\Application as ConsoleApplication;

/**
 * Main Symfony Console application for moodle-artisan (moodleartisan).
 */
final class Application extends ConsoleApplication
{
    public const string PACKAGE_NAME = 'dkartinov/moodle-artisan';
    public const string FALLBACK_VERSION = '0.1.0-dev';

    public function __construct(?string $stubsDir = null)
    {
        parent::__construct('moodle-artisan (moodleartisan)', self::detectVersion());

        $detector = new MoodleRootDetector();
        $validator = new NameValidator();
        $renderer = new StubRenderer($stubsDir);
        $resolver = PluginGeneratorResolver::createDefault($renderer);
        $scaffold = new ScaffoldService($validator, $resolver);
        $writer = new DiskWriter();
        $zipExporter = new ZipExporter();
        $configLoader = new ConfigLoader();
        $locator = new ExistingPluginLocator();

        $this->addCommands([
            new ListTypesCommand($detector),
            new MakePluginCommand($detector, $validator, $scaffold, $writer, $zipExporter, $configLoader),
            new MakeServiceCommand($detector, $validator, $renderer, $writer, $locator, $configLoader),
            new MakeDtoCommand($detector, $validator, $renderer, $writer, $locator, $configLoader),
            new MakeRouteCommand($detector, $validator, $renderer, $writer, $locator, $configLoader),
            new MakeScopeCommand($detector, $validator, $renderer, $writer, $locator, $configLoader),
            new MakePresenterCommand($detector, $validator, $renderer, $writer, $locator, $configLoader),
            new MakeHookCommand($detector, $validator, $renderer, $writer, $locator, $configLoader),
            new MakeTestCommand($detector, $validator, $renderer, $writer, $locator, $configLoader),
        ]);
    }

    private static function detectVersion(): string
    {
        if (class_exists(InstalledVersions::class)) {
            try {
                $pretty = InstalledVersions::getPrettyVersion(self::PACKAGE_NAME);
                if (is_string($pretty) && $pretty !== '') {
                    return $pretty;
                }
            } catch (OutOfBoundsException) {
                // Fall back to default version constant.
            }
        }

        return self::FALLBACK_VERSION;
    }
}
