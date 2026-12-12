# Changelog

All notable changes to `kartinov/moodleartisan` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.2.0] - 2026-12-12

Major community-driven release addressing architectural flexibility, contextual Moodle security, production activity module completeness, multi-version targeting, and AI-agent workflows.

### Fixed
- **Contextual REST & External API security:** Activity modules (`mod`) now bind `{cm}` via `\core\router\parameters\path_coursemodule` and enforce `require_login($course, true, $cm)` + `require_capability('mod/<name>:view', \context_module::instance($cm->id))`. Course reports (`report`) bind `{course}` via `\core\router\parameters\path_course` and check `report/<name>:view` in `\context_course`.
- **Enrolment API in example service & tests:** `example_service` now uses `enrol_get_all_users_courses()` instead of raw `$DB->count_records('course')`, with unit tests verifying enrolled vs unenrolled courses.
- **Activity module `view.php` duplicate query removed:** Single instance lookup with `get_course()` and `course_module_viewed` event trigger.
- **No hardcoded personal defaults:** Removed personal author/vendor defaults from `ConfigLoader`; now reads `.moodleartisan.json` and local `git config user.name` / `user.email` with neutral fallbacks.
- **Alphabetical AMOS-safe language strings:** `LangFileManager` automatically sorts generated `lang/en/*.php` files and merges new strings non-destructively.
- **Normalized Moodle PHPDoc headers:** Every generated PHP file now carries a file-level PHPDoc block (`@package`, `@copyright`, `@license`) above `declare(strict_types=1);` plus a class-level docblock.

### Added
- **Architecture profiles (`--profile=layered|minimal`):** Generate lightweight traditional Moodle plugins without extra service/DTO layers, or opt into layered architecture.
- **API transport choice (`--transport=rest|ajax|both`):** Support Moodle 5.1+ REST v2 routes, traditional Moodle External API (`classes/external/` + `db/services.php` + `core/ajax`), or both.
- **Real Moodle AMD JS modules:** Generates `amd/src/main.js` and compiled `amd/build/main.min.js` initialized with `{{uniqid}}` root IDs, `core/notification`, and `aria-live="polite"` regions.
- **Presenter style (`--presenter-style=templatable|plain`) & Mustache `mod/index.php`:** Replaced legacy `html_table` in `mod/index.php` with `index_page` presenter + `templates/index_page.mustache`.
- **Production `mod` essentials (`--mod-features`):** Generates `db/upgrade.php`, `backup/moodle2/` backup & restore classes, `classes/event/course_module_viewed.php`, `tests/generator/lib.php`, `tests/instance_lifecycle_test.php`, plus optional `completion`, `gradebook`, `groups`, `calendar`, `files`, `reset`, `behat`, and `privacy_data`.
- **Multi-version Moodle & PHP targeting:** `--moodle=4.5|5.1|5.3`, `--php=8.1|8.2|8.3`, `--property-style=promoted|explicit`, and `--covers-style=auto|attribute|annotation`.
- **Multi-language scaffolding (`--langs=en,pt_br,es`):** Generates secondary language skeletons alongside sorted English strings.
- **12 new Moodle-native `make:*` commands:** `make:task`, `make:event`, `make:observer`, `make:external`, `make:form`, `make:settings`, `make:capability`, `make:upgrade`, `make:generator`, `make:privacy`, `make:backup`, and `make:report` (Report Builder), backed by `SafePhpFileEditor` and `LangFileManager`.
- **CI & license readiness:** Every generated plugin includes GPLv3 `LICENSE` and `.github/workflows/moodle-ci.yml` (`--no-ci` to skip).
- **Static plugin validator (`validate`):** Validates syntax, structure, headers, XML, Mustache, language sorting, AMD pairs, and contextual security rules with `--strict` and `--format=json`.
- **AI-agent & automation upgrades:** Database-agnostic 3-tier `AGENTS.md` (with `--no-agents` / `--agents-template`), JSON blueprints (`--blueprint` / `--save-blueprint`), `--format=json` across commands, and stdio MCP server (`mcp:serve`).

## [0.1.0] - 2026-12-08

Initial public release of `kartinov/moodleartisan`.
