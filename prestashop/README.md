# Rutery Delivery for PrestaShop

**Status: development foundation. Not production-certified.**

This module adds Rutery as a native PrestaShop carrier. It uses PrestaShop's carrier module API, calls Rutery for the delivery price, creates a Rutery delivery when an order uses the Rutery carrier, and displays the Rutery tracking/status information in the customer and administrator order views.

## Current compatibility target

The module declares compatibility with PrestaShop **8.2.0 through 9.x**, PHP **8.1+**, and the PHP cURL extension. The active live-acceptance target now includes **PrestaShop 9.1.4** (the version used in the current field test), plus the 8.2.x and 9.2.x branches. Compatibility metadata is not a certification: no real-store installation has yet been accepted as passing in this repository.

## Implemented foundation

- Native `CarrierModule` integration. The module creates a Rutery carrier and implements both PrestaShop shipping quote methods.
- The Rutery brand icon is included as `logo.png` in the module root (32 × 32 PNG, as required by the PrestaShop 9 module documentation).
- Carrier availability is initialized for active shipping zones and customer groups. A broad technical weight range supports PrestaShop's range-based carrier discovery; the actual checkout amount still comes from Rutery. The carrier identity is updated through PrestaShop's `actionCarrierUpdate` hook when the Back Office duplicates the carrier while editing it.
- Version 0.1.4 makes delivery creation payment-aware. Bank transfers, cheque payments and other unpaid gateways create a local Rutery link but do not send the delivery to Rutery until an administrator moves the order into an OrderState marked as paid. The standard `ps_cashondelivery` module is allowed to dispatch immediately because collection occurs at the door; merchants can add other payment-module names to the explicit pre-payment allowlist in the module settings.
- The module uses `actionOrderStatusPostUpdate` for payment confirmation, and repairs that hook registration when an administrator opens module configuration after updating an existing installation.
- Orders waiting for payment show **Awaiting payment confirmation** in the order view. Manual retries are blocked until the payment state is paid or the gateway is allowlisted.
- Version 0.1.3's runtime `Carrier` definition diagnostics and repair behavior remain included.
- Live quote requests to Rutery `POST /quote`, using the delivery address in the cart.
- USD and VES store currencies are supported. Other currencies are deliberately not converted or guessed.
- Order handoff from the `actionValidateOrder` hook, only when the order selected the Rutery carrier.
- Stable store-scoped external codes: `PS-{store_fingerprint}-{order_id}`.
- Customer telephone normalization using the selected PrestaShop country calling prefix; explicit international phone numbers are preserved.
- Rutery order ID and tracking URL are persisted in a dedicated module table. The tracking token is also copied to the native `OrderCarrier.tracking_number` field.
- Signed webhook receiver at the module front controller route. It verifies the original raw body, the five-minute timestamp window and the delivery ID.
- Persistent webhook deduplication, atomic stale-claim recovery and monotonic mapping of Rutery's order events to a separate logistics status.
- Rutery delivery status and tracking link are shown on the PrestaShop Back Office order and customer order detail/confirmation pages.
- Administrator can refresh the current logistics status from Rutery using `GET /orders/{id}/status`.
- When a PrestaShop order is cancelled, the module sends a cancellation request to Rutery with a reason. Rutery remains authoritative about whether cancellation is still allowed. A cancellation event originating in Rutery is guarded to prevent sending the same request back.
- An administrator can manually retry a Rutery order handoff if the original API request failed.

## Important behavior

The module does **not** change PrestaShop's payment state or mark a payment as collected when Rutery reports a delivery as Delivered. Delivery status is stored separately from the order/payment state. This is important for Cash on Delivery and other payment methods.

Rutery handoff follows payment timing. At order validation, an unpaid payment gateway (for example, bank transfer or cheque) is kept in the local module table with status **Awaiting payment confirmation**; no Rutery delivery is created yet. Once an administrator changes the PrestaShop order to an OrderState with `paid = 1`, the module creates the Rutery delivery through `actionOrderStatusPostUpdate`. The standard `ps_cashondelivery` payment module is exempt by default because the customer pays the rider at delivery. Additional payment module names can be configured explicitly in the module settings. Unknown gateways are not assumed to be cash on delivery.

