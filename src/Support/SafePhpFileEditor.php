<?php

declare(strict_types=1);

namespace MoodleArtisan\Support;

use RuntimeException;

/**
 * Safely appends entries into existing Moodle PHP array/upgrade files
 * (db/access.php, db/tasks.php, db/events.php, db/services.php, db/hooks.php, db/upgrade.php)
 * without clobbering existing definitions, with duplicate detection and diff previews.
 */
final class SafePhpFileEditor
{
    /**
     * Append an entry snippet before the closing `];` of a named top-level PHP array variable
     * (e.g. `$capabilities`, `$tasks`, `$observers`, `$functions`, `$callbacks`).
     *
     * @return array{content: string, modified: bool, reason: string}
     */
    public function appendArrayEntry(
        string $existingContent,
        string $arrayVarName,
        string $duplicateMarker,
        string $entrySnippet,
    ): array {
        if (str_contains($existingContent, $duplicateMarker)) {
            return [
                'content' => $existingContent,
                'modified' => false,
                'reason' => sprintf('Entry matching "%s" already exists — skipped to preserve existing code.', $duplicateMarker),
            ];
        }

        $varPos = strpos($existingContent, $arrayVarName);
        if ($varPos === false) {
            throw new RuntimeException(sprintf(
                'Could not locate "%s" array declaration in existing file for safe merge.',
                $arrayVarName
            ));
        }

        // Find the closing `];` belonging to this array (supports `];` or `);`).
        $tail = substr($existingContent, $varPos);
        if (preg_match('/\n\s*[\]\)]\s*;/', $tail, $m, PREG_OFFSET_CAPTURE) !== 1) {
            throw new RuntimeException(sprintf(
                'Could not locate closing bracket of "%s" array for safe merge.',
                $arrayVarName
            ));
        }

        $closeOffset = $varPos + $m[0][1];
        $before = rtrim(substr($existingContent, 0, $closeOffset));
        $after = substr($existingContent, $closeOffset);

        // Ensure trailing comma on preceding element if array is non-empty.
        if (!str_ends_with($before, '[') && !str_ends_with($before, '(') && !str_ends_with($before, ',')) {
            $before .= ',';
        }

        $normalizedSnippet = rtrim($entrySnippet, "\r\n");
        $updated = $before . "\n" . $normalizedSnippet . "\n" . ltrim($after, "\r\n");

        return [
            'content' => $updated,
            'modified' => true,
            'reason' => sprintf('Appended new entry into %s.', $arrayVarName),
        ];
    }

    /**
     * Insert a new version upgrade block right before the final `return true;` inside xmldb_*_upgrade().
     *
     * @return array{content: string, modified: bool, reason: string}
     */
    public function appendUpgradeStep(
        string $existingContent,
        string $newVersion,
        string $stepSnippet,
    ): array {
        if (str_contains($existingContent, '$oldversion < ' . $newVersion)) {
            return [
                'content' => $existingContent,
                'modified' => false,
                'reason' => sprintf('Upgrade step for version %s already exists — skipped.', $newVersion),
            ];
        }

        $pos = strrpos($existingContent, 'return true;');
        if ($pos === false) {
            throw new RuntimeException('Could not locate "return true;" inside existing db/upgrade.php.');
        }

        $before = rtrim(substr($existingContent, 0, $pos));
        $after = substr($existingContent, $pos);

        $updated = $before . "\n\n" . rtrim($stepSnippet, "\r\n") . "\n\n    " . ltrim($after);

        return [
            'content' => $updated,
            'modified' => true,
            'reason' => sprintf('Inserted upgrade step for version %s.', $newVersion),
        ];
    }

    /**
     * Produce a compact line-based unified preview diff between original and updated content.
     */
    public function previewDiff(string $relativePath, string $before, string $after): string
    {
        $oldLines = preg_split('/\r?\n/', $before) ?: [];
        $newLines = preg_split('/\r?\n/', $after) ?: [];

        $out = [
            '--- a/' . $relativePath,
            '+++ b/' . $relativePath,
        ];

        $oldSet = array_flip($oldLines);
        $newSet = array_flip($newLines);

        foreach ($oldLines as $line) {
            if (!isset($newSet[$line])) {
                $out[] = '- ' . $line;
            }
        }
        foreach ($newLines as $line) {
            if (!isset($oldSet[$line])) {
                $out[] = '+ ' . $line;
            }
        }

        return implode("\n", $out);
    }
}
