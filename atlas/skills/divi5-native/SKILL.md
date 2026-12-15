---
name: divi5-native
description: Build Divi 5 pages with native modules and options (layout, grid, spacing, colours, typography, hover, responsive) as block markup through Atlas. Use to create, rebuild or style a Divi 5 page. Custom CSS only when no native option exists.
---

# Divi 5 native builder

The goal is a page that a designer can open in the Visual Builder and edit with normal Divi controls.
**Native first. Custom code last.** If you reach for a `<style>` block, a Code module, or a CSS selector,
stop and check `references/native-vs-code.md` first.

This skill is about *how to build in Divi 5*. Load `safe-change` and `verify-before-done` too: they cover backups,
sandbox rules and the checks every change needs. Global colours via `gcid-*` variables work natively, so literal hex
is not needed.

## Files in this skill

| File | Use |
|---|---|
| `references/native-attributes.md` | Verified attribute shapes for layout, grid, spacing, sizing, background, border, shadow, font, hover, responsive, sticky, position, animation, transform |
| `references/modules.md` | Content shapes for each module (what renders, what breaks) |
| `references/native-vs-code.md` | Decision tree and the short list of things that still need code |
| `references/workflow.md` | Atlas workflow, verification loop, debugging checklist |
| `recipes/lumen-landing-native.php` | A complete, working landing page (header, hero, mock dashboard, cards, steps, proof panel, footer) built with zero custom CSS |

The PHP builder library (`dn_section`, `dn_group`, `dn_button`, ...) ships inside Atlas. Load it in `atlas/execute-php`
with `require_once ATLAS_DN;`. Read its source with `atlas/read-file` on the path `ATLAS_DN` holds.

## Workflow

1. `atlas/agent-context` first (site state, safe mode, the site's design record).
2. Use the site design: `atlas/get-design`. Its colours are Divi global colours (`gcid-<slug>`); reference them with `dn_c('slug')`. Never hardcode hex in modules except inside gradient stops you cannot avoid or `rgba` shadows.
3. Build the markup with `dn_*` helpers. Keep the hierarchy: `section > row > column > group > elements`.
4. Check colours, fonts and sizes with `atlas/check-design` before saving. Fix every finding.
5. `dn_validate()` then write the page with `atlas/blocks-write-content` (or `dn_page()` for a new page), then `dn_render_check()`.
6. Inspect what Divi generated with `dn_css($slug, $regexOrSubstring)`. If a value is missing there, the attribute shape was wrong; fix the shape, do not patch with CSS.
7. Look at it in the browser. Use full-page screenshots and `getBoundingClientRect` / `getComputedStyle` checks.
8. Purge caches with `atlas/purge-cache`.

## Hard rules

- Hierarchy is always section, row, column, group (layout only), then elements.
- Rows default to width 80% and max-width 1080px. For full-bleed sections set row `sizing.width=100%`, `maxWidth=1120px` and padding via `spacing`, and zero the column padding.
- Flex/grid layout is done with **group** `layout`, not CSS.
- Colours: global colour variables only (`dn_c()`).
- Text inside Text modules uses `div` only (project rule: no `span`/`p` authored by us). Divi itself wraps text in `<p>`.
- No inline styles, no ID selectors for styling. IDs are only for anchors (`id` option).
- Prefer module options over wrapper tricks. Check `dn_paths('module-name')` to list every attribute Divi defines for a module.
- Back up before editing existing content: copy `post_content` first. New pages are safe.

## Quick example

```php
require_once ATLAS_DN;
dn_define_colors(['acme-ink' => '#0f1226', 'acme-brand' => '#5b5bf0'], 'Acme');
$card = dn_group(
    dn_heading('Fast', [], ['size' => '24px', 'color' => dn_c('acme-ink')], 'h3') .
    dn_text('<p>Loads quickly.</p>'),
    ['layout' => ['display' => 'flex', 'flexDirection' => 'column', 'rowGap' => '8px'],
     'spacing' => ['padding' => dn_sides('32px')],
     'border'  => ['radius' => dn_radius('20px')],
     'boxShadow' => ['horizontal'=>'0px','vertical'=>'20px','blur'=>'50px','spread'=>'-20px','color'=>'rgba(40,40,120,0.25)']]
);
$markup = dn_wrap(dn_section(dn_row(dn_col($card))));
dn_page('Demo', 'demo', $markup);
```

## When something does not work

Read `references/workflow.md` ("Debugging checklist"). The first three questions are always:
is the attribute path right, is the value shape right, and is the parent the right type
(flex child options only apply when the parent group is `display:flex`; grid child options only in a grid parent).
