# Changelog

## 0.1.3 - WordPress.org packaging and Plugin Check corrections

- Align the plugin text domain and package folder slug with the approved `for-woocommerce` trademark structure.
- Add nonce verification to settings-result query parameters.
- Add translator context comments and replace dynamic translation strings with literal strings.
- Add the `languages/` directory referenced by the plugin header.
- Add the WordPress `Tested up to` readme field for the current 7.1 series; verify this claim on a 7.1 installation before directory submission.

## 0.1.2 - Unreleased

- Keep WooCommerce's built-in Cash on Delivery orders in Processing after Rutery reports delivery. The separate Rutery delivery state becomes Delivered, with an order note reminding the merchant to confirm payment collection before marking the WooCommerce order Completed.
- Keep previously paid orders eligible to move to Completed after delivery.
- Add regression tests for COD and prepaid delivery completion behavior.

## 0.1.1 - Unreleased

- Normalize the delivery phone using the country attached to the selected shipping or billing phone, sending an explicit international number to Rutery.
- Map Rutery webhook/API delivery states into an explicit WooCommerce order status and an admin-visible Rutery delivery status.
- Add a protected manual status refresh using Rutery's read-only order-status endpoint for recovery when a webhook was missed.
- Prevent delayed/out-of-order webhook deliveries from downgrading a delivered or cancelled order.
- Add dependency-free phone normalization and delivery-status regression tests.

## 0.1.0 - Unreleased

- Initial development foundation.
- Rutery API client, WooCommerce settings, native shipping-zone method, order lifecycle hooks and signed webhook receiver.
- Not production-ready; real Checkout Blocks verification and integration test coverage remain pending.

- Fixed webhook event matching so Rutery's dotted event identifiers are preserved.
- Added deterministic HMAC signature regression tests and local PHP lint runner.
- Added reproducible WordPress plugin ZIP packaging script.
- Added an administrator-only, nonce-protected manual retry control for failed Rutery delivery creation.
- Corrected the HMAC canonical string to use the exact newline bytes required by Rutery.
