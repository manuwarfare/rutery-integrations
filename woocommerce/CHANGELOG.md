# Changelog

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
