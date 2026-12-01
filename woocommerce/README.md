# Rutery Delivery for WooCommerce

**Development status: early implementation. Not ready for production stores.**

This directory contains the native WooCommerce plugin. It connects a store to the merchant's Rutery account using the public API. It does not require a paid middleware service or third-party SDK.

## Current implementation

- WooCommerce settings tab for the Rutery API URL, API key and merchant webhook secret.
- Read-only connection test using the authenticated orders endpoint.
- Native shipping-zone method with live quotes from `POST /quote`.
- Uses Rutery's USD amount for USD stores and VES amount for VES stores. Other store currencies are intentionally not converted or guessed.
- Creates a Rutery delivery only when an order that selected the Rutery shipping method enters Processing or Completed.
- Sends the customer phone as an international number based on the country associated with the shipping phone, falling back to the billing phone and billing country. Explicit international numbers are preserved.
- Uses a stable store-scoped `codigo_externo` (`WC-{store_fingerprint}-{order_id}`) so retries resolve to the original Rutery order without collisions between stores using the same merchant account.
- Saves Rutery order ID and tracking URL to WooCommerce order metadata.
- Registers a dedicated Rutery webhook subscription.
- Verifies HMAC-SHA256 signatures against the original request body, checks the five-minute timestamp window and deduplicates webhook IDs.
- Stores a separate Rutery delivery stage on the WooCommerce order. A delivered Rutery order moves a previously paid WooCommerce order to Completed; built-in Cash on Delivery orders remain Processing until the store confirms payment collection, with a clear order note.
- Shows the current Rutery delivery stage and linked Rutery order ID in the WooCommerce admin order, with a protected manual status refresh using `GET /orders/{id}/status`.
- Prevents delayed webhooks from reverting a delivery that has already reached a terminal state.
- Sends a cancellation request when a WooCommerce order is cancelled.
- Retries transient order-creation failures with bounded delays using WooCommerce Action Scheduler when available.
- Provides a nonce- and capability-protected manual retry action on eligible failed orders.

## Not complete yet

- The shipping method uses WooCommerce's native server-side shipping-method API, which the official WooCommerce Blocks documentation lists as supported without extra block-specific code. The plugin declares Cart/Checkout Blocks compatibility on that basis; a real Blocks checkout test is still pending before production release.
- Real-store integration tests have not been run.
- Local PHP syntax, webhook signature, phone normalization and delivery-status regression checks are included in the repository. Live order-status webhook delivery and manual status reconciliation still require acceptance testing in the connected WooCommerce store.
- Full operational error diagnostics and a certified compatibility matrix remain pending.
- Compatibility has not yet been certified against the current supported WordPress/WooCommerce matrix.

Do not interpret the current implementation list as production readiness.

## Download the installable package

