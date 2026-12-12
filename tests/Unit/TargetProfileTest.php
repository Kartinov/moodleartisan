<?php

declare(strict_types=1);

namespace MoodleArtisan\Tests\Unit;

use InvalidArgumentException;
use MoodleArtisan\Support\TargetProfile;
use PHPUnit\Framework\TestCase;

final class TargetProfileTest extends TestCase
{
    public function testDefaultsTargetMoodle53AndPhp83(): void
    {
        $profile = TargetProfile::create();
        self::assertSame('5.3', $profile->moodleVersion);
        self::assertSame('8.3', $profile->minPhp);
        self::assertSame(2026100500, $profile->requires());
        self::assertSame('[503, 503]', $profile->supportedRangeExpression());
        self::assertTrue($profile->usesPublicWebRoot());
        self::assertTrue($profile->supportsRestRouter());
        self::assertTrue($profile->supportsReadonlyClass());
        self::assertTrue($profile->supportsTypedConstants());
        self::assertTrue($profile->usesCoversAttribute());
        self::assertFalse($profile->usesExplicitProperties());
    }

    public function testMoodle45ProfileTargetsClassicLayoutAndPhp81(): void
    {
        $profile = TargetProfile::create('4.5', '8.1', 'explicit', 'auto');
        self::assertSame(2024100700, $profile->requires());
        self::assertSame('[405, 503]', $profile->supportedRangeExpression());
        self::assertFalse($profile->usesPublicWebRoot());
        self::assertFalse($profile->supportsRestRouter());
        self::assertFalse($profile->supportsReadonlyClass());
        self::assertFalse($profile->supportsTypedConstants());
        self::assertFalse($profile->usesCoversAttribute());
        self::assertTrue($profile->usesExplicitProperties());
    }

    public function testRejectsUnsupportedMoodleVersion(): void
    {
        $this->expectException(InvalidArgumentException::class);
        TargetProfile::create('3.9');
    }
}