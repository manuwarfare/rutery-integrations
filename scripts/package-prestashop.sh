#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "$0")/.." && pwd)"
MODULE_DIR="$ROOT_DIR/prestashop/rutery"
DIST_DIR="$ROOT_DIR/dist"
VERSION="$(sed -n "s/^[[:space:]]*\$this->version = '\\([^']*\\)';/\\1/p" "$MODULE_DIR/rutery.php" | head -n 1 | tr -d '\r')"

if [[ -z "$VERSION" ]]; then
  echo "Could not read the PrestaShop module version." >&2
  exit 1
fi
if ! command -v zip >/dev/null 2>&1; then
  echo "The zip command is required." >&2
  exit 1
fi

mkdir -p "$DIST_DIR"
STAGING_DIR="$(mktemp -d)"
trap 'rm -rf "$STAGING_DIR"' EXIT

cp -R "$MODULE_DIR" "$STAGING_DIR/rutery"
OUTPUT="$DIST_DIR/rutery-prestashop-$VERSION.zip"
rm -f "$OUTPUT"

(
  cd "$STAGING_DIR"
  zip -qr "$OUTPUT" rutery
  zip -T "$OUTPUT" >/dev/null
)

echo "Created $OUTPUT"
