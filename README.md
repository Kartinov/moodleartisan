<h1 align="center">Moodle Artisan</h1>

<p align="center">
  <strong>Scaffold clean Moodle 5.3+ plugins in seconds.</strong><br>
  Everything you need to start building — zero boilerplate, zero lock-in.
</p>

<p align="center">
  <a href="https://github.com/dkartinov/moodle-artisan/actions/workflows/ci.yml"><img src="https://github.com/dkartinov/moodle-artisan/actions/workflows/ci.yml/badge.svg" alt="CI Status"></a>
  <a href="composer.json"><img src="https://img.shields.io/badge/PHP-%5E8.3-777BB4?style=flat" alt="PHP 8.3+"></a>
  <a href="composer.json"><img src="https://img.shields.io/badge/Moodle-5.3%2B%20LTS-F98012?style=flat" alt="Moodle 5.3+ LTS"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/License-GPL--3.0--or--later-blue?style=flat" alt="License"></a>
</p>

<p align="center">
  <a href="#quick-start">Quick Start</a> &middot;
  <a href="#plugin-types">Plugin Types</a> &middot;
  <a href="#commands">Commands</a> &middot;
  <a href="#architecture">Architecture</a> &middot;
  <a href="#contributing">Contributing</a>
</p>

---

## Why Moodle Artisan?

Building a Moodle plugin shouldn't start with copying old folders and wiring the same files by hand. Moodle Artisan brings the simplicity of Laravel Artisan to **Moodle 5.3+ LTS**:

- **The structure you know.** Services, readonly DTOs, presenters, Mustache templates, and REST v2 routes — cleanly separated from the first file.
- **100% native Moodle.** Generated plugins rely only on Moodle 5.3 core (`\core\di`, REST v2 router, Hooks API, Privacy API). Remove the CLI anytime with zero runtime impact.
- **Ready for AI agents.** Every plugin includes an `AGENTS.md` rulebook documenting its conventions, boundaries, and CLI checks.
- **Fast and focused.** One interactive wizard for the 6 main plugin types, plus incremental `make:*` generators as your plugin grows.

---

## Quick Start

**Requirements:** PHP `8.3+`, Composer `2.5+`, Moodle `5.3+ LTS` *(optional for `--output` and `--zip`)*.

**1. Install** in your Moodle root:

```bash
composer require dkartinov/moodle-artisan
```

**2. Run the wizard:**

```bash
vendor/bin/moodleartisan make:plugin
```

**3. Activate in Moodle:**

```bash
php admin/cli/upgrade.php --non-interactive
php admin/cli/purge_caches.php
```

<details>
<summary><strong>Preview the interactive wizard</strong></summary>

```text
moodle-artisan — Moodle 5.3+ Plugin Generator
=============================================

 Moodle root: /var/www/moodle (5.3.2)

Select plugin type [local]:
  [0] local  — General-purpose plugin (custom pages, hooks, APIs)
  [1] block  — Dashboard or course sidebar widget
  [2] theme  — Boost child theme (custom SCSS and styling)
  [3] mod    — Course activity module (own DB table, shown in activity chooser)
  [4] tool   — Admin tool page (under Site administration -> General)
  [5] report — Course or site report (under Course -> Reports)

 Enter number or name [0]:
 > 0

 Short plugin name (lowercase letters, digits, single underscores):
 > inventory

Select architecture mode [hybrid]:
  [0] ssr    — Server-rendered pages only (PHP + Mustache templates, no REST API)
  [1] api    — REST v2 JSON API focused (/api/rest/v2/<component>/...)
  [2] hybrid — Both server-rendered pages AND REST v2 JSON API (recommended)

 Enter number or name [2]:
 > 2

 Primary Navigation is Moodle's top menu bar (Home, Dashboard, My courses, Site administration).
 Choose "yes" to generate db/hooks.php + classes/hook_listener.php and show a link there for authorized users.

 Add a link to Primary Navigation? (yes/no) [yes]:
 > yes

 [OK] Scaffolded local_inventory (TIER1, mode: hybrid)
```

