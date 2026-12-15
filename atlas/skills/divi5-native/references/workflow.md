# Workflow and debugging (Atlas + Divi 5)

## Setup once per session

1. `atlas/agent-context`; check `sandbox.safe_mode` is false.
2. The builder library ships with Atlas; there is nothing to install.
3. In `atlas/execute-php`: `require_once ATLAS_DN;`

## Run builders directly

Build the page as a PHP function inside `atlas/execute-php` and run it there. See `recipes/lumen-landing-native.php` for the shape of a complete builder. Only when a builder must register WordPress hooks, keep it in `wp-content/atlas-sandbox/<name>.php` and hook into `plugins_loaded` or `init` (see the `safe-change` skill).
Check colours with `atlas/check-design` before saving.

## Verification loop (always)

```php
$m  = my_build();
dn_validate($m);                 // JSON valid, opens == closes
$id = dn_page('Title','slug',$m); // creates/updates page, sets Divi 5 meta, clears static CSS
dn_render_check($m);             // server render without PHP error
dn_css('slug', '/et_pb_group_3/'); // what CSS did Divi really generate
```

Then browser checks:
- Full-page screenshot, then crop regions with Pillow for detail (the screenshot tool downsizes tall pages).
- `getBoundingClientRect()` / `getComputedStyle()` for sizes (bars width, grid columns, icon size).
- `document.documentElement.scrollWidth <= innerWidth` for horizontal overflow.
- The sandbox browser viewport width is not controllable (`setViewportSize` is ignored); the width varies per run, so check `innerWidth` and judge breakpoints from it (980px tablet, 767px phone).

## Debugging checklist

| Symptom | Likely cause | Fix |
|---|---|---|
| A style is missing in `dn_css()` | wrong attribute path or value shape | `dn_paths('module')`, compare with `references/native-attributes.md`, check Divi source (`Packages/StyleLibrary/Declarations/...`) |
| Blurb title blank | title given as a string | `{text:'...'}` |
| Testimonial TypeError | `company` set as a string | omit it |
| Flex child ignores `flexGrow` | bare `flexGrow` ignored | `sizing.size:['flexGrow','flexShrink']`; parent must be a flex group |
| `gridColumnSpan` ignored | parent is not `display:grid` | make the parent a grid group |
| Grid columns not applied | `gridTemplateColumns` without mode | add `gridColumnWidths:'manual'` |
| Position lands at the wrong corner | origin written `top_right` | `'top right'` |
| Button shows a stray "5" | button icon glyph | `button.decoration.button.icon.enable='off'` |
| Button padding/shadow ignored | set under `button.decoration` | set under `module.decoration` |
| Row is narrow | default 80% / 1080px | set row `sizing` and zero column padding |
| Header "duplicated" in full-page screenshots | Divi sticky clone while capturing | cosmetic; verify with a viewport screenshot |
| CSS not found by `dn_css` on big pages | rules live in `et-cache/.../et-core-unified-*.css` | `dn_css` already follows the link; purge cache and retry |
| Changes not visible | static CSS cache | `ET_Core_PageResource::remove_static_resources('all','all')` or `atlas/purge-cache` |

## Reading Divi's source for answers (server side, `wp eval`)

- Value shapes for a style group: `wp-content/themes/Divi/includes/builder-5/server/Packages/StyleLibrary/Declarations/<Group>/<Group>.php` (read the `$attr_value[...]` lines).
- Module content attrs: `.../Packages/ModuleLibrary/<Module>/<Module>Module.php`.
- Defaults: `.../server/_all_modules_default_printed_style_attributes.php`.
- Full UI schema of every module: `.../server/_all_modules_metadata.php` (`attrName` paths, `subName` fields).
- Global colours: `ET\Builder\Packages\GlobalData\GlobalData::get_global_colors()` / `set_global_colors()`.

## Safety

- New pages: safe. Editing existing pages: copy `post_content` first.
- `dn_define_colors()` writes to the theme options (`et_global_data`). It is additive; list current colours with `GlobalData::get_global_colors()` before changing existing ids.
- Keep test pages as drafts. Remove helper files you left in `wp-content/atlas-sandbox` when the project is done.
