---
name: atlas-design
description: Apply this site's design record when building or styling: read it first, use tokens and Divi gcid colours instead of hex, check before writing. Use before any visual work.
---

# Atlas design

Each site has one design record: colours, fonts, font sizes, radii, spacing and written rules. Colours are also Divi global colours named `gcid-<slug>`. This skill is about using the record, not rebuilding it.

## Read first

1. `atlas/agent-context`: the `design` summary shows whether a record exists.
2. `atlas/get-design`: the full record. Use only its colours, fonts, sizes and radii, and follow its `rules`.
3. If the record is empty, ask the user for brand colours and fonts. Do not invent them.

## Use tokens, not literals

- Divi: reference colours with `dn_c('slug')` (see `divi5-native`), which resolves to `gcid-<slug>`. No literal hex in modules.
- Gutenberg and themes: use `theme.json` presets by slug (`"backgroundColor":"primary"`). See `gutenberg-build` and `custom-theme-build`.
- CSS: use the record's fonts, sizes and radii.
- A colour that is not in the record is a design decision. Ask the user before adding one.

## Check before you write

`atlas/check-design` takes exactly one of:

| Input | Use |
|---|---|
| `markup` | Block or Divi markup you are about to write |
| `css` | CSS text |
| `post_id` | A page already saved |

Findings report literal colours, unknown global colours, fonts outside the record, and sizes or radii off the scale, each with a suggestion. Fix every finding, run the check again, then write. Zero `literal_color` findings is the goal. Explain any remaining finding to the user.

## Changing the record

Only when the user asks. `atlas/save-design` replaces the whole record and writes its colours as Divi global colours (other global colours are left alone). Read `atlas/get-design` first and send the full record back with your changes. Then run `atlas/check-design` on an existing page and tell the user which pages may look different.

## Never

- Hardcode hex or a font outside the record "just this once".
- Call `atlas/save-design` to make a check pass.
- Skip `atlas/check-design` because the page "looks right".
