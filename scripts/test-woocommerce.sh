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

# WordPress.org packaging and internationalization metadata checks.
MAIN_FILE="$PLUGIN_DIR/rutery-woocommerce.php"
TEXT_DOMAIN="rutery-delivery-for-woocommerce"

grep -q "^ \\* Text Domain: $TEXT_DOMAIN$" "$MAIN_FILE"
grep -q "^Tested up to: [0-9]" "$PLUGIN_DIR/readme.txt"
grep -q "^Stable tag: " "$PLUGIN_DIR/readme.txt"
test -d "$PLUGIN_DIR/languages"

if grep -R -n --include='*.php' "'rutery-woocommerce'" "$PLUGIN_DIR"; then
  echo "Obsolete WooCommerce text domain found in PHP source." >&2
  exit 1
fi

if grep -R -nE --include='*.php' "__[[:space:]]*\\([[:space:]]*\\$|esc_html__[[:space:]]*\\([[:space:]]*\\$|esc_attr__[[:space:]]*\\([[:space:]]*\\$" "$PLUGIN_DIR"; then
  echo "Dynamic translation string found. Use a literal string." >&2
  exit 1
fi

grep -q 'rutery-delivery-for-woocommerce' "$ROOT_DIR/scripts/package-woocommerce.sh"

echo "WooCommerce local checks completed."
