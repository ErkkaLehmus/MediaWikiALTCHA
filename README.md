# ALTCHA for MediaWiki ConfirmEdit

A self-contained MediaWiki extension that adds the official ALTCHA proof-of-work widget as a ConfirmEdit CAPTCHA. Challenges are created and verified on the wiki server; the widget, translations, and PHP library are vendored. No CDN, external challenge service, Composer command, or runtime network API is used.

## AI assistance disclosure

The extension, tests, CI tooling, and documentation were generated with AI assistance, initially on **2026-12-28 UTC** and expanded through **2026-12-30 UTC**. They are an unreviewed candidate, **not human-approved or production-validated software**.

- **Tool and model:** the work was performed by Vibe Code, an asynchronous software-engineering agent, using the model identifier `mistral-5-0-flash`.
- **AI-authored material:** the AI proposed the architecture and current ALTCHA v2 design; wrote the extension PHP, configuration, English/Finnish/qqq messages, captcha-channel logging, behavioral telemetry and scoring, server-side step-up questions and per-IP budgets, standalone and integration tests, browser tests, GitHub Actions workflow, and documentation; added the widget's ResourceLoader wrapper and separate telemetry wrapper; and created the commits, branch, and pull-request text. Its design choices and implementation may contain mistakes and have not been independently vetted.
- **Third-party material:** the official ALTCHA widget 3.9.2 and PHP library 2.5.0 are human-authored open-source projects. The PHP library is copied unmodified. The widget's upstream bundle is unmodified inside an AI-added, invoked IIFE wrapper required to prevent variable collisions in MediaWiki ResourceLoader. The AI did not write the minified widget logic or vendored PHP library and does not claim authorship of them. MediaWiki and ConfirmEdit were used as references, not vendored. Licenses, both widget hashes, and exact provenance are in [VENDORED.md](VENDORED.md).
- **References used:** public ALTCHA documentation, ConfirmEdit `REL1_46` at commit `781de2484ece9414f4b21f2c20d4289b58843579`, and MediaWiki 1.46.2 at commit `d0d9a283f219a1c9487754dc96598080a4a4e30a`, including its registration schema and form/authentication APIs.
- **Actions performed:** the AI retrieved public sources, created local files, ran the checks below, and committed/pushed the branch and opened the draft PR at the user's request. It did not access a production wiki, OVH account, FTP server, or production secret, and did not deploy anything to production.
- **Checks actually run:** 63 PHP files passed `php -l`; the original 10 standalone tests, 10 telemetry tests, and 6 step-up tests passed on a prebuilt `fukumen/static-php-cli` PHP 8.5.14 CLI binary using StaticPHP 3.0.2, including reruns with `E_ALL`; all 43 vendored classes/interfaces/enums and 47 vendored-file checksums passed; captcha-channel logging and telemetry-wrapper smoke checks passed; the manifest passed MediaWiki 1.46.2's schema; and the widget passed syntax, wrapper-collision, and upstream-checksum checks. A clean temporary MediaWiki 1.46.2/ConfirmEdit installation passed seven maintenance integration groups on PHP 8.5.8. Three Playwright 1.66.1 Chromium tests passed: an anonymous edit with replay rejection, account creation through AuthManager, and a honeypot-triggered plain-text step-up whose correct answer completed account creation while preserving the captcha ID and keeping the answer out of the HTML. These checks used the sandbox, not the target host.
- **Checks not performed:** no human code review or independent security audit; no Firefox or Safari test; no production-strength proof-of-work timing, behavioral-scoring effectiveness, or step-up question effectiveness measurement (sandbox tuning is deliberately reduced); no VisualEditor or custom step-up API integration test; no strict-CSP, formal accessibility, privacy, load, OVH, FTP, or production test. Passing these checks is not proof that the extension is secure, accessible, effective against bots, or compatible.
- **Runtime involvement:** no AI model or AI service is called by the extension at runtime. Captchas are processed only by MediaWiki/PHP and the vendored JavaScript.
- **Required human review:** inspect the diff and vendored checksums, review the Finnish wording with a fluent speaker, run the tests yourself, protect the secret, and complete the staging and rollback steps in [HANDOFF.md](HANDOFF.md) before considering production use. No human review or post-generation human modification is recorded in the repository at the time of this disclosure.

## Requirements

