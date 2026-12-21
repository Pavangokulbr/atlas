<p align="center"><img src="assets/logo-icon.png" width="140" alt="Atlas"></p>

<h1 align="center">Atlas</h1>

<p align="center"><b>A senior WordPress manager for coding agents, over MCP.</b><br>
Let Claude Code, Cursor, Codex or any MCP client work on a WordPress site: run PHP and WP-CLI, edit files, build pages and upload media. Every change is backed up, checked and logged.</p>

<p align="center">
  <img alt="License" src="https://img.shields.io/badge/license-GPL--2.0--or--later-blue">
  <img alt="WordPress" src="https://img.shields.io/badge/WordPress-6.9%2B-21759b?logo=wordpress&logoColor=white">
  <img alt="PHP" src="https://img.shields.io/badge/PHP-8.1%2B-777bb4?logo=php&logoColor=white">
  <img alt="MCP" src="https://img.shields.io/badge/protocol-MCP-black">
  <img alt="Status" src="https://img.shields.io/badge/status-0.3-orange">
</p>

## What it is

Atlas is a WordPress plugin. When an administrator switches it on, the site exposes one MCP endpoint at `/wp-json/mcp/atlas`. A desktop coding agent connects to that endpoint and gets a set of tools for working on the site as a careful senior developer would: read and change files, run PHP and WP-CLI, write Gutenberg and Divi content, upload media and purge caches.

The point is not that an agent can touch the server. Any shell can do that. The point is that every call goes through a gate, is checked, leaves a backup and is written to an audit log, so you can let an agent work and still know exactly what it did and how to undo it.

## At a glance

| | |
| --- | --- |
| Endpoint | `/wp-json/mcp/atlas` (MCP over HTTP) |
| Who can use it | Administrators only, each with their own Application Password |
| Default state | Off. An administrator switches it on |
| Tools | 27 abilities in four groups: files, code, knowledge, site |
| Safety | Domain lock, path jail, PHP syntax check, backup before every write, audit log, crash-safe sandbox |
| Knowledge | 11 built-in skills, team instructions, a per-site design system |
| Network | Atlas makes no calls to outside servers |
| Needs | WordPress 6.9+ (core Abilities API), PHP 8.1+ |

## How it works

```mermaid
flowchart LR
    A[Coding agent<br/>Claude Code, Cursor, Codex] -- "MCP over HTTPS<br/>Application Password" --> E["/wp-json/mcp/atlas"]
    E --> G{Gate}
    G -- "off, wrong host,<br/>or not admin" --> R[Refused]
    G -- allowed --> W[Audit wrapper]
    W --> T[Ability]
    T --> P[Path jail + PHP lint]
    P --> B[Backup]
    B --> X[(WordPress files,<br/>database, WP-CLI)]
    W --> L[(Activity log)]
```

1. **Transport.** Atlas builds on WordPress's official `mcp-adapter` and the core Abilities API. It renames the adapter's default server to `atlas`, limits it to administrators, and smooths two rough edges for clients: it fills in a missing `MCP-Protocol-Version` header, and it reports failures nested inside a successful wrapper as proper MCP errors.
2. **Gate.** Before any ability runs, `Atlas\Gate` checks three things: Atlas is switched on, the domain lock holds, and the current user is an administrator (on multisite, a network administrator, because file and PHP access reaches every site).
3. **Audit.** Every ability's callback is wrapped, so logging does not depend on each ability remembering to do it. A `running` row is written before the call, so even a call that ends the request with a fatal error or a time limit leaves a trace. The full code of every `execute-php` call is kept.
4. **Checks.** Paths are resolved inside the WordPress root or content folder only; `..`, absolute paths and symlinks that escape are refused. PHP is syntax-checked before it is written or run.
5. **Backup.** Any file Atlas writes, edits or deletes is copied to `wp-content/atlas-backups/<date>/` first, with a sidecar describing who changed it and why. `atlas/restore-backup` puts it back, and backs up the current file before doing so.
6. **Result.** The ability returns structured output to the agent. Daily cleanup removes audit rows older than 90 days and backups older than 30.

## Safety model

| Layer | What it does |
| --- | --- |
| Kill switch | Atlas is off until an administrator switches it on. While off, the adapter is not loaded and a stand-in route explains why calls stopped. |
| Domain lock | Switching on records the site's host and port. If the site later answers on a different host (a staging clone, a `www` change), Atlas switches itself off. |
| Administrators only | Each person uses their own WordPress Application Password. There is no shared token. |
| Path jail | File tools cannot leave `ABSPATH` or the content folder, including through symlinks. |
| Lint first | PHP is parsed before it is written or executed. |
| Backups | Every write, edit and delete is backed up first and restorable. |
| Audit log | Every call is recorded under **Atlas > Activity**. |
| Sandbox safe mode | Agent-written plugins live in `wp-content/atlas-sandbox/`. If one throws, fatals or stops PHP while loading, Atlas writes a `.crashed` marker and skips all sandbox files until an administrator clears it. A broken feature cannot take the site down. |
| No shell | WP-CLI runs through `proc_open()` with an argument array, so no shell interprets the agent's arguments. |
| One-time uploads | Media upload links are single-use, expire within an hour, and upload as the administrator who created them. |
| Abilities Hub | Abilities registered by other plugins are off until an administrator switches them on, and keep their own permission checks. |

> **Atlas can run arbitrary PHP on your site.** That is the feature, and it is why every layer above exists. Use it on sites where you would be comfortable giving an administrator that access, keep real backups of your database, and try it on staging first.

## Tools

