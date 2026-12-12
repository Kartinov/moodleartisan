<?php

declare(strict_types=1);

namespace MoodleArtisan\Support;

use DOMDocument;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Built-in static validator for Moodle plugins.
 * Complements moodle-plugin-ci and external tools such as moodle-plugin-validate
 * by catching common Moodle structural, security, header, lang, XMLDB, and AMD issues early.
 */
final class PluginValidator
{
    public function __construct(
        private readonly LangFileManager $langManager = new LangFileManager(),
    ) {
    }

    /**
     * Validate a plugin directory and return structured errors & warnings.
     *
     * @return array{valid: bool, component: string, files_checked: int, errors: list<string>, warnings: list<string>}
     */
    public function validate(string $pluginDir): array
    {
        $errors = [];
        $warnings = [];
        $component = 'unknown';
        $filesChecked = 0;

        $root = rtrim(str_replace('\\', '/', $pluginDir), '/');
        if (!is_dir($root)) {
            return [
                'valid' => false,
                'component' => $component,
                'files_checked' => 0,
                'errors' => [sprintf('Plugin directory does not exist: %s', $pluginDir)],
                'warnings' => [],
            ];
        }

        // 1. version.php
        $versionFile = $root . '/version.php';
        if (!is_file($versionFile)) {
            $errors[] = 'Missing required version.php in plugin root.';
        } else {
            $verContent = (string) file_get_contents($versionFile);
            if (preg_match('/\$plugin->component\s*=\s*[\'"]([a-z][a-z0-9_]+)[\'"]\s*;/', $verContent, $m) === 1) {
                $component = $m[1];
            } else {
                $errors[] = 'version.php is missing a valid $plugin->component declaration.';
            }
            if (!str_contains($verContent, '$plugin->version')) {
                $errors[] = 'version.php is missing $plugin->version.';
            }
            if (!str_contains($verContent, '$plugin->requires')) {
                $errors[] = 'version.php is missing $plugin->requires.';
            }
        }

        // 2. LICENSE
        if (!is_file($root . '/LICENSE') && !is_file($root . '/COPYING') && !is_file($root . '/LICENSE.md')) {
            $warnings[] = 'Missing LICENSE file in plugin root.';
        }

        // 3. Privacy provider
        if (!is_file($root . '/classes/privacy/provider.php')) {
            $errors[] = 'Missing classes/privacy/provider.php (Moodle Privacy API compliance).';
        }

        // 4. Language file (en)
        $parts = explode('_', $component, 2);
        $pluginType = $parts[0];
        $pluginName = $parts[1] ?? '';
        if ($pluginName !== '') {
            $langFilename = $pluginType === 'mod' ? $pluginName . '.php' : $component . '.php';
            $enLangFile = $root . '/lang/en/' . $langFilename;
            if (!is_file($enLangFile)) {
                $errors[] = sprintf('Missing English language file: lang/en/%s', $langFilename);
            } else {
                $langContent = (string) file_get_contents($enLangFile);
                $keys = $this->langManager->extractKeys($langContent);
                if (!in_array('pluginname', $keys, true)) {
                    $errors[] = sprintf('lang/en/%s is missing required $string[\'pluginname\'].', $langFilename);
                }
                if (!in_array('privacy:metadata', $keys, true)) {
                    $warnings[] = sprintf('lang/en/%s is missing $string[\'privacy:metadata\'].', $langFilename);
                }
                if (!$this->langManager->isAlphabeticallySorted($langContent)) {
                    $warnings[] = sprintf('lang/en/%s keys are not sorted alphabetically.', $langFilename);
                }
            }
        }

        // 5. Walk all files in the plugin
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
        );

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $fullPath = str_replace('\\', '/', $file->getPathname());
            $relPath = ltrim(substr($fullPath, strlen($root)), '/');
            if (str_starts_with($relPath, '.git/') || str_starts_with($relPath, 'vendor/') || str_starts_with($relPath, 'node_modules/')) {
                continue;
            }
            $filesChecked++;
            $ext = strtolower($file->getExtension());
            $content = (string) file_get_contents($fullPath);

