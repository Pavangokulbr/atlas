---
name: gutenberg-build
description: Build and edit pages with Gutenberg blocks through Atlas, avoiding invalid-block errors. Use for any page built from core or plugin blocks rather than Divi.
---

# Gutenberg build

Pages are block markup: HTML comments with JSON attributes around saved HTML.

## Tools

- `atlas/blocks-list-types` lists registered blocks; pass `name` for one block's attributes. Check `dynamic`. On Divi 5 sites the list omits many core blocks (heading, image, cover...) that Divi unregisters server-side; they still work, and `blocks-write-content` accepts any `core/*` block that ships with WordPress.
- `atlas/blocks-get-content` reads a page (markup or tree) and returns `modified_gmt`.
- `atlas/blocks-write-content` validates and writes. Pass `expected_modified` (the `modified_gmt` you read) when editing an existing page.
- `atlas/check-design` compares colours, fonts and sizes with the site's design record.

## The limitation to know

The server can check that markup is balanced, that the JSON parses and that block names exist. It cannot render the editor's own validation of **static blocks**. A static block stores its HTML in the markup; if that HTML differs from what the block's `save()` function would produce, the editor shows "This block contains unexpected or invalid content" and offers recovery.

So:

1. **Prefer dynamic blocks and patterns.** Dynamic blocks (`core/latest-posts`, `core/query`, `core/navigation`, `core/site-title`, and most plugin blocks) store only the comment, so they cannot become invalid.
2. **Copy markup from valid content.** Read an existing page that already uses the block (`atlas/blocks-get-content`) and reuse its exact HTML and class names, changing only text and attributes.
3. Do not invent class names or wrapper elements. Use the block's own classes (`wp-block-heading`, `wp-block-buttons`, `wp-block-button__link`).
4. **Open the page in the editor once after large changes.** Run `wp.data.select('core/block-editor').getBlocks().every(b => b.isValid)` in the browser console; it must be `true`.

## Markup rules

- Every opening comment has a closing comment, or ends with `/-->`.
- Attribute JSON uses double quotes; no trailing commas.
- No loose text between blocks.
- Use core blocks first (`core/group`, `core/columns`, `core/heading`, `core/paragraph`, `core/image`, `core/buttons`, `core/cover`). Use theme.json colours and spacing presets by slug (`"backgroundColor":"primary"`) instead of hex.
- Images: upload with `atlas/create-upload-link`, then use the attachment URL and set `alt`.

## Workflow

1. `atlas/agent-context` and `atlas/get-design`.
2. Build the markup. Run `atlas/check-design` and fix findings.
3. `atlas/blocks-write-content` with `status: draft` for new pages.
4. Check the page in the browser at three widths (see `verify-before-done`), then the editor validity check above.
5. Publish by writing again with `status: publish` once it passes.