| Group | Abilities |
| --- | --- |
| Files | `read-file`, `list-directory`, `write-file`, `edit-file`, `delete-file`, `restore-backup` |
| Code | `execute-php`, `run-wp-cli`, `enable-sandbox-file`, `disable-sandbox-file` |
| Content | `blocks-list-types`, `blocks-get-content`, `blocks-write-content`, `divi-list-layouts`, `divi-get-layout`, `divi-create-layout`, `divi-assign-layout` |
| Knowledge | `agent-context`, `skill-list`, `skill-get`, `skill-write`, `skill-delete`, `get-design`, `save-design`, `check-design` |
| Site | `create-upload-link`, `purge-cache` |

## What makes it senior

Giving an agent tools is easy. Giving it judgment is the harder part, so Atlas ships knowledge alongside the tools.

- **Skills.** Markdown playbooks an agent loads on demand: `safe-change`, `verify-before-done`, `php-compatibility-check`, `site-go-live-audit`, `custom-theme-build`, `gutenberg-build`, `woocommerce-store`, `divi5-native`, `divi5-site-playbook`, `atlas-design` and `skill-creator`. A site can add its own skills or override a built-in one.
- **Team instructions.** Fixed base rules plus text your team writes, sent to every agent when it connects and available again through `atlas/agent-context`.
- **Design system.** A per-site record of colours, fonts and scales. Saving it also writes the colours as Divi global colours, and `check-design` compares markup and CSS against the record so agents use your tokens instead of literal values.
- **Block validator.** One validator shared by the Gutenberg and Divi content abilities, so malformed block markup is caught before it is saved.

## Install

1. Download the release ZIP (it includes the bundled libraries) and upload it under **Plugins > Add New > Upload Plugin**. A plain source download lacks the Composer dependencies. To run from source, run `composer install --no-dev` inside `atlas/`.
2. Activate the plugin and open **Atlas > Connect**.
3. Switch Atlas on, create an Application Password for your administrator account, and copy the snippet for your editor.

## Connect an agent

Claude Code:

```bash
claude mcp add --transport http atlas 'https://your-site.example/wp-json/mcp/atlas' \
  --header "Authorization: Basic <base64 of username:application-password>"
```

The Connect screen also generates snippets for Cursor, GitHub Copilot in VS Code and Codex. Snippets for files that get committed to Git keep the secret out of the file and read it from an environment variable or a prompt instead. Atlas never displays a password.

### Troubleshooting: 401 `rest_forbidden`

```json
{"code":"rest_forbidden","message":"Sorry, you are not allowed to do that.","data":{"status":401}}
```

The request reached WordPress and WordPress rejected the credentials. The agent, the model and a local URL such as `site.local` are not the cause: the tool call runs on your own computer. Check these in order.

1. **Header format.** The value must be `Basic ` followed by the base64 of `username:application-password`. The raw Application Password is not enough, and `Basic mysecret` fails. Encode it yourself if your client does not:

   ```bash
   echo -n 'admin:abcd efgh ijkl mnop qrst uvwx' | base64
   ```

   ```powershell
   [Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes('admin:abcd efgh ijkl mnop qrst uvwx'))
   ```

   Base64 is encoding, not encryption. Use HTTPS only.
2. **Right credentials.** Use an Application Password from the user's profile, not the login password. The user must be an administrator. WordPress offers Application Passwords only over HTTPS, or when `WP_ENVIRONMENT_TYPE` is `local`.
3. **The web server strips the header.** Apache (Laragon, XAMPP, MAMP) and some FastCGI setups do not pass `Authorization` to PHP, so WordPress sees no credentials. Add this to `.htaccess` above `# BEGIN WordPress`:

   ```apache
   RewriteEngine On
   RewriteCond %{HTTP:Authorization} .
   RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]
   ```

   On nginx with PHP-FPM add `fastcgi_param HTTP_AUTHORIZATION $http_authorization;`.
4. **Test outside the agent.** This returns your user as JSON when the credentials work:

   ```bash
   curl -u 'admin:abcd efgh ijkl mnop qrst uvwx' https://your-site.example/wp-json/wp/v2/users/me
   ```

   For a local site with a self-signed certificate add `-k` to curl, and make sure your agent trusts the certificate.

## Develop

Tests run inside [`wp-env`](https://developer.wordpress.org/block-editor/reference-guides/packages/packages-env/) (Docker required).

```bash
npm install
npx wp-env start
composer install --working-dir=atlas
npx wp-env run tests-cli --env-cwd=wp-content/plugins/atlas vendor/bin/phpunit
```

The suite covers the gate, paths, backups, audit log, sandbox, hub, skills, design system, block validator and the MCP wiring.

## Source layout

```
atlas/
  atlas.php               plugin header, load order
  includes/
    gate.php  settings.php   kill switch, domain lock, permissions
    mcp.php  hub.php         MCP wiring, which abilities are exposed
    paths.php  files.php     path jail and file operations
    backups.php  audit.php   backup store, activity log
    lint.php  sandbox.php    PHP check, crash-safe plugin sandbox
    abilities/               one file per tool
    admin/                   Connect, Activity, Abilities, Skills, Design, Sandbox screens
  skills/                    built-in skills (Markdown)
  lib/divi/dn.php            Divi 5 block builder used by the skills
  tests/                     PHPUnit suite
```

## Not affiliated

Atlas works with Divi and WooCommerce but is not made by, endorsed by or affiliated with Elegant Themes, Automattic or WordPress.org. All trademarks belong to their owners.

## Author

Built by [Pavan Gokul](https://github.com/Pavangokulbr).

## License

[GPL-2.0-or-later](LICENSE), the same licence family as WordPress and the bundled `mcp-adapter`.