A WordPress.org-compatible development ZIP is available through the stable [latest WooCommerce download](https://github.com/manuwarfare/rutery-integrations/raw/refs/heads/master/dist/latest/rutery-woocommerce.zip). Download it, then install it through WordPress Admin → Plugins → Add New Plugin → Upload Plugin. The URL stays the same when the plugin version changes.

The archive contains one top-level `rutery-delivery-for-woocommerce/` plugin folder, the plugin entry point, all runtime classes, the WordPress `readme.txt`, the `languages/` directory and the GPL license. Development tests and repository-only documentation are excluded.

This package uses the WordPress.org-compatible plugin folder slug. When replacing the earlier private development ZIP (which installed into `rutery-woocommerce/`), deactivate and delete that earlier plugin folder before installing this build. Do not run both folders at the same time. The integration keeps the same WooCommerce option names and Rutery order metadata, which remain in the database when the old plugin files are deleted.

## Local validation and package build

From the repository root:

```bash
bash scripts/test-woocommerce.sh
bash scripts/package-woocommerce.sh
```

The test runner lints every PHP file and runs the dependency-free webhook signature regression checks. The package script creates a versioned ZIP in `dist/` and refreshes the stable `dist/latest/rutery-woocommerce.zip` download; both contain a top-level `rutery-delivery-for-woocommerce/` plugin directory and exclude the development tests.

These local checks do not replace installation and checkout testing in a real WordPress/WooCommerce site. A successful ZIP build is not a production-readiness certification.

## Installation for development

1. Package the contents of this directory as `rutery-woocommerce.zip` (the plugin PHP file must be at the ZIP root).
2. In WordPress, open **Plugins → Add New Plugin → Upload Plugin** and upload the ZIP.
3. Activate **Rutery Delivery for WooCommerce**.
4. Open **WooCommerce → Settings → Rutery**.
5. Enter the Rutery API URL, the API key belonging to the merchant, and that merchant's webhook secret.
6. Save settings and use **Test Rutery connection**.
7. Use **Register / refresh Rutery webhooks**. The WordPress site must be publicly reachable over HTTPS.
8. Add **Rutery Delivery** to each WooCommerce shipping zone where it should be offered.

The webhook secret is obtained in Rutery under **Commerce Portal → Profile → Webhook secret**. It is not the API key.

## Order lifecycle

A delivery is created when WooCommerce moves an order to Processing or Completed. Pending-payment orders are not sent to Rutery. The external code is deterministic, includes a one-way fingerprint of the store URL to avoid collisions when one Rutery merchant connects multiple stores, and remains unchanged across retries.

The API requires the customer's name, phone and destination address. The plugin uses the shipping address, falling back to billing address when no shipping address exists. It prefers the shipping phone and its country, falling back to the billing phone and billing country. National numbers are converted to an explicit international form using WooCommerce's country calling-code data; numbers already entered internationally are preserved.

A Rutery quote is not a price reservation. Rutery calculates the delivery price again at order creation. If the final amount differs from the checkout quote, the plugin records the final amount and adds an order note for the administrator to review the difference. It does not silently rewrite an amount already charged to the customer.

## Webhook receiver

The receiver maps `order.created`, `order.assigned`, `order.at_pickup`, `order.on_way`, `order.delivered` and `order.cancelled` into a stored Rutery delivery stage. A delivered Rutery order changes the WooCommerce order to **Completed**; cancellation changes it to **Cancelled**. The admin order displays the latest Rutery stage. Because webhooks are delivered at least once and may arrive late, an older event cannot move a delivery backwards.

Administrators can use **Refresh status from Rutery** on an order to read the current state through `GET /orders/{id}/status`. This is a recovery path if a webhook delivery was missed; it also records the synchronization in the WooCommerce order notes. For the built-in Cash on Delivery gateway, delivery completion does not automatically confirm payment or change the WooCommerce order to Completed. The merchant must confirm collection first, following WooCommerce's COD workflow.

The callback URL is:

`https://STORE-DOMAIN/wp-json/rutery/v1/webhook`

The receiver verifies the exact canonical message documented by Rutery:

`v1\n{timestamp}\n{webhook_id}\n{raw_body}`

The signature header must match `sha256={hex_hmac_sha256}`. The receiver rejects stale timestamps and invalid signatures, then deduplicates `X-Webhook-ID`.

## Supported currency

Rutery returns both USD and VES amounts. This implementation only offers the shipping method when the WooCommerce store currency is USD or VES. It deliberately does not apply an invented exchange rate.

## Privacy and security

- API credentials remain in server-side WordPress options and are never sent to the shopper's browser.
- The webhook endpoint is public by design, but each request must pass HMAC verification.
- Do not enable webhook subscriptions until the correct merchant webhook secret is configured.
- Do not share WordPress debug logs containing customer details.
- Use HTTPS on the store and keep WordPress, WooCommerce and PHP updated.

## Manual test checklist

- [ ] Build the ZIP with `bash scripts/package-woocommerce.sh` and inspect its top-level folder.
- [ ] Install and activate the ZIP in a clean WordPress site with supported PHP and WooCommerce.
- [ ] Configure API URL, API key and webhook secret.
- [ ] Test connection with valid and invalid API keys.
- [ ] Confirm the shipping method appears only in configured zones.
- [ ] Quote an in-zone destination and verify the amount and currency.
- [ ] Quote an out-of-zone destination and confirm the method is unavailable.
- [ ] Complete a paid test order and confirm exactly one Rutery order is created.
- [ ] Verify a Venezuelan customer phone such as `04142300408` is sent to Rutery as `+584142300408` when the checkout country is Venezuela.
- [ ] Verify a prepaid order moved to Delivered by the rider becomes Completed in WooCommerce after the `order.delivered` webhook.
- [ ] Verify a Cash on Delivery order shows Rutery status Delivered but remains Processing until the merchant confirms collection and marks it Completed.
- [ ] Use **Refresh status from Rutery** to reconcile an order when a webhook is intentionally unavailable.
- [ ] Retry the same order creation and confirm the same Rutery order is returned.
- [ ] Register the webhook and inspect the subscription in Rutery.
- [ ] Deliver valid, invalid-signature, stale and duplicate webhook requests.
- [ ] Confirm dotted event names such as `order.delivered` update the matching WooCommerce status.
- [ ] Verify assigned, at-pickup, on-way, delivered and cancelled events.
- [ ] Cancel a WooCommerce order before rider pickup and inspect the Rutery response.
- [ ] Simulate network failure and verify bounded retry behavior.
- [ ] Verify the administrator-only manual retry button and nonce/capability checks.
- [ ] Verify tracking visibility to the administrator and customer.
- [ ] Test checkout using classic checkout and Checkout Blocks before claiming support.

## Version history

See [CHANGELOG.md](CHANGELOG.md).


## WordPress.org plugin icon

The official Rutery logo is prepared for the WordPress.org plugin directory in the separate repository path `wordpress.org-assets/woocommerce/`:

- `icon-128x128.png`: standard plugin directory icon.
- `icon-256x256.png`: high-DPI/retina icon.
- `icon.svg`: scalable vector version of the supplied Rutery artwork (with PNG fallbacks retained).

When publishing the branding update, copy these files into the plugin's WordPress.org SVN `assets/` directory, alongside `trunk/` (not into `trunk/assets/`). These directory assets are intentionally kept outside the installable plugin source and are not included in the WooCommerce ZIP. WordPress.org serves cached copies, so a new icon may take a while to appear after upload.
