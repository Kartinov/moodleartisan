<?php

declare(strict_types=1);

namespace MoodleArtisan\Support;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Discovers all active Moodle 5.3+ plugin types and subplugin types.
 * Reads <moodle-root>/lib/components.json and public/.../db/subplugins.json,
 * with a built-in Moodle 5.3 fallback map for standalone usage.
 */
final class PluginTypeRegistry
{
    /** @var array<string, string> */
    private const array FALLBACK_PLUGIN_TYPES = [
        'aiplacement' => 'public/ai/placement',
        'aiprovider' => 'public/ai/provider',
        'antivirus' => 'public/lib/antivirus',
        'auth' => 'public/auth',
        'availability' => 'public/availability/condition',
        'block' => 'public/blocks',
        'cachelock' => 'public/cache/locks',
        'cachestore' => 'public/cache/stores',
        'calendartype' => 'public/calendar/type',
        'communication' => 'public/communication/provider',
        'contenttype' => 'public/contentbank/contenttype',
        'coursereport' => 'public/course/report',
        'customfield' => 'public/customfield/field',
        'dataformat' => 'public/dataformat',
        'editor' => 'public/lib/editor',
        'enrol' => 'public/enrol',
        'fileconverter' => 'public/files/converter',
        'filter' => 'public/filter',
        'format' => 'public/course/format',
        'gradeexport' => 'public/grade/export',
        'gradeimport' => 'public/grade/import',
        'gradepenalty' => 'public/grade/penalty',
        'gradereport' => 'public/grade/report',
        'gradingform' => 'public/grade/grading/form',
        'h5plib' => 'public/h5p/h5plib',
        'local' => 'public/local',
        'media' => 'public/media/player',
        'message' => 'public/message/output',
        'mlbackend' => 'public/lib/mlbackend',
        'mod' => 'public/mod',
        'paygw' => 'public/payment/gateway',
        'plagiarism' => 'public/plagiarism',
        'portfolio' => 'public/portfolio',
        'profilefield' => 'public/user/profile/field',
        'qbank' => 'public/question/bank',
        'qbehaviour' => 'public/question/behaviour',
        'qformat' => 'public/question/format',
        'qtype' => 'public/question/type',
        'report' => 'public/report',
        'repository' => 'public/repository',
        'search' => 'public/search/engine',
        'smsgateway' => 'public/sms/gateway',
        'theme' => 'public/theme',
        'tool' => 'public/admin/tool',
        'webservice' => 'public/webservice',
    ];

    /** @var list<string> */
    private const array FALLBACK_SUBSYSTEMS = [
        'access', 'admin', 'adminpresets', 'ai', 'analytics', 'antivirus', 'auth',
        'availability', 'backup', 'badges', 'block', 'blog', 'bulkusers', 'cache',
        'calendar', 'cohort', 'comment', 'communication', 'competency', 'completion',
        'contentbank', 'countries', 'course', 'courseformat', 'currencies', 'customfield',
        'dbtransfer', 'debug', 'editor', 'edufields', 'enrol', 'error', 'external',
        'favourites', 'fileconverter', 'filepicker', 'files', 'filters', 'form', 'grades',
        'grading', 'group', 'h5p', 'help', 'hub', 'imscc', 'install', 'iso6392',
        'langconfig', 'license', 'mathslib', 'media', 'message', 'mimetypes', 'mnet',
        'my', 'notes', 'pagetype', 'payment', 'pix', 'plagiarism', 'plugin', 'portfolio',
        'privacy', 'question', 'rating', 'report', 'reportbuilder', 'repository', 'role',
        'rss', 'search', 'sms', 'table', 'tag', 'timezones', 'user', 'userkey',
        'webservice', 'xapi',
    ];

    /** @var list<string> */
    private const array FALLBACK_DEPRECATED = ['mnetservice'];

