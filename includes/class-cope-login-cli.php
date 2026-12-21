<?php
/**
 * WP-CLI Commands for Cope Login
 *
 * Provides lockout recovery and configuration management via `wp cope-login`.
 *
 * @package Cope_Login
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'WP_CLI' ) && WP_CLI && ! class_exists( 'Copewp_Login_CLI' ) ) {

	/**
	 * Manage Cope Login settings, slugs, and IP lockouts via WP-CLI.
	 */
	class Copewp_Login_CLI {

		/**
		 * Display current Cope Login URLs, lockouts, and hardening status.
		 *
		 * ## EXAMPLES
		 *
		 *     wp cope-login status
		 *
		 * @return void
		 */
		public function status() {
			$slug     = get_option( 'copewp_page_slug', 'login' );
			$slug     = $slug ? $slug : 'login';
			$redirect = get_option( 'copewp_page_redirect', '' );
			if ( '1' === (string) $redirect ) {
				$redirect = '';
			}

			$login_url    = get_option( 'permalink_structure' ) ? trailingslashit( home_url( '/' . $slug ) ) : home_url( '/?' . $slug );
			$redirect_url = '' === $redirect ? home_url( '/' ) : trailingslashit( home_url( '/' . $redirect ) );
			$sec          = Copewp_Login_Security::get_options();
			$lockouts     = Copewp_Login_Security::get_active_lockouts();

			WP_CLI::line( 'Login URL:        ' . $login_url );
			WP_CLI::line( 'Redirect URL:     ' . $redirect_url );
			WP_CLI::line( 'Rate Limiting:    ' . ( ! empty( $sec['enable_rate_limit'] ) ? 'enabled' : 'disabled' ) );
			WP_CLI::line( 'Active Lockouts:  ' . count( $lockouts ) );
			WP_CLI::line( 'Turnstile:        ' . ( Copewp_Login_Security::is_turnstile_active( $sec ) ? 'enabled' : 'disabled' ) );
			WP_CLI::line( 'XML-RPC Guard:    ' . ( ! empty( $sec['disable_xmlrpc_auth'] ) ? 'enabled' : 'disabled' ) );
			WP_CLI::line( 'Magic Login:      ' . ( ! empty( $sec['enable_magic_login'] ) ? 'enabled' : 'disabled' ) );
			WP_CLI::line( 'Passkeys:         ' . ( ! empty( $sec['enable_passkeys'] ) ? 'enabled' : 'disabled' ) );
		}

		/**
		 * Set a new custom login URL slug.
		 *
		 * @subcommand set-slug
		 *
		 * ## OPTIONS
		 *
		 * <slug>
		 * : New custom login slug (lowercase letters, numbers, hyphens).
		 *
		 * ## EXAMPLES
		 *
		 *     wp cope-login set-slug secret-portal
		 *
		 * @param array $args Positional arguments.
		 * @return void
		 */
		public function set_slug( $args ) {
			$raw  = isset( $args[0] ) ? (string) $args[0] : '';
			$slug = sanitize_title_with_dashes( $raw );

			if ( in_array( $slug, array( 'wp-login', 'wp-admin', 'admin', '' ), true ) ) {
				WP_CLI::error( 'Invalid or reserved slug: ' . $raw );
			}

			$post_types = get_post_types( array( 'public' => true ), 'names' );
			unset( $post_types['attachment'], $post_types['revision'] );
			if ( get_page_by_path( $slug, OBJECT, $post_types ) ) {
				WP_CLI::error( 'Slug collides with an existing post, page, or custom post type.' );
			}

			update_option( 'copewp_page_slug', $slug );
			$url = get_option( 'permalink_structure' ) ? trailingslashit( home_url( '/' . $slug ) ) : home_url( '/?' . $slug );
			WP_CLI::success( 'Login URL updated to: ' . $url );
		}

		/**
		 * Reset login slug to "login", clear redirect, and unlock all IPs.
		 *
		 * ## EXAMPLES
		 *
		 *     wp cope-login reset
		 *
		 * @return void
		 */
		public function reset() {
			update_option( 'copewp_page_slug', 'login' );
			update_option( 'copewp_page_redirect', '' );
			Copewp_Login_Security::unlock_ip( 'all' );

			$url = get_option( 'permalink_structure' ) ? trailingslashit( home_url( '/login' ) ) : home_url( '/?login' );
			WP_CLI::success( 'Cope Login reset. Login URL is now: ' . $url );
		}

		/**
		 * Unlock a locked IP address or all locked IPs.
		 *
		 * ## OPTIONS
		 *
		 * [<ip>]
		 * : Specific IP address to unlock.
		 *
		 * [--all]
		 * : Unlock all currently locked IP addresses.
		 *
		 * ## EXAMPLES
		 *
		 *     wp cope-login unlock 203.0.113.10
		 *     wp cope-login unlock --all
		 *
		 * @param array $args       Positional arguments.
		 * @param array $assoc_args Associative flags.
		 * @return void
		 */
		public function unlock( $args, $assoc_args ) {
			if ( ! empty( $assoc_args['all'] ) ) {
				Copewp_Login_Security::unlock_ip( 'all' );
				WP_CLI::success( 'All locked IP addresses have been unlocked.' );
				return;
			}

			$ip = isset( $args[0] ) ? trim( (string) $args[0] ) : '';
			if ( '' === $ip ) {
				WP_CLI::error( 'Provide an IP address or pass --all.' );
			}

			Copewp_Login_Security::unlock_ip( md5( $ip ) );
			WP_CLI::success( 'Unlocked IP: ' . $ip );
		}

		/**
		 * Reset all registered WebAuthn Passkeys for a user account (emergency device recovery).
		 *
		 * @subcommand reset-passkeys
		 *
		 * ## OPTIONS
		 *
		 * <user>
		 * : User ID, login, or email address.
		 *
		 * ## EXAMPLES
		 *
		 *     wp cope-login reset-passkeys admin
		 *
		 * @param array $args Positional arguments.
		 * @return void
		 */
		public function reset_passkeys( $args ) {
			$target = isset( $args[0] ) ? trim( (string) $args[0] ) : '';
			$user   = is_numeric( $target ) ? get_user_by( 'id', (int) $target ) : ( false !== strpos( $target, '@' ) ? get_user_by( 'email', $target ) : get_user_by( 'login', $target ) );
			if ( ! ( $user instanceof WP_User ) ) {
				WP_CLI::error( 'User not found: ' . $target );
			}

			$removed = class_exists( 'Copewp_Login_Passkeys' ) ? Copewp_Login_Passkeys::reset_user_credentials( $user->ID ) : 0;
			WP_CLI::success( sprintf( 'Removed %d Passkey(s) for user %s (ID %d).', $removed, $user->user_login, $user->ID ) );
		}

		/**
		 * Revoke a temporary access link (or all temporary access links).
		 *
		 * @subcommand revoke-temp
		 *
		 * ## OPTIONS
		 *
		 * [<link_id>]
		 * : Temporary access link ID (e.g. tmp_abc123).
		 *
		 * [--all]
		 * : Revoke all temporary access links.
		 *
		 * ## EXAMPLES
		 *
		 *     wp cope-login revoke-temp --all
		 *
		 * @param array $args       Positional arguments.
		 * @param array $assoc_args Associative flags.
		 * @return void
		 */
		public function revoke_temp( $args, $assoc_args ) {
			if ( ! class_exists( 'Copewp_Login_Magic' ) ) {
				WP_CLI::error( 'Magic access module not loaded.' );
			}
			$magic = new Copewp_Login_Magic();
			$links = Copewp_Login_Magic::get_temp_links();

			if ( ! empty( $assoc_args['all'] ) ) {
				$count = 0;
				foreach ( array_keys( $links ) as $id ) {
					if ( $magic->revoke_temp_link( $id ) ) {
						++$count;
					}
				}
				WP_CLI::success( sprintf( 'Revoked %d temporary access link(s).', $count ) );
				return;
			}

			$link_id = isset( $args[0] ) ? sanitize_key( (string) $args[0] ) : '';
			if ( '' === $link_id || ! $magic->revoke_temp_link( $link_id ) ) {
				WP_CLI::error( 'Temporary access link not found: ' . $link_id );
			}
			WP_CLI::success( 'Revoked temporary access link: ' . $link_id );
		}
	}

	WP_CLI::add_command( 'cope-login', 'Copewp_Login_CLI' );
}
