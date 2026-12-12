<?php

declare(strict_types=1);

namespace MoodleArtisan\Tests\Integration;

use MoodleArtisan\Console\Application;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use ZipArchive;

final class MakePluginCommandTest extends TestCase
{
    private string $tmpDir;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/martisan-cmd-' . bin2hex(random_bytes(4));
        mkdir($this->tmpDir, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->tmpDir);
    }

    public function testStandaloneOutputModeAndOverwriteProtection(): void
    {
        $app = new Application();
        $tester = new CommandTester($app->find('make:plugin'));
        $outDir = $this->tmpDir . '/inventory';

        $code = $tester->execute([
            '--type' => 'local',
            '--name' => 'inventory',
            '--title' => 'Inventory Manager',
            '--mode' => 'hybrid',
            '--nav' => true,
            '--author' => 'Dimche Kartinov <dimchekartinov@gmail.com>',
            '--vendor' => 'kartinov',
            '--output' => $outDir,
        ], ['interactive' => false]);

        self::assertSame(Command::SUCCESS, $code, $tester->getDisplay());
        self::assertFileExists($outDir . '/version.php');
        self::assertFileExists($outDir . '/AGENTS.md');
        self::assertFileExists($outDir . '/db/hooks.php');
        self::assertFileExists($outDir . '/classes/route/api/example_api.php');
        self::assertFileExists($outDir . '/classes/privacy/provider.php');
        self::assertFileExists($outDir . '/tests/service/example_service_test.php');

        // Without --force, fails cleanly.
        $failCode = $tester->execute([
            '--type' => 'local',
            '--name' => 'inventory',
            '--output' => $outDir,
        ], ['interactive' => false]);
        self::assertSame(Command::FAILURE, $failCode);
    }

    public function testDryRunWritesNothing(): void
    {
        $app = new Application();
        $tester = new CommandTester($app->find('make:plugin'));
        $outDir = $this->tmpDir . '/dryrun';

        $code = $tester->execute([
            '--type' => 'block',
            '--name' => 'stats',
            '--mode' => 'ssr',
            '--output' => $outDir,
            '--dry-run' => true,
        ], ['interactive' => false]);

        self::assertSame(Command::SUCCESS, $code, $tester->getDisplay());
        self::assertDirectoryDoesNotExist($outDir);
    }

    public function testZipExport(): void
    {
        if (!extension_loaded('zip')) {
            self::markTestSkipped('ext-zip is not installed.');
        }

        $app = new Application();
        $tester = new CommandTester($app->find('make:plugin'));
        $zipFile = $this->tmpDir . '/campus.zip';

        $code = $tester->execute([
            '--type' => 'theme',
            '--name' => 'campus',
            '--title' => 'Campus Theme',
            '--zip' => $zipFile,
        ], ['interactive' => false]);

        self::assertSame(Command::SUCCESS, $code, $tester->getDisplay());
        self::assertFileExists($zipFile);

        $zip = new ZipArchive();
        self::assertTrue($zip->open($zipFile) === true);
        self::assertNotFalse($zip->locateName('campus/version.php'));
        self::assertNotFalse($zip->locateName('campus/config.php'));
        self::assertNotFalse($zip->locateName('campus/scss/pre.scss'));
        self::assertNotFalse($zip->locateName('campus/scss/post.scss'));
        $zip->close();
    }

    public function testRejectsInvalidModNameWithUnderscore(): void
    {
        $app = new Application();
        $tester = new CommandTester($app->find('make:plugin'));

        $code = $tester->execute([
            '--type' => 'mod',
            '--name' => 'bad_name',
            '--output' => $this->tmpDir . '/bad',
        ], ['interactive' => false]);

        self::assertSame(Command::FAILURE, $code);
    }


    public function testInteractiveWizardShowsSixMainTypesWithoutOtherAndDescriptions(): void
    {
        $app = new Application();
        $tester = new CommandTester($app->find('make:plugin'));
        $outDir = $this->tmpDir . '/interactive_local';

        // Inputs: [0] local, name: interactive_local, [2] hybrid, confirm primary nav: yes
        $tester->setInputs(['0', 'interactive_local', '0', '2', 'yes', '']);
        $code = $tester->execute([
            '--output' => $outDir,
        ], ['interactive' => true]);

        $display = $tester->getDisplay();
        self::assertSame(Command::SUCCESS, $code, $display);
        self::assertStringContainsString('[0] local', $display);
        self::assertStringContainsString('[5] report', $display);
        self::assertStringNotContainsString('[6]', $display);
        self::assertStringNotContainsString('other (enter any plugin', strtolower($display));
        self::assertStringContainsString('Server-rendered pages only', $display);
        self::assertStringContainsString('REST v2 JSON API', $display);
        self::assertStringContainsString('top menu bar', $display);
        self::assertFileExists($outDir . '/version.php');
        self::assertFileExists($outDir . '/db/hooks.php');
        self::assertFileExists($outDir . '/classes/route/api/example_api.php');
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
