# Rutery PrestaShop changelog

## 0.1.11

- Add a version query parameter to Rutery's logo URL through PrestaShop's `actionPresentModule` presenter hook, so the Module Manager and proxy/browser caches request a fresh image after each module version update.
- Register the presenter hook during installation and through a no-schema-change upgrade script for existing installations.
- Keep the original root `logo.png` asset and all other modules' image URLs unchanged.
- Add regression coverage for the Rutery-only URL rewrite, existing query strings and replacement of an old version parameter.

## 0.1.10

- Refresh the main `rutery.php` modification timestamp when packaging. PrestaShop 9 caches module attributes, including the local icon URL, and uses the main PHP file timestamp to determine whether to rebuild that cache.
- Keep the original 32 × 32 `logo.png` in the module root and rely on PrestaShop's native module presenter to resolve it; no artwork changes or template overrides.
- Add a no-schema-change upgrade script for existing 0.1.9 installations.


## 0.1.9

- Fix order-status persistence for manual refresh and signed webhooks on PrestaShop 9.1.4 by using a valid `LIMIT 1 FOR UPDATE` locking query.
- Bypass PrestaShop's query cache for the locking read so the transaction always reads the current row state.
- Keep row-level transaction locking and monotonic status transitions, preventing delayed webhooks from overwriting later delivery states.
- Log the underlying database error when the locking query or transaction setup fails.
- Add regression checks for the locking-query clause order and integer-safe order IDs.


## 0.1.8

- Add a carrier-specific delivery contact field through `displayCarrierExtraContent`, rendered inside the Rutery carrier option rather than changing global customer address requirements.
- Prefill the field from the delivery/invoice address when available; make it browser-required only while Rutery Delivery is selected.
- Validate the submitted field through `actionValidateStepComplete` and use the actual `request_params` received by PrestaShop, instead of validating only address records.
- Persist the validated phone against the cart, transfer it to the order record at order creation, and reuse it when a bank-transfer order is later marked paid.
- Add an automatic 0.1.8 upgrade script for the new hooks and database schema, without requiring module uninstall or manual address-field configuration.
- Add regression checks for submitted, empty, absent and invalid carrier-specific phone values.

## 0.1.7

- Attempt to require a customer contact phone in the delivery or invoice address before the native checkout can complete with Rutery Delivery, using PrestaShop's carrier-scoped `actionValidateStepComplete` hook.
- Auto-register the checkout validation hook for existing installations when the module configuration page is opened after update.
- Make the administrator retry action return an explicit success, failure or not-eligible result on the order panel.
- Propagate handoff success/failure through the retry path and check local order-link persistence after the Rutery API creates a delivery.
- Add regression checks for empty, populated and text-only address phone fields; require at least one digit.
- Rebuild the 32 × 32 logo from the supplied original art and mark the PNG asset as version 0.1.7 without altering its artwork.

## 0.1.6

- Only acknowledge Rutery webhooks after the logistics status, cancellation marker (when applicable), and deduplication completion are persisted successfully.
- Return a retryable HTTP 503 when webhook processing or persistence fails; release the processing claim and log release failures.
- Make manual status refresh report database persistence failures instead of redirecting as if the update succeeded.
- Rebuild the required 32 × 32 module icon from the original Rutery brand PNG without changing the artwork.
- Expand regression checks for cancellation ordering and repeated events.

## 0.1.5

- Replace payment-module allowlisting with PrestaShop OrderState metadata.
- Dispatch when the current order state is marked paid, regardless of payment provider.
- Allow the native `PS_OS_COD_VALIDATION` state to dispatch before payment.
- Block native canceled, payment-error and refunded states from starting new deliveries.
- Remove the obsolete payment-module allowlist setting.
- Expand regression coverage for authorization, partial payment/refund, backorders and terminal states.

## 0.1.4

- Defer unpaid orders until a paid PrestaShop order state is applied.
- Add the post-update payment-confirmation hook for existing installations.
- Add payment-module-name allowlisting for COD-style pre-payment dispatch.
- Show an awaiting-payment state in the admin order panel and block premature retries.
