<?php

declare(strict_types=1);

namespace MoodleArtisan\Support;

/**
 * Reads optional project/user defaults from .moodle-artisan.json.
 */
final class ConfigLoader
{
    /**
     * @return array<string, mixed>
     */
    public function load(?string $moodleRootPath = null): array
    {
        $candidates = [];

        $home = getenv('HOME');
        if (is_string($home) && $home !== '') {
            $candidates[] = rtrim($home, '/') . '/.moodle-artisan.json';
        }

        if ($moodleRootPath !== null && $moodleRootPath !== '') {
            $candidates[] = rtrim($moodleRootPath, '/') . '/.moodle-artisan.json';
        }

        $cwd = getcwd();
        if ($cwd !== false) {
            $cwdCandidate = rtrim($cwd, '/') . '/.moodle-artisan.json';
            if (!in_array($cwdCandidate, $candidates, true)) {
                $candidates[] = $cwdCandidate;
            }
        }

        $merged = [];
        foreach ($candidates as $path) {
            if (!is_file($path)) {
                continue;
            }
            $raw = file_get_contents($path);
            if ($raw === false) {
                continue;
            }
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $merged = array_merge($merged, $decoded);
            }
        }

        return $merged;
    }

    /**
     * @param array<string, mixed> $config
     */
    public function defaultAuthor(array $config): string
    {
        if (isset($config['author']) && is_string($config['author']) && trim($config['author']) !== '') {
            return trim($config['author']);
        }

        return 'Dimche Kartinov <dimchekartinov@gmail.com>';
    }

    /**
     * @param array<string, mixed> $config
     */
    public function defaultVendor(array $config): string
    {
        if (isset($config['vendor']) && is_string($config['vendor']) && trim($config['vendor']) !== '') {
            return strtolower(trim($config['vendor']));
        }

        return 'dkartinov';
    }
}
