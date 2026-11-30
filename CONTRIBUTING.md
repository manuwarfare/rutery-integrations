# Contributing

## Repository model

This is the shared monorepo for every official Rutery platform connector. Keep each platform's code, tests, packaging and documentation inside its own directory:

- `woocommerce/`
- `prestashop/`
- `shopify/`

A platform's implementation should not depend on another connector's runtime.

## Branches and pull requests

- Use a dedicated feature branch for each platform or isolated change.
- Open separate pull requests when platform changes can be reviewed independently.
- Do not merge an integration as production-ready until its acceptance checklist is satisfied.
- Changes to the Rutery backend belong in `manuwarfare/rutery.com` and must be proposed separately.

## API contract

Before changing API calls, inspect the current Rutery implementation and published API documentation. Do not invent endpoints, request fields, response fields, or event names.

Every connector must preserve stable `codigo_externo` values for idempotent order creation and must handle `409 IDEMPOTENCY_CONFLICT` without creating a second delivery.

## Quality and tests

Each connector should include:

- Unit tests for mapping, validation, signature verification and error handling.
- Platform integration tests for installation, configuration, checkout, order creation, webhooks, tracking and cancellation.
- A manual test checklist for real platform accounts.
- A documented compatibility matrix.

Clearly distinguish tests that exist from tests that have actually been executed. Do not claim compatibility from code inspection alone.

## Dependencies and cost

Prefer platform-native APIs and free, open-source dependencies. Do not add mandatory paid SaaS services, commercial SDKs, or recurring infrastructure costs without explicit approval.

## Secrets and customer data

Never commit credentials, production payloads, customer data or live webhook signatures. Use disposable test credentials and redact logs before sharing them.