- MediaWiki 1.46.2 or later
- ConfirmEdit (the REL1_46 implementation)
- 64-bit PHP 8.5 or later; **tested on PHP 8.5.14 and 8.5.8**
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
$wgALTCHAScoreThreshold = 0.5;
$wgALTCHAQuestions = [
	[ 'q' => 'What is the capital of Finland?', 'a' => [ 'Helsinki', 'Helsingfors' ] ],
];
$wgALTCHAStepUpMaxAttempts = 5;
```

| Setting | Default | Allowed range | Purpose |
| --- | ---: | --- | --- |
| `ALTCHAExpiry` | 300 | 1–604800 | Signed challenge lifetime in seconds |
| `ALTCHACost` | 5000 | 1–1000000 | PBKDF2-SHA256 iterations per counter |
| `ALTCHAMinCounter` | 5000 | 0–4294967295 | Minimum deterministic solution counter |
| `ALTCHAMaxCounter` | 10000 | minimum–4294967295 | Maximum deterministic solution counter |
| `ALTCHAMaxPayloadLength` | 16384 | 1024–65536 | Maximum Base64 payload bytes accepted |
| `ALTCHAScoreThreshold` | 0.5 | 0.0–1.0 | Behavioral score below which step-up is considered |
| `ALTCHAQuestions` | `[]` | List of `q`/`a` entries; question 1–500 bytes, non-empty answer list with 1–200 bytes per answer | Optional server-side step-up bank; empty disables questions |
| `ALTCHAStepUpMaxAttempts` | 5 | 1–100 | Wrong step-up answers allowed per IP in a fixed 3600-second window |

Higher cost and counter values increase browser work. Cost also increases server verification work. Invalid values fail closed rather than silently falling back. Changing the secret or tuning can invalidate challenges already displayed. Question text and accepted answers are configuration secrets in the sense that answers must never be rendered into client HTML; use simple, accessible, human-answerable questions rather than high-value secrets. Answers are trimmed and compared case-insensitively with Unicode case folding, while diacritics must match.

## Security and implementation notes

- Uses ALTCHA's current v2 format with `PBKDF2/SHA-256` proof-of-work and an HMAC-SHA256 challenge signature.
- The official PHP verifier uses `hash_equals` for signature comparison. The extension also uses `hash_equals` to bind the payload to the exact challenge stored under ConfirmEdit's one-time captcha ID.
- ConfirmEdit clears the captcha ID after a final pass or rejection, preventing replay through the same form session. While a step-up answer is pending or incorrect, the extension deliberately retains the same ID and signed challenge so the answer stays bound to the original proof-of-work; expiry and signature checks still apply.
- Payloads are size-limited and checked for canonical Base64, JSON depth, exact fields, types, hexadecimal encoding, algorithm, cost, counter range, key lengths, and expiry before verification.
- An unset secret, invalid configuration, malformed payload, expired challenge, or verification exception fails closed. Safe reason codes are written through `wfDebugLog( 'captcha', ... )`, together with ConfirmEdit's captcha-channel lines; secrets and payloads are not logged.
- Challenges are embedded directly in the form, so no challenge HTTP endpoint is necessary.
- There is deliberately no non-JavaScript bypass.

## Behavioral scoring on account creation

Account-creation forms always include behavioral scoring; other ConfirmEdit triggers retain their existing PoW-only behavior. Our separate `resources/ext.altcha.js` wrapper collects only interaction counts and timings: render-to-submit time, PoW solve duration, mousemove/focus/keydown counts, and whether the fixed `altcha_website` honeypot was filled. The honeypot is CSS-offscreen, `aria-hidden`, and removed from keyboard navigation. The wrapper never serializes keystroke content, honeypot content, other field values, IP addresses, or a client-computed score. The JSON telemetry is limited to 1024 bytes.

Telemetry contains the one-time captcha ID and challenge signature. The server checks both with `hash_equals` against the stored challenge before computing a deterministic score from 0 to 1. Missing, malformed, oversized, or cross-session telemetry fails closed. Mouse and keyboard interaction are equivalent signals, so keyboard-only users are not penalized for having no mousemove events. This deterministic heuristic is not a machine-learning or bot-detection guarantee.

If the score is below `ALTCHAScoreThreshold` and `ALTCHAQuestions` is non-empty, the accepted proof-of-work is followed by one randomly selected plain-text question. The question is keyboard operable and screen-reader friendly; accepted answers remain server-side and are never included in public question/state output. The same captcha ID is retained while the answer is pending or incorrect, and the original signed challenge's expiry is enforced. A correct answer completes verification; an incorrect answer can be retried within the budget.

Wrong step-up answers are counted per IP in MediaWiki's main object stash under a hashed key for a fixed 3600-second window. `ALTCHAStepUpMaxAttempts` defaults to 5; once the budget is exhausted, verification fails closed until the window expires. If a low score occurs with an empty question bank, the user passes and the log contains the prominent warning `low score, no step-up configured`. A filled honeypot is the exception: it scores zero and rejects even when no question bank is configured.

Every verification writes one safe outcome line (`passed`, `step-up shown`, or `rejected`) with its score (or `na` when no score could be computed). Secrets, payloads, telemetry contents, honeypot contents, answers, and IP addresses are not logged in ALTCHA outcome lines. ConfirmEdit's own captcha-channel display/submission lines can contain IP addresses; correlate events by timestamp rather than adding IPs to ALTCHA's lines.

## Tests without a wiki

No Composer, PHPUnit, MediaWiki installation, network access, or wiki database is needed for the baseline suite:

```bash
php tests/verify.php
tests/run.sh
```

`tests/run.sh` lints every PHP file, runs the original verification, captcha-channel logging, telemetry, step-up, and vendored-class checks, parses the widget with a conflicting top-level `$` declaration, verifies the upstream widget hash and all vendored-file checksums, and validates JSON/i18n and the manifest when `MEDIAWIKI_SCHEMA` is set. The step-up tests cover exact/trimmed/Unicode-case-insensitive answers, wrong answers, diacritic preservation, invalid banks, answer non-disclosure, challenge signatures, and over-budget fail-closed behavior. To select specific binaries:

```bash
PHP_BIN=/path/to/php-8.5 NODE_BIN=/path/to/node MEDIAWIKI_SCHEMA=/path/to/extension.schema.v2.json tests/run.sh
```

The standalone suite generates and solves real signed challenges, then checks valid, wrong-secret, malformed, tampered, expired, missing-secret, oversized, structurally invalid, and session-mismatched payloads. It also independently checks the HMAC-SHA256 signature and PBKDF2 result.

## Temporary-wiki and browser tests

GitHub Actions has a baseline job and a separate job that provisions a disposable MediaWiki 1.46.2 installation with SQLite, pinned ConfirmEdit, and this extension. The second job runs maintenance integration checks and three real Chromium tests: an anonymous edit with replay rejection, account creation through AuthManager, and a honeypot-triggered step-up with answer non-disclosure, captcha-ID binding, and successful correct-answer completion. See [`.github/workflows/ci.yml`](.github/workflows/ci.yml); no production wiki or secret is used.

The same checks can be run without installing a persistent local wiki. The installer requires PHP 8.5 with MediaWiki's required extensions, curl, git, and tar:

```bash
MW_ROOT=/tmp/mediawiki-altcha PHP_BIN=/path/to/php-8.5 tests/ci/install-mediawiki.sh
MW_INSTALL_PATH=/tmp/mediawiki-altcha /path/to/php-8.5 \
  /tmp/mediawiki-altcha/maintenance/run.php \
  /tmp/mediawiki-altcha/extensions/ALTCHA/tests/mediawiki-integration.php
