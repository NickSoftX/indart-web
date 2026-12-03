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

REV="$(git -C "$ROOT_DIR" rev-parse --short HEAD 2>/dev/null || date +%s)"
while IFS= read -r -d '' html; do
  perl -pi -e "s{(href|src)=\"((?:\\.\\./)?assets/[^\"?]+\\.(?:css|js))(?:\\?v=[^\"]*)?\"}{\$1=\"\$2?v=$REV\"}g" "$html"
done < <(find "$DST_DIR" -type f -name '*.html' -print0)
if [[ -f "$DST_DIR/assets/fonts.css" ]]; then
  perl -pi -e "s{url\\(\"([^\")?]+)(?:\\?v=[^\"]*)?\"\\)}{url(\"\$1?v=$REV\")}g" "$DST_DIR/assets/fonts.css"
fi
cat > "$DST_DIR/.htaccess" <<'EOF'
<IfModule mod_headers.c>
  <FilesMatch "\.(css|js|woff2)$">
    Header set Cache-Control "public, max-age=300"
  </FilesMatch>
</IfModule>
EOF
echo "Synced docs/design-final -> web/design-final with robots noindex meta (assets ?v=$REV)."

# Every @font-face in the prototype must resolve. Relative urls are checked
# on the synced tree; pass a base URL to also require HTTP 200 on the server.
check_fonts() {
  local css="$1"
  local root="$2"
  local base_url="${3:-}"
  local missing=0
  local url path code
  while IFS= read -r url; do
    path="${url#url(}"
    path="${path%)}"
    path="${path//\"/}"
    path="${path//\'/}"
    path="${path%%\?*}"
    if [[ "$path" == http* ]]; then
      continue
    fi
    if [[ ! -f "$root/assets/$path" ]]; then
      echo "Missing prototype font: assets/$path" >&2
      missing=1
      continue
    fi
    if [[ -n "$base_url" ]]; then
      code="$(curl -s -o /dev/null -w '%{http_code}' --max-time 20 "${base_url%/}/assets/${path}")"
      echo "font ${path} -> ${code}"
      if [[ "$code" != "200" ]]; then
        missing=1
      fi
    fi
  done < <(grep -oE 'url\([^)]+\)' "$css")
  if [[ "$missing" -ne 0 ]]; then
    echo "Prototype fonts failed the check." >&2
    exit 1
  fi
}

check_fonts "$DST_DIR/assets/fonts.css" "$DST_DIR"

if [[ "${1:-}" == "--check-url" && -n "${2:-}" ]]; then
  check_fonts "$DST_DIR/assets/fonts.css" "$DST_DIR" "$2"
fi
