<?php

declare(strict_types=1);

namespace MoodleArtisan\Generator;

use MoodleArtisan\Support\PluginType;

/**
 * Generates Tier 1 activity module plugins (public/mod/<name>/).
 */
final class ModPluginGenerator extends AbstractPluginGenerator
{
    public function supports(PluginType $type): bool
    {
        return !$type->isSubplugin && $type->name === 'mod';
    }

    public function generate(PluginSpec $spec): GenerationResult
    {
        $extraAgents = <<<'MD'

## 5. Activity Module (`mod`) Specific Notes

- **Language file:** Activity modules omit the `mod_` prefix (`lang/en/{{NAME}}.php`).
- **Thin `lib.php`:** Keep procedural callbacks (`{{NAME}}_add_instance`, `{{NAME}}_update_instance`, `{{NAME}}_delete_instance`) thin — delegate persistence logic to `classes/service/instance_service.php`.
- **Backup/Restore:** `FEATURE_BACKUP_MOODLE2` is intentionally set to `false` until `backup/moodle2/` classes are added.
- **Database table:** Main XMLDB table is `{{NAME}}` in `db/install.xml`. Bump `$plugin->version` and add `db/upgrade.php` steps for schema changes.
MD;

        $tokens = $this->buildTokens($spec, [
            'EXTRA_AGENTS_SECTION' => str_replace('{{NAME}}', $spec->name, $extraAgents),
        ]);
        $flags = $this->buildFlags($spec);

        $files = [
            ...$this->commonFiles($spec, $tokens, $flags),
            ...$this->layeredCoreFiles($spec, $tokens, $flags),
            $this->file('db/install.xml', 'mod/db/install.xml.stub', $tokens, $flags),
            $this->file('db/access.php', 'mod/db/access.php.stub', $tokens, $flags),
            $this->file('lib.php', 'mod/lib.php.stub', $tokens, $flags),
            $this->file('mod_form.php', 'mod/mod_form.php.stub', $tokens, $flags),
            $this->file('view.php', 'mod/view.php.stub', $tokens, $flags),
            $this->file('index.php', 'mod/index.php.stub', $tokens, $flags),
            $this->file('styles.css', 'mod/styles.css.stub', $tokens, $flags),
            $this->file('pix/monologo.svg', 'mod/pix/monologo.svg.stub', $tokens, $flags),
            $this->file('classes/dto/instance_dto.php', 'mod/classes/dto/instance_dto.php.stub', $tokens, $flags),
            $this->file('classes/service/instance_service.php', 'mod/classes/service/instance_service.php.stub', $tokens, $flags),
            $this->file('classes/output/view_page.php', 'mod/classes/output/view_page.php.stub', $tokens, $flags),
            $this->file('templates/view_page.mustache', 'mod/templates/view_page.mustache.stub', $tokens, $flags),
            $this->file('lang/en/' . $spec->type->langFileName($spec->name), 'mod/lang/en/name.php.stub', $tokens, $flags),
        ];

        $urls = [sprintf('/course/ (add "%s" via Activity chooser)', $spec->title)];
        if ($spec->hasApi()) {
            $urls[] = sprintf('/api/rest/v2/%s/summary (or /r.php/api/rest/v2/%s/summary)', $spec->component(), $spec->component());
        }

        return new GenerationResult($spec, $files, [], $urls);
    }
}
