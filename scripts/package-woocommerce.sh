#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PLUGIN_DIR="$ROOT_DIR/woocommerce"
DIST_DIR="$ROOT_DIR/dist"
VERSION="$(sed -n 's/^ \* Version: //p' "$PLUGIN_DIR/rutery-woocommerce.php" | head -n 1 | tr -d '\r')"

if [[ -z "$VERSION" ]]; then
  echo "Could not read plugin version from the main plugin file." >&2
  exit 1
fi
if ! command -v zip >/dev/null 2>&1; then
  echo "The zip command is required." >&2
  exit 1
fi

mkdir -p "$DIST_DIR"
STAGING_DIR="$(mktemp -d)"
trap 'rm -rf "$STAGING_DIR"' EXIT

cp -R "$PLUGIN_DIR" "$STAGING_DIR/rutery-woocommerce"
rm -rf "$STAGING_DIR/rutery-woocommerce/tests"
rm -f "$STAGING_DIR/rutery-woocommerce/README.md" "$STAGING_DIR/rutery-woocommerce/CHANGELOG.md"
cp "$ROOT_DIR/LICENSE" "$STAGING_DIR/rutery-woocommerce/LICENSE"

OUTPUT="$DIST_DIR/rutery-woocommerce-$VERSION.zip"
rm -f "$OUTPUT"
(
  cd "$STAGING_DIR"
  zip -qr "$OUTPUT" rutery-woocommerce
  zip -T "$OUTPUT" >/dev/null
)

echo "Created $OUTPUT"
