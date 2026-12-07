<?php

declare(strict_types=1);

namespace MoodleArtisan\Generator;

use MoodleArtisan\Support\PluginType;

/**
 * Generates Tier 1 admin tool plugins (public/admin/tool/<name>/).
 */
final class ToolPluginGenerator extends AbstractPluginGenerator
{
    public function supports(PluginType $type): bool
    {
        return !$type->isSubplugin && $type->name === 'tool';
    }

    public function generate(PluginSpec $spec): GenerationResult
    {
        $tokens = $this->buildTokens($spec);
        $flags = $this->buildFlags($spec);

        $files = [
            ...$this->commonFiles($spec, $tokens, $flags),
            ...$this->layeredCoreFiles($spec, $tokens, $flags),
            $this->file('settings.php', 'tool/settings.php.stub', $tokens, $flags),
            $this->file('index.php', 'tool/index.php.stub', $tokens, $flags),
            $this->file('styles.css', 'tool/styles.css.stub', $tokens, $flags),
            $this->file('db/access.php', 'tool/db/access.php.stub', $tokens, $flags),
            $this->file('classes/output/main_page.php', 'tool/classes/output/main_page.php.stub', $tokens, $flags),
            $this->file('templates/main_page.mustache', 'tool/templates/main_page.mustache.stub', $tokens, $flags),
            $this->file('lang/en/' . $spec->type->langFileName($spec->name), 'tool/lang/en/component.php.stub', $tokens, $flags),
        ];

        $urls = [sprintf('/admin/tool/%s/ (Site administration → General → %s)', $spec->name, $spec->title)];
        if ($spec->hasApi()) {
            $urls[] = sprintf('/api/rest/v2/%s/summary (or /r.php/api/rest/v2/%s/summary)', $spec->component(), $spec->component());
        }

        return new GenerationResult($spec, $files, [], $urls);
    }
}
