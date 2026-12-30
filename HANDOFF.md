# HANDOFF

## What was built

This repository contains a self-contained `ALTCHA` MediaWiki extension for ConfirmEdit:

- `extension.json` targets MediaWiki 1.46.2+, ConfirmEdit, 64-bit PHP 8.5+, and the `hash`/`json` extensions. It registers PSR-4 namespaces, ResourceLoader modules, configuration, and i18n.
- `includes/ALTCHA.php` extends ConfirmEdit 1.46's namespaced `SimpleCaptcha` and follows the bundled ReCaptchaNoCaptcha/Turnstile/FancyCaptcha integration patterns.
- `includes/HTMLALTCHAField.php` renders the same widget in AuthManager forms, including account creation, using AuthManager's field names.
- `includes/ChallengeService.php` creates current ALTCHA v2 challenges using PBKDF2/SHA-256 and HMAC-SHA256, strictly validates submitted payloads, and invokes the official PHP verifier.
- `includes/VerificationResult.php` returns safe verification reason codes without exposing payloads or secrets.
- `includes/TelemetryService.php`, `includes/BehavioralScore.php`, and `includes/ScorePolicy.php` validate bound account-creation telemetry and compute deterministic behavioral scores without client-supplied scores.
- `resources/ext.altcha.js` is our separate telemetry wrapper; the vendored widget bundle remains unchanged.
- `resources/altcha.min.js` contains the official ALTCHA 3.9.2 full-i18n widget bundle inside an invoked IIFE wrapper required by ResourceLoader. English, Finnish, and qqq extension messages are in `i18n`.
- The complete `altcha-org/altcha` PHP library 2.5.0 source and license are vendored unmodified. No Composer command or runtime autoloader dump is needed.
- `tests/verify.php` is the standalone CLI suite. `tests/run.sh` adds PHP lint, vendored-class and checksum checks, widget syntax/wrapper/upstream-hash checks, and optional manifest-schema validation.
- `tests/ci/install-mediawiki.sh` provisions a disposable real MediaWiki 1.46.2 wiki without Composer. `tests/mediawiki-integration.php` and `tests/browser` exercise it through maintenance and Chromium.
- `.github/workflows/ci.yml` runs the baseline suite and the temporary-wiki integration/browser flows for pull requests, pushes to `main`, and manual dispatches.

Each form receives a fresh signed challenge embedded directly in the widget's `challenge` attribute. The challenge and a random ConfirmEdit captcha ID are stored using ConfirmEdit's configured captcha store. A submission must contain both the payload and that ID. Cryptographic verification succeeds only when the payload signature, expiry, proof-of-work, and stored challenge signature all match. ConfirmEdit clears the ID after the attempt, providing one-time use and replay protection.

Missing secrets, invalid tuning, malformed input, expired challenges, signature mismatches, invalid proofs, and verifier exceptions all fail closed. Failures are logged with safe reason codes through `wfDebugLog( 'captcha', ... )`; payload contents and secrets are not logged.

## What was tested

### Standalone and baseline tests

The exact standalone runtime was:

```text
PHP 8.5.14 (cli) (built: Dec 17 2026 17:57:20) (NTS zig 0.17.1)
Built by StaticPHP 3.0.2
Zend Engine v4.5.14
64-bit
```

The sandbox command was:

```bash
MEDIAWIKI_SCHEMA=/tmp/mw-1.46.2-reference/extension.schema.v2.json \
PHP_BIN=/tmp/php-8.5.14/php tests/run.sh
```

Results:

- **59/59 PHP files** passed `php -l`: extension, tests, and all vendored PHP files.
- **10/10 standalone tests passed** on PHP 8.5.14.
- **10/10 telemetry tests passed**: known-good and keyboard-only telemetry scored high, machine-like telemetry scored low, honeypots scored zero, missing/malformed/oversized/cross-session telemetry was rejected, and low score with no question bank passed with the required warning.
- The captcha-channel logging smoke check passed: no direct `wfDebug()` calls remain in `includes/ALTCHA.php`, and every debug-log call there uses the `captcha` channel.
- The tests generated and solved real challenges and independently checked the canonical HMAC-SHA256 signature and PBKDF2 derived key.
- Covered valid payloads, wrong secrets, malformed Base64/JSON, tampered challenges, tampered solutions, expired challenges, missing secrets, session-challenge mismatch, oversized/extra/out-of-range input, and invalid tuning.
- Re-ran `tests/verify.php` with `error_reporting=E_ALL` and `display_errors=1`: **10/10 passed with no warnings or deprecations**.
- Loaded all **43 vendored classes/interfaces/enums** with `E_ALL`: no warnings or deprecations.
- Verified all **47 vendored-file checksums**. The widget check recovers the exact upstream bundle from the wrapper and verifies its upstream SHA-256; it also parses the wrapped widget alongside a conflicting top-level `$` declaration under Node **v22.24.0**.
- Validated `extension.json` against MediaWiki **1.46.2's** `docs/extension.schema.v2.json`, plus project JSON, requirements, resource paths, and English/Finnish/qqq key parity.