Eligible Rutery handoffs run synchronously with an eight-second HTTP timeout: COD (or another explicitly allowlisted gateway) is handed off during order validation, while paid gateways are handed off after PrestaShop persists the paid state. If the API call fails, the order remains in PrestaShop, the error is recorded in the module's order table, and an administrator can retry from the order view once payment eligibility is met. An asynchronous retry queue is not yet implemented. Webhook status updates are serialized per order to prevent a concurrent delayed event from overwriting a newer state.

The carrier is initialized for all currently active PrestaShop zones and customer groups. The wide technical weight range only lets PrestaShop discover the external carrier; Rutery remains responsible for the quoted amount. Merchants can then adjust the carrier's countries/zones and other shipping restrictions in the standard PrestaShop carrier settings.

## Install the test module

1. Download the [Rutery PrestaShop 0.1.4 development ZIP](https://github.com/manuwarfare/rutery-integrations/blob/feat/prestashop-foundation/dist/rutery-prestashop-0.1.4.zip), or build it from the repository root with `bash scripts/package-prestashop.sh`.
2. In the PrestaShop Back Office, open **Modules → Module Manager → Upload a module**.
3. Upload `rutery-prestashop-0.1.4.zip` and install **Rutery Delivery**. For an existing installation, upload the new ZIP as an update; do not uninstall just to update the module.
4. Open the module's configuration page once after updating. Version 0.1.4 registers the new `actionOrderStatusPostUpdate` payment-confirmation hook for existing installations automatically.
5. Set or verify the Rutery API URL, the merchant API key and the merchant webhook secret.
6. Use **Test Rutery connection**.
7. Use **Register / refresh webhooks**. The store must be publicly accessible over HTTPS.
8. In the module configuration, check the Rutery carrier status. If it says missing or inactive, click **Create / repair Rutery carrier** and confirm the success message and carrier ID.
9. Open **Shipping → Carriers** and confirm that **Rutery Delivery** is active and available for the desired zones/countries.

The webhook secret is managed in Rutery under **Commerce Portal → Profile → Webhook secret**. It is different from the API key.

Under the credentials, **Payment modules allowed to create Rutery deliveries before payment confirmation** contains a comma-separated list of PrestaShop payment module technical names. By default it contains `ps_cashondelivery`. Leave it empty to require a paid order state for every payment method. For a custom cash-on-delivery gateway, add that gateway's module name explicitly.

## Checkout behavior

PrestaShop calls the native carrier methods as it calculates shipping. The module asks Rutery for the quote associated with the cart's delivery address. A rate is returned only if Rutery successfully quotes the destination and the shop currency is USD or VES. Out-of-coverage destinations and unsupported currencies do not receive a Rutery rate.

The API quote is not a price reservation. Rutery recalculates the price when the delivery is created. Price reconciliation and any customer settlement action remain separate follow-up work.

## Rutery order lifecycle

When PrestaShop validates an order that used Rutery Delivery, the module sends:

- `codigo_externo`
- `cliente_final_nombre`
- `cliente_final_telefono`
- `direccion_destino`

The external code is stable across retries so Rutery's API idempotency contract prevents duplicate deliveries. A successful response stores the Rutery order ID and tracking URL. The tracking token is also registered in PrestaShop's native carrier tracking field.

The webhook receiver consumes:

- `order.created`
- `order.assigned`
- `order.at_pickup`
- `order.on_way`
- `order.delivered`
- `order.cancelled`

The webhook logistics state is separate from PrestaShop's payment/order status. An administrator can use **Refresh status from Rutery** if a webhook was missed.

When an administrator changes a PrestaShop order to Cancelled, the module asks Rutery to cancel the linked delivery. Rutery rejects the request if the rider has already picked up the package; the failure is recorded for review.

## Security and privacy

- API URL must use HTTPS.
- API requests use the merchant's Bearer API key.
- The webhook endpoint is public by design but validates Rutery's HMAC-SHA256 signature against the exact request body.
- Webhook timestamps must be within five minutes.
- Webhook IDs are persisted and deduplicated.
- API credentials and webhook secret are stored in PrestaShop's server-side Configuration store; never place them in front-office templates or commit them to Git.
- Do not share logs containing customer names, phones or addresses.

## Local checks

Run:

```bash
bash scripts/test-prestashop.sh
```

This lints the module PHP files and runs dependency-free tests for phone normalization, webhook signatures and order/event mapping. The isolated helper checks have been executed in PHP 8.4 (9 phone cases, 6 HMAC cases and 15 mapping/isolation cases). The complete repository runner has not yet been executed against a local checkout, and these tests do not replace tests in an actual PrestaShop installation.

## Manual acceptance checklist

- [ ] Install the ZIP on a clean PrestaShop 8.2.x store.
- [ ] Install and exercise carrier creation/repair on PrestaShop 9.1.4.
- [ ] Install the ZIP on a clean PrestaShop 9.2.x store.
- [ ] Configure the API URL, API key and webhook secret.
- [ ] Test valid and invalid API credentials.
- [ ] Confirm Rutery Delivery is available as a native carrier in the intended zones/countries.
- [ ] Test a covered USD destination and verify the exact Rutery quote.
- [ ] Test a covered VES destination and verify the exact Rutery quote.
- [ ] Test an out-of-coverage destination and confirm Rutery is not offered.
- [ ] Test an unsupported currency and confirm no invented conversion is applied.
- [ ] Place a Rutery order using bank transfer and confirm no Rutery delivery is created while its OrderState is unpaid; confirm payment in PrestaShop and verify exactly one Rutery delivery is then created.
- [ ] Place a Rutery order using cheque and confirm it remains awaiting payment until a paid OrderState is applied.
- [ ] Place a Rutery order using the standard `ps_cashondelivery` module and confirm the delivery is created at checkout.
- [ ] Verify a custom pre-payment payment module is dispatched only when explicitly allowlisted.
- [ ] Place a paid Rutery order and confirm exactly one Rutery delivery is created.
- [ ] Confirm a Venezuelan national phone is sent in international format, e.g. `04142300408` → `+584142300408`.
- [ ] Confirm Rutery order ID/tracking appear in both Back Office and customer order views.
- [ ] Deliver valid, invalid-signature, stale and duplicate webhooks.
- [ ] Verify all supported event mappings, duplicate/concurrent deliveries and out-of-order delivery protection.
- [ ] Verify manual status refresh.
- [ ] Cancel a PrestaShop order before rider pickup and inspect Rutery's cancellation response.
- [ ] Attempt cancellation after rider pickup and confirm PrestaShop records Rutery's rejection without pretending the delivery was cancelled.
- [ ] Simulate a temporary API outage during order handoff and test the administrator retry.
- [ ] Verify editing the carrier does not break the module's carrier identification.
- [ ] Test multi-shop behavior, tax settings, and the classic and one-page checkout flows before claiming compatibility.

## Not complete yet

- Full automated repository test execution and integration tests against real PrestaShop installations.
- Asynchronous create/retry queue and operational retry scheduling.
- A production compatibility matrix across supported PHP, PrestaShop and checkout module combinations.
- Marketplace packaging requirements, translations and branded module icon.
- Full multi-shop certification.
- Verification of tax-inclusive/tax-exclusive shipping configuration in real stores.

The 0.1.4 development ZIP contains 16 runtime/configuration/template files under the required top-level `rutery/` folder. The PrestaShop 9.1.4 `Carrier.name` scalar-field issue has been corrected in this build. Its central directory, local headers, file sizes and CRC32 values were re-read and validated. It is a development test build, not a production release. The PHP lint runner and live PrestaShop 9.1.4 installation acceptance are still pending.
