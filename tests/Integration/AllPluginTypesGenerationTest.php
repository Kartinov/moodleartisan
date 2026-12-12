<?php

declare(strict_types=1);

namespace MoodleArtisan\Tests\Integration;

use DOMDocument;
use MoodleArtisan\Generator\GeneratedFile;
use MoodleArtisan\Generator\PluginGeneratorResolver;
use MoodleArtisan\Generator\PluginSpec;
use MoodleArtisan\Generator\ScaffoldService;
use MoodleArtisan\Support\MoodleRootDetector;
use MoodleArtisan\Support\NameValidator;
use MoodleArtisan\Support\PluginTypeRegistry;
use MoodleArtisan\Support\StubRenderer;
use PHPUnit\Framework\TestCase;

final class AllPluginTypesGenerationTest extends TestCase
{
    private string $lintTmpDir;
    private ScaffoldService $service;
    private PluginTypeRegistry $registry;

    protected function setUp(): void
    {
        $this->lintTmpDir = sys_get_temp_dir() . '/martisan-lint-' . bin2hex(random_bytes(4));
        mkdir($this->lintTmpDir, 0777, true);

        $fixture = realpath(__DIR__ . '/../Fixtures/fake-moodle-503');
        self::assertNotFalse($fixture);

        $root = (new MoodleRootDetector())->detect($fixture);
        $this->registry = PluginTypeRegistry::fromMoodleRoot($root);
        $this->service = new ScaffoldService(
            new NameValidator(),
            PluginGeneratorResolver::createDefault(new StubRenderer()),
        );
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->lintTmpDir);
    }

    public function testAllTier1TypesAcrossAllSupportedModesAndFlags(): void
    {
        $tier1Types = $this->registry->all(includeSubplugins: false, tier: 'tier1');
        self::assertCount(6, $tier1Types);

        foreach ($tier1Types as $type) {
            foreach ($type->supportedModes as $mode) {
                $navOptions = $type->supportsNav ? [true, false] : [false];
                foreach ($navOptions as $addNav) {
                    $spec = new PluginSpec(
                        type: $type,
                        name: 'sampleplug',
                        title: 'Sample Plugin',
                        mode: $mode,
                        addNav: $addNav,
                        withTests: true,
                        withComposer: true,
                        author: 'Dimche Kartinov <dimchekartinov@gmail.com>',
                        composerVendor: 'kartinov',
                        version: '2026120700',
                    );

                    $result = $this->service->scaffold($spec, $this->registry);
                    $this->assertValidGeneratedFiles($spec, $result->files);

                    $paths = array_map(static fn (GeneratedFile $f): string => $f->relativePath, $result->files);
                    self::assertContains('version.php', $paths);
                    self::assertContains('AGENTS.md', $paths);
                    self::assertContains('composer.json', $paths);
                    self::assertContains('classes/privacy/provider.php', $paths);
                    self::assertContains('lang/en/' . $type->langFileName('sampleplug'), $paths);

                    if ($type->name === 'local') {
                        if ($addNav) {
                            self::assertContains('db/hooks.php', $paths);
                            self::assertContains('classes/hook_listener.php', $paths);
                        } else {
                            self::assertNotContains('db/hooks.php', $paths);
                        }
                    }

                    if ($type->name === 'mod') {
                        self::assertContains('db/install.xml', $paths);
                        self::assertContains('pix/monologo.svg', $paths);
                        self::assertContains('lang/en/sampleplug.php', $paths);
                    }

                    if ($type->name === 'theme') {
                        self::assertContains('config.php', $paths);
                        self::assertContains('scss/pre.scss', $paths);
                        self::assertContains('scss/post.scss', $paths);
                    }
                }
            }
        }
    }

    public function testAll45ActiveCoreTypesAndDiscoveredSubpluginsGenerateValidFiles(): void
    {
        $allTypes = $this->registry->all(includeSubplugins: true);
        self::assertGreaterThan(45, count($allTypes));

        foreach ($allTypes as $type) {
            $spec = new PluginSpec(
                type: $type,
                name: 'examplemod',
                title: 'Example Plugin',
                mode: $type->defaultMode(),
                addNav: false,
                withTests: false,
                withComposer: false,
                author: 'Dimche Kartinov <dimchekartinov@gmail.com>',
                composerVendor: 'kartinov',
                version: '2026120700',
            );

            $result = $this->service->scaffold($spec, $this->registry);
            $paths = array_map(static fn (GeneratedFile $f): string => $f->relativePath, $result->files);

            self::assertContains('version.php', $paths, 'Missing version.php for ' . $type->name);
            self::assertContains('AGENTS.md', $paths, 'Missing AGENTS.md for ' . $type->name);
            self::assertNotContains('composer.json', $paths, 'Unexpected composer.json for ' . $type->name);
            self::assertContains('classes/privacy/provider.php', $paths);
            self::assertContains('lang/en/' . $type->langFileName('examplemod'), $paths);

            $this->assertValidGeneratedFiles($spec, $result->files, lintPhp: $type->tier === 'tier1' || $type->name === 'auth' || $type->isSubplugin);
        }
    }

    /**
     * @param list<GeneratedFile> $files
     */
    private function assertValidGeneratedFiles(PluginSpec $spec, array $files, bool $lintPhp = true): void
    {
        $label = $spec->component() . ' (' . $spec->mode . ')';

        foreach ($files as $file) {
            // No unresolved UPPER_SNAKE tokens.
            self::assertDoesNotMatchRegularExpression(
                '/\{\{[#^\/]?[A-Z][A-Z0-9_]{2,}\}\}/',
                $file->content,
                sprintf('Unresolved stub token in %s -> %s', $label, $file->relativePath)
            );

            $ext = pathinfo($file->relativePath, PATHINFO_EXTENSION);

            self::assertStringNotContainsString("__DIR__ . '..", $file->content, 'Missing leading slash before relative config.php require in ' . $file->relativePath);

            if ($ext === 'php' && $lintPhp) {
                $tmpFile = $this->lintTmpDir . '/' . md5($label . $file->relativePath) . '.php';
                file_put_contents($tmpFile, $file->content);
                $output = [];
                $exitCode = 0;
                exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($tmpFile) . ' 2>&1', $output, $exitCode);
                self::assertSame(
                    0,
                    $exitCode,
                    sprintf("PHP syntax error in %s -> %s:\n%s", $label, $file->relativePath, implode("\n", $output))
                );
            }

            if ($ext === 'json') {
                json_decode($file->content, true, 512, JSON_THROW_ON_ERROR);
            }

            if ($ext === 'xml' || $ext === 'svg') {
                $dom = new DOMDocument();
                self::assertTrue(
                    $dom->loadXML($file->content),
                    sprintf('Invalid XML in %s -> %s', $label, $file->relativePath)
                );
            }

            if ($ext === 'mustache') {
                self::assertStringContainsString(
                    '@template ' . $spec->component() . '/',
                    $file->content,
                    sprintf('Missing @template header in %s -> %s', $label, $file->relativePath)
                );
                self::assertStringContainsString(
                    'Example context (json):',
                    $file->content,
                    sprintf('Missing Example context in %s -> %s', $label, $file->relativePath)
                );
            }

            if ($file->relativePath === 'AGENTS.md') {
                $fences = preg_match_all('/^```/m', $file->content);
                self::assertSame(0, (int) $fences % 2, 'Unbalanced code fences in AGENTS.md for ' . $label);
            }
        }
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
