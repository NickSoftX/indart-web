#!/usr/bin/env bash
# Fail if custom PHP/Twig still hardcodes copy, language branches, or numeric IDs.
# Scans web/modules/custom and web/themes/custom.
# Excludes deploy.php (content seed), *.install (update hooks), tests, and .po.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
ALLOWLIST="$ROOT/scripts/hardcode-allowlist.txt"

python3 - "$ROOT" "$ALLOWLIST" <<'PY'
import pathlib
import re
import sys

root = pathlib.Path(sys.argv[1])
allowlist_path = pathlib.Path(sys.argv[2])
scan_roots = [root / "web/modules/custom", root / "web/themes/custom"]

skip_dir_parts = {"tests", "src/Tests"}
skip_suffixes = {".po", ".install"}
skip_names = {"indart_site.deploy.php"}

rules = [
    ("cyrillic", re.compile(r"[\u0400-\u04FF]"), "Cyrillic in runtime PHP/Twig", {".php", ".twig"}),
    ("langcode-ru", re.compile(r"\$langcode\s*===?\s*['\"]ru['\"]"), "langcode compared to ru", {".php", ".twig"}),
    ("langcode-starts-ru", re.compile(r"str_starts_with\(\s*\$langcode\s*,\s*['\"]ru"), "langcode starts with ru", {".php", ".twig"}),
    ("entity-load-id", re.compile(r"(?:->|::)load\(\s*\d+\s*\)"), "entity load by numeric id", {".php", ".twig"}),
    ("node-load-id", re.compile(r"Node::load\(\s*\d+\s*\)"), "Node::load by numeric id", {".php", ".twig"}),
    ("diacritic-compare", re.compile(r"[=]{2,3}\s*['\"][^'\"]*[ăâîșțĂÂÎȘȚ]"), "compare against Romanian diacritics", {".php", ".twig"}),
    ("slash-compare", re.compile(r"[=]{2,3}\s*['\"][^'\"]* / "), "compare against slash-labelled copy", {".php", ".twig"}),
    ("twig-capital-if", re.compile(r"\{%\s*if\b[^%]*[=]{2,3}\s*['\"][A-ZĂÂÎȘȚÁÉÍÓÚ]"), "Twig if compared to capitalised copy", {".php", ".twig"}),
    ("page-selector", re.compile(r"\.page-|\.path-|\[data-nid\]|body\.node-\d+"), "page-scoped CSS selector", {".css"}),
    ("path-literal", re.compile(r"""['\"]/(?:ru(?:/[^'\"]*)?|catalog(?:/[^'\"]*)?)['\"]"""), "literal path or alias", {".php", ".twig"}),
    ("view-bypass", re.compile(r"""===\s*['\"](?:category_cards|block_home|block_catalog)['\"]"""), "view id used to skip the View", {".php"}),
    ("hasfield-exists", re.compile(r"""method_exists\(\s*[^,]+,\s*['\"]hasField['\"]\)"""), "method_exists hasField instead of a type", {".php", ".twig"}),
]

allowlist = []
if allowlist_path.exists():
    for raw in allowlist_path.read_text(encoding="utf-8").splitlines():
        line = raw.strip()
        if not line or line.startswith("#"):
            continue
        parts = line.split("\t")
        if len(parts) < 3:
            sys.stderr.write(f"allowlist line needs path<TAB>regex<TAB>reason: {raw}\n")
            sys.exit(2)
        allowlist.append((parts[0], re.compile(parts[1]), parts[2]))

def skipped(path: pathlib.Path) -> bool:
    rel = path.relative_to(root).as_posix()
    if path.name in skip_names or path.suffix in skip_suffixes:
        return True
    if "/tests/" in f"/{rel}/":
        return True
    if path.name.endswith("Test.php"):
        return True
    return False

def allowed(rel: str, text: str) -> bool:
    for path_glob, regex, _reason in allowlist:
        if rel == path_glob or rel.endswith("/" + path_glob) or pathlib.PurePosixPath(rel).match(path_glob):
            if regex.search(text):
                return True
    return False

findings = []
for scan in scan_roots:
    if not scan.exists():
        continue
    for path in scan.rglob("*"):
        if not path.is_file() or path.suffix not in {".php", ".twig", ".css"}:
            continue
        if skipped(path):
            continue
        rel = path.relative_to(root).as_posix()
        text = path.read_text(encoding="utf-8")
        for lineno, line in enumerate(text.splitlines(), 1):
            if allowed(rel, line):
                continue
            for rule_id, regex, title, suffixes in rules:
                if path.suffix not in suffixes:
                    continue
                if regex.search(line):
                    findings.append(f"{rel}:{lineno}: [{rule_id}] {title}: {line.strip()}")

if findings:
    sys.stderr.write(f"check-hardcodes: {len(findings)} finding(s)\n")
    sys.stderr.write("\n".join(findings) + "\n")
    sys.exit(1)

print("check-hardcodes: 0 findings")
PY
