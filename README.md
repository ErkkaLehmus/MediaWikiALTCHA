# ALTCHA for MediaWiki ConfirmEdit

A self-contained MediaWiki extension that adds the official ALTCHA proof-of-work widget as a ConfirmEdit CAPTCHA. Challenges are created and verified on the wiki server; the widget, translations, and PHP library are vendored. No CDN, external challenge service, Composer command, or runtime network API is used.

## Requirements

- MediaWiki 1.46.2 or later
- ConfirmEdit (the REL1_46 implementation)
- 64-bit PHP 8.5 or later; **tested on PHP 8.5.14**
- PHP `hash` and `json` extensions
- HTTPS for the wiki (the ALTCHA widget requires a secure browser context)
- JavaScript and cookies for users who must solve the CAPTCHA

PHP 8.5 is a minimum requirement enforced by `extension.json`; this extension does not target older PHP versions.

## Installation

1. Back up `LocalSettings.php` and the current `extensions` directory.
2. Copy this repository to `extensions/ALTCHA`, preserving `includes`, `resources`, `i18n`, and `vendor`.
3. Keep the existing ConfirmEdit loading line and add ALTCHA plus its configuration to `LocalSettings.php`:

```php
wfLoadExtension( 'ConfirmEdit' );
wfLoadExtension( 'ALTCHA' );

$wgALTCHASecret = 'REPLACE-WITH-64-RANDOM-HEX-CHARACTERS';
$wgCaptchaClass = 'MediaWiki\\Extension\\ALTCHA\\ALTCHA';

$wgCaptchaTriggers['edit'] = true;
$wgCaptchaTriggers['addurl'] = true;
$wgCaptchaTriggers['createaccount'] = true;
```

The secret above is a placeholder, not a usable secret. Generate a unique value on your own machine, for example with `openssl rand -hex 32`, and store it only in `LocalSettings.php` or your hosting secret manager. Never commit it.

`edit => true` protects every edit by users who do not have `skipcaptcha`; ConfirmEdit defaults it to false. `addurl` and `createaccount` are already true in ConfirmEdit's defaults, but are shown explicitly here. Remove or adjust trigger lines to match wiki policy.

4. Refresh the extension registry and OPcache using the hosting control panel, or wait for the host's cache revalidation interval.
5. Test in a logged-out/incognito session: an ordinary edit, an edit adding an external URL, and account creation. Administrator and bot accounts may bypass CAPTCHAs through ConfirmEdit's default `skipcaptcha` permission.

See [HANDOFF.md](HANDOFF.md) for detailed FTP, rollback, compatibility, and staging-test instructions.

## Optional tuning

Add only the values you need to change:

```php
$wgALTCHAExpiry = 300;
$wgALTCHACost = 5000;
$wgALTCHAMinCounter = 5000;
$wgALTCHAMaxCounter = 10000;
$wgALTCHAMaxPayloadLength = 16384;
```

| Setting | Default | Allowed range | Purpose |
| --- | ---: | --- | --- |
| `ALTCHAExpiry` | 300 | 1–604800 | Signed challenge lifetime in seconds |
| `ALTCHACost` | 5000 | 1–1000000 | PBKDF2-SHA256 iterations per counter |
| `ALTCHAMinCounter` | 5000 | 0–4294967295 | Minimum deterministic solution counter |
| `ALTCHAMaxCounter` | 10000 | minimum–4294967295 | Maximum deterministic solution counter |
| `ALTCHAMaxPayloadLength` | 16384 | 1024–65536 | Maximum Base64 payload bytes accepted |

Higher cost and counter values increase browser work. Cost also increases server verification work. Invalid values fail closed rather than silently falling back. Changing the secret or tuning can invalidate challenges already displayed.

## Security and implementation notes

- Uses ALTCHA's current v2 format with `PBKDF2/SHA-256` proof-of-work and an HMAC-SHA256 challenge signature.
- The official PHP verifier uses `hash_equals` for signature comparison. The extension also uses `hash_equals` to bind the payload to the exact challenge stored under ConfirmEdit's one-time captcha ID.
- ConfirmEdit clears the captcha ID after an attempt, preventing replay through the same form session.
- Payloads are size-limited and checked for canonical Base64, JSON depth, exact fields, types, hexadecimal encoding, algorithm, cost, counter range, key lengths, and expiry before verification.
- An unset secret, invalid configuration, malformed payload, expired challenge, or verification exception fails closed. Safe reason codes are written through `wfDebug`; secrets and payloads are not logged.
- Challenges are embedded directly in the form, so no challenge HTTP endpoint is necessary.
- There is deliberately no non-JavaScript bypass.

## Tests without a wiki

No Composer, PHPUnit, MediaWiki installation, network access, or wiki database is needed:

```bash
php tests/verify.php
tests/run.sh
```

`tests/run.sh` runs `php -l` on every PHP file and then the standalone verification suite. To select a specific binary:

```bash
PHP_BIN=/path/to/php-8.5 tests/run.sh
```

The suite generates and solves real signed challenges, then checks valid, wrong-secret, malformed, tampered, expired, missing-secret, oversized, structurally invalid, and session-mismatched payloads. It also independently checks the HMAC-SHA256 signature and PBKDF2 result.

## Scope

Standard ConfirmEdit edit, URL-addition, account-creation, page-creation, email, and login-trigger forms use the same captcha class. API responses include a fresh challenge and captcha ID; custom API/VisualEditor clients must render that challenge with the vendored widget and return the ID and payload. A dedicated VisualEditor integration is not included. See `HANDOFF.md` for staging items, including strict CSP and browser testing.

Vendored versions and provenance are listed in [VENDORED.md](VENDORED.md).
