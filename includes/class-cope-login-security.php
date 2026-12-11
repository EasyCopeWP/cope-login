<?php
/**
 * Security Hardening Module for Cope Login
 *
 * Handles rate limiting, IP lockouts, anti-enumeration, XML-RPC hardening,
 * Cloudflare Turnstile, honeypot bot defense, role redirects, and smart bookmark cookie.
 *
 * @package Cope_Login
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Copewp_Login_Security' ) ) {

	/**
	 * Class Copewp_Login_Security
	 */
	class Copewp_Login_Security {


		/**
		 * Security options key.
		 *
		 * @var string
		 */
		const OPTION_KEY = 'cope_login_security_options';

		/**
		 * Active lockouts option key.
		 *
		 * @var string
		 */
		const LOCKOUTS_OPTION = 'cope_login_lockouts';

		/**
		 * Smart bookmark cookie name.
		 *
		 * @var string
		 */
		const BOOKMARK_COOKIE = 'copewp_known_admin';

		/**
		 * Optional audit logger instance.
		 *
		 * @var Copewp_Login_Audit|null
		 */
		private $audit;

		/**
		 * Constructor.
		 *
		 * @param Copewp_Login_Audit|null $audit Audit logger instance.
		 */
		public function __construct( $audit = null ) {
			$this->audit = $audit;

			$opts = self::get_options();

			// #1 Rate limiting & login event hooks.
			if ( ! empty( $opts['enable_rate_limit'] ) ) {
				add_filter( 'authenticate', array( $this, 'check_ip_lockout' ), 5, 3 );
				add_action( 'wp_login_failed', array( $this, 'record_failed_attempt' ), 10, 2 );
			}
			add_action( 'wp_login', array( $this, 'on_successful_login' ), 10, 2 );

			// #2 Anti-enumeration.
			if ( ! empty( $opts['generic_login_errors'] ) ) {
				add_filter( 'wp_login_errors', array( $this, 'filter_wp_login_errors' ), 20, 1 );
				add_filter( 'login_errors', array( $this, 'filter_legacy_login_errors' ), 20 );
			}
			if ( ! empty( $opts['block_author_enum'] ) ) {
				add_action( 'template_redirect', array( $this, 'block_author_enumeration' ), 1 );
			}
			if ( ! empty( $opts['block_rest_users'] ) ) {
				add_filter( 'rest_pre_dispatch', array( $this, 'block_rest_users_endpoint' ), 10, 3 );
			}

			// #3 XML-RPC & Application Passwords.
			if ( ! empty( $opts['disable_xmlrpc_auth'] ) ) {
				add_filter( 'xmlrpc_enabled', '__return_false' );
				add_filter( 'xmlrpc_methods', array( $this, 'strip_xmlrpc_auth_methods' ) );
				add_filter( 'authenticate', array( $this, 'block_xmlrpc_authenticate' ), 1, 2 );
			}
			if ( ! empty( $opts['disable_app_passwords'] ) ) {
				add_filter( 'wp_is_application_passwords_available', '__return_false' );
			}

			// #4 Honeypot & Cloudflare Turnstile.
			if ( ! empty( $opts['enable_honeypot'] ) ) {
				add_action( 'login_form', array( $this, 'render_honeypot_field' ) );
				add_action( 'lostpassword_form', array( $this, 'render_honeypot_field' ) );
				add_action( 'register_form', array( $this, 'render_honeypot_field' ) );
				add_filter( 'authenticate', array( $this, 'validate_honeypot_login' ), 15, 3 );
				add_action( 'lostpassword_post', array( $this, 'validate_honeypot_wp_error' ) );
				add_filter( 'registration_errors', array( $this, 'validate_honeypot_registration' ), 10, 1 );
			}

			if ( self::is_turnstile_active( $opts ) ) {
				add_action( 'login_enqueue_scripts', array( $this, 'enqueue_turnstile_script' ) );
				add_action( 'login_form', array( $this, 'render_turnstile_widget' ) );
				add_action( 'lostpassword_form', array( $this, 'render_turnstile_widget' ) );
				add_action( 'register_form', array( $this, 'render_turnstile_widget' ) );
				add_filter( 'authenticate', array( $this, 'validate_turnstile_login' ), 18, 3 );
				add_action( 'lostpassword_post', array( $this, 'validate_turnstile_wp_error' ) );
				add_filter( 'registration_errors', array( $this, 'validate_turnstile_registration' ), 15, 1 );
			}

			// #6 Role-based redirects.
			add_filter( 'login_redirect', array( $this, 'filter_role_login_redirect' ), 20, 3 );
			add_filter( 'logout_redirect', array( $this, 'filter_role_logout_redirect' ), 20, 3 );
		}

		/**
		 * Default security options.
		 *
		 * @return array
		 */
		public static function get_defaults() {
			return array(
				'enable_rate_limit'      => false,
				'max_attempts'           => 5,
				'attempt_window'         => 15,
				'lockout_duration'       => 30,
				'trust_proxy_headers'    => false,
				'ip_allowlist'           => '',
				'notify_on_lockout'      => false,
				'generic_login_errors'   => false,
				'block_author_enum'      => false,
				'block_rest_users'       => false,
				'disable_xmlrpc_auth'    => false,
				'disable_app_passwords'  => false,
				'enable_honeypot'        => false,
				'enable_turnstile'       => false,
				'turnstile_site_key'     => '',
				'turnstile_secret_key'   => '',
				'turnstile_theme'        => 'auto',
				'smart_bookmark_cookie'  => false,
				'override_redirect_to'   => false,
				'role_login_redirects'   => array(),
				'role_logout_redirects'  => array(),
				'enable_audit_log'       => true,
				'audit_retention_days'   => 30,
				'enable_magic_login'     => false,
				'magic_link_ttl'         => 10,
				'enable_passkeys'        => false,
				'passkey_required_roles' => array(),
			);
		}

		/**
		 * Retrieve merged security options.
		 *
		 * @return array
		 */
		public static function get_options() {
			$saved = get_option( self::OPTION_KEY, array() );
			if ( ! is_array( $saved ) ) {
				$saved = array();
			}
			return wp_parse_args( $saved, self::get_defaults() );
		}

		/**
		 * Whether Turnstile is enabled with both keys configured.
		 *
		 * @param array|null $opts Security options.
		 * @return bool
		 */
		public static function is_turnstile_active( $opts = null ) {
			if ( null === $opts ) {
				$opts = self::get_options();
			}
			return ! empty( $opts['enable_turnstile'] ) &&
				! empty( $opts['turnstile_site_key'] ) &&
				! empty( $opts['turnstile_secret_key'] );
		}

		/**
		 * Determine the client IP address safely.
		 *
		 * @return string
		 */
		public function get_client_ip() {
			$opts = self::get_options();
			// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotValidated
			$remote_addr = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

			if ( ! empty( $opts['trust_proxy_headers'] ) ) {
				// Only honor CF-Connecting-IP when Cloudflare's own ray header accompanies the request.
				if ( ! empty( $_SERVER['HTTP_CF_RAY'] ) && ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
					$cf_ip = trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) );
					if ( filter_var( $cf_ip, FILTER_VALIDATE_IP ) ) {
						return $cf_ip;
					}
				}

				$proxy_headers = array( 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP' );
				foreach ( $proxy_headers as $header ) {
					if ( ! empty( $_SERVER[ $header ] ) ) {
						$raw   = sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) );
						$parts = explode( ',', $raw );
						$first = trim( $parts[0] );
						if ( filter_var( $first, FILTER_VALIDATE_IP ) ) {
							return $first;
						}
					}
				}
			}
			// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotValidated

			return filter_var( $remote_addr, FILTER_VALIDATE_IP ) ? $remote_addr : '0.0.0.0';
		}

		/**
		 * Check if an IP address is on the allowlist (supports exact IP and IPv4 CIDR).
		 *
		 * @param string $ip Client IP.
		 * @return bool
		 */
		public function is_ip_allowlisted( $ip ) {
			$opts      = self::get_options();
			$allowlist = isset( $opts['ip_allowlist'] ) ? (string) $opts['ip_allowlist'] : '';
			if ( '' === trim( $allowlist ) ) {
				return false;
			}

			$entries = preg_split( '/[\r\n,]+/', $allowlist );
			foreach ( $entries as $entry ) {
				$entry = trim( $entry );
				if ( '' === $entry ) {
					continue;
				}
				if ( $entry === $ip ) {
					return true;
				}
				if ( false !== strpos( $entry, '/' ) && $this->ip_in_cidr( $ip, $entry ) ) {
					return true;
				}
			}

			return false;
		}

		/**
		 * Match an IPv4 address against a CIDR block.
		 *
		 * @param string $ip   IPv4 address.
		 * @param string $cidr CIDR notation (e.g. 192.168.1.0/24).
		 * @return bool
		 */
		private function ip_in_cidr( $ip, $cidr ) {
			$parts = explode( '/', $cidr, 2 );
			if ( 2 !== count( $parts ) ) {
				return false;
			}

			$subnet = ip2long( trim( $parts[0] ) );
			$addr   = ip2long( $ip );
			$bits   = (int) $parts[1];

			if ( false === $subnet || false === $addr || $bits < 0 || $bits > 32 ) {
				return false;
			}

			$mask = 0 === $bits ? 0 : ( -1 << ( 32 - $bits ) );
			return ( $addr & $mask ) === ( $subnet & $mask );
		}

		/**
		 * Retrieve active lockouts, pruning expired records.
		 *
		 * @return array
		 */
		public static function get_active_lockouts() {
			$lockouts = get_option( self::LOCKOUTS_OPTION, array() );
			if ( ! is_array( $lockouts ) ) {
				return array();
			}

			$now     = time();
			$changed = false;
			foreach ( $lockouts as $key => $entry ) {
				if ( empty( $entry['until'] ) || (int) $entry['until'] <= $now ) {
					unset( $lockouts[ $key ] );
					$changed = true;
				}
			}

			if ( $changed ) {
				update_option( self::LOCKOUTS_OPTION, $lockouts, false );
			}

			return $lockouts;
		}

		/**
		 * Unlock a specific IP hash or all locked IPs.
		 *
		 * @param string $ip_hash Key in lockouts option (or 'all').
		 * @return void
		 */
		public static function unlock_ip( $ip_hash ) {
			if ( 'all' === $ip_hash ) {
				$lockouts = self::get_active_lockouts();
				foreach ( array_keys( $lockouts ) as $hash ) {
					delete_transient( 'copewp_fail_' . $hash );
				}
				update_option( self::LOCKOUTS_OPTION, array(), false );
				return;
			}

			$lockouts = self::get_active_lockouts();
			if ( isset( $lockouts[ $ip_hash ] ) ) {
				unset( $lockouts[ $ip_hash ] );
				update_option( self::LOCKOUTS_OPTION, $lockouts, false );
			}
			delete_transient( 'copewp_fail_' . $ip_hash );
		}

		/**
		 * Block login attempts if IP is currently locked out.
		 *
		 * @param WP_User|WP_Error|null $user     User or error.
		 * @param string                $username Username.
		 * @param string                $password Password.
		 * @return WP_User|WP_Error|null
		 */
		public function check_ip_lockout( $user, $username, $password ) {
			if ( '' === $username && '' === $password ) {
				return $user;
			}

			$ip = $this->get_client_ip();
			if ( $this->is_ip_allowlisted( $ip ) ) {
				return $user;
			}

			$hash     = md5( $ip );
			$lockouts = self::get_active_lockouts();

			if ( isset( $lockouts[ $hash ] ) && (int) $lockouts[ $hash ]['until'] > time() ) {
				$remaining = max( 1, (int) ceil( ( (int) $lockouts[ $hash ]['until'] - time() ) / 60 ) );
				return new WP_Error(
					'copewp_locked_out',
					sprintf(
						/* translators: %d: Number of minutes remaining in lockout. */
						__( 'Too many failed login attempts. Please try again in %d minute(s).', 'cope-login' ),
						$remaining
					)
				);
			}

			return $user;
		}

		/**
		 * Record a failed login attempt and trigger IP lockout if threshold exceeded.
		 *
		 * @param string        $username Attempted username.
		 * @param WP_Error|null $error    Authentication error.
		 * @return void
		 */
		public function record_failed_attempt( $username, $error = null ) {
			$ip = $this->get_client_ip();
			if ( $this->is_ip_allowlisted( $ip ) ) {
				return;
			}

			// Do not increment if already locked out.
			if ( $error instanceof WP_Error && 'copewp_locked_out' === $error->get_error_code() ) {
				return;
			}

			$opts          = self::get_options();
			$max_attempts  = max( 1, (int) $opts['max_attempts'] );
			$window_sec    = max( 1, (int) $opts['attempt_window'] ) * 60;
			$lockout_sec   = max( 1, (int) $opts['lockout_duration'] ) * 60;
			$hash          = md5( $ip );
			$transient_key = 'copewp_fail_' . $hash;

			$record = get_transient( $transient_key );
			if ( ! is_array( $record ) || empty( $record['first_at'] ) || ( time() - (int) $record['first_at'] ) > $window_sec ) {
				$record = array(
					'count'    => 1,
					'first_at' => time(),
				);
			} else {
				$record['count'] = (int) $record['count'] + 1;
			}

			set_transient( $transient_key, $record, $window_sec );

			if ( $this->audit ) {
				$this->audit->log( 'failed', (string) $username, $ip );
			}

			if ( (int) $record['count'] >= $max_attempts ) {
				$lockouts          = self::get_active_lockouts();
				$lockouts[ $hash ] = array(
					'ip'        => $ip,
					'until'     => time() + $lockout_sec,
					'attempts'  => (int) $record['count'],
					'last_user' => sanitize_text_field( (string) $username ),
				);
				update_option( self::LOCKOUTS_OPTION, $lockouts, false );

				if ( $this->audit ) {
					$this->audit->log( 'lockout', (string) $username, $ip );
				}

				$this->maybe_send_lockout_email( $ip, (string) $username, (int) $opts['lockout_duration'], $opts );
			}
		}

		/**
		 * Send a rate-limited admin email when an IP is locked out.
		 *
		 * @param string $ip       Locked IP.
		 * @param string $username Last attempted username.
		 * @param int    $minutes  Lockout duration in minutes.
		 * @param array  $opts     Security options.
		 * @return void
		 */
		private function maybe_send_lockout_email( $ip, $username, $minutes, $opts ) {
			if ( empty( $opts['notify_on_lockout'] ) ) {
				return;
			}
			$mail_lock_key = 'copewp_mail_sent_' . md5( $ip );
			if ( get_transient( $mail_lock_key ) ) {
				return;
			}
			set_transient( $mail_lock_key, 1, max( 1, $minutes ) * 60 );

			$admin_email = get_option( 'admin_email' );
			if ( ! is_email( $admin_email ) ) {
				return;
			}

			$site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
			$subject   = sprintf(
				/* translators: 1: Site name, 2: IP address. */
				__( '[%1$s] Cope Login: IP locked out (%2$s)', 'cope-login' ),
				$site_name,
				$ip
			);
			$body = sprintf(
				/* translators: 1: IP address, 2: Attempted username, 3: Lockout duration in minutes. */
				__( "An IP address was temporarily locked out due to repeated failed login attempts.\n\nIP Address: %1\$s\nLast Username: %2\$s\nLockout Duration: %3\$d minute(s)\n", 'cope-login' ),
				$ip,
				$username ? $username : '-',
				$minutes
			);

			wp_mail( $admin_email, $subject, $body );
		}

		/**
		 * Handle successful login: clear failure counter, log event, set smart cookie if enabled.
		 *
		 * @param string  $user_login Username.
		 * @param WP_User $user       Authenticated user.
		 * @return void
		 */
		public function on_successful_login( $user_login, $user ) {
			$ip   = $this->get_client_ip();
			$hash = md5( $ip );
			delete_transient( 'copewp_fail_' . $hash );

			$lockouts = self::get_active_lockouts();
			if ( isset( $lockouts[ $hash ] ) ) {
				unset( $lockouts[ $hash ] );
				update_option( self::LOCKOUTS_OPTION, $lockouts, false );
			}

			if ( $this->audit ) {
				$this->audit->log( 'success', (string) $user_login, $ip );
			}

			$opts = self::get_options();
			if ( ! empty( $opts['smart_bookmark_cookie'] ) && $user instanceof WP_User && $user->has_cap( 'read' ) ) {
				$slug    = get_option( 'copewp_page_slug', 'login' );
				$slug    = $slug ? $slug : 'login';
				$token   = hash_hmac( 'sha256', $slug, wp_salt( 'auth' ) );
				$expires = time() + ( 30 * DAY_IN_SECONDS );
				if ( PHP_VERSION_ID >= 70300 ) {
					setcookie(
						self::BOOKMARK_COOKIE,
						$token,
						array(
							'expires'  => $expires,
							'path'     => COOKIEPATH,
							'domain'   => COOKIE_DOMAIN,
							'secure'   => is_ssl(),
							'httponly' => true,
							'samesite' => 'Lax',
						)
					);
				} else {
					setcookie( self::BOOKMARK_COOKIE, $token, $expires, COOKIEPATH, COOKIE_DOMAIN, is_ssl(), true );
				}
			}
		}

		/**
		 * Check whether current request carries a valid smart bookmark cookie.
		 *
		 * @param string $login_slug Active custom login slug.
		 * @return bool
		 */
		public static function has_valid_bookmark_cookie( $login_slug ) {
			$opts = self::get_options();
			if ( empty( $opts['smart_bookmark_cookie'] ) ) {
				return false;
			}
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$cookie = isset( $_COOKIE[ self::BOOKMARK_COOKIE ] ) ? wp_unslash( $_COOKIE[ self::BOOKMARK_COOKIE ] ) : '';
			if ( ! is_string( $cookie ) || '' === $cookie ) {
				return false;
			}
			$expected = hash_hmac( 'sha256', $login_slug, wp_salt( 'auth' ) );
			return hash_equals( $expected, $cookie );
		}

		/**
		 * Standardize credential error messages to prevent username enumeration.
		 *
		 * @param WP_Error $errors WP_Error object.
		 * @return WP_Error
		 */
		public function filter_wp_login_errors( $errors ) {
			if ( ! ( $errors instanceof WP_Error ) ) {
				return $errors;
			}

			$enum_codes = array( 'invalid_username', 'incorrect_password', 'invalid_email', 'invalidcombo' );
			$replaced   = false;

			foreach ( $enum_codes as $code ) {
				if ( $errors->get_error_messages( $code ) ) {
					$errors->remove( $code );
					$replaced = true;
				}
			}

			if ( $replaced ) {
				$errors->add(
					'copewp_generic_auth_error',
					__( '<strong>Error:</strong> Invalid login credentials.', 'cope-login' )
				);
			}

			return $errors;
		}

		/**
		 * Fallback filter on legacy login_errors hook.
		 *
		 * @param string $error_html Error HTML string.
		 * @return string
		 */
		public function filter_legacy_login_errors( $error_html ) {
			global $errors;
			if ( $errors instanceof WP_Error && $errors->get_error_messages( 'copewp_generic_auth_error' ) ) {
				return wp_kses_post( $errors->get_error_message( 'copewp_generic_auth_error' ) );
			}
			return $error_html;
		}

		/**
		 * Block ?author=N enumeration scans on the frontend.
		 *
		 * @return void
		 */
		public function block_author_enumeration() {
			if ( is_admin() || current_user_can( 'list_users' ) ) {
				return;
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( isset( $_GET['author'] ) && '' !== $_GET['author'] ) {
				wp_safe_redirect( home_url( '/' ) );
				exit;
			}
		}

		/**
		 * Block unauthenticated /wp/v2/users REST enumeration.
		 *
		 * @param mixed           $result  Response to replace requested version with.
		 * @param WP_REST_Server  $server  Server instance.
		 * @param WP_REST_Request $request Request object.
		 * @return mixed
		 */
		public function block_rest_users_endpoint( $result, $server, $request ) {
			if ( current_user_can( 'list_users' ) ) {
				return $result;
			}
			$route = is_object( $request ) && method_exists( $request, 'get_route' ) ? (string) $request->get_route() : '';
			if ( 0 === strpos( $route, '/wp/v2/users' ) ) {
				return new WP_Error(
					'rest_user_cannot_view',
					__( 'Sorry, you are not allowed to list users.', 'cope-login' ),
					array( 'status' => rest_authorization_required_code() )
				);
			}
			return $result;
		}

		/**
		 * Remove dangerous XML-RPC authentication and multicall methods.
		 *
		 * @param array $methods Registered XML-RPC methods.
		 * @return array
		 */
		public function strip_xmlrpc_auth_methods( $methods ) {
			unset( $methods['system.multicall'], $methods['wp.getUsersBlogs'] );
			return $methods;
		}

		/**
		 * Reject authentication attempts originating via XML-RPC.
		 *
		 * @param WP_User|WP_Error|null $user     User or error.
		 * @param string                $username Username.
		 * @return WP_User|WP_Error|null
		 */
		public function block_xmlrpc_authenticate( $user, $username ) {
			if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
				if ( $this->audit ) {
					$this->audit->log( 'xmlrpc_blocked', (string) $username, $this->get_client_ip() );
				}
				return new WP_Error(
					'copewp_xmlrpc_disabled',
					__( 'XML-RPC authentication is disabled on this site.', 'cope-login' )
				);
			}
			return $user;
		}

		/**
		 * Render hidden honeypot input on login, lostpassword, and registration forms.
		 *
		 * @return void
		 */
		public function render_honeypot_field() {
			?>
			<p class="copewp-hp-wrap" style="position:absolute;left:-9999px;top:-9999px;height:0;overflow:hidden;"
				aria-hidden="true">
				<label for="copewp_hp_email"><?php esc_html_e( 'Leave this field empty', 'cope-login' ); ?></label>
				<input type="text" name="copewp_hp_email" id="copewp_hp_email" value="" tabindex="-1" autocomplete="off" />
			</p>
			<?php
		}

		/**
		 * Check if honeypot was triggered in current POST request.
		 *
		 * @return bool
		 */
		private function is_honeypot_tripped() {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Login/lostpassword/register core forms handle authentication flow.
			$trap_value = isset( $_POST['copewp_hp_email'] ) ? sanitize_text_field( wp_unslash( $_POST['copewp_hp_email'] ) ) : '';
			return '' !== trim( $trap_value );
		}

		/**
		 * Validate honeypot on login POST.
		 *
		 * @param WP_User|WP_Error|null $user     User or error.
		 * @param string                $username Username.
		 * @param string                $password Password.
		 * @return WP_User|WP_Error|null
		 */
		public function validate_honeypot_login( $user, $username, $password ) {
			if ( ! $this->is_post_request() || $this->is_non_form_api_request() || ( '' === $username && '' === $password ) ) {
				return $user;
			}
			if ( $this->is_honeypot_tripped() ) {
				if ( $this->audit ) {
					$this->audit->log( 'bot_blocked', (string) $username, $this->get_client_ip() );
				}
				return new WP_Error( 'copewp_honeypot', __( '<strong>Error:</strong> Bot verification failed.', 'cope-login' ) );
			}
			return $user;
		}

		/**
		 * Validate honeypot on lost password POST.
		 *
		 * @param WP_Error $errors Error object.
		 * @return void
		 */
		public function validate_honeypot_wp_error( $errors ) {
			if ( $this->is_post_request() && $this->is_honeypot_tripped() && $errors instanceof WP_Error ) {
				$errors->add( 'copewp_honeypot', __( '<strong>Error:</strong> Bot verification failed.', 'cope-login' ) );
			}
		}

		/**
		 * Validate honeypot on registration POST.
		 *
		 * @param WP_Error $errors Error object.
		 * @return WP_Error
		 */
		public function validate_honeypot_registration( $errors ) {
			if ( $this->is_post_request() && $this->is_honeypot_tripped() && $errors instanceof WP_Error ) {
				$errors->add( 'copewp_honeypot', __( '<strong>Error:</strong> Bot verification failed.', 'cope-login' ) );
			}
			return $errors;
		}

		/**
		 * Enqueue Cloudflare Turnstile script on the login page.
		 *
		 * @return void
		 */
		public function enqueue_turnstile_script() {
			wp_enqueue_script(
				'copewp-turnstile',
				// phpcs:ignore PluginCheck.CodeAnalysis.EnqueuedResourceOffloading.OffloadedContent -- Cloudflare Turnstile API requires live edge script loading when admin enables Turnstile.
				'https://challenges.cloudflare.com/turnstile/v0/api.js',
				array(),
				null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
				true
			);
		}

		/**
		 * Render Cloudflare Turnstile widget.
		 *
		 * @return void
		 */
		public function render_turnstile_widget() {
			$opts     = self::get_options();
			$site_key = isset( $opts['turnstile_site_key'] ) ? $opts['turnstile_site_key'] : '';
			$theme    = in_array( $opts['turnstile_theme'], array( 'auto', 'light', 'dark' ), true ) ? $opts['turnstile_theme'] : 'auto';
			if ( '' === $site_key ) {
				return;
			}
			printf(
				'<div class="cf-turnstile" data-sitekey="%s" data-theme="%s" style="margin-bottom:16px;"></div>',
				esc_attr( $site_key ),
				esc_attr( $theme )
			);
		}

		/**
		 * Verify Turnstile token against Cloudflare Siteverify API.
		 *
		 * @return true|WP_Error
		 */
		private function verify_turnstile_token() {
			$opts   = self::get_options();
			$secret = isset( $opts['turnstile_secret_key'] ) ? trim( (string) $opts['turnstile_secret_key'] ) : '';
			if ( '' === $secret ) {
				return true;
			}

			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$token = isset( $_POST['cf-turnstile-response'] ) ? sanitize_text_field( wp_unslash( $_POST['cf-turnstile-response'] ) ) : '';
			if ( '' === $token ) {
				return new WP_Error(
					'copewp_turnstile_missing',
					__( '<strong>Error:</strong> Please complete the security verification challenge.', 'cope-login' )
				);
			}

			$response = wp_remote_post(
				// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Official Cloudflare Turnstile server-side verification endpoint.
				'https://challenges.cloudflare.com/turnstile/v0/siteverify',
				array(
					'timeout' => 10,
					'body'    => array(
						'secret'   => $secret,
						'response' => $token,
						'remoteip' => $this->get_client_ip(),
					),
				)
			);

			if ( is_wp_error( $response ) ) {
				return new WP_Error(
					'copewp_turnstile_unreachable',
					__( '<strong>Error:</strong> Could not reach verification service. Please try again.', 'cope-login' )
				);
			}

			$body = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( empty( $body['success'] ) ) {
				return new WP_Error(
					'copewp_turnstile_failed',
					__( '<strong>Error:</strong> Security verification failed. Please try again.', 'cope-login' )
				);
			}

			return true;
		}

		/**
		 * Validate Turnstile on login POST.
		 *
		 * @param WP_User|WP_Error|null $user     User or error.
		 * @param string                $username Username.
		 * @param string                $password Password.
		 * @return WP_User|WP_Error|null
		 */
		public function validate_turnstile_login( $user, $username, $password ) {
			if ( ! $this->is_post_request() || $this->is_non_form_api_request() || ( '' === $username && '' === $password ) ) {
				return $user;
			}
			$check = $this->verify_turnstile_token();
			if ( is_wp_error( $check ) ) {
				if ( $this->audit ) {
					$this->audit->log( 'bot_blocked', (string) $username, $this->get_client_ip() );
				}
				return $check;
			}
			return $user;
		}

		/**
		 * Validate Turnstile on lost password POST.
		 *
		 * @param WP_Error $errors Error object.
		 * @return void
		 */
		public function validate_turnstile_wp_error( $errors ) {
			if ( ! $this->is_post_request() || ! ( $errors instanceof WP_Error ) ) {
				return;
			}
			$check = $this->verify_turnstile_token();
			if ( is_wp_error( $check ) ) {
				$errors->add( $check->get_error_code(), $check->get_error_message() );
			}
		}

		/**
		 * Validate Turnstile on registration POST.
		 *
		 * @param WP_Error $errors Error object.
		 * @return WP_Error
		 */
		public function validate_turnstile_registration( $errors ) {
			if ( ! $this->is_post_request() || ! ( $errors instanceof WP_Error ) ) {
				return $errors;
			}
			$check = $this->verify_turnstile_token();
			if ( is_wp_error( $check ) ) {
				$errors->add( $check->get_error_code(), $check->get_error_message() );
			}
			return $errors;
		}

		/**
		 * Apply role-based login redirect if configured.
		 *
		 * @param string           $redirect_to           Computed redirect URL.
		 * @param string           $requested_redirect_to Explicit redirect_to param.
		 * @param WP_User|WP_Error $user                  User or error.
		 * @return string
		 */
		public function filter_role_login_redirect( $redirect_to, $requested_redirect_to, $user ) {
			return $this->resolve_role_redirect( 'role_login_redirects', $redirect_to, $requested_redirect_to, $user );
		}

		/**
		 * Apply role-based logout redirect if configured.
		 *
		 * @param string           $redirect_to           Computed redirect URL.
		 * @param string           $requested_redirect_to Explicit redirect_to param.
		 * @param WP_User|WP_Error $user                  User or error.
		 * @return string
		 */
		public function filter_role_logout_redirect( $redirect_to, $requested_redirect_to, $user ) {
			return $this->resolve_role_redirect( 'role_logout_redirects', $redirect_to, $requested_redirect_to, $user );
		}

		/**
		 * Resolve redirect URL from per-role map.
		 *
		 * @param string           $option_field          role_login_redirects or role_logout_redirects.
		 * @param string           $redirect_to           Default destination.
		 * @param string           $requested_redirect_to Requested redirect_to parameter.
		 * @param WP_User|WP_Error $user                  User object.
		 * @return string
		 */
		private function resolve_role_redirect( $option_field, $redirect_to, $requested_redirect_to, $user ) {
			if ( ! ( $user instanceof WP_User ) || empty( $user->roles ) ) {
				return $redirect_to;
			}

			$opts = self::get_options();
			if ( empty( $opts[ $option_field ] ) || ! is_array( $opts[ $option_field ] ) ) {
				return $redirect_to;
			}

			// Respect explicit redirect_to unless admin chose to override it (default wp-admin/ is treated as default).
			$is_default_requested = ( '' === $requested_redirect_to || admin_url() === $requested_redirect_to || false !== strpos( $requested_redirect_to, 'wp-admin/' ) );
			if ( empty( $opts['override_redirect_to'] ) && ! $is_default_requested && 'role_login_redirects' === $option_field ) {
				return $redirect_to;
			}

			foreach ( $user->roles as $role ) {
				if ( ! empty( $opts[ $option_field ][ $role ] ) ) {
					$target = trim( (string) $opts[ $option_field ][ $role ] );
					if ( 0 === strpos( $target, 'http://' ) || 0 === strpos( $target, 'https://' ) ) {
						return esc_url_raw( $target );
					}
					if ( 0 === strpos( $target, '//' ) ) {
						continue;
					}
					return esc_url_raw( home_url( '/' . ltrim( $target, '/' ) ) );
				}
			}

			return $redirect_to;
		}

		/**
		 * Detect non-HTML API requests (REST / XML-RPC) where form captchas/honeypots do not render.
		 *
		 * @return bool
		 */
		private function is_non_form_api_request() {
			return ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST );
		}

		/**
		 * Check if current request is HTTP POST.
		 *
		 * @return bool
		 */
		private function is_post_request() {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated
			return isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) );
		}
	}
}
