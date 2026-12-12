<?php

declare(strict_types=1);

namespace MoodleArtisan\Generator;

use MoodleArtisan\Support\PluginType;
use MoodleArtisan\Support\TargetProfile;

/**
 * Immutable input specification for scaffolding a Moodle plugin.
 */
final readonly class PluginSpec
{
    public const int DEFAULT_REQUIRES = 2026100500;

    /** @var list<string> */
    public const array ALL_MOD_FEATURES = [
        'backup',
        'events',
        'completion',
        'gradebook',
        'groups',
        'calendar',
        'files',
        'reset',
        'generator',
        'behat',
        'privacy_data',
    ];

    /** @var list<string> */
    public const array DEFAULT_MOD_FEATURES = ['backup', 'events', 'generator'];

    /**
     * @param list<string> $langs Language codes to generate (always includes 'en').
     * @param list<string> $modFeatures Optional activity module features (backup, events, completion, etc.).
     */
    public function __construct(
        public PluginType $type,
        public string $name,
        public string $title,
        public string $mode,
        public bool $addNav,
        public bool $withTests,
        public bool $withComposer,
        public string $author,
        public string $composerVendor,
        public string $version,
        public string $release = '0.1.0',
        public int $requires = self::DEFAULT_REQUIRES,
        public string $year = '',
        public string $profile = 'layered',
        public string $transport = 'rest',
        public string $presenterStyle = 'templatable',
        public bool $withCi = true,
        public bool $withAgents = true,
        public ?string $agentsTemplate = null,
        public array $langs = ['en'],
        public array $modFeatures = self::DEFAULT_MOD_FEATURES,
        public ?TargetProfile $target = null,
    ) {
    }

    public function resolvedTarget(): TargetProfile
    {
        return $this->target ?? new TargetProfile();
    }

    public function component(): string
    {
        return $this->type->name . '_' . $this->name;
    }

    public function componentSlug(): string
    {
        return str_replace('_', '-', $this->component());
    }

    public function cssPrefix(): string
    {
        return $this->componentSlug();
    }

    public function relativePath(): string
    {
        return $this->type->pluginRelativePath($this->name, $this->resolvedTarget()->usesPublicWebRoot());
    }

    public function copyrightLine(): string
    {
        $year = $this->resolvedYear();
        $author = trim($this->author);
        if (preg_match('/^\d{4}\b/', $author) === 1) {
            return $author;
        }

        return $year . ' ' . $author;
    }

    public function resolvedYear(): string
    {
        return $this->year !== '' ? $this->year : date('Y');
    }

    public function isMinimal(): bool
    {
        return $this->profile === 'minimal';
    }

    public function hasApi(): bool
    {
        if ($this->isMinimal()) {
            return false;
        }

        return $this->mode === 'api' || $this->mode === 'hybrid';
    }

    public function usesRestApi(): bool
    {
        if (!$this->hasApi()) {
            return false;
        }
        if (!$this->resolvedTarget()->supportsRestRouter()) {
            return false;
        }

        return $this->transport === 'rest' || $this->transport === 'both';
    }

    public function usesAjaxApi(): bool
    {
        if (!$this->hasApi()) {
            return false;
        }
        if (!$this->resolvedTarget()->supportsRestRouter()) {
            return true;
        }

        return $this->transport === 'ajax' || $this->transport === 'both';
    }

    public function hasFrontendJs(): bool
    {
        return $this->hasApi() && $this->type->name !== 'theme';
    }

    public function hasSsr(): bool
    {
        return $this->mode === 'ssr' || $this->mode === 'hybrid';
    }

    public function usesPlainPresenter(): bool
    {
        return $this->presenterStyle === 'plain' || $this->isMinimal();
    }

    public function hasModFeature(string $feature): bool
    {
        return $this->type->name === 'mod' && in_array($feature, $this->modFeatures, true);
    }

    /**
     * @return list<string>
     */
    public function resolvedLangs(): array
    {
        $clean = ['en'];
        foreach ($this->langs as $code) {
            $norm = strtolower(trim($code));
            if ($norm !== '' && preg_match('/^[a-z]{2,3}(_[a-z0-9]+)?$/', $norm) === 1 && !in_array($norm, $clean, true)) {
                $clean[] = $norm;
            }
        }

        return $clean;
    }

    /**
     * Export a declarative blueprint array for --save-blueprint.
     *
     * @return array<string, mixed>
     */
    public function toBlueprint(): array
    {
        return [
            'type' => $this->type->name,
            'name' => $this->name,
            'title' => $this->title,
            'profile' => $this->profile,
            'mode' => $this->mode,
            'transport' => $this->transport,
            'presenter_style' => $this->presenterStyle,
            'nav' => $this->addNav,
            'with_tests' => $this->withTests,
            'with_composer' => $this->withComposer,
            'with_ci' => $this->withCi,
            'with_agents' => $this->withAgents,
            'langs' => $this->resolvedLangs(),
            'mod_features' => $this->type->name === 'mod' ? $this->modFeatures : [],
            'moodle' => $this->resolvedTarget()->moodleVersion,
            'php' => $this->resolvedTarget()->minPhp,
            'property_style' => $this->resolvedTarget()->propertyStyle,
            'covers_style' => $this->resolvedTarget()->coversStyle,
            'author' => $this->author,
            'vendor' => $this->composerVendor,
            'release' => $this->release,
        ];
    }
}
