<?php

declare(strict_types=1);

namespace MoodleArtisan\Generator;

use MoodleArtisan\Support\PluginType;

/**
 * Generates Tier 1 local plugins (public/local/<name>/).
 */
final class LocalPluginGenerator extends AbstractPluginGenerator
{
    public function supports(PluginType $type): bool
    {
        return !$type->isSubplugin && $type->name === 'local';
    }

    public function generate(PluginSpec $spec): GenerationResult
    {
        $tokens = $this->buildTokens($spec);
        $flags = $this->buildFlags($spec);

        $files = [
            ...$this->commonFiles($spec, $tokens, $flags),
            ...$this->layeredCoreFiles($spec, $tokens, $flags),
            $this->file('index.php', 'local/index.php.stub', $tokens, $flags),
            $this->file('styles.css', 'local/styles.css.stub', $tokens, $flags),
            $this->file('db/access.php', 'local/db/access.php.stub', $tokens, $flags),
            $this->file('classes/output/main_page.php', 'local/classes/output/main_page.php.stub', $tokens, $flags),
            $this->file('templates/main_page.mustache', 'local/templates/main_page.mustache.stub', $tokens, $flags),
            $this->file('lang/en/' . $spec->type->langFileName($spec->name), 'local/lang/en/component.php.stub', $tokens, $flags),
        ];

        if ($spec->addNav) {
            $files[] = $this->file('db/hooks.php', 'local/db/hooks.php.stub', $tokens, $flags);
            $files[] = $this->file('classes/hook_listener.php', 'local/classes/hook_listener.php.stub', $tokens, $flags);
        }

        $urls = [sprintf('/local/%s/', $spec->name)];
        if ($spec->hasApi()) {
            $urls[] = sprintf('/api/rest/v2/%s/summary (or /r.php/api/rest/v2/%s/summary)', $spec->component(), $spec->component());
        }

        return new GenerationResult($spec, $files, [], $urls);
    }
}
