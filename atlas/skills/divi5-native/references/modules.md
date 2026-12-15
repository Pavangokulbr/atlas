# Module content shapes

Status legend: OK = renders the content from the shape shown. NEEDS = renders but needs real data or a JS runtime to show content.
All modules were rendered through `apply_filters('the_content', ...)` without PHP errors on Divi 5.18.2.
`iv(X)` below means `{innerContent:{desktop:{value:X}}}` (`dn_bp`).

## Structure

| Module | Notes |
|---|---|
| `section`, `row`, `column`, `group` | See `native-attributes.md`. Row structure is `module.advanced.columnStructure` (`'4_4'`, `'12_24,12_24'`, `'8_24,8_24,8_24'`); column type is `module.advanced.type` (`'8_24'`) |
| `row-inner`, `column-inner` | Nested rows |

## Content modules

| Module | Shape | Status |
|---|---|---|
| `heading` | `title: iv('Text')` plus `title.decoration.font.font.headingLevel` | OK |
| `text` | `content: iv('<p>HTML</p>')` | OK |
| `button` | `button: iv({text, linkUrl, linkTarget:'on'})` | OK |
| `blurb` | `title: iv({text:'Title'})` (**must be an object**, a plain string renders nothing), `content: iv('<p>..</p>')`, `imageIcon: iv({useIcon:'on', icon:{unicode:'&#xe0f8;', type:'divi', weight:'400'}})` or `iv({src:URL, useIcon:'off'})`. Icon colour `imageIcon.advanced.color`, size `imageIcon.advanced.width.icon` (`'40px'`, default 96px), placement `imageIcon.advanced.placement` (`top`\|`left`) | OK |
| `cta` | `title: iv('T')`, `content: iv('<p>..</p>')`, `button: iv({text, linkUrl})` | OK |
| `image` | `image: iv({src, alt})` | OK |
| `icon` | `icon: iv({unicode, type:'divi', weight})` | OK |
| `divider` | `divider: iv({showDivider:'on'})` | OK |
| `code` | `content: iv('<html>')` | OK (this is custom code; avoid) |
| `video` | `video: iv({src})` | OK (needs a URL) |
| `audio` | `title: iv('Song')` | NEEDS audio file |
| `svg` | `svg: iv({src})` | OK |
| `tooltip` | `content: iv('<p>tip</p>')` | OK |
| `lottie` | `lottie: iv({src, loop, speed, ...})` | NEEDS a JSON file |
| `charts` | `chart: iv({data, title, ...})` | NEEDS data |
| `before-after-image` | `beforeImage: iv({src})`, `afterImage: iv({src})` | NEEDS images |

## Counters and proof

| Module | Shape | Status |
|---|---|---|
| `number-counter` | `title: iv('Label')`, `number: iv('250')` (plain string) | OK. Digits are animated by JS, so the server HTML shows an empty `percent-value`. `%` sign is on by default |
| `circle-counter` | `title: iv('Label')`, `number: iv('80')` | OK, same JS behaviour |
| `counters` > `counter` | child `title: iv('Bar')`, `barProgress` / `percent` | OK |
| `countdown-timer` | `title: iv('Launch')`, `number: iv({dateTime:'2027-01-01 00:00'})` | OK |
| `testimonial` | `author: iv('Jane')`, `jobTitle: iv('CEO')`, `content: iv('<p>..</p>')`, `portrait: iv({src})` | OK. A string `company` **breaks rendering** (TypeError); do not set it |
| `team-member` | `name`, `position`, `content`, `image: iv({url})`, `social: iv({facebookUrl,twitterUrl,linkedinUrl})` | OK |
| `pricing-tables` > `pricing-table` | `title`, `price` (string), `content: iv('<ul>..</ul>')`, `currencyFrequency: iv({currency, per})`, `button: iv({text, linkUrl})` | OK |
| `timeline` > `timeline-item` | `title`, `content` | OK |

## Interactive

| Module | Shape | Status |
|---|---|---|
| `tabs` > `tab` | `tab: title: iv('T1'), content: iv('<p>..</p>')`. Style: `tab.decoration.{background,font}`, `activeTab.decoration.{background,font}` | OK |
| `accordion` > `accordion-item` | `title: iv('Q')`, `content: iv('<p>A</p>')` | OK |
| `toggle` | `title`, `content` | OK |
| `slider` > `slide` | `title`, `content`, `button: iv({text,linkUrl})`, `image: iv({src})` | OK |
| `fullwidth-slider`, `post-slider`, `group-carousel` | exist | untested with data |
| `gallery` | `gallery: iv({galleryIds:[...]})` | NEEDS attachment ids |
| `icon-list` > `icon-list-item` | `content: iv('Item')`, `icon` | OK |
| `social-media-follow` > `social-media-follow-network` | network child (`socialNetwork`, `iconLink`) | renders, needs network config |
| `contact-form` > `contact-field` | field attrs are `fieldTitle`, `field`, `fieldItem`, ... (a plain `iv()` string did NOT set the label: renders "New Field") | partial |
| `search`, `login`, `signup`, `dropdown`, `menu` | render with defaults (`menu` shows the site menu) | OK |
| `map` > `map-pin` | needs an address / coordinates and a Google Maps API key | NEEDS |

## Dynamic / theme-builder modules

`blog`, `portfolio`, `filterable-portfolio`, `post-title`, `post-content`, `post-nav`, `post-slider`, `comments`, `sidebar`, `breadcrumbs`, `table-of-contents`, `fullwidth-*`: render; they need real posts or a post context. Use inside Theme Builder layouts or on pages with content.

## Discovering anything else

```php
dn_paths('pricing-table');     // every attrName Divi defines (innerContent, advanced, decoration)
WP_Block_Type_Registry::get_instance()->get_registered('divi/blurb')->attributes;   // top-level attribute names
```
Value shapes for a path: read `Packages/ModuleLibrary/<Module>/<Module>Module.php` (search for `attrs['<name>']['innerContent']`) or default attribute dumps in
`includes/builder-5/server/_all_modules_default_printed_style_attributes.php`.
