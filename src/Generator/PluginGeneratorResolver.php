<?php

declare(strict_types=1);

namespace MoodleArtisan\Generator;

use MoodleArtisan\Support\PluginType;
use MoodleArtisan\Support\StubRenderer;
use RuntimeException;

/**
 * Resolves the most specific generator for a given Moodle plugin type.
 */
final class PluginGeneratorResolver
{
    /** @var list<PluginGeneratorInterface> */
    private readonly array $generators;

    /**
     * @param list<PluginGeneratorInterface> $generators
     */
    public function __construct(array $generators)
    {
        $this->generators = $generators;
    }

    public static function createDefault(StubRenderer $renderer): self
    {
        return new self([
            new LocalPluginGenerator($renderer),
            new BlockPluginGenerator($renderer),
            new ThemePluginGenerator($renderer),
            new ModPluginGenerator($renderer),
            new ToolPluginGenerator($renderer),
            new ReportPluginGenerator($renderer),
            new GenericPluginGenerator($renderer),
        ]);
    }

    public function resolve(PluginType $type): PluginGeneratorInterface
    {
        foreach ($this->generators as $generator) {
            if ($generator->supports($type)) {
                return $generator;
            }
        }

        throw new RuntimeException(sprintf('No generator registered for plugin type "%s".', $type->name));
    }
}
