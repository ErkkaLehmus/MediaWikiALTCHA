# Vendored dependencies

All runtime dependencies are included in this repository. MediaWiki's extension registry autoloads `AltchaOrg\Altcha\` directly from `vendor/altcha-org/altcha/src`; Composer is not executed on the host.

## ALTCHA widget 3.9.2

- Upstream: https://github.com/altcha-org/altcha
- Release tag: `v3.9.2`
- Commit: `a41951064e07f71f9a1829aeba57171d36ea0784`
- npm package: `altcha@3.9.2`
- npm tarball SHA-1: `7905639441974e0899946c3d0e448f7464d2df05`
- npm tarball integrity: `sha512-zF6e/qYxk4X8DvMmifFIG8ah6ZFNg/9861K9YGEqKL3/bKQCFSaU4JBwJ4JktIUmN4YUnOW1NvMiKdd8qC0MDA==`
- Source file: `dist/main/altcha.i18n.min.js`
- Upstream bundle SHA-256: `fb841e8cf508e274fb4cfc8c895163db7dde8b828e8d6c95bf86797aa341defb`
- Vendored file SHA-256: `24f3a20aff26fde5498ca06278cd2630bc862802d8c4de63a2680d8fae0587f2`
- License: MIT; see `resources/ALTCHA-WIDGET-LICENSE.txt`

The exact upstream bundle can be recovered from `resources/altcha.min.js` by removing the invoked IIFE wrapper and surrounding newlines; no widget logic was changed. The wrapper is `;( function () { ... }() );`. It scopes top-level declarations, including `$`, because MediaWiki ResourceLoader combines module files and another module's `$` otherwise causes a syntax error. `tests/widget-smoke.cjs` removes the exact wrapper, restores the upstream trailing newline, verifies the upstream SHA-256 above, and parses the wrapped file alongside a conflicting top-level `$` declaration. `tests/vendored.sha256` pins the complete wrapped file.

The full i18n bundle is used so the official widget works locally in English, Finnish, and its other bundled languages. It has no import-time CDN or external script dependency.

## ALTCHA PHP library 2.5.0

- Upstream: https://github.com/altcha-org/altcha-lib-php
- Release tag: `v2.5.0`
- Commit: `c7859e62d44f55ca5c1abcfbe0585a7184e9cc66`
- Package: `altcha-org/altcha`
- The complete upstream `src` directory, `composer.json`, and `LICENSE.txt` are copied unmodified under `vendor/altcha-org/altcha`.
- License: MIT; see `vendor/altcha-org/altcha/LICENSE.txt`

This extension uses only the v2 challenge, payload, PBKDF2, and solution-verification APIs. Optional upstream Argon2id, Scrypt, Sentinel, and v1 APIs are vendored for completeness but are not called; their optional extensions and remote services are therefore not runtime requirements.

## Reference sources (not vendored)

- ConfirmEdit `REL1_46`, commit `781de2484ece9414f4b21f2c20d4289b58843579`, used for `SimpleCaptcha`, ReCaptchaNoCaptcha, Turnstile, FancyCaptcha, and AuthManager integration patterns. The reproducible temporary-wiki installer pins exact-era commit `4ca8563176defdbdfe37019d716275cdba424258`.
- MediaWiki `1.46.2`, commit `d0d9a283f219a1c9487754dc96598080a4a4e30a`, used for the registration schema and core form/authentication API checks. The temporary-wiki installer uses the official release archive with SHA-256 `8f7f937f8bbc1acd4cef1c5362a95f248dcd242020f2588798eb2f73ac2e69ba`.
- ALTCHA documentation: https://altcha.org/docs/integration/server/ and https://altcha.org/docs/integration/widget/
