---
name: site-go-live-audit
description: Audit a WordPress site before launch: indexing, security, performance, forms, backups, content and caches. Use when asked if a site is ready to go live or to review one.
---

# Go-live audit

Report findings; change nothing unless the user asks. Each finding gets a severity (blocker, should fix, nice to have), the evidence and the fix.

## 1. Setup

`atlas/agent-context`: WordPress and PHP versions, environment type, theme, builder, plugins, caches, sandbox state.

## 2. Checks

**Visibility**
- Settings > Reading: "Discourage search engines" is off for a live site (`get_option('blog_public')` is 1).
- Site URL and home URL are the live address with https, no staging host in content.
- `robots.txt` and the XML sitemap respond; titles and meta descriptions exist on key pages; one H1 per page.

**Security**
- Updates pending for core, plugins and theme; inactive plugins removed.
- No admin user named `admin`; no weak or shared accounts; two-factor available for admins.
- `WP_DEBUG` display is off; no debug log or backup archives in publicly reachable folders; file editing from the dashboard is disabled.
- Do not print any secret you meet; report that it exists and where.

**Performance**
- Page cache active and not serving logged-in users; images sized and compressed; no huge unoptimised hero image.
- Check three key pages at 390 and 1440 pixels (see `verify-before-done`).

**Function**
- Contact forms deliver to the right inbox; send one test and confirm receipt.
- Links and buttons on key pages work; no placeholder text ("Lorem ipsum"), test pages or draft content visible.
- Cookie notice and privacy page when the site sets cookies or collects data.
- WooCommerce sites: also follow `woocommerce-store`.

**Safety net**
- A recent full backup exists and the user knows where; Atlas file backups are present for changed files.

## 3. Report

Start with a one-line verdict (ready, ready after blockers, not ready). Then blockers, should-fix and nice-to-have lists, each with where it is and how to fix it. End with what you did not check.
