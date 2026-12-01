#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "$0")/.." && pwd)"
MODULE_DIR="$ROOT_DIR/prestashop/rutery"

if ! command -v php >/dev/null 2>&1; then
  echo "PHP CLI is required." >&2
  exit 1
fi

find "$MODULE_DIR" -type f -name '*.php' -print0 | while IFS= read -r -d '' file; do
  php -l "$file"
done

php "$ROOT_DIR/prestashop/tests/test-phone-normalizer.php"
php "$ROOT_DIR/prestashop/tests/test-webhook-security.php"
php "$ROOT_DIR/prestashop/tests/test-order-mapping.php"
php "$ROOT_DIR/prestashop/tests/test-payment-policy.php"
php "$ROOT_DIR/prestashop/tests/test-module-logo.php"

echo "PrestaShop local checks completed."
