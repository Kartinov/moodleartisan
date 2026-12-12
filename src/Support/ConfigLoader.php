<?php

declare(strict_types=1);

namespace MoodleArtisan\Support;

/**
 * Reads optional project/user defaults from .moodleartisan.json and local Git config.
 * Never stamps package maintainer details into third-party developers' generated plugins.
 */
final class ConfigLoader
{
    private const string FALLBACK_AUTHOR = 'Your Name <you@example.com>';
    private const string FALLBACK_VENDOR = 'myvendor';

    /** @var array{name: ?string, email: ?string}|null */
    private ?array $gitIdentityCache = null;

    /**
     * @return array<string, mixed>
     */
    public function load(?string $moodleRootPath = null): array
    {
        $candidates = [];

        $home = getenv('HOME');
        if (is_string($home) && $home !== '') {
            $candidates[] = rtrim($home, '/') . '/.moodleartisan.json';
        }

        if ($moodleRootPath !== null && $moodleRootPath !== '') {
            $candidates[] = rtrim($moodleRootPath, '/') . '/.moodleartisan.json';
        }

        $cwd = getcwd();
        if ($cwd !== false) {
            $cwdCandidate = rtrim($cwd, '/') . '/.moodleartisan.json';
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
     * Resolve default copyright author:
     * 1) .moodleartisan.json "author"
     * 2) local git config user.name / user.email
     * 3) neutral placeholder
     *
     * @param array<string, mixed> $config
     */
    public function defaultAuthor(array $config): string
    {
        if (isset($config['author']) && is_string($config['author']) && trim($config['author']) !== '') {
            return trim($config['author']);
        }

        $git = $this->detectGitIdentity();
        if ($git['name'] !== null && $git['email'] !== null) {
            return sprintf('%s <%s>', $git['name'], $git['email']);
        }
        if ($git['name'] !== null) {
            return $git['name'];
        }

        return self::FALLBACK_AUTHOR;
    }

    /**
     * Resolve default Composer vendor slug:
     * 1) .moodleartisan.json "vendor"
     * 2) slug derived from local git user.name or email local-part
     * 3) neutral placeholder
     *
     * @param array<string, mixed> $config
     */
    public function defaultVendor(array $config): string
    {
        if (isset($config['vendor']) && is_string($config['vendor']) && trim($config['vendor']) !== '') {
            $clean = $this->slugifyVendor($config['vendor']);
            if ($clean !== '') {
                return $clean;
            }
        }

        $git = $this->detectGitIdentity();
        if ($git['name'] !== null) {
            $slug = $this->slugifyVendor($git['name']);
            if ($slug !== '') {
                return $slug;
            }
        }

        if ($git['email'] !== null && str_contains($git['email'], '@')) {
            $local = explode('@', $git['email'], 2)[0];
            $slug = $this->slugifyVendor($local);
            if ($slug !== '') {
                return $slug;
            }
        }

        return self::FALLBACK_VENDOR;
    }

    /**
     * @param array<string, mixed> $config
     */
    public function stringValue(array $config, string $key): ?string
    {
        if (!isset($config[$key]) || !is_string($config[$key])) {
            return null;
        }
        $trimmed = trim($config[$key]);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @param array<string, mixed> $config
     */
    public function boolValue(array $config, string $key, bool $default): bool
    {
        if (!isset($config[$key]) || !is_bool($config[$key])) {
            return $default;
        }

        return $config[$key];
    }

    /**
     * @return array{name: ?string, email: ?string}
     */
    private function detectGitIdentity(): array
    {
        if ($this->gitIdentityCache !== null) {
            return $this->gitIdentityCache;
        }

        $name = $this->readGitConfigValue('user.name');
        $email = $this->readGitConfigValue('user.email');

        $this->gitIdentityCache = ['name' => $name, 'email' => $email];

        return $this->gitIdentityCache;
    }

    private function readGitConfigValue(string $key): ?string
    {
        if (!in_array($key, ['user.name', 'user.email'], true)) {
            return null;
        }

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $proc = @proc_open(['git', 'config', '--get', $key], $descriptors, $pipes);
        if (!is_resource($proc)) {
            return null;
        }

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($proc);

        if ($exit !== 0 || !is_string($stdout)) {
            return null;
        }

        $value = trim(str_replace(["\r", "\n"], '', $stdout));

        return $value === '' ? null : $value;
    }

    private function slugifyVendor(string $raw): string
    {
        $lower = strtolower(trim($raw));
        $slug = (string) preg_replace('/[^a-z0-9]+/', '', $lower);

        return $slug;
    }
}
