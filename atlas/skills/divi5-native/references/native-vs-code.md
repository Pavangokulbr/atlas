# Native first: decision tree

Ask in this order. Stop at the first "yes".

1. **Is there a module for it?** (Heading, Text, Button, Blurb, CTA, Counter, Tabs, Accordion, Testimonial, Pricing, Slider, Gallery, Icon List, Contact Form, Menu, ...) Use the module.
2. **Is it layout?** Use a **group** with `layout` (flex or grid), `sizing`, `spacing`. Never write CSS for flex, grid, gap, alignment, max-width.
3. **Is it decoration?** Background (colour, gradient, image), border, radius, shadow, overflow, transform, filters, opacity are all native `module.decoration.*`.
4. **Is it state or motion?** Hover (`'@hover'`), transition, entrance animation, sticky, absolute position, z-index are native.
5. **Is it responsive?** Per-breakpoint values in the same attribute, plus `disabledOn` to hide.
6. **Is it a colour or font?** Global colours and the module font options.
7. Only now consider custom code, and write down why.

## What is NOT native (needs custom CSS/JS or a plugin)

| Need | Why | Least-bad option |
|---|---|---|
| Gradient text (`background-clip:text`) | No font option for it (searched `_all_modules_metadata.php`: 0 hits for `textGradient`, `background-clip`) | Solid colour natively; CSS class only if the design requires it |
| Backdrop blur / glass header | No `backdrop-filter` option (0 hits for `backdrop`). Native `filters` and blend mode exist, but they act on the element itself | Solid background colour natively; blur only via CSS class if the design requires it |
| `<span>` colour inside a heading | Heading is one text run | Split into two heading/text modules, or accept one colour |
| Continuous looping float animation | Divi animation is entrance-only (`repeat` is once or loop of the entrance) | CSS `@keyframes` via a class, only if essential |
| `clamp()`/`vw` units | Works natively: put them in `size` | (native) |
| Custom icon SVG as a bullet | Icon List uses font icons | SVG module, or image |
| Pseudo-elements (`::before`) | No option | Use an extra empty group instead (see the hero dots and chart bars) |
| Hiding the WordPress admin bar / page template | Template choice, not a module option | Set `_wp_page_template = page-template-blank.php` |
| Mobile-first fine tuning below 767px | Native `phone`/`phoneWide` exist | (native) |

## How to add custom code responsibly (last resort)

- One CSS rule per need, scoped by a class added through `module.decoration.attributes` (`dn_mod(['class'=>'x'])`).
- Put it in Divi's **Page Settings > Custom CSS** or **Theme Options > Custom CSS**, not in a Code module in the page body.
- Use CSS variables from the global colours (`var(--gcid-...)`), never hex.
- Record the reason in the page's admin label or a note so the next builder can try to remove it.

## Native equivalents of things people usually do in CSS

| CSS habit | Native option |
|---|---|
| `display:flex; gap` | group `layout` |
| `grid-template-columns: repeat(3,1fr)` | `gridColumnWidths:'equal', gridColumnCount:'3'` |
| `grid-column: span 3` | child `sizing.gridColumnSpan` |
| `flex:1` | child `sizing.size:['flexGrow','flexShrink']` |
| `max-width; margin:auto` | `sizing.maxWidth` and `spacing.margin.left/right:'auto'` |
| `position:absolute; top:..` | `position` group |
| `position:sticky` | `sticky` group |
| `transition + :hover` | `'@hover'` values plus `transition` |
| `@media (max-width:980px)` | `tablet` key |
| `display:none` on mobile | `disabledOn` |
| `.my-class` hook | `module.decoration.attributes` |
| CSS variables for colours | Global colours (`dn_define_colors`) |
