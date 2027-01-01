# HANDOFF

## What was built

This repository contains version **1.1.0** of a self-contained `ALTCHA` MediaWiki extension for ConfirmEdit:

- `extension.json` targets MediaWiki 1.46.2+, ConfirmEdit, 64-bit PHP 8.5+, and the `hash`/`json` extensions. It registers PSR-4 namespaces, ResourceLoader modules, configuration, and i18n.
- `includes/ALTCHA.php` extends ConfirmEdit 1.46's namespaced `SimpleCaptcha` and follows the bundled ReCaptchaNoCaptcha/Turnstile/FancyCaptcha integration patterns. Its diagnostics use only the `captcha` debug-log channel.
- `includes/HTMLALTCHAField.php` renders the widget in AuthManager forms and the accessible plain-text step-up question using AuthManager's field names.
- `includes/ChallengeService.php` creates current ALTCHA v2 challenges using PBKDF2/SHA-256 and HMAC-SHA256, strictly validates submitted payloads, verifies stored challenge signatures, and invokes the official PHP verifier.
- `includes/VerificationResult.php` returns safe verification reason codes without exposing payloads or secrets.
- `includes/TelemetryService.php`, `includes/BehavioralScore.php`, and `includes/ScorePolicy.php` validate bound account-creation telemetry and compute deterministic behavioral scores without client-supplied scores.
- `includes/QuestionBank.php`, `includes/StepUpState.php`, and `includes/StepUpBudget.php` implement server-side questions, answer-non-disclosure, answer verification, and the per-IP hourly failure budget.
- `resources/ext.altcha.js` is our separate telemetry wrapper; the vendored widget bundle remains unchanged in this 1.1.0 step-up change.
- `resources/altcha.min.js` contains the official ALTCHA 3.9.2 full-i18n widget bundle inside an invoked IIFE wrapper required by ResourceLoader. English, Finnish, and qqq extension messages are in `i18n`.
- The complete `altcha-org/altcha` PHP library 2.5.0 source and license are vendored unmodified. No Composer command or runtime autoloader dump is needed.
- `tests/verify.php` is the original standalone CLI suite. `tests/telemetry-verify.php` and `tests/step-up-verify.php` cover behavioral scoring and step-up behavior. `tests/run.sh` adds PHP lint, logging, vendored-class and checksum checks, widget syntax/wrapper/upstream-hash checks, and optional manifest-schema validation.
- `tests/ci/install-mediawiki.sh` provisions a disposable real MediaWiki 1.46.2 wiki without Composer. `tests/mediawiki-integration.php` and `tests/browser` exercise it through maintenance and Chromium.
- `.github/workflows/ci.yml` runs the baseline suite and the temporary-wiki integration/browser flows for pull requests, pushes to `main`, and manual dispatches.

Each form receives a fresh signed challenge embedded directly in the widget's `challenge` attribute. The challenge and a random ConfirmEdit captcha ID are stored using ConfirmEdit's configured captcha store. A submission must contain both the payload and that ID. Cryptographic verification succeeds only when the payload signature, expiry, proof-of-work, and stored challenge signature all match. ConfirmEdit clears the ID after a final pass or rejection, providing one-time use and replay protection. A pending or incorrect step-up answer deliberately retains the same ID and signed challenge so the answer remains bound to the original proof-of-work.

Account creation additionally requires compact behavioral telemetry bound to that ID and challenge. A low score can require a random server-side question after the proof-of-work passes. Answers are trimmed and compared with Unicode case folding while preserving diacritics; they are never included in client output. Wrong answers are counted per IP under a hashed main-object-stash key for 3600 seconds. A low score with no question bank passes with a warning, but a honeypot trip always rejects.

