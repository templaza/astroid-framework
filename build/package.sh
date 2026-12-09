#!/usr/bin/env bash
#
# Build the installable Astroid Framework package from a checkout.
#
# The zip layout follows astroid.xml: library files at the root, and
# assets/, css/, js/ and joomla.asset.json under media/ (the manifest's
# <media folder="media" destination="astroid">).
#
# Usage: build/package.sh [output-dir]      (default: dist)
# Prints the path of the zip it wrote on the last line of stdout.

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OUT_DIR="${1:-$ROOT/dist}"
mkdir -p "$OUT_DIR"
OUT_DIR="$(cd "$OUT_DIR" && pwd)"

VERSION="$(php -r '$x = simplexml_load_file($argv[1]); echo trim((string) $x->version);' "$ROOT/astroid.xml")"
if [ -z "$VERSION" ]; then
  echo "Could not read <version> from astroid.xml" >&2
  exit 1
fi

STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT

# Library root, as listed in <files> plus the manifest itself.
cp "$ROOT/astroid.xml" "$ROOT/script.php" "$ROOT/LICENSE" "$STAGE/"
cp -R "$ROOT/framework" "$ROOT/plugins" "$ROOT/modules" "$ROOT/language" "$STAGE/"

# Media, as listed in <media folder="media">.
mkdir -p "$STAGE/media"
cp -R "$ROOT/assets" "$ROOT/css" "$ROOT/js" "$STAGE/media/"
cp "$ROOT/joomla.asset.json" "$STAGE/media/"

# Drop development leftovers that must never ship.
find "$STAGE" \( -name node_modules -o -name .git -o -name .DS_Store -o -name '*.log' \) -prune -exec rm -rf {} +

ZIP="$OUT_DIR/astroid-framework-$VERSION.zip"
rm -f "$ZIP"
(cd "$STAGE" && zip -qr -X "$ZIP" .)

echo "Built $(du -h "$ZIP" | cut -f1) package for Astroid $VERSION"
echo "$ZIP"
