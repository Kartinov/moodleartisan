<?php

declare(strict_types=1);

namespace MoodleArtisan\Tests\Unit;

use MoodleArtisan\Support\MoodleRootDetector;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MoodleRootDetectorTest extends TestCase
{
    private string $fixtureRoot;

    protected function setUp(): void
    {
        $resolved = realpath(__DIR__ . '/../Fixtures/fake-moodle-503');
        self::assertNotFalse($resolved);
        $this->fixtureRoot = $resolved;
    }

    public function testDetectExplicitRoot(): void
    {
        $detector = new MoodleRootDetector();
        $root = $detector->detect($this->fixtureRoot);

        self::assertSame($this->fixtureRoot, $root->rootPath);
        self::assertSame($this->fixtureRoot . DIRECTORY_SEPARATOR . 'public', $root->publicPath);
        self::assertGreaterThanOrEqual(503, $root->branch);
        self::assertFileExists($root->componentsJsonPath());
    }

    public function testDetectWalksUpwardFromNestedCwd(): void
    {
        $originalCwd = getcwd();
        self::assertNotFalse($originalCwd);
        $nested = $this->fixtureRoot . '/public/mod/assign/db';

        chdir($nested);
        try {
            $detector = new MoodleRootDetector();
            $root = $detector->detect();
            self::assertSame($this->fixtureRoot, $root->rootPath);
        } finally {
            chdir($originalCwd);
        }
    }

    public function testTryDetectReturnsNullOutsideMoodleCwd(): void
    {
        $originalCwd = getcwd();
        self::assertNotFalse($originalCwd);
        $tmpDir = sys_get_temp_dir() . '/martisan-not-moodle-' . bin2hex(random_bytes(4));
        mkdir($tmpDir, 0777, true);

        chdir($tmpDir);
        try {
            $detector = new MoodleRootDetector();
            self::assertNull($detector->tryDetect());
        } finally {
            chdir($originalCwd);
            rmdir($tmpDir);
        }
    }

    public function testDetectThrowsOnInvalidExplicitRoot(): void
    {
        $tmpDir = sys_get_temp_dir() . '/martisan-not-moodle-' . bin2hex(random_bytes(4));
        mkdir($tmpDir, 0777, true);
        try {
            $detector = new MoodleRootDetector();
            $this->expectException(RuntimeException::class);
            $detector->detect($tmpDir);
        } finally {
            rmdir($tmpDir);
        }
    }
}
