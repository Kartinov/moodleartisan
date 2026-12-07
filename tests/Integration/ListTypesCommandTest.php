<?php

declare(strict_types=1);

namespace MoodleArtisan\Tests\Integration;

use MoodleArtisan\Console\Application;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class ListTypesCommandTest extends TestCase
{
    public function testJsonOutputListsCoreAndSubplugins(): void
    {
        $fixture = realpath(__DIR__ . '/../Fixtures/fake-moodle-503');
        self::assertNotFalse($fixture);

        $app = new Application();
        $tester = new CommandTester($app->find('list:types'));

        $code = $tester->execute([
            '--moodle-root' => $fixture,
            '--subplugins' => true,
            '--json' => true,
        ]);

        self::assertSame(Command::SUCCESS, $code);
        /** @var array{source: string, count: int, types: list<array<string, mixed>>} $decoded */
        $decoded = json_decode($tester->getDisplay(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame($fixture, $decoded['source']);
        self::assertGreaterThan(45, $decoded['count']);
    }

    public function testTier1FilterReturnsSixMainTypes(): void
    {
        $fixture = realpath(__DIR__ . '/../Fixtures/fake-moodle-503');
        self::assertNotFalse($fixture);

        $app = new Application();
        $tester = new CommandTester($app->find('list:types'));

        $code = $tester->execute([
            '--moodle-root' => $fixture,
            '--tier' => 'tier1',
            '--json' => true,
        ]);

        self::assertSame(Command::SUCCESS, $code);
        /** @var array{count: int, types: list<array{name: string}>} $decoded */
        $decoded = json_decode($tester->getDisplay(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(6, $decoded['count']);
    }
}
