<?php
/**
 * WebAuthn / FIDO2 Passkey Authentication & Recovery Codes for Cope Login
 *
 * Implements zero-dependency FIDO2/WebAuthn registration and assertion verification
 * (ES256 / P-256 and RS256 / RSA) using native PHP OpenSSL, per-role enforcement,
 * profile passkey management, and single-use hashed recovery codes.
 *
 * @package Cope_Login
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Copewp_Login_Passkeys' ) ) {

	/**
	 * Class Copewp_Login_Passkeys
	 */
	class Copewp_Login_Passkeys {

		/**
		 * User meta storing registered WebAuthn credentials.
		 *
		 * @var string
		 */
		const CREDENTIALS_META = 'copewp_webauthn_credentials';

		/**
		 * Option mapping credential IDs to WordPress user IDs for O(1) login lookup.
		 *
		 * @var string
		 */
		const INDEX_OPTION = 'cope_login_passkey_index';

		/**
		 * User meta storing hashed single-use recovery codes.
		 *
		 * @var string
		 */
		const RECOVERY_META = 'copewp_recovery_codes';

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

			$opts = Copewp_Login_Security::get_options();

			// Authenticated Profile management AJAX & UI (available when enabled or to manage existing keys).
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_profile_assets' ) );
			add_action( 'show_user_profile', array( $this, 'render_profile_section' ) );
			add_action( 'edit_user_profile', array( $this, 'render_profile_section' ) );
			add_action( 'wp_ajax_copewp_passkey_delete', array( $this, 'ajax_delete_credential' ) );

			if ( empty( $opts['enable_passkeys'] ) ) {
				return;
			}

			// Login page Passkey UI & script.
			add_action( 'login_enqueue_scripts', array( $this, 'enqueue_login_assets' ) );
			add_action( 'login_form', array( $this, 'render_login_passkey_button' ), 20 );
			add_action( 'login_form_copewp_recovery', array( $this, 'render_recovery_screen' ) );

			// Unauthenticated login AJAX endpoints.
			add_action( 'wp_ajax_nopriv_copewp_passkey_login_begin', array( $this, 'ajax_login_begin' ) );
			add_action( 'wp_ajax_copewp_passkey_login_begin', array( $this, 'ajax_login_begin' ) );
			add_action( 'wp_ajax_nopriv_copewp_passkey_login_verify', array( $this, 'ajax_login_verify' ) );
			add_action( 'wp_ajax_copewp_passkey_login_verify', array( $this, 'ajax_login_verify' ) );

			// Registration & recovery code AJAX endpoints (active when Passkeys enabled).
			add_action( 'wp_ajax_copewp_passkey_register_begin', array( $this, 'ajax_register_begin' ) );
			add_action( 'wp_ajax_copewp_passkey_register_finish', array( $this, 'ajax_register_finish' ) );
			add_action( 'wp_ajax_copewp_passkey_regen_recovery', array( $this, 'ajax_regen_recovery' ) );

			// Per-role passwordless enforcement policy.
			add_filter( 'authenticate', array( $this, 'enforce_role_passkey_policy' ), 30, 3 );
		}

		/**
		 * Base64url-encode binary string.
		 *
		 * @param string $data Binary data.
		 * @return string
		 */
		public static function base64url_encode( $data ) {
			return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		}

		/**
		 * Base64url-decode string into raw binary.
		 *
		 * @param string $data Encoded string.
		 * @return string|false
		 */
		public static function base64url_decode( $data ) {
			$data = strtr( (string) $data, '-_', '+/' );
			$pad  = strlen( $data ) % 4;
			if ( $pad > 0 ) {
				$data .= str_repeat( '=', 4 - $pad );
			}
			return base64_decode( $data, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		}

		/**
		 * Compute expected WebAuthn Relying Party ID (lowercase site host).
		 *
		 * @return string
		 */
		public static function get_rp_id() {
			$host = wp_parse_url( home_url(), PHP_URL_HOST );
			return $host ? strtolower( (string) $host ) : 'localhost';
		}

		/**
		 * Compute expected WebAuthn Origin (scheme://host[:port]).
		 *
		 * @return string
		 */
		public static function get_expected_origin() {
			$parsed = wp_parse_url( home_url() );
			$scheme = isset( $parsed['scheme'] ) ? strtolower( $parsed['scheme'] ) : 'https';
			$host   = isset( $parsed['host'] ) ? strtolower( $parsed['host'] ) : 'localhost';
			$origin = $scheme . '://' . $host;
			if ( ! empty( $parsed['port'] ) ) {
				$port = (int) $parsed['port'];
				if ( ! ( ( 'https' === $scheme && 443 === $port ) || ( 'http' === $scheme && 80 === $port ) ) ) {
					$origin .= ':' . $port;
				}
			}
			return $origin;
		}

		/**
		 * Retrieve all WebAuthn credentials registered for a user.
		 *
		 * @param int $user_id WordPress user ID.
		 * @return array
		 */
		public static function get_user_credentials( $user_id ) {
			$creds = get_user_meta( (int) $user_id, self::CREDENTIALS_META, true );
			return is_array( $creds ) ? $creds : array();
		}

		/**
		 * Delete all Passkeys and index entries for a user (device recovery reset).
		 *
		 * @param int $user_id WordPress user ID.
		 * @return int Number of credentials removed.
		 */
		public static function reset_user_credentials( $user_id ) {
			$user_id = (int) $user_id;
			$creds   = self::get_user_credentials( $user_id );
			$count   = count( $creds );

			delete_user_meta( $user_id, self::CREDENTIALS_META );

			$index = get_option( self::INDEX_OPTION, array() );
			if ( is_array( $index ) ) {
				foreach ( $index as $cred_id => $owner_id ) {
					if ( (int) $owner_id === $user_id ) {
						unset( $index[ $cred_id ] );
					}
				}
				update_option( self::INDEX_OPTION, $index, false );
			}

			return $count;
		}

		/**
		 * Enqueue WebAuthn helper script on custom login page.
		 *
		 * @return void
		 */
		public function enqueue_login_assets() {
			$js_path = plugin_dir_path( __DIR__ ) . 'assets/js/copewp-passkeys.js';
			wp_enqueue_script(
				'copewp-passkeys',
				plugin_dir_url( __DIR__ ) . 'assets/js/copewp-passkeys.js',
				array(),
				file_exists( $js_path ) ? (string) filemtime( $js_path ) : '1.4.0',
				true
			);
			wp_localize_script(
				'copewp-passkeys',
				'copewpPasskeyVars',
				array(
					'ajax_url'    => admin_url( 'admin-ajax.php' ),
					'login_nonce' => wp_create_nonce( 'copewp_passkey_login' ),
					'strings'     => array(
						'unsupported'   => __( 'Passkeys are not supported in this browser.', 'cope-login' ),
						'httpsRequired' => __( 'Passkeys require an HTTPS connection (or localhost).', 'cope-login' ),
						'signingIn'     => __( 'Waiting for biometric or security key...', 'cope-login' ),
						'failed'        => __( 'Passkey verification failed. Please try again or use your recovery code.', 'cope-login' ),
					),
				)
			);
		}

		/**
		 * Enqueue WebAuthn helper script on user profile pages.
		 *
		 * @param string $hook Current admin page hook.
		 * @return void
		 */
		public function enqueue_profile_assets( $hook ) {
			if ( ! in_array( $hook, array( 'profile.php', 'user-edit.php' ), true ) ) {
				return;
			}
			$js_path = plugin_dir_path( __DIR__ ) . 'assets/js/copewp-passkeys.js';
			wp_enqueue_script(
				'copewp-passkeys',
				plugin_dir_url( __DIR__ ) . 'assets/js/copewp-passkeys.js',
				array(),
				file_exists( $js_path ) ? (string) filemtime( $js_path ) : '1.4.0',
				true
			);
			wp_localize_script(
				'copewp-passkeys',
				'copewpPasskeyVars',
				array(
					'ajax_url' => admin_url( 'admin-ajax.php' ),
					'nonce'    => wp_create_nonce( 'copewp_passkey_profile' ),
					'strings'  => array(
						'unsupported'   => __( 'Passkeys are not supported in this browser.', 'cope-login' ),
						'httpsRequired' => __( 'Passkeys require an HTTPS connection (or localhost).', 'cope-login' ),
						'registering'   => __( 'Follow your browser prompt to register your Passkey...', 'cope-login' ),
						'registered'    => __( 'Passkey registered! Save your recovery codes below before leaving this page.', 'cope-login' ),
						'failed'        => __( 'Passkey registration failed.', 'cope-login' ),
						'defaultLabel'  => __( 'Device Passkey', 'cope-login' ),
					),
				)
			);
		}

		/**
		 * Render "Sign in with Passkey" button and recovery link on the custom login form.
		 *
		 * @return void
		 */
		public function render_login_passkey_button() {
			$slug      = get_option( 'copewp_page_slug', 'login' );
			$slug      = $slug ? $slug : 'login';
			$login_url = get_option( 'permalink_structure' ) ? trailingslashit( home_url( '/' . $slug ) ) : home_url( '/?' . $slug );
			$rec_url   = add_query_arg( 'action', 'copewp_recovery', $login_url );
			?>
			<div class="copewp-passkey-login-box" style="margin:14px 0 6px;padding-top:12px;border-top:1px solid #e2e8f0;clear:both;">
				<button type="button" id="copewp-passkey-login-btn" class="button button-secondary" style="width:100%;min-height:36px;justify-content:center;">
					<?php esc_html_e( 'Sign in with Passkey', 'cope-login' ); ?>
				</button>
				<p id="copewp-passkey-login-status" style="margin:8px 0 0;font-size:12px;color:#475569;display:none;"></p>
				<p style="margin:8px 0 0;text-align:center;font-size:12px;">
					<a href="<?php echo esc_url( $rec_url ); ?>"><?php esc_html_e( 'Lost your Passkey device? Use a recovery code', 'cope-login' ); ?></a>
				</p>
			</div>
			<?php
		}

		/**
		 * Render WebAuthn Passkey & Recovery Codes section on the WordPress User Profile page.
		 *
		 * @param WP_User $user Profile user.
		 * @return void
		 */
		public function render_profile_section( $user ) {
			if ( ! ( $user instanceof WP_User ) ) {
				return;
			}
			if ( class_exists( 'Copewp_Login_Magic' ) && Copewp_Login_Magic::is_temp_user( $user->ID ) ) {
				return;
			}
			$is_own_profile = get_current_user_id() === (int) $user->ID;
			$can_admin      = current_user_can( 'edit_user', $user->ID );
			if ( ! $is_own_profile && ! $can_admin ) {
				return;
			}
			$opts       = Copewp_Login_Security::get_options();
			$is_enabled = ! empty( $opts['enable_passkeys'] );
			$creds      = self::get_user_credentials( $user->ID );
			if ( ! $is_enabled && empty( $creds ) ) {
				return;
			}
			$recovery   = get_user_meta( $user->ID, self::RECOVERY_META, true );
			$codes_left = is_array( $recovery ) ? count( $recovery ) : 0;
			?>
			<h2><?php esc_html_e( 'Cope Login — Passkeys (WebAuthn / FIDO2)', 'cope-login' ); ?></h2>
			<?php if ( ! $is_enabled ) : ?>
				<p class="description"><?php esc_html_e( 'Passkey sign-in is currently turned off in Cope Login Settings. You can still review or remove existing Passkeys below.', 'cope-login' ); ?></p>
			<?php endif; ?>
			<div class="table-container" style="overflow-x:auto;">
			<table class="form-table" role="presentation">
				<tbody>
					<tr>
						<th scope="row"><?php esc_html_e( 'Registered Passkeys', 'cope-login' ); ?></th>
						<td>
							<?php if ( empty( $creds ) ) : ?>
								<p class="description" id="copewp-profile-no-passkeys"><?php esc_html_e( 'No Passkeys registered yet.', 'cope-login' ); ?></p>
							<?php else : ?>
								<ul id="copewp-profile-passkey-list" style="margin:0 0 12px;padding:0;list-style:none;max-width:520px;">
									<?php foreach ( $creds as $cred_id => $cred ) : ?>
										<li data-cred-id="<?php echo esc_attr( $cred_id ); ?>" style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:8px 12px;border:1px solid #dcdcde;border-radius:6px;margin-bottom:8px;background:#fff;">
											<div>
												<strong><?php echo esc_html( ! empty( $cred['label'] ) ? $cred['label'] : __( 'Passkey', 'cope-login' ) ); ?></strong>
												<div class="description" style="margin:2px 0 0;">
													<?php
													$created   = ! empty( $cred['created_at'] ) ? gmdate( 'Y-m-d H:i', (int) $cred['created_at'] ) . ' UTC' : '-';
													$last_used = ! empty( $cred['last_used_at'] ) ? gmdate( 'Y-m-d H:i', (int) $cred['last_used_at'] ) . ' UTC' : __( 'Never', 'cope-login' );
													printf(
														/* translators: 1: Created timestamp, 2: Last used timestamp. */
														esc_html__( 'Added: %1$s | Last used: %2$s', 'cope-login' ),
														esc_html( $created ),
														esc_html( $last_used )
													);
													?>
												</div>
											</div>
											<button type="button" class="button button-link-delete copewp-delete-passkey" data-user-id="<?php echo esc_attr( $user->ID ); ?>" data-cred-id="<?php echo esc_attr( $cred_id ); ?>">
												<?php esc_html_e( 'Remove', 'cope-login' ); ?>
											</button>
										</li>
									<?php endforeach; ?>
								</ul>
							<?php endif; ?>

							<?php if ( $is_own_profile && $is_enabled ) : ?>
								<div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-top:8px;">
									<input type="text" id="copewp-passkey-label" class="regular-text" placeholder="<?php esc_attr_e( 'Key nickname (e.g. MacBook Touch ID)', 'cope-login' ); ?>" style="max-width:260px;" />
									<button type="button" id="copewp-register-passkey-btn" class="button button-primary">
										<?php esc_html_e( 'Register New Passkey', 'cope-login' ); ?>
									</button>
								</div>
								<p id="copewp-profile-passkey-status" class="description" style="margin-top:8px;"></p>
							<?php elseif ( ! $is_own_profile ) : ?>
								<p class="description" style="margin-top:8px;">
									<?php esc_html_e( 'Passkeys must be registered directly by this user from their own Profile page. Administrators can remove lost Passkeys here to restore account access.', 'cope-login' ); ?>
								</p>
							<?php endif; ?>
						</td>
					</tr>
					<?php if ( $is_enabled || ! empty( $creds ) ) : ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Device Recovery Codes', 'cope-login' ); ?></th>
						<td>
							<p class="description">
								<?php
								printf(
									/* translators: %d: Number of unused single-use recovery codes. */
									esc_html__( 'Unused single-use recovery codes remaining: %d.', 'cope-login' ),
									(int) $codes_left
								);
								?>
							</p>
							<?php if ( $is_own_profile && $is_enabled ) : ?>
								<?php if ( ! empty( $creds ) && $codes_left <= 2 ) : ?>
									<p class="description" style="color:#b45309;font-weight:600;">
										<?php esc_html_e( 'Low recovery codes remaining. Generate fresh codes so you do not get locked out if your device is lost.', 'cope-login' ); ?>
									</p>
								<?php endif; ?>
								<p style="margin-top:8px;display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
									<button type="button" id="copewp-regen-recovery-btn" class="button button-secondary" data-user-id="<?php echo esc_attr( $user->ID ); ?>">
										<?php esc_html_e( 'Generate Fresh Recovery Codes', 'cope-login' ); ?>
									</button>
									<button type="button" id="copewp-copy-recovery-btn" class="button button-secondary" style="display:none;">
										<?php esc_html_e( 'Copy Codes', 'cope-login' ); ?>
									</button>
								</p>
								<pre id="copewp-recovery-codes-box" style="display:none;margin-top:10px;padding:12px;background:#f6f7f7;border:1px solid #dcdcde;border-radius:6px;max-width:320px;font-family:monospace;"></pre>
							<?php endif; ?>
						</td>
					</tr>
					<?php endif; ?>
				</tbody>
			</table>
			</div>
			<?php
		}

		/**
		 * AJAX: Start WebAuthn registration for the currently logged-in user.
		 *
		 * @return void
		 */
		public function ajax_register_begin() {
			check_ajax_referer( 'copewp_passkey_profile', '_wpnonce' );
			if ( ! is_user_logged_in() ) {
				wp_send_json_error( array( 'message' => __( 'Authentication required.', 'cope-login' ) ), 403 );
			}

			$user = wp_get_current_user();
			if ( class_exists( 'Copewp_Login_Magic' ) && Copewp_Login_Magic::is_temp_user( $user->ID ) ) {
				wp_send_json_error( array( 'message' => __( 'Temporary access accounts cannot register Passkeys.', 'cope-login' ) ), 403 );
			}
			$challenge    = self::generate_random_bytes( 32 );
			$challenge_b  = self::base64url_encode( $challenge );
			$challenge_id = 'reg_' . bin2hex( self::generate_random_bytes( 12 ) );

			set_transient(
				'copewp_wa_' . $challenge_id,
				array(
					'challenge' => $challenge_b,
					'user_id'   => (int) $user->ID,
					'mode'      => 'register',
				),
				5 * MINUTE_IN_SECONDS
			);

			$exclude = array();
			foreach ( array_keys( self::get_user_credentials( $user->ID ) ) as $cred_id ) {
				$exclude[] = array(
					'type' => 'public-key',
					'id'   => $cred_id,
				);
			}

			wp_send_json_success(
				array(
					'challengeId' => $challenge_id,
					'publicKey'   => array(
						'challenge'              => $challenge_b,
						'rp'                     => array(
							'name' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
							'id'   => self::get_rp_id(),
						),
						'user'                   => array(
							'id'          => self::base64url_encode( (string) $user->ID ),
							'name'        => $user->user_login,
							'displayName' => $user->display_name ? $user->display_name : $user->user_login,
						),
						'pubKeyCredParams'       => array(
							array(
								'type' => 'public-key',
								'alg'  => -7,
							),
							array(
								'type' => 'public-key',
								'alg'  => -257,
							),
						),
						'timeout'                => 60000,
						'attestation'            => 'none',
						'excludeCredentials'     => $exclude,
						'authenticatorSelection' => array(
							'residentKey'      => 'required',
							'userVerification' => 'preferred',
						),
					),
				)
			);
		}

		/**
		 * AJAX: Complete WebAuthn registration and store verified public key credential.
		 *
		 * @return void
		 */
		public function ajax_register_finish() {
			check_ajax_referer( 'copewp_passkey_profile', '_wpnonce' );
			if ( ! is_user_logged_in() ) {
				wp_send_json_error( array( 'message' => __( 'Authentication required.', 'cope-login' ) ), 403 );
			}

			// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$challenge_id = isset( $_POST['challengeId'] ) ? sanitize_key( wp_unslash( $_POST['challengeId'] ) ) : '';
			$client_b64   = isset( $_POST['clientDataJSON'] ) ? trim( (string) wp_unslash( $_POST['clientDataJSON'] ) ) : '';
			$att_b64      = isset( $_POST['attestationObject'] ) ? trim( (string) wp_unslash( $_POST['attestationObject'] ) ) : '';
			$label        = isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '';
			// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

			if ( class_exists( 'Copewp_Login_Magic' ) && Copewp_Login_Magic::is_temp_user( get_current_user_id() ) ) {
				wp_send_json_error( array( 'message' => __( 'Temporary access accounts cannot register Passkeys.', 'cope-login' ) ), 403 );
			}

			$result = $this->verify_registration_payload( get_current_user_id(), $challenge_id, $client_b64, $att_b64, $label );
			if ( is_wp_error( $result ) ) {
				wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
			}

			wp_send_json_success( $result );
		}

		/**
		 * Verify WebAuthn registration attestation payload and persist credential + recovery codes.
		 *
		 * @param int    $user_id      WordPress user ID.
		 * @param string $challenge_id Transient challenge ID.
		 * @param string $client_b64   Base64url clientDataJSON.
		 * @param string $att_b64      Base64url attestationObject.
		 * @param string $label        Human-readable label.
		 * @return array|WP_Error
		 */
		public function verify_registration_payload( $user_id, $challenge_id, $client_b64, $att_b64, $label = '' ) {
			$state = get_transient( 'copewp_wa_' . $challenge_id );
			delete_transient( 'copewp_wa_' . $challenge_id );

			if ( ! is_array( $state ) || 'register' !== $state['mode'] || (int) $state['user_id'] !== (int) $user_id ) {
				return new WP_Error( 'invalid_challenge', __( 'Passkey registration challenge expired or invalid.', 'cope-login' ) );
			}

			$client_json = self::base64url_decode( $client_b64 );
			$client_data = is_string( $client_json ) ? json_decode( $client_json, true ) : null;
			if ( ! is_array( $client_data ) || empty( $client_data['type'] ) || 'webauthn.create' !== $client_data['type'] ) {
				return new WP_Error( 'invalid_client_data', __( 'Invalid WebAuthn registration clientDataJSON.', 'cope-login' ) );
			}

			if ( empty( $client_data['challenge'] ) || ! hash_equals( (string) $state['challenge'], (string) $client_data['challenge'] ) ) {
				return new WP_Error( 'challenge_mismatch', __( 'WebAuthn challenge mismatch.', 'cope-login' ) );
			}

			if ( empty( $client_data['origin'] ) || ! hash_equals( self::get_expected_origin(), strtolower( (string) $client_data['origin'] ) ) ) {
				return new WP_Error( 'origin_mismatch', __( 'WebAuthn origin mismatch.', 'cope-login' ) );
			}

			$att_raw = self::base64url_decode( $att_b64 );
			if ( false === $att_raw ) {
				return new WP_Error( 'invalid_attestation', __( 'Invalid attestation encoding.', 'cope-login' ) );
			}

			$offset = 0;
			$att    = self::decode_cbor( $att_raw, $offset );
			if ( ! is_array( $att ) || empty( $att['authData'] ) ) {
				return new WP_Error( 'invalid_cbor', __( 'Unable to decode WebAuthn attestation object.', 'cope-login' ) );
			}

			$auth_data = (string) $att['authData'];
			if ( strlen( $auth_data ) < 55 ) {
				return new WP_Error( 'short_auth_data', __( 'Authenticator data is truncated.', 'cope-login' ) );
			}

			$rp_hash = substr( $auth_data, 0, 32 );
			if ( ! hash_equals( hash( 'sha256', self::get_rp_id(), true ), $rp_hash ) ) {
				return new WP_Error( 'rpid_mismatch', __( 'RP ID hash mismatch.', 'cope-login' ) );
			}

			$flags = ord( $auth_data[32] );
			if ( 0 === ( $flags & 0x01 ) || 0 === ( $flags & 0x40 ) ) {
				return new WP_Error( 'missing_flags', __( 'Authenticator did not attest user presence or credential data.', 'cope-login' ) );
			}

			$sign_parts = unpack( 'Ncount', substr( $auth_data, 33, 4 ) );
			$sign_count = isset( $sign_parts['count'] ) ? (int) $sign_parts['count'] : 0;

			$cred_len_parts = unpack( 'nlen', substr( $auth_data, 53, 2 ) );
			$cred_len       = isset( $cred_len_parts['len'] ) ? (int) $cred_len_parts['len'] : 0;
			if ( $cred_len <= 0 || strlen( $auth_data ) < ( 55 + $cred_len ) ) {
				return new WP_Error( 'invalid_cred_len', __( 'Invalid attested credential ID length.', 'cope-login' ) );
			}

			$cred_id_raw = substr( $auth_data, 55, $cred_len );
			$cred_id_b64 = self::base64url_encode( $cred_id_raw );
			$cose_offset = 55 + $cred_len;
			$cose_key    = self::decode_cbor( $auth_data, $cose_offset );
			$pem_data    = self::cose_to_pem( $cose_key );

			if ( is_wp_error( $pem_data ) ) {
				return $pem_data;
			}

			$creds                 = self::get_user_credentials( $user_id );
			$creds[ $cred_id_b64 ] = array(
				'credential_id'  => $cred_id_b64,
				'public_key_pem' => $pem_data['pem'],
				'alg'            => $pem_data['alg'],
				'sign_count'     => $sign_count,
				'label'          => '' !== $label ? $label : __( 'Device Passkey', 'cope-login' ),
				'created_at'     => time(),
				'last_used_at'   => 0,
			);
			update_user_meta( $user_id, self::CREDENTIALS_META, $creds );

			$index                 = get_option( self::INDEX_OPTION, array() );
			$index                 = is_array( $index ) ? $index : array();
			$index[ $cred_id_b64 ] = (int) $user_id;
			update_option( self::INDEX_OPTION, $index, false );

			// Generate recovery codes if user doesn't have any yet.
			$existing_recovery = get_user_meta( $user_id, self::RECOVERY_META, true );
			$new_plain_codes   = array();
			if ( ! is_array( $existing_recovery ) || empty( $existing_recovery ) ) {
				$new_plain_codes = $this->generate_and_store_recovery_codes( $user_id );
			}

			return array(
				'credential_id'  => $cred_id_b64,
				'label'          => $creds[ $cred_id_b64 ]['label'],
				'recovery_codes' => $new_plain_codes,
			);
		}

		/**
		 * AJAX: Begin discoverable Passkey sign-in challenge (zero user enumeration).
		 *
		 * @return void
		 */
		public function ajax_login_begin() {
			check_ajax_referer( 'copewp_passkey_login', '_wpnonce' );

			$opts = Copewp_Login_Security::get_options();
			if ( empty( $opts['enable_passkeys'] ) ) {
				wp_send_json_error( array( 'message' => __( 'Passkey login is disabled.', 'cope-login' ) ), 403 );
			}

			$client_ip = $this->security ? $this->security->get_client_ip() : '0.0.0.0';
			$lockouts  = Copewp_Login_Security::get_active_lockouts();
			$ip_hash   = md5( $client_ip );
			if ( ! empty( $opts['enable_rate_limit'] ) && ( ! $this->security || ! $this->security->is_ip_allowlisted( $client_ip ) ) ) {
				if ( isset( $lockouts[ $ip_hash ] ) && (int) $lockouts[ $ip_hash ]['until'] > time() ) {
					wp_send_json_error( array( 'message' => __( 'Too many failed attempts. Please wait before trying again.', 'cope-login' ) ), 429 );
				}
			}

			// Throttle challenge generation to prevent unauthenticated transient flooding.
			$rl_key   = 'copewp_wa_rl_' . $ip_hash;
			$rl_count = (int) get_transient( $rl_key );
			if ( $rl_count >= 20 ) {
				wp_send_json_error( array( 'message' => __( 'Too many Passkey requests. Please wait a few minutes.', 'cope-login' ) ), 429 );
			}
			set_transient( $rl_key, $rl_count + 1, 5 * MINUTE_IN_SECONDS );

			$challenge    = self::generate_random_bytes( 32 );
			$challenge_b  = self::base64url_encode( $challenge );
			$challenge_id = 'auth_' . bin2hex( self::generate_random_bytes( 12 ) );

			set_transient(
				'copewp_wa_' . $challenge_id,
				array(
					'challenge' => $challenge_b,
					'mode'      => 'assert',
				),
				5 * MINUTE_IN_SECONDS
			);

			wp_send_json_success(
				array(
					'challengeId' => $challenge_id,
					'publicKey'   => array(
						'challenge'        => $challenge_b,
						'rpId'             => self::get_rp_id(),
						'timeout'          => 60000,
						'userVerification' => 'preferred',
						'allowCredentials' => array(),
					),
				)
			);
		}

		/**
		 * AJAX: Verify WebAuthn assertion and sign in owning user.
		 *
		 * @return void
		 */
		public function ajax_login_verify() {
			check_ajax_referer( 'copewp_passkey_login', '_wpnonce' );

			$client_ip = $this->security ? $this->security->get_client_ip() : '0.0.0.0';
			$opts      = Copewp_Login_Security::get_options();
			if ( empty( $opts['enable_passkeys'] ) ) {
				wp_send_json_error( array( 'message' => __( 'Passkey login is disabled.', 'cope-login' ) ), 403 );
			}

			$lockouts = Copewp_Login_Security::get_active_lockouts();
			$ip_hash  = md5( $client_ip );

			if ( ! empty( $opts['enable_rate_limit'] ) && ( ! $this->security || ! $this->security->is_ip_allowlisted( $client_ip ) ) ) {
				if ( isset( $lockouts[ $ip_hash ] ) && (int) $lockouts[ $ip_hash ]['until'] > time() ) {
					wp_send_json_error( array( 'message' => __( 'Too many failed attempts. Please wait before trying again.', 'cope-login' ) ), 429 );
				}
			}

			// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$challenge_id = isset( $_POST['challengeId'] ) ? sanitize_key( wp_unslash( $_POST['challengeId'] ) ) : '';
			$cred_id      = isset( $_POST['credentialId'] ) ? trim( (string) wp_unslash( $_POST['credentialId'] ) ) : '';
			$client_b64   = isset( $_POST['clientDataJSON'] ) ? trim( (string) wp_unslash( $_POST['clientDataJSON'] ) ) : '';
			$auth_b64     = isset( $_POST['authenticatorData'] ) ? trim( (string) wp_unslash( $_POST['authenticatorData'] ) ) : '';
			$sig_b64      = isset( $_POST['signature'] ) ? trim( (string) wp_unslash( $_POST['signature'] ) ) : '';
			// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

			$user = $this->verify_assertion_payload( $challenge_id, $cred_id, $client_b64, $auth_b64, $sig_b64 );
			if ( is_wp_error( $user ) ) {
				if ( $this->security && ! empty( $opts['enable_rate_limit'] ) ) {
					$this->security->record_failed_attempt( 'passkey', $user );
				}
				wp_send_json_error( array( 'message' => $user->get_error_message() ), 401 );
			}

			wp_set_current_user( $user->ID );
			wp_set_auth_cookie( $user->ID, true );

			if ( $this->security ) {
				$this->security->on_successful_login( $user->user_login, $user );
			}
			if ( $this->audit ) {
				$this->audit->log( 'passkey_login', $user->user_login, $client_ip );
			}

			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Applying core WordPress login_redirect filter.
			$redirect_to = apply_filters( 'login_redirect', admin_url(), admin_url(), $user );
			if ( ! is_string( $redirect_to ) || '' === $redirect_to ) {
				$redirect_to = admin_url();
			}

			wp_send_json_success(
				array(
					'redirect' => $redirect_to,
				)
			);
		}

		/**
		 * Cryptographically verify a WebAuthn FIDO2 assertion payload.
		 *
		 * @param string $challenge_id Transient challenge ID.
		 * @param string $cred_id      Base64url credential ID.
		 * @param string $client_b64   Base64url clientDataJSON.
		 * @param string $auth_b64     Base64url authenticatorData.
		 * @param string $sig_b64      Base64url signature bytes.
		 * @return WP_User|WP_Error
		 */
		public function verify_assertion_payload( $challenge_id, $cred_id, $client_b64, $auth_b64, $sig_b64 ) {
			$state = get_transient( 'copewp_wa_' . $challenge_id );
			delete_transient( 'copewp_wa_' . $challenge_id );

			if ( ! is_array( $state ) || 'assert' !== $state['mode'] ) {
				return new WP_Error( 'invalid_challenge', __( 'Passkey sign-in challenge expired. Please try again.', 'cope-login' ) );
			}

			$client_json = self::base64url_decode( $client_b64 );
			$client_data = is_string( $client_json ) ? json_decode( $client_json, true ) : null;
			if ( ! is_array( $client_data ) || empty( $client_data['type'] ) || 'webauthn.get' !== $client_data['type'] ) {
				return new WP_Error( 'invalid_client_data', __( 'Invalid WebAuthn assertion type.', 'cope-login' ) );
			}

			if ( empty( $client_data['challenge'] ) || ! hash_equals( (string) $state['challenge'], (string) $client_data['challenge'] ) ) {
				return new WP_Error( 'challenge_mismatch', __( 'WebAuthn challenge verification failed.', 'cope-login' ) );
			}

			if ( empty( $client_data['origin'] ) || ! hash_equals( self::get_expected_origin(), strtolower( (string) $client_data['origin'] ) ) ) {
				return new WP_Error( 'origin_mismatch', __( 'WebAuthn origin mismatch.', 'cope-login' ) );
			}

			$auth_raw = self::base64url_decode( $auth_b64 );
			$sig_raw  = self::base64url_decode( $sig_b64 );
			if ( false === $auth_raw || false === $sig_raw || strlen( $auth_raw ) < 37 ) {
				return new WP_Error( 'invalid_auth_data', __( 'Malformed authenticator response.', 'cope-login' ) );
			}

			if ( ! hash_equals( hash( 'sha256', self::get_rp_id(), true ), substr( $auth_raw, 0, 32 ) ) ) {
				return new WP_Error( 'rpid_mismatch', __( 'WebAuthn RP ID hash mismatch.', 'cope-login' ) );
			}

			$flags = ord( $auth_raw[32] );
			if ( 0 === ( $flags & 0x01 ) ) {
				return new WP_Error( 'missing_presence', __( 'User presence verification required.', 'cope-login' ) );
			}

			$index = get_option( self::INDEX_OPTION, array() );
			if ( ! is_array( $index ) || empty( $index[ $cred_id ] ) ) {
				return new WP_Error( 'unknown_credential', __( 'Passkey not recognized for this site.', 'cope-login' ) );
			}

			$user_id = (int) $index[ $cred_id ];
			if ( class_exists( 'Copewp_Login_Magic' ) && Copewp_Login_Magic::is_temp_user( $user_id ) ) {
				return new WP_Error( 'temp_account_blocked', __( 'Temporary access accounts cannot sign in with Passkeys.', 'cope-login' ) );
			}
			$user  = get_user_by( 'id', $user_id );
			$creds = self::get_user_credentials( $user_id );

			if ( ! ( $user instanceof WP_User ) || empty( $creds[ $cred_id ]['public_key_pem'] ) ) {
				return new WP_Error( 'unknown_credential', __( 'Passkey credential is no longer valid.', 'cope-login' ) );
			}

			$signed_data = $auth_raw . hash( 'sha256', $client_json, true );
			$verified    = openssl_verify( $signed_data, $sig_raw, $creds[ $cred_id ]['public_key_pem'], OPENSSL_ALGO_SHA256 );
			if ( 1 !== $verified ) {
				return new WP_Error( 'bad_signature', __( 'Cryptographic Passkey signature check failed.', 'cope-login' ) );
			}

			$sign_parts     = unpack( 'Ncount', substr( $auth_raw, 33, 4 ) );
			$new_sign_count = isset( $sign_parts['count'] ) ? (int) $sign_parts['count'] : 0;
			$old_sign_count = isset( $creds[ $cred_id ]['sign_count'] ) ? (int) $creds[ $cred_id ]['sign_count'] : 0;
			if ( $old_sign_count > 0 && $new_sign_count > 0 && $new_sign_count <= $old_sign_count ) {
				return new WP_Error( 'cloned_authenticator', __( 'Passkey signature counter rollback detected.', 'cope-login' ) );
			}

			$creds[ $cred_id ]['sign_count']   = $new_sign_count;
			$creds[ $cred_id ]['last_used_at'] = time();
			update_user_meta( $user_id, self::CREDENTIALS_META, $creds );

			return $user;
		}

		/**
		 * AJAX: Delete a stored Passkey credential from a user profile.
		 *
		 * @return void
		 */
		public function ajax_delete_credential() {
			check_ajax_referer( 'copewp_passkey_profile', '_wpnonce' );
			// phpcs:disable WordPress.Security.NonceVerification.Missing
			$user_id = isset( $_POST['userId'] ) ? absint( $_POST['userId'] ) : 0;
			$cred_id = isset( $_POST['credId'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['credId'] ) ) ) : '';
			// phpcs:enable WordPress.Security.NonceVerification.Missing

			if ( $user_id <= 0 || ! ( get_current_user_id() === $user_id || current_user_can( 'edit_user', $user_id ) ) ) {
				wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'cope-login' ) ), 403 );
			}

			$creds = self::get_user_credentials( $user_id );
			if ( isset( $creds[ $cred_id ] ) ) {
				unset( $creds[ $cred_id ] );
				update_user_meta( $user_id, self::CREDENTIALS_META, $creds );
			}

			$index = get_option( self::INDEX_OPTION, array() );
			if ( is_array( $index ) && isset( $index[ $cred_id ] ) ) {
				unset( $index[ $cred_id ] );
				update_option( self::INDEX_OPTION, $index, false );
			}

			wp_send_json_success( array( 'message' => __( 'Passkey removed.', 'cope-login' ) ) );
		}

		/**
		 * AJAX: Regenerate single-use device recovery codes for a user.
		 *
		 * @return void
		 */
		public function ajax_regen_recovery() {
			check_ajax_referer( 'copewp_passkey_profile', '_wpnonce' );
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$user_id = isset( $_POST['userId'] ) ? absint( $_POST['userId'] ) : 0;
			if ( $user_id <= 0 || get_current_user_id() !== $user_id ) {
				wp_send_json_error( array( 'message' => __( 'Recovery codes can only be regenerated from your own Profile page.', 'cope-login' ) ), 403 );
			}
			if ( class_exists( 'Copewp_Login_Magic' ) && Copewp_Login_Magic::is_temp_user( $user_id ) ) {
				wp_send_json_error( array( 'message' => __( 'Temporary access accounts cannot generate recovery codes.', 'cope-login' ) ), 403 );
			}

			$codes = $this->generate_and_store_recovery_codes( $user_id );
			wp_send_json_success( array( 'codes' => $codes ) );
		}

		/**
		 * Generate 8 single-use XXXX-XXXX recovery codes, store bcrypt hashes, and return plaintext once.
		 *
		 * @param int $user_id WordPress user ID.
		 * @return array
		 */
		public function generate_and_store_recovery_codes( $user_id ) {
			$plain  = array();
			$hashed = array();
			for ( $i = 0; $i < 8; $i++ ) {
				$raw      = strtoupper( bin2hex( self::generate_random_bytes( 4 ) ) );
				$code     = substr( $raw, 0, 4 ) . '-' . substr( $raw, 4, 4 );
				$plain[]  = $code;
				$hashed[] = wp_hash_password( $code );
			}
			update_user_meta( (int) $user_id, self::RECOVERY_META, $hashed );
			return $plain;
		}

		/**
		 * Verify and consume a single-use recovery code for a user.
		 *
		 * @param int    $user_id User ID.
		 * @param string $code    Entered recovery code.
		 * @return bool
		 */
		public function verify_recovery_code( $user_id, $code ) {
			$raw = preg_replace( '/[^A-F0-9]/', '', strtoupper( (string) $code ) );
			if ( 8 !== strlen( $raw ) ) {
				return false;
			}
			$normalized = substr( $raw, 0, 4 ) . '-' . substr( $raw, 4, 4 );
			$stored     = get_user_meta( (int) $user_id, self::RECOVERY_META, true );
			if ( ! is_array( $stored ) || empty( $stored ) ) {
				return false;
			}

			foreach ( $stored as $idx => $hash ) {
				if ( wp_check_password( $normalized, (string) $hash, $user_id ) ) {
					unset( $stored[ $idx ] );
					update_user_meta( (int) $user_id, self::RECOVERY_META, array_values( $stored ) );
					return true;
				}
			}

			return false;
		}

		/**
		 * Handle the fallback ?action=copewp_recovery lost-device login flow.
		 *
		 * @return void
		 */
		public function render_recovery_screen() {
			$slug       = get_option( 'copewp_page_slug', 'login' );
			$slug       = $slug ? $slug : 'login';
			$login_url  = get_option( 'permalink_structure' ) ? trailingslashit( home_url( '/' . $slug ) ) : home_url( '/?' . $slug );
			$error      = '';
			$is_post    = isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated
			$client_ip  = $this->security ? $this->security->get_client_ip() : '0.0.0.0';
			$opts       = Copewp_Login_Security::get_options();
			$lockouts   = Copewp_Login_Security::get_active_lockouts();
			$ip_hash    = md5( $client_ip );
			$is_lockout = false;

			if ( ! empty( $opts['enable_rate_limit'] ) && ( ! $this->security || ! $this->security->is_ip_allowlisted( $client_ip ) ) ) {
				if ( isset( $lockouts[ $ip_hash ] ) && (int) $lockouts[ $ip_hash ]['until'] > time() ) {
					$is_lockout = true;
				}
			}

			if ( $is_post ) {
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				$nonce = isset( $_POST['copewp_rec_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['copewp_rec_nonce'] ) ) : '';
				if ( ! wp_verify_nonce( $nonce, 'copewp_recovery_login' ) ) {
					$error = __( 'Security check expired. Please reload and try again.', 'cope-login' );
				} elseif ( $is_lockout ) {
					$error = __( 'Too many failed attempts. Please wait before trying again.', 'cope-login' );
				} else {
					// phpcs:disable WordPress.Security.NonceVerification.Missing
					$identifier = isset( $_POST['log'] ) ? sanitize_text_field( wp_unslash( $_POST['log'] ) ) : '';
					$password   = isset( $_POST['pwd'] ) ? (string) wp_unslash( $_POST['pwd'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
					$rec_code   = isset( $_POST['copewp_recovery_code'] ) ? sanitize_text_field( wp_unslash( $_POST['copewp_recovery_code'] ) ) : '';
					// phpcs:enable WordPress.Security.NonceVerification.Missing

					$user = false !== strpos( $identifier, '@' ) ? get_user_by( 'email', $identifier ) : get_user_by( 'login', $identifier );
					if ( ! ( $user instanceof WP_User ) || ( class_exists( 'Copewp_Login_Magic' ) && Copewp_Login_Magic::is_temp_user( $user->ID ) ) || ! wp_check_password( $password, $user->user_pass, $user->ID ) || ! $this->verify_recovery_code( $user->ID, $rec_code ) ) {
						$error = __( 'Invalid credentials or recovery code.', 'cope-login' );
						if ( $this->security ) {
							$this->security->record_failed_attempt( $identifier, new WP_Error( 'copewp_recovery_failed', $error ) );
						}
					} else {
						wp_set_current_user( $user->ID );
						wp_set_auth_cookie( $user->ID, false );
						if ( $this->audit ) {
							$this->audit->log( 'passkey_recovery_login', $user->user_login, $client_ip );
						}
						// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Applying core WordPress login_redirect filter.
						$redirect_to = apply_filters( 'login_redirect', admin_url(), admin_url(), $user );
						wp_safe_redirect( is_string( $redirect_to ) && '' !== $redirect_to ? $redirect_to : admin_url() );
						exit;
					}
				}
			}

			login_header( __( 'Passkey Recovery Sign-In', 'cope-login' ), '', '' );
			?>
			<form name="copewp_recovery_form" id="loginform" action="<?php echo esc_url( add_query_arg( 'action', 'copewp_recovery', $login_url ) ); ?>" method="post">
				<?php if ( '' !== $error ) : ?>
					<div id="login_error" class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div>
				<?php endif; ?>
				<p>
					<label for="rec_user"><?php esc_html_e( 'Username or Email Address', 'cope-login' ); ?></label>
					<input type="text" name="log" id="rec_user" class="input" value="" size="20" autocomplete="username" required />
				</p>
				<p>
					<label for="rec_pass"><?php esc_html_e( 'Password', 'cope-login' ); ?></label>
					<input type="password" name="pwd" id="rec_pass" class="input" value="" size="20" autocomplete="current-password" required />
				</p>
				<p>
					<label for="rec_code"><?php esc_html_e( 'Single-Use Recovery Code (XXXX-XXXX)', 'cope-login' ); ?></label>
					<input type="text" name="copewp_recovery_code" id="rec_code" class="input" value="" size="20" autocomplete="one-time-code" required />
				</p>
				<?php wp_nonce_field( 'copewp_recovery_login', 'copewp_rec_nonce' ); ?>
				<p class="submit">
					<input type="submit" name="wp-submit" id="wp-submit" class="button button-primary button-large" value="<?php esc_attr_e( 'Sign In with Recovery Code', 'cope-login' ); ?>" />
				</p>
			</form>
			<p id="nav">
				<a href="<?php echo esc_url( $login_url ); ?>"><?php esc_html_e( 'Back to normal login', 'cope-login' ); ?></a>
			</p>
			<?php
			login_footer( 'rec_user' );
			exit;
		}

		/**
		 * Enforce per-role Passkey policy: reject static password logins for enrolled users in required roles.
		 *
		 * @param WP_User|WP_Error|null $user     Authenticated user or error.
		 * @param string                $username Username.
		 * @param string                $password Password.
		 * @return WP_User|WP_Error|null
		 */
		public function enforce_role_passkey_policy( $user, $username, $password ) {
			unset( $username, $password );
			if ( ! ( $user instanceof WP_User ) ) {
				return $user;
			}
			if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) ) {
				return $user;
			}

			$opts           = Copewp_Login_Security::get_options();
			$required_roles = isset( $opts['passkey_required_roles'] ) && is_array( $opts['passkey_required_roles'] ) ? $opts['passkey_required_roles'] : array();
			if ( empty( $required_roles ) ) {
				return $user;
			}

			$user_roles = is_array( $user->roles ) ? $user->roles : array();
			if ( empty( array_intersect( $required_roles, $user_roles ) ) ) {
				return $user;
			}

			// Enforce passwordless Passkey sign-in once the user has registered at least 1 Passkey.
			$creds = self::get_user_credentials( $user->ID );
			if ( ! empty( $creds ) ) {
				return new WP_Error(
					'copewp_passkey_required',
					__( '<strong>Error:</strong> Your role requires Passkey authentication. Click "Sign in with Passkey" or use a recovery code.', 'cope-login' )
				);
			}

			return $user;
		}

		/**
		 * Minimal RFC 8949 CBOR decoder supporting WebAuthn attestation objects and COSE keys.
		 *
		 * @param string $data   Raw binary buffer.
		 * @param int    $offset Current read cursor (updated by reference).
		 * @return mixed
		 */
		public static function decode_cbor( $data, &$offset ) {
			$len = strlen( $data );
			if ( $offset >= $len ) {
				return null;
			}

			$initial = ord( $data[ $offset++ ] );
			$major   = ( $initial >> 5 ) & 0x07;
			$info    = $initial & 0x1F;
			$val     = self::read_cbor_uint( $data, $offset, $info );

			switch ( $major ) {
				case 0:
					return $val;
				case 1:
					return -1 - $val;
				case 2:
				case 3:
					$slice   = substr( $data, $offset, $val );
					$offset += $val;
					return $slice;
				case 4:
					$arr = array();
					for ( $i = 0; $i < $val; $i++ ) {
						$arr[] = self::decode_cbor( $data, $offset );
					}
					return $arr;
				case 5:
					$map = array();
					for ( $i = 0; $i < $val; $i++ ) {
						$k         = self::decode_cbor( $data, $offset );
						$v         = self::decode_cbor( $data, $offset );
						$map[ $k ] = $v;
					}
					return $map;
				case 7:
					if ( 20 === $info ) {
						return false;
					}
					if ( 21 === $info ) {
						return true;
					}
					return null;
				default:
					return null;
			}
		}

		/**
		 * Read CBOR unsigned length/value integer.
		 *
		 * @param string $data   Binary buffer.
		 * @param int    $offset Cursor (updated by reference).
		 * @param int    $info   Additional info nibble (0–27).
		 * @return int
		 */
		private static function read_cbor_uint( $data, &$offset, $info ) {
			if ( $info < 24 ) {
				return $info;
			}
			if ( 24 === $info ) {
				return ord( $data[ $offset++ ] );
			}
			if ( 25 === $info ) {
				$parts   = unpack( 'nv', substr( $data, $offset, 2 ) );
				$offset += 2;
				return isset( $parts['v'] ) ? (int) $parts['v'] : 0;
			}
			if ( 26 === $info ) {
				$parts   = unpack( 'Nv', substr( $data, $offset, 4 ) );
				$offset += 4;
				return isset( $parts['v'] ) ? (int) $parts['v'] : 0;
			}
			return 0;
		}

		/**
		 * Convert a COSE public key map (ES256 P-256 or RS256 RSA) to OpenSSL PEM.
		 *
		 * @param mixed $cose Decoded COSE key map.
		 * @return array|WP_Error Array with keys 'pem' and 'alg'.
		 */
		public static function cose_to_pem( $cose ) {
			if ( ! is_array( $cose ) || empty( $cose[1] ) ) {
				return new WP_Error( 'invalid_cose', __( 'Invalid COSE public key.', 'cope-login' ) );
			}

			$kty = (int) $cose[1];

			// EC2 (P-256 / ES256).
			if ( 2 === $kty ) {
				$x = isset( $cose[-2] ) ? (string) $cose[-2] : '';
				$y = isset( $cose[-3] ) ? (string) $cose[-3] : '';
				if ( 32 !== strlen( $x ) || 32 !== strlen( $y ) ) {
					return new WP_Error( 'invalid_ec_key', __( 'Invalid P-256 EC coordinate lengths.', 'cope-login' ) );
				}
				$spki_header = hex2bin( '3059301306072a8648ce3d020106082a8648ce3d03010703420004' );
				$der         = $spki_header . $x . $y;
				return array(
					'pem' => self::der_to_pem( $der ),
					'alg' => -7,
				);
			}

			// RSA (RS256).
			if ( 3 === $kty ) {
				$n = isset( $cose[-1] ) ? (string) $cose[-1] : '';
				$e = isset( $cose[-2] ) ? (string) $cose[-2] : '';
				if ( '' === $n || '' === $e ) {
					return new WP_Error( 'invalid_rsa_key', __( 'Incomplete RSA public key parameters.', 'cope-login' ) );
				}
				$n_int   = self::der_integer( $n );
				$e_int   = self::der_integer( $e );
				$rsa_seq = self::der_tlv( 0x30, $n_int . $e_int );
				$alg_id  = hex2bin( '300d06092a864886f70d0101010500' );
				$bit_str = self::der_tlv( 0x03, "\x00" . $rsa_seq );
				$der     = self::der_tlv( 0x30, $alg_id . $bit_str );
				return array(
					'pem' => self::der_to_pem( $der ),
					'alg' => -257,
				);
			}

			return new WP_Error( 'unsupported_kty', __( 'Unsupported Passkey algorithm (use ES256 or RS256).', 'cope-login' ) );
		}

		/**
		 * Encode an unsigned big-endian binary buffer as DER INTEGER.
		 *
		 * @param string $bytes Big-endian unsigned integer bytes.
		 * @return string
		 */
		private static function der_integer( $bytes ) {
			if ( ord( $bytes[0] ) >= 0x80 ) {
				$bytes = "\x00" . $bytes;
			}
			return self::der_tlv( 0x02, $bytes );
		}

		/**
		 * Encode ASN.1 DER TLV structure.
		 *
		 * @param int    $tag   ASN.1 tag byte.
		 * @param string $value Payload bytes.
		 * @return string
		 */
		private static function der_tlv( $tag, $value ) {
			$len = strlen( $value );
			if ( $len < 0x80 ) {
				$len_bytes = chr( $len );
			} elseif ( $len < 0x100 ) {
				$len_bytes = "\x81" . chr( $len );
			} else {
				$len_bytes = "\x82" . pack( 'n', $len );
			}
			return chr( $tag ) . $len_bytes . $value;
		}

		/**
		 * Format DER SubjectPublicKeyInfo bytes into PEM block.
		 *
		 * @param string $der Binary DER public key.
		 * @return string
		 */
		private static function der_to_pem( $der ) {
			return "-----BEGIN PUBLIC KEY-----\n" . chunk_split( base64_encode( $der ), 64, "\n" ) . "-----END PUBLIC KEY-----\n"; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		}

		/**
		 * Cryptographically secure random bytes helper (PHP 7.2–8.6).
		 *
		 * @param int $length Number of bytes.
		 * @return string
		 */
		private static function generate_random_bytes( $length ) {
			if ( function_exists( 'random_bytes' ) ) {
				try {
					return random_bytes( $length );
				} catch ( Exception $e ) {
					unset( $e );
				}
			}
			return substr( hash( 'sha256', wp_generate_password( 64, true, true ), true ), 0, $length );
		}
	}
}
