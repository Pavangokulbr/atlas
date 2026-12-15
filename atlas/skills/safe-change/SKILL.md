---
name: safe-change
description: Rules for changing a live WordPress site safely through Atlas: backups, sandbox code, rollbacks, risky operations. Load before any write, PHP execution, plugin change or data change.
---

# Safe change on a live site

The site is live. Every change must be reversible, small and checked.

## Before you change anything

1. Call `atlas/agent-context`. If `sandbox.safe_mode` is true, fix that first.
2. Read before you write: `atlas/read-file` for files, `atlas/blocks-get-content` for pages.
3. **Copy `post_content` before editing an existing page.** Save the old markup (for example into a draft post or a file in `wp-content/atlas-sandbox/`) and note where it is. New pages need no copy.
4. Data changes made with `atlas/execute-php` (options, post meta, database rows) are not backed up for you. Export the old value first and keep it in your notes.

## Files

- Atlas backs up every file it writes, edits or deletes. `atlas/restore-backup` brings one back.
- Prefer `atlas/edit-file` (small replacements) over rewriting a whole file.
- Never edit core files, other plugins or a parent theme. Use a child theme or the sandbox.

## New PHP features go in the sandbox

- Put them in `wp-content/atlas-sandbox/<name>.php`. Atlas lints the file, loads it on every request and switches to safe mode if it crashes.
- **Hook your code into `plugins_loaded` or `init`; nothing runs at file top level.** Top-level code runs before WordPress is ready and can crash the whole site.
- After writing or enabling a sandbox file, call `atlas/agent-context` and check `sandbox.safe_mode`. If true, read `sandbox.crash`, fix or disable the named file, then check again.
- Keep one feature per file so one failure can be disabled alone.

## Changing existing content

- One page at a time. Make the change, open the page, compare with what you copied.
- Pass `expected_modified` to `atlas/blocks-write-content` so you do not overwrite an edit a person made after you read the page.
- Create a new layout and switch to it (Theme Builder) instead of editing the live one; keep the previous id for rollback.

## Never

- Print, store or send passwords, keys, tokens or the contents of wp-config.php.
- Delete content you did not create.
- Run bulk deletes or search-replace over the database without an export and a written count of what will change.
- Say "done" before running the checks in `verify-before-done`.

## If something breaks

1. Stop making changes.
2. Check `atlas/agent-context` for safe mode and the crash file.
3. Undo the last change: `atlas/restore-backup` for a file, your saved copy for content, the previous layout id for a template.
4. Purge caches with `atlas/purge-cache` and check the page again.
5. Tell the user what happened and what state the site is in now.
