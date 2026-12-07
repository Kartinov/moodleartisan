# Changelog

All notable changes to `dkartinov/moodle-artisan` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.1.0] - 2026-12-07

### Added
- Standalone Composer CLI package (`dkartinov/moodle-artisan`) exposing `bin/moodleartisan` with triple autoload resolution (project, global, and standalone repo).
- Automatic Moodle 5.3+ root detection (`lib/components.json` + `public/version.php` branch `>= 503`).
- Dynamic plugin and subplugin discovery via `lib/components.json` and `public/.../db/subplugins.json`, with a 45-type built-in Moodle 5.3 fallback map.
- `core_component::is_valid_plugin_name()`-compliant Frankenstyle validation including `mod` underscore/subsystem rules and `qtype` reserved names.
- Strict stub renderer preserving real Mustache syntax (`{{#str}}`, `{{#js}}`, lowercase variables) while catching unresolved `{{UPPER_SNAKE}}` placeholders.
- **Tier 1 generators** for the 6 main Moodle plugin types:
  - `local` (with optional `--nav` primary navigation hook)
  - `block`
  - `theme` (Boost child theme with `pre.scss` / `post.scss`)
  - `mod` (XMLDB `install.xml`, thin `lib.php`, `instance_service`, `instance_dto`, `mod_form.php`, `view.php`, `index.php`, `monologo.svg`)
  - `tool` (Site admin external page)
  - `report` (Course report + course navigation callback)
- **Tier 3 generic generator** covering all remaining 39 active core plugin types and discovered subplugins.
- Output modes: in-place Moodle checkout, `--output=<dir>` standalone mode, `--zip=<file.zip>` Moodle-installable archive, `--dry-run`, and `--force`.
- Incremental sub-generators: `make:service`, `make:dto`, `make:route`, `make:scope`, `make:presenter`, `make:hook`, `make:test`.
- Embedded `AGENTS.md` architecture rulebook and `null_provider` GDPR privacy stubs inside every generated plugin.
- `.moodle-artisan.json` project config loader.
- PHPStan level 8 static analysis, PHPUnit 11 unit + integration test suite, and GitHub Actions CI workflow.
