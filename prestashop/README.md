# Rutery Delivery for PrestaShop

**Status: development foundation. Not production-certified.**

This module adds Rutery as a native PrestaShop carrier. It uses PrestaShop's carrier module API, calls Rutery for the delivery price, creates a Rutery delivery when an order uses the Rutery carrier, and displays the Rutery tracking/status information in the customer and administrator order views.

## Current compatibility target

The module declares compatibility with PrestaShop **8.2.0 through 9.x**, PHP **8.1+**, and the PHP cURL extension. The active live-acceptance target now includes **PrestaShop 9.1.4** (the version used in the current field test), plus the 8.2.x and 9.2.x branches. Compatibility metadata is not a certification: no real-store installation has yet been accepted as passing in this repository.

## Implemented foundation

- Native `CarrierModule` integration. The module creates a Rutery carrier and implements both PrestaShop shipping quote methods.
- The Rutery brand icon is included as `logo.png` in the module root. It is a 32 × 32 PNG rendered from the original supplied Rutery brand PNG; the original artwork, colors and proportions are preserved. In PrestaShop 9's Module Manager, the `actionPresentModule` hook adds the module version as a `v` query parameter to this icon URL, bypassing stale browser/proxy cache entries without changing the image asset.
- Carrier availability is initialized for active shipping zones and customer groups. A broad technical weight range supports PrestaShop's range-based carrier discovery; the actual checkout amount still comes from Rutery. The carrier identity is updated through PrestaShop's `actionCarrierUpdate` hook when the Back Office duplicates the carrier while editing it.
- Version 0.1.11 retains state-driven delivery creation independent of payment-provider names. Any PrestaShop OrderState marked `paid = 1` can authorize dispatch, including states produced by PayPal, Stripe, Mercado Pago, custom gateways or future payment modules. The native `PS_OS_COD_VALIDATION` state is the standard exception that dispatches before payment because cash is collected at delivery. Canceled, payment-error and refunded core states are always blocked.
- The module uses `actionOrderStatusPostUpdate` for payment confirmation, and repairs that hook registration when an administrator opens module configuration after updating an existing installation.
- Orders waiting for payment show **Awaiting payment confirmation** in the order view. Manual retries use the same eligibility rule: a paid order state or the native Cash on Delivery validation state.
- When Rutery Delivery is selected, PrestaShop's carrier-scoped `displayCarrierExtraContent` hook renders a dedicated delivery-contact phone field inside that carrier option. The field is prefilled from the delivery/invoice address when available and is browser-required only while Rutery is selected; other carriers are unaffected.
- The carrier-scoped `actionValidateStepComplete` hook validates the submitted `rutery_delivery_phone` value from PrestaShop's `request_params`. It rejects an empty or invalid value before the customer leaves the delivery step. It does not change PrestaShop's global address requirements or modify saved customer addresses.
- The validated number is saved against the cart, copied into Rutery's order-link record when the order is created, and used for delivery creation after a bank-transfer or other deferred payment is accepted. Unconfirmed cart contact data expires after 30 days.
- Version 0.1.3's runtime `Carrier` definition diagnostics and repair behavior remain included.
- Live quote requests to Rutery `POST /quote`, using the delivery address in the cart.
- USD and VES store currencies are supported. Other currencies are deliberately not converted or guessed.
- Order handoff from the `actionValidateOrder` hook, only when the order selected the Rutery carrier.
- Stable store-scoped external codes: `PS-{store_fingerprint}-{order_id}`.
- Customer telephone normalization using the selected PrestaShop country calling prefix; explicit international phone numbers are preserved.
- Rutery order ID and tracking URL are persisted in a dedicated module table. The tracking token is also copied to the native `OrderCarrier.tracking_number` field.
- Signed webhook receiver at the module front controller route. It verifies the original raw body, the five-minute timestamp window and the delivery ID.
- Persistent webhook deduplication, atomic stale-claim recovery and monotonic mapping of Rutery's order events to a separate logistics status. Manual refreshes and webhooks share the same transaction-protected status update, using a valid uncached `LIMIT 1 FOR UPDATE` query. The receiver checks every persistence result and only returns HTTP 200 after the status/cancellation marker and deduplication completion succeed; failures return retryable HTTP 503 responses.
- Rutery delivery status and tracking link are shown on the PrestaShop Back Office order and customer order detail/confirmation pages.
- Administrator can refresh the current logistics status from Rutery using `GET /orders/{id}/status`. A failed local database update is shown as an error instead of being silently treated as a successful refresh.
- When a PrestaShop order is cancelled, the module sends a cancellation request to Rutery with a reason. Rutery remains authoritative about whether cancellation is still allowed. A cancellation event originating in Rutery is guarded to prevent sending the same request back.
- An administrator can manually retry a Rutery order handoff if the original API request failed. The order panel explicitly reports whether the retry created the delivery, failed and needs correction, or was ineligible.

