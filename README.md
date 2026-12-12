# MoodleArtisan (`kartinov/moodleartisan`)

[![License: GPL v3](https://img.shields.io/badge/License-GPLv3-blue.svg)](./LICENSE)
[![PHP >= 8.3](https://img.shields.io/badge/PHP-%3E%3D8.3-777BB4.svg)](https://www.php.net/)
[![Moodle 4.5 / 5.1 / 5.3+ LTS](https://img.shields.io/badge/Moodle-4.5%20%7C%205.1%20%7C%205.3%2B-F98012.svg)](https://moodle.org/)

An interactive and scriptable CLI scaffolding, component generation, and static validation tool for **Moodle 4.5, 5.1, and 5.3+ LTS** plugins — designed to help Moodle developers and their AI coding agents quick-start clean, secure, standards-compliant plugins.

---

## Why MoodleArtisan?

Starting a Moodle plugin shouldn't mean copying outdated boilerplate and manually wiring boilerplate files. MoodleArtisan gives developers and AI agents a fast, repeatable starting point:

- **All Moodle core plugin types & discovered subplugins** — first-class Tier 1 scaffolds for `local`, `block`, `theme` (Boost child), `mod` (activity module), `tool`, and `report`, plus live discovery of installed subplugins (`tiny`, `assignsubmission`, `logstore`, etc.).
- **Two architecture profiles (`--profile=layered` or `--profile=minimal`)** — start lightweight with traditional Moodle conventions (`minimal`), or adopt clean Service / DTO / Presenter / API layering (`layered`) for richer plugins.
- **Contextual Moodle security out of the box** — activity modules (`mod`) enforce `path_coursemodule` + `require_login($course, true, $cm)` + `\context_module::instance($cm->id)`; course reports (`report`) enforce `path_course` + `\context_course::instance($course->id)`; example services use Moodle's Enrolment API (`enrol_get_all_users_courses()`).
- **Choice of API transport (`--transport=rest|ajax|both`)** — supports Moodle 5.1+ REST v2 Router (`classes/route/api/`), traditional Moodle External API (`classes/external/` + `db/services.php` + `core/ajax`), or both, with real Moodle AMD ES modules (`amd/src/main.js` + `amd/build/main.min.js`) and `{{uniqid}}` instance scoping.
- **Production-ready `mod` activity modules** — includes `db/install.xml`, `db/upgrade.php`, `backup/moodle2/` backup & restore classes, `course_module_viewed` event, Mustache `index_page` + `view_page`, PHPUnit data generator (`tests/generator/lib.php`), and optional `--mod-features` (`completion`, `gradebook`, `groups`, `calendar`, `files`, `reset`, `behat`, `privacy_data`).
- **19 incremental `make:*` sub-generators** — non-destructively extend existing plugins with Moodle tasks, events, observers, external APIs, forms, settings, capabilities, upgrade savepoints, generators, privacy providers, backup classes, Report Builder entities/datasources, services, DTOs, presenters, routes, scopes, hooks, and tests.
- **Multi-version Moodle & PHP targeting** — target `--moodle=4.5|5.1|5.3` and `--php=8.1|8.2|8.3`, choose `--property-style=promoted|explicit`, and auto-switch PHPUnit `#[CoversClass]` vs `@covers`.
- **Built-in `validate` & `moodle-plugin-ci` workflow** — every scaffold ships with `LICENSE` (GPLv3), `.github/workflows/moodle-ci.yml`, alphabetically sorted AMOS-safe language files, and can be checked locally with `moodleartisan validate`.
- **AI-agent native (`AGENTS.md`, JSON blueprints, `--format=json`, and `mcp:serve`)** — ships a database-agnostic `AGENTS.md` rulebook inside each plugin, supports reusable JSON blueprints, machine-readable JSON output, and a built-in stdio Model Context Protocol (MCP) server.

---

## Installation

### Inside a Moodle project (recommended)

```bash
composer require --dev kartinov/moodleartisan
```

### Globally via Composer

```bash
composer global require kartinov/moodleartisan
```

---

## Quick Start

### Interactive Wizard

```bash
vendor/bin/moodleartisan make:plugin
```

The wizard guides you through plugin type, short name, architecture profile (`layered` vs `minimal`), mode (`ssr`, `api`, `hybrid`), navigation hook, and copyright author (automatically seeded from your local `git config` or `.moodleartisan.json`).

### Non-Interactive / Scripted Examples

```bash
# Minimal local plugin following traditional Moodle conventions
vendor/bin/moodleartisan make:plugin --type=local --name=quicklink --profile=minimal --no-interaction

# Hybrid local plugin using Moodle External API (core/ajax) + AMD JS
vendor/bin/moodleartisan make:plugin --type=local --name=coursestats --mode=hybrid --transport=ajax --no-interaction

# Full-featured activity module with backup, events, completion, groups, and Behat
vendor/bin/moodleartisan make:plugin --type=mod --name=studyguide --mode=hybrid \
  --mod-features=backup,events,generator,completion,groups,reset,behat --no-interaction

# Moodle 4.5 LTS plugin compatible with PHP 8.1 and classic non-public/ layout
vendor/bin/moodleartisan make:plugin --type=local --name=legacybridge --moodle=4.5 --php=8.1 --property-style=explicit --no-interaction

# Multi-language scaffold with Portuguese (Brazil) and Spanish skeletons
vendor/bin/moodleartisan make:plugin --type=local --name=greeter --langs=en,pt_br,es --no-interaction

# Standalone ZIP export (no Moodle installation required)
vendor/bin/moodleartisan make:plugin --type=block --name=mywidget --zip=./mywidget.zip --no-interaction
```

---

## Incremental Sub-Generators (`make:*`)

All `make:*` commands locate your plugin automatically (or via `--path=<dir>`), support `--dry-run`, `--force`, and `--format=json`, and safely merge into existing `lang/en/*.php` and `db/*.php` files without overwriting custom code.

| Command | Generates / Updates |
|---|---|
| `make:service <component> <name>` | `classes/service/<name>_service.php` (+ optional PHPUnit test) |
| `make:dto <component> <name>` | `classes/dto/<name>_dto.php` |
| `make:presenter <component> <name>` | `classes/output/<name>_page.php` + `templates/<name>_page.mustache` |
| `make:route <component> <name>` | `classes/route/api/<name>_api.php` (REST v2) |
| `make:scope <component> <name>` | `classes/route/scope/<name>.php` + merges `lang/en/*.php` |
| `make:hook <component> <name>` | `classes/hook/<name>_listener.php` + safely appends `db/hooks.php` |
| `make:test <component> <name>` | `tests/<name>_test.php` (or `--route` for `route_testcase`) |
| `make:task <component> <name>` | `classes/task/<name>.php` (`--adhoc` optional) + `db/tasks.php` + lang |
| `make:event <component> <name>` | `classes/event/<name>.php` + lang |
| `make:observer <component> <name>` | `classes/<name>.php` + safely appends `db/events.php` |
| `make:external <component> <name>` | `classes/external/<name>.php` + safely appends `db/services.php` |
| `make:form <component> <name>` | `classes/form/<name>.php` (`\moodleform`) |
| `make:settings <component>` | `settings.php` + merges starter setting strings |
| `make:capability <component> <cap>` | Safely appends `db/access.php` + merges capability string |
| `make:upgrade <component>` | Creates `db/upgrade.php` or appends savepoint step (`--target-version`) |
| `make:generator <component>` | `tests/generator/lib.php` (`testing_module_generator` or `component_generator_base`) |
| `make:privacy <component>` | `classes/privacy/provider.php` (`--mode=null\|userdata`) + lang |
| `make:backup <component>` | `backup/moodle2/` task & stepslib classes for `mod` plugins |
| `make:report <component> <name>` | Report Builder entity + datasource + lang |

---

## Validation, Blueprints, and AI Agent Integration

### Static Validation

```bash
vendor/bin/moodleartisan validate public/mod/studyguide
vendor/bin/moodleartisan validate local_coursestats --strict --format=json
```

Checks `php -l`, `version.php`, `LICENSE`, Privacy API provider, alphabetically sorted `lang/en/*.php` (`pluginname` & `privacy:metadata`), GPL headers & `@package`, XML validity (`db/install.xml`), Mustache `@template` + `Example context (json)`, JSON files, AMD `src`/`build` pairing, `mod` `db/upgrade.php`, and contextual capability checks on `mod`/`report` REST routes.

### JSON Blueprints

Save and replay plugin configurations across teams or CI pipelines:

```bash
vendor/bin/moodleartisan make:plugin --type=mod --name=studyguide --save-blueprint=studyguide.blueprint.json --no-interaction
vendor/bin/moodleartisan make:plugin --blueprint=studyguide.blueprint.json --output=./out/studyguide --no-interaction
```

### MCP Server (`mcp:serve`)

Expose `list_types`, `scaffold_plugin`, `make_component`, and `validate_plugin` directly to MCP-compatible AI coding assistants over stdio:

```json
{
  "mcpServers": {
    "moodleartisan": {
      "command": "php",
      "args": ["vendor/bin/moodleartisan", "mcp:serve"]
    }
  }
}
```

### Project Configuration (`.moodleartisan.json`)

Create `.moodleartisan.json` at your Moodle root to store team defaults (falls back to `git config user.name` / `user.email`):

```json
{
    "author": "Your Name <you@example.com>",
    "vendor": "myorg",
    "default_profile": "layered",
    "default_transport": "rest",
    "with_tests": true,
    "with_composer": true,
    "with_ci": true,
    "with_agents": true
}
```

---

## How Does This Compare to `tool_pluginskel`?

[`moodle-tool_pluginskel`](https://github.com/mudrd8mz/moodle-tool_pluginskel) by David Mudrák is a long-standing, widely trusted Moodle plugin generator with deep YAML-driven support for classic Moodle plugin types and admin-UI generation inside Moodle.

**MoodleArtisan** complements rather than replaces `tool_pluginskel`:

| Capability | `tool_pluginskel` | `moodleartisan` |
|---|---|---|
| Runs as | Moodle admin tool plugin (Web UI & Moodle CLI) | Standalone Composer CLI (works with or without a Moodle install) |
| Primary workflow | Single-shot YAML recipe → full skeleton | Interactive wizard / JSON blueprint + 19 incremental `make:*` sub-generators that evolve existing plugins safely |
| Modern Moodle 5.x features | Classic Moodle APIs | Moodle 5.1/5.3 REST v2 Router, Hooks API, DI, Report Builder, plus Moodle 4.5 LTS + `core/ajax` External API |
| Architecture choices | Classic Moodle layout | Opt-in `minimal` or `layered` (Service / DTO / Presenter) profiles |
| AI agent & CI workflows | Manual | Embedded `AGENTS.md`, `validate` command, `--format=json`, `.github/workflows/moodle-ci.yml`, and `mcp:serve` |

Use whichever tool best fits your workflow — or combine them!

---

## License

GNU General Public License v3.0 or later ([LICENSE](./LICENSE)).
