# Threat model: CHIP for WooCommerce

<!-- threat-model-format: 1 -->

> Owners: CHIPAsia. Adopted 2026-12-10. Review changes to this file like changes to code.
> Statements marked `(assumed)` are deployment facts that the repository does not contain.

## System

A WordPress plugin that adds CHIP payment methods to WooCommerce checkout (classic and Blocks). It runs inside the
merchant's own WordPress site, which is internet-facing `(assumed)`, and talks to the CHIP payment gateway over
HTTPS. Each site is a single merchant; the plugin keeps no cross-merchant data `(assumed)`. The gateway sends payment
results to the store's public `wc-api` callback. The plugin does not run its own server.

The source repository and its workflows are public on GitHub. Releases are cut by maintainers from protected
`vX.Y.Z` tags; the tag protection is a repository setting, not a workflow check.

WooCommerce debug logging is off by default. When enabled, WooCommerce writes to `wp-content/uploads/wc-logs/` with a
random suffix and protects the directory with `.htaccess` on Apache; other web servers are a deployment fact
`(assumed)`. The WooCommerce log viewer in wp-admin is available to roles with `manage_woocommerce`.

Shipped: `chip-for-woocommerce.php`, `includes/`, `assets/` (built JS/CSS/logos), `readme.txt`, `changelog.txt`,
`uninstall.php`. Not shipped: `tests/`, `scripts/`, `resources/`, `.github/`, `vendor/`, `node_modules/`, `docs/`,
`composer.*`, `package*.json` (see `.gitattributes`).

## Principals

- **P1 Unauthenticated remote visitor**: anyone on the internet. Controls the `wc-api` callback query string
  (`id`, `tokenization`, `process_payment_method_change`), the `X-Signature` header and its body, and the public
  REST route under `/wp-json/chip/v1/`. Trusted for: nothing.
- **P2 Customer** (guest or logged in): controls cart/order contents within WooCommerce rules, the selected payment
  method, the submitted saved-token id, subscription change-payment-method form fields, and the browser DOM.
  Trusted for: paying their own orders and managing their own subscriptions only.
- **P3 Shop Manager (default WooCommerce role)**: controls the capture/void/accept-mismatch AJAX requests, order
  screens, gateway settings and the CHIP Payment Methods screen. Holds `manage_woocommerce`, `edit_shop_orders` and
  the other WooCommerce core capabilities by default (`WC_Install::get_core_capabilities()`), but not the
  object-specific `edit_shop_subscription_payment_method`, which WooCommerce Subscriptions grants to the
  subscription's customer (`wcs_user_has_capability()`). Trusted for: operating and configuring the store, not for
  changing another customer's subscription card.
- **P4 Administrator**: full control of the site and database. Trusted for: everything except protecting shoppers
  from code the plugin itself injects.
- **P5 Repository collaborator with write/release rights**: controls branches, tags, releases and workflow runs.
  Maintainers can push protected `vX.Y.Z` tags. Trusted for: code review and releases through the documented
  process, not for publishing unreviewed code.
- **P6 CHIP payment gateway (external)**: sends signed callbacks and API responses. Trusted for: payment facts it
  signs or returns over TLS. Its responses are still untrusted input to parse and to bind to an order.

## Assets

- **A1 Payment credentials**: CHIP secret key, gateway public key, recurring tokens, saved-card tokens.
- **A2 Order and customer data**: PII, order keys, order-received and download URLs.
- **A3 Money movement**: which orders are paid, captured, voided or refunded, and for how much.
- **A4 Checkout integrity**: amount, currency, payment method, and which customer a saved card belongs to.
- **A5 Release integrity**: the plugin archive published to WordPress.org SVN and GitHub releases.

## Wanted

- **W1** An unauthenticated visitor changes the state of, or reads the order key of, another customer's order
  through the public callback or REST route. Where: S1, S5. Why: money and PII cross a customer boundary.
- **W2** A customer attaches another customer's saved card to their subscription, or changes another customer's
  subscription payment method. Where: S2, S4. Why: future renewals charge the wrong card.
- **W3** An order is completed for the wrong order, amount or currency (callback confusion, replay, edited total).
  Where: S1, S2. Why: goods ship without payment.
- **W4** A refund or capture is reported successful while the gateway did not confirm it. Where: S3. Why: the
  merchant's books and the customer's money disagree.
- **W5** A secret key, recurring token, cardholder name, masked PAN or customer PII is written to a log or returned
  to a principal that should not read it. Where: S1, S5.
- **W6** Code that was not reviewed and released as documented reaches a WordPress.org or GitHub release. Where: S6.
- **W7** Stored script execution reaches a shopper's checkout or the card form, from a value a Shop Manager can edit.
  Where: S2, S5. Why: P3 is lower-trust than P4 and its input reaches every shopper.

## Not wanted

- **N1** Release-pipeline abuse by an actor whom the GitHub repository policy already allows to push a protected
  `vX.Y.Z` tag. Reason: that actor already holds release authority. Source: owner decision, 2026-12-10.