Missing secrets, invalid tuning or question banks, malformed input or telemetry, expired challenges, signature mismatches, invalid proofs, cross-session replay, exhausted step-up budgets, and verifier exceptions all fail closed. Failures are logged with safe reason codes through `wfDebugLog( 'captcha', ... )`; payload contents, telemetry contents, answers, IP addresses in ALTCHA outcome lines, and secrets are not logged.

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
PHP_BIN=/tmp/php-8.5.14-runtime/php tests/run.sh
```

Results:

- **63/63 PHP files** passed `php -l`: extension, tests, and all vendored PHP files.
- **10/10 original standalone tests passed** on PHP 8.5.14; `tests/verify.php` was not changed during the 1.1.0 work.
- **10/10 telemetry tests passed**: known-good and keyboard-only telemetry scored high, machine-like telemetry scored low, honeypots scored zero, missing/malformed/oversized/cross-session telemetry was rejected, and low score with no question bank passed with the required warning.
- **6/6 step-up tests passed**: exact, trimmed, and Unicode-case-insensitive answers; wrong-answer rejection; diacritic preservation; invalid-bank rejection; answer non-disclosure; challenge-signature verification; and over-budget fail-closed behavior.
- The captcha-channel logging smoke check passed: no direct `wfDebug()` calls remain in `includes/ALTCHA.php`, and every debug-log call there uses the `captcha` channel.
- The tests generated and solved real challenges and independently checked the canonical HMAC-SHA256 signature and PBKDF2 derived key.
- Covered valid payloads, wrong secrets, malformed Base64/JSON, tampered challenges, tampered solutions, expired challenges, missing secrets, session-challenge mismatch, oversized/extra/out-of-range input, and invalid tuning.
- Re-ran the original, telemetry, and step-up suites plus vendored-class loading with `error_reporting=E_ALL` and `display_errors=1`: **26/26 tests passed and 43 classes loaded with no warnings or deprecations**.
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
MW_ROOT=/tmp/mw-altcha-v11-final.YgkpKL \
PHP_BIN=/tmp/php-8.5.8-bulk/php \
tests/ci/install-mediawiki.sh

MW_INSTALL_PATH=/tmp/mw-altcha-v11-final.YgkpKL \
/tmp/php-8.5.8-bulk/php -d error_reporting=E_ALL -d display_errors=1 \
/tmp/mw-altcha-v11-final.YgkpKL/maintenance/run.php \
/tmp/mw-altcha-v11-final.YgkpKL/extensions/ALTCHA/tests/mediawiki-integration.php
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
CI=1 MW_INSTALL_PATH=/tmp/mw-altcha-v11-final.YgkpKL \
PHP_BIN=/tmp/php-8.5.8-bulk/php \
PLAYWRIGHT_RESULTS_DIR=/tmp/altcha-v11-final-browser \
npx playwright test --reporter=line
```

Result: **3/3 tests passed** with behavioral telemetry and the test question bank enabled.

- An anonymous editor loaded the official widget, solved a real browser proof-of-work, saved an edit containing an external URL, and then replayed the captured payload. The replay was rejected with `Incorrect or missing CAPTCHA.` No browser JavaScript error was reported.
- Account creation completed through AuthManager with the expected `Your account has been created.` message. No browser JavaScript error was reported.
- Filling the honeypot and submitting produced the plain-text question after proof-of-work. The accepted answer was absent from the HTML, the widget was replaced by a keyboard-operable text input, and the hidden captcha ID remained bound to the original challenge. After refilling the required password fields that AuthManager does not repopulate, the correct answer completed account creation. The captcha log recorded `step-up shown` followed by `passed` with reason `step-up-passed`.

These browser tests intentionally use test-only credentials, a test-only question/answer, and reduced proof-of-work tuning (`cost = 2`, counters `1–3`) to keep CI fast. They do not measure production-strength solving, verification latency, or question effectiveness.

### Additional reference checks

- MediaWiki 1.46.2 reference commit: `d0d9a283f219a1c9487754dc96598080a4a4e30a`.
- ConfirmEdit `REL1_46` reference commit used for structural study: `781de2484ece9414f4b21f2c20d4289b58843579`; the reproducible installer pins the exact-era commit listed above.
- All **71 ConfirmEdit PHP files** in the reference checkout passed `php -l` on PHP 8.5.14.
- **93 inspected MediaWiki REL1_46 Auth/HTMLForm/ResourceLoader PHP files** passed `php -l`.
- Exact MediaWiki 1.46.2 `AuthenticationRequest.php`, `HTMLFormField.php`, `ExtensionRegistry.php`, `ExtensionProcessor.php`, and `VersionChecker.php` references were inspected for submission naming and dependency schema behavior.
- Both `MediaWiki\Extension\ALTCHA\ALTCHA` and `HTMLALTCHAField` loaded successfully against the ConfirmEdit REL1_46/MediaWiki class hierarchy with `E_ALL`; no deprecation was emitted.

