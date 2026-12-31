# AGENTS.md

Guidance for AI coding agents working on this repository. Humans: see README.md.

## What this is

A WordPress plugin that owns the **content model** for a learning site: Learning Resources, Tutorials, Workshops, and the Modules, Levels and Topics taxonomies. It has no front-end layouts. A block theme (or headless app) presents the content. It also ships an optional AI module (JSON-LD, Abilities API, llms.txt).

## Layout

- `learning-resources.php`: bootstrap, version constant, activation hooks.
- `includes/post-types.php`, `tutorials-workshops.php`, `taxonomies.php`, `meta.php`: content model.
- `includes/migrations.php`: upgrade routines. Runs on `init` at priority 20 when the stored version is lower.
- `includes/helpers.php`: small shared functions (step anchors, term names, one-line text).
- `includes/editor.php` + `assets/js/editor-panels.js`: Gutenberg sidebar panels (plain JS, no build step).
- `blocks/tutorial-steps/`: dynamic block that renders the `tutorial_steps` meta.
- `includes/ai/`: optional features, each switchable in Settings > Learning Resources.
- `includes/reports/`: workshop registration (`registrations.php`), cookie-free page statistics (`tracking.php` + `assets/js/track.js`), the Learning reports and Registrations screens (`admin.php`, styled by `assets/css/reports-admin.css` to match the Intelligent Code dashboards), report abilities, and WordPress-free helpers in `pure.php`. Tables: `{prefix}lr_registrations`, `{prefix}lr_daily_stats`, created by `learning_resources_reports_install()`; bump `LEARNING_RESOURCES_REPORTS_DB` when the schema changes.
- `blocks/workshop-register/`: the public registration form (dynamic block, plain-JS view script).
- `tests/pure-functions-test.php`: WordPress-free checks for sanitizers, price parsing and anchors.

## Rules that matter

- **Meta keys never start with an underscore.** Protected keys cannot be used with block bindings, which themes use. Register every field with `show_in_rest` set to true.
- **Changing or renaming a stored field needs a migration** in `includes/migrations.php`, a version bump, and a README and readme.txt update. Themes and REST clients depend on these keys.
- **Lesson order inside a Module is `menu_order`** (the `page-attributes` support), not a meta field.
- **Workshop start and end are local `YYYY-MM-DDTHH:MM` strings** interpreted in `workshop_timezone`, so they sort and compare as strings.
- **Public output only.** Anything the AI module exposes (JSON-LD, abilities, llms.txt) must be published and not password protected.
- **Abilities are read-only.** Do not register abilities that change data without an explicit request and proper `permission_callback` checks.
- **Defer to SEO plugins.** `BlogPosting` data is skipped when a known SEO plugin is active. Tutorials and workshops still get LearningResource, HowTo and Event data because SEO plugins do not produce those.
- **Guard newer WordPress APIs.** The plugin supports WordPress 6.6+. Use `function_exists()` for the Abilities API (6.9+) and similar.
- **In-lesson engagement belongs to Intelligent Code Assistant.** Do not add tracking for code-block interactions, drop-off inside a lesson or content gaps here; read ICA's summaries when it is active.
- **Registrant data is personal data.** Keep it out of abilities, logs and REST responses; keep the retention clean-up and privacy exporter/eraser working.
- **Page statistics store totals only** and stay off by default. No cookies, IP addresses or visitor IDs.
- Prefix all functions `learning_resources_`, use the `learning-resources` text domain, escape on output, and sanitize on input.
- No build step: keep JavaScript as plain files using the `wp` global.

## Checks to run before committing

```
find . -name '*.php' -not -path './.git/*' -exec php -l {} \;
node --check assets/js/editor-panels.js
node --check blocks/tutorial-steps/editor.js
node --check blocks/workshop-register/editor.js
node --check blocks/workshop-register/view.js
node --check assets/js/track.js
php tests/pure-functions-test.php
```

There is no automated WordPress integration test yet. If you change queries, migrations or hooks, say plainly in the PR that it was not run inside WordPress.
