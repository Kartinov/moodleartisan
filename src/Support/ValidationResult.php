<?php

declare(strict_types=1);

namespace MoodleArtisan\Support;

/**
 * Outcome of plugin name validation.
 */
final readonly class ValidationResult
{
    /**
     * @param list<string> $errors
     * @param list<string> $warnings
     */
    public function __construct(
        public bool $valid,
        public array $errors = [],
        public array $warnings = [],
    ) {
    }

    /**
     * @param list<string> $warnings
     */
    public static function ok(array $warnings = []): self
    {
        return new self(true, [], $warnings);
    }

    /**
     * @param list<string> $errors
     * @param list<string> $warnings
     */
    public static function fail(array $errors, array $warnings = []): self
    {
        return new self(false, $errors, $warnings);
    }
}
