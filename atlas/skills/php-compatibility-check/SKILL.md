---
name: php-compatibility-check
description: Check plugin, theme or custom PHP for compatibility with the site's PHP version before and after a change. Use before adding code, updating or installing a plugin, or when a PHP upgrade is planned.
---

# PHP compatibility check

A parse error or a removed function is a fatal error on the live site. Find it before it runs, never by running it on the site.

## 1. Get the target version

`atlas/agent-context` returns `site.php_version` (the running version) and `site.environment_type`. If a PHP upgrade is planned, ask the user for the target version. Check against both.

## 2. Scan the code

Read the files with `atlas/read-file` (list folders with `atlas/list-directory`). Look for:

- **Syntax newer than the site.** Union types and `match` need 8.0, enums and readonly properties 8.1, readonly classes 8.2, typed class constants 8.3. On an older site these are fatal parse errors.
- **Removed functions** (8.0 and later): `create_function`, `each`, `money_format`, `get_magic_quotes_gpc`, `FILTER_SANITIZE_STRING` (deprecated 8.1).
- **Deprecated, logs notices:** `utf8_encode` and `utf8_decode` (8.2), `strftime` and `date_sunrise` (8.1), dynamic properties (8.2), `${var}` string interpolation (8.2), passing `null` to non-nullable internal function parameters (8.1), optional parameter before a required one (8.0).
- Calls to functions that may not exist: guard with `function_exists` or a version check.

## 3. Lint

- `atlas/write-file` and `atlas/edit-file` syntax-check PHP and refuse files that do not parse. `atlas/execute-php` does the same for the code you send.
- To lint an existing file against the running version, call `atlas/execute-php` with `return count(token_get_all(file_get_contents(ABSPATH . 'path/file.php'), TOKEN_PARSE));`. A `ParseError` in `error` is the finding. This only parses; it does not run the file.
- Never `include` or `require` a file you are checking.

## 4. Report

For each finding: file, line, the problem, the PHP version that breaks it and the fix. Separate "fatal on the current version" from "deprecated, still works". If nothing was found, say which files you scanned and which you did not.

## After a change

Lint every file you wrote. Then `atlas/agent-context`: `sandbox.safe_mode` must be false. Load the front page and an admin page (`verify-before-done`).

## Never

- Run unreviewed code on the live site to see if it works.
- Disable a plugin to hide a fatal error; report it.
- Upgrade the PHP version yourself. Report the findings and let the user decide.