            if ($ext === 'php') {
                $this->checkPhpFile($fullPath, $relPath, $content, $pluginType, $errors, $warnings);
            } elseif ($ext === 'xml') {
                $dom = new DOMDocument();
                if (!@$dom->loadXML($content)) {
                    $errors[] = sprintf('Invalid XML syntax in %s.', $relPath);
                }
            } elseif ($ext === 'mustache') {
                if (!str_contains($content, '@template ')) {
                    $warnings[] = sprintf('Mustache template %s is missing @template docblock.', $relPath);
                }
                if (!str_contains($content, 'Example context (json):')) {
                    $warnings[] = sprintf('Mustache template %s is missing Example context (json).', $relPath);
                }
            } elseif ($ext === 'json') {
                json_decode($content);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    $errors[] = sprintf('Invalid JSON in %s: %s', $relPath, json_last_error_msg());
                }
            } elseif ($relPath === 'AGENTS.md') {
                $fences = preg_match_all('/^```/m', $content);
                if ((int) $fences % 2 !== 0) {
                    $errors[] = 'AGENTS.md has unbalanced fenced code blocks.';
                }
            }
        }

        // 6. Check AMD src <-> build + source map pairing
        $amdSrcDir = $root . '/amd/src';
        if (is_dir($amdSrcDir)) {
            foreach (glob($amdSrcDir . '/*.js') ?: [] as $srcJs) {
                $base = basename($srcJs, '.js');
                $minJs = $root . '/amd/build/' . $base . '.min.js';
                if (!is_file($minJs)) {
                    $warnings[] = sprintf('AMD source amd/src/%s.js has no compiled amd/build/%s.min.js.', $base, $base);
                } elseif (!is_file($minJs . '.map')) {
                    $warnings[] = sprintf(
                        'AMD build amd/build/%s.min.js has no amd/build/%s.min.js.map (Moodle requirejs.php falls back to raw ES6 amd/src/ when cachejs is disabled).',
                        $base,
                        $base
                    );
                }
            }
        }

        // 7. Activity module upgrade.php check
        if ($pluginType === 'mod' && is_file($root . '/db/install.xml') && !is_file($root . '/db/upgrade.php')) {
            $warnings[] = 'Activity module has db/install.xml without a starter db/upgrade.php.';
        }

        return [
            'valid' => $errors === [],
            'component' => $component,
            'files_checked' => $filesChecked,
            'errors' => $errors,
            'warnings' => $warnings,
        ];
    }

    /**
     * @param list<string> $errors
     * @param list<string> $warnings
     */
    private function checkPhpFile(
        string $fullPath,
        string $relPath,
        string $content,
        string $pluginType,
        array &$errors,
        array &$warnings,
    ): void {
        // Syntax check via php -l
        $output = [];
        $exit = 0;
        exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($fullPath) . ' 2>&1', $output, $exit);
        if ($exit !== 0) {
            $errors[] = sprintf('PHP syntax error in %s: %s', $relPath, trim(implode(' ', $output)));
        }

        // Unresolved stub placeholder guard
        if (preg_match('/\{\{[#^\/]?[A-Z][A-Z0-9_]{2,}\}\}/', $content, $m) === 1) {
            $errors[] = sprintf('Unresolved stub token %s in %s.', $m[0], $relPath);
        }

        // GPL header & file-level @package
        if (!str_contains($content, 'GNU General Public License')) {
            $warnings[] = sprintf('Missing GPL license header in %s.', $relPath);
        }
        if (!str_contains($content, '@package')) {
            $warnings[] = sprintf('Missing @package PHPDoc tag in %s.', $relPath);
        }

        // MOODLE_INTERNAL guard on non-entrypoint plugin definition files
        if (
            (
                $relPath === 'version.php'
                || $relPath === 'lib.php'
                || str_starts_with($relPath, 'db/')
                || str_starts_with($relPath, 'lang/')
            )
            && !str_contains($content, 'MOODLE_INTERNAL')
        ) {
            $errors[] = sprintf("Missing defined('MOODLE_INTERNAL') || die(); guard in %s.", $relPath);
        }

        // Security check: mod / report capability checked against system context in route/external API
        if (
            in_array($pluginType, ['mod', 'report'], true)
            && (str_starts_with($relPath, 'classes/route/') || str_starts_with($relPath, 'classes/external/'))
            && (str_contains($content, 'require_capability') || str_contains($content, 'has_capability'))
            && preg_match('/\\\\?(?:core\\\\context\\\\system|context_system)::instance\s*\(/', $content) === 1
        ) {
            $errors[] = sprintf(
                'Contextual security bug in %s: %s capability must not be checked against system context.',
                $relPath,
                $pluginType
            );
        }
    }
}
