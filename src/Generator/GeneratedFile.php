<?php

declare(strict_types=1);

namespace MoodleArtisan\Generator;

/**
 * A single rendered file destined for disk or ZIP export.
 */
final readonly class GeneratedFile
{
    public function __construct(
        public string $relativePath,
        public string $content,
    ) {
    }
}