    /** @var array<string, list<string>> */
    private const array TIER1_MODES = [
        'local' => ['ssr', 'api', 'hybrid'],
        'block' => ['ssr', 'api', 'hybrid'],
        'theme' => ['none'],
        'mod' => ['ssr', 'api', 'hybrid'],
        'tool' => ['ssr', 'api', 'hybrid'],
        'report' => ['ssr', 'api', 'hybrid'],
    ];

    /** @var array<string, PluginType> */
    private array $types = [];

    /** @var list<string> */
    private array $subsystems = [];

    /** @var list<string> */
    private array $deprecated = [];

    private bool $usingFallback = false;

    private function __construct()
    {
    }

    public static function fromMoodleRoot(?MoodleRoot $root): self
    {
        if ($root === null) {
            return self::fromFallback();
        }

        $componentsPath = $root->componentsJsonPath();
        if (!is_file($componentsPath)) {
            return self::fromFallback();
        }

        $raw = file_get_contents($componentsPath);
        if ($raw === false) {
            return self::fromFallback();
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || !isset($decoded['plugintypes']) || !is_array($decoded['plugintypes'])) {
            return self::fromFallback();
        }

        $registry = new self();
        $registry->usingFallback = false;

        foreach ($decoded['plugintypes'] as $typeName => $relativeDir) {
            if (!is_string($typeName) || !is_string($relativeDir)) {
                continue;
            }
            $registry->types[$typeName] = self::buildPluginType(
                name: $typeName,
                relativeDir: trim($relativeDir, '/'),
                isSubplugin: false,
                parentComponent: null,
            );
        }

        if (isset($decoded['subsystems']) && is_array($decoded['subsystems'])) {
            $registry->subsystems = array_values(array_filter(
                array_keys($decoded['subsystems']),
                static fn (mixed $k): bool => is_string($k)
            ));
        } else {
            $registry->subsystems = self::FALLBACK_SUBSYSTEMS;
        }

        if (isset($decoded['deprecatedplugintypes']) && is_array($decoded['deprecatedplugintypes'])) {
            $registry->deprecated = array_values(array_filter(
                array_keys($decoded['deprecatedplugintypes']),
                static fn (mixed $k): bool => is_string($k)
            ));
        }

        $registry->discoverSubplugins($root);
        ksort($registry->types);

        return $registry;
    }

    public static function fromFallback(): self
    {
        $registry = new self();
        $registry->usingFallback = true;
        $registry->subsystems = self::FALLBACK_SUBSYSTEMS;
        $registry->deprecated = self::FALLBACK_DEPRECATED;

        foreach (self::FALLBACK_PLUGIN_TYPES as $typeName => $relativeDir) {
            $registry->types[$typeName] = self::buildPluginType(
                name: $typeName,
                relativeDir: $relativeDir,
                isSubplugin: false,
                parentComponent: null,
            );
        }

        ksort($registry->types);

        return $registry;
    }

    public function isUsingFallback(): bool
    {
        return $this->usingFallback;
    }

    public function get(string $type): ?PluginType
    {
        return $this->types[$type] ?? null;
    }

    public function has(string $type): bool
    {
        return isset($this->types[$type]);
    }

    public function isDeprecated(string $type): bool
    {
        return in_array($type, $this->deprecated, true);
    }

    /**
     * @return list<string>
     */
    public function subsystems(): array
    {
        return $this->subsystems;
    }

    /**
     * @return list<PluginType>
     */
    public function all(bool $includeSubplugins = true, ?string $tier = null): array
    {
        $result = [];
        foreach ($this->types as $pluginType) {
            if (!$includeSubplugins && $pluginType->isSubplugin) {
                continue;
            }
            if ($tier !== null && $pluginType->tier !== $tier) {
                continue;
            }
            $result[] = $pluginType;
        }

        return $result;
    }

    /**
     * @return list<string>
     */
    public function names(bool $includeSubplugins = true): array
    {
        return array_map(
            static fn (PluginType $type): string => $type->name,
            $this->all($includeSubplugins)
        );
    }

