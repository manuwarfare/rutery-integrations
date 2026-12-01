# Rutery Integrations

Official, open-source integrations between [Rutery](https://rutery.com) and ecommerce platforms.

All platform plugins and connectors live in this repository, each isolated in its own directory and released independently. The Rutery application backend remains a separate repository.

## Platforms

| Platform | Directory | Status |
| --- | --- | --- |
| WooCommerce | `woocommerce/` | WordPress.org review-fix build 0.1.3; live platform validation continues |
| PrestaShop | `prestashop/` | Version 0.1.11; core flow live-tested on PrestaShop 9.1.4 + Hummingbird; broader compatibility certification pending |
| Shopify | `shopify/` | Private development foundation; production and App Store validation pending |

## WooCommerce test package

A WordPress.org-compatible development ZIP is available through the stable [latest WooCommerce download](https://github.com/manuwarfare/rutery-integrations/raw/refs/heads/master/dist/latest/rutery-woocommerce.zip). Upload it through WordPress Admin → Plugins → Add New Plugin → Upload Plugin. The URL does not contain a version number and is refreshed by `scripts/package-woocommerce.sh` whenever a new package is built. This is a test build, not a production-certified release.

Run its local checks:

```bash
bash scripts/test-woocommerce.sh
```

Build the installable package:

```bash
bash scripts/package-woocommerce.sh
```

Live WordPress installation, classic checkout and Checkout Blocks acceptance tests remain mandatory before a public production release.

## PrestaShop integration

The current PrestaShop module is available through the stable [latest PrestaShop download](https://github.com/manuwarfare/rutery-integrations/raw/refs/heads/master/dist/latest/rutery-prestashop.zip). Upload it through **Modules → Module Manager → Upload a module**. The URL does not contain a version number and is refreshed by `scripts/package-prestashop.sh` whenever a new package is built. See [the PrestaShop integration README](prestashop/README.md) for setup, behavior and the detailed test checklist.

The module implements a native PrestaShop carrier with live Rutery quotes, a carrier-specific required delivery phone field, state-based order handoff, signed and deduplicated webhooks, manual delivery-status refresh, cancellation handoff, and customer/admin tracking visibility. The 0.1.9 status-persistence fix and the 0.1.11 module-icon update have been confirmed in the live PrestaShop 9.1.4 + Hummingbird store.

The module declares compatibility metadata for PrestaShop 8.2.0 through 9.x and PHP 8.1+, but live verification has been performed on PrestaShop 9.1.4 + Hummingbird. Compatibility with the full declared version range, multi-shop configurations, taxes and third-party one-page checkouts is not certified yet.

Run its local PHP lint and dependency-free regression checks:

```bash
bash scripts/test-prestashop.sh
```

Build the installable module ZIP:

```bash
bash scripts/package-prestashop.sh
```

## Rutery API

Base URL: `https://rutery.com/api/v1`

Authentication: `Authorization: Bearer API_KEY`

- `POST /quote`
- `POST /orders/create`
- `GET /orders`
- `GET /orders/{id}/status`
- `POST /orders/{id}/cancel`
- `GET|POST /webhook-subscriptions`
- `DELETE /webhook-subscriptions/{id}`

Connectors must follow the API implementation and published contract. They must not calculate delivery prices independently.

### Contract requirements

- A quote does not reserve a price. Rutery recalculates delivery when creating the order.
- Send a stable `codigo_externo` for each platform order. Identical retries are idempotent; reusing the code with different data returns `409 IDEMPOTENCY_CONFLICT`.
- Preserve Rutery's returned order ID and `tracking_url`.
- Cancellation requires a reason and is only allowed before rider pickup.
- Webhooks are at-least-once. Verify HMAC-SHA256 against the raw body, validate `X-Webhook-Timestamp`, and persistently deduplicate `X-Webhook-ID`.
- The webhook secret is separate from the API key. Merchants manage it in Rutery Commerce Portal → Profile → Webhook secret.

## Development principles

- Open source and platform-native APIs first.
- No mandatory paid SaaS dependency.
- Never commit API keys, webhook secrets, store credentials, or production data.
- Keep platform connectors isolated, with independent versions, tests, documentation, and pull requests.
- Backend changes, if genuinely required, must be proposed separately in `manuwarfare/rutery.com`.
- Document actual behavior and distinguish automated tests from live integration tests.
- Do not claim platform compatibility until the relevant checkout, order lifecycle, security, and supported-version tests pass.

## Repository structure

```
woocommerce/
prestashop/
shopify/
docs/
.github/
```

## License

GNU General Public License v2 or later (GPL-2.0-or-later), suitable for WordPress plugin distribution. Individual platform directories will document any additional platform-specific licensing requirements.


## WordPress.org listing artwork

Rutery's WooCommerce directory icon files are maintained separately from the installable plugin source in `wordpress.org-assets/woocommerce/`. Copy `icon.svg`, `icon-128x128.png` and `icon-256x256.png` into the plugin's WordPress.org SVN `assets/` directory (sibling of `trunk/`) when publishing the assets. See [the WordPress.org plugin asset guide](https://developer.wordpress.org/plugins/wordpress-org/plugin-assets/).


## Shopify foundation

The standalone Shopify app foundation is maintained in `shopify/`. It includes OAuth installation, per-store encrypted credentials, Rutery carrier-rate callbacks, queued order handoff, and signed delivery-status webhooks. It remains a private development foundation, not a production deployment or Shopify App Store-ready release.

See [the Shopify integration README](shopify/README.md) for setup, supported flow, carrier-rate plan eligibility, privacy requirements, and current limitations. The source is isolated from the WooCommerce and PrestaShop packages and is not included in either installable ZIP.

The next development phase must address the documented privacy/erasure workflow, fulfillments and customer-facing tracking, rate caching/load testing, and safe lifecycle management of per-store Rutery webhook subscriptions before any real-store rollout.
