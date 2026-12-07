<?php

declare(strict_types=1);

namespace MoodleArtisan\Generator;

use MoodleArtisan\Support\PluginType;

/**
 * Generates Tier 1 course/site report plugins (public/report/<name>/).
 */
final class ReportPluginGenerator extends AbstractPluginGenerator
{
    public function supports(PluginType $type): bool
    {
        return !$type->isSubplugin && $type->name === 'report';
    }

    public function generate(PluginSpec $spec): GenerationResult
    {
        $tokens = $this->buildTokens($spec);
        $flags = $this->buildFlags($spec);

        $files = [
            ...$this->commonFiles($spec, $tokens, $flags),
            ...$this->layeredCoreFiles($spec, $tokens, $flags),
            $this->file('index.php', 'report/index.php.stub', $tokens, $flags),
            $this->file('lib.php', 'report/lib.php.stub', $tokens, $flags),
            $this->file('styles.css', 'report/styles.css.stub', $tokens, $flags),
            $this->file('db/access.php', 'report/db/access.php.stub', $tokens, $flags),
            $this->file('classes/output/report_page.php', 'report/classes/output/report_page.php.stub', $tokens, $flags),
            $this->file('templates/report_page.mustache', 'report/templates/report_page.mustache.stub', $tokens, $flags),
            $this->file('lang/en/' . $spec->type->langFileName($spec->name), 'report/lang/en/component.php.stub', $tokens, $flags),
        ];

        $urls = [sprintf('/report/%s/index.php?id=<courseid> (also in Course → Reports)', $spec->name)];
        if ($spec->hasApi()) {
            $urls[] = sprintf('/api/rest/v2/%s/summary (or /r.php/api/rest/v2/%s/summary)', $spec->component(), $spec->component());
        }

        return new GenerationResult($spec, $files, [], $urls);
    }
}