## Important behavior

The module does **not** change PrestaShop's payment state or mark a payment as collected when Rutery reports a delivery as Delivered. Delivery status is stored separately from the order/payment state. This is important for Cash on Delivery and other payment methods.

Rutery handoff follows the PrestaShop order state, not the payment-provider name. At order validation, if the initial OrderState has `paid = 1`, the delivery is created. If not, the link stays locally as **Awaiting payment confirmation** until PrestaShop moves the order into a state marked `paid = 1`; `actionOrderStatusPostUpdate` then creates the delivery. The native `PS_OS_COD_VALIDATION` state is the only standard unpaid-state exception, because the rider collects payment at the destination. Any current or future payment module works through the same rule: its confirmed/captured state must be marked paid, while pending, authorization-only, voided, partial-payment and failed states must remain unpaid. The native canceled, payment-error and refunded states are always blocked.

Eligible Rutery handoffs run synchronously with an eight-second HTTP timeout: the native COD validation state is handed off during order validation, while all other eligible states are handed off when PrestaShop persists a paid state. If the API call fails, the order remains in PrestaShop, the error is recorded in the module's order table, and an administrator can retry from the order view once payment eligibility is met. An asynchronous retry queue is not yet implemented. Webhook status updates are serialized per order to prevent a concurrent delayed event from overwriting a newer state.

The carrier is initialized for all currently active PrestaShop zones and customer groups. The wide technical weight range only lets PrestaShop discover the external carrier; Rutery remains responsible for the quoted amount. Merchants can then adjust the carrier's countries/zones and other shipping restrictions in the standard PrestaShop carrier settings.

## Install the test module

