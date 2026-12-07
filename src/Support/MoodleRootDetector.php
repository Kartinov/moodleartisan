<?php

declare(strict_types=1);

namespace MoodleArtisan\Support;

use RuntimeException;

/**
 * Locates and validates a Moodle 5.3+ LTS repository root.
 */
final class MoodleRootDetector
{
    public const int MIN_BRANCH = 503;

    /**
     * Detect Moodle root from an explicit directory or by walking upward from cwd.
     */
    public function detect(?string $explicitPath = null): MoodleRoot
    {
        if ($explicitPath !== null && trim($explicitPath) !== '') {
            $resolved = realpath($explicitPath);
            if ($resolved === false || !is_dir($resolved)) {
                throw new RuntimeException(sprintf(
                    'Specified --moodle-root directory does not exist: %s',
                    $explicitPath
                ));
            }

            return $this->inspectRoot($resolved);
        }

        $cwd = getcwd();
        if ($cwd === false) {
            throw new RuntimeException('Unable to determine current working directory.');
        }

        $current = $cwd;
        while (true) {
            $versionFile = $current . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'version.php';
            if (is_file($versionFile)) {
                return $this->inspectRoot($current);
            }

            $parent = dirname($current);
            if ($parent === $current) {
                break;
            }
            $current = $parent;
        }

        throw new RuntimeException(sprintf(
            'Could not locate a Moodle 5.3+ root (public/version.php) starting from "%s". '
            . 'Pass --moodle-root=<path>, or use --output=<dir> / --zip=<file> for standalone generation.',
            $cwd
        ));
    }

    /**
     * Try to detect Moodle root, returning null if none is found.
     */
    public function tryDetect(?string $explicitPath = null): ?MoodleRoot
    {
        if ($explicitPath !== null && trim($explicitPath) !== '') {
            return $this->detect($explicitPath);
        }

        try {
            return $this->detect();
        } catch (RuntimeException) {
            return null;
        }
    }

    private function inspectRoot(string $rootPath): MoodleRoot
    {
        $publicPath = $rootPath . DIRECTORY_SEPARATOR . 'public';
        $versionFile = $publicPath . DIRECTORY_SEPARATOR . 'version.php';

        if (!is_file($versionFile)) {
            throw new RuntimeException(sprintf(
                'Missing public/version.php in "%s". Moodle 5.3+ LTS with /public web root is required.',
                $rootPath
            ));
        }

        $componentsFile = $rootPath . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'components.json';
        if (!is_file($componentsFile)) {
            throw new RuntimeException(sprintf(
                'Missing lib/components.json in "%s". Is this a valid Moodle 5.3+ root directory?',
                $rootPath
            ));
        }

        $contents = file_get_contents($versionFile);
        if ($contents === false) {
            throw new RuntimeException(sprintf('Unable to read "%s".', $versionFile));
        }

        if (preg_match('/\$branch\s*=\s*[\'"]?(\d+)[\'"]?\s*;/', $contents, $branchMatch) !== 1) {
            throw new RuntimeException(sprintf('Could not parse $branch from "%s".', $versionFile));
        }

        $branch = (int) $branchMatch[1];
        if ($branch < self::MIN_BRANCH) {
            throw new RuntimeException(sprintf(
                'Unsupported Moodle branch "%d" in "%s". moodle-artisan requires Moodle 5.3+ ($branch >= %d).',
                $branch,
                $rootPath,
                self::MIN_BRANCH
            ));
        }

        $version = preg_match('/\$version\s*=\s*([0-9.]+)\s*;/', $contents, $verMatch) === 1
            ? $verMatch[1]
            : '2026100500.00';

        $release = preg_match('/\$release\s*=\s*[\'"]([^\'"]+)[\'"]\s*;/', $contents, $relMatch) === 1
            ? $relMatch[1]
            : '5.3';

        return new MoodleRoot(
            rootPath: $rootPath,
            publicPath: $publicPath,
            version: $version,
            release: $release,
            branch: $branch,
        );
    }
}
