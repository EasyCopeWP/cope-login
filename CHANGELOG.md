# Changelog

All notable changes to **Cope Login** are documented in this file.

## Unreleased (since v1.2.1)

### Features

- **admin,cli:** wire Passwordless, Temporary Access stats/UI, and CLI recovery (`bf932b7`)
- **magic,passkeys:** add Magic Login, temporary access links, and WebAuthn Passkeys (#8, #9) (`31c24fd`)
- **ux:** add sticky top Save header, unsaved badge, Cmd/Ctrl+S, and section jump pills (`478915a`)
- **admin:** add Security, Activity, Live Preview, presets, and blue UI polish (`f37cbdd`)
- **security:** add rate limiting, anti-enumeration, XML-RPC guard, Turnstile, and role redirects (`aa8c01e`)
- **audit,cli:** add login activity log, session termination, and wp cope-login CLI (`533d5ab`)

### Bug Fixes

- **security:** enforce IP lockout and temp-user guard on recovery endpoint (`00ca376`)
- **ci,pcp:** sanitize honeypot probe, document Turnstile service, and stage clean Plugin Check build (`e5d30b4`)
- **ci:** use MARIADB_ALLOW_EMPTY_ROOT_PASSWORD for mariadb 10.11 service (`60f049f`)
- **security,compat:** harden WP 5.2, PHP 8.x, proxy header, and CSS sanitization (`bf93907`)
- **admin:** prevent regular-text border from bleeding inside mk-sec-input-group (`0cada4d`)
- **admin:** fix select vertical alignment, header button height, and dirty tracking (`2030b20`)

### UX & Code Quality

- **wpcs:** bring plugin PHP files into WordPress Coding Standards compliance (`a69cbff`)
- **admin:** refine toggle rows, media upload layout, and spacing uniformity (`9e2956f`)

### Documentation

- **changelog:** update CHANGELOG.md for v1.4.0 (`df0d417`)
- **release:** document v1.3.0 features and changelog (`87eb4fe`)

### CI & Maintenance

- **deploy:** schedule v1.4.0 automatic release for Jan 4 2027 09:00 EAT (`4ded427`)
- **deps:** bump peter-evans/create-pull-request from 7 to 8 (`5ede238`)
- **deps:** bump actions/checkout from 4 to 7 (`d7cda3b`)
- **security:** add Dependabot config, SECURITY.md, and release tag exclusions (`1029d9c`)
- **deploy:** schedule automatic Dec 21 2026 09:00 EAT release (`7462f04`)
- unslop Plugin Check PR comment and add workflow_dispatch release trigger (`eb9661b`)
- **changelog:** add automated CHANGELOG.md generator, release categories, and version/notes release gate (`41d06b4`)
- trigger CI matrix on dev branch pushes (`55e1834`)
- add WPCS, PHPCompatibilityWP, WP integration, and Plugin Check workflows (`54ca3e4`)
- **ci,compat:** align bookmark cookie SameSite with PHP 8.6 and add PHP 7.2-8.6 CI (`811a683`)

### Other Changes

- test,docs(release): prepare v1.4.0 docs and unit/integration tests (`4197dfd`)

## v1.2.1 (2026-12-09)

### Features

- **admin:** update What's New for v1.2.1, unify UI layout, and fix WPCS issues (`a83e34f`)

### Bug Fixes

- **core:** enqueue login styles/fonts via WordPress APIs and satisfy WPCS (`44c4be7`)
- **admin:** validate AJAX slug/redirect saves and isolate media uploaders (`6c0d7e7`)
- **core:** delegate custom login requests to wp-login.php and normalize redirects (`f7dd8b9`)

### Documentation

- **readme:** optimize readme.txt for WordPress.org SEO and match 6 screenshots (`5655f33`)
- **plugin:** update Author URI to https://github.com/copewp (`01e89a5`)
- **readme:** update Tested up to WordPress 7.0 (`ac6dd5b`)

### CI & Maintenance

- **deploy:** automate GitHub Releases with plugin zip and sync .wordpress-org assets (`9d8fc11`)
- **release:** prepare v1.2.1 metadata for WordPress 7.2 and update links (`bdeba31`)

### Other Changes

- **wporg:** add banners, icons, and enhanced screenshots in .wordpress-org (`6998171`)

## v1.2.0 (2026-03-19)

### Features

- Overhaul admin UI with a modern card-based design, AJAX saving, and improved URL status display, while fixing a redirect slug bug. (`620daa6`)

## 1.1.1 (2026-02-14)

### Other Changes

- Release version 1.1.1: Fix PHP warnings and improve UI (`0bdc0cd`)
- 1.1.1 release and tested on WordPress 6.9.1 (`5906d25`)

## 1.1.0 (2026-01-10)

### Other Changes

- 1.1.0-Adds new feature: logo, background, form, and text customization (`f9eaeda`)
- 1.1.0-Adds new feature: logo, background, form, and text customization (`cef2f1c`)
- Add core login page customization (logo, background, form, text) (`01bee6f`)

## 1.0.1 (2026-01-09)

### Other Changes

- Fix deploy (`9354280`)

## 1.0.0 (2026-01-09)

### Other Changes

- Deploy to WordPress.org (`b6597ed`)
- updated readme.txt (`711a133`)
- Update README.md (`a584da3`)
- Fix plugin review issues (Core loading, Sanitization, Naming, I18n) - Removed direct core file inclusions (wp-login.php, template-loader.php) and replaced with custom render methods. - Implemented strict sanitization for $_SERVER['REQUEST_URI'] and nonces. - Renamed classes to Copewp_* to follow naming conventions. - Fixed double rendering issue on the settings page. - Fixed AJAX nonce verification failure in JS. - Corrected I18n string literals and added missing translator comments. - Suppressed PHPCS warnings for valid core hook usage. (`da92a23`)

## v1.0.0 (2025-07-03)

### Other Changes

- Adds settings fields for Login URL and Redirect URL with inline help (`c3a0dde`)
- Updated builds.yml (`06b1f83`)
- Updated ReadMe.txt (`7c499f8`)
- Update build.yml (`d40cd75`)
- Update build.yml (`0975309`)
- Create build.yml (`83538f7`)
- Adds settings fields for Login URL and Redirect URL with inline help (`99df0d1`)
- Added README.md Desc (`f638db4`)
- Ensures clean and responsive layout for settings UI (`9c446ea`)
- Moves all custom styles to admin/css/copewp-admin.css for maintainability (`1635ac4`)
- Adds settings fields for Login URL and Redirect URL with inline help (`8d68e45`)
- Basic funtionality (`5fc1f3c`)
- Added README.md Desc (`cce0351`)