</details>

<details>
<summary><strong>Other install options (dev, global, upgrade tip)</strong></summary>

**Dev dependency:**
```bash
composer require --dev dkartinov/moodle-artisan
vendor/bin/moodleartisan list
```

**Global CLI:**
```bash
composer global require dkartinov/moodle-artisan
moodleartisan list
```

**Moodle core upgrade tip:** Moodle tracks `composer.json` and `composer.lock`. If a core upgrade causes a lockfile conflict, re-apply cleanly:
```bash
git checkout --theirs composer.lock && composer require dkartinov/moodle-artisan
```

</details>

---

## Plugin Types

Pick any of the **6 main plugin types** in the wizard:

| # | Type | Location | What you get |
| :-: | :--- | :--- | :--- |
| `0` | **`local`** | `public/local/<name>` | Custom page, capability, optional top menu bar link (`db/hooks.php`), REST v2 API |
| `1` | **`block`** | `public/blocks/<name>` | Dashboard/course widget, `addinstance` + `myaddinstance` capabilities, REST v2 API |
| `2` | **`theme`** | `public/theme/<name>` | Boost child theme with `scss/pre.scss` and `scss/post.scss` callbacks |
| `3` | **`mod`** | `public/mod/<name>` | Activity module, XMLDB `install.xml`, thin `lib.php`, CRUD service, `mod_form.php`, `monologo.svg` |
| `4` | **`tool`** | `public/admin/tool/<name>` | Admin page under *Site administration → General*, capability, REST v2 API |
| `5` | **`report`** | `public/report/<name>` | Course report with navigation hook under *Course → Reports* |

<details>
<summary><strong>Copy-paste one-liners for all 6 types</strong></summary>

```bash
# 0. Local plugin (with top menu link + REST v2 API)
vendor/bin/moodleartisan make:plugin --type=local --name=inventory --title="Inventory" --mode=hybrid --nav

# 1. Block plugin
vendor/bin/moodleartisan make:plugin --type=block --name=quickstats --title="Quick Stats" --mode=hybrid

# 2. Boost child theme (verify CSS: php admin/cli/build_theme_css.php --themes=campus)
vendor/bin/moodleartisan make:plugin --type=theme --name=campus --title="Campus Theme" --mode=none

# 3. Activity module (lowercase letters & digits only — no underscores)
vendor/bin/moodleartisan make:plugin --type=mod --name=flashcards --title="Flashcards" --mode=ssr

# 4. Admin tool
vendor/bin/moodleartisan make:plugin --type=tool --name=bulksync --title="Bulk Sync" --mode=hybrid

# 5. Course report
vendor/bin/moodleartisan make:plugin --type=report --name=health --title="Course Health" --mode=ssr
```

</details>

<details>
<summary><strong>Need another Moodle plugin or subplugin type?</strong></summary>

Moodle Artisan also discovers all remaining **39 active Moodle 5.3 core types** and installed **subplugins** (`assignsubmission`, `tiny`, `factor`, etc.) via `lib/components.json`.

```bash
# List every discovered type
vendor/bin/moodleartisan list:types --subplugins

# Scaffold any type via --type
vendor/bin/moodleartisan make:plugin --type=auth --name=customsso --mode=none
```

</details>

---

## Commands

Start with `make:plugin`, then add pieces as your plugin grows.

