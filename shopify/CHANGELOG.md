# Changelog

## 0.1.0 - Shopify integration foundation

- Add standalone OAuth-based multi-store app foundation for Shopify.
- Add encrypted per-store credentials and persistent MariaDB storage.
- Add native carrier-service creation and Rutery live-rate callback.
- Add signed and deduplicated Shopify/Rutery webhooks.
- Add encrypted order webhook queue and CLI worker for idempotent order creation and pre-pickup cancellation requests.
- Add local delivery status synchronization.
- Add initial privacy webhook receipt/audit handling; full customer-data erasure remains a public-release blocker.
- Document Shopify shipping-plan, protected-data, and API 2026-10 requirements.
