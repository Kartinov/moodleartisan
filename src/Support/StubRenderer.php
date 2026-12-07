<?php

declare(strict_types=1);

namespace MoodleArtisan\Support;

use RuntimeException;

/**
 * Renders .stub files using strictly declared {{TOKEN}} placeholders and
 * declared {{#FLAG}}...{{/FLAG}} / {{^FLAG}}...{{/FLAG}} conditional blocks.
 *
 * Real Mustache syntax inside .mustache.stub files (e.g. {{#str}}, {{username}}, {{#js}})
 * is untouched because only declared flag and token keys are processed.
 */
final class StubRenderer
{
    private readonly string $stubsBaseDir;

    public function __construct(?string $stubsBaseDir = null)
    {
        $resolved = realpath($stubsBaseDir ?? dirname(__DIR__, 2) . '/stubs');
        if ($resolved === false || !is_dir($resolved)) {
            throw new RuntimeException('Stubs directory could not be located.');
        }
        $this->stubsBaseDir = $resolved;
    }

    /**
     * @param array<string, string> $tokens
     * @param array<string, bool> $flags
     */
    public function renderFile(string $stubRelativePath, array $tokens, array $flags = []): string
    {
        $cleanRel = ltrim(str_replace('\\', '/', $stubRelativePath), '/');
        if (str_contains($cleanRel, '..')) {
            throw new RuntimeException(sprintf('Invalid stub path "%s".', $stubRelativePath));
        }

        $fullPath = $this->stubsBaseDir . DIRECTORY_SEPARATOR . $cleanRel;
        $realPath = realpath($fullPath);
        if ($realPath === false || !str_starts_with($realPath, $this->stubsBaseDir . DIRECTORY_SEPARATOR) || !is_file($realPath)) {
            throw new RuntimeException(sprintf('Stub file not found: %s', $stubRelativePath));
        }

        $template = file_get_contents($realPath);
        if ($template === false) {
            throw new RuntimeException(sprintf('Unable to read stub file: %s', $stubRelativePath));
        }

        return $this->renderString($template, $tokens, $flags, $stubRelativePath);
    }

    /**
     * @param array<string, string> $tokens
     * @param array<string, bool> $flags
     */
    public function renderString(
        string $template,
        array $tokens,
        array $flags = [],
        string $sourceLabel = '<inline>',
    ): string {
        $output = $template;

        // Evaluate conditional blocks (loop for nested flags).
        for ($pass = 0; $pass < 3; $pass++) {
            $before = $output;
            foreach ($flags as $flag => $enabled) {
                $quoted = preg_quote($flag, '/');

                // Standalone-line positive block: {{#FLAG}}\n...\n{{/FLAG}}\n?
                $output = (string) preg_replace_callback(
                    '/^[ \t]*\{\{#' . $quoted . '\}\}[ \t]*\r?\n(.*?)^[ \t]*\{\{\/' . $quoted . '\}\}[ \t]*(?:\r?\n)?/ms',
                    static fn (array $m): string => $enabled ? $m[1] : '',
                    $output
                );

                // Inline positive block: {{#FLAG}}...{{/FLAG}}
                $output = (string) preg_replace_callback(
                    '/\{\{#' . $quoted . '\}\}(.*?)\{\{\/' . $quoted . '\}\}/s',
                    static fn (array $m): string => $enabled ? $m[1] : '',
                    $output
                );

                // Standalone-line negated block: {{^FLAG}}\n...\n{{/FLAG}}\n?
                $output = (string) preg_replace_callback(
                    '/^[ \t]*\{\{\^' . $quoted . '\}\}[ \t]*\r?\n(.*?)^[ \t]*\{\{\/' . $quoted . '\}\}[ \t]*(?:\r?\n)?/ms',
                    static fn (array $m): string => !$enabled ? $m[1] : '',
                    $output
                );

                // Inline negated block: {{^FLAG}}...{{/FLAG}}
                $output = (string) preg_replace_callback(
                    '/\{\{\^' . $quoted . '\}\}(.*?)\{\{\/' . $quoted . '\}\}/s',
                    static fn (array $m): string => !$enabled ? $m[1] : '',
                    $output
                );
            }

            if ($output === $before) {
                break;
            }
        }

        // Replace declared tokens.
        $replacements = [];
        foreach ($tokens as $key => $value) {
            $replacements['{{' . $key . '}}'] = $value;
        }
        $output = strtr($output, $replacements);

        // Collapse accidental 3+ consecutive blank lines left after conditional stripping.
        $output = (string) preg_replace("/\n{3,}/", "\n\n", $output);

        // Fail fast if any UPPER_SNAKE_CASE stub token placeholder remains unresolved.
        // Real Mustache placeholders in Moodle templates are lowercase (e.g. {{username}}, {{#str}}).
        if (preg_match('/\{\{[#^\/]?([A-Z][A-Z0-9_]{2,})\}\}/', $output, $unresolved) === 1) {
            throw new RuntimeException(sprintf(
                'Unresolved stub token "{{%s}}" found while rendering "%s".',
                $unresolved[1],
                $sourceLabel
            ));
        }

        return $output;
    }
}
