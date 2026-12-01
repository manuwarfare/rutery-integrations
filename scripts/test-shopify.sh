#!/usr/bin/env bash
set -euo pipefail
ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SHOPIFY_DIR="$ROOT_DIR/shopify"
while IFS= read -r -d '' file; do
  php -l "$file" >/dev/null
done < <(find "$SHOPIFY_DIR" -type f -name '*.php' -print0)
php "$SHOPIFY_DIR/tests/test-shopify-core.php"
echo "Shopify PHP lint completed."