```

For the browser tests, use Node.js 22 and install the pinned Playwright dependency and Chromium:

```bash
cd tests/browser
npm ci
npx playwright install --with-deps chromium
MW_INSTALL_PATH=/tmp/mediawiki-altcha PHP_BIN=/path/to/php-8.5 npx playwright test
```

Playwright starts PHP's server only on `127.0.0.1:4000`. The installer uses test-only credentials and reduced proof-of-work settings (`cost = 2`, counters `1–3`) so browser tests are fast; these are not production settings. Browser system-package installation may require administrator privileges on a local machine.

## Scope

Standard ConfirmEdit edit, URL-addition, account-creation, page-creation, email, and login-trigger forms use the same captcha class. API responses include a fresh challenge and captcha ID; custom API/VisualEditor clients must render that challenge with the vendored widget and return the ID and payload. Account-creation clients must also return valid telemetry bound to that ID and challenge. The interactive step-up question is implemented for the standard AuthManager account-creation form; a dedicated VisualEditor or custom-API step-up flow is not included and must fail closed rather than bypass a required question. Chromium edit, account-creation, and step-up flows are tested; see `HANDOFF.md` for remaining cross-browser, strict-CSP, target-host, and staging items.

Vendored versions and provenance are listed in [VENDORED.md](VENDORED.md).
