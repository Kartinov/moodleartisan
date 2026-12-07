<?php

declare(strict_types=1);

namespace MoodleArtisan\Tests\Unit;

use MoodleArtisan\Generator\GeneratedFile;
use MoodleArtisan\Support\DiskWriter;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DiskWriterTest extends TestCase
{
    private string $tmpDir;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/martisan-disk-' . bin2hex(random_bytes(4));
        mkdir($this->tmpDir, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->tmpDir);
    }

    public function testDryRunDoesNotCreateFiles(): void
    {
        $writer = new DiskWriter();
        $target = $this->tmpDir . '/demo';
        $paths = $writer->writePlugin(
            $target,
            [new GeneratedFile('version.php', "<?php\n")],
            force: false,
            dryRun: true
        );

        self::assertCount(1, $paths);
        self::assertDirectoryDoesNotExist($target);
    }

    public function testWritesAndRefusesOverwriteWithoutForce(): void
    {
        $writer = new DiskWriter();
        $target = $this->tmpDir . '/demo';
        $files = [new GeneratedFile('sub/file.php', "<?php // v1\n")];

        $writer->writePlugin($target, $files);
        self::assertFileExists($target . '/sub/file.php');

        try {
            $writer->writePlugin($target, [new GeneratedFile('sub/file.php', "<?php // v2\n")]);
            self::fail('Expected RuntimeException on existing directory without --force.');
        } catch (RuntimeException) {
            self::assertSame("<?php // v1\n", file_get_contents($target . '/sub/file.php'));
        }

        $writer->writePlugin($target, [new GeneratedFile('sub/file.php', "<?php // v2\n")], force: true);
        self::assertSame("<?php // v2\n", file_get_contents($target . '/sub/file.php'));
    }

    public function testWriteFilesRejectsPathTraversal(): void
    {
        $writer = new DiskWriter();
        $this->expectException(RuntimeException::class);
        $writer->writeFiles($this->tmpDir, [new GeneratedFile('../escape.php', "<?php\n")]);
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = scandir($dir);
        if ($items === false) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path)) {
                $this->removeDir($path);
            } else {
                unlink($path);
            }
        }
        rmdir($dir);
    }
}