### Not tested here

These are sandbox results, not a production validation. No OVH account, FTP host, production wiki, or production secret was accessed. Firefox and Safari, production-strength proof-of-work timing, behavioral-scoring or question effectiveness, VisualEditor/custom-API step-up flows, strict CSP, formal accessibility and screen-reader review, privacy behavior, load, OVH caching/OPcache behavior, and FTP deployment remain untested. The real browser step-up test covers a correct answer; wrong-answer and budget exhaustion are covered by standalone tests, not a multi-attempt browser test. GitHub Actions is configured to repeat the baseline and temporary-wiki checks; hosted CI results are distinct from the sandbox results recorded here.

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

4. **The first step-up rerender mixed a pending question with a fresh AuthManager captcha ID.**
   - What broke: the question appeared, but the next submission was checked against a newly generated proof-of-work challenge and failed with `invalid-payload`. AuthManager creates a fresh authentication request while rendering the response.
   - Fix: when step-up state is pending, the form descriptor's hidden `captchaId` `default` is explicitly pinned to the pending state's original ID. Merely changing the authentication field's `value` key was insufficient because MediaWiki maps it to the HTML form descriptor's `default`. The browser test now asserts ID equality before answering, and the correct-answer flow passes.
   - Test-only finding: AuthManager does not repopulate required password fields after the step-up response. The browser test refills them before the second submission; this was a browser-validation issue, not a server verification bypass.

### Sandbox provisioning note

A Composer-based MediaWiki reference installation failed because the sandbox proxy could not authenticate package dist downloads against GitHub. No token, credential, or proxy bypass was attempted. This was a sandbox provisioning issue, **not** a PHP 8.5 incompatibility. The working installer uses the checksum-pinned official MediaWiki release archive, which already contains dependencies, plus a pinned ConfirmEdit source archive. Composer is not required in CI or on the target host. During the final clean rerun, an explicitly supplied cached archive path was absent; the unchanged installer's normal download path then retrieved the archive, verified the pinned SHA-256, and passed installation and integration.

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

