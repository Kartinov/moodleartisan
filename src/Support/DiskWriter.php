<?php

declare(strict_types=1);

namespace MoodleArtisan\Support;

use MoodleArtisan\Generator\GeneratedFile;
use RuntimeException;

/**
 * Safely writes generated files to disk with overwrite protection, dry-run support,
 * and path-traversal validation.
 */
final class DiskWriter
{
    /**
     * Write a full plugin directory. Refuses to overwrite an existing directory unless $force is true.
     *
     * @param list<GeneratedFile> $files
     * @return list<string> Relative paths written (or planned when $dryRun is true)
     */
    public function writePlugin(
        string $targetDir,
        array $files,
        bool $force = false,
        bool $dryRun = false,
    ): array {
        $normalizedRoot = rtrim(str_replace('\\', '/', $targetDir), '/');

        if (is_dir($normalizedRoot) && !$force) {
            throw new RuntimeException(sprintf(
                'Target plugin directory already exists: %s (re-run with --force to overwrite).',
                $normalizedRoot
            ));
        }

        $written = [];
        foreach ($files as $file) {
            $cleanRel = $this->sanitizeRelativePath($file->relativePath);
            $destPath = $normalizedRoot . '/' . $cleanRel;

            if (!$dryRun) {
                $parentDir = dirname($destPath);
                if (!is_dir($parentDir) && !mkdir($parentDir, 0775, true) && !is_dir($parentDir)) {
                    throw new RuntimeException(sprintf('Unable to create directory: %s', $parentDir));
                }

                if (file_put_contents($destPath, $file->content) === false) {
                    throw new RuntimeException(sprintf('Unable to write file: %s', $destPath));
                }
            }

            $written[] = $cleanRel;
        }

        return $written;
    }

    /**
     * Write individual files inside an existing plugin directory (for make:* commands).
     * Refuses to overwrite existing files unless $force is true.
     *
     * @param list<GeneratedFile> $files
     * @return list<string> Relative paths written (or planned when $dryRun is true)
     */
    public function writeFiles(
        string $pluginDir,
        array $files,
        bool $force = false,
        bool $dryRun = false,
    ): array {
        $normalizedRoot = rtrim(str_replace('\\', '/', $pluginDir), '/');
        if (!is_dir($normalizedRoot)) {
            throw new RuntimeException(sprintf('Plugin directory does not exist: %s', $normalizedRoot));
        }

        foreach ($files as $file) {
            $cleanRel = $this->sanitizeRelativePath($file->relativePath);
            $destPath = $normalizedRoot . '/' . $cleanRel;
            if (is_file($destPath) && !$force) {
                throw new RuntimeException(sprintf(
                    'File already exists: %s (re-run with --force to overwrite).',
                    $destPath
                ));
            }
        }

        $written = [];
        foreach ($files as $file) {
            $cleanRel = $this->sanitizeRelativePath($file->relativePath);
            $destPath = $normalizedRoot . '/' . $cleanRel;

            if (!$dryRun) {
                $parentDir = dirname($destPath);
                if (!is_dir($parentDir) && !mkdir($parentDir, 0775, true) && !is_dir($parentDir)) {
                    throw new RuntimeException(sprintf('Unable to create directory: %s', $parentDir));
                }

                if (file_put_contents($destPath, $file->content) === false) {
                    throw new RuntimeException(sprintf('Unable to write file: %s', $destPath));
                }
            }

            $written[] = $cleanRel;
        }

        return $written;
    }

    private function sanitizeRelativePath(string $relativePath): string
    {
        $clean = ltrim(str_replace('\\', '/', $relativePath), '/');
        if ($clean === '' || str_starts_with($relativePath, '/') || str_contains($clean, "\0")) {
            throw new RuntimeException(sprintf('Unsafe relative file path: "%s".', $relativePath));
        }

        foreach (explode('/', $clean) as $segment) {
            if ($segment === '..' || $segment === '.') {
                throw new RuntimeException(sprintf('Path traversal detected in "%s".', $relativePath));
            }
        }

        return $clean;
    }
}
