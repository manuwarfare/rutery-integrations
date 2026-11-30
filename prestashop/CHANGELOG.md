# Changelog

## 0.1.0 - Unreleased

- Initial native PrestaShop carrier module foundation.
- Live Rutery quote support in native carrier calculation.
- Rutery API client, order handoff, store-scoped idempotency key and customer phone normalization.
- Order-specific tracking and Rutery logistics status persistence.
- HMAC webhook receiver with timestamp validation and persistent delivery-ID deduplication.
- Admin/customer order tracking display and manual status reconciliation.
- PrestaShop-to-Rutery cancellation request and administrator retry for failed order handoff.
- Dependency-free phone, webhook signature and status-mapping regression tests.
- Not production-certified. Real PrestaShop 8.2/9.2 installation and checkout tests remain pending.