1. **Normal human-like account creation:** in an incognito/private window on the OVH staging copy, complete the widget at a human pace, use ordinary mouse or keyboard interaction, leave every optional field blank, and submit. Confirm the account is created without a step-up when the computed score is at least `ALTCHAScoreThreshold`. If a human-like flow scores low, review the score/outcome log and threshold rather than assuming the heuristic is infallible.
2. **Honeypot inert for humans:** inspect the account-creation form and confirm `altcha_website` is CSS-offscreen, `aria-hidden="true"`, and `tabindex="-1"`. Leave it blank during the normal flow. Verify keyboard-only and screen-reader navigation do not encounter it. Never fill it during a human staging test.
3. **Deliberate low-score/step-up test:** use staging-only automation to fill the honeypot or submit instantly. With a non-empty test question bank, confirm the proof-of-work finishes first, one plain-text question appears, no accepted answer occurs anywhere in the HTML, and the hidden captcha ID is unchanged. Complete the question using only the keyboard and confirm account creation. A honeypot trip with an empty bank must reject instead.
4. **Wrong answers and budget:** on staging, submit a wrong answer and confirm rejection without account creation. Repeat up to the configured `ALTCHAStepUpMaxAttempts`, then confirm further verification fails closed until the 3600-second window expires. Check that the question and original challenge binding remain intact during allowed retries.
5. **Empty-bank warning:** temporarily use an empty question bank with a deliberately low-score, non-honeypot submission. Confirm the action passes and the captcha log contains `low score, no step-up configured`. Remove the test configuration afterward.
6. **Target-host round trips:** repeat logged-out ordinary edits, URL additions, account creation, page creation if enabled, email/login triggers if enabled, failed CAPTCHAs, expiry, and replay. Check PHP errors and `$wgDebugLogGroups['captcha']`; ALTCHA outcome lines must not contain payloads, answers, telemetry, or IPs.
7. **Additional browsers and assistive technology:** Chromium is covered. Test current Firefox and Safari over HTTPS plus a real keyboard-only and screen-reader pass. Semantic HTML in the sandbox is not a formal accessibility audit.
8. **Production-strength tuning and effectiveness:** the browser CI uses reduced work. Measure solving time, server latency, false step-up rates for humans, and actual abuse outcomes before changing cost/counter/threshold values or relying on question effectiveness. ALTCHA and the heuristic complement, but do not replace, ConfirmEdit rate limits and other abuse controls.
9. **VisualEditor and custom API clients:** standard ConfirmEdit forms and the AuthManager step-up are implemented. API responses supply `id` and `challenge`, but dedicated VisualEditor/custom-API step-up renderers are not included. Add and test them if needed; otherwise disable the relevant CAPTCHA-triggered action for that client rather than bypassing verification.
10. **Strict CSP, OVH caches, and sessions:** test blob workers/styles if strict CSP is enabled; determine how OVH refreshes extension-registry caches and OPcache; and verify any non-default `CaptchaStorageClass` preserves arrays, ID updates, expiry, and one-time clearing semantics. ConfirmEdit's default session store requires cookies.

## FTP deployment on OVH shared hosting

1. **Stage first.** Use a copy of the wiki on the same MediaWiki 1.46.2, ConfirmEdit, and PHP 8.5 versions. Back up files and the database.
2. **Generate the secret locally.** Use a password manager or run `openssl rand -hex 32` on your own computer. Do not generate it in a public web page, commit it, or send it by unencrypted email.
3. **Back up `LocalSettings.php`.** Keep the current `$wgCaptchaClass` value so rollback is immediate.
4. **Upload only the changed 1.0.0→1.1.0 runtime files when upgrading an existing 1.0.0 directory.** Preserve these paths under `extensions/ALTCHA`:

   ```text
   extension.json
   i18n/en.json
   i18n/fi.json
   i18n/qqq.json
   includes/ALTCHA.php
   includes/BehavioralScore.php
   includes/ChallengeService.php
   includes/HTMLALTCHAField.php
   includes/OutcomeLogger.php
   includes/QuestionBank.php
   includes/ScoreDecision.php
   includes/ScorePolicy.php
   includes/StepUpBudget.php
   includes/StepUpState.php
   includes/TelemetryResult.php
   includes/TelemetryService.php
   resources/altcha.min.js
   resources/ext.altcha.css
   resources/ext.altcha.js
   ```

   Nine `includes/` files (`BehavioralScore.php`, `OutcomeLogger.php`, `QuestionBank.php`, `ScoreDecision.php`, `ScorePolicy.php`, `StepUpBudget.php`, `StepUpState.php`, `TelemetryResult.php`, and `TelemetryService.php`) plus `resources/ext.altcha.js` are new since 1.0.0; the other listed files replace existing files. `resources/altcha.min.js` changed during earlier 1.1.0 integration work only to add the ResourceLoader IIFE wrapper around the exact upstream widget; the upstream bundle and all vendored PHP sources were not changed by the step-up feature. Do not upload `tests/`, `.github/`, `node_modules`, caches, or browser results to production. `README.md`, `HANDOFF.md`, and `VENDORED.md` are optional documentation uploads, not runtime requirements. For a fresh installation rather than an upgrade, copy the complete repository instead so the unchanged vendored dependencies are present. FTP binary mode is safe; typical permissions are 755 for directories and 644 for files. Never make files world-writable.
