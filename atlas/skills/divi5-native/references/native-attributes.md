# Native attribute shapes (verified on Divi 5.18.2)

All values are `{ breakpoint: { value: X, hover?: Y } }`. `dn_bp()` builds this for you:
`dn_bp(X)` is desktop only; `dn_bp(['desktop'=>X,'tablet'=>Y,'phone'=>Z])` is responsive; a `'@hover'` key inside X adds the hover state.

Breakpoints: `desktop`, `tablet` (max 980px), `phone` (max 767px), also `tabletWide`, `phoneWide`, `widescreen`, `ultraWide`.

Attribute path rule (from Divi's own metadata): `<attribute>.<innerContent | advanced | decoration>.<group>`.
Module-level options live under `module.decoration.*` and `module.advanced.*`. Element-level options live under the element, for example `title.decoration.font`, `content.decoration.font`, `button.decoration.*`, `imageIcon.advanced.*`.
List every path of a module with `dn_paths('blurb')`.

## module.decoration groups (all VERIFIED unless marked)

| Group | Value shape | Notes |
|---|---|---|
| `layout` | `{display:'flex'\|'grid', flexDirection:'row'\|'column', alignItems, justifyContent, flexWrap, columnGap, rowGap}` | Put on **group**, **row** (optional), **section**. `columnGap`/`rowGap` become `--horizontal-gap`/`--vertical-gap` |
| grid columns | `layout:{display:'grid', gridColumnWidths:'equal', gridColumnCount:'3'}` | `equal` = N equal columns |
| | `gridColumnWidths:'equalMinimum', gridColumnMinWidth:'220px'` | auto-fill responsive grid |
| | `gridColumnWidths:'equalFixed', gridColumnWidth:'250px'` | auto-fit fixed width |
| | `gridColumnWidths:'auto', gridColumnCount:'3'` | `repeat(3, auto)` |
| | `gridColumnWidths:'manual', gridTemplateColumns:'1.6fr 1fr 1fr'` | custom tracks |
| | `gridTemplateRows`, `gridRowCount`, `gridAutoRows`, `gridAutoFlow`, `gridRowHeights` | rows |
| `spacing` | `{padding:{top,right,bottom,left}, margin:{...}}` | Any side may be omitted. `dn_sides()` helps. Row/section default paddings are non-zero; set `0px` explicitly |
| `sizing` | `{width, maxWidth, minWidth, height, minHeight, maxHeight}` | `width:'100%'` on a row needs `maxWidth` too (default row is 80% / 1080px) |
| | `{size:['flexGrow','flexShrink']}` | **Flex child** toggles. When `size` is present, a toggle that is missing becomes 0. `['none']` = fixed item (grow 0, shrink 0). Bare `flexGrow:'1'` is ignored |
| | `{gridColumnSpan:'3', gridRowSpan, gridColumnStart, gridColumnEnd}` | Only works when the parent group is `display:grid` |
| | `{alignSelf}`, `{aspectRatio:{width,height}}` | |
| `background` | `{color:'$variable...'}` | colour or global colour |
| | `{gradient:{enabled:'on',type:'linear',direction:'135deg',stops:[{position:'0',color},{position:'100',color}]}}` | global colours in stops resolve to hex at render time |
| | `{image:{url,size:'cover',position:'center'},color}` | |
| | hover: `['color'=>'#111','@hover'=>['color'=>'#f00']]` | emits `:hover` rule and a transition |
| `border` | `{radius:{topLeft,topRight,bottomRight,bottomLeft,sync:'on'}}` | `dn_radius('20px')` |
| | `{styles:{all:{width,color,style}}}` | per side: `styles:{top:{...},bottom:{...},left,right}` |
| `boxShadow` | `{style:'preset1'}` | presets work |
| | `{horizontal,vertical,blur,spread,color,position}` | custom. Hover works with `'@hover'` |
| `position` | `{mode:'absolute', origin:{absolute:'top left'}, offset:{vertical:'14%', horizontal:'8%'}}` | origin is `"<vertical> <horizontal>"` (`top left`, `bottom right`, `center center`). `top_right` with underscore is WRONG. Parent is already `position:relative` |
| `sticky` | `{position:'top', offset:{top:'0px'}}` | `top`, `bottom`, `topBottom`. Sticky is JavaScript driven (class `et_pb_sticky`), no CSS rule appears |
| `zIndex` | `'50'` | plain string |
| `overflow` | `{x:'hidden', y:'hidden'}` | |
| `transform` | `{scale:{linked:'on',x:'105%',y:'105%'}, rotate:{z:'5deg'}}` | |
| | `{translate:{y:'0px'}, '@hover':{translate:{y:'-6px'}}}` + `transition:{duration:'250ms'}` | hover lift, verified |
| `animation` | `{style:'slide', direction:'up', duration:'800ms', delay:'100ms', repeat:'once', speedCurve:'ease-out', intensity:{slide:'30%'}, startingOpacity:'0%'}` | adds `et_animated` class; runs on scroll via Divi JS. `style` also `fade`, `zoom`, `flip`, `fold`, `roll`, `bounce` |
| `transition` | `{duration:'300ms'}` | |
| `disabledOn` | `'on'` per breakpoint: `dn_bp(['tablet'=>'on','phone'=>'on'])` | hides the module on those breakpoints. Verified: menu disappears at 762px |
| `attributes` | `{attributes:[{id,name:'class'\|'id'\|'data-x',value,adminLabel,targetElement:'main'}]}` | the only reliable way to add a CSS class or an anchor id. `dn_mod(['class'=>..., 'id'=>...])`. A top-level `className` key is ignored |

## Typography (element level)

`title.decoration.font.font` (Heading), `content.decoration.font.font` (Text, Blurb body). Value:

```
{family:'Inter', size:'clamp(40px, 6vw, 72px)', weight:'800', lineHeight:'1.05em',
 letterSpacing:'-0.035em', textAlign:'center', color:'<global colour>', textTransform:'uppercase',
 headingLevel:'h1'}
```

- `headingLevel` sets the real tag (`h1`..`h6`). Default for the Heading module is `h1`. Use one h1 per page.
- Setting `family` loads the Google font through Divi automatically.
- `size` accepts `clamp()`.

## Buttons

- Background, border, font, icon: `button.decoration.{background|border|font|button}`.
- Padding, margin, shadow, class: **`module.decoration`** (`button.decoration.spacing` is ignored).
- Remove the arrow glyph ("5"): `button.decoration.button = {enable:'on', icon:{enable:'off'}}`.
- Link: `button.innerContent = {text, linkUrl, linkTarget:'on'}`.

## Links on non-link modules

`module.advanced.link` makes the whole module clickable (Divi adds `et_clickable` and handles it in JS). There is no `<a>` in the markup. For SEO-relevant navigation use a Button/Menu module, or accept the JS link.

## Responsive example

```php
'layout' => [
  'desktop' => ['display'=>'grid','gridColumnWidths'=>'equal','gridColumnCount'=>'3','columnGap'=>'24px'],
  'tablet'  => ['gridColumnCount'=>'1'],
]
```
Only the changed keys are needed per breakpoint; the rest inherits.

## Global colours

```php
dn_define_colors(['lumen-brand' => '#5b5bf0'], 'Lumen');   // creates gcid-lumen-brand
dn_c('lumen-brand');   // '$variable({"type":"color","value":{"name":"gcid-lumen-brand","settings":{}}})$'
```
Rendered CSS uses `var(--gcid-lumen-brand)`. Built-in ids: `gcid-primary-color`, `gcid-secondary-color`, `gcid-heading-color`, `gcid-body-color`, `gcid-link-color`.
`GlobalData::set_global_colors()` writes into the `et_divi` option (`et_global_data`). It is additive here (existing colours are merged back in).

## Defaults worth remembering

- Row: flex row, `width:80%`, `maxWidth:1080px`.
- Heading: flex column, `lineHeight:1em`, level h1.
- Section/column: padding present; zero it explicitly for pixel layouts.
- Text module defaults to `text-align:start`.
- Group is a flex container (`et_flex_group`); `display:grid` switches it to `et_grid_group`.
