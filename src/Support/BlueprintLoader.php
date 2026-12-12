<?php

declare(strict_types=1);

namespace MoodleArtisan\Support;

use RuntimeException;

/**
 * Loads and exports declarative JSON plugin blueprints so humans and AI agents
 * can reproduce or share plugin scaffolding specifications deterministically.
 */
final class BlueprintLoader
{
    /**
     * @return array<string, mixed>
     */
    public function load(string $filePath): array
    {
        if (!is_file($filePath)) {
            throw new RuntimeException(sprintf('Blueprint file not found: %s', $filePath));
        }

        $raw = file_get_contents($filePath);
        if ($raw === false) {
            throw new RuntimeException(sprintf('Unable to read blueprint file: %s', $filePath));
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            throw new RuntimeException(sprintf('Invalid JSON in blueprint file: %s', $filePath));
        }

        return $decoded;
    }

    /**
     * @param array<string, mixed> $blueprint
     */
    public function save(string $filePath, array $blueprint): string
    {
        $dir = dirname($filePath);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException(sprintf('Unable to create blueprint directory: %s', $dir));
        }

        $json = json_encode($blueprint, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
        if (file_put_contents($filePath, $json) === false) {
            throw new RuntimeException(sprintf('Unable to write blueprint file: %s', $filePath));
        }

        return $filePath;
    }
}