The suite uses an explicitly named standalone-test-only key. No production secret is present in the repository.

### Real MediaWiki 1.46.2 integration

A disposable wiki was installed from the official MediaWiki 1.46.2 release archive, not from a Composer build:

```text
MediaWiki: 1.46.2, commit d0d9a283f219a1c9487754dc96598080a4a4e30a
Archive SHA-256: 8f7f937f8bbc1acd4cef1c5362a95f248dcd242020f2588798eb2f73ac2e69ba
ConfirmEdit: 4ca8563176defdbdfe37019d716275cdba424258
Database: SQLite
PHP: 8.5.8, 64-bit, built by static-php-cli 2.8.6
```

The clean reproduction commands were:

```bash
MW_ROOT=/tmp/mw-altcha-ci-repro \
MW_ARCHIVE=/tmp/mediawiki-1.46.2.tar.gz \
PHP_BIN=/tmp/php-8.5.8-bulk/php \
tests/ci/install-mediawiki.sh

MW_INSTALL_PATH=/tmp/mw-altcha-ci-repro \
/tmp/php-8.5.8-bulk/php -d error_reporting=E_ALL -d display_errors=1 \
/tmp/mw-altcha-ci-repro/maintenance/run.php \
/tmp/mw-altcha-ci-repro/extensions/ALTCHA/tests/mediawiki-integration.php
```

All seven integration groups passed:

1. Extension, ResourceLoader, and i18n registration.
2. Edit-form rendering.
3. AuthManager form descriptor and payload field name.
4. Valid verification and replay rejection.
5. Tampered-solution rejection.
6. Expired-challenge rejection.
7. Challenge/session binding.

### Real browser flows

Playwright **1.66.1** drove Chromium against the same temporary MediaWiki 1.46.2 installation on PHP **8.5.8**, using Node **v22.24.0**. PHP's development server was bound only to `127.0.0.1:4000`.

```bash
cd tests/browser
MW_INSTALL_PATH=/tmp/mw-altcha-ci-repro \
PHP_BIN=/tmp/php-8.5.8-bulk/php \
CI= npx playwright test --reporter=line
```

Result: **2/2 tests passed** with behavioral telemetry enabled.

- An anonymous editor loaded the official widget, solved a real browser proof-of-work, saved an edit containing an external URL, and then replayed the captured payload. The replay was rejected with `Incorrect or missing CAPTCHA.` No browser JavaScript error was reported.
- Account creation completed through AuthManager with the expected `Your account has been created.` message. No browser JavaScript error was reported.

These browser tests intentionally use test-only credentials and reduced proof-of-work tuning (`cost = 2`, counters `1–3`) to keep CI fast. They do not measure production-strength solving or verification latency.

### Additional reference checks

- MediaWiki 1.46.2 reference commit: `d0d9a283f219a1c9487754dc96598080a4a4e30a`.
- ConfirmEdit `REL1_46` reference commit used for structural study: `781de2484ece9414f4b21f2c20d4289b58843579`; the reproducible installer pins the exact-era commit listed above.
- All **71 ConfirmEdit PHP files** in the reference checkout passed `php -l` on PHP 8.5.14.
- **93 inspected MediaWiki REL1_46 Auth/HTMLForm/ResourceLoader PHP files** passed `php -l`.
- Exact MediaWiki 1.46.2 `AuthenticationRequest.php`, `HTMLFormField.php`, `ExtensionRegistry.php`, `ExtensionProcessor.php`, and `VersionChecker.php` references were inspected for submission naming and dependency schema behavior.
- Both `MediaWiki\Extension\ALTCHA\ALTCHA` and `HTMLALTCHAField` loaded successfully against the ConfirmEdit REL1_46/MediaWiki class hierarchy with `E_ALL`; no deprecation was emitted.

### Not tested here

