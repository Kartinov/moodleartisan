<?php

declare(strict_types=1);

namespace MoodleArtisan\Generator;

use MoodleArtisan\Support\PluginType;

/**
 * Contract for Moodle 5.3 plugin generators.
 */
interface PluginGeneratorInterface
{
    public function supports(PluginType $type): bool;

    public function generate(PluginSpec $spec): GenerationResult;
}
