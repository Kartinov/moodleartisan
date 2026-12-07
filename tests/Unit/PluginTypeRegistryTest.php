<?php

declare(strict_types=1);

namespace MoodleArtisan\Tests\Unit;

use MoodleArtisan\Support\MoodleRootDetector;
use MoodleArtisan\Support\PluginTypeRegistry;
use PHPUnit\Framework\TestCase;

final class PluginTypeRegistryTest extends TestCase
{
    public function testDiscoversCoreTypesAndSubpluginsFromFixture(): void
    {
        $fixture = realpath(__DIR__ . '/../Fixtures/fake-moodle-503');
        self::assertNotFalse($fixture);

        $root = (new MoodleRootDetector())->detect($fixture);
        $registry = PluginTypeRegistry::fromMoodleRoot($root);

        self::assertFalse($registry->isUsingFallback());

        $coreOnly = $registry->all(includeSubplugins: false);
        self::assertCount(45, $coreOnly);

        $tier1 = $registry->all(includeSubplugins: false, tier: 'tier1');
        $tier1Names = array_map(static fn ($t): string => $t->name, $tier1);
        sort($tier1Names);
        self::assertSame(['block', 'local', 'mod', 'report', 'theme', 'tool'], $tier1Names);

        // Deprecated mnetservice should not be active.
        self::assertFalse($registry->has('mnetservice'));
        self::assertTrue($registry->isDeprecated('mnetservice'));

        // Fixture includes mod/assign, lib/editor/tiny, admin/tool/mfa subplugins.
        $assignSub = $registry->get('assignsubmission');
        self::assertNotNull($assignSub);
        self::assertTrue($assignSub->isSubplugin);
        self::assertSame('mod_assign', $assignSub->parentComponent);

        $tinySub = $registry->get('tiny');
        self::assertNotNull($tinySub);
        self::assertTrue($tinySub->isSubplugin);

        $mfaSub = $registry->get('factor');
        self::assertNotNull($mfaSub);
        self::assertTrue($mfaSub->isSubplugin);
    }

    public function testFallbackMapContains45ActiveCoreTypes(): void
    {
        $registry = PluginTypeRegistry::fromFallback();
        self::assertTrue($registry->isUsingFallback());
        self::assertCount(45, $registry->all(includeSubplugins: false));
        self::assertTrue($registry->has('local'));
        self::assertTrue($registry->has('block'));
        self::assertTrue($registry->has('theme'));
        self::assertTrue($registry->has('mod'));
        self::assertTrue($registry->has('tool'));
        self::assertTrue($registry->has('report'));
    }

    public function testLangFileNameAndConfigRequireDepth(): void
    {
        $registry = PluginTypeRegistry::fromFallback();

        $mod = $registry->get('mod');
        self::assertNotNull($mod);
        self::assertSame('demo.php', $mod->langFileName('demo'));
        self::assertSame('../../config.php', $mod->configRequirePath());

        $local = $registry->get('local');
        self::assertNotNull($local);
        self::assertSame('local_demo.php', $local->langFileName('demo'));
        self::assertSame('../../config.php', $local->configRequirePath());

        $tool = $registry->get('tool');
        self::assertNotNull($tool);
        self::assertSame('tool_demo.php', $tool->langFileName('demo'));
        self::assertSame('../../../config.php', $tool->configRequirePath());
    }
}