- **N2** Defects in dev-only tooling (`tests/`, `scripts/`, most `.github/` jobs) that cannot affect shipped code or
  the release artifact. Reason: does not ship. Source: `.gitattributes`.

## Validation

- **V1** A finding names the principal, the exact request or input, the handler path, and the observable result
  (order marked paid/failed, token attached, money moved, data disclosed).
- **V2** For authorization findings, name the missing capability or ownership check and a second customer or
  subscription that the same request reaches.
- **V3** For callback findings, show whether the request is signed or unsigned, how the payment is resolved, and why
  the order binding and amount check do not stop the result.
- **V4** For refund/capture findings, show the gateway response that was treated as success.
- **V5** For disclosure findings, name the reader, the file or artifact, and the exact value exposed. A log finding
  must name a reader other than the customer: by default a role with `manage_woocommerce` through the WooCommerce
  log viewer, filesystem access, or a web server that serves `uploads/wc-logs` `(assumed)`.
- **V6** This repository has no security test harness. A source-only review may state a deployment fact as
  `needs validation` with the owner-observed check instead of executing code.

## Surfaces

### S1 Public payment callback (`wc-api`)

- paths: `includes/class-chip-woocommerce-gateway.php`, `includes/class-chip-woocommerce-api.php`
- reached by: P1, P6
- input: `?id=`, `?tokenization=yes`, `?process_payment_method_change=yes`, `X-Signature`, raw request body,
  and the gateway's JSON purchase payload
- invariants:
  - **I1** A callback payment is the order's stored purchase or one of its recorded earlier attempts.
    Enforced: `includes/class-chip-woocommerce-gateway.php` `validate_callback_payment`.
  - **I2** A completed order's paid amount and currency equal the order total and currency.
    Enforced: `includes/class-chip-woocommerce-gateway.php` `payment_matches_order_amount`.
  - **I3** A signed callback body verifies with the gateway public key before it is used.
    Enforced: `includes/class-chip-woocommerce-gateway.php` `handle_callback_order` (`openssl_verify`).
  - **I4** A tokenization purchase belongs to the purchase this site started for that user.
    Enforced: `includes/class-chip-woocommerce-gateway.php` `validate_token_purchase_owner`.
  - **I5** Callback and requery processing for one order is serialized.
    Enforced: `includes/class-chip-woocommerce-gateway.php` `get_lock` / `release_lock`.
  - **I6** A callback body above 1 MB is rejected before signature verification.
    Enforced: `includes/class-chip-woocommerce-gateway.php` `read_callback_body`.
- sinks: `payment_complete()`, `update_status()`, `store_recurring_token()`, `wp_safe_redirect( get_return_url() )`,
  `WC()->cart->empty_cart()`.

### S2 Checkout (classic and Blocks)

- paths: `includes/class-chip-woocommerce-gateway.php`, `includes/class-chip-woocommerce.php`,
  `includes/blocks/*.php`, `includes/js/*.js`, `resources/js/frontend/*.js`
- reached by: P2
- input: cart/order contents, posted `chip_payment_method`, saved-token id
  (`wc-<gateway id>-payment-token`), Blocks `payment_data`, billing/shipping fields, card form fields
- invariants:
  - **I1** A submitted saved token belongs to the order's customer and to this gateway.
    Enforced: `includes/class-chip-woocommerce-gateway.php` `process_payment` (`get_user_id()` comparison).
  - **I2** The purchase amount and currency sent to the gateway come from the WooCommerce order, not from request
    data. Enforced: `includes/class-chip-woocommerce-gateway.php` `process_payment`
    (`purchase.total_override` from `$order->get_total()`).
  - **I3** The direct-post URL handed to the browser is escaped before it is returned.
    Enforced: `includes/class-chip-woocommerce-gateway.php` `process_payment_with_context` (`esc_url_raw`).
- sinks: `create_payment()` (amount, currency, method whitelist), card data POST to `direct_post_url`, redirect to
  the gateway checkout page, checkout fee calculation.

### S3 Order money operations (capture, void, mismatch, refund)

- paths: `includes/class-chip-woocommerce-capture-payment.php`, `includes/class-chip-woocommerce-void-payment.php`,
  `includes/class-chip-woocommerce-gateway.php`
- reached by: P3
- input: `order_id`, action nonce, capture/void/accept-mismatch request, refund amount and reason
- invariants:
  - **I1** Capture, void and accept-mismatch require a nonce bound to the order and `edit_shop_orders`.
    Enforced: `includes/class-chip-woocommerce-capture-payment.php` `ajax_capture_payment`,
    `includes/class-chip-woocommerce-void-payment.php` `ajax_void_payment`.
  - **I2** Accepting a mismatched payment requires `manage_woocommerce`.
    Enforced: `includes/class-chip-woocommerce-capture-payment.php` `ajax_accept_mismatch_payment`.
  - **I3** A refund is reported successful only when the gateway returns a successful refund.
    Enforced: `includes/class-chip-woocommerce-gateway.php` `process_refund`.
  - **I4** Capture and void apply only to orders marked capturable/voidable and not expired.
    Enforced: `includes/class-chip-woocommerce-capture-payment.php` `ajax_capture_payment`,
    `includes/class-chip-woocommerce-void-payment.php` `ajax_void_payment`.
  - **I5** Capture for one order is serialized and the grant is cleared when the payment completes.
    Enforced: `includes/class-chip-woocommerce-capture-payment.php` `ajax_capture_payment`,
    `maybe_auto_capture_on_status_change`; `includes/class-chip-woocommerce-gateway.php` `payment_complete`.
