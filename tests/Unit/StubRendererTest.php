<?php

declare(strict_types=1);

namespace MoodleArtisan\Tests\Unit;

use MoodleArtisan\Support\StubRenderer;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class StubRendererTest extends TestCase
{
    public function testReplacesTokensAndEvaluatesFlagsWhilePreservingMustache(): void
    {
        $renderer = new StubRenderer();
        $template = <<<'TPL'
<div>
    <h2>{{heading}}</h2>
    <p>{{#str}} pluginname, {{COMPONENT}} {{/str}}</p>
{{#API}}
    <button data-url="{{apiurl}}">Refresh</button>
{{/API}}
{{^API}}
    <span>SSR Only</span>
{{/API}}
{{#js}}
console.log('{{CSS_PREFIX}}');
{{/js}}
</div>
TPL;

        $renderedApi = $renderer->renderString(
            $template,
            ['COMPONENT' => 'local_demo', 'CSS_PREFIX' => 'local-demo'],
            ['API' => true]
        );

        self::assertStringContainsString('{{heading}}', $renderedApi);
        self::assertStringContainsString('{{#str}} pluginname, local_demo {{/str}}', $renderedApi);
        self::assertStringContainsString('<button data-url="{{apiurl}}">Refresh</button>', $renderedApi);
        self::assertStringNotContainsString('SSR Only', $renderedApi);
        self::assertStringContainsString('{{#js}}', $renderedApi);
        self::assertStringContainsString("console.log('local-demo');", $renderedApi);

        $renderedSsr = $renderer->renderString(
            $template,
            ['COMPONENT' => 'local_demo', 'CSS_PREFIX' => 'local-demo'],
            ['API' => false]
        );

        self::assertStringNotContainsString('<button', $renderedSsr);
        self::assertStringContainsString('<span>SSR Only</span>', $renderedSsr);
    }

    public function testThrowsOnUnresolvedUpperSnakeToken(): void
    {
        $renderer = new StubRenderer();
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('UNKNOWN_TOKEN');
        $renderer->renderString('Hello {{UNKNOWN_TOKEN}}', ['KNOWN' => 'ok']);
    }

    public function testRejectsDirectoryTraversal(): void
    {
        $renderer = new StubRenderer();
        $this->expectException(RuntimeException::class);
        $renderer->renderFile('../composer.json', []);
    }
}
