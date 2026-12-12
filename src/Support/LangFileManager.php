<?php

declare(strict_types=1);

namespace MoodleArtisan\Support;

/**
 * Sorts Moodle lang/<lang>/*.php files strictly alphabetically, merges missing keys
 * without overwriting existing translations, and generates extra language starters.
 */
final class LangFileManager
{
    /**
     * Sort all `$string['key'] = '...';` entries inside a rendered Moodle lang file alphabetically.
     */
    public function sortPhpLangContent(string $content): string
    {
        $lines = preg_split('/\r?\n/', $content);
        if ($lines === false) {
            return $content;
        }

        $prefixLines = [];
        $entries = [];
        $suffixLines = [];
        $seenString = false;

        foreach ($lines as $line) {
            if (preg_match("/^\\\$string\['([^']+)'\]\s*=\s*(.+);$/", $line, $m) === 1) {
                $seenString = true;
                $entries[$m[1]] = $line;
                continue;
            }

            if (!$seenString) {
                $prefixLines[] = $line;
            } elseif (trim($line) !== '') {
                $suffixLines[] = $line;
            }
        }

        if ($entries === []) {
            return $content;
        }

        ksort($entries, SORT_STRING);

        // Trim trailing blank lines on prefix so there is exactly one blank line before $string entries.
        while ($prefixLines !== [] && trim((string) end($prefixLines)) === '') {
            array_pop($prefixLines);
        }

        $result = array_merge($prefixLines, [''], array_values($entries));
        if ($suffixLines !== []) {
            $result[] = '';
            $result = array_merge($result, $suffixLines);
        }

        return implode("\n", $result) . "\n";
    }

    /**
     * Parse existing `$string['key']` keys from a Moodle lang file.
     *
     * @return list<string>
     */
    public function extractKeys(string $content): array
    {
        $keys = [];
        if (preg_match_all("/^\\\$string\['([^']+)'\]\s*=/m", $content, $matches) > 0) {
            foreach ($matches[1] as $key) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * Non-destructively insert missing language strings into an existing Moodle lang file.
     * Never overwrites existing keys or translations. Maintains alphabetical order.
     *
     * @param array<string, string> $newStrings Map of key => value.
     * @return array{content: string, added: list<string>, skipped: list<string>}
     */
    public function mergeMissingStrings(string $existingContent, array $newStrings): array
    {
        $existingKeys = array_flip($this->extractKeys($existingContent));
        $added = [];
        $skipped = [];
        $appendLines = [];

        foreach ($newStrings as $key => $value) {
            if (isset($existingKeys[$key])) {
                $skipped[] = $key;
                continue;
            }
            $added[] = $key;
            $escaped = str_replace(["\\", "'"], ["\\\\", "\\'"], $value);
            $appendLines[] = sprintf("\$string['%s'] = '%s';", $key, $escaped);
        }

        if ($appendLines === []) {
            return [
                'content' => $existingContent,
                'added' => [],
                'skipped' => $skipped,
            ];
        }

        $combined = rtrim($existingContent) . "\n" . implode("\n", $appendLines) . "\n";

        return [
            'content' => $this->sortPhpLangContent($combined),
            'added' => $added,
            'skipped' => $skipped,
        ];
    }

    /**
     * Generate a starter language file for an additional language code (e.g. 'es', 'pt_br')
     * preserving the exact sorted keys from English.
     */
    public function createSecondaryLangFile(string $englishContent, string $langCode): string
    {
        $headerUpdated = str_replace(
            'English language strings for',
            sprintf('Language strings (%s) for', $langCode),
            $englishContent
        );

        return $this->sortPhpLangContent($headerUpdated);
    }

    /**
     * Check whether all `$string[...]` keys in a Moodle lang file are strictly sorted alphabetically.
     */
    public function isAlphabeticallySorted(string $content): bool
    {
        $keys = $this->extractKeys($content);
        $sorted = $keys;
        sort($sorted, SORT_STRING);

        return $keys === $sorted;
    }
}