1. Download the [Rutery PrestaShop 0.1.11 development ZIP](https://github.com/manuwarfare/rutery-integrations/blob/feat/prestashop-foundation/dist/rutery-prestashop-0.1.11.zip), or build it from the repository root with `bash scripts/package-prestashop.sh`. The packaging script runs two ZIP integrity checks, confirms every module file is under the required top-level `rutery/` directory, and refreshes the main PHP timestamp for module metadata; the native presenter hook separately versions the Rutery logo URL for cache busting.
2. In the PrestaShop Back Office, open **Modules → Module Manager → Upload a module**.
3. Upload `rutery-prestashop-0.1.11.zip` and install or update **Rutery Delivery**. For an existing 0.1.9 or 0.1.10 installation, upload it as an update; do not uninstall the module.
4. Version 0.1.11 includes an automatic no-schema-change upgrade script. It preserves existing checkout hooks and order data; no uninstall or manual SQL is required. Open the module configuration page and confirm that the API/carrier settings remain intact.
5. Set or verify the Rutery API URL, the merchant API key and the merchant webhook secret.
6. Use **Test Rutery connection**.
7. Use **Register / refresh webhooks**. The store must be publicly accessible over HTTPS.
8. In the module configuration, check the Rutery carrier status. If it says missing or inactive, click **Create / repair Rutery carrier** and confirm the success message and carrier ID.
9. Open **Shipping → Carriers** and confirm that **Rutery Delivery** is active and available for the desired zones/countries.

The webhook secret is managed in Rutery under **Commerce Portal → Profile → Webhook secret**. It is different from the API key.

There is no payment-module allowlist. The module reads the `paid` property of the current PrestaShop OrderState. For online payment providers such as PayPal, Stripe, Mercado Pago and custom gateways, configure the gateway's authorization/pending state as unpaid and its successful captured/confirmed state as paid. Custom cash-on-delivery gateways should use the native `PS_OS_COD_VALIDATION` order state so dispatch can begin before collection at the door.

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

This lints the module PHP files and runs dependency-free tests for phone normalization, carrier-specific checkout contact resolution, webhook signatures, order/event mapping and state-based payment dispatch. Live checkout tests on PrestaShop 9.1.4 with Hummingbird remain mandatory before this module can be certified.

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
- [ ] Select Rutery Delivery with both address phone fields empty; confirm a dedicated required contact-phone field appears inside the Rutery carrier option.
- [ ] Submit the Rutery option with that field empty; confirm the delivery step stays open and shows a validation message before payment.
- [ ] Enter a valid number in the Rutery field; confirm checkout can continue and the number is retained for the eventual order handoff.
- [ ] Select another carrier with the Rutery phone field empty; confirm that other carrier can proceed without being asked for a Rutery phone.
- [ ] Place a Rutery order using bank transfer and confirm no Rutery delivery is created while its OrderState is unpaid; confirm payment in PrestaShop and verify exactly one Rutery delivery is then created.
- [ ] Place a Rutery order using cheque and confirm it remains awaiting payment until a paid OrderState is applied.
- [ ] Place a Rutery order in the native Cash on Delivery validation state and confirm that the delivery is created at checkout, independent of the payment-module name.
- [ ] Verify every provider dispatches when its PrestaShop order state is marked paid, while native Cash on Delivery validation dispatches before payment.
- [ ] Place a paid Rutery order and confirm exactly one Rutery delivery is created.
- [ ] Confirm a Venezuelan national phone is sent in international format, e.g. `04142300408` → `+584142300408`.
- [ ] Confirm Rutery order ID/tracking appear in both Back Office and customer order views.
- [ ] Deliver valid, invalid-signature, stale and duplicate webhooks.
- [ ] Verify all supported event mappings, duplicate/concurrent deliveries and out-of-order delivery protection.
- [ ] Force a local status persistence failure and confirm the webhook returns HTTP 503 (not 200), the delivery is retried, and a successful retry is deduplicated.
- [ ] Force a local status persistence failure during manual refresh and confirm the administrator sees an error rather than a success redirect.
- [ ] Verify manual status refresh.
- [ ] Cancel a PrestaShop order before rider pickup and inspect Rutery's cancellation response.
- [ ] Attempt cancellation after rider pickup and confirm PrestaShop records Rutery's rejection without pretending the delivery was cancelled.
- [ ] Simulate a temporary API outage during order handoff and test the administrator retry; confirm the order panel displays the retry result.
- [ ] For an older order without a phone, add a number to its delivery or invoice address and retry; confirm Rutery creates the linked delivery and the tracking link appears.
- [ ] Verify editing the carrier does not break the module's carrier identification.
- [ ] Test multi-shop behavior, tax settings, and the classic and one-page checkout flows before claiming compatibility.

## Not complete yet

- Full automated repository test execution and integration tests against real PrestaShop installations.
- Asynchronous create/retry queue and operational retry scheduling.
- A production compatibility matrix across supported PHP, PrestaShop and checkout module combinations, including third-party one-page checkout modules.
- Marketplace packaging requirements and translations.
- Full multi-shop certification.
- Verification of tax-inclusive/tax-exclusive shipping configuration in real stores.

The 0.1.11 development ZIP contains the runtime/configuration/template files under the required top-level `rutery/` folder. The packaging script refreshes the main PHP timestamp for PrestaShop metadata, and the Module Manager presenter hook adds `?v=0.1.11` to Rutery's icon URL so caches cannot keep serving an older image. The 0.1.9 status-persistence fix has been live-accepted on PrestaShop 9.1.4 + Hummingbird. The 0.1.11 icon cache-busting change still requires live verification.


## Payment-state decision

The module does not identify gateways by module name. It relies on the PrestaShop OrderState `paid` property:

- `paid = 1`: dispatch is authorized for the selected carrier, regardless of whether the provider is PayPal, Stripe, Mercado Pago or a custom module.
- `paid = 0`: keep the order awaiting payment; this includes awaiting bank transfer/check, authorization pending capture, authorization voided, payment error and unpaid partial payment.
- Native `PS_OS_COD_VALIDATION`: dispatch before payment because cash is collected at delivery.
- Native canceled, payment-error and refunded states: never start a new Rutery delivery, even if their paid flag was accidentally enabled.

A partial refund or custom status follows its own PrestaShop `paid` flag. Delivery status remains separate from payment/order status; a Rutery cancellation does not automatically cancel the sale or issue a refund in PrestaShop.