These are sandbox results, not a production validation. No OVH account, FTP host, production wiki, or production secret was accessed. Firefox and Safari, production-strength proof-of-work timing, VisualEditor, strict CSP, accessibility, privacy behavior, load, OVH caching/OPcache behavior, and FTP deployment remain untested. GitHub Actions is configured to repeat the baseline and temporary-wiki checks; hosted CI results are distinct from the sandbox results recorded here.

## PHP 8.5 and compatibility findings

### Fixed during implementation

1. **Initial manifest used the wrong PHP requirement key.**
   - What broke: the first draft used `requires.PHP`. MediaWiki 1.46.2's `VersionChecker` recognizes PHP constraints at `requires.platform.php`; the draft key was not a valid PHP platform constraint.
   - Fix: changed the manifest to `requires.platform.php: ">= 8.5"`, added `ext-hash` and `ext-json`, and declared the ConfirmEdit extension dependency. The corrected file passes the exact 1.46.2 v2 schema.
   - No code was switched to an older PHP API or version to work around this.

2. **The unwrapped widget collided with other ResourceLoader modules.**
   - What broke: real Chromium reported `SyntaxError: Identifier '$' has already been declared`, and the widget remained unregistered. The official minified bundle has top-level declarations including `$`; ResourceLoader combines module files in a shared scope.
   - Why: a standalone JavaScript syntax parse could not detect this integration collision.
   - Fix: wrapped the unchanged upstream bundle in an invoked IIFE, `;( function () { ... }() );`. The exact upstream bundle and its original SHA-256 remain independently verifiable, and the complete wrapped file has a separate pinned checksum. Real edit and account-creation browser tests now pass.

3. **AuthManager initially received the edit-form field names.**
   - What broke: the anonymous edit passed, but account creation redisplayed the form with `This value is required.` AuthManager submits `captchaId` and `captchaWord`; the widget was hardcoded to `wpCaptchaId` and `wpCaptchaWord`.
   - Fix: `HTMLALTCHAField` now passes its actual `$this->mName` to the widget, while ordinary ConfirmEdit forms retain `wpCaptchaWord`. Request parsing also accepts `captchaId`. Maintenance and real account-creation browser checks cover the corrected behavior.

### Sandbox provisioning note

A Composer-based MediaWiki reference installation failed because the sandbox proxy could not authenticate package dist downloads against GitHub. No token, credential, or proxy bypass was attempted. This was a sandbox provisioning issue, **not** a PHP 8.5 incompatibility. The working installer uses the checksum-pinned official MediaWiki release archive, which already contains dependencies, plus a pinned ConfirmEdit source archive. Composer is not required in CI or on the target host.

### Current protocol decision

- Current ALTCHA documentation and the vendored current libraries use the v2 `challenge`/`solution` payload with canonical-parameter HMAC-SHA256 and KDF-based proof-of-work. This extension intentionally implements that current format with PBKDF2/SHA-256.
- Widget 3.9.2 also contains a compatibility converter for classic v1 challenges. The extension does **not** mix v1 and v2 verification: its strict validator accepts only the v2 shape it issues. A requirement to interoperate with an existing classic-v1-only service would need a separate compatibility change and tests.

### PHP 8.5 findings

- No remaining PHP 8.5 syntax, class-loading, warning, or deprecation issue was found in the extension or vendored PHP library in the standalone and real MediaWiki checks.
- No deprecated MediaWiki API is intentionally used. Configuration is read through `MainConfig`; HTML uses `MediaWiki\Html\Html`; form and captcha base classes match ConfirmEdit REL1_46.
- Only PBKDF2 is used. The vendored library's optional Argon2id/Scrypt implementations are not invoked, so `sodium` and `scrypt` are not requirements of this extension.
- A 64-bit PHP build is required for the full unsigned 32-bit counter range.
- No PHP downgrade or silent compatibility workaround is needed or included.

## Open questions and staging checks

