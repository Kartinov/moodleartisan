<?php

declare(strict_types=1);

namespace MoodleArtisan\Generator;

use MoodleArtisan\Support\PluginTypeHints;
use MoodleArtisan\Support\StubRenderer;

/**
 * Shared token/flag construction and common Moodle 5.3 stub helpers.
 */
abstract class AbstractPluginGenerator implements PluginGeneratorInterface
{
    public function __construct(
        protected readonly StubRenderer $renderer,
    ) {
    }

    /**
     * @param array<string, string> $extraTokens
     * @return array<string, string>
     */
    protected function buildTokens(PluginSpec $spec, array $extraTokens = []): array
    {
        $hint = PluginTypeHints::forType($spec->type->name);
        $parentComponent = $spec->type->parentComponent ?? '';

        return array_merge([
            'COMPONENT' => $spec->component(),
            'COMPONENT_SLUG' => $spec->componentSlug(),
            'TYPE' => $spec->type->name,
            'NAME' => $spec->name,
            'TITLE' => $spec->title,
            'CSS_PREFIX' => $spec->cssPrefix(),
            'MODE' => $spec->mode,
            'TIER' => $spec->type->tier,
            'RELATIVE_PATH' => $spec->relativePath(),
            'CONFIG_REQUIRE' => $spec->type->configRequirePath(),
            'VERSION' => $spec->version,
            'REQUIRES' => (string) $spec->requires,
            'RELEASE' => $spec->release,
            'YEAR' => $spec->resolvedYear(),
            'COPYRIGHT' => $spec->copyrightLine(),
            'COMPOSER_VENDOR' => $spec->composerVendor,
            'COMPOSER_TYPE' => 'moodle-' . $spec->type->name,
            'VIEW_CAPABILITY' => $this->defaultViewCapability($spec),
            'PARENT_COMPONENT' => $parentComponent,
            'HINT_CONTRACT' => $hint['contract'],
            'HINT_EXAMPLE' => $hint['example'],
            'HINT_NOTES' => $hint['notes'],
            'EXTRA_AGENTS_SECTION' => '',
            'XMLDB_DATE' => substr($spec->version, 0, 8),
        ], $extraTokens);
    }

    /**
     * @param array<string, bool> $extraFlags
     * @return array<string, bool>
     */
    protected function buildFlags(PluginSpec $spec, array $extraFlags = []): array
    {
        return array_merge([
            'SSR' => $spec->hasSsr(),
            'API' => $spec->hasApi(),
            'API_ONLY' => $spec->mode === 'api',
            'HYBRID' => $spec->mode === 'hybrid',
            'NONE_MODE' => $spec->mode === 'none',
            'NAV' => $spec->addNav && $spec->type->supportsNav,
            'TESTS' => $spec->withTests,
            'SUBPLUGIN' => $spec->type->isSubplugin,
            'HAS_VIEW_CAP' => $this->defaultViewCapability($spec) !== '',
        ], $extraFlags);
    }

    protected function defaultViewCapability(PluginSpec $spec): string
    {
        return match ($spec->type->name) {
            'local', 'mod', 'tool', 'report' => $spec->type->name . '/' . $spec->name . ':view',
            default => '',
        };
    }

    /**
     * @param array<string, string> $tokens
     * @param array<string, bool> $flags
     */
    protected function file(string $relativePath, string $stubPath, array $tokens, array $flags): GeneratedFile
    {
        return new GeneratedFile(
            relativePath: $relativePath,
            content: $this->renderer->renderFile($stubPath, $tokens, $flags),
        );
    }

    /**
     * @param array<string, string> $tokens
     * @param array<string, bool> $flags
     * @return list<GeneratedFile>
     */
    protected function commonFiles(PluginSpec $spec, array $tokens, array $flags): array
    {
        $files = [
            $this->file('version.php', 'common/version.php.stub', $tokens, $flags),
            $this->file('README.md', 'common/README.md.stub', $tokens, $flags),
            $this->file('AGENTS.md', 'common/AGENTS.md.stub', $tokens, $flags),
            $this->file('classes/privacy/provider.php', 'common/classes/privacy/provider.php.stub', $tokens, $flags),
        ];

        if ($spec->withComposer) {
            $files[] = $this->file('composer.json', 'common/composer.json.stub', $tokens, $flags);
        }

        return $files;
    }

    /**
     * @param array<string, string> $tokens
     * @param array<string, bool> $flags
     * @return list<GeneratedFile>
     */
    protected function layeredCoreFiles(PluginSpec $spec, array $tokens, array $flags): array
    {
        $files = [
            $this->file('classes/dto/summary_dto.php', 'common/classes/dto/summary_dto.php.stub', $tokens, $flags),
            $this->file('classes/service/example_service.php', 'common/classes/service/example_service.php.stub', $tokens, $flags),
        ];

        if ($spec->hasApi()) {
            $files[] = $this->file(
                'classes/route/api/example_api.php',
                'common/classes/route/api/example_api.php.stub',
                $tokens,
                $flags
            );
        }

        if ($spec->withTests) {
            $files[] = $this->file(
                'tests/service/example_service_test.php',
                'common/tests/service/example_service_test.php.stub',
                $tokens,
                $flags
            );
        }

        return $files;
    }
}
