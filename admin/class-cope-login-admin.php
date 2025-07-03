<?php
/**
 * Admin Page for Cope Login Plugin
 * Handles settings UI and registration.
 *
 * @package Cope_Login
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Cope_Login_Admin' ) ) {

	/**
	 * Class Cope_Login_Admin
	 *
	 * Handles the admin settings page for the Cope Login plugin.
	 */
	class Cope_Login_Admin {

		/**
		 * Option name for the custom login slug.
		 *
		 * @var string
		 */
		private $slug_option = 'copewp_page_slug';

		/**
		 * Option name for the redirect URL.
		 *
		 * @var string
		 */
		private $redirect_option = 'copewp_page_redirect';

		/**
		 * Settings page slug.
		 *
		 * @var string
		 */
		private $settings_page = 'copewp_page_settings';

		/**
		 * Cope_Login_Admin constructor.
		 *
		 * Hooks into WordPress actions and filters.
		 */
		public function __construct() {
			add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
			add_action( 'admin_init', array( $this, 'register_settings' ) );
			add_filter(
				'plugin_action_links_' . plugin_basename( dirname( __DIR__ ) . '/cope-login.php' ),
				array( $this, 'settings_link' )
			);
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
			add_action( 'wp_ajax_copewp_check_slug', array( $this, 'copewp_check_slug' ) );
		}

		/**
		 * AJAX handler to check if a slug is already used by a post, page, or custom post type.
		 *
		 * @return void
		 */
		public function copewp_check_slug() {
			// phpcs:disable WordPress.Security.ValidatedSanitizedInput.MissingUnslash
			// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( $_POST['_wpnonce'], 'copewp_check_slug' ) ) {
				wp_send_json_error( 'Invalid nonce', 403 );
			}
			// phpcs:enable WordPress.Security.ValidatedSanitizedInput.MissingUnslash 
			// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			if (
				( is_multisite() && ! is_super_admin() ) ||
				( ! is_multisite() && ! current_user_can( 'manage_options' ) )
			) {
				wp_send_json_error( 'Unauthorized', 403 );
			}
			$slug = isset( $_POST['slug'] ) ? sanitize_title_with_dashes( wp_unslash( $_POST['slug'] ) ) : '';
			if ( empty( $slug ) ) {
				wp_send_json_error( 'Empty slug', 400 );
			}

			// Get all public post types (including custom post types).
			$post_types = get_post_types( array( 'public' => true ), 'names' );
			unset( $post_types['attachment'], $post_types['revision'] );

			// Check if the slug is used by any public post type.
			$post = get_page_by_path( $slug, OBJECT, $post_types );
			if ( $post ) {
				wp_send_json_success( array( 'used' => true ) );
			}
			wp_send_json_success( array( 'used' => false ) );
		}

		/**
		 * Enqueue admin CSS and JS assets on the plugin's settings page.
		 *
		 * @param string $hook The current admin page hook.
		 * @return void
		 */
		public function enqueue_assets( $hook ) {
			if ( 'toplevel_page_' . $this->settings_page !== $hook ) {
				return;
			}
			wp_enqueue_style(
				'copewp-admin-css',
				plugin_dir_url( __DIR__ ) . 'admin/css/copewp-admin.css',
				array(),
				'1.0'
			);
			wp_enqueue_script(
				'copewp-admin-js',
				plugin_dir_url( __DIR__ ) . 'admin/js/copewp-admin.js',
				array( 'jquery' ),
				'1.0',
				true
			);
			// Pass the AJAX nonce to JS
			wp_localize_script(
				'copewp-admin-js',
				'copewp_vars',
				array(
					'ajax_nonce' => wp_create_nonce( 'copewp_check_slug' ),
				)
			);
		}

		/**
		 * Add the settings page to the WordPress admin menu.
		 *
		 * Only visible to site admin or super admin.
		 *
		 * @return void
		 */
		public function add_settings_page() {
			// Only allow admin (single site) or super admin (multisite) to see the menu.
			$capability = is_multisite() ? 'manage_network' : 'manage_options';
			add_menu_page(
				__( 'Cope Login Settings', 'cope-login' ),
				__( 'Cope Login', 'cope-login' ),
				$capability,
				$this->settings_page,
				array( $this, 'render_settings_page' ),
				'dashicons-shield-alt',
				60
			);
		}

		/**
		 * Add a "Settings" link to the plugins list page.
		 *
		 * @param array $links Existing plugin action links.
		 * @return array Modified plugin action links.
		 */
		public function settings_link( $links ) {
			$url = admin_url( 'admin.php?page=' . $this->settings_page );
			array_unshift(
				$links,
				sprintf(
					'<a href="%s">%s</a>',
					esc_url( $url ),
					esc_html__( 'Settings', 'cope-login' )
				)
			);
			return $links;
		}

		/**
		 * Register settings, sections, and fields for the plugin.
		 *
		 * @return void
		 */
		public function register_settings() {
			register_setting(
				'copewp_page_settings_group',
				$this->slug_option,
				array(
					'type'              => 'string',
					'description'       => __( 'Custom login slug', 'cope-login' ),
					'sanitize_callback' => array( $this, 'sanitize_slug' ),
					'show_in_rest'      => false,
				)
			);

			register_setting(
				'copewp_page_settings_group',
				$this->redirect_option,
				array(
					'type'              => 'string',
					'description'       => __( 'Redirect URL', 'cope-login' ),
					'sanitize_callback' => array( $this, 'sanitize_redirect' ),
					'show_in_rest'      => false,
				)
			);

			add_settings_section(
				'copewp_page_section_main',
				'',
				array( $this, 'section_description' ),
				$this->settings_page
			);

			add_settings_field(
				$this->slug_option,
				__( 'Login URL', 'cope-login' ),
				array( $this, 'slug_field' ),
				$this->settings_page,
				'copewp_page_section_main'
			);

			add_settings_field(
				$this->redirect_option,
				__( 'Redirect URL', 'cope-login' ),
				array( $this, 'redirect_field' ),
				$this->settings_page,
				'copewp_page_section_main'
			);
		}

		/**
		 * Render the plugin settings page.
		 *
		 * @return void
		 */
		public function render_settings_page() {
			// Only allow admin (single site) or super admin (multisite) to view the page.
			if (
				( is_multisite() && ! is_super_admin() ) ||
				( ! is_multisite() && ! current_user_can( 'manage_options' ) )
			) {
				wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'cope-login' ) );
			}
			$login_url     = $this->get_login_url();
			$login_slug    = get_option( $this->slug_option, 'login' );
			$redirect_slug = get_option( $this->redirect_option, '' );
			$home_url      = trailingslashit( home_url() );
			// phpcs:disable WordPress.Security.NonceVerification.Recommended
			$settings_updated = isset( $_GET['settings-updated'] ) ? sanitize_text_field( wp_unslash( $_GET['settings-updated'] ) ) : '';
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			?>
			<div class="wrap" id="copewp-login-settings-wrap">
				<h1>
					<span class="dashicons dashicons-shield-alt" aria-hidden="true"></span>
					<?php esc_html_e( 'Cope Login Settings', 'cope-login' ); ?>
				</h1>
				<div class="notice-warning">
					<strong><?php esc_html_e( 'Important:', 'cope-login' ); ?></strong>
					<?php esc_html_e( 'Changing your login URL helps protect your site from brute-force attacks. Be sure to bookmark your new login page after saving!', 'cope-login' ); ?>
				</div>
				<?php if ( $settings_updated ) : ?>
					<div class="copewp-login-url-box">
						<?php
						printf(
							// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment
							esc_html__( 'Login URL updated! Your new login page is: %s', 'cope-login' ),
							'<strong><a href="' . esc_url( $login_url ) . '">' . esc_html( $login_url ) . '</a></strong>'
						);
						?>
						<br />
						<span class="copewp-warning">
							<?php esc_html_e( 'Make sure to bookmark this page. If you lose this URL, you may not be able to log in!', 'cope-login' ); ?>
						</span>
					</div>
				<?php endif; ?>
				<div class="copewp-fields">
					<form method="post" action="options.php" autocomplete="off">
						<?php
						settings_fields( 'copewp_page_settings_group' );
						?>
						<table class="form-table">
							<tr>
								<th scope="row">
									<label for="<?php echo esc_attr( $this->slug_option ); ?>">
										<?php esc_html_e( 'Login URL', 'cope-login' ); ?>
									</label>
								</th>
								<td>
									<div class="copewp-url-row">
										<code><?php echo esc_html( $home_url ); ?></code>
										<input
											type="text"
											id="<?php echo esc_attr( $this->slug_option ); ?>"
											name="<?php echo esc_attr( $this->slug_option ); ?>"
											value="<?php echo esc_attr( $login_slug ); ?>"
											class="regular-text"
											maxlength="64"
											placeholder="<?php esc_attr_e( 'your-login', 'cope-login' ); ?>"
											autocomplete="off"
										/>
										<code>/</code>
									</div>
									<p class="description" id="copewp-login-url-preview" data-home="<?php echo esc_attr( $home_url ); ?>">
										<?php echo esc_html( $home_url . $login_slug . '/' ); ?>
									</p>
									<p class="copewp-url-error" id="copewp-slug-error" style="display:none;"></p>
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="<?php echo esc_attr( $this->redirect_option ); ?>">
										<?php esc_html_e( 'Redirect URL', 'cope-login' ); ?>
									</label>
								</th>
								<td>
									<div class="copewp-url-row">
										<code><?php echo esc_html( $home_url ); ?></code>
										<input
											type="text"
											id="<?php echo esc_attr( $this->redirect_option ); ?>"
											name="<?php echo esc_attr( $this->redirect_option ); ?>"
											value="<?php echo esc_attr( $redirect_slug ); ?>"
											class="regular-text"
											maxlength="64"
											placeholder="<?php esc_attr_e( 'redirect-url', 'cope-login' ); ?>"
											autocomplete="off"
										/>
										<code>/</code>
									</div>
									<p class="description">
										<?php esc_html_e( 'If someone visits wp-login.php, they will be redirected here. Leave empty to redirect to the homepage.', 'cope-login' ); ?>
									</p>
								</td>
							</tr>
						</table>
						<?php
						submit_button( __( 'Save Changes', 'cope-login' ), 'primary', '', true, array( 'style' => 'margin-top: 24px;' ) );
						?>
					</form>
				</div>
			</div>
			<?php
		}

		/**
		 * Output the section description for the settings.
		 *
		 * @return void
		 */
		public function section_description() {
			echo '<p>' . esc_html__( 'Customize your login page and where users are redirected if they try to access the default login page.', 'cope-login' ) . '</p>';
		}

		/**
		 * Placeholder for the login slug field callback.
		 *
		 * @return void
		 */
		public function slug_field() {}

		/**
		 * Placeholder for the redirect URL field callback.
		 *
		 * @return void
		 */
		public function redirect_field() {}

		/**
		 * Sanitize the login slug before saving.
		 *
		 * Only allow admin/super admin to change.
		 *
		 * @param string $value The slug value entered by the user.
		 * @return string The sanitized slug.
		 */
		public function sanitize_slug( $value ) {
			// Only allow admin (single site) or super admin (multisite) to save.
			if ( is_multisite() && ! is_super_admin() ) {
				add_settings_error( $this->slug_option, 'not_super_admin', __( 'Only the network super admin can change this setting.', 'cope-login' ) );
				return get_option( $this->slug_option, 'login' );
			}
			if ( ! is_multisite() && ! current_user_can( 'manage_options' ) ) {
				add_settings_error( $this->slug_option, 'not_admin', __( 'Only the site admin can change this setting.', 'cope-login' ) );
				return get_option( $this->slug_option, 'login' );
			}
			$value = sanitize_title_with_dashes( $value );
			if ( in_array( $value, array( 'wp-login', 'wp-admin', 'admin', '' ), true ) ) {
				add_settings_error( $this->slug_option, 'invalid_slug', __( 'This slug is not allowed.', 'cope-login' ) );
				return get_option( $this->slug_option, 'login' );
			}

			// Check for collisions with any public post type.
			$post_types = get_post_types( array( 'public' => true ), 'names' );
			unset( $post_types['attachment'], $post_types['revision'] );
			$post = get_page_by_path( $value, OBJECT, $post_types );
			if ( $post ) {
				add_settings_error( $this->slug_option, 'used_slug', __( 'This slug is already used by a post, page, or custom post type.', 'cope-login' ) );
				return get_option( $this->slug_option, 'login' );
			}

			return $value;
		}

		/**
		 * Sanitize the redirect URL before saving.
		 *
		 * @param string $value The redirect value entered by the user.
		 * @return string The sanitized redirect.
		 */
		public function sanitize_redirect( $value ) {
			$value = trim( $value );
			if ( $value === '' ) {
				return '';
			}
			return sanitize_title_with_dashes( $value );
		}

		/**
		 * Get the full login URL based on the user's settings.
		 *
		 * @return string The login URL.
		 */
		private function get_login_url() {
			$slug = get_option( $this->slug_option, 'login' );
			if ( get_option( 'permalink_structure' ) ) {
				return trailingslashit( home_url( '/' . $slug ) );
			}
			return home_url( '/?' . $slug );
		}
	}
}