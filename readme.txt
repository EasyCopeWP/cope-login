=== Cope Login ===
Contributors: copewp
Tags: hide login, custom login, login customizer, passkeys, security
Requires at least: 5.2
Requires PHP: 7.2
Stable tag: 1.4.0
Tested up to: 7.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Hide wp-login.php, change your WordPress login URL, redirect /wp-admin, and customize your login page with custom logo, background, and glass styling.

== Description ==

**Cope Login** is a lightweight WordPress security and login customizer plugin that lets you **hide `wp-login.php`**, **change your WordPress login URL** (e.g. `https://yourdomain.com/my-login/`), redirect unauthorized `/wp-admin` traffic, and **design a branded WordPress login page**—with zero edits to core files or `.htaccess`.

Stop automated bots, credential stuffing, and brute-force login scanners from hammering your default `wp-login.php` and `wp-register.php` endpoints while giving your team or clients a polished, fast-loading sign-in experience.

### Hide & Change Your WordPress Login URL

* **Custom Login URL Slug:** Rename `wp-login.php` to any slug you want (e.g., `/portal/`, `/team-login/`, `/my-login/`).
* **Smart Redirect Protection:** Redirect anyone visiting `wp-login.php`, `wp-register.php`, or logged-out `/wp-admin/` URLs to your homepage or any custom redirect page slug.
* **Real-Time Slug Conflict Validation:** Automatically blocks reserved WordPress slugs (`wp-admin`, `admin`, `wp-login`) and checks existing posts, pages, and custom post types via AJAX so your site routes never collide.
* **Works With Any Permalink Structure:** Supports both pretty permalinks and plain query-string permalinks without modifying `.htaccess` or rewrite rules.
* **Full Core Login Delegation:** Lost Password, Password Reset, User Registration, Logout, password visibility toggle, and language switching all work natively at your custom login URL.

### Custom Login Page Designer (No Code Required)

* **Custom Login Logo:** Upload your brand logo (PNG, JPG, SVG), set custom width and height, toggle center/left alignment, and customize the logo link URL and hover text.
* **Background Color, Gradients & Images:** Choose a solid color, a two-color directional CSS gradient, or a full-screen background image.
* **Glassmorphism & Form Styling:** Adjust form width, background/border/text colors, background opacity, and backdrop blur (`backdrop-filter`) plus box shadow depth and entrance animations.
* **Custom Login Button:** Customize button label text (e.g., *Sign In* or *Access Portal*), normal/hover/text colors, font size, border radius, padding, and full-width layout.
* **Zero-Bloat System Typography & Live Preview:** Choose crisp native system font stacks (no third-party font CDNs), preview changes live side-by-side, apply 1-click starter presets, and export/import settings JSON.
* **Brute-Force Rate Limiting & Hardening:** Throttle failed login attempts with configurable IP lockouts, allowlists, anti-enumeration (`?author=N`, REST `/wp/v2/users`, generic login errors), XML-RPC auth blocking, Cloudflare Turnstile, and hidden honeypot defense.
* **Activity Log, Sessions & Role Redirects:** Audit recent logins and blocked probes, terminate active sessions site-wide, map per-role login/logout redirects, and recover slugs via `wp cope-login` WP-CLI commands.

### Passwordless Magic Login, WebAuthn Passkeys & Temporary Access

* **Passwordless Magic Login Links:** Let users sign in via one-time, time-limited HMAC-SHA256 email links without entering a password—rate-limited and enumeration-safe (`?action=copewp_magic`).
* **WebAuthn / FIDO2 Passkeys:** Native Touch ID, Face ID, Windows Hello, and security key authentication powered by zero-dependency pure-PHP OpenSSL (`ES256`/`RS256`), profile passkey management, optional per-role enforcement, single-use recovery codes, and `wp cope-login reset-passkeys` recovery.
* **Expiring Temporary Access Links:** Issue scoped WordPress support/agency login links capped at **2 days (48 hours)** max validity and **1–3 uses** (with creator & cumulative creation log), automatic expiry session termination, one-click revocation, and password/Passkey lockdown.

### Built for Performance, Security & Multisite

* **Strict Asset Scoping:** Admin scripts and styles load only on the Cope Login settings screen—zero frontend bloat.
* **Role-Restricted Settings:** Only site administrators (single site) or network super admins (Multisite) can change login URLs or styling.
* **Instant AJAX Settings UI:** Modern card-based settings page with one-click login URL copy and instant saves without page reloads.
* **Clean Uninstall:** Removes all plugin options cleanly when uninstalled.

### Quick Setup & Usage

1. Go to **Cope Login** in your WordPress admin sidebar.
2. Enter your custom **Login URL** slug (for example, `my-login`).
3. *(Optional)* Enter a **Redirect URL** slug for visitors hitting `wp-login.php` or logged-out `/wp-admin/`. Leave blank to redirect to your homepage.
4. *(Optional)* Open the **Login Page Customization** tab to upload your logo and style your login form.
5. Click **Save Changes** and **bookmark your new login URL** immediately.

