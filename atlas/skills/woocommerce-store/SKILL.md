---
name: woocommerce-store
description: Work on a WooCommerce store through Atlas without breaking orders, stock, prices or checkout. Use for product, shop page, cart, checkout, payment or order tasks.
---

# WooCommerce store

A store takes real money. Treat orders, customers and payment settings as read-only unless the user asked for the exact change.

## First look

1. `atlas/agent-context`: is WooCommerce active, which theme and builder, which caches?
2. Read before you change: `atlas/execute-php` with WooCommerce functions (`wc_get_product()`, `wc_get_orders()`, `get_option('woocommerce_*')`). Print only what you need.
3. Note the current value of anything you will change (price, stock, status, option) so you can put it back.

## Use the WooCommerce API, not raw SQL

- Products: `wc_get_product($id)`, change with setters (`set_regular_price()`, `set_stock_quantity()`) and call `save()`. Never write `_price` meta directly; the lookup tables and caches would go stale.
- Orders: read with `wc_get_orders()`. Do not edit, cancel or refund an order unless the user named it. Orders may use HPOS tables; never query `wp_posts` for them.
- Customers: do not export or print personal data. Counts and ids are enough.

## Pages that must stay uncached

Cart, checkout, my account and the cart fragments request must not be served from a page cache. After a cache plugin or CDN change, add to the cache exclusions: `/cart`, `/checkout`, `/my-account`, and the cookies `woocommerce_cart_hash`, `woocommerce_items_in_cart`, `wp_woocommerce_session_*`. Check that a product added to the cart stays in the cart after a reload.

## Payments and keys

- Never print, store or send payment keys, webhook secrets or tokens. If a setting holds one, say that it is set, not its value.
- Do not switch a gateway between test and live mode. Do not enable or disable a gateway without being asked.

## Changing the design of shop pages

- Product, cart and checkout templates come from the theme or the block editor. Change them with the builder skill for the site (`divi5-native` or `gutenberg-build`) and keep the WooCommerce blocks or shortcodes in place: `[woocommerce_cart]`, `[woocommerce_checkout]`, the checkout blocks.
- Do not remove required checkout fields without being asked.

## Verify

After any change: load the shop, a product page, the cart and the checkout as a logged-out visitor. Add a product to the cart and reach the payment step. Stop before paying unless the user supplied a test order flow. Use the checks in `verify-before-done`.
