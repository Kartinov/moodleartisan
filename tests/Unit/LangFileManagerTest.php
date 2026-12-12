<?php

declare(strict_types=1);

namespace MoodleArtisan\Tests\Unit;

use MoodleArtisan\Support\LangFileManager;
use PHPUnit\Framework\TestCase;

final class LangFileManagerTest extends TestCase
{
    public function testSortsAndMergesStringsAlphabetically(): void
    {
        $manager = new LangFileManager();
        $raw = "<?php\ndefined('MOODLE_INTERNAL') || die();\n\n\$string['zeta'] = 'Z';\n\$string['alpha'] = 'A';\n";

        self::assertFalse($manager->isAlphabeticallySorted($raw));

        $sorted = $manager->sortPhpLangContent($raw);
        self::assertTrue($manager->isAlphabeticallySorted($sorted));
        self::assertSame(['alpha', 'zeta'], $manager->extractKeys($sorted));

        $merged = $manager->mergeMissingStrings($sorted, [
            'beta' => 'B',
            'alpha' => 'SHOULD_NOT_OVERWRITE',
        ]);
        self::assertSame(['beta'], $merged['added']);
        self::assertSame(['alpha'], $merged['skipped']);
        self::assertSame(['alpha', 'beta', 'zeta'], $manager->extractKeys($merged['content']));
        self::assertStringContainsString("\$string['alpha'] = 'A';", $merged['content']);
    }

    public function testCreatesSecondaryLanguageFile(): void
    {
        $manager = new LangFileManager();
        $en = "<?php\n/**\n * English language strings for local_demo.\n */\ndefined('MOODLE_INTERNAL') || die();\n\n\$string['pluginname'] = 'Demo';\n";
        $pt = $manager->createSecondaryLangFile($en, 'pt_br');

        self::assertStringContainsString('pt_br', $pt);
        self::assertStringContainsString("\$string['pluginname'] = 'Demo';", $pt);
    }
}