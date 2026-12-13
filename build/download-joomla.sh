#!/usr/bin/env bash
#
# Download and unpack the newest stable Joomla full package of a release line.
#
# Usage: build/download-joomla.sh <line> <dest-dir>
#   <line>  a version prefix: "4.4", "5", "6", "5.4.12", ...
# Needs the GitHub CLI (gh) with GH_TOKEN set, and unzip.
# Prints the resolved Joomla version on the last line of stdout.

set -euo pipefail

LINE="${1:?release line, e.g. 5}"
DEST="${2:?destination directory}"

# Newest non-prerelease release whose tag is in the line and that ships a
# "Full_Package.zip" asset. Joomla publishes many releases (RCs included), so
# look through several pages.
URL=""
TAG=""
for page in 1 2 3 4 5; do
  found="$(gh api "repos/joomla/joomla-cms/releases?per_page=100&page=$page" --jq '
    .[]
    | select(.draft == false and .prerelease == false)
    | select(.tag_name == "'"$LINE"'" or (.tag_name | startswith("'"$LINE"'.")))
    | . as $r
    | ($r.assets[] | select(.name | test("^Joomla_.*-Stable-Full_Package\\.zip$")))
    | "\($r.tag_name) \(.browser_download_url)"
  ')"
  if [ -n "$found" ]; then
    best="$(printf '%s\n' "$found" | sort -V -k1,1 | tail -n1)"
    TAG="${best%% *}"
    URL="${best#* }"
    break
  fi
done

if [ -z "$URL" ]; then
  echo "No stable Joomla full package found for line '$LINE'" >&2
  exit 1
fi

echo "Downloading Joomla $TAG from $URL"
mkdir -p "$DEST"
tmp="$(mktemp)"
trap 'rm -f "$tmp"' EXIT
curl -fsSL --retry 3 -o "$tmp" "$URL"
unzip -q "$tmp" -d "$DEST"
echo "$TAG"
