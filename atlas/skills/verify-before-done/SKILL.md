---
name: verify-before-done
description: Checklist to prove a site change works before saying it is done: widths, overflow, JS errors, crashes, caches. Use after every visual or functional change.
---

# Verify before done

"It saved" is not "it works". Run these checks on the live page and report what you saw.

## 1. Fresh page

- `atlas/purge-cache`, then load the page with `?cb=<timestamp>` so a CDN cache cannot hide the result.
- HTTP status is 200. The page has the headings and text you built.

## 2. Three widths

Check at **1440**, **820** and **390** pixels wide (desktop, tablet, phone). If the browser cannot resize, read `window.innerWidth` and judge from it. At each width:

- No horizontal scroll: `document.documentElement.scrollWidth <= window.innerWidth` must be true.
- Nothing overlaps or is cut off; text is readable; buttons are tappable.
- Images load (no broken image icons); the layout does not jump.

## 3. Errors

- No JavaScript errors in the browser console.
- No PHP notices or warnings visible on the page.
- `atlas/agent-context`: `sandbox.safe_mode` is false and there is no `.crashed` marker in the sandbox folder.

## 4. Function

- Click the primary links and buttons; each goes where it should.
- Forms: submit once with test data you can recognise and remove afterwards.
- Anything the change was supposed to do actually does it, for a logged-out visitor as well as an admin.

## 5. Design

- `atlas/check-design` on the markup or CSS you wrote returns no findings, or each remaining one is explained.

## Report

End with: the URL checked, the widths checked, the result of each check above and anything you did not check. If a check fails, fix it and run the checks again; do not report partial success as done.
