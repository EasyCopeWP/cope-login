<?php
/**
 * Audit Log and Session Management for Cope Login
 *
 * Records bounded login/security events and handles admin session termination.
 *
 * @package Cope_Login
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Copewp_Login_Audit' ) ) {

	/**
	 * Class Copewp_Login_Audit
	 */
	class Copewp_Login_Audit {

		/**
		 * Option key storing bounded audit events.
		 *
		 * @var string
		 */
		const OPTION_KEY = 'cope_login_audit_log';

		/**
		 * Maximum number of stored events.
		 *
		 * @var int
		 */
		const MAX_ENTRIES = 200;

		/**
		 * Record a security or authentication event.
		 *
		 * @param string $event    Event type (success, failed, lockout, bot_blocked, wp_login_blocked, xmlrpc_blocked).
		 * @param string $username Username or identifier.
		 * @param string $ip       Client IP address.
		 * @return void
		 */
		public function log( $event, $username = '', $ip = '' ) {
			$sec_opts = class_exists( 'Copewp_Login_Security' ) ? Copewp_Login_Security::get_options() : array();
			if ( isset( $sec_opts['enable_audit_log'] ) && empty( $sec_opts['enable_audit_log'] ) ) {
				return;
			}

			$logs = $this->get_raw_logs();
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated
			$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

			array_unshift(
				$logs,
				array(
					'time'     => time(),
					'event'    => sanitize_key( (string) $event ),
					'username' => sanitize_text_field( substr( (string) $username, 0, 100 ) ),
					'ip'       => sanitize_text_field( (string) $ip ),
					'ua'       => substr( $ua, 0, 160 ),
				)
			);

			$retention_days = isset( $sec_opts['audit_retention_days'] ) ? max( 1, (int) $sec_opts['audit_retention_days'] ) : 30;
			$cutoff         = time() - ( $retention_days * DAY_IN_SECONDS );
			$logs           = array_values(
				array_filter(
					$logs,
					function ( $entry ) use ( $cutoff ) {
						return isset( $entry['time'] ) && (int) $entry['time'] >= $cutoff;
					}
				)
			);

			if ( count( $logs ) > self::MAX_ENTRIES ) {
				$logs = array_slice( $logs, 0, self::MAX_ENTRIES );
			}

			update_option( self::OPTION_KEY, $logs, false );
		}

		/**
		 * Fetch stored audit logs with optional event filter.
		 *
		 * @param string $event_filter Optional event type filter.
		 * @param int    $limit        Max rows to return.
		 * @return array
		 */
		public function get_logs( $event_filter = '', $limit = 100 ) {
			$logs = $this->get_raw_logs();

			if ( '' !== $event_filter && 'all' !== $event_filter ) {
				$event_filter = sanitize_key( $event_filter );
				$logs         = array_values(
					array_filter(
						$logs,
						function ( $entry ) use ( $event_filter ) {
							return isset( $entry['event'] ) && $event_filter === $entry['event'];
						}
					)
				);
			}

			return array_slice( $logs, 0, max( 1, (int) $limit ) );
		}

		/**
		 * Delete all recorded audit events.
		 *
		 * @return void
		 */
		public function clear_logs() {
			update_option( self::OPTION_KEY, array(), false );
		}

		/**
		 * Terminate active user sessions across the site.
		 *
		 * @param bool $keep_current Whether to keep the current user's active session.
		 * @return int Number of users whose sessions were cleared.
		 */
		public function terminate_all_sessions( $keep_current = true ) {
			$current_user_id = get_current_user_id();
			$user_ids        = get_users(
				array(
					'fields'   => 'ID',
					'meta_key' => 'session_tokens', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				)
			);

			$cleared = 0;
			foreach ( $user_ids as $user_id ) {
				$user_id = (int) $user_id;
				if ( $keep_current && $user_id === $current_user_id ) {
					if ( function_exists( 'wp_destroy_other_sessions' ) ) {
						wp_destroy_other_sessions();
						++$cleared;
					}
					continue;
				}

				$manager = WP_Session_Tokens::get_instance( $user_id );
				$manager->destroy_all();
				++$cleared;
			}

			return $cleared;
		}

		/**
		 * Retrieve raw audit log array.
		 *
		 * @return array
		 */
		private function get_raw_logs() {
			$logs = get_option( self::OPTION_KEY, array() );
			return is_array( $logs ) ? $logs : array();
		}
	}
}
