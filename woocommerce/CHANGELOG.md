# Changelog

## 0.1.0 - Unreleased

- Initial development foundation.
- Rutery API client, WooCommerce settings, native shipping-zone method, order lifecycle hooks and signed webhook receiver.
- Not production-ready; real Checkout Blocks verification and integration test coverage remain pending.

- Fixed webhook event matching so Rutery's dotted event identifiers are preserved.
- Added deterministic HMAC signature regression tests and local PHP lint runner.
- Added reproducible WordPress plugin ZIP packaging script.
- Added an administrator-only, nonce-protected manual retry control for failed Rutery delivery creation.
- Corrected the HMAC canonical string to use the exact newline bytes required by Rutery.
