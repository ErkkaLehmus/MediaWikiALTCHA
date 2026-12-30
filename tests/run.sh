#!/usr/bin/env bash
set -euo pipefail

root=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)
php_bin=${PHP_BIN:-php}
node_bin=${NODE_BIN:-node}
python_bin=${PYTHON_BIN:-python3}

"$php_bin" -v
while IFS= read -r -d '' file; do
	"$php_bin" -l "$file"
done < <(find "$root" -path "$root/.git" -prune -o -type f -name '*.php' -print0 | sort -z)

"$php_bin" "$root/tests/verify.php"
"$php_bin" "$root/tests/logging-smoke.php"
"$php_bin" "$root/tests/telemetry-verify.php"
"$php_bin" "$root/tests/step-up-verify.php"
"$php_bin" "$root/tests/vendor-smoke.php"

if command -v "$node_bin" >/dev/null 2>&1; then
	"$node_bin" "$root/tests/widget-smoke.cjs"
	"$node_bin" "$root/tests/telemetry-wrapper-smoke.cjs"
else
	echo "SKIP: Node.js is not available for widget syntax validation"
fi

if command -v sha256sum >/dev/null 2>&1; then
	(cd "$root" && sha256sum -c tests/vendored.sha256)
else
	echo "SKIP: sha256sum is not available for vendored-file validation"
fi

if [[ -n ${MEDIAWIKI_SCHEMA:-} ]]; then
	"$python_bin" "$root/tests/validate.py" "$MEDIAWIKI_SCHEMA"
else
	echo "SKIP: set MEDIAWIKI_SCHEMA to validate the MediaWiki manifest schema"
fi