    private static function buildPluginType(
        string $name,
        string $relativeDir,
        bool $isSubplugin,
        ?string $parentComponent,
    ): PluginType {
        if (!$isSubplugin && isset(self::TIER1_MODES[$name])) {
            return new PluginType(
                name: $name,
                relativeDir: $relativeDir,
                tier: 'tier1',
                supportedModes: self::TIER1_MODES[$name],
                isSubplugin: false,
                parentComponent: null,
                supportsNav: $name === 'local',
            );
        }

        return new PluginType(
            name: $name,
            relativeDir: $relativeDir,
            tier: 'tier3',
            supportedModes: ['none', 'api'],
            isSubplugin: $isSubplugin,
            parentComponent: $parentComponent,
            supportsNav: false,
        );
    }

    private function discoverSubplugins(MoodleRoot $root): void
    {
        $publicPath = $root->publicPath;
        if (!is_dir($publicPath)) {
            return;
        }

        $dirIterator = new RecursiveDirectoryIterator(
            $publicPath,
            FilesystemIterator::SKIP_DOTS
        );
        $iterator = new RecursiveIteratorIterator($dirIterator);
        $iterator->setMaxDepth(5);

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if (!$file->isFile() || $file->getFilename() !== 'subplugins.json') {
                continue;
            }

            $parentDir = basename($file->getPath());
            if ($parentDir !== 'db') {
                continue;
            }

            $normalizedPath = str_replace('\\', '/', $file->getPathname());
            // Skip test fixture fake plugins inside Moodle core tests.
            if (str_contains($normalizedPath, '/tests/fixtures/')) {
                continue;
            }

            $raw = file_get_contents($file->getPathname());
            if ($raw === false) {
                continue;
            }

            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                continue;
            }

            $pluginDir = dirname($file->getPath());
            $parentComponent = $this->inferComponentFromDirectory($root, $pluginDir);

            // Prefer subplugintypes (relative to parent plugin directory) when present.
            if (isset($decoded['subplugintypes']) && is_array($decoded['subplugintypes'])) {
                $pluginRelFromRoot = ltrim(
                    str_replace('\\', '/', substr($pluginDir, strlen($root->rootPath))),
                    '/'
                );

                foreach ($decoded['subplugintypes'] as $subType => $subRel) {
                    if (!is_string($subType) || !is_string($subRel)) {
                        continue;
                    }
                    if (isset($this->types[$subType])) {
                        continue;
                    }
                    $relDir = $pluginRelFromRoot . '/' . trim($subRel, '/');
                    $this->types[$subType] = self::buildPluginType(
                        name: $subType,
                        relativeDir: $relDir,
                        isSubplugin: true,
                        parentComponent: $parentComponent,
                    );
                }
                continue;
            }

            if (isset($decoded['plugintypes']) && is_array($decoded['plugintypes'])) {
                foreach ($decoded['plugintypes'] as $subType => $subRel) {
                    if (!is_string($subType) || !is_string($subRel)) {
                        continue;
                    }
                    if (isset($this->types[$subType])) {
                        continue;
                    }
                    $cleanRel = trim($subRel, '/');
                    if (!str_starts_with($cleanRel, 'public/')) {
                        $cleanRel = 'public/' . $cleanRel;
                    }
                    $this->types[$subType] = self::buildPluginType(
                        name: $subType,
                        relativeDir: $cleanRel,
                        isSubplugin: true,
                        parentComponent: $parentComponent,
                    );
                }
            }
        }
    }

    private function inferComponentFromDirectory(MoodleRoot $root, string $pluginDir): ?string
    {
        $rel = ltrim(str_replace('\\', '/', substr($pluginDir, strlen($root->rootPath))), '/');

        foreach ($this->types as $type) {
            if ($type->isSubplugin) {
                continue;
            }
            $prefix = rtrim($type->relativeDir, '/') . '/';
            if (str_starts_with($rel, $prefix)) {
                $remainder = substr($rel, strlen($prefix));
                if ($remainder !== '' && !str_contains($remainder, '/')) {
                    return $type->name . '_' . $remainder;
                }
            }
        }

        return null;
    }
}
