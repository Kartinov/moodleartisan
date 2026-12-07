<?php

declare(strict_types=1);

namespace MoodleArtisan\Support;

/**
 * Immutable metadata for a detected Moodle 5.3+ installation root.
 */
final readonly class MoodleRoot
{
    public function __construct(
        public string $rootPath,
        public string $publicPath,
        public string $version,
        public string $release,
        public int $branch,
    ) {
    }

    public function componentsJsonPath(): string
    {
        return $this->rootPath . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'components.json';
    }
}
