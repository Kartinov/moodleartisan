<?php

declare(strict_types=1);

namespace MoodleArtisan\Generator;

use MoodleArtisan\Support\PluginType;

/**
 * Tier 3 fallback generator covering all remaining Moodle plugin types
 * and every discovered subplugin type.
 */
final class GenericPluginGenerator extends AbstractPluginGenerator
{
    public function supports(PluginType $type): bool
    {
        return true;
    }

    public function generate(PluginSpec $spec): GenerationResult
    {
        $baseTokens = $this->buildTokens($spec);
        $flags = $this->buildFlags($spec);

        $extraAgents = $this->renderer->renderFile('generic/agents_section.md.stub', $baseTokens, $flags);
        $tokens = $this->buildTokens($spec, [
            'EXTRA_AGENTS_SECTION' => "\n" . trim($extraAgents) . "\n",
        ]);

        $files = [
            ...$this->commonFiles($spec, $tokens, $flags),
            ...$this->layeredCoreFiles($spec, $tokens, $flags),
            ...$this->langFiles($spec, 'generic/lang/en/component.php.stub', $tokens, $flags),
        ];

        $warnings = [
            sprintf(
                'Generated using Tier 3 generic skeleton for "%s". Review AGENTS.md for the core Moodle interface/base class (%s).',
                $spec->type->name,
                $baseTokens['HINT_CONTRACT']
            ),
        ];

        $urls = $this->apiUrls($spec);

        return new GenerationResult($spec, $files, $warnings, $urls);
    }
}