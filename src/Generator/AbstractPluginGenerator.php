<?php

declare(strict_types=1);

namespace MoodleArtisan\Generator;

use MoodleArtisan\Support\LangFileManager;
use MoodleArtisan\Support\PluginTypeHints;
use MoodleArtisan\Support\StubRenderer;
use RuntimeException;

/**
 * Shared token/flag construction and common Moodle stub helpers.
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
        $target = $spec->resolvedTarget();
        $resolvedRequires = $spec->requires === PluginSpec::DEFAULT_REQUIRES
            ? $target->requires()
            : $spec->requires;

        $effectiveTransport = 'none';
        if ($spec->hasApi()) {
            if ($spec->usesRestApi() && $spec->usesAjaxApi()) {
                $effectiveTransport = 'both';
            } elseif ($spec->usesAjaxApi()) {
                $effectiveTransport = 'ajax';
            } elseif ($spec->usesRestApi()) {
                $effectiveTransport = 'rest';
            }
        }

        $restUrlExample = match ($spec->type->name) {
            'mod' => '/api/rest/v2/' . $spec->component() . '/instances/12/summary',
            'report' => '/api/rest/v2/' . $spec->component() . '/courses/2/summary',
            default => '/api/rest/v2/' . $spec->component() . '/summary',
        };

        $ciPhpVersions = json_encode($target->ciPhpVersions(), JSON_THROW_ON_ERROR);

        return array_merge([
            'COMPONENT' => $spec->component(),
            'COMPONENT_SLUG' => $spec->componentSlug(),
            'TYPE' => $spec->type->name,
            'NAME' => $spec->name,
            'NAME_UPPER' => strtoupper($spec->name),
            'TITLE' => $spec->title,
            'CSS_PREFIX' => $spec->cssPrefix(),
            'MODE' => $spec->mode,
            'PROFILE' => $spec->profile,
            'TRANSPORT' => $effectiveTransport,
            'TIER' => $spec->type->tier,
            'RELATIVE_PATH' => $spec->relativePath(),
            'CONFIG_REQUIRE' => $spec->type->configRequirePath(),
            'VERSION' => $spec->version,
            'REQUIRES' => (string) $resolvedRequires,
            'SUPPORTED_RANGE' => $target->supportedRangeExpression(),
            'MOODLE_VERSION' => $target->moodleVersion,
            'MIN_PHP' => $target->minPhp,
            'CI_MOODLE_BRANCH' => $target->ciBranch(),
            'CI_PHP_VERSIONS' => $ciPhpVersions,
            'RELEASE' => $spec->release,
            'YEAR' => $spec->resolvedYear(),
            'COPYRIGHT' => $spec->copyrightLine(),
            'COMPOSER_VENDOR' => $spec->composerVendor,
            'COMPOSER_TYPE' => 'moodle-' . $spec->type->name,
            'VIEW_CAPABILITY' => $this->defaultViewCapability($spec),
            'LANG_COMPONENT' => $spec->type->name === 'mod' ? $spec->name : $spec->component(),
            'AJAX_METHOD' => $spec->component() . '_get_summary',
            'REST_URL_EXAMPLE' => $restUrlExample,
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
        $target = $spec->resolvedTarget();

        return array_merge([
            'SSR' => $spec->hasSsr(),
            'API' => $spec->hasApi(),
            'API_ONLY' => $spec->mode === 'api' && !$spec->isMinimal(),
            'HYBRID' => $spec->mode === 'hybrid' && !$spec->isMinimal(),
            'NONE_MODE' => $spec->mode === 'none',
            'MINIMAL' => $spec->isMinimal(),
            'LAYERED' => !$spec->isMinimal(),
            'REST_API' => $spec->usesRestApi(),
            'AJAX_API' => $spec->usesAjaxApi(),
            'FRONTEND_JS' => $spec->hasFrontendJs(),
            'PLAIN_PRESENTER' => $spec->usesPlainPresenter(),
            'TEMPLATABLE_PRESENTER' => !$spec->usesPlainPresenter(),
            'READONLY_CLASS' => $target->supportsReadonlyClass(),
            'EXPLICIT_PROPS' => $target->usesExplicitProperties(),
            'PROMOTED_PROPS' => !$target->usesExplicitProperties(),
            'TYPED_CONSTANTS' => $target->supportsTypedConstants(),
            'COVERS_ATTR' => $target->usesCoversAttribute(),
            'COVERS_ANNOTATION' => !$target->usesCoversAttribute(),
            'NAV' => $spec->addNav && $spec->type->supportsNav,
            'TESTS' => $spec->withTests,
            'SUBPLUGIN' => $spec->type->isSubplugin,
            'HAS_VIEW_CAP' => $this->defaultViewCapability($spec) !== '',
            'IS_MOD' => $spec->type->name === 'mod',
            'IS_REPORT' => $spec->type->name === 'report',
            'MOD_BACKUP' => $spec->hasModFeature('backup'),
            'MOD_EVENTS' => $spec->hasModFeature('events'),
            'MOD_COMPLETION' => $spec->hasModFeature('completion'),
            'MOD_GRADEBOOK' => $spec->hasModFeature('gradebook'),
            'MOD_GROUPS' => $spec->hasModFeature('groups'),
            'MOD_CALENDAR' => $spec->hasModFeature('calendar'),
            'MOD_FILES' => $spec->hasModFeature('files'),
            'MOD_RESET' => $spec->hasModFeature('reset'),
            'MOD_GENERATOR' => $spec->hasModFeature('generator'),
            'MOD_BEHAT' => $spec->hasModFeature('behat'),
            'MOD_PRIVACY_DATA' => $spec->hasModFeature('privacy_data'),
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
     * Render lang/en/<file> sorted alphabetically, plus any extra requested languages.
     *
     * @param array<string, string> $tokens
     * @param array<string, bool> $flags
     * @return list<GeneratedFile>
     */
    protected function langFiles(
        PluginSpec $spec,
        string $enStubPath,
        array $tokens,
        array $flags,
    ): array {
        $langFileName = $spec->type->langFileName($spec->name);
        $enRaw = $this->renderer->renderFile($enStubPath, $tokens, $flags);
        $langManager = new LangFileManager();
        $enSorted = $langManager->sortPhpLangContent($enRaw);

        $files = [
            new GeneratedFile('lang/en/' . $langFileName, $enSorted),
        ];

        foreach ($spec->resolvedLangs() as $lang) {
            if ($lang === 'en') {
                continue;
            }
            $files[] = new GeneratedFile(
                'lang/' . $lang . '/' . $langFileName,
                $langManager->createSecondaryLangFile($enSorted, $lang)
            );
        }

        return $files;
    }

    /**
     * @param array<string, string> $tokens
     * @param array<string, bool> $flags
     * @return list<GeneratedFile>
     */
    protected function commonFiles(PluginSpec $spec, array $tokens, array $flags): array
    {
        $privacyStub = ($spec->type->name === 'mod' && $spec->hasModFeature('privacy_data'))
            ? 'common/classes/privacy/user_data_provider.php.stub'
            : 'common/classes/privacy/provider.php.stub';

        $files = [
            $this->file('version.php', 'common/version.php.stub', $tokens, $flags),
            $this->file('LICENSE', 'common/LICENSE.stub', $tokens, $flags),
            $this->file('README.md', 'common/README.md.stub', $tokens, $flags),
            $this->file('classes/privacy/provider.php', $privacyStub, $tokens, $flags),
        ];

        if ($spec->withAgents) {
            if ($spec->agentsTemplate !== null && $spec->agentsTemplate !== '') {
                if (!is_file($spec->agentsTemplate)) {
                    throw new RuntimeException(sprintf('Custom AGENTS template not found: %s', $spec->agentsTemplate));
                }
                $templateContent = file_get_contents($spec->agentsTemplate);
                if ($templateContent === false) {
                    throw new RuntimeException(sprintf('Failed to read custom AGENTS template: %s', $spec->agentsTemplate));
                }
                $files[] = new GeneratedFile(
                    'AGENTS.md',
                    $this->renderer->renderString($templateContent, $tokens, $flags, $spec->agentsTemplate)
                );
            } else {
                $files[] = $this->file('AGENTS.md', 'common/AGENTS.md.stub', $tokens, $flags);
            }
        }

        if ($spec->withComposer) {
            $files[] = $this->file('composer.json', 'common/composer.json.stub', $tokens, $flags);
        }

        if ($spec->withCi) {
            $files[] = $this->file('.github/workflows/moodle-ci.yml', 'common/github_moodle_ci.yml.stub', $tokens, $flags);
        }

        return $files;
    }

    /**
     * @param array<string, string> $tokens
     * @param array<string, bool> $flags
     * @return list<GeneratedFile>
     */
    protected function layeredCoreFiles(
        PluginSpec $spec,
        array $tokens,
        array $flags,
        ?string $restRouteStub = null,
    ): array {
        if ($spec->isMinimal()) {
            return [];
        }

        $files = [
            $this->file('classes/dto/summary_dto.php', 'common/classes/dto/summary_dto.php.stub', $tokens, $flags),
            $this->file('classes/service/example_service.php', 'common/classes/service/example_service.php.stub', $tokens, $flags),
        ];

        if ($spec->usesRestApi()) {
            $files[] = $this->file(
                'classes/route/api/example_api.php',
                $restRouteStub ?? 'common/classes/route/api/example_api.php.stub',
                $tokens,
                $flags
            );
        }

        if ($spec->usesAjaxApi()) {
            $files[] = $this->file('classes/external/get_summary.php', 'common/classes/external/get_summary.php.stub', $tokens, $flags);
            $files[] = $this->file('db/services.php', 'common/db/services.php.stub', $tokens, $flags);
        }

        if ($spec->hasFrontendJs()) {
            $srcJs = $this->file('amd/src/main.js', 'common/amd/src/main.js.stub', $tokens, $flags);
            $files[] = $srcJs;
            $files[] = $this->file('amd/build/main.min.js', 'common/amd/build/main.min.js.stub', $tokens, $flags);
            $sourceMap = json_encode([
                'version' => 3,
                'file' => 'main.min.js',
                'sources' => ['../src/main.js'],
                'sourcesContent' => [$srcJs->content],
                'names' => [],
                'mappings' => '',
            ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
            $files[] = new GeneratedFile('amd/build/main.min.js.map', $sourceMap);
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

    /**
     * Build API URL hints for CLI output.
     *
     * @return list<string>
     */
    protected function apiUrls(PluginSpec $spec, string $restSubpath = 'summary'): array
    {
        $urls = [];
        if ($spec->usesRestApi()) {
            $urls[] = sprintf(
                '/api/rest/v2/%s/%s (or /r.php/api/rest/v2/%s/%s)',
                $spec->component(),
                $restSubpath,
                $spec->component(),
                $restSubpath
            );
        }
        if ($spec->usesAjaxApi()) {
            $urls[] = sprintf('AJAX external function: %s_get_summary', $spec->component());
        }

        return $urls;
    }
}