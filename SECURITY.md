# Security Policy

## Supported releases

Until the first stable release, security fixes are developed on the active platform branch. Do not deploy development snapshots to production stores.

## Reporting a vulnerability

Please do not publish exploitable vulnerability details in public issues or pull requests.

Use GitHub's private vulnerability reporting for this repository when it is available. If private reporting is not enabled, contact the repository maintainer privately through their GitHub profile and include:

- The affected connector and version or commit.
- The affected platform and relevant versions.
- Reproduction steps and impact.
- Any suggested mitigation.

Do not include live API keys, webhook secrets, customer records, or production order data in the report.

## Security expectations

- Credentials must remain server-side and must never be committed.
- Webhook signatures must be verified against the exact raw request body.
- Timestamp freshness and persistent event deduplication are required.
- API calls must use HTTPS and bounded timeouts.
- Retry behavior must preserve stable idempotency keys.
- Logs must not expose credentials or unnecessary customer data.
- Platform-specific security requirements must be documented in each connector.
