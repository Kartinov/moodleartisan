<?php

declare(strict_types=1);

namespace MoodleArtisan\Generator;

use InvalidArgumentException;
use MoodleArtisan\Support\NameValidator;
use MoodleArtisan\Support\PluginTypeRegistry;

/**
 * Pure in-memory plugin scaffolding orchestrator.
 */
final class ScaffoldService
{
    public function __construct(
        private readonly NameValidator $validator,
        private readonly PluginGeneratorResolver $resolver,
    ) {
    }

    public function scaffold(PluginSpec $spec, PluginTypeRegistry $registry): GenerationResult
    {
        if ($registry->isDeprecated($spec->type->name)) {
            throw new InvalidArgumentException(sprintf(
                'Plugin type "%s" is deprecated in Moodle 5.3 and cannot be generated.',
                $spec->type->name
            ));
        }

        $validation = $this->validator->validate(
            $spec->type->name,
            $spec->name,
            $registry->subsystems()
        );

        if (!$validation->valid) {
            throw new InvalidArgumentException(implode(' ', $validation->errors));
        }

        if (!in_array($spec->mode, $spec->type->supportedModes, true)) {
            throw new InvalidArgumentException(sprintf(
                'Mode "%s" is not supported for plugin type "%s". Allowed modes: %s.',
                $spec->mode,
                $spec->type->name,
                implode(', ', $spec->type->supportedModes)
            ));
        }

        $generator = $this->resolver->resolve($spec->type);
        $result = $generator->generate($spec);

        return new GenerationResult(
            spec: $result->spec,
            files: $result->files,
            warnings: [...$validation->warnings, ...$result->warnings],
            urls: $result->urls,
        );
    }
}
