<?php

declare(strict_types=1);

namespace MoodleArtisan\Generator;

/**
 * In-memory output produced by ScaffoldService.
 */
final readonly class GenerationResult
{
    /**
     * @param list<GeneratedFile> $files
     * @param list<string> $warnings
     * @param list<string> $urls
     */
    public function __construct(
        public PluginSpec $spec,
        public array $files,
        public array $warnings = [],
        public array $urls = [],
    ) {
    }
}
