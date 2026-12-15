---
name: custom-theme-build
description: Build or edit a custom WordPress theme safely through Atlas: child theme first, theme.json, templates and parts, enqueue, rollback. Use for any theme file work; never edit a parent theme.
---

# Custom theme build

Theme files run on every page. A syntax error in `functions.php` takes the whole site down. Load `safe-change` and `verify-before-done` too.

## Rules

- **Never edit a parent theme, core or another plugin.** Updates erase the change. Create a child theme (`wp-content/themes/<parent>-child/`) or a new theme.
- Call `atlas/agent-context` first: read `theme.name`, `theme.template`, `theme.parent`, `site.php_version`, `builders`. On a Divi 5 site, pages are built with Divi (`divi5-native`); do not rebuild them as theme templates.
- Check the design record with `atlas/get-design`. Use its colours, fonts and sizes in `theme.json` and CSS (see `atlas-design`).

## Files

| File | Rule |
|---|---|
| `style.css` | Header comment only: `Theme Name`, `Template: <parent folder>` for a child, `Version`. Styles go in enqueued files. |
| `functions.php` | Hooks only. Nothing runs at file top level. Enqueue with `wp_enqueue_scripts`, not `<link>` tags. |
| `theme.json` | Palette, font sizes, spacing and layout as presets. Valid JSON, no comments, no trailing commas. |
| `templates/*.html`, `parts/*.html` | Block themes: block markup. Reference parts with `core/template-part`. |
| `*.php` templates | Classic themes only. Copy the parent file, change the minimum. |

## Workflow

1. Read the parent: `atlas/list-directory` on `wp-content/themes/<parent>/`, then `atlas/read-file` on the files you will override.
2. Create the child with `atlas/write-file`. One file at a time, smallest working version first (`style.css` header, then `functions.php`).
3. **Validate before write.** `atlas/write-file` and `atlas/edit-file` syntax-check PHP and refuse code that does not parse. Prefer `atlas/edit-file` for small changes. Check `theme.json` and template markup yourself before writing: balanced block comments, valid JSON.
4. Activate the child only after every file is written: `atlas/run-wp-cli` with `["theme","activate","<slug>"]`. Note the previous theme slug first.
5. **Verify after.** `atlas/purge-cache`, load the home page, a post, an archive and a 404 with `?cb=<timestamp>`. Run `verify-before-done`. Check `atlas/agent-context` for `sandbox.safe_mode`.

## Rollback

- File: `atlas/restore-backup` (list with the path, restore by id). Atlas backs up every file it writes or deletes.
- Theme: activate the previous theme slug with `atlas/run-wp-cli`. The child folder stays; delete it only if you created it.
- Prefer small steps so each rollback is one file.

## Never

- Copy the whole parent theme into the child. Override only what you change.
- Put secrets, API keys or absolute server paths in theme files.
- Use `atlas/delete-file` on theme files you did not create.
