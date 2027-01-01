#!/usr/bin/env bash
set -euo pipefail

extension_root=$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)
php_bin=${PHP_BIN:-php}
mw_root=${MW_ROOT:?Set MW_ROOT to an empty MediaWiki installation directory}
mw_archive=${MW_ARCHIVE:-}
confirmedit_commit=4ca8563176defdbdfe37019d716275cdba424258
archive_sha256=8f7f937f8bbc1acd4cef1c5362a95f248dcd242020f2588798eb2f73ac2e69ba
archive_url=https://releases.wikimedia.org/mediawiki/1.46/mediawiki-1.46.2.tar.gz

if [[ -d $mw_root ]] && [[ -n $(find "$mw_root" -mindepth 1 -maxdepth 1 -print -quit) ]]; then
	echo "MW_ROOT must be empty: $mw_root" >&2
	exit 1
fi
mkdir -p "$mw_root"

work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT

if [[ -z $mw_archive ]]; then
	mw_archive=$work/mediawiki-1.46.2.tar.gz
	curl -fsSL --retry 3 --retry-delay 2 --max-time 240 "$archive_url" -o "$mw_archive"
fi
printf '%s  %s\n' "$archive_sha256" "$mw_archive" | sha256sum -c -
tar -xzf "$mw_archive" -C "$mw_root" --strip-components=1

mkdir -p "$mw_root/extensions/ConfirmEdit" "$mw_root/extensions/ALTCHA"
git clone --quiet --filter=blob:none --no-checkout \
	https://github.com/wikimedia/mediawiki-extensions-ConfirmEdit.git "$work/ConfirmEdit"
git -C "$work/ConfirmEdit" fetch --quiet --depth 1 origin "$confirmedit_commit"
git -C "$work/ConfirmEdit" archive "$confirmedit_commit" | tar -x -C "$mw_root/extensions/ConfirmEdit"
tar -C "$extension_root" \
	--exclude=.git \
	--exclude=tests/browser/node_modules \
	--exclude=tests/__pycache__ \
	-cf - . | tar -x -C "$mw_root/extensions/ALTCHA"

mkdir -p "$mw_root/data"
"$php_bin" "$mw_root/maintenance/run.php" install \
	--confpath "$mw_root" \
	--server=http://127.0.0.1:4000 \
	--dbtype sqlite \
	--dbpath "$mw_root/data" \
	--scriptpath= \
	--pass "${MW_ADMIN_PASSWORD:-ci-only-password}" \
	--skins Vector \
	MediaWiki Admin

cat >> "$mw_root/LocalSettings.php" <<'__SETTINGS__'

wfLoadExtension( 'ConfirmEdit' );
wfLoadExtension( 'ALTCHA' );
$wgALTCHASecret = 'ci-only-altcha-secret-not-for-production';
$wgCaptchaClass = 'MediaWiki\\Extension\\ALTCHA\\ALTCHA';
$wgALTCHACost = 2;
$wgALTCHAMinCounter = 1;
$wgALTCHAMaxCounter = 3;
$wgALTCHAQuestions = [ [ 'q' => 'Type the CI passphrase to continue.', 'a' => [ 'correct-horse-42' ] ] ];
$wgCaptchaTriggers['edit'] = true;
$wgCaptchaTriggers['addurl'] = true;
$wgCaptchaTriggers['createaccount'] = true;
$wgDevelopmentWarnings = true;
__SETTINGS__

printf 'MediaWiki 1.46.2 installed at %s\n' "$mw_root"
