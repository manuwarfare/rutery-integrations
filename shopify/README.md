# Rutery Delivery for Shopify

**Status: foundation / private development. Not ready for Shopify App Store submission.**

This directory contains an independent PHP application for a future public, multi-merchant Shopify integration. It does not modify the Rutery backend or the WooCommerce and PrestaShop connectors.

## Implemented in this foundation

- Standalone, non-embedded Shopify OAuth authorization-code flow.
- Per-shop offline access token storage using AES-256-GCM encryption.
- Browser-session-bound, expiring, one-time OAuth state.
- Store-specific Rutery API key and webhook secret, encrypted at rest.
- Shopify Admin GraphQL API client pinned to version 2026-10.
- Native Shopify carrier service registration through carrierServiceCreate.
- Carrier callback that requests a live Rutery quote and returns Shopify's rates response.
- USD and VES quote mapping, including Shopify minor-unit pricing.
- Secure opaque per-store callback token; raw token is encrypted and only its hash is used for lookup.
- Shopify orders/create and orders/cancelled webhooks with raw-body HMAC verification, webhook-ID deduplication, and encrypted queue payloads.
- CLI worker that creates Rutery deliveries only when the order selected Rutery Delivery, uses a store-scoped idempotency code, and retries transient Rutery API failures.
- Rutery outgoing webhook verification using Rutery's exact canonical HMAC format.
- Local delivery status synchronization with monotonic state protection.
- Shopify app-uninstalled handling and compliance webhook receipt/audit records.
- Dependency-free core regression tests and PHP lint script.

## Important Shopify requirements

### Carrier-calculated shipping eligibility

Shopify carrier-calculated shipping is not available on every plan. It is included on Advanced and Plus, and may be available on Grow under Shopify's qualifying annual-billing or feature-add-on conditions. Basic stores generally cannot use third-party calculated carrier rates. Confirm the specific store's eligibility before testing or promising live checkout rates.

Shopify's 2026-10 API no longer automatically adds a newly created carrier service to the General shipping profile or to any shipping zone. After installation, the merchant must open **Settings → Shipping and delivery**, edit the relevant shipping profile and zone, and add the Rutery calculated rate. The app's settings page links to this screen.

