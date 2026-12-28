# ALTCHA for MediaWiki ConfirmEdit

A self-contained MediaWiki extension that adds the official ALTCHA proof-of-work widget as a ConfirmEdit CAPTCHA. Challenges are created and verified on the wiki server; the widget, translations, and PHP library are vendored. No CDN, external challenge service, Composer command, or runtime network API is used.

## AI assistance disclosure

The initial implementation was generated with AI assistance on **2026-12-28 UTC**. It is an unreviewed candidate, **not human-approved or production-validated software**.

- **Tool and model:** the work was performed by Vibe Code, an asynchronous software-engineering agent, using the model identifier `mistral-5-0-flash`.
- **AI-authored material:** the AI proposed the architecture and current ALTCHA v2 design; wrote the extension PHP, configuration, English/Finnish/qqq messages, standalone tests, and documentation; and created the commit, branch, and pull-request text. Its design choices and implementation may contain mistakes and have not been independently vetted.
- **Third-party material:** the official ALTCHA widget 3.9.2 and PHP library 2.5.0 are human-authored open-source projects copied unmodified. The AI did not write the minified widget or vendored library and does not claim authorship of them. MediaWiki and ConfirmEdit were used as references, not vendored. Licenses and exact provenance are in [VENDORED.md](VENDORED.md).
- **References used:** public ALTCHA documentation, ConfirmEdit `REL1_46` at commit `781de2484ece9414f4b21f2c20d4289b58843579`, and MediaWiki 1.46.2 at commit `d0d9a283f219a1c9487754dc96598080a4a4e30a`, including its registration schema and form/authentication APIs.
- **Actions performed:** the AI retrieved public sources, created local files, ran the checks below, and committed/pushed the branch and opened the draft PR at the user's request. It did not access a production wiki, OVH account, FTP server, or production secret, and did not deploy anything to production.
- **Checks actually run:** 49 PHP files passed `php -l`; 10 standalone tests passed on a prebuilt `fukumen/static-php-cli` PHP 8.5.14 CLI binary using StaticPHP 3.0.2; the tests also passed with `E_ALL`; all 43 vendored classes/interfaces/enums loaded; the manifest passed MediaWiki 1.46.2's schema; integration classes loaded against reference classes; and the widget passed a JavaScript syntax parse. These checks used the sandbox, not the target host.
- **Checks not performed:** no human code review or independent security audit; no live MediaWiki/ConfirmEdit round trip; no real-browser proof-of-work test; no VisualEditor, strict-CSP, accessibility, privacy, load, OVH, FTP, or production test. The standalone solver uses the official PHP library, not a browser. Passing these checks is not proof that the extension is secure or compatible.
- **Runtime involvement:** no AI model or AI service is called by the extension at runtime. Captchas are processed only by MediaWiki/PHP and the vendored JavaScript.
- **Required human review:** inspect the diff and vendored checksums, review the Finnish wording with a fluent speaker, run the tests yourself, protect the secret, and complete the staging and rollback steps in [HANDOFF.md](HANDOFF.md) before considering production use. No human review or post-generation human modification is recorded in the repository at the time of this disclosure.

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
