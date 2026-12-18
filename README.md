# Learning Resources

A WordPress plugin for structured learning content. It keeps curriculum resources, step-by-step tutorials and facilitated workshops as distinct content experiences, organised with shared Modules (learning paths), Levels and Topics. It can also publish structured data and read-only abilities so AI tools can use that content.

## Content types

- **Learning Resources** (`learning_resource`): hierarchical curriculum content such as lessons, sub-lessons, topics, exercises and assessments.
- **Tutorials** (`tutorial`): standalone, step-by-step guides.
- **Workshops** (`workshop`): standalone facilitated learning experiences with a date, format, seats and registration details.
- **Insights** remain ordinary WordPress posts and are not changed by this plugin.

## Taxonomies

- **Modules** (`learning_module`, hierarchical): used as learning paths. Order lessons inside a Module with the **Order** field (`menu_order`) on each tutorial or workshop.
- **Levels** (`learning_level`): Beginner, Intermediate and Advanced are created on activation and upgrade.
- **Topics** (`learning_topic`): free-form tags such as Web or Databases.

All three apply to Learning Resources, Tutorials and Workshops.

## Fields

Fields are registered post meta with REST support, and none start with an underscore, so a block theme can show them with block bindings (`core/post-meta`).

| Type | Fields |
| --- | --- |
| Tutorial | `tutorial_intro`, `tutorial_duration` (minutes), `tutorial_reviewed_by`, `tutorial_key_takeaways`, `tutorial_prerequisites`, `tutorial_outcomes`, `tutorial_steps` |
| Workshop | `workshop_start`, `workshop_end` (local `YYYY-MM-DDTHH:MM`), `workshop_timezone` (IANA, e.g. `Europe/London`), `workshop_status` (`open`, `waitlist`, `closed`, `cancelled`), `workshop_seats_total`, `workshop_seats_remaining`, `workshop_price`, `workshop_registration_url`, `workshop_format`, `workshop_venue`, `workshop_facilitator_name`, `workshop_facilitator_bio`, `workshop_sessions`, `workshop_materials` |
| Learning Resource | `learning_resource_type`, `learning_resource_duration`, `learning_resource_difficulty`, `learning_resource_objectives` |

"Last updated" comes from the post's modified date. Tutorial and workshop fields are edited in the **Tutorial Details** and **Workshop Details** sidebar panels.

## Blocks

**Tutorial Steps** (`learning-resources/tutorial-steps`) renders a tutorial's steps as sections with a heading, instructions, an optional code example and a stable anchor id such as `step-2-sign-a-token`. Put it in a theme's single Tutorial template, after or instead of the post content.

**Workshop Registration** (`learning-resources/workshop-register`) is a sign-up form for the current workshop. It fills seats first (`workshop_seats_total`, with `workshop_seats_remaining` kept up to date), then adds people to a waitlist. If the workshop has a `workshop_registration_url`, the block shows a link to it instead. Works without JavaScript; with it, the form submits in place.

## REST API

- Learning Resources: `/wp-json/wp/v2/learning-resources`
- Tutorials: `/wp-json/wp/v2/tutorials`
- Workshops: `/wp-json/wp/v2/workshops`
- Modules: `/wp-json/wp/v2/learning-modules`
- Levels: `/wp-json/wp/v2/learning-levels`
- Topics: `/wp-json/wp/v2/learning-topics`

Custom metadata is in each item's `meta` field. Updating metadata requires an authenticated user who can edit the post.

## AI and agent features (optional)

Switch each on or off under **Settings > Learning Resources**. Only published, non-password-protected content is exposed.

- **Structured data** (on by default): schema.org JSON-LD in `<head>`. Tutorials are `LearningResource` and `HowTo`, workshops are `Event`, and posts are `BlogPosting` unless an SEO plugin is active. Filter with `learning_resources_schema`.
- **Abilities API** (on by default, needs WordPress 6.9+): read-only abilities `learning-resources/list-workshops`, `learning-resources/search-tutorials` and `learning-resources/get-learning-path`. With the MCP Adapter plugin, AI clients can discover and call them.
- **llms.txt** (off by default): a Markdown index of learning paths, tutorials, upcoming workshops and recent posts at `/llms.txt`.

## Workshop registration and reports

- **Registration**: registrants get a confirmation email with a cancel link (the link opens a confirmation page, so mail scanners cannot cancel by visiting it). When a registered person cancels, the first person on the waitlist gets the seat and an email. When a workshop fills, its status moves from `open` to `waitlist`, and back when a seat frees up. Public sign-ups are protected by validation, a honeypot field and rate limiting, not a nonce, because workshop pages are usually served from a page cache.
- **Learning reports** (dashboard menu): workshops (seats, registered, waitlist, attended, no-shows, how full), learning-path progress (for each Module, how many people go straight on from one lesson to the next, with the biggest drop highlighted), most viewed content and a views-per-day trend. **Registrations** lists people per workshop, with attendance check-in, cancel and CSV export.
- **Page statistics** (off by default, Settings > Learning Resources): one anonymous ping per view of a tutorial, workshop or post. No cookies; only daily totals are stored (`{prefix}lr_daily_stats`); Do Not Track and Global Privacy Control are respected; logged-in editors and bots are not counted. Learning-path progress uses the same-site referrer, so no visitor IDs are needed.
- **Privacy**: registrant names and emails (`{prefix}lr_registrations`) are removed a set number of days after the workshop (default 180). Registrations appear in WordPress's Export and Erase Personal Data tools, and suggested privacy policy text is added.
- **Intelligent Code Assistant**: when it is active, the reports screen shows its in-lesson numbers (explanations, questions, completions) and links to its Reader Insights, rather than tracking the same things twice.
- **Abilities** (with the Abilities API setting on): `learning-resources/workshop-registration-summary`, `learning-resources/learning-path-progress` and `learning-resources/content-views`. These return counts only and need the reports capability (`edit_others_posts`, filterable with `learning_resources_reports_capability`).
- REST: `POST /wp-json/learning-resources/v1/workshops/{id}/registrations` (public sign-up) and `POST /wp-json/learning-resources/v1/hit` (page-view ping).
- Hooks: `learning_resources_registration_created`, `learning_resources_registration_cancelled`, filters `learning_resources_registration_email`, `learning_resources_registration_rate_limit`, `learning_resources_reports_post_types`, `learning_resources_reports_tracking_enabled`.

## Installation

1. Copy this repository into `wp-content/plugins/learning-resources`.
2. Activate Learning Resources in WordPress.
3. Use the Learning Resources, Tutorials and Workshops menus in the dashboard.
4. Assign content to Modules, Levels and Topics.

## Upgrading to 0.3.0

Meta keys lost their leading underscore (for example `_tutorial_duration` is now `tutorial_duration`). Existing values are copied to the new keys automatically on the first page load after the update. Any theme code or REST client that reads or writes the old keys must be updated.

## Development

Requires WordPress 6.6+ and PHP 7.4+. See `AGENTS.md` for repository conventions and the checks to run. The plugin does not impose front-end templates, so a theme or front-end application builds the Tutorial, Workshop and Learning Path experiences.
