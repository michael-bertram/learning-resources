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

## Installation

1. Copy this repository into `wp-content/plugins/learning-resources`.
2. Activate Learning Resources in WordPress.
3. Use the Learning Resources, Tutorials and Workshops menus in the dashboard.
4. Assign content to Modules, Levels and Topics.

## Upgrading to 0.3.0

Meta keys lost their leading underscore (for example `_tutorial_duration` is now `tutorial_duration`). Existing values are copied to the new keys automatically on the first page load after the update. Any theme code or REST client that reads or writes the old keys must be updated.

## Development

Requires WordPress 6.6+ and PHP 7.4+. See `AGENTS.md` for repository conventions and the checks to run. The plugin does not impose front-end templates, so a theme or front-end application builds the Tutorial, Workshop and Learning Path experiences.
