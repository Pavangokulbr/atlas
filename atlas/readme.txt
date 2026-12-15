=== Atlas ===
Contributors: pavangokulbr
Requires at least: 6.9
Requires PHP: 8.1
Stable tag: 0.3.2
License: GPL-2.0-or-later

Senior WordPress manager for coding agents over MCP. Safe file, PHP and WP-CLI tools with backups and an audit log.

== Description ==

Atlas lets a desktop coding agent (Claude Code, Cursor, Codex and other MCP clients) work on this WordPress site through an MCP endpoint at /wp-json/mcp/atlas. The agent can run PHP and WP-CLI, read and change files, upload media and purge caches.

Safety is built into every tool:

* Atlas is off until an administrator switches it on, and it switches itself off if the site's address changes.
* Only administrators can use it, each with their own Application Password.
* Every call is recorded under Atlas > Activity.
* Every file Atlas writes, edits or deletes is backed up first and can be restored.
* PHP is syntax-checked before it is written or run.
* Agent-written plugins live in wp-content/atlas-sandbox/. A plugin that breaks while loading puts the sandbox in safe mode instead of taking the site down.

Atlas makes no calls to outside servers.

== Installation ==

1. Upload the release ZIP under Plugins > Add New > Upload Plugin and activate it. Do not use a source-code download: it lacks the bundled libraries.
2. Open Atlas > Connect, switch Atlas on, and follow the steps for your coding agent.

== Uninstall ==

Deleting Atlas removes its activity table and settings. The sandbox folder (site features) and the backups folder are kept.

== Changelog ==

= 0.3.2 =
* Fix: connecting failed with "Handler error occurred" on sites where PHP notices become errors (seen with another plugin's adapter on PHP 8.5). Atlas set a property on the adapter's immutable initialize result; it now rebuilds the result through the schema, so the site instructions also reach the agent.

= 0.3.1 =
* Fix: Atlas no longer builds its MCP server from other plugins' resource and prompt abilities, so a plugin that registers a malformed ability (seen with another plugin) cannot break the connection. Agents still reach other plugins' abilities as tools through Atlas > Abilities.
* The adapter now logs the real error behind a generic "Handler error occurred" to the PHP error log.

= 0.3.0 =
* New: Abilities Hub (Atlas > Abilities). Lists every ability registered on the site, including those from other plugins, and lets an administrator choose which ones agents can use. Atlas abilities are on by default and can be switched off. Abilities from other plugins are off until switched on, keep their own permission checks, and are logged under Atlas > Activity.

= 0.2.1 =
* Fix: clients that omit the MCP-Protocol-Version header after initialize (for example VS Code, or behind a proxy that drops it) no longer get a 400 error.
* New built-in skill: divi5-site-playbook (11 built-in skills).

= 0.2.0 =
* 10 built-in skills, including custom-theme-build, php-compatibility-check, skill-creator and atlas-design.
* Team instructions.
* Per-site design system with Divi global colour sync and check-design.
* Block validator.
* Gutenberg and Divi content abilities, and Theme Builder abilities.
* Redesigned Connect screen with an editor (Claude Code, Cursor, GitHub Copilot) by scope picker. Snippets keep secrets out of committed files.
