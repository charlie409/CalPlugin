#!/usr/bin/env bash
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
plugin_dir="$root/calplugin"
dist_dir="$root/dist"
zip_path="$dist_dir/calplugin.zip"

if [[ ! -f "$plugin_dir/calplugin.php" ]]; then
  echo "Missing $plugin_dir/calplugin.php" >&2
  exit 1
fi

mkdir -p "$dist_dir"
rm -f "$zip_path"

stage="$(mktemp -d)"
trap 'rm -rf "$stage"' EXIT
mkdir -p "$stage/calplugin"
# Copy plugin files, skipping editor leftovers.
cp -a "$plugin_dir"/. "$stage/calplugin/"
find "$stage/calplugin" -name '.*' -prune -exec rm -rf {} +

(
  cd "$stage"
  zip -rq "$zip_path" calplugin
)

echo "$zip_path"
unzip -l "$zip_path"
