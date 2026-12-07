<?php

declare(strict_types=1);

namespace MoodleArtisan\Generator;

use MoodleArtisan\Support\PluginType;

/**
 * Generates Tier 1 Boost child theme plugins (public/theme/<name>/).
 * Boost is the sole core parent theme in Moodle 5.3+ LTS.
 */
final class ThemePluginGenerator extends AbstractPluginGenerator
{
    public function supports(PluginType $type): bool
    {
        return !$type->isSubplugin && $type->name === 'theme';
    }

    public function generate(PluginSpec $spec): GenerationResult
    {
        $extraAgents = <<<'MD'

## 5. Theme-Specific Notes (Boost Child Theme)

- **Parent theme:** `boost` (sole core theme in Moodle 5.3+; Classic has been removed).
- **SCSS entrypoints:**
  - `scss/pre.scss` — Bootstrap / Boost SCSS variable overrides loaded *before* Boost core SCSS.
  - `scss/post.scss` — Custom scoped style rules loaded *after* Boost core SCSS.
- **Compile & verify CSS via CLI:**
  ```bash
  php admin/cli/build_theme_css.php --themes={{NAME}}
  ```
MD;

        $tokens = $this->buildTokens($spec, [
            'EXTRA_AGENTS_SECTION' => str_replace('{{NAME}}', $spec->name, $extraAgents),
        ]);
        $flags = $this->buildFlags($spec);

        $files = [
            ...$this->commonFiles($spec, $tokens, $flags),
            $this->file('config.php', 'theme/config.php.stub', $tokens, $flags),
            $this->file('lib.php', 'theme/lib.php.stub', $tokens, $flags),
            $this->file('scss/pre.scss', 'theme/scss/pre.scss.stub', $tokens, $flags),
            $this->file('scss/post.scss', 'theme/scss/post.scss.stub', $tokens, $flags),
            $this->file('lang/en/' . $spec->type->langFileName($spec->name), 'theme/lang/en/component.php.stub', $tokens, $flags),
        ];

        $urls = ['/theme/index.php (select theme in Theme selector)'];

        return new GenerationResult($spec, $files, [], $urls);
    }
}
