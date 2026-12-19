#!/usr/bin/env bash
# Run after build-plugin.sh. Never mutate the GitHub release staging tree.
set -euo pipefail
slug=advanced-divi-forms
out=dist/wordpress-org
pkg="$out/staging/$slug"
test ! -e "$out"
mkdir -p "$out/staging"
cp -R "dist/staging/$slug" "$pkg"
cp distribution/wordpress-org/readme.txt "$pkg/readme.txt"
python3 - "$pkg" <<'PY'
from pathlib import Path
import sys

pkg = Path(sys.argv[1])
main = pkg / 'advanced-divi-forms.php'
text = main.read_text()
header = ' * Update URI: https://github.com/z10n-dev/advanced-divi-forms'
for item in ['github-updater', 'signed-updates', 'update-admin', 'release-key']:
    (pkg / 'includes' / (item + '.php')).unlink()
    if item != 'release-key':
        line = f"require_once __DIR__ . '/includes/{item}.php';"
        if text.count(line) != 1:
            raise SystemExit('Unexpected bootstrap: ' + item)
        text = text.replace(line + '\n', '')
main.write_text(text.replace(header + '\n', ''))
PY
# Drop obsolete translations for the removed update interface.
(
  cd "$pkg"
  wp i18n make-pot . "languages/$slug.pot" --slug="$slug" --domain="$slug" --skip-audit
  wp i18n update-po "languages/$slug.pot" "languages/$slug-de_DE.po"
  wp i18n make-mo "languages/$slug-de_DE.po" languages
  php -l "$slug.php"
)
(cd "$out/staging" && zip -qr "../$slug.zip" "$slug")
python3 tests/directory-package.py "$out/$slug.zip"
