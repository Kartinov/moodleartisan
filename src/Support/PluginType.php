<?php

declare(strict_types=1);

namespace MoodleArtisan\Support;

/**
 * Metadata for a single Moodle plugin or subplugin type.
 */
final readonly class PluginType
{
    /**
     * @param list<string> $supportedModes
     */
    public function __construct(
        public string $name,
        public string $relativeDir,
        public string $tier,
        public array $supportedModes,
        public bool $isSubplugin = false,
        public ?string $parentComponent = null,
        public bool $supportsNav = false,
    ) {
    }

    /**
     * Language file basename inside lang/en/.
     * Only activity modules (mod) omit the plugin-type prefix.
     */
    public function langFileName(string $pluginName): string
    {
        if ($this->name === 'mod') {
            return $pluginName . '.php';
        }

        return $this->name . '_' . $pluginName . '.php';
    }

    /**
     * Relative path from <plugin-root>/index.php to config.php (works for both /public and legacy web roots).
     */
    public function configRequirePath(): string
    {
        $trimmed = trim(str_replace('\\', '/', $this->relativeDir), '/');
        if (str_starts_with($trimmed, 'public/')) {
            $trimmed = substr($trimmed, strlen('public/'));
        }

        $segments = $trimmed === '' ? [] : explode('/', $trimmed);
        // +1 for the <pluginName> directory itself.
        $depth = count($segments) + 1;

        return str_repeat('../', $depth) . 'config.php';
    }

    public function pluginRelativePath(string $pluginName, bool $usesPublicWebRoot = true): string
    {
        $dir = rtrim($this->relativeDir, '/');
        if (!$usesPublicWebRoot && str_starts_with($dir, 'public/')) {
            $dir = substr($dir, strlen('public/'));
        }

        return $dir . '/' . $pluginName;
    }

    public function defaultMode(): string
    {
        return in_array('hybrid', $this->supportedModes, true)
            ? 'hybrid'
            : ($this->supportedModes[0] ?? 'none');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'relative_dir' => $this->relativeDir,
            'tier' => $this->tier,
            'supported_modes' => $this->supportedModes,
            'is_subplugin' => $this->isSubplugin,
            'parent_component' => $this->parentComponent,
            'supports_nav' => $this->supportsNav,
        ];
    }
}
