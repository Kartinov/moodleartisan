# Moodle Artisan (`moodleartisan`)

[![CI](https://github.com/dkartinov/moodle-artisan/actions/workflows/ci.yml/badge.svg)](https://github.com/dkartinov/moodle-artisan/actions/workflows/ci.yml)
[![License: GPL-3.0-or-later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue.svg)](LICENSE)
[![PHP: ^8.3](https://img.shields.io/badge/php-%5E8.3-777bb4.svg)](composer.json)

Artisan-style standalone Composer CLI scaffolding framework for **Moodle 5.3+ LTS**.

Generates clean, opinionated, Moodle 5.3-native plugins with Laravel-inspired layering (`service` -> `dto` -> `output` presenter / REST v2 `route/api`), strict PHP 8.3+ types, PSR-11 `\core\di` wiring, null privacy providers, and an embedded `AGENTS.md` architecture rulebook inside every generated plugin.

> **Disclaimer:** *Moodle™* is a registered trademark of Moodle Pty Ltd. `dkartinov/moodle-artisan` is an independent, unofficial open-source developer tool and is not affiliated with, endorsed by, or sponsored by Moodle Pty Ltd.

---

## Requirements

- **PHP** `^8.3`
- **Composer** `^2.5`
- **Moodle** `5.3+` LTS (when writing directly into a Moodle repository; optional for `--output` and `--zip`)
- `ext-zip` (optional — only needed when exporting via `--zip`)

---

## Installation

### 1. Per-project (recommended)

Install directly inside your Moodle 5.3+ project root (or a plugin development workspace):

```bash
composer require dkartinov/moodle-artisan
vendor/bin/moodleartisan list
```

> **Tip for Moodle core upgrades:** Because Moodle tracks its root `composer.json` and `composer.lock`, committing the `dkartinov/moodle-artisan` requirement is straightforward, though major Moodle upgrades can occasionally touch `composer.lock`. If that happens, run `git checkout --theirs composer.lock && composer require dkartinov/moodle-artisan` to re-merge cleanly.

### 2. Per-project dev dependency

```bash
composer require --dev dkartinov/moodle-artisan
vendor/bin/moodleartisan list
```

### 3. Global Composer CLI

```bash
composer global require dkartinov/moodle-artisan
moodleartisan list
```

*(Ensure Composer's global `vendor/bin` directory is on your `PATH`.)*

---

## Supported Plugin Types

### Tier 1 — Full First-Class Generators (Main 6 Types)

| Type | Moodle 5.3 Directory | Default Mode | Highlights |
| --- | --- | --- | --- |
| `local` | `public/local/<name>/` | `hybrid` | System page, capability, optional `--nav` primary navigation hook (`core\hook\navigation\primary_extend`), REST v2 API + `fetch()` |
| `block` | `public/blocks/<name>/` | `hybrid` | `block_<name>`, `addinstance` + `myaddinstance` capabilities, templatable widget, REST v2 API |
| `theme` | `public/theme/<name>/` | `none` | **Boost** child theme (sole core theme in Moodle 5.3+), `scss/pre.scss` & `scss/post.scss` callbacks |
| `mod` | `public/mod/<name>/` | `ssr` | XMLDB `db/install.xml`, thin `lib.php` delegating to `instance_service` + `instance_dto`, `mod_form.php`, `view.php`, `index.php`, `monologo.svg`, prefix-less `lang/en/<name>.php` |
| `tool` | `public/admin/tool/<name>/` | `hybrid` | Site administration external page (`settings.php`), `admin_externalpage_setup()`, capability, presenter, REST v2 API |
| `report` | `public/report/<name>/` | `ssr` | Course report page, `report_<name>_extend_navigation_course()` hook, `RISK_PERSONAL` course capability |

### Tier 3 — Generic Fallback (All Remaining Core & Subplugin Types)

Reads `<moodle-root>/lib/components.json` and `public/.../db/subplugins.json` dynamically (with a built-in 45-type Moodle 5.3 fallback map when run outside a Moodle checkout) to scaffold valid boilerplate for all remaining 39 active core plugin types plus installed subplugins (`assignsubmission`, `tiny`, `mfa`, etc.).

Run `vendor/bin/moodleartisan list:types --subplugins` to inspect every discovered type.

---

## Architecture of Generated Plugins

```text
HTTP Request / Page Load                 REST v2 API Request
        │                                        │
        ▼                                        ▼
  index.php / view.php                 classes/route/api/*_api.php
  (require_login + capability)         (#[route], #[unscoped_resource])
        │                                        │
        └──────────────► \core\di::get() ◄───────┘
                                │
                                ▼
                    classes/service/*_service.php
                    (injected \moodle_database,
                     single source of truth)
                                │
                                ▼
                    classes/dto/*_dto.php
                    (final readonly class)
                       ┌────────┴────────┐
                       ▼                 ▼
        classes/output/*_page.php    payload_response
        (renderable, templatable)    (JSON envelope)
                       │
                       ▼
        templates/*.mustache
        (scoped CSS + {{#js}} fetch)
```

Every generated plugin also ships with an **`AGENTS.md`** file documenting Moodle 5.3 conventions, layering rules, forbidden shortcuts, and verification commands so AI coding assistants stay aligned with your architecture.

---

## CLI Reference

### Discover plugin types

```bash
vendor/bin/moodleartisan list:types
vendor/bin/moodleartisan list:types --subplugins
vendor/bin/moodleartisan list:types --tier=tier1
vendor/bin/moodleartisan list:types --json
```

### Scaffold a new plugin (`make:plugin`)

Interactive wizard:

```bash
vendor/bin/moodleartisan make:plugin
```

Non-interactive flags:

```bash
vendor/bin/moodleartisan make:plugin \
  --type=local \
  --name=inventory \
  --title="Inventory Manager" \
  --mode=hybrid \
  --nav \
  --with-tests \
  --with-composer \
  --author="Dimche Kartinov <dimchekartinov@gmail.com>" \
  --vendor=dkartinov
```

Output modes:

| Option | Behavior |
| --- | --- |
| *(default)* | Auto-detects Moodle 5.3+ root upward from CWD and writes into `public/<type-dir>/<name>/` |
| `--moodle-root=<path>` | Explicit path to Moodle 5.3+ checkout |
| `--output=<dir>` (`-o`) | Standalone directory — works with **no** Moodle installation present |
| `--zip=<file.zip>` | Exports a Moodle-installable `<name>/version.php` ZIP archive |
| `--dry-run` | Previews every planned file without touching disk |
| `--force` (`-f`) | Overwrites an existing target directory or ZIP file |

### Incremental component generators (`make:*`)

Add new layered components inside an existing plugin without regenerating the plugin:

```bash
# Domain service (+ matching PHPUnit test by default; pass --no-with-test to skip)
vendor/bin/moodleartisan make:service local_inventory order

# Immutable readonly DTO
vendor/bin/moodleartisan make:dto local_inventory order

# Moodle 5.3 REST v2 route controller
vendor/bin/moodleartisan make:route local_inventory orders --method=GET --route-path=/orders
vendor/bin/moodleartisan make:route local_inventory orders --method=POST --scoped=write --capability=local/inventory:view

# OAuth2 API scope class
vendor/bin/moodleartisan make:scope local_inventory write

# Output presenter (renderable + templatable) and Mustache template
vendor/bin/moodleartisan make:presenter local_inventory order_list

# Hook listener class (creates db/hooks.php only if missing; never overwrites an existing db/hooks.php)
vendor/bin/moodleartisan make:hook local_inventory course_updated

# PHPUnit test (or --route to extend core\router\route_testcase)
vendor/bin/moodleartisan make:test local_inventory order_calculator
vendor/bin/moodleartisan make:test local_inventory orders_api --route
```

All `make:*` commands support `--path=<plugin-dir>`, `--moodle-root=<path>`, `--author="..."`, `--dry-run`, and `--force`.

---

## Optional Project Configuration (`.moodle-artisan.json`)

Place a `.moodle-artisan.json` file in your Moodle root or current working directory to set defaults:

```json
{
  "author": "Dimche Kartinov <dimchekartinov@gmail.com>",
  "vendor": "dkartinov"
}
```

---

## Activating Generated Plugins in Moodle 5.3+

```bash
php admin/cli/upgrade.php --non-interactive
php admin/cli/purge_caches.php

# For Boost child themes, verify SCSS compilation:
php admin/cli/build_theme_css.php --themes=<name>
```

To safely remove a plugin later, always uninstall it from the database **before** deleting its directory:

```bash
php admin/cli/uninstall_plugins.php --plugins=<type>_<name> --run
rm -rf public/<type-dir>/<name>
php admin/cli/purge_caches.php
```

---

## Development & Quality Checks

```bash
composer install
composer check   # composer validate --strict + PHPStan level 8 + PHPUnit 11
```

---

## Author & License

- **Author:** Dimche Kartinov `<dimchekartinov@gmail.com>`
- **License:** [GPL-3.0-or-later](LICENSE) (matching Moodle core)
