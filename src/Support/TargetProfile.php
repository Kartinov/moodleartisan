<?php

declare(strict_types=1);

namespace MoodleArtisan\Support;

use InvalidArgumentException;

/**
 * Target Moodle release, minimum PHP version, and coding-style profile
 * for generated plugin code (independent of the PHP version running the CLI).
 */
final readonly class TargetProfile
{
    public const string DEFAULT_MOODLE = '5.3';
    public const string DEFAULT_PHP = '8.3';

    /** @var array<string, array{requires: int, branch: int, min_php: string, public_webroot: bool, rest_router: bool, covers_attribute: bool, ci_branch: string}> */
    private const array MOODLE_TARGETS = [
        '4.5' => [
            'requires' => 2024100700,
            'branch' => 405,
            'min_php' => '8.1',
            'public_webroot' => false,
            'rest_router' => false,
            'covers_attribute' => false,
            'ci_branch' => 'MOODLE_405_STABLE',
        ],
        '5.1' => [
            'requires' => 2025100600,
            'branch' => 501,
            'min_php' => '8.2',
            'public_webroot' => true,
            'rest_router' => true,
            'covers_attribute' => true,
            'ci_branch' => 'MOODLE_501_STABLE',
        ],
        '5.3' => [
            'requires' => 2026100500,
            'branch' => 503,
            'min_php' => '8.3',
            'public_webroot' => true,
            'rest_router' => true,
            'covers_attribute' => true,
            'ci_branch' => 'MOODLE_503_STABLE',
        ],
    ];

    /** @var list<string> */
    public const array SUPPORTED_MOODLE_VERSIONS = ['4.5', '5.1', '5.3'];

    /** @var list<string> */
    public const array SUPPORTED_PHP_VERSIONS = ['8.1', '8.2', '8.3'];

    /**
     * @param string $moodleVersion Target Moodle release ('4.5', '5.1', or '5.3').
     * @param string $minPhp Minimum PHP version for generated code ('8.1', '8.2', or '8.3').
     * @param string $propertyStyle 'promoted' (constructor promotion) or 'explicit' (separate property declarations).
     * @param string $coversStyle 'auto', 'attribute' (#[CoversClass]), or 'annotation' (@covers).
     * @param int|null $maxBranch Optional upper branch for $plugin->supported.
     */
    public function __construct(
        public string $moodleVersion = self::DEFAULT_MOODLE,
        public string $minPhp = self::DEFAULT_PHP,
        public string $propertyStyle = 'promoted',
        public string $coversStyle = 'auto',
        public ?int $maxBranch = null,
    ) {
        if (!isset(self::MOODLE_TARGETS[$moodleVersion])) {
            throw new InvalidArgumentException(sprintf(
                'Unsupported --moodle target "%s". Supported values: %s.',
                $moodleVersion,
                implode(', ', self::SUPPORTED_MOODLE_VERSIONS)
            ));
        }
        if (!in_array($minPhp, self::SUPPORTED_PHP_VERSIONS, true)) {
            throw new InvalidArgumentException(sprintf(
                'Unsupported --php target "%s". Supported values: %s.',
                $minPhp,
                implode(', ', self::SUPPORTED_PHP_VERSIONS)
            ));
        }
        if (!in_array($propertyStyle, ['promoted', 'explicit'], true)) {
            throw new InvalidArgumentException(sprintf(
                'Unsupported --property-style "%s". Supported values: promoted, explicit.',
                $propertyStyle
            ));
        }
        if (!in_array($coversStyle, ['auto', 'attribute', 'annotation'], true)) {
            throw new InvalidArgumentException(sprintf(
                'Unsupported --covers-style "%s". Supported values: auto, attribute, annotation.',
                $coversStyle
            ));
        }
    }

    public static function create(
        ?string $moodleVersion = null,
        ?string $minPhp = null,
        string $propertyStyle = 'promoted',
        string $coversStyle = 'auto',
        ?int $maxBranch = null,
    ): self {
        $resolvedMoodle = ($moodleVersion !== null && $moodleVersion !== '') ? $moodleVersion : self::DEFAULT_MOODLE;
        if (!isset(self::MOODLE_TARGETS[$resolvedMoodle])) {
            throw new InvalidArgumentException(sprintf(
                'Unsupported --moodle target "%s". Supported values: %s.',
                $resolvedMoodle,
                implode(', ', self::SUPPORTED_MOODLE_VERSIONS)
            ));
        }
        $resolvedPhp = ($minPhp !== null && $minPhp !== '')
            ? $minPhp
            : self::MOODLE_TARGETS[$resolvedMoodle]['min_php'];

        return new self(
            moodleVersion: $resolvedMoodle,
            minPhp: $resolvedPhp,
            propertyStyle: $propertyStyle,
            coversStyle: $coversStyle,
            maxBranch: $maxBranch,
        );
    }

    public function requires(): int
    {
        return self::MOODLE_TARGETS[$this->moodleVersion]['requires'];
    }

    public function branch(): int
    {
        return self::MOODLE_TARGETS[$this->moodleVersion]['branch'];
    }

    public function supportedRangeExpression(): string
    {
        $min = $this->branch();
        $max = $this->maxBranch !== null && $this->maxBranch >= $min ? $this->maxBranch : 503;
        if ($min === 503 && $this->maxBranch === null) {
            return '[503, 503]';
        }

        return sprintf('[%d, %d]', $min, $max);
    }

    public function usesPublicWebRoot(): bool
    {
        return self::MOODLE_TARGETS[$this->moodleVersion]['public_webroot'];
    }

    public function supportsRestRouter(): bool
    {
        return self::MOODLE_TARGETS[$this->moodleVersion]['rest_router'];
    }

    public function supportsReadonlyClass(): bool
    {
        return version_compare($this->minPhp, '8.2', '>=');
    }

    public function supportsTypedConstants(): bool
    {
        return version_compare($this->minPhp, '8.3', '>=');
    }

    public function usesExplicitProperties(): bool
    {
        return $this->propertyStyle === 'explicit';
    }

    public function usesCoversAttribute(): bool
    {
        if ($this->coversStyle === 'attribute') {
            return true;
        }
        if ($this->coversStyle === 'annotation') {
            return false;
        }

        return self::MOODLE_TARGETS[$this->moodleVersion]['covers_attribute'];
    }

    public function ciBranch(): string
    {
        return self::MOODLE_TARGETS[$this->moodleVersion]['ci_branch'];
    }

    /**
     * @return list<string>
     */
    public function ciPhpVersions(): array
    {
        return match ($this->moodleVersion) {
            '4.5' => ['8.1', '8.2', '8.3'],
            '5.1' => ['8.2', '8.3', '8.4'],
            default => ['8.3', '8.4'],
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'moodle' => $this->moodleVersion,
            'php' => $this->minPhp,
            'property_style' => $this->propertyStyle,
            'covers_style' => $this->coversStyle,
            'requires' => $this->requires(),
            'supported' => $this->supportedRangeExpression(),
        ];
    }
}
