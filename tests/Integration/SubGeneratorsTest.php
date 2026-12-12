<?php

declare(strict_types=1);

namespace MoodleArtisan\Tests\Integration;

use MoodleArtisan\Console\Application;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class SubGeneratorsTest extends TestCase
{
    private string $tmpDir;
    private string $pluginDir;
    private Application $app;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/martisan-sub-' . bin2hex(random_bytes(4));
        $this->pluginDir = $this->tmpDir . '/inventory';
        mkdir($this->tmpDir, 0777, true);

        $this->app = new Application();
        $tester = new CommandTester($this->app->find('make:plugin'));
        $code = $tester->execute([
            '--type' => 'local',
            '--name' => 'inventory',
            '--title' => 'Inventory',
            '--mode' => 'hybrid',
            '--nav' => true,
            '--output' => $this->pluginDir,
        ], ['interactive' => false]);
        self::assertSame(Command::SUCCESS, $code, $tester->getDisplay());
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->tmpDir);
    }

    public function testAllSubGeneratorsAndHookPreservation(): void
    {
        // make:service (suffix stripping: order_service -> order_service.php + test)
        $svc = new CommandTester($this->app->find('make:service'));
        self::assertSame(Command::SUCCESS, $svc->execute([
            'component' => 'local_inventory',
            'name' => 'order_service',
            '--path' => $this->pluginDir,
        ]));
        self::assertFileExists($this->pluginDir . '/classes/service/order_service.php');
        self::assertFileExists($this->pluginDir . '/tests/service/order_service_test.php');
        $this->assertPhpValid($this->pluginDir . '/classes/service/order_service.php');
        $this->assertPhpValid($this->pluginDir . '/tests/service/order_service_test.php');

        // Overwrite protection without --force
        self::assertSame(Command::FAILURE, $svc->execute([
            'component' => 'local_inventory',
            'name' => 'order',
            '--path' => $this->pluginDir,
        ]));

        // make:dto
        $dto = new CommandTester($this->app->find('make:dto'));
        self::assertSame(Command::SUCCESS, $dto->execute([
            'component' => 'local_inventory',
            'name' => 'order',
            '--path' => $this->pluginDir,
        ]));
        self::assertFileExists($this->pluginDir . '/classes/dto/order_dto.php');
        $this->assertPhpValid($this->pluginDir . '/classes/dto/order_dto.php');

        // make:scope
        $scope = new CommandTester($this->app->find('make:scope'));
        self::assertSame(Command::SUCCESS, $scope->execute([
            'component' => 'local_inventory',
            'name' => 'read_orders',
            '--path' => $this->pluginDir,
        ]));
        self::assertFileExists($this->pluginDir . '/classes/route/scope/read_orders.php');
        $this->assertPhpValid($this->pluginDir . '/classes/route/scope/read_orders.php');

        // make:route (scoped + capability)
        $route = new CommandTester($this->app->find('make:route'));
        self::assertSame(Command::SUCCESS, $route->execute([
            'component' => 'local_inventory',
            'name' => 'orders',
            '--method' => 'POST',
            '--route-path' => '/orders',
            '--scoped' => 'read_orders',
            '--capability' => 'local/inventory:view',
            '--path' => $this->pluginDir,
        ]));
        self::assertFileExists($this->pluginDir . '/classes/route/api/orders_api.php');
        $this->assertPhpValid($this->pluginDir . '/classes/route/api/orders_api.php');
        $routeCode = (string) file_get_contents($this->pluginDir . '/classes/route/api/orders_api.php');
        self::assertStringContainsString('read_orders', $routeCode);
        self::assertStringContainsString('local/inventory:view', $routeCode);

        // make:presenter
        $presenter = new CommandTester($this->app->find('make:presenter'));
        self::assertSame(Command::SUCCESS, $presenter->execute([
            'component' => 'local_inventory',
            'name' => 'order_list',
            '--path' => $this->pluginDir,
        ]));
        self::assertFileExists($this->pluginDir . '/classes/output/order_list_page.php');
        self::assertFileExists($this->pluginDir . '/templates/order_list_page.mustache');
        $this->assertPhpValid($this->pluginDir . '/classes/output/order_list_page.php');

        // make:hook must NOT overwrite existing db/hooks.php
        $originalHooks = (string) file_get_contents($this->pluginDir . '/db/hooks.php');
        $hook = new CommandTester($this->app->find('make:hook'));
        self::assertSame(Command::SUCCESS, $hook->execute([
            'component' => 'local_inventory',
            'name' => 'course_updated',
            '--path' => $this->pluginDir,
        ]));
        $updatedHooks = (string) file_get_contents($this->pluginDir . '/db/hooks.php');
        self::assertStringContainsString('extend_primary_navigation', $updatedHooks);
        self::assertStringContainsString('course_updated_listener', $updatedHooks);
        $this->assertPhpValid($this->pluginDir . '/db/hooks.php');

        // make:test (unit + route)
        $test = new CommandTester($this->app->find('make:test'));
        self::assertSame(Command::SUCCESS, $test->execute([
            'component' => 'local_inventory',
            'name' => 'calculator',
            '--path' => $this->pluginDir,
        ]));
        self::assertFileExists($this->pluginDir . '/tests/calculator_test.php');
        $this->assertPhpValid($this->pluginDir . '/tests/calculator_test.php');

        self::assertSame(Command::SUCCESS, $test->execute([
            'component' => 'local_inventory',
            'name' => 'orders_api',
            '--route' => true,
            '--path' => $this->pluginDir,
        ]));
        self::assertFileExists($this->pluginDir . '/tests/route/orders_api_test.php');
        $this->assertPhpValid($this->pluginDir . '/tests/route/orders_api_test.php');
    }

    public function testRejectsCoreSubsystemTarget(): void
    {
        $svc = new CommandTester($this->app->find('make:service'));
        $code = $svc->execute([
            'component' => 'core_user',
            'name' => 'helper',
            '--path' => $this->pluginDir,
        ]);
        self::assertSame(Command::FAILURE, $code);
    }

    private function assertPhpValid(string $file): void
    {
        $output = [];
        $exit = 0;
        exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file) . ' 2>&1', $output, $exit);
        self::assertSame(0, $exit, implode("\n", $output));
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
