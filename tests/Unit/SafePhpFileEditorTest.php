<?php

declare(strict_types=1);

namespace MoodleArtisan\Tests\Unit;

use MoodleArtisan\Support\SafePhpFileEditor;
use PHPUnit\Framework\TestCase;

final class SafePhpFileEditorTest extends TestCase
{
    public function testAppendArrayEntryAndSkipDuplicate(): void
    {
        $editor = new SafePhpFileEditor();
        $src = "<?php\n\$capabilities = [\n    'local/demo:view' => [\n        'captype' => 'read',\n    ],\n];\n";

        $entry = "    'local/demo:manage' => [\n        'captype' => 'write',\n    ],";
        $first = $editor->appendArrayEntry($src, '$capabilities', "'local/demo:manage'", $entry);
        self::assertTrue($first['modified']);
        self::assertStringContainsString("'local/demo:manage'", $first['content']);

        $second = $editor->appendArrayEntry($first['content'], '$capabilities', "'local/demo:manage'", $entry);
        self::assertFalse($second['modified']);
    }

    public function testAppendUpgradeStepAndSkipDuplicate(): void
    {
        $editor = new SafePhpFileEditor();
        $src = "<?php\nfunction xmldb_local_demo_upgrade(int \$oldversion): bool {\n    return true;\n}\n";
        $step = "    if (\$oldversion < 2026121201) {\n        upgrade_plugin_savepoint(true, 2026121201, 'local', 'demo');\n    }";

        $first = $editor->appendUpgradeStep($src, '2026121201', $step);
        self::assertTrue($first['modified']);
        self::assertStringContainsString('$oldversion < 2026121201', $first['content']);

        $second = $editor->appendUpgradeStep($first['content'], '2026121201', $step);
        self::assertFalse($second['modified']);
    }
}