1. **Target-host round trips:** repeat logged-out ordinary edits, URL additions, account creation, page creation if enabled, email/login triggers if enabled, failed CAPTCHAs, expiry, and replay on the OVH staging copy. Check the PHP error log and `wfDebug` output.
2. **Additional browsers:** Chromium is covered. Test current Firefox and Safari over HTTPS, including widget completion before submission and delivery of the context-appropriate payload and captcha ID fields.
3. **Production-strength tuning:** the browser CI uses reduced work. Measure solving time and server verification latency with the production defaults before changing cost/counter values. ALTCHA proof-of-work complements, but does not replace, ConfirmEdit rate limits and other abuse controls.
4. **VisualEditor and custom API clients:** standard ConfirmEdit forms are implemented. API responses supply `id` and `challenge`, but a dedicated VisualEditor renderer is not included. Add one if VisualEditor must be supported; otherwise disable CAPTCHA-triggered editing through that client rather than bypassing verification.
5. **Strict CSP:** the official bundle uses bundled styles and blob workers. If the wiki enforces a strict Content Security Policy, test and explicitly allow the required blob worker/style behavior. No external script origin is needed.
6. **OVH caches:** determine how the shared hosting plan refreshes extension-registry caches and OPcache after FTP changes.
7. **Sessions:** ConfirmEdit's default session captcha store requires cookies. If the wiki uses a different `CaptchaStorageClass`, verify that it preserves the challenge array and one-time clearing semantics.

## FTP deployment on OVH shared hosting

1. **Stage first.** Use a copy of the wiki on the same MediaWiki 1.46.2, ConfirmEdit, and PHP 8.5 versions. Back up files and the database.
2. **Generate the secret locally.** Use a password manager or run `openssl rand -hex 32` on your own computer. Do not generate it in a public web page, commit it, or send it by unencrypted email.
3. **Back up `LocalSettings.php`.** Keep the current `$wgCaptchaClass` value so rollback is immediate.
4. **Upload the extension.** Copy the repository into the wiki's `extensions/ALTCHA` directory. Preserve the directory structure, especially `vendor/altcha-org/altcha/src` and `resources/altcha.min.js`. FTP binary mode is safe for all files. Typical permissions are 755 for directories and 644 for files; do not make files world-writable.
5. **Confirm the uploaded files.** At minimum, `extension.json`, `includes/ALTCHA.php`, `includes/ChallengeService.php`, `resources/altcha.min.js`, and `vendor/altcha-org/altcha/src/Altcha.php` must exist. Do not run Composer.
6. **Edit `LocalSettings.php`.** Keep ConfirmEdit loaded and add:

   ```php
   wfLoadExtension( 'ConfirmEdit' );
   wfLoadExtension( 'ALTCHA' );

   $wgALTCHASecret = 'REPLACE-WITH-THE-LOCALLY-GENERATED-SECRET';
   $wgCaptchaClass = 'MediaWiki\\Extension\\ALTCHA\\ALTCHA';

   $wgCaptchaTriggers['edit'] = true;
   $wgCaptchaTriggers['addurl'] = true;
   $wgCaptchaTriggers['createaccount'] = true;
   ```

   Replace the placeholder before uploading this change. If ConfirmEdit is already loaded, do not duplicate its `wfLoadExtension` line. Set `edit` to false or omit that line if only URL additions and account creation should trigger CAPTCHAs.
7. **Optionally tune.** Add only the desired values from the README table. Start with defaults. Invalid values intentionally block triggered actions. Do not copy the reduced CI tuning into production.
8. **Refresh caches.** Use the OVH control panel's PHP restart/OPcache option if available. Otherwise wait for the host's OPcache and MediaWiki extension-registry revalidation intervals before testing. Do not repeatedly reupload unchanged files.
9. **Test logged out.** Use incognito/private browsing or log out; sysops and bots can have `skipcaptcha`. Verify the widget appears, solves over HTTPS, and allows exactly one successful submission. Submit without solving and confirm rejection. Wait beyond `ALTCHAExpiry` and confirm an old form fails.
10. **Test all enabled triggers.** Try an ordinary edit, an edit adding a new external link, and account creation. Review PHP and debug logs for `ALTCHA:` entries. Do not post real payloads or secrets into a public bug report.
11. **Monitor.** Watch failed-CAPTCHA rate limits, PHP errors, user solving time, and server latency. Rotate the secret only with a planned rollout because outstanding challenges will fail.
12. **Promote to production** only after the staging checks pass, repeating the same backup, upload, configuration, cache-refresh, and logged-out tests.

### Rollback

Restore the previous `$wgCaptchaClass` and trigger settings in `LocalSettings.php`, remove the ALTCHA loading line and ALTCHA configuration, refresh caches, and then remove `extensions/ALTCHA` if desired. Restoring the previous captcha class is the important step; deleting files while ALTCHA remains selected can break triggered actions. An unset ALTCHA secret fails closed by design, so do not deploy the class selection before the secret is ready.
