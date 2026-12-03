#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SRC_DIR="$ROOT_DIR/docs/design-final"
DST_DIR="$ROOT_DIR/web/design-final"

if [[ ! -d "$SRC_DIR" ]]; then
  echo "Source directory missing: $SRC_DIR" >&2
  exit 1
fi

mkdir -p "$DST_DIR"
rsync -a --delete "$SRC_DIR/" "$DST_DIR/"

while IFS= read -r -d '' html; do
  if grep -qi '<meta[[:space:]]\+name=["'"'"']robots["'"'"']' "$html"; then
    continue
  fi
  perl -0pi -e 's#<head>#<head><meta name="robots" content="noindex">#i' "$html"
done < <(find "$DST_DIR" -type f -name '*.html' -print0)

echo "Synced docs/design-final -> web/design-final with robots noindex meta."
