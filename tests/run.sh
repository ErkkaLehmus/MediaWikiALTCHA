#!/usr/bin/env bash
set -euo pipefail

root=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)
php_bin=${PHP_BIN:-php}

"$php_bin" -v
while IFS= read -r -d '' file; do
	"$php_bin" -l "$file"
done < <(find "$root" -path "$root/.git" -prune -o -type f -name '*.php' -print0 | sort -z)

"$php_bin" "$root/tests/verify.php"