5. **Confirm the uploaded files.** Verify all 19 paths above and the pre-existing `vendor/altcha-org/altcha/src/Altcha.php`. Do not run Composer. Compare `tests/vendored.sha256` locally before upload if provenance verification is required; the checksum manifest itself is a test file and need not be uploaded to production.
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
7. **Optionally tune and configure step-up.** Add only the desired values from the README table. Start with defaults. `ALTCHAQuestions` defaults to an empty bank, which disables step-up questions; add server-side `q`/`a` entries only after choosing accessible, human-answerable questions. `ALTCHAStepUpMaxAttempts` defaults to 5 wrong answers per IP per 3600 seconds. Invalid values intentionally block triggered actions. Do not copy the reduced CI tuning or CI question/answer into production. To review outcomes, configure `$wgDebugLogGroups['captcha']` to a protected log file readable by the wiki administrator; do not expose it publicly.
8. **Refresh caches.** Use the OVH control panel's PHP restart/OPcache option if available. Otherwise wait for the host's OPcache and MediaWiki extension-registry revalidation intervals before testing. Do not repeatedly reupload unchanged files.
9. **Test logged out.** Use incognito/private browsing or log out; sysops and bots can have `skipcaptcha`. Verify the widget appears, solves over HTTPS, and allows exactly one successful submission. Submit without solving and confirm rejection. Wait beyond `ALTCHAExpiry` and confirm an old form fails. Then perform the normal, honeypot, low-score, wrong-answer, and empty-bank staging checks listed above.
10. **Test all enabled triggers.** Try an ordinary edit, an edit adding a new external link, and account creation. Review PHP and captcha-channel logs for `ALTCHA:` entries and safe `passed`/`step-up shown`/`rejected` outcomes. Do not post real payloads, answers, telemetry, or secrets into a public bug report.
11. **Monitor.** Watch failed-CAPTCHA rate limits, PHP errors, user solving time, and server latency. Rotate the secret only with a planned rollout because outstanding challenges will fail.
12. **Promote to production** only after the staging checks pass, repeating the same backup, upload, configuration, cache-refresh, and logged-out tests.

### Rollback to 1.0.0

1. **Back up first.** Save the current `LocalSettings.php` and the complete 1.1.0 `extensions/ALTCHA` directory. Plan a short maintenance window because outstanding step-up forms cannot be completed by 1.0.0.
2. **Restore configuration before code.** Restore the previous `$wgCaptchaClass` and trigger settings. Remove `$wgALTCHAQuestions`, `$wgALTCHAStepUpMaxAttempts`, and `$wgALTCHAScoreThreshold`. If rolling back to a non-ALTCHA captcha, remove `wfLoadExtension( 'ALTCHA' )` and the remaining ALTCHA configuration. If staying on ALTCHA 1.0.0, retain its loading line and secret.
3. **If staying on ALTCHA, restore these nine existing 1.0.0 files from backup:** `extension.json`, `i18n/en.json`, `i18n/fi.json`, `i18n/qqq.json`, `includes/ALTCHA.php`, `includes/ChallengeService.php`, `includes/HTMLALTCHAField.php`, `resources/altcha.min.js`, and `resources/ext.altcha.css`.
4. **After restoring those files, delete only the ten paths added since 1.0.0:** `includes/BehavioralScore.php`, `includes/OutcomeLogger.php`, `includes/QuestionBank.php`, `includes/ScoreDecision.php`, `includes/ScorePolicy.php`, `includes/StepUpBudget.php`, `includes/StepUpState.php`, `includes/TelemetryResult.php`, `includes/TelemetryService.php`, and `resources/ext.altcha.js`. Do not delete the pre-existing vendored PHP library or other unchanged files. If rolling back to a non-ALTCHA captcha, removing the whole `extensions/ALTCHA` directory after configuration restoration is also sufficient.
5. **Refresh extension-registry and OPcache caches**, ask users to reload outstanding forms, and test the restored captcha. Pending 1.1.0 step-up state is intentionally not migrated; affected users must start a fresh form. Hashed step-up budget keys require no database cleanup and expire within the 3600-second window.

Restoring the previous captcha class before deleting code is the important safety step; deleting files while 1.1.0 ALTCHA remains selected can break triggered actions. An unset ALTCHA secret fails closed by design.