| Command | Creates |
| :--- | :--- |
| `make:plugin` | Full plugin scaffold (interactive wizard or flags) |
| `make:service` | Domain service in `classes/service/` (+ PHPUnit test) |
| `make:dto` | Immutable `readonly` DTO in `classes/dto/` |
| `make:route` | Moodle 5.3 REST v2 API controller in `classes/route/api/` |
| `make:scope` | OAuth2 API scope in `classes/route/scope/` |
| `make:presenter` | Output presenter in `classes/output/` + Mustache template |
| `make:hook` | Hook listener class *(never overwrites an existing `db/hooks.php`)* |
| `make:test` | PHPUnit test (`--route` for REST v2 API tests) |
| `list:types` | All supported plugin & subplugin types (`--json`, `--tier=tier1`) |

<details>
<summary><strong>Examples for incremental <code>make:*</code> commands</strong></summary>

```bash
vendor/bin/moodleartisan make:service   local_inventory order
vendor/bin/moodleartisan make:dto       local_inventory order
vendor/bin/moodleartisan make:scope     local_inventory read_orders
vendor/bin/moodleartisan make:route     local_inventory orders --method=GET --route-path=/orders
vendor/bin/moodleartisan make:presenter local_inventory order_list
vendor/bin/moodleartisan make:hook      local_inventory course_updated
vendor/bin/moodleartisan make:test      local_inventory calculator
vendor/bin/moodleartisan make:test      local_inventory orders_api --route
```

All `make:*` commands accept `--path=<dir>`, `--moodle-root=<path>`, `--author="..."`, `--dry-run`, and `--force`.

</details>

<details>
<summary><strong>Output flags (standalone folder, ZIP export, dry run)</strong></summary>

| Flag | What it does |
| :--- | :--- |
| `--dry-run` | Preview files without writing anything |
| `--output=<dir>` | Generate into any folder — no Moodle install needed |
| `--zip=<file.zip>` | Export a Moodle-installable `<name>/version.php` ZIP *(requires `ext-zip`)* |
| `--moodle-root=<path>` | Target a specific Moodle 5.3+ directory |
| `--force` | Overwrite existing files |

</details>

<details>
<summary><strong>Default config (<code>.moodle-artisan.json</code>)</strong></summary>

Drop a `.moodle-artisan.json` file in your home directory, Moodle root, or working directory so you don't repeat `--author` and `--vendor`:

```json
{
  "author": "Your Name <you@example.com>",
  "vendor": "yourvendor"
}
```

</details>

<details>
<summary><strong>Safely removing a generated plugin</strong></summary>

Always uninstall from Moodle's database **before** deleting the folder:

```bash
php admin/cli/uninstall_plugins.php --plugins=local_inventory --run
rm -rf public/local/inventory
php admin/cli/purge_caches.php
```

</details>

---

## Architecture

Every layered plugin follows one predictable flow — whether a request comes from a browser page or a REST v2 API call:

```mermaid
flowchart LR
    A["Page (index.php / view.php)"] --> C["Domain Service (core di)"]
    B["REST v2 Route (#[route])"] --> C
    C --> D["Readonly DTO"]
    D --> E["Presenter + Mustache"]
    D --> F["JSON payload_response"]
```

**Architecture modes:**
- **`ssr`** — Server-rendered PHP + Mustache pages only.
- **`api`** — Focused on REST v2 JSON endpoints (`/api/rest/v2/<component>/...`).
- **`hybrid`** — Both server-rendered pages and REST v2 JSON API *(recommended)*.
- **`none`** — Minimal boilerplate without a service or API layer *(used for themes)*.

---

## Contributing

Contributions are welcome — see [CONTRIBUTING.md](CONTRIBUTING.md) and [CHANGELOG.md](CHANGELOG.md).

```bash
composer install
composer run check   # validate --strict, PHPStan (level 8), PHPUnit 11
```

## License

Moodle Artisan is open-source software licensed under the [GPL-3.0-or-later](LICENSE) license, created by **Dimche Kartinov** (`dimchekartinov@gmail.com`).

<sub><em>Moodle™ is a registered trademark of Moodle Pty Ltd. This is an independent, unofficial open-source developer tool and is not affiliated with or endorsed by Moodle Pty Ltd.</em></sub>
