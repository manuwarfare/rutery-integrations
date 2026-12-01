#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "$0")/.." && pwd)"
MODULE_DIR="$ROOT_DIR/prestashop/rutery"
DIST_DIR="$ROOT_DIR/dist"
VERSION="$(awk -F "'" '/\$this->version = / { print $2; exit }' "$MODULE_DIR/rutery.php" | tr -d '\r')"

if [[ -z "$VERSION" ]]; then
  echo "Could not read the PrestaShop module version." >&2
  exit 1
fi
for command in zip unzip; do
  if ! command -v "$command" >/dev/null 2>&1; then
    echo "The $command command is required." >&2
    exit 1
  fi
done

mkdir -p "$DIST_DIR" "$DIST_DIR/latest"
STAGING_DIR="$(mktemp -d)"
trap 'rm -rf "$STAGING_DIR"' EXIT

cp -R "$MODULE_DIR" "$STAGING_DIR/rutery"
# PrestaShop 9 caches module attributes (including the logo URL) using rutery.php mtime.
# Refresh this timestamp so a changed root logo.png is not hidden by stale cached metadata.
touch "$STAGING_DIR/rutery/rutery.php"
OUTPUT="$DIST_DIR/rutery-prestashop-$VERSION.zip"
rm -f "$OUTPUT"

(
  cd "$STAGING_DIR"
  zip -qr "$OUTPUT" rutery
)

# Verify the archive independently after creation. A ZIP with a damaged central
# directory can exist on disk and still be rejected by PrestaShop's uploader.
zip -T "$OUTPUT" >/dev/null
unzip -tqq "$OUTPUT"
if unzip -l "$OUTPUT" rutery/rutery.php | grep -q "1980-01-01"; then
  echo "Package main PHP timestamp is still the ZIP epoch; PrestaShop module metadata may remain cached." >&2
  exit 1
fi

ZIP_LIST="$(unzip -Z1 "$OUTPUT")"
if ! grep -Fxq 'rutery/rutery.php' <<<"$ZIP_LIST"; then
  echo "Package is missing rutery/rutery.php at the archive root." >&2
  exit 1
fi
if ! grep -Fxq 'rutery/config.xml' <<<"$ZIP_LIST"; then
  echo "Package is missing rutery/config.xml at the archive root." >&2
  exit 1
fi
if grep -Ev '^rutery/[^/].*' <<<"$ZIP_LIST" | grep -q .; then
  echo "Package contains files outside the required top-level rutery/ directory." >&2
  exit 1
fi

EXPECTED_FILES="$(find "$MODULE_DIR" -type f | wc -l | tr -d ' ')"
PACKAGED_FILES="$(printf '%s\n' "$ZIP_LIST" | awk 'NF { count++ } END { print count + 0 }')"
if [[ "$EXPECTED_FILES" != "$PACKAGED_FILES" ]]; then
  echo "Package file count mismatch: expected $EXPECTED_FILES, found $PACKAGED_FILES." >&2
  exit 1
fi

LATEST_OUTPUT="$DIST_DIR/latest/rutery-prestashop.zip"
cp "$OUTPUT" "$LATEST_OUTPUT"
zip -T "$LATEST_OUTPUT" >/dev/null
unzip -tqq "$LATEST_OUTPUT"

echo "Created and verified $OUTPUT ($PACKAGED_FILES files)."
echo "Updated stable latest download: $LATEST_OUTPUT"
