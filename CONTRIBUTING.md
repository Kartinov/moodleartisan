# Contributing to Moodle Artisan

Thank you for your interest in contributing to `dkartinov/moodle-artisan`!

## Setup

```bash
git clone https://github.com/dkartinov/moodle-artisan.git
cd moodle-artisan
composer install
```

## Coding Standards & Verification

- Target **PHP 8.3+** with `declare(strict_types=1);` on every file under `src/` and `tests/`.
- Keep `src/` free of Moodle runtime dependencies so `moodleartisan` works both inside and outside Moodle checkouts.
- Generated stubs must follow Moodle 5.3+ LTS conventions:
  - GPLv3 Moodle file headers.
  - `defined('MOODLE_INTERNAL') || die();` on internal PHP files.
  - Sorted, AMOS-safe English strings in `lang/en/*.php` including `privacy:metadata`.
  - `@template` and `Example context (json)` headers on every `.mustache.stub`.
  - Scoped CSS selectors using `.{{CSS_PREFIX}}-*`.
  - Never leave unresolved `{{UPPER_SNAKE}}` tokens; keep real Mustache variables lowercase.

Run the full check suite before opening a pull request:

```bash
composer check
```

This runs:
1. `composer validate --strict`
2. `phpstan analyse --no-progress` (level 8)
3. `phpunit` (PHPUnit 11 unit & integration tests, including `php -l` syntax checks across generated stubs)

## Adding New Tier 2 Plugin Generators

Future specialized generators (e.g., `auth`, `enrol`, `qtype`, `filter`, `availability`, `aiprovider`, `aiplacement`, `tiny`) should:
1. Extend `MoodleArtisan\Generator\AbstractPluginGenerator`.
2. Add stub files under `stubs/<type>/`.
3. Register the generator before `GenericPluginGenerator` in `PluginGeneratorResolver::createDefault()`.
4. Add integration tests verifying generated files, `php -l` syntax, and Moodle 5.3 upgrade compatibility.
