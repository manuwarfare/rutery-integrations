# Rutery Integrations

Official, open-source integrations between [Rutery](https://rutery.com) and ecommerce platforms.

All platform plugins and connectors live in this repository, each isolated in its own directory and released independently. The Rutery application backend remains a separate repository.

## Platforms

| Platform | Directory | Status |
| --- | --- | --- |
| WooCommerce | `woocommerce/` | Merged development baseline; live store flow verified; release certification continues |
| PrestaShop | `prestashop/` | Development module ZIP: `dist/rutery-prestashop-0.1.8.zip`; PrestaShop 9.1.4 live validation pending |
| Shopify | `shopify/` | Planned |

## WooCommerce test package

A WordPress-installable ZIP is available at [`dist/rutery-woocommerce-0.1.4.zip`](https://github.com/manuwarfare/rutery-integrations/blob/master/dist/rutery-woocommerce-0.1.4.zip) on `master`. Download it and upload it in WordPress Admin → Plugins → Add New Plugin → Upload Plugin. This is a test build, not a production-certified release.

## Local development checks

WooCommerce PHP syntax, webhook, phone normalization and delivery-status regression checks:

```bash
bash scripts/test-woocommerce.sh
```

Build the installable WordPress ZIP:

```bash
bash scripts/package-woocommerce.sh
```

The package is generated under `dist/`. Live WordPress installation, classic checkout and Checkout Blocks acceptance tests remain mandatory before a public production release.

## PrestaShop development

A PrestaShop-installable development ZIP is available at [`dist/rutery-prestashop-0.1.8.zip`](https://github.com/manuwarfare/rutery-integrations/blob/feat/prestashop-foundation/dist/rutery-prestashop-0.1.8.zip) on the PrestaShop development branch. Upload it through **Modules → Module Manager → Upload a module**. See [the PrestaShop integration README](prestashop/README.md) for configuration, behavior and acceptance checks.

Declared compatibility metadata: PrestaShop 8.2.0 through 9.x with PHP 8.1+. Current live acceptance target: PrestaShop 9.1.4. This is not yet certified against live stores. Version 0.1.8 dispatches from PrestaShop's OrderState `paid` flag, independent of gateway; the native COD validation state is the unpaid exception. The module retains PrestaShop 9.1.4 carrier diagnostics, includes the original Rutery brand mark as a valid 32 × 32 PNG, checks webhook/manual status persistence before reporting success, and captures a dedicated required delivery phone inside the selected Rutery carrier option, without changing global PrestaShop address requirements.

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