Official references:
- [Carrier service creation](https://shopify.dev/docs/api/admin-graphql/2026-10/mutations/carrierServiceCreate)
- [Carrier-service shipping-profile change in 2026-10](https://shopify.dev/changelog/posts/carrier-services-will-no-longer-be-automatically-added-to-the-default-shipping-profile)
- [Third-party calculated shipping eligibility](https://help.shopify.com/en/manual/fulfillment/setup/shipping-rates/third-party-carrier-calculated-shipping)

### Public distribution and protected customer data

This is an OAuth-based multi-store app foundation. A public Shopify App Store release still requires a registered public app, Shopify review, approved scopes, an HTTPS-hosted production application, and the required protected-customer-data approval.

Rutery needs the recipient's name, phone number, and delivery address. The public app must request Shopify protected customer data Level 2 access for the exact fields it needs and meet Shopify's data-protection requirements.

The app TOML declares the mandatory compliance topics (customers/data_request, customers/redact, and shop/redact). **The privacy workflow is not release-complete:** the current Rutery API does not expose a scoped customer-data erasure endpoint. customers/data_request and customers/redact are recorded as action_required; they are not automatically fulfilled against Rutery's operational records. Do not submit this build for App Store review until an approved retention/erasure process and any required backend API support are implemented and tested. shop/redact deletes this app's local shop data, but does not erase historical operational records in Rutery.

Official references:
- [Protected customer data requirements](https://shopify.dev/docs/apps/launch/protected-customer-data)
- [Mandatory compliance webhooks in app configuration](https://shopify.dev/docs/apps/build/cli-for-apps/app-configuration)
- [Verify webhook deliveries](https://shopify.dev/docs/apps/build/webhooks/verify-deliveries)

## Current functional flow

1. Merchant installs the public app through Shopify OAuth.
2. Merchant enters their Rutery merchant API key and webhook secret in the app settings page.
3. The app checks the Rutery API connection, creates a Shopify carrier service, and registers a per-store Rutery webhook subscription.
4. Merchant manually adds the Rutery rate to the desired Shopify shipping profile and zones.
5. Shopify posts a checkout destination to the rate callback. The app calls POST /api/v1/quote with direccion_destino. Rutery's coverage and tariff rules remain the source of truth.
6. If the destination is supported and the shop currency is USD or VES, the app responds with service_name, description, service_code, currency, and total_price in minor units. Unsupported/out-of-coverage destinations return an empty rates array. Temporary upstream failures return HTTP 503 so Shopify can use another configured rate.
7. Shopify sends orders/create. The app verifies HMAC, deduplicates the delivery, encrypts the payload into a short-lived queue, and returns quickly.
8. The CLI worker ignores orders that did not select Rutery Delivery. For Rutery orders it normalizes the recipient phone where the country's calling code is known, builds a stable codigo_externo (SH-{shop fingerprint}-{Shopify order ID}), and calls POST /api/v1/orders/create.
9. Shopify orders/cancelled is queued. The worker asks Rutery to cancel only under Rutery's own pre-pickup business rules. A Rutery CANNOT_CANCEL response is not treated as a successful cancellation.
10. Rutery webhooks update the local delivery status for the corresponding Shopify order mapping.

### Deliberate current limitations

- This foundation does not yet create Shopify fulfillments, post delivery events into Shopify's fulfillment timeline, or expose the Rutery tracking link inside the Shopify order admin/customer account. The tracking URL is currently retained in the app's mapping table.
- Delivery statuses are synchronized into this app's database only. The next stage should use Shopify's current fulfillment GraphQL mutations, after confirming the exact permissions and order-fulfillment model on a development store.
- The initial dispatch trigger is orders/create, so a Rutery-selected COD order is sent to Dispatch when created, not when marked paid.
- The phone calling-code map is intentionally explicit. International numbers already starting with + or 00 are preserved; a national number from an unsupported country is rejected instead of being guessed.
- The rate callback has no cross-shop or address cache yet. Rutery's quote endpoint has merchant-level rate limits; load testing and an appropriate short-lived cache/rate guard are required before production rollout.
- Carrier-service registration can succeed while the merchant still has to attach the service to a profile/zone manually.
- **Known setup limitation:** each submission of the settings form currently registers a Rutery webhook subscription. Repeating “Save and connect” can create duplicate subscriptions; idempotent reuse/replacement and remote cleanup are part of the next development phase. Do not use repeated setup submissions on a live store until this is fixed.
- Shopify app uninstallation disables local processing and late Rutery webhooks are acknowledged as ignored. Automatic deletion of the remote Rutery webhook subscription is not implemented yet.
- App Store submission is blocked until privacy requests can be completed against all systems that process customer data.

## Requirements

- PHP 8.1 or later (PHP 8.3 recommended).
- Extensions: cURL, PDO MySQL, OpenSSL, JSON, mbstring.
- MariaDB 10.6+ or MySQL 8+.
- A public HTTPS host with a stable URL.
- A Shopify Dev Dashboard app with public-distribution configuration and OAuth credentials.
- A Rutery merchant account with an API key and webhook secret for each connected store.
- A Shopify plan with carrier-calculated shipping eligibility for live checkout rates.

The app is non-embedded and does not require a Node.js runtime or Composer dependencies.

## Local / server setup

1. Point the web server document root to shopify/public, not to the repository root.
2. Route non-file paths to public/index.php (an Apache .htaccess is included).
3. Create a private MariaDB database and apply shopify/database/schema.sql.
4. Copy shopify/.env.example to shopify/.env outside the public document root. Set restrictive permissions (for example chmod 640) and configure APP_BASE_URL (HTTPS), SHOPIFY_API_KEY, SHOPIFY_API_SECRET, SHOPIFY_ENCRYPTION_KEY, DB_DSN, DB_USER, DB_PASSWORD, and RUTERY_API_BASE.
5. Generate the encryption key with: php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
6. Update shopify.app.toml with the real client ID and public URL. Keep credentials out of Git.
7. Configure the callback URL exactly as APP_BASE_URL/auth/callback in the Shopify Dev Dashboard.
8. Deploy/update the app configuration with Shopify CLI so scopes and webhooks are registered for the app.
9. Install using https://APP_BASE_URL/install?shop=example.myshopify.com.
10. In app settings, enter the Rutery API key and merchant-specific webhook secret from Rutery's Commerce Portal.
11. Add the carrier-calculated rate to the intended Shopify shipping profile and zone.
12. Schedule the queue worker once per minute, for example:
    ~~~
    * * * * * cd /path/to/rutery-integrations && /usr/bin/php shopify/bin/worker.php 20 >> /path/to/private/logs/shopify-worker.log 2>&1
    ~~~

Do not expose shopify/.env, shopify/database, shopify/src, or shopify/bin through the web server. Only shopify/public is the document root.

## Routes

| Method | Route | Purpose |
| --- | --- | --- |
| GET | /health | Health check |
| GET | /install?shop={shop}.myshopify.com | Begin OAuth |
| GET | /auth/callback | Verify callback, exchange authorization code, persist installation |
| GET/POST | /settings | Store Rutery credentials and register carrier/webhook |
| POST | /rates/{opaque-token} | Shopify carrier-rate callback |
| POST | /webhooks/shopify | Shopify order, uninstall, and compliance webhooks |
| POST | /webhooks/rutery/{opaque-token} | Rutery delivery-status webhook |

## Rutery API contract used

Base URL defaults to https://rutery.com/api/v1 and can be overridden globally with RUTERY_API_BASE.

- POST /quote: direccion_destino; source of truth for coverage, USD/VES price, and tariff calculation.
- POST /orders/create: cliente_final_nombre, cliente_final_telefono, direccion_destino, stable codigo_externo; Rutery dispatches the new order.
- POST /orders/{id}/cancel: requires motivo; cancellation is accepted only before rider pickup.
- POST /webhook-subscriptions: per-store targetUrl, source shopify, six supported order events; the response includes numeric id.
- Outgoing Rutery webhook signature: X-Signature-256: sha256=..., canonical bytes v1\n{timestamp}\n{webhook_id}\n{raw_body}, with X-Webhook-Timestamp and X-Webhook-ID.

API errors are evaluated by HTTP status and error.code; the business detail is error.details.message when present. No error response is treated as a successful order/cancellation.

## Tests

Run:

~~~
bash scripts/test-shopify.sh
~~~

The test suite checks PHP syntax, shop-domain validation, OAuth and webhook HMACs, replay timestamp rejection, AES-GCM secret round trips, Venezuelan phone normalization, address mapping, Rutery shipping detection, store-scoped idempotency codes, and delivery-status monotonicity.

These dependency-free tests do not replace installation and end-to-end checkout testing in a real Shopify development store. No Shopify OAuth, carrier checkout, live Rutery API call, App Store review, or full database/worker integration test has been completed in this foundation PR.
