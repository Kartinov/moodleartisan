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

        if (!in_array($spec->profile, ['layered', 'minimal'], true)) {
            throw new InvalidArgumentException(sprintf(
                'Unsupported profile "%s". Allowed profiles: layered, minimal.',
                $spec->profile
            ));
        }

        if (!in_array($spec->transport, ['rest', 'ajax', 'both', 'none'], true)) {
            throw new InvalidArgumentException(sprintf(
                'Unsupported transport "%s". Allowed transports: rest, ajax, both, none.',
                $spec->transport
            ));
        }

        if (!in_array($spec->presenterStyle, ['templatable', 'plain'], true)) {
            throw new InvalidArgumentException(sprintf(
                'Unsupported presenter style "%s". Allowed values: templatable, plain.',
                $spec->presenterStyle
            ));
        }

        if ($spec->type->name === 'mod') {
            foreach ($spec->modFeatures as $feature) {
                if (!in_array($feature, PluginSpec::ALL_MOD_FEATURES, true)) {
                    throw new InvalidArgumentException(sprintf(
                        'Unknown mod feature "%s". Allowed features: %s.',
                        $feature,
                        implode(', ', PluginSpec::ALL_MOD_FEATURES)
                    ));
                }
            }
        }

        $warnings = [...$validation->warnings];
        $target = $spec->resolvedTarget();
        if ($spec->hasApi() && !$target->supportsRestRouter() && in_array($spec->transport, ['rest', 'both'], true)) {
            $warnings[] = sprintf(
                'Moodle %s does not include the REST v2 router; automatically switched API transport to Moodle External API (core/ajax).',
                $target->moodleVersion
            );
        }

        $generator = $this->resolver->resolve($spec->type);
        $result = $generator->generate($spec);

        return new GenerationResult(
            spec: $result->spec,
            files: $result->files,
            warnings: [...$warnings, ...$result->warnings],
            urls: $result->urls,
        );
    }
}