# Rutery PrestaShop changelog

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
