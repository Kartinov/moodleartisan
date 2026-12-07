<?php

declare(strict_types=1);

namespace MoodleArtisan\Tests\Unit;

use MoodleArtisan\Generator\GeneratedFile;
use MoodleArtisan\Support\ZipExporter;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use ZipArchive;

final class ZipExporterTest extends TestCase
{
    private string $tmpDir;

    protected function setUp(): void
    {
        if (!extension_loaded('zip')) {
            self::markTestSkipped('ext-zip is not installed.');
        }
        $this->tmpDir = sys_get_temp_dir() . '/martisan-zip-' . bin2hex(random_bytes(4));
        mkdir($this->tmpDir, 0777, true);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->tmpDir)) {
            foreach (glob($this->tmpDir . '/*') ?: [] as $f) {
                if (is_file($f)) {
                    unlink($f);
                }
            }
            rmdir($this->tmpDir);
        }
    }

    public function testExportsMoodleInstallableRootFolderLayout(): void
    {
        $zipPath = $this->tmpDir . '/inventory.zip';
        $exporter = new ZipExporter();

        $out = $exporter->export($zipPath, 'inventory', [
            new GeneratedFile('version.php', "<?php\n"),
            new GeneratedFile('lang/en/local_inventory.php', "<?php\n"),
        ]);

        self::assertFileExists($out);

        $zip = new ZipArchive();
        self::assertTrue($zip->open($out) === true);
        $entries = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if ($name !== false) {
                $entries[] = $name;
            }
        }
        $zip->close();

        sort($entries);
        self::assertSame([
            'inventory/lang/en/local_inventory.php',
            'inventory/version.php',
        ], $entries);

        // Refuses overwrite without force.
        $this->expectException(RuntimeException::class);
        $exporter->export($zipPath, 'inventory', [new GeneratedFile('version.php', "<?php\n")]);
    }
}
