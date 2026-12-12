<?php

declare(strict_types=1);

namespace MoodleArtisan\Generator;

use MoodleArtisan\Support\PluginType;

/**
 * Generates Tier 1 activity module plugins (public/mod/<name>/ or mod/<name>/).
 */
final class ModPluginGenerator extends AbstractPluginGenerator
{
    public function supports(PluginType $type): bool
    {
        return !$type->isSubplugin && $type->name === 'mod';
    }

    public function generate(PluginSpec $spec): GenerationResult
    {
        $backupNote = $spec->hasModFeature('backup')
            ? '`FEATURE_BACKUP_MOODLE2` is enabled with working `backup/moodle2/` task and structure steps.'
            : '`FEATURE_BACKUP_MOODLE2` is disabled; run `moodleartisan make:backup mod_{{NAME}}` when ready to add backup/restore support.';

        $extraAgents = <<<MD

## Activity Module (`mod`) Specific Notes

- **Language file:** Activity modules omit the `mod_` prefix (`lang/en/{{NAME}}.php`).
- **Contextual security:** Every web entrypoint, REST v2 route (`path_coursemodule`), and External API method validates `require_login(\$course, true, \$cm)` and `require_capability('mod/{{NAME}}:view', \context_module::instance(\$cm->id))`.
- **Backup/Restore:** {$backupNote}
- **Database schema:** Main XMLDB table is `{{NAME}}` in `db/install.xml`. Bump `\$plugin->version` and add upgrade steps in `db/upgrade.php` using `upgrade_mod_savepoint()`.
MD;

        $tokens = $this->buildTokens($spec, [
            'EXTRA_AGENTS_SECTION' => str_replace('{{NAME}}', $spec->name, $extraAgents),
        ]);
        $flags = $this->buildFlags($spec);

        $files = [
            ...$this->commonFiles($spec, $tokens, $flags),
            ...$this->layeredCoreFiles($spec, $tokens, $flags, 'mod/classes/route/api/example_api.php.stub'),
            $this->file('db/install.xml', 'mod/db/install.xml.stub', $tokens, $flags),
            $this->file('db/upgrade.php', 'mod/db/upgrade.php.stub', $tokens, $flags),
            $this->file('db/access.php', 'mod/db/access.php.stub', $tokens, $flags),
            $this->file('lib.php', 'mod/lib.php.stub', $tokens, $flags),
            $this->file('mod_form.php', 'mod/mod_form.php.stub', $tokens, $flags),
            $this->file('view.php', 'mod/view.php.stub', $tokens, $flags),
            $this->file('index.php', 'mod/index.php.stub', $tokens, $flags),
            $this->file('styles.css', 'mod/styles.css.stub', $tokens, $flags),
            $this->file('pix/monologo.svg', 'mod/pix/monologo.svg.stub', $tokens, $flags),
            $this->file('templates/view_page.mustache', 'mod/templates/view_page.mustache.stub', $tokens, $flags),
            $this->file('templates/index_page.mustache', 'mod/templates/index_page.mustache.stub', $tokens, $flags),
            ...$this->langFiles($spec, 'mod/lang/en/name.php.stub', $tokens, $flags),
        ];

        if (!$spec->isMinimal()) {
            $files[] = $this->file('classes/dto/instance_dto.php', 'mod/classes/dto/instance_dto.php.stub', $tokens, $flags);
            $files[] = $this->file('classes/service/instance_service.php', 'mod/classes/service/instance_service.php.stub', $tokens, $flags);
            $files[] = $this->file('classes/output/view_page.php', 'mod/classes/output/view_page.php.stub', $tokens, $flags);
            $files[] = $this->file('classes/output/index_page.php', 'mod/classes/output/index_page.php.stub', $tokens, $flags);
        }

        if ($spec->hasModFeature('events')) {
            $files[] = $this->file('classes/event/course_module_viewed.php', 'mod/classes/event/course_module_viewed.php.stub', $tokens, $flags);
        }

        if ($spec->hasModFeature('backup')) {
            $files[] = $this->file(
                'backup/moodle2/backup_' . $spec->name . '_activity_task.class.php',
                'mod/backup/moodle2/backup_activity_task.class.php.stub',
                $tokens,
                $flags
            );
            $files[] = $this->file(
                'backup/moodle2/backup_' . $spec->name . '_stepslib.php',
                'mod/backup/moodle2/backup_stepslib.php.stub',
                $tokens,
                $flags
            );
            $files[] = $this->file(
                'backup/moodle2/restore_' . $spec->name . '_activity_task.class.php',
                'mod/backup/moodle2/restore_activity_task.class.php.stub',
                $tokens,
                $flags
            );
            $files[] = $this->file(
                'backup/moodle2/restore_' . $spec->name . '_stepslib.php',
                'mod/backup/moodle2/restore_stepslib.php.stub',
                $tokens,
                $flags
            );
        }

        if ($spec->withTests && $spec->hasModFeature('generator')) {
            $files[] = $this->file('tests/generator/lib.php', 'mod/tests/generator/lib.php.stub', $tokens, $flags);
            $files[] = $this->file('tests/instance_lifecycle_test.php', 'mod/tests/instance_lifecycle_test.php.stub', $tokens, $flags);
        }

        if ($spec->withTests && $spec->hasModFeature('behat')) {
            $files[] = $this->file('tests/behat/view_activity.feature', 'mod/tests/behat/view_activity.feature.stub', $tokens, $flags);
        }

        $urls = [
            sprintf('/course/ (add "%s" via Activity chooser)', $spec->title),
            ...$this->apiUrls($spec, 'instances/{cm}/summary'),
        ];

        return new GenerationResult($spec, $files, [], $urls);
    }
}