<?php

declare(strict_types=1);

namespace MoodleArtisan\Support;

use RuntimeException;

/**
 * Resolves an existing Moodle plugin directory from a Frankenstyle component name,
 * explicit path, or current working directory.
 */
final class ExistingPluginLocator
{
    /**
     * @return array{component: string, type: string, name: string, path: string}
     */
    public function locate(
        ?string $component,
        PluginTypeRegistry $registry,
        ?MoodleRoot $moodleRoot,
        ?string $explicitPath = null,
    ): array {
        if ($component !== null && trim($component) !== '') {
            $trimmedComponent = trim($component);
            if ($trimmedComponent === 'core' || str_starts_with($trimmedComponent, 'core_')) {
                throw new RuntimeException(sprintf(
                    'Refusing to modify Moodle core subsystem "%s". Target a plugin component instead (e.g. local_demo).',
                    $trimmedComponent
                ));
            }
        }

        if ($explicitPath !== null && trim($explicitPath) !== '') {
            $resolved = realpath($explicitPath);
            if ($resolved === false || !is_dir($resolved)) {
                throw new RuntimeException(sprintf('Plugin path does not exist: %s', $explicitPath));
            }
            $expected = ($component !== null && trim($component) !== '') ? trim($component) : null;
            return $this->inspectPluginDir($resolved, $expected);
        }

        if ($component !== null && trim($component) !== '') {
            $component = trim($component);
            if ($component === 'core' || str_starts_with($component, 'core_')) {
                throw new RuntimeException(sprintf(
                    'Refusing to modify Moodle core subsystem "%s". Target a plugin component instead (e.g. local_demo).',
                    $component
                ));
            }

            if ($moodleRoot === null) {
                throw new RuntimeException(
                    'Could not detect Moodle root to resolve component "' . $component . '". Pass --moodle-root or --path.'
                );
            }

            $parts = explode('_', $component, 2);
            if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
                throw new RuntimeException(sprintf(
                    'Invalid Frankenstyle component "%s". Expected <type>_<name> (e.g. local_inventory).',
                    $component
                ));
            }

            [$typeName, $pluginName] = $parts;
            $pluginType = $registry->get($typeName);
            if ($pluginType === null) {
                throw new RuntimeException(sprintf('Unknown Moodle plugin type "%s" in "%s".', $typeName, $component));
            }

            $pluginDir = $moodleRoot->rootPath . '/' . $pluginType->pluginRelativePath($pluginName);
            if (!is_dir($pluginDir)) {
                throw new RuntimeException(sprintf(
                    'Plugin directory not found for "%s": %s',
                    $component,
                    $pluginDir
                ));
            }

            return $this->inspectPluginDir($pluginDir, $component);
        }

        // Auto-detect from current working directory walking up for version.php.
        $cwd = getcwd();
        if ($cwd !== false) {
            $current = $cwd;
            while (true) {
                if (is_file($current . '/version.php') && basename($current) !== 'public') {
                    return $this->inspectPluginDir($current);
                }
                $parent = dirname($current);
                if ($parent === $current) {
                    break;
                }
                $current = $parent;
            }
        }

        throw new RuntimeException(
            'Could not determine target plugin. Pass <component> (e.g. local_inventory) or --path=<plugin-dir>.'
        );
    }

    /**
     * @return array{component: string, type: string, name: string, path: string}
     */
    private function inspectPluginDir(string $pluginDir, ?string $expectedComponent = null): array
    {
        $versionFile = rtrim($pluginDir, '/') . '/version.php';
        if (!is_file($versionFile)) {
            throw new RuntimeException(sprintf('Missing version.php inside "%s".', $pluginDir));
        }

        $contents = file_get_contents($versionFile);
        if ($contents === false) {
            throw new RuntimeException(sprintf('Unable to read "%s".', $versionFile));
        }

        if (preg_match('/\$plugin->component\s*=\s*[\'"]([a-z][a-z0-9_]+)[\'"]\s*;/', $contents, $m) !== 1) {
            throw new RuntimeException(sprintf('Could not parse $plugin->component from "%s".', $versionFile));
        }

        $component = $m[1];
        if ($expectedComponent !== null && $component !== $expectedComponent) {
            throw new RuntimeException(sprintf(
                'Component mismatch in "%s": expected "%s", found "%s".',
                $versionFile,
                $expectedComponent,
                $component
            ));
        }

        if ($component === 'core' || str_starts_with($component, 'core_')) {
            throw new RuntimeException(sprintf('Refusing to modify Moodle core subsystem "%s".', $component));
        }

        [$type, $name] = explode('_', $component, 2);

        return [
            'component' => $component,
            'type' => $type,
            'name' => $name,
            'path' => rtrim($pluginDir, '/'),
        ];
    }
}
