<?php

declare(strict_types=1);

namespace MoodleArtisan\Generator;

use MoodleArtisan\Support\PluginType;

/**
 * Immutable input specification for scaffolding a Moodle 5.3+ plugin.
 */
final readonly class PluginSpec
{
    public const int DEFAULT_REQUIRES = 2026100500;

    public function __construct(
        public PluginType $type,
        public string $name,
        public string $title,
        public string $mode,
        public bool $addNav,
        public bool $withTests,
        public bool $withComposer,
        public string $author,
        public string $composerVendor,
        public string $version,
        public string $release = '0.1.0',
        public int $requires = self::DEFAULT_REQUIRES,
        public string $year = '',
    ) {
    }

    public function component(): string
    {
        return $this->type->name . '_' . $this->name;
    }

    public function componentSlug(): string
    {
        return str_replace('_', '-', $this->component());
    }

    public function cssPrefix(): string
    {
        return $this->componentSlug();
    }

    public function relativePath(): string
    {
        return $this->type->pluginRelativePath($this->name);
    }

    public function copyrightLine(): string
    {
        $year = $this->resolvedYear();
        $author = trim($this->author);
        if (preg_match('/^\d{4}\b/', $author) === 1) {
            return $author;
        }

        return $year . ' ' . $author;
    }

    public function resolvedYear(): string
    {
        return $this->year !== '' ? $this->year : date('Y');
    }

    public function hasApi(): bool
    {
        return $this->mode === 'api' || $this->mode === 'hybrid';
    }

    public function hasSsr(): bool
    {
        return $this->mode === 'ssr' || $this->mode === 'hybrid';
    }
}
