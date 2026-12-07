<?php

declare(strict_types=1);

namespace MoodleArtisan\Support;

use MoodleArtisan\Generator\GeneratedFile;
use RuntimeException;
use ZipArchive;

/**
 * Exports generated plugin files into a Moodle-installable <name>.zip archive
 * whose root folder matches the short plugin name (<name>/version.php).
 */
final class ZipExporter
{
    /**
     * @param list<GeneratedFile> $files
     */
    public function export(
        string $zipPath,
        string $rootFolderName,
        array $files,
        bool $force = false,
    ): string {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException(
                'The PHP zip extension (ext-zip) is required to use --zip.'
            );
        }

        if (is_file($zipPath) && !$force) {
            throw new RuntimeException(sprintf(
                'ZIP file already exists: %s (re-run with --force to overwrite).',
                $zipPath
            ));
        }

        $parentDir = dirname($zipPath);
        if (!is_dir($parentDir) && !mkdir($parentDir, 0775, true) && !is_dir($parentDir)) {
            throw new RuntimeException(sprintf('Unable to create directory for ZIP: %s', $parentDir));
        }

        $zip = new ZipArchive();
        $flags = ZipArchive::CREATE | ZipArchive::OVERWRITE;
        $opened = $zip->open($zipPath, $flags);
        if ($opened !== true) {
            throw new RuntimeException(sprintf('Unable to open ZIP archive "%s" (code %d).', $zipPath, $opened));
        }

        $cleanRoot = trim($rootFolderName, '/\\');
        foreach ($files as $file) {
            $rel = ltrim(str_replace('\\', '/', $file->relativePath), '/');
            if (str_contains($rel, '..')) {
                $zip->close();
                throw new RuntimeException(sprintf('Unsafe ZIP entry path: "%s".', $file->relativePath));
            }
            $zip->addFromString($cleanRoot . '/' . $rel, $file->content);
        }

        if (!$zip->close()) {
            throw new RuntimeException(sprintf('Failed to finalize ZIP archive "%s".', $zipPath));
        }

        return realpath($zipPath) ?: $zipPath;
    }
}
