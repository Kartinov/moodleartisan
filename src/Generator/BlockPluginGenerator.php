<?php

declare(strict_types=1);

namespace MoodleArtisan\Generator;

use MoodleArtisan\Support\PluginType;

/**
 * Generates Tier 1 block plugins (public/blocks/<name>/ or blocks/<name>/).
 */
final class BlockPluginGenerator extends AbstractPluginGenerator
{
    public function supports(PluginType $type): bool
    {
        return !$type->isSubplugin && $type->name === 'block';
    }

    public function generate(PluginSpec $spec): GenerationResult
    {
        $tokens = $this->buildTokens($spec);
        $flags = $this->buildFlags($spec);

        $files = [
            ...$this->commonFiles($spec, $tokens, $flags),
            ...$this->layeredCoreFiles($spec, $tokens, $flags),
            $this->file('block_' . $spec->name . '.php', 'block/block_name.php.stub', $tokens, $flags),
            $this->file('styles.css', 'block/styles.css.stub', $tokens, $flags),
            $this->file('db/access.php', 'block/db/access.php.stub', $tokens, $flags),
            $this->file('templates/widget.mustache', 'block/templates/widget.mustache.stub', $tokens, $flags),
            ...$this->langFiles($spec, 'block/lang/en/component.php.stub', $tokens, $flags),
        ];

        if (!$spec->isMinimal()) {
            $files[] = $this->file('classes/output/widget.php', 'block/classes/output/widget.php.stub', $tokens, $flags);
        }

        $urls = [
            '/my/ (add the block via Edit mode -> Add a block)',
            ...$this->apiUrls($spec),
        ];

        return new GenerationResult($spec, $files, [], $urls);
    }
}