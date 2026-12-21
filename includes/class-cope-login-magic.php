<?php
/**
 * Passwordless Magic Login Links & Expiring Temporary Access for Cope Login
 *
 * Implements single-use, time-limited magic login emails (anti-enumeration & rate-limited)
 * and admin-generated temporary access links with automatic expiry/usage revocation.
 *
 * @package Cope_Login
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Copewp_Login_Magic' ) ) {

	/**
	 * Class Copewp_Login_Magic
	 */
	class Copewp_Login_Magic {

		/**
		 * Option storing temporary access link records (hashed tokens only).
		 *
		 * @var string
		 */
		const TEMP_LINKS_OPTION = 'cope_login_temp_links';

		/**
		 * Option storing cumulative temporary link creation statistics and creator audit history.
		 *
		 * @var string
		 */
		const TEMP_STATS_OPTION = 'cope_login_temp_stats';

		/**
		 * Maximum allowed temporary link lifetime in hours (2 days).
		 *
		 * @var int
		 */
		const TEMP_MAX_HOURS = 48;

		/**
		 * Maximum allowed uses per temporary link (3 times).
		 *
		 * @var int
		 */
		const TEMP_MAX_USES = 3;

		/**
		 * User meta key storing active magic login token hash & expiry.
		 *
		 * @var string
		 */
		const MAGIC_META_KEY = 'copewp_magic_login_token';

		/**
		 * User meta key marking scoped temporary access accounts.
		 *
		 * @var string
		 */
		const TEMP_USER_META = '_copewp_temp_access_id';

		/**
		 * Audit logger instance.
		 *
		 * @var Copewp_Login_Audit|null
		 */
		private $audit;

		/**
		 * Security module instance.
		 *
		 * @var Copewp_Login_Security|null
		 */
		private $security;

		/**
		 * Constructor.
		 *
		 * @param Copewp_Login_Audit|null    $audit    Audit logger.
		 * @param Copewp_Login_Security|null $security Security module.
		 */
		public function __construct( $audit = null, $security = null ) {
			$this->audit    = $audit;
			$this->security = $security;

			add_action( 'init', array( $this, 'enforce_active_temp_session' ), 0 );
			add_action( 'init', array( $this, 'handle_token_login_request' ), 1 );
			add_filter( 'authenticate', array( $this, 'block_expired_temp_user_password_login' ), 2, 3 );
			add_filter( 'allow_password_reset', array( $this, 'block_temp_user_password_reset' ), 10, 2 );
			add_filter( 'show_password_fields', array( $this, 'block_temp_user_password_fields' ), 10, 2 );
			add_filter( 'wp_is_application_passwords_available_for_user', array( $this, 'block_temp_user_app_passwords' ), 10, 2 );
			add_filter( 'login_errors', array( $this, 'filter_token_error_message' ) );

			$opts = Copewp_Login_Security::get_options();
			if ( ! empty( $opts['enable_magic_login'] ) ) {
				add_action( 'login_form', array( $this, 'render_magic_login_link' ), 25 );
				add_action( 'login_form_copewp_magic', array( $this, 'render_magic_request_screen' ) );
			}
		}

		/**
		 * Compute the base custom login URL safely.
		 *
		 * @return string
		 */
		private function get_custom_login_url() {
			$slug = get_option( 'copewp_page_slug', 'login' );
			$slug = $slug ? $slug : 'login';
			if ( get_option( 'permalink_structure' ) ) {
				return trailingslashit( home_url( '/' . $slug ) );
			}
			return home_url( '/?' . $slug );
		}

		/**
		 * Determine if current HTTP request is on the custom login endpoint.
		 *
		 * @return bool
		 */
		private function is_login_endpoint() {
			global $pagenow;
			return 'wp-login.php' === $pagenow;
		}

		/**
		 * Display a clean login screen error when redirected from an invalid or expired token link.
		 *
		 * @param string $error_html Existing error HTML.
		 * @return string
		 */
		public function filter_token_error_message( $error_html ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( isset( $_GET['copewp_token_error'] ) && '1' === (string) sanitize_text_field( wp_unslash( $_GET['copewp_token_error'] ) ) ) {
				return esc_html__( 'That login link is invalid or has expired. Please request a new one.', 'cope-login' );
			}
			return $error_html;
		}

		/**
		 * Render subtle "Email me a Magic Login Link" action on the login form.
		 *
		 * @return void
		 */
		public function render_magic_login_link() {
			$url = add_query_arg( 'action', 'copewp_magic', $this->get_custom_login_url() );
			printf(
				'<p class="copewp-login-alt-link" style="margin:14px 0 6px;text-align:center;font-size:13px;"><a href="%s">%s</a></p>',
				esc_url( $url ),
				esc_html__( 'Email me a one-time Magic Login link', 'cope-login' )
			);
		}

		/**
		 * Handle the dedicated ?action=copewp_magic screen on the custom login URL.
		 *
		 * @return void
		 */
		public function render_magic_request_screen() {
			$message     = '';
			$error       = '';
			$login_url   = $this->get_custom_login_url();
			$opts        = Copewp_Login_Security::get_options();
			$client_ip   = $this->security ? $this->security->get_client_ip() : '0.0.0.0';
			$is_post     = isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated
			$site_name   = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
			$action_url  = add_query_arg( 'action', 'copewp_magic', $login_url );
			$back_link   = $login_url;
			$is_lockout  = false;
			$lockouts    = Copewp_Login_Security::get_active_lockouts();
			$ip_hash     = md5( $client_ip );
			$allowlisted = $this->security ? $this->security->is_ip_allowlisted( $client_ip ) : false;

			if ( ! $allowlisted && ! empty( $opts['enable_rate_limit'] ) && isset( $lockouts[ $ip_hash ] ) && (int) $lockouts[ $ip_hash ]['until'] > time() ) {
				$is_lockout = true;
			}

			if ( $is_post ) {
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				$nonce = isset( $_POST['copewp_magic_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['copewp_magic_nonce'] ) ) : '';
				if ( ! wp_verify_nonce( $nonce, 'copewp_magic_request' ) ) {
					$error = __( 'Security check expired. Please reload and try again.', 'cope-login' );
				} elseif ( $is_lockout ) {
					$error = __( 'Too many attempts. Please try again later.', 'cope-login' );
				} else {
					$check = $this->verify_magic_form_protections( $opts );
					if ( is_wp_error( $check ) ) {
						$error = wp_strip_all_tags( $check->get_error_message() );
					} else {
						// phpcs:ignore WordPress.Security.NonceVerification.Missing
						$identifier = isset( $_POST['copewp_magic_user'] ) ? sanitize_text_field( wp_unslash( $_POST['copewp_magic_user'] ) ) : '';
						$this->dispatch_magic_login_email( $identifier, $client_ip, $opts );
						// Identical response regardless of whether user exists (anti-enumeration).
						$message = __( 'If an account matches that username or email, a single-use login link has been sent.', 'cope-login' );
					}
				}
			}

			login_header( __( 'Magic Login Link', 'cope-login' ), '', '' );
			?>
			<form name="copewp_magic_form" id="loginform" action="<?php echo esc_url( $action_url ); ?>" method="post">
				<?php if ( '' !== $error ) : ?>
					<div id="login_error" class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div>
				<?php endif; ?>
				<?php if ( '' !== $message ) : ?>
					<p class="message"><?php echo esc_html( $message ); ?></p>
				<?php endif; ?>
				<p>
					<label for="copewp_magic_user"><?php esc_html_e( 'Username or Email Address', 'cope-login' ); ?></label>
					<input type="text" name="copewp_magic_user" id="copewp_magic_user" class="input" value="" size="20" autocapitalize="off" autocomplete="username" required />
				</p>
				<?php
				if ( ! empty( $opts['enable_honeypot'] ) && $this->security ) {
					$this->security->render_honeypot_field();
				}
				if ( Copewp_Login_Security::is_turnstile_active( $opts ) && $this->security ) {
					$this->security->render_turnstile_widget();
				}
				wp_nonce_field( 'copewp_magic_request', 'copewp_magic_nonce' );
				?>
				<p class="submit">
					<input type="submit" name="wp-submit" id="wp-submit" class="button button-primary button-large" value="<?php esc_attr_e( 'Send Magic Link', 'cope-login' ); ?>" />
				</p>
			</form>
			<p id="nav">
				<a href="<?php echo esc_url( $back_link ); ?>"><?php esc_html_e( 'Sign in with password instead', 'cope-login' ); ?></a>
			</p>
			<?php
			unset( $site_name );
			login_footer( 'copewp_magic_user' );
			exit;
		}

		/**
		 * Enforce honeypot and Turnstile protections on Magic Login request submissions.
		 *
		 * @param array $opts Security options.
		 * @return true|WP_Error
		 */
		private function verify_magic_form_protections( $opts ) {
			if ( ! empty( $opts['enable_honeypot'] ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				$hp = isset( $_POST['copewp_hp_email'] ) ? sanitize_text_field( wp_unslash( $_POST['copewp_hp_email'] ) ) : '';
				if ( '' !== trim( $hp ) ) {
					if ( $this->audit && $this->security ) {
						$this->audit->log( 'bot_blocked', 'magic_link', $this->security->get_client_ip() );
					}
					return new WP_Error( 'copewp_honeypot', __( 'Bot verification failed.', 'cope-login' ) );
				}
			}

			if ( Copewp_Login_Security::is_turnstile_active( $opts ) && $this->security ) {
				$turnstile = $this->security->validate_turnstile_login( null, 'magic_link', 'magic_link' );
				if ( is_wp_error( $turnstile ) ) {
					return $turnstile;
				}
			}

			return true;
		}

		/**
		 * Generate and email a single-use magic login link (rate-limited per IP and user).
		 *
		 * @param string $identifier Username or email address.
		 * @param string $client_ip  Client IP address.
		 * @param array  $opts       Security options.
		 * @return bool Whether an email was sent.
		 */
		public function dispatch_magic_login_email( $identifier, $client_ip, $opts = null ) {
			if ( null === $opts ) {
				$opts = Copewp_Login_Security::get_options();
			}

			$identifier = trim( (string) $identifier );
			if ( '' === $identifier ) {
				return false;
			}

			// Enforce per-IP request throttle (max 5 requests per 15 minutes).
			$ip_rl_key = 'copewp_magic_ip_' . md5( $client_ip );
			$ip_count  = (int) get_transient( $ip_rl_key );
			if ( $ip_count >= 5 ) {
				return false;
			}
			set_transient( $ip_rl_key, $ip_count + 1, 15 * MINUTE_IN_SECONDS );

			$user = false !== strpos( $identifier, '@' ) ? get_user_by( 'email', $identifier ) : get_user_by( 'login', $identifier );
			if ( ! ( $user instanceof WP_User ) || self::is_temp_user( $user->ID ) ) {
				return false;
			}

			// Per-account send throttle (at most once per 60 seconds).
			$user_rl_key = 'copewp_magic_u_' . (int) $user->ID;
			if ( get_transient( $user_rl_key ) ) {
				return false;
			}
			set_transient( $user_rl_key, 1, MINUTE_IN_SECONDS );

			$raw_token = $this->generate_random_token( 24 );
			$ttl_min   = isset( $opts['magic_link_ttl'] ) ? max( 5, min( 60, (int) $opts['magic_link_ttl'] ) ) : 10;
			$expires   = time() + ( $ttl_min * MINUTE_IN_SECONDS );

			update_user_meta(
				$user->ID,
				self::MAGIC_META_KEY,
				array(
					'hash'    => hash_hmac( 'sha256', $raw_token, wp_salt( 'auth' ) ),
					'expires' => $expires,
				)
			);

			$magic_url = add_query_arg(
				array(
					'copewp_magic_uid'   => (int) $user->ID,
					'copewp_magic_token' => $raw_token,
				),
				$this->get_custom_login_url()
			);

			$site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
			$subject   = sprintf(
				/* translators: %s: Site name. */
				__( '[%s] Your single-use Magic Login link', 'cope-login' ),
				$site_name
			);
			$body = sprintf(
				/* translators: 1: Login URL, 2: Expiration in minutes, 3: Requesting IP. */
				__( "Use the one-time link below to sign in to your account:\n\n%1\$s\n\nThis link expires in %2\$d minute(s) and can only be used once.\nRequested from IP: %3\$s\n\nIf you did not request this link, you can safely ignore this email.", 'cope-login' ),
				$magic_url,
				$ttl_min,
				$client_ip
			);

			wp_mail( $user->user_email, $subject, $body );

			if ( $this->audit ) {
				$this->audit->log( 'magic_sent', $user->user_login, $client_ip );
			}

			return true;
		}

		/**
		 * Validate and authenticate incoming magic login or temporary access link tokens.
		 *
		 * @return void
		 */
		public function handle_token_login_request() {
			if ( ! $this->is_login_endpoint() ) {
				return;
			}

			// phpcs:disable WordPress.Security.NonceVerification.Recommended
			if ( isset( $_GET['copewp_magic_uid'], $_GET['copewp_magic_token'] ) ) {
				$this->send_token_privacy_headers();
				$uid   = absint( $_GET['copewp_magic_uid'] );
				$token = sanitize_text_field( wp_unslash( $_GET['copewp_magic_token'] ) );
				$this->process_magic_token( $uid, $token );
				return;
			}

			if ( isset( $_GET['copewp_temp_id'], $_GET['copewp_temp_token'] ) ) {
				$this->send_token_privacy_headers();
				$link_id = sanitize_key( wp_unslash( $_GET['copewp_temp_id'] ) );
				$token   = sanitize_text_field( wp_unslash( $_GET['copewp_temp_token'] ) );
				$this->process_temp_link_token( $link_id, $token );
			}
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
		}

		/**
		 * Check whether a user ID belongs to a managed temporary access account.
		 *
		 * @param int $user_id WordPress user ID.
		 * @return bool
		 */
		public static function is_temp_user( $user_id ) {
			$user_id = (int) $user_id;
			if ( $user_id <= 0 ) {
				return false;
			}
			return '' !== (string) get_user_meta( $user_id, self::TEMP_USER_META, true );
		}

		/**
		 * Send strict cache-control and Referrer-Policy headers when handling secret URL tokens.
		 *
		 * @return void
		 */
		private function send_token_privacy_headers() {
			if ( function_exists( 'nocache_headers' ) && ! headers_sent() ) {
				nocache_headers();
			}
			if ( ! headers_sent() ) {
				header( 'Referrer-Policy: no-referrer' );
			}
		}

		/**
		 * Check if the requester IP is currently locked out before accepting token logins.
		 *
		 * @return bool
		 */
		private function is_request_ip_locked() {
			if ( ! $this->security ) {
				return false;
			}
			$locked = $this->security->check_ip_lockout( null, 'token-probe', '' );
			return is_wp_error( $locked );
		}

		/**
		 * Record an invalid/abusive token attempt so brute-force token scanners get locked out.
		 *
		 * @param string $identifier Context identifier for audit/lockout tracking.
		 * @return void
		 */
		private function record_token_failure( $identifier ) {
			if ( $this->security ) {
				$this->security->record_failed_attempt( $identifier );
			}
		}

		/**
		 * Verify a one-time magic login token and authenticate the user.
		 *
		 * @param int    $uid       User ID.
		 * @param string $raw_token Plaintext token from URL.
		 * @return bool
		 */
		public function process_magic_token( $uid, $raw_token ) {
			$opts      = Copewp_Login_Security::get_options();
			$client_ip = $this->security ? $this->security->get_client_ip() : '0.0.0.0';

			if ( empty( $opts['enable_magic_login'] ) || $uid <= 0 || '' === $raw_token || $this->is_request_ip_locked() ) {
				$this->fail_token_redirect();
				return false;
			}

			if ( self::is_temp_user( $uid ) ) {
				delete_user_meta( $uid, self::MAGIC_META_KEY );
				$this->fail_token_redirect();
				return false;
			}

			$stored = get_user_meta( $uid, self::MAGIC_META_KEY, true );
			if ( ! is_array( $stored ) || empty( $stored['hash'] ) || empty( $stored['expires'] ) ) {
				$this->record_token_failure( 'magic-' . (int) $uid );
				$this->fail_token_redirect();
				return false;
			}

			// Invalidate immediately to prevent replay/race reuse.
			delete_user_meta( $uid, self::MAGIC_META_KEY );

			if ( (int) $stored['expires'] < time() ) {
				if ( $this->audit ) {
					$this->audit->log( 'magic_expired', (string) $uid, $client_ip );
				}
				$this->fail_token_redirect();
				return false;
			}

			$expected = hash_hmac( 'sha256', $raw_token, wp_salt( 'auth' ) );
			if ( ! hash_equals( (string) $stored['hash'], $expected ) ) {
				if ( $this->audit ) {
					$this->audit->log( 'magic_invalid', (string) $uid, $client_ip );
				}
				$this->record_token_failure( 'magic-' . (int) $uid );
				$this->fail_token_redirect();
				return false;
			}

			$user = get_user_by( 'id', $uid );
			if ( ! ( $user instanceof WP_User ) ) {
				$this->fail_token_redirect();
				return false;
			}

			$this->complete_passwordless_login( $user, 'magic_login', $client_ip );
			return true;
		}

		/**
		 * Create an expiring temporary access link and scoped temporary account.
		 *
		 * Enforces strict security ceilings: max 48 hours (2 days) active lifetime
		 * and max 3 uses (1–3 times), while recording creation count and creator identity.
		 *
		 * @param string $label    Display label / email identifier.
		 * @param string $role     WordPress role slug.
		 * @param int    $hours    Lifetime in hours (1–48).
		 * @param int    $max_uses Max allowed uses (1–3).
		 * @return array|WP_Error Array with link details and creation stats on success.
		 */
		public function create_temp_link( $label, $role = 'administrator', $hours = 24, $max_uses = 1 ) {
			if ( 'cli' !== PHP_SAPI && ! defined( 'WP_CLI' ) ) {
				if ( self::is_temp_user( get_current_user_id() ) ) {
					return new WP_Error( 'temp_cannot_issue', __( 'Temporary access accounts cannot generate additional temporary access links.', 'cope-login' ) );
				}
				if ( ! current_user_can( 'promote_users' ) && ! current_user_can( 'create_users' ) ) {
					return new WP_Error( 'unauthorized', __( 'You are not authorized to issue temporary access links.', 'cope-login' ) );
				}
				if ( 'administrator' === $role && ! current_user_can( 'manage_options' ) ) {
					return new WP_Error( 'unauthorized', __( 'Only site administrators can issue Administrator temporary access links.', 'cope-login' ) );
				}
			}

			$existing_links = self::get_temp_links();
			if ( count( $existing_links ) >= 25 ) {
				return new WP_Error( 'limit_reached', __( 'Maximum number of active temporary access links (25) reached. Revoke unused links first.', 'cope-login' ) );
			}

			$label    = sanitize_text_field( (string) $label );
			$role     = sanitize_key( (string) $role );
			$hours    = max( 1, min( self::TEMP_MAX_HOURS, (int) $hours ) );
			$max_uses = max( 1, min( self::TEMP_MAX_USES, (int) $max_uses ) );

			$wp_roles = function_exists( 'wp_roles' ) ? wp_roles()->get_names() : array( 'administrator' => 'Administrator' );
			if ( ! isset( $wp_roles[ $role ] ) ) {
				return new WP_Error( 'invalid_role', __( 'Invalid role selected for temporary access.', 'cope-login' ) );
			}

			$creator_id    = get_current_user_id();
			$creator_user  = $creator_id > 0 ? get_userdata( $creator_id ) : false;
			$creator_login = ( $creator_user instanceof WP_User ) ? $creator_user->user_login : ( ( defined( 'WP_CLI' ) && WP_CLI ) ? 'WP-CLI' : 'system' );

			$link_id   = 'tmp_' . $this->generate_random_token( 6 );
			$raw_token = $this->generate_random_token( 24 );
			$now       = time();
			$expires   = $now + ( $hours * HOUR_IN_SECONDS );
			$username  = 'copewp_' . $link_id;
			$email     = is_email( $label ) ? $label : $username . '@invalid.local';

			if ( email_exists( $email ) ) {
				$email = $username . '@invalid.local';
			}

			$display_label = '' !== $label ? $label : $username;

			$user_id = wp_insert_user(
				array(
					'user_login'   => $username,
					'user_pass'    => $this->generate_random_token( 32 ),
					'user_email'   => $email,
					'display_name' => $display_label,
					'role'         => $role,
				)
			);

			if ( is_wp_error( $user_id ) ) {
				return $user_id;
			}

			update_user_meta( $user_id, self::TEMP_USER_META, $link_id );

			$links             = self::get_temp_links();
			$links[ $link_id ] = array(
				'user_id'          => (int) $user_id,
				'label'            => $display_label,
				'role'             => $role,
				'token_hash'       => hash_hmac( 'sha256', $raw_token, wp_salt( 'auth' ) ),
				'expires'          => $expires,
				'hours'            => $hours,
				'max_uses'         => $max_uses,
				'uses'             => 0,
				'created_by'       => (int) $creator_id,
				'created_by_login' => $creator_login,
				'created_at'       => $now,
			);
			update_option( self::TEMP_LINKS_OPTION, $links, false );

			$stats = self::get_temp_stats();
			++$stats['total_created'];
			$stats['by_user'][ $creator_login ] = ( isset( $stats['by_user'][ $creator_login ] ) ? (int) $stats['by_user'][ $creator_login ] : 0 ) + 1;
			array_unshift(
				$stats['history'],
				array(
					'link_id'          => $link_id,
					'label'            => $display_label,
					'role'             => $role,
					'hours'            => $hours,
					'max_uses'         => $max_uses,
					'created_by'       => (int) $creator_id,
					'created_by_login' => $creator_login,
					'created_at'       => $now,
				)
			);
			if ( count( $stats['history'] ) > 100 ) {
				$stats['history'] = array_slice( $stats['history'], 0, 100 );
			}
			update_option( self::TEMP_STATS_OPTION, $stats, false );

			$url = add_query_arg(
				array(
					'copewp_temp_id'    => $link_id,
					'copewp_temp_token' => $raw_token,
				),
				$this->get_custom_login_url()
			);

			if ( $this->audit ) {
				$client_ip = $this->security ? $this->security->get_client_ip() : '0.0.0.0';
				$this->audit->log(
					'temp_link_created',
					sprintf( '%s by %s (%dh, max %dx)', $display_label, $creator_login, $hours, $max_uses ),
					$client_ip
				);
			}

			return array(
				'link_id'          => $link_id,
				'url'              => $url,
				'label'            => $display_label,
				'role'             => $role,
				'hours'            => $hours,
				'expires'          => $expires,
				'max_uses'         => $max_uses,
				'created_by_login' => $creator_login,
				'created_at'       => $now,
				'total_created'    => $stats['total_created'],
				'by_user'          => $stats['by_user'],
			);
		}

		/**
		 * Retrieve cumulative temporary link creation statistics and bounded history log.
		 *
		 * @return array
		 */
		public static function get_temp_stats() {
			$raw     = get_option( self::TEMP_STATS_OPTION, array() );
			$raw     = is_array( $raw ) ? $raw : array();
			$by_user = isset( $raw['by_user'] ) && is_array( $raw['by_user'] ) ? $raw['by_user'] : array();
			$history = isset( $raw['history'] ) && is_array( $raw['history'] ) ? $raw['history'] : array();

			return array(
				'total_created' => isset( $raw['total_created'] ) ? absint( $raw['total_created'] ) : 0,
				'by_user'       => $by_user,
				'history'       => $history,
			);
		}

		/**
		 * Verify and authenticate a temporary access link token.
		 *
		 * @param string $link_id   Link ID.
		 * @param string $raw_token Plaintext token from URL.
		 * @return bool
		 */
		public function process_temp_link_token( $link_id, $raw_token ) {
			$link_id   = sanitize_key( (string) $link_id );
			$raw_token = (string) $raw_token;
			$client_ip = $this->security ? $this->security->get_client_ip() : '0.0.0.0';

			if ( '' === $link_id || '' === $raw_token || $this->is_request_ip_locked() ) {
				$this->fail_token_redirect();
				return false;
			}

			$links = self::get_temp_links();
			if ( ! isset( $links[ $link_id ] ) ) {
				$this->record_token_failure( 'temp-' . $link_id );
				$this->fail_token_redirect();
				return false;
			}

			$entry    = $links[ $link_id ];
			$expected = hash_hmac( 'sha256', $raw_token, wp_salt( 'auth' ) );
			if ( ! hash_equals( (string) $entry['token_hash'], $expected ) ) {
				if ( $this->audit ) {
					$this->audit->log( 'temp_link_invalid', $link_id, $client_ip );
				}
				$this->record_token_failure( 'temp-' . $link_id );
				$this->fail_token_redirect();
				return false;
			}

			if ( (int) $entry['expires'] < time() || ( (int) $entry['max_uses'] > 0 && (int) $entry['uses'] >= (int) $entry['max_uses'] ) ) {
				$this->revoke_temp_link( $link_id );
				$this->fail_token_redirect();
				return false;
			}

			$user = get_user_by( 'id', (int) $entry['user_id'] );
			if ( ! ( $user instanceof WP_User ) ) {
				$this->revoke_temp_link( $link_id );
				$this->fail_token_redirect();
				return false;
			}

			// Increment usage counter before completing sign-in.
			$links[ $link_id ]['uses'] = (int) $entry['uses'] + 1;
			update_option( self::TEMP_LINKS_OPTION, $links, false );

			$this->complete_passwordless_login( $user, 'temp_login', $client_ip );
			return true;
		}

		/**
		 * Revoke a temporary access link, destroy its sessions, and clean up its temporary user account.
		 *
		 * @param string $link_id Temporary access link ID.
		 * @return bool
		 */
		public function revoke_temp_link( $link_id ) {
			$link_id = sanitize_key( (string) $link_id );
			$links   = get_option( self::TEMP_LINKS_OPTION, array() );
			if ( ! is_array( $links ) || ! isset( $links[ $link_id ] ) ) {
				return false;
			}

			$user_id = (int) $links[ $link_id ]['user_id'];
			unset( $links[ $link_id ] );
			update_option( self::TEMP_LINKS_OPTION, $links, false );

			if ( $user_id > 0 ) {
				self::cleanup_temp_user_account( $user_id, $link_id );
			}

			return true;
		}

		/**
		 * Destroy sessions and delete a temporary user account if its meta marker matches.
		 *
		 * @param int    $user_id WordPress user ID.
		 * @param string $link_id Expected link ID marker.
		 * @return void
		 */
		private static function cleanup_temp_user_account( $user_id, $link_id ) {
			$user_id = (int) $user_id;
			if ( $user_id <= 0 ) {
				return;
			}
			if ( class_exists( 'WP_Session_Tokens' ) ) {
				WP_Session_Tokens::get_instance( $user_id )->destroy_all();
			}
			if ( (string) get_user_meta( $user_id, self::TEMP_USER_META, true ) === (string) $link_id ) {
				if ( is_multisite() && file_exists( ABSPATH . 'wp-admin/includes/ms.php' ) ) {
					require_once ABSPATH . 'wp-admin/includes/ms.php';
				}
				if ( ! function_exists( 'wp_delete_user' ) && file_exists( ABSPATH . 'wp-admin/includes/user.php' ) ) {
					require_once ABSPATH . 'wp-admin/includes/user.php';
				}
				if ( is_multisite() && function_exists( 'wpmu_delete_user' ) ) {
					wpmu_delete_user( $user_id );
				} elseif ( function_exists( 'wp_delete_user' ) ) {
					wp_delete_user( $user_id );
				}
			}
		}

		/**
		 * Enforce hard expiry on every request: terminate active sessions of expired or revoked temp accounts.
		 *
		 * @return void
		 */
		public function enforce_active_temp_session() {
			if ( ! is_user_logged_in() ) {
				return;
			}
			$user_id = get_current_user_id();
			$link_id = (string) get_user_meta( $user_id, self::TEMP_USER_META, true );
			if ( '' === $link_id ) {
				return;
			}

			$links = self::get_temp_links();
			if ( ! isset( $links[ $link_id ] ) || (int) $links[ $link_id ]['expires'] <= time() ) {
				self::cleanup_temp_user_account( $user_id, $link_id );
				if ( function_exists( 'wp_logout' ) ) {
					wp_logout();
				}
			}
		}

		/**
		 * Retrieve all temporary access links, pruning expired ones safely.
		 *
		 * @return array
		 */
		public static function get_temp_links() {
			$links = get_option( self::TEMP_LINKS_OPTION, array() );
			if ( ! is_array( $links ) ) {
				return array();
			}

			$now     = time();
			$changed = false;
			foreach ( $links as $id => $entry ) {
				if ( empty( $entry['expires'] ) || (int) $entry['expires'] <= $now ) {
					$uid = isset( $entry['user_id'] ) ? (int) $entry['user_id'] : 0;
					self::cleanup_temp_user_account( $uid, (string) $id );
					unset( $links[ $id ] );
					$changed = true;
				}
			}

			if ( $changed ) {
				update_option( self::TEMP_LINKS_OPTION, $links, false );
			}

			return $links;
		}

		/**
		 * Prevent temporary access accounts from logging in via passwords or email+password.
		 *
		 * @param WP_User|WP_Error|null $user     User or error.
		 * @param string                $username Username or email.
		 * @param string                $password Password.
		 * @return WP_User|WP_Error|null
		 */
		public function block_expired_temp_user_password_login( $user, $username, $password ) {
			unset( $password );
			if ( $user instanceof WP_User && self::is_temp_user( $user->ID ) ) {
				return new WP_Error(
					'copewp_temp_password_blocked',
					__( 'Temporary access accounts can only sign in using their issued access link.', 'cope-login' )
				);
			}
			if ( '' === $username ) {
				return $user;
			}
			$account = false !== strpos( $username, '@' ) ? get_user_by( 'email', $username ) : get_user_by( 'login', $username );
			if ( ! ( $account instanceof WP_User ) ) {
				$account = get_user_by( 'login', $username );
			}
			if ( $account instanceof WP_User && self::is_temp_user( $account->ID ) ) {
				return new WP_Error(
					'copewp_temp_password_blocked',
					__( 'Temporary access accounts can only sign in using their issued access link.', 'cope-login' )
				);
			}
			return $user;
		}

		/**
		 * Block password resets for managed temporary access accounts.
		 *
		 * @param bool $allow   Whether password reset is allowed.
		 * @param int  $user_id WordPress user ID.
		 * @return bool
		 */
		public function block_temp_user_password_reset( $allow, $user_id ) {
			if ( self::is_temp_user( $user_id ) ) {
				return false;
			}
			return $allow;
		}

		/**
		 * Hide profile password change fields on temporary access accounts.
		 *
		 * @param bool         $show Whether to display password fields.
		 * @param WP_User|null $user Profile user object.
		 * @return bool
		 */
		public function block_temp_user_password_fields( $show, $user = null ) {
			if ( $user instanceof WP_User && self::is_temp_user( $user->ID ) ) {
				return false;
			}
			return $show;
		}

		/**
		 * Disable Application Passwords for managed temporary access accounts.
		 *
		 * @param bool         $available Whether Application Passwords are available.
		 * @param WP_User|null $user      User object.
		 * @return bool
		 */
		public function block_temp_user_app_passwords( $available, $user = null ) {
			if ( $user instanceof WP_User && self::is_temp_user( $user->ID ) ) {
				return false;
			}
			return $available;
		}

		/**
		 * Complete passwordless authentication and redirect to destination.
		 *
		 * @param WP_User $user      Authenticated user.
		 * @param string  $event     Audit event name.
		 * @param string  $client_ip Client IP address.
		 * @return void
		 */
		private function complete_passwordless_login( $user, $event, $client_ip ) {
			wp_set_current_user( $user->ID );
			wp_set_auth_cookie( $user->ID, false );

			if ( $this->audit ) {
				$this->audit->log( $event, $user->user_login, $client_ip );
			}

			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Applying core WordPress login_redirect filter.
			$redirect_to = apply_filters( 'login_redirect', admin_url(), admin_url(), $user );
			if ( ! is_string( $redirect_to ) || '' === $redirect_to ) {
				$redirect_to = admin_url();
			}

			// Do not issue redirect exit when running headless PHP CLI unit tests.
			if ( 'cli' === PHP_SAPI && ! defined( 'WP_CLI' ) ) {
				return;
			}

			wp_safe_redirect( $redirect_to );
			exit;
		}

		/**
		 * Redirect back to custom login screen with an invalid-token error flag.
		 *
		 * @return void
		 */
		private function fail_token_redirect() {
			if ( 'cli' === PHP_SAPI && ! defined( 'WP_CLI' ) ) {
				return;
			}
			wp_safe_redirect( add_query_arg( 'copewp_token_error', '1', $this->get_custom_login_url() ) );
			exit;
		}

		/**
		 * Generate a URL-safe random hexadecimal token.
		 *
		 * @param int $bytes Number of random bytes.
		 * @return string
		 */
		private function generate_random_token( $bytes = 24 ) {
			if ( function_exists( 'random_bytes' ) ) {
				try {
					return bin2hex( random_bytes( $bytes ) );
				} catch ( Exception $e ) {
					unset( $e );
				}
			}
			return wp_generate_password( $bytes * 2, false, false );
		}
	}
}
