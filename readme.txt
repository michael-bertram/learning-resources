=== Learning Resources ===
Contributors: michael-bertram
Tags: learning, lessons, tutorials, workshops, curriculum, education, structured data
Requires at least: 6.6
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 0.4.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Create structured learning resources, step-by-step tutorials and facilitated workshops, organised with a shared Modules taxonomy.

== Description ==

Learning Resources provides three distinct content types: hierarchical Learning Resources for curriculum content, Tutorials for structured step-by-step guides, and Workshops for facilitated sessions with dates, seats, recordings and materials. All three can be organised with Modules (learning paths), Levels and Topics.

Optional AI and agent features, switched on or off in Settings > Learning Resources: schema.org structured data, read-only abilities for the WordPress Abilities API (WordPress 6.9+), and an llms.txt index.

Workshop registration with a waitlist, attendance check-in and CSV export, plus a Learning reports screen: workshop numbers, learning-path progress and (optional, cookie-free) page statistics.

Insights remain standard WordPress posts. The plugin supplies content models and REST API metadata; frontend layouts are provided by the active theme or frontend application.

== Installation ==

1. Upload the plugin folder to the /wp-content/plugins/ directory.
2. Activate the plugin through the Plugins menu in WordPress.
3. Use Learning Resources, Tutorials and Workshops to create content.

== Upgrade Notice ==

= 0.4.0 =
Adds workshop registration and the Learning reports screen. Two database tables are created on the first page load after updating. Page statistics stay off until you turn them on.

= 0.3.0 =
Meta keys no longer start with an underscore. Values are migrated automatically, but any theme code or REST client using the old keys must be updated.

== REST API ==

* Learning Resources: /wp-json/wp/v2/learning-resources
* Tutorials: /wp-json/wp/v2/tutorials
* Workshops: /wp-json/wp/v2/workshops
* Modules: /wp-json/wp/v2/learning-modules
* Levels: /wp-json/wp/v2/learning-levels
* Topics: /wp-json/wp/v2/learning-topics

== Changelog ==

= 0.4.1 =
* Learning reports and Registrations screens redesigned to match the Intelligent Code dashboards: header, date range switcher, stat cards, a views chart, learning-path steps with the biggest drop highlighted, and ranked most-viewed pages.

= 0.4.0 =
* New Workshop Registration block: sign-up form that fills seats, then a waitlist; confirmation, waitlist and "place opened up" emails; cancel links.
* New Learning reports screen: workshops (registered, waitlist, attended, no-shows, how full), learning-path progress, most viewed content and a views trend.
* New Registrations screen with attendance check-in, cancel and CSV export.
* Optional, cookie-free page statistics (off by default).
* Registrant details are removed after a retention period; added personal data export and erase support and privacy policy text.
* Shows Intelligent Code Assistant's in-lesson numbers on the reports screen when that plugin is active.
* New read-only report abilities (editors only, counts only).

= 0.3.0 =
* Breaking: meta keys no longer start with an underscore so they work with block bindings. Existing values are migrated automatically.
* Add workshop date, end, timezone, status, seats, price and registration URL fields.
* Add tutorial key takeaways and reviewed-by fields.
* Add Levels and Topics taxonomies; Tutorials and Workshops support an Order field for lesson order inside a Module.
* Add the Tutorial Steps block with anchor ids.
* Add optional schema.org structured data, read-only Abilities API abilities and llms.txt, with a settings page.
* Add AGENTS.md and a WordPress-free test script.

= 0.2.0 =
* Add dedicated Tutorial and Workshop content types.
* Add REST-enabled structured metadata for tutorial steps and workshop sessions/materials.
* Share the Modules taxonomy across all plugin content types.
* Preserve the existing Learning Resources hierarchy and metadata.

= 0.1.0 =
* Initial release of the content model, taxonomy and REST-enabled metadata.