- sinks: `capture_payment()`, `release_payment()`, `refund_payment()`, order status and meta writes.

### S4 Subscription payment methods

- paths: `includes/class-chip-woocommerce-gateway.php`, `includes/class-chip-woocommerce-admin-token.php`
- reached by: P2, P3
- input: saved-token id in the change-payment-method form, `?change_payment_method=<id>`, subscription id in the
  callback, admin saved-card metabox fields
- invariants:
  - **I1** A saved card attached to a subscription belongs to that subscription's customer and gateway.
    Enforced: `includes/class-chip-woocommerce-gateway.php` `handle_change_payment_method_shortcode`,
    `includes/class-chip-woocommerce-admin-token.php` `save_token_metabox`.
  - **I2** Starting a payment-method change for a subscription requires
    `edit_shop_subscription_payment_method`.
    Enforced: `includes/class-chip-woocommerce-gateway.php` `process_payment`.
  - **I3** A change callback's payment reference is the subscription it changes.
    Enforced: `includes/class-chip-woocommerce-gateway.php` `handle_payment_method_change`.
- sinks: `store_recurring_token()`, `add_payment_token()`, `auto_charge()` (`charge_payment()`).

### S5 Admin configuration, REST and diagnostics

- paths: `includes/class-chip-woocommerce-payment-blocks-admin.php`, `includes/class-chip-woocommerce.php`,
  `includes/class-chip-woocommerce-api.php`, `includes/class-chip-woocommerce-site-health.php`,
  `includes/class-chip-woocommerce-payment-details.php`
- reached by: P1 (REST banks), P3
- input: gateway/block settings, description, logo, method whitelist, REST path parameters, order ids on the
  details box, Site Health requests
- invariants:
  - **I1** Admin POST actions check `manage_woocommerce` and a nonce before writing options.
    Enforced: `includes/class-chip-woocommerce-payment-blocks-admin.php` `handle_save`, `handle_delete`,
    `handle_toggle`.
  - **I2** The gateway Authorization header is redacted before it is logged.
    Enforced: `includes/class-chip-woocommerce-api.php` `request`.
  - **I3** Order payment details are escaped when rendered.
    Enforced: `includes/class-chip-woocommerce-payment-details.php` `render_detail_row` call sites.
  - **I4** The public banks route requires a valid `wp_rest` nonce from the `X-WP-Nonce` header.
    Enforced: `includes/class-chip-woocommerce.php` `banks_endpoint_permission`.
  - **I5** A bank-list refresh is rate-limited per caller; responses served from the cache are not counted.
    Enforced: `includes/class-chip-woocommerce.php` `maybe_throttle_bank_fetch`.
- sinks: option writes (`update_option`), outbound HTTP to the gateway, WooCommerce debug log, order meta display.

### S6 Release pipeline

- paths: `.github/workflows/*.yml`, `scripts/*`, `package.json`, `composer.json`
- reached by: P5
- input: branch/tag pushes, `workflow_dispatch` inputs, GitHub release events and tag names, dependency resolution
- invariants:
  - **I1** A pushed `vX.Y.Z` tag publishes only when it matches all four version locations.
    Enforced: `.github/workflows/deploy.yml` "Verify the tag matches the plugin version".
  - **I2** Development files are excluded from the shipped archive by export rules.
    Enforced: `.gitattributes`.
  - **I3** Builds install JavaScript dependencies from the committed lockfile with `npm ci`.
    Enforced: `.github/workflows/deploy.yml`, `.github/workflows/release-zip.yml`.
- sinks: `svn` commit and tag, `gh release upload`, `git archive`, npm build scripts.

## Global invariants

- **G1** Every admin state-changing handler checks a capability and a nonce before it writes an option or payment
  state. Enforced: `includes/class-chip-woocommerce-payment-blocks-admin.php` `handle_save`/`handle_delete`/
  `handle_toggle`, `includes/class-chip-woocommerce-capture-payment.php` `ajax_capture_payment`,
  `includes/class-chip-woocommerce-void-payment.php` `ajax_void_payment`.
- **G2** The gateway secret key and public key are read on the server and are not localized into checkout
  JavaScript. Enforced: `includes/class-chip-woocommerce-gateway.php` `api()`,
  `includes/blocks/class-chip-woocommerce-gateway-blocks-support.php` `get_payment_method_data`.
