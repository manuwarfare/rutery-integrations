#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PLUGIN_DIR="$ROOT_DIR/woocommerce"

if ! command -v php >/dev/null 2>&1; then
  echo "PHP CLI is required." >&2
  exit 1
fi

find "$PLUGIN_DIR" -type f -name '*.php' -print0 | while IFS= read -r -d '' file; do
  php -l "$file"
done

php "$PLUGIN_DIR/tests/test-webhook-signature.php"
php "$PLUGIN_DIR/tests/test-phone-normalizer.php"
php "$PLUGIN_DIR/tests/test-delivery-status.php"
echo "WooCommerce local checks completed."