Full documentation and WP-CLI guides: [https://easycopewp.github.io/cope-login/](https://easycopewp.github.io/cope-login/)

== Installation ==

1. Upload the `cope-login` folder to `/wp-content/plugins/cope-login/`, or install **Cope Login** directly from **Plugins → Add New** in WordPress.
2. Activate the plugin through the **Plugins** screen.
3. Open **Cope Login** in your WordPress admin menu.
4. Set your custom login URL slug, optional redirect slug, and login page design, then save and bookmark your new URL.

== Frequently Asked Questions ==

= How do I hide wp-login.php and change my WordPress login URL? =

After activating Cope Login, go to **Cope Login** in your WordPress admin sidebar, enter any unique slug (such as `my-login`), and click **Save Changes**. Your login page moves to `https://yourdomain.com/my-login/`, while `wp-login.php` and logged-out `/wp-admin/` requests redirect to your chosen destination.

= What happens if I forget my custom login URL? =

You will not be able to reach the login screen. Always bookmark your new login URL after saving. If you ever get locked out, rename or delete the `/wp-content/plugins/cope-login/` folder via FTP, SFTP, or your hosting File Manager (or deactivate it via WP-CLI: `wp plugin deactivate cope-login`).

= Does Cope Login work with 2FA, WooCommerce, and other security plugins? =

Yes. Cope Login delegates login requests through WordPress core `wp-login.php` and preserves standard login hooks (`login_form`, `login_redirect`, `login_init`, `login_errors`), so two-factor authentication (2FA), CAPTCHA/Turnstile, role-redirect, and WooCommerce plugins remain compatible. Only avoid running another plugin that also renames the login URL at the same time.

= Can I customize the WordPress login logo, background, and button without CSS? =

Yes. Open **Cope Login → Login Page Customization** to upload a custom logo, set a solid/gradient/image background, enable glassmorphism blur, style the login button, select fonts, and add custom tagline or footer text.

= Do I need to update my site's Permalinks or .htaccess? =

No. Cope Login handles the custom login route independently without changing WordPress Permalinks or editing `.htaccess` or core files.

= Does it support WordPress Multisite? =

Yes. On Multisite networks, only network super admins can modify the login URL settings, and each site can configure its own custom login slug when activated per site.

== Screenshots ==

1. General Settings — Active Login URL badge with one-click copy, conflict-checked login slug, and custom redirect configuration.
2. Security & Passwordless Login — Magic Login emails, WebAuthn Passkeys, per-role Passkey policy pills, Cloudflare Turnstile, and honeypot defense.
3. Activity & Temporary Access Links — Temporary expiring links (48h max, 1–3 uses) with creator tracking, history log, and emergency session control.
4. Login Page Customizer & Live Preview — 1-click starter presets, JSON export/import, glassmorphism styling, and native zero-CDN system fonts.
5. Custom WordPress Login Screen — Branded login portal with Touch ID/Face ID/hardware Passkey sign-in, Magic Login link, and recovery fallback.
6. User Profile Passkeys & Recovery Codes — Self-service Passkey registration, device timestamps, and 8 single-use hashed recovery codes.

== Changelog ==

= 1.4.0 =
* **Passwordless Magic Login Links**: One-time, configurable-TTL HMAC-SHA256 email login links with per-IP/identifier rate limiting and zero account enumeration (`?action=copewp_magic`).
* **WebAuthn / FIDO2 Passkey Authentication**: Zero-dependency pure-PHP CBOR & OpenSSL (`ES256`/`RS256`) passkey sign-in and enrollment for Touch ID, Face ID, Windows Hello, and hardware keys, including profile device management, per-role passkey enforcement, single-use recovery codes (`?action=copewp_recovery`), and `wp cope-login reset-passkeys`.
* **Temporary Expiring Access Links**: Generate scoped, password-locked support links under *Activity & Sessions* capped at 2 days (48 hours max) and 1–3 uses, tracking total creations and creator identity (`Created By` + history log) with automatic session destruction and WP-CLI revocation (`wp cope-login revoke-temp`).

= 1.3.0 =
* **Brute-Force Rate Limiting & IP Lockouts**: Configurable failed-attempt thresholds, tracking window, lockout duration, CIDR IP allowlists, admin email alerts, and one-click admin/WP-CLI unlocking.
* **Anti-Enumeration & Endpoint Hardening**: Optional generic login errors, `?author=N` scan blocking, unauthenticated REST `/wp/v2/users` restriction, XML-RPC authentication blocking, and Application Passwords disable toggle.
* **Bot Protection**: Cloudflare Turnstile (`siteverify`) integration and zero-config hidden honeypot field across Login, Lost Password, and Registration forms.
* **Activity Log & Session Control**: Bounded login/security audit log with event filtering and one-click termination of all other active user sessions.
* **Role-Based Redirects & Smart Bookmark Cookie**: Route users by role on login/logout and optionally let previously authenticated browsers reach the login URL from `/wp-admin/`.
* **Live Preview, Presets, JSON Backup & WP-CLI**: Real-time customizer preview, 1-click presets, JSON import/export, `wp cope-login` CLI recovery commands, zero third-party fonts, and Enterprise Command Center UI polish.

= 1.2.1 =
* **Full Core Login Delegation**: Custom login URLs now delegate to WordPress core `wp-login.php`, restoring native support for Lost Password, Registration, Password Reset, Logout, password visibility toggle, and 2FA/security plugin hooks.
* **WordPress 7.2 & PHP 8.5 Compatibility**: Tested on WordPress 7.2 and PHP 7.2–8.5, updated `Requires at least` to 5.2, and improved WPCS compliance (proper style/font enqueuing, translators comments, sanitization, and clean uninstall).
* **Bug Fixes**: Fixed the fresh-activation redirect slug (`1`) bug, fixed Google Font `@import` URL entity encoding, prevented redirect loops, surfaced slug/redirect errors in AJAX saves, and isolated Logo/Background media uploaders.
* **UI Uniformity**: Unified General Settings and Customization layouts, fixed compact unit suffix alignment, improved color picker/range/input consistency, and updated the What's New screen.

= 1.2.0 =
* **Premium UI Overhaul**: Complete redesign of the admin settings with a modern, card-based interface.
* **AJAX Saving**: Settings now save instantly without page reloads for a smoother workflow.
* **Redesigned Status Badge**: New technical view for the Active Login URL with one-click copy feedback.
* **Improved Scoping**: Optimized asset loading to ensure plugin files only load on the settings page.
* **Bug Fix**: Resolved an issue where redirect slugs would occasionally save as "1".
* **Better UX**: Switched to a more readable vertical-form layout for all configuration options.

= 1.1.1 =
* **Fix**: Resolved "Undefined array key" PHP warnings by ensuring all default settings are properly initialized.
* **Fix**: Corrected logic to ensure default styling (fonts, colors, shadows) is applied even when no custom settings are saved.
* **Enhancement**: Refined login button styling to match standard WordPress dimensions (34px height) while maintaining a modern, professional look.
* **Enhancement**: Improved layout spacing by adding a 16px vertical gap between the password field and the "Remember Me" section.
* **Enhancement**: Added micro-animations (smooth transition, subtle lift on hover) to the login button for a better user experience.
* **Tweak**: Updated default button border-radius to 3px and font size to 13px for consistency with WordPress core.

= 1.1.0 =
* Added core login page customization:
  - Upload a custom logo with optional homepage link.
  - Set background color or upload a background image.
  - Customize login form fields and button styles.
  - Add a custom tagline above the form and footer text.
* New "Login Page Customization" tab in admin settings.
* Dynamic CSS enqueued on login page based on saved settings.
* Filters added for logo URL, hover title, and custom login messages.

= 1.0.0 =
* Initial release

== Upgrade Notice ==

= 1.4.0 =
Adds passwordless Magic Login links, WebAuthn/FIDO2 Passkeys (Face ID, Touch ID, Windows Hello, hardware keys) with per-role enforcement and recovery codes, plus expiring Temporary Access Links—with zero third-party libraries.

= 1.3.0 =
Major security & UX update: adds brute-force rate limiting, anti-enumeration, XML-RPC guard, Cloudflare Turnstile, audit logging, role redirects, live customizer preview, JSON backup, and WP-CLI recovery—with zero third-party fonts.

= 1.2.1 =
Adds full WordPress 7.2 compatibility, native core login flow support (Lost Password, Register, 2FA hooks), UI uniformity improvements, and bug fixes for AJAX saving and media uploaders.

= 1.2.0 =
Major UI overhaul! Enjoy a faster, more modern settings experience with AJAX saves and a premium new look.

= 1.1.0 =
Added core login page customization options for logo, background, form styles, and custom text. Update to personalize your login page easily.

= 1.0.0 =
Initial release — customize your login URL and protect your login page.

== External Services ==

This plugin optionally connects to **Cloudflare Turnstile** solely when an administrator explicitly enables Cloudflare Turnstile protection and enters their Site Key and Secret Key under *Cope Login → Security*.

* **When used:** On login, lost-password, and registration pages only while Turnstile is enabled, the plugin loads Cloudflare Turnstile's verification widget script (`https://challenges.cloudflare.com/turnstile/v0/api.js`) and verifies the challenge response server-side against Cloudflare's Siteverify API (`https://challenges.cloudflare.com/turnstile/v0/siteverify`).
* **Data transmitted:** The Turnstile verification token, configured secret key, and visitor IP address for anti-bot challenge verification.
* **Service policies:** Provided by Cloudflare, Inc. — [Cloudflare Terms of Use](https://www.cloudflare.com/terms/) and [Cloudflare Privacy Policy](https://www.cloudflare.com/privacypolicy/).

== Credits ==

Developed by [copewp](https://github.com/copewp)

== License ==

This plugin is licensed under the [GPLv2 or later](https://www.gnu.org/licenses/gpl-2.0.html).