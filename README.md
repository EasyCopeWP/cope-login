# Cope Login

**Change your WordPress login URL from the default `wp-login.php` or `/wp-admin` to anything you like. This helps protect your site from brute-force attacks and automated login attempts by making your login page harder to find.**

**Documentation:** https://easycopewp.github.io/cope-login/

## Features

- Change your login URL to anything you want (e.g., `https://yourdomain.com/my-login`)
- Prevents use of slugs that already exist as posts, pages, or custom post types
- Only administrators (single site) or super admins (multisite) can change the login URL
- Set a custom redirect if someone tries to access `wp-login.php` or `/wp-admin` while logged out
- Full login page customization: custom logo, background color/gradient/image, glassmorphism blur, button styles, zero-bloat system font stacks, tagline, and footer text
- Live side-by-side customizer preview, 1-click starter presets, and JSON import/export
- Brute-force rate limiting & IP lockouts, CIDR IP allowlist, anti-enumeration (`?author=N`, REST `/wp/v2/users`, generic login errors), XML-RPC auth blocking, Application Passwords guard, Cloudflare Turnstile, and hidden honeypot protection
- Login & security activity audit log plus one-click termination of all other active sessions
- Role-based login/logout redirects and optional smart admin bookmark cookie
- WP-CLI recovery (`wp cope-login status`, `set-slug`, `reset`, `unlock`)
- Tested up to WordPress 7.2 (requires WordPress 5.2+ and PHP 7.2+)

## Installation

1. Upload the plugin files to the `/wp-content/plugins/cope-login` directory, or install the plugin through the WordPress plugins screen directly.
2. Activate the plugin through the 'Plugins' screen in WordPress.
3. Go to **Cope Login** in your WordPress admin menu.
4. Set your desired custom login URL and (optionally) a redirect URL.

## Usage

1. After activating the plugin, find the **Cope Login** menu item in your WordPress admin sidebar.
2. Enter your custom login URL slug (e.g., `my-login`).
3. (Optional) Enter a redirect URL slug for users who try to visit the default login page.
4. Click **Save Changes**.
5. **Important:** Bookmark your new login URL. If you forget this URL, you may not be able to log in to your site.

**Example:**  
If your site is at `https://www.example.com` and you set your login URL to `my-login`, your new login page will be:  
`https://www.example.com/my-login/`

## Multisite Support

- Only network super admins can change the login URL on multisite installations.
- Each site on the network can have its own custom login URL if the plugin is activated per-site.

## Security

- The plugin restricts who can change the login URL (admin or super admin).
- Prevents login slug collisions with existing posts, pages, and custom post types.
- Users visiting the old login page (`wp-login.php`) will be redirected as specified.

## Frequently Asked Questions

### What happens if I forget my custom login URL?

You will not be able to access the login page! Always bookmark your new login page after you set it. If you forget the URL, you may need to disable the plugin via FTP or your hosting file manager.

### Do I need to update my site's Permalinks?

No. This plugin manages the login URL independently. Do not change the Permalinks settings for this purpose.

### Will this plugin conflict with other security plugins?

Cope Login is lightweight and should not conflict with most plugins. However, if you use other plugins that change the login URL, only one should be active at a time.

## Changelog

### 1.4.0

- Added Passwordless Magic Login email links (single-use HMAC-SHA256 tokens, rate-limited, enumeration-safe)
- Added zero-dependency WebAuthn / FIDO2 Passkey authentication (pure-PHP CBOR + OpenSSL `ES256`/`RS256`), profile credential management, per-role passkey policy, single-use recovery codes, and `wp cope-login reset-passkeys`
- Added expiring Temporary Access Links capped at 2 days (48h max) and 1–3 uses with creator & creation count logging, automatic session destruction, and `wp cope-login revoke-temp`

### 1.3.0

- Added brute-force rate limiting, IP lockouts, CIDR allowlist, and lockout email alerts
- Added anti-enumeration (`?author=N`, REST `/wp/v2/users`, generic login errors), XML-RPC auth blocking, and Application Passwords guard
- Added Cloudflare Turnstile and hidden honeypot bot protection
- Added bounded login/security audit log and one-click session termination
- Added role-based login/logout redirects and smart admin bookmark cookie
- Added live customizer preview, starter presets, JSON export/import, `wp cope-login` WP-CLI recovery commands, and removed all third-party font CDNs

### 1.2.1

- Full WordPress core login delegation (Lost Password, Register, Password Reset, Logout, password visibility toggle, and 2FA/security hooks)
- Tested and verified on WordPress 7.2 and PHP 7.2–8.5 (`Requires at least: 5.2`)
- Fixed fresh-activation redirect bug, Google Font enqueuing, AJAX validation errors, and isolated media uploaders
- Unified admin UI/UX across General Settings, Login Page Customization, and What's New

### 1.2.0

- Modern card-based admin UI overhaul with instant AJAX saving and Active Login URL status badge
- Scoped admin assets and glassmorphism login form styling

### 1.1.0

- Added login page customization (logo, background, form, button, typography, and custom text)

### 1.0

- Initial release
- Custom login URL feature
- Admin settings page
- Redirect from wp-login.php
- Slug validation (avoid conflicts with posts/pages)
- Multisite support
- AJAX check for slug availability

## Credits

Developed by [copewp](https://github.com/copewp)

## License

This plugin is open source and distributed under the [GPLv2 or later](https://www.gnu.org/licenses/gpl-2.0.html).