<?php

declare(strict_types=1);

namespace MoodleArtisan\Support;

/**
 * Validates Moodle plugin short names according to Moodle 5.3
 * core_component::is_valid_plugin_name() plus PHP 8.3 keyword & length guards.
 */
final class NameValidator
{
    public const int MAX_STRICT_LENGTH = 28;
    public const int MAX_HARD_LENGTH = 53;
    public const int WARN_LENGTH = 24;

    /** @var list<string> */
    private const array RESERVED_KEYWORDS = [
        'abstract', 'and', 'array', 'as', 'break', 'callable', 'case', 'catch',
        'class', 'clone', 'const', 'continue', 'declare', 'default', 'die', 'do',
        'echo', 'else', 'elseif', 'empty', 'enddeclare', 'endfor', 'endforeach',
        'endif', 'endswitch', 'endwhile', 'enum', 'eval', 'exit', 'extends', 'false',
        'final', 'finally', 'fn', 'for', 'foreach', 'function', 'global', 'goto',
        'if', 'implements', 'include', 'instanceof', 'insteadof', 'interface', 'isset',
        'list', 'match', 'namespace', 'new', 'null', 'or', 'print', 'private',
        'protected', 'public', 'readonly', 'require', 'return', 'self', 'static',
        'switch', 'throw', 'trait', 'true', 'try', 'unset', 'use', 'var', 'while',
        'xor', 'yield', 'int', 'float', 'bool', 'string', 'void', 'never', 'mixed',
        'object', 'iterable', 'parent', 'resource', 'numeric',
    ];

    /**
     * @param list<string> $coreSubsystems
     */
    public function validate(string $pluginType, string $pluginName, array $coreSubsystems = []): ValidationResult
    {
        $errors = [];
        $warnings = [];

        if ($pluginName === '') {
            return ValidationResult::fail(['Plugin name cannot be empty.']);
        }

        if ($pluginType === 'mod') {
            if (in_array($pluginName, $coreSubsystems, true)) {
                $errors[] = sprintf(
                    'Activity module name "%s" collides with a Moodle core subsystem.',
                    $pluginName
                );
            }
            if (preg_match('/^[a-z][a-z0-9]*$/', $pluginName) !== 1) {
                $errors[] = 'Activity module (mod) names must match /^[a-z][a-z0-9]*$/ (lowercase letters & digits only, NO underscores).';
            }
            if (strlen($pluginName) > self::MAX_STRICT_LENGTH) {
                $errors[] = sprintf(
                    'Activity module name "%s" exceeds Moodle XMLDB limit of %d characters.',
                    $pluginName,
                    self::MAX_STRICT_LENGTH
                );
            }
        } else {
            if ($pluginType === 'qtype' && $pluginName === 'random') {
                $errors[] = 'Plugin name "random" is explicitly forbidden for qtype plugins in Moodle 5.3.';
            }

            if (preg_match('/^[a-z](?:[a-z0-9_](?!__))*[a-z0-9]+$/', $pluginName) !== 1) {
                $errors[] = 'Plugin name must be at least 2 characters, start with a lowercase letter, end with a letter/digit, and contain only lowercase letters, digits, or single underscores (no "__").';
            }

            if ($pluginType === 'block' && strlen($pluginName) > self::MAX_STRICT_LENGTH) {
                $errors[] = sprintf(
                    'Block plugin name "%s" exceeds maximum length of %d characters.',
                    $pluginName,
                    self::MAX_STRICT_LENGTH
                );
            } elseif (strlen($pluginName) > self::MAX_HARD_LENGTH) {
                $errors[] = sprintf(
                    'Plugin name "%s" exceeds hard limit of %d characters.',
                    $pluginName,
                    self::MAX_HARD_LENGTH
                );
            }
        }

        if (in_array($pluginName, self::RESERVED_KEYWORDS, true)) {
            $errors[] = sprintf('Plugin name "%s" is a reserved PHP keyword.', $pluginName);
        }

        if ($errors === [] && strlen($pluginName) > self::WARN_LENGTH) {
            $warnings[] = sprintf(
                'Plugin name "%s" is %d characters long; shorter names leave more room for XMLDB table names (<= 28 chars).',
                $pluginName,
                strlen($pluginName)
            );
        }

        return $errors === []
            ? ValidationResult::ok($warnings)
            : ValidationResult::fail($errors, $warnings);
    }

    /**
     * Validate a snake_case Moodle class/component stem (for make:service, make:dto, etc.).
     */
    public function validateIdentifier(string $identifier): ValidationResult
    {
        if ($identifier === '') {
            return ValidationResult::fail(['Name cannot be empty.']);
        }

        if (preg_match('/^[a-z][a-z0-9_]*[a-z0-9]$/', $identifier) !== 1 && preg_match('/^[a-z]$/', $identifier) !== 1) {
            return ValidationResult::fail([
                'Identifier must use lowercase snake_case starting with a letter and ending with a letter or digit.',
            ]);
        }

        if (str_contains($identifier, '__')) {
            return ValidationResult::fail(['Identifier must not contain double underscores ("__").']);
        }

        if (in_array($identifier, self::RESERVED_KEYWORDS, true)) {
            return ValidationResult::fail([sprintf('"%s" is a reserved PHP keyword.', $identifier)]);
        }

        return ValidationResult::ok();
    }

    /**
     * Convert a snake_case plugin name into a human-readable Title Case label.
     */
    public static function toTitle(string $pluginName): string
    {
        return ucwords(str_replace('_', ' ', $pluginName));
    }
}
