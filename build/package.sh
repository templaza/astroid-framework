#!/usr/bin/env bash
#
# Build the installable Astroid Framework package from a checkout.
#
# The result is a Joomla package (pkg_astroid.xml) that holds one zip per
# extension in packages/:
#   lib_astroid.zip   astroid.xml: library files at the root, and assets/,
#                     css/, js/ and joomla.asset.json under media/ (the
#                     manifest's <media folder="media" destination="astroid">)
#   com_astroid.zip   components/com_astroid
#   plg_*.zip, mod_*.zip   one per folder in plugins/ and modules/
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

# Drop development leftovers that must never ship.
clean() {
  find "$1" \( -name node_modules -o -name .git -o -name .DS_Store -o -name '*.log' \) -prune -exec rm -rf {} +
}

# Zip the content of a folder: pack <folder> <zip>
pack() {
  clean "$1"
  (cd "$1" && zip -qr -X "$2" .)
}

PKG="$STAGE/pkg"
mkdir -p "$PKG/packages"

# Library: root as listed in <files> plus the manifest itself.
LIB="$STAGE/lib"
mkdir -p "$LIB/media"
cp "$ROOT/astroid.xml" "$ROOT/script.php" "$ROOT/LICENSE" "$LIB/"
cp -R "$ROOT/framework" "$ROOT/language" "$LIB/"
# Media, as listed in <media folder="media">.
cp -R "$ROOT/assets" "$ROOT/css" "$ROOT/js" "$LIB/media/"
cp "$ROOT/joomla.asset.json" "$LIB/media/"
pack "$LIB" "$PKG/packages/lib_astroid.zip"

# Component.
pack_copy() {
  local work="$STAGE/work-$2"
  cp -R "$1" "$work"
  pack "$work" "$PKG/packages/$2.zip"
}
pack_copy "$ROOT/components/com_astroid" com_astroid

# Plugins and modules, named as in pkg_astroid.xml.
pack_copy "$ROOT/plugins/astroid" plg_system_astroid
pack_copy "$ROOT/plugins/astroidcaptcha" plg_captcha_astroidcaptcha
for module in "$ROOT"/modules/mod_*; do
  pack_copy "$module" "$(basename "$module")"
done

# Every zip the package manifest lists must have been built.
for file in $(php -r 'foreach (simplexml_load_file($argv[1])->files->file as $f) { echo trim((string) $f), "\n"; }' "$ROOT/pkg_astroid.xml"); do
  if [ ! -f "$PKG/packages/$file" ]; then
    echo "pkg_astroid.xml lists $file, but it was not built" >&2
    exit 1
  fi
done

cp "$ROOT/pkg_astroid.xml" "$ROOT/pkg_script.php" "$ROOT/LICENSE" "$PKG/"

ZIP="$OUT_DIR/astroid-framework-$VERSION.zip"
rm -f "$ZIP"
(cd "$PKG" && zip -qr -X "$ZIP" .)

echo "Built $(du -h "$ZIP" | cut -f1) package for Astroid $VERSION"
echo "$ZIP"
