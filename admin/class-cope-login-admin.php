<?php
/**
 * Admin Page for Cope Login Plugin
 * Handles settings UI and registration.
 *
 * @package Cope_Login
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Copewp_Login_Admin' ) ) {

	/**
	 * Class Copewp_Login_Admin
	 *
	 * Handles the admin settings page for the Cope Login plugin.
	 */
	class Copewp_Login_Admin {

		/**
		 * Official plugin documentation URL.
		 */
		const DOCS_URL = 'https://easycopewp.github.io/cope-login/';

		/**
		 * WordPress.org plugin support forum URL.
		 */
		const SUPPORT_URL = 'https://wordpress.org/support/plugin/cope-login/';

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
		 * Audit logger instance.
		 *
		 * @var Copewp_Login_Audit
		 */
		private $audit;

		/**
		 * Magic login & temporary access instance.
		 *
		 * @var Copewp_Login_Magic|null
		 */
		private $magic;

		/**
		 * Copewp_Login_Admin constructor.
		 *
		 * Hooks into WordPress actions and filters.
		 *
		 * @param Copewp_Login_Audit|null $audit Optional audit logger instance.
		 * @param Copewp_Login_Magic|null $magic Optional magic access instance.
		 */
		public function __construct( $audit = null, $magic = null ) {
			$this->audit = $audit ? $audit : ( class_exists( 'Copewp_Login_Audit' ) ? new Copewp_Login_Audit() : null );
			$this->magic = $magic ? $magic : ( class_exists( 'Copewp_Login_Magic' ) ? new Copewp_Login_Magic( $this->audit ) : null );

			add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
			add_action( 'admin_init', array( $this, 'register_settings' ) );
			add_filter(
				'plugin_action_links_' . plugin_basename( dirname( __DIR__ ) . '/cope-login.php' ),
				array( $this, 'settings_link' )
			);
			add_filter( 'plugin_row_meta', array( $this, 'plugin_row_meta' ), 10, 2 );
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
			add_action( 'wp_ajax_copewp_check_slug', array( $this, 'copewp_check_slug' ) );
			add_action( 'wp_ajax_copewp_save_settings', array( $this, 'copewp_save_settings' ) );
			add_action( 'wp_ajax_copewp_unlock_ip', array( $this, 'copewp_unlock_ip' ) );
			add_action( 'wp_ajax_copewp_clear_logs', array( $this, 'copewp_clear_logs' ) );
			add_action( 'wp_ajax_copewp_terminate_sessions', array( $this, 'copewp_terminate_sessions' ) );
			add_action( 'wp_ajax_copewp_import_settings', array( $this, 'copewp_import_settings' ) );
			add_action( 'wp_ajax_copewp_create_temp_link', array( $this, 'copewp_create_temp_link' ) );
			add_action( 'wp_ajax_copewp_revoke_temp_link', array( $this, 'copewp_revoke_temp_link' ) );
		}

		/**
		 * Verify nonce and admin capability for AJAX endpoints.
		 *
		 * @param string $nonce_action Nonce action name.
		 * @return void
		 */
		private function verify_ajax_admin_request( $nonce_action ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), $nonce_action ) ) {
				wp_send_json_error( array( 'message' => __( 'Invalid security token. Please refresh and try again.', 'cope-login' ) ), 403 );
			}

			if (
				( is_multisite() && ! is_super_admin() ) ||
				( ! is_multisite() && ! current_user_can( 'manage_options' ) )
			) {
				wp_send_json_error( array( 'message' => __( 'You are not authorized to perform this action.', 'cope-login' ) ), 403 );
			}
		}

		/**
		 * AJAX handler to check if a slug is already used by a post, page, or custom post type.
		 *
		 * @return void
		 */
		public function copewp_check_slug() {
			// phpcs:disable WordPress.Security.ValidatedSanitizedInput.MissingUnslash
			// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'copewp_check_slug' ) ) {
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

			// Enqueue WordPress media uploader and color picker.
			wp_enqueue_media();
			wp_enqueue_style( 'wp-color-picker' );

			$css_path = plugin_dir_path( __DIR__ ) . 'admin/css/copewp-admin.css';
			$js_path  = plugin_dir_path( __DIR__ ) . 'admin/js/copewp-admin.js';

			wp_enqueue_style(
				'copewp-admin-css',
				plugin_dir_url( __DIR__ ) . 'admin/css/copewp-admin.css',
				array( 'wp-color-picker' ),
				file_exists( $css_path ) ? (string) filemtime( $css_path ) : '1.3.0'
			);
			wp_enqueue_script(
				'copewp-admin-js',
				plugin_dir_url( __DIR__ ) . 'admin/js/copewp-admin.js',
				array( 'jquery', 'wp-color-picker' ),
				file_exists( $js_path ) ? (string) filemtime( $js_path ) : '1.3.0',
				true
			);
			// Pass AJAX nonces and defaults to JS.
			wp_localize_script(
				'copewp-admin-js',
				'copewp_vars',
				array(
					'ajax_nonce'   => wp_create_nonce( 'copewp_check_slug' ),
					'save_nonce'   => wp_create_nonce( 'copewp_save_settings' ),
					'action_nonce' => wp_create_nonce( 'copewp_admin_action' ),
					'ajax_url'     => admin_url( 'admin-ajax.php' ),
					'site_name'    => get_bloginfo( 'name' ),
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

			// Filled-path SVG icon compatible with wp.svgPainter & WP 7.2 core admin icons.
			$shield_svg = '<svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" width="20" height="20"><path fill="#a7aaad" d="M10 1.5L3 4.5v4.7c0 4.4 3 8.5 7 9.8 4-1.3 7-5.4 7-9.8V4.5L10 1.5zm0 4.2a2.2 2.2 0 0 1 2.2 2.2v1.1h.6c.4 0 .7.3.7.7v3.6c0 .4-.3.7-.7.7H7.2a.7.7 0 0 1-.7-.7V9.7c0-.4.3-.7.7-.7h.6V7.9A2.2 2.2 0 0 1 10 5.7zm0 1.3a.9.9 0 0 0-.9.9v1.1h1.8V7.9a.9.9 0 0 0-.9-.9z"/></svg>';
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
			$menu_icon = 'data:image/svg+xml;base64,' . base64_encode( $shield_svg );

			// Prevent duplicate menu pages if the hook fires multiple times.
			if ( ! has_action( 'toplevel_page_' . $this->settings_page ) ) {
				add_menu_page(
					__( 'Cope Login Settings', 'cope-login' ),
					__( 'Cope Login', 'cope-login' ),
					$capability,
					$this->settings_page,
					array( $this, 'render_settings_page' ),
					$menu_icon,
					60
				);
			}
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
		 * Add Documentation and Support links to plugin row meta.
		 *
		 * @param array  $links Existing plugin row meta links.
		 * @param string $file  Plugin basename relative to plugins directory.
		 * @return array Modified row meta links.
		 */
		public function plugin_row_meta( $links, $file ) {
			if ( plugin_basename( dirname( __DIR__ ) . '/cope-login.php' ) !== $file ) {
				return $links;
			}

			$links[] = sprintf(
				'<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
				esc_url( self::DOCS_URL ),
				esc_html__( 'Documentation', 'cope-login' )
			);
			$links[] = sprintf(
				'<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
				esc_url( self::SUPPORT_URL ),
				esc_html__( 'Support', 'cope-login' )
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

			register_setting(
				'copewp_page_settings_group',
				'cope_login_options',
				array(
					'type'              => 'array',
					'description'       => __( 'Login customization options', 'cope-login' ),
					'sanitize_callback' => array( $this, 'sanitize_customization_options' ),
					'show_in_rest'      => false,
				)
			);

			register_setting(
				'copewp_page_settings_group',
				Copewp_Login_Security::OPTION_KEY,
				array(
					'type'              => 'array',
					'description'       => __( 'Login security and redirect options', 'cope-login' ),
					'sanitize_callback' => array( $this, 'sanitize_security_options' ),
					'show_in_rest'      => false,
				)
			);

			// add_settings_section call removed as we render manually.

			// add_settings_field calls removed as we render manually.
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

			// Fix for potential boolean/truthy values being saved as "1"
			if ( '1' === (string) $redirect_slug ) {
				$redirect_slug = '';
			}
			$options  = get_option( 'cope_login_options', array() );
			$home_url = trailingslashit( home_url() );

			// Default values for options.
			$defaults = array(
				'logo_url'            => '',
				'logo_id'             => 0,
				'logo_width'          => 80,
				'logo_height'         => 80,
				'logo_center'         => true,
				'logo_link_url'       => '',
				'logo_hover_text'     => '',
				'bg_color'            => '#f1f1f1',
				'bg_use_gradient'     => false,
				'bg_color_2'          => '#f1f1f1',
				'bg_gradient_dir'     => 'to bottom',
				'bg_image_url'        => '',
				'bg_image_id'         => 0,
				'form_bg_color'       => '#ffffff',
				'form_border_color'   => '#c3c4c7',
				'form_text_color'     => '#3c434a',
				'btn_bg_color'        => '#2271b1',
				'btn_text_color'      => '#ffffff',
				'btn_hover_bg_color'  => '#135e96',
				'btn_text'            => __( 'Log In', 'cope-login' ),
				'btn_font_size'       => 13,
				'btn_padding_v'       => 0,
				'btn_padding_h'       => 12,
				'btn_border_radius'   => 3,
				'btn_full_width'      => false,
				'form_width'          => 320,
				'form_opacity'        => 100,
				'form_blur'           => 0,
				'tagline'             => '',
				'footer_text'         => '',
				'font_family'         => 'system',
				'input_border_radius' => 4,
				'shadow_depth'        => 'medium',
				'enable_animation'    => false,
			);
			$options  = wp_parse_args( $options, $defaults );

			// phpcs:disable WordPress.Security.NonceVerification.Recommended
			$settings_updated = isset( $_GET['settings-updated'] ) ? sanitize_text_field( wp_unslash( $_GET['settings-updated'] ) ) : '';
			$active_tab       = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : 'general';
			// phpcs:enable WordPress.Security.NonceVerification.Recommended

			$sec_opts     = Copewp_Login_Security::get_options();
			$lockouts     = Copewp_Login_Security::get_active_lockouts();
			$audit_logs   = $this->audit ? $this->audit->get_logs() : array();
			$temp_links   = class_exists( 'Copewp_Login_Magic' ) ? Copewp_Login_Magic::get_temp_links() : array();
			$temp_stats   = class_exists( 'Copewp_Login_Magic' ) ? Copewp_Login_Magic::get_temp_stats() : array(
				'total_created' => 0,
				'by_user'       => array(),
				'history'       => array(),
			);
			$roles        = function_exists( 'wp_roles' ) ? wp_roles()->get_names() : array();
			$event_filter = 'all';
			?>
			<div class="wrap" id="copewp-login-settings-wrap">
				<form method="post" action="<?php echo esc_url( add_query_arg( 'tab', $active_tab, admin_url( 'options.php' ) ) ); ?>" autocomplete="off" class="copewp-settings-form">
					<?php settings_fields( 'copewp_page_settings_group' ); ?>
					<input type="hidden" name="active_tab" id="copewp_active_tab" value="<?php echo esc_attr( $active_tab ); ?>">

					<header class="copewp-sticky-header" id="copewp-sticky-header">
						<div class="copewp-sticky-header__title">
							<h1>
								<span class="dashicons dashicons-shield-alt" aria-hidden="true"></span>
								<?php esc_html_e( 'Cope Login Settings', 'cope-login' ); ?>
							</h1>
						</div>
						<div class="copewp-sticky-header__actions">
							<span id="copewp-dirty-badge" class="copewp-dirty-badge" hidden><?php esc_html_e( 'Unsaved changes', 'cope-login' ); ?></span>
							<a href="<?php echo esc_url( self::DOCS_URL ); ?>" class="copewp-header-docs-btn" target="_blank" rel="noopener noreferrer">
								<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
									<path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H19a1 1 0 0 1 1 1v18a1 1 0 0 1-1 1H6.5a1 1 0 0 1 0-5H20" />
								</svg>
								<span><?php esc_html_e( 'Documentation', 'cope-login' ); ?></span>
							</a>
							<input type="submit" name="submit" id="submit" class="button button-primary" value="<?php esc_attr_e( 'Save Changes', 'cope-login' ); ?>" <?php echo 'whatsnew' === $active_tab ? 'hidden' : ''; ?> />
						</div>
					</header>

					<nav class="nav-tab-wrapper">
						<a href="?page=<?php echo esc_attr( $this->settings_page ); ?>&tab=general" class="nav-tab <?php echo 'general' === $active_tab ? 'nav-tab-active' : ''; ?>">
							<?php esc_html_e( 'General Settings', 'cope-login' ); ?>
						</a>
						<a href="?page=<?php echo esc_attr( $this->settings_page ); ?>&tab=security" class="nav-tab <?php echo 'security' === $active_tab ? 'nav-tab-active' : ''; ?>">
							<?php esc_html_e( 'Security', 'cope-login' ); ?>
						</a>
						<a href="?page=<?php echo esc_attr( $this->settings_page ); ?>&tab=customization" class="nav-tab <?php echo 'customization' === $active_tab ? 'nav-tab-active' : ''; ?>">
							<?php esc_html_e( 'Login Page Customization', 'cope-login' ); ?>
						</a>
						<a href="?page=<?php echo esc_attr( $this->settings_page ); ?>&tab=activity" class="nav-tab <?php echo 'activity' === $active_tab ? 'nav-tab-active' : ''; ?>">
							<?php esc_html_e( 'Activity & Sessions', 'cope-login' ); ?>
						</a>
						<a href="?page=<?php echo esc_attr( $this->settings_page ); ?>&tab=whatsnew" class="nav-tab <?php echo 'whatsnew' === $active_tab ? 'nav-tab-active' : ''; ?>">
							<?php esc_html_e( "What's New", 'cope-login' ); ?>
						</a>
					</nav>

					<div class="copewp-tab-content <?php echo 'general' === $active_tab ? 'active' : ''; ?>" id="tab-general">
						<div class="copewp-card copewp-status-card">
							<div class="copewp-card-header">
								<span class="dashicons dashicons-visibility"></span>
								<h3><?php esc_html_e( 'Current Status', 'cope-login' ); ?></h3>
							</div>
							<div class="copewp-card-body">
								<div class="mk-sec-url-box">
									<div class="mk-sec-url-badge-label"><?php esc_html_e( 'Active Login URL', 'cope-login' ); ?></div>
									<div class="mk-sec-url-badge-value">
										<code id="mk-current-login-url-text"><?php echo esc_html( $login_url ); ?></code>
										<button type="button" id="mk-copy-login-url" class="mk-sec-url-copy-btn" data-url="<?php echo esc_url( $login_url ); ?>" title="<?php esc_attr_e( 'Copy URL', 'cope-login' ); ?>">
											<span class="dashicons dashicons-admin-page"></span>
										</button>
									</div>
								</div>
								<div class="copewp-alert notice-warning">
									<div class="copewp-alert-icon"><span class="dashicons dashicons-warning"></span></div>
									<div class="copewp-alert-content">
										<strong><?php esc_html_e( 'Security Recommendation:', 'cope-login' ); ?></strong>
										<?php esc_html_e( 'Changing your login URL helps protect your site from brute-force attacks. Be sure to bookmark your new login page after saving!', 'cope-login' ); ?>
									</div>
								</div>
								<?php if ( $settings_updated && 'general' === $active_tab ) : ?>
									<div class="copewp-alert notice-success">
										<div class="copewp-alert-icon"><span class="dashicons dashicons-yes-alt"></span></div>
										<div class="copewp-alert-content">
											<strong><?php esc_html_e( 'Settings Saved!', 'cope-login' ); ?></strong>
											<?php
											printf(
												/* translators: %s: Active custom login URL. */
												esc_html__( 'Your new login page is: %s', 'cope-login' ),
												'<code>' . esc_html( $login_url ) . '</code>'
											);
											?>
											<p class="copewp-warning-text">
												<?php esc_html_e( 'Bookmark this page! If you lose this URL, you may be locked out.', 'cope-login' ); ?>
											</p>
										</div>
									</div>
								<?php endif; ?>
							</div>
						</div>

						<div class="copewp-card">
							<div class="copewp-card-header">
								<span class="dashicons dashicons-admin-links"></span>
								<h3><?php esc_html_e( 'URL Configuration', 'cope-login' ); ?></h3>
							</div>
							<div class="copewp-card-body">
								<div class="copewp-customizer-section">
									<div class="copewp-field-row">
										<div class="copewp-field-label">
											<label for="<?php echo esc_attr( $this->slug_option ); ?>">
												<?php esc_html_e( 'Login URL', 'cope-login' ); ?>
											</label>
											<p class="description">
												<?php esc_html_e( 'Choose a unique slug for your WordPress login screen.', 'cope-login' ); ?>
											</p>
										</div>
										<div class="copewp-field-control">
											<div class="mk-sec-input-group">
												<span class="mk-sec-input-group__prefix"><?php echo esc_html( $home_url ); ?></span>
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
												<span class="mk-sec-input-group__suffix">/</span>
											</div>
											<p class="description" id="copewp-login-url-preview" data-home="<?php echo esc_attr( $home_url ); ?>">
												<?php echo esc_html( $home_url . $login_slug . '/' ); ?>
											</p>
											<p class="copewp-url-error" id="copewp-slug-error" style="display:none;"></p>
										</div>
									</div>

									<div class="copewp-field-row">
										<div class="copewp-field-label">
											<label for="<?php echo esc_attr( $this->redirect_option ); ?>">
												<?php esc_html_e( 'Redirect URL', 'cope-login' ); ?>
											</label>
											<p class="description">
												<?php esc_html_e( 'If someone visits wp-login.php or wp-admin while logged out, they will be redirected here. Leave empty to redirect to the homepage.', 'cope-login' ); ?>
											</p>
										</div>
										<div class="copewp-field-control">
											<div class="mk-sec-input-group">
												<span class="mk-sec-input-group__prefix"><?php echo esc_html( $home_url ); ?></span>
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
												<span class="mk-sec-input-group__suffix">/</span>
											</div>
										</div>
									</div>
								</div>
							</div>
						</div>
					</div><!-- #tab-general -->

					<?php require plugin_dir_path( __FILE__ ) . 'views/tab-security.php'; ?>

					<div class="copewp-tab-content <?php echo 'customization' === $active_tab ? 'active' : ''; ?>" id="tab-customization">
						<?php if ( $settings_updated && 'customization' === $active_tab ) : ?>
							<div class="notice notice-success is-dismissible" style="margin: 20px 0;">
								<p><?php esc_html_e( 'Customization settings saved successfully!', 'cope-login' ); ?></p>
							</div>
						<?php endif; ?>

						<!-- Presets & Import/Export -->
						<div class="copewp-card">
							<div class="copewp-card-header">
								<span class="dashicons dashicons-layout"></span>
								<h3><?php esc_html_e( 'Quick Presets & Settings Backup', 'cope-login' ); ?></h3>
							</div>
							<div class="copewp-card-body">
								<div class="copewp-presets-bar">
									<div class="copewp-preset-buttons">
										<button type="button" class="button button-secondary copewp-apply-preset" data-preset="default"><?php esc_html_e( 'Default WP', 'cope-login' ); ?></button>
										<button type="button" class="button button-secondary copewp-apply-preset" data-preset="indigo-glass"><?php esc_html_e( 'Indigo Glass', 'cope-login' ); ?></button>
										<button type="button" class="button button-secondary copewp-apply-preset" data-preset="midnight-dark"><?php esc_html_e( 'Midnight Dark', 'cope-login' ); ?></button>
										<button type="button" class="button button-secondary copewp-apply-preset" data-preset="minimal-slate"><?php esc_html_e( 'Minimal Slate', 'cope-login' ); ?></button>
									</div>
									<div class="copewp-json-actions">
										<button type="button" id="copewp-export-json" class="button button-secondary"><?php esc_html_e( 'Export JSON', 'cope-login' ); ?></button>
										<label class="button button-secondary" for="copewp-import-file"><?php esc_html_e( 'Import JSON', 'cope-login' ); ?></label>
										<input type="file" id="copewp-import-file" accept=".json,application/json" style="display:none;">
									</div>
								</div>
								<nav class="copewp-section-pills" aria-label="<?php esc_attr_e( 'Customization sections', 'cope-login' ); ?>">
									<a href="#copewp-sec-logo"><?php esc_html_e( 'Logo', 'cope-login' ); ?></a>
									<a href="#copewp-sec-bg"><?php esc_html_e( 'Background', 'cope-login' ); ?></a>
									<a href="#copewp-sec-form"><?php esc_html_e( 'Form & Glass', 'cope-login' ); ?></a>
									<a href="#copewp-sec-button"><?php esc_html_e( 'Button', 'cope-login' ); ?></a>
									<a href="#copewp-sec-typo"><?php esc_html_e( 'Typography', 'cope-login' ); ?></a>
									<a href="#copewp-sec-text"><?php esc_html_e( 'Custom Text', 'cope-login' ); ?></a>
								</nav>
							</div>
						</div>

						<div class="copewp-customizer-layout">
							<div class="copewp-customizer-controls">
						<!-- Logo Section -->
						<div class="copewp-card" id="copewp-sec-logo">
							<div class="copewp-card-header">
								<span class="dashicons dashicons-format-image"></span>
								<h3><?php esc_html_e( 'Logo Customization', 'cope-login' ); ?></h3>
							</div>
							<div class="copewp-card-body">
								<div class="copewp-customizer-section">
									<div class="copewp-field-row">
										<div class="copewp-field-label">
											<label><?php esc_html_e( 'Custom Logo', 'cope-login' ); ?></label>
											<p class="description"><?php esc_html_e( 'Upload your brand logo (PNG, JPG, SVG).', 'cope-login' ); ?></p>
										</div>
										<div class="copewp-field-control">
											<div class="copewp-media-upload">
												<input type="hidden" name="cope_login_options[logo_id]" id="cope_logo_id" value="<?php echo esc_attr( $options['logo_id'] ); ?>">
												<input type="hidden" name="cope_login_options[logo_url]" id="cope_logo_url" value="<?php echo esc_url( $options['logo_url'] ); ?>">
												<div id="cope_logo_preview" class="copewp-preview-box-modern">
													<?php if ( $options['logo_url'] ) : ?>
														<img alt="<?php esc_attr_e( 'Logo preview', 'cope-login' ); ?>" src="<?php echo esc_url( $options['logo_url'] ); ?>">
													<?php else : ?>
														<div class="copewp-preview-placeholder">
															<span class="dashicons dashicons-format-image"></span>
														</div>
													<?php endif; ?>
												</div>
												<div class="copewp-media-actions">
													<button type="button" class="button button-secondary copewp-browse-media" data-target="cope_logo" data-title="<?php esc_attr_e( 'Select Logo', 'cope-login' ); ?>" data-button="<?php esc_attr_e( 'Use Logo', 'cope-login' ); ?>">
														<?php $options['logo_url'] ? esc_html_e( 'Change', 'cope-login' ) : esc_html_e( 'Upload Logo', 'cope-login' ); ?>
													</button>
													<button type="button" class="button button-link-delete copewp-remove-media <?php echo ! $options['logo_url'] ? 'hidden' : ''; ?>" data-target="cope_logo">
														<?php esc_html_e( 'Remove', 'cope-login' ); ?>
													</button>
												</div>
											</div>
										</div>
									</div>

									<div class="copewp-field-row-grid">
										<div class="copewp-field-group">
											<label for="logo_width"><?php esc_html_e( 'Width', 'cope-login' ); ?></label>
											<div class="mk-sec-input-group-compact">
												<input type="number" id="logo_width" name="cope_login_options[logo_width]" value="<?php echo esc_attr( $options['logo_width'] ); ?>">
												<span class="mk-sec-input-group__suffix">px</span>
											</div>
										</div>
										<div class="copewp-field-group">
											<label for="logo_height"><?php esc_html_e( 'Height', 'cope-login' ); ?></label>
											<div class="mk-sec-input-group-compact">
												<input type="number" id="logo_height" name="cope_login_options[logo_height]" value="<?php echo esc_attr( $options['logo_height'] ); ?>">
												<span class="mk-sec-input-group__suffix">px</span>
											</div>
										</div>
										<div class="copewp-field-group">
											<label><?php esc_html_e( 'Alignment', 'cope-login' ); ?></label>
											<div class="copewp-switch-field">
												<input type="checkbox" id="logo_center" name="cope_login_options[logo_center]" value="1" <?php checked( $options['logo_center'], true ); ?>>
												<label for="logo_center"><?php esc_html_e( 'Center Logo', 'cope-login' ); ?></label>
											</div>
										</div>
									</div>

									<div class="copewp-field-row">
										<div class="copewp-field-label">
											<label for="logo_hover_text"><?php esc_html_e( 'Logo Hover Text', 'cope-login' ); ?></label>
											<p class="description"><?php esc_html_e( 'Text displayed when hovering over the logo.', 'cope-login' ); ?></p>
										</div>
										<div class="copewp-field-control">
											<input type="text" id="logo_hover_text" name="cope_login_options[logo_hover_text]" value="<?php echo esc_attr( $options['logo_hover_text'] ); ?>" class="regular-text" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>">
										</div>
									</div>

									<div class="copewp-field-row">
										<div class="copewp-field-label">
											<label for="logo_link_url"><?php esc_html_e( 'Logo Link URL', 'cope-login' ); ?></label>
											<p class="description"><?php esc_html_e( 'Leave empty to link to your homepage.', 'cope-login' ); ?></p>
										</div>
										<div class="copewp-field-control">
											<input type="url" id="logo_link_url" name="cope_login_options[logo_link_url]" value="<?php echo esc_url( $options['logo_link_url'] ); ?>" class="regular-text" placeholder="https://example.com">
										</div>
									</div>
								</div>
							</div>
						</div>

						<!-- Background Section -->
						<div class="copewp-card" id="copewp-sec-bg">
							<div class="copewp-card-header">
								<span class="dashicons dashicons-art"></span>
								<h3><?php esc_html_e( 'Background Settings', 'cope-login' ); ?></h3>
							</div>
							<div class="copewp-card-body">
								<div class="copewp-customizer-section">
									<div class="copewp-field-row-grid copewp-field-row-grid--2">
										<div class="copewp-field-group">
											<label><?php esc_html_e( 'Background Color', 'cope-login' ); ?></label>
											<input type="text" name="cope_login_options[bg_color]" value="<?php echo esc_attr( $options['bg_color'] ); ?>" class="copewp-color-picker">
										</div>
										<div class="copewp-field-group">
											<label><?php esc_html_e( 'Use Gradient', 'cope-login' ); ?></label>
											<div class="copewp-switch-field">
												<input type="checkbox" id="bg_use_gradient" name="cope_login_options[bg_use_gradient]" value="1" <?php checked( $options['bg_use_gradient'], true ); ?>>
												<label for="bg_use_gradient"><?php esc_html_e( 'Enable Gradient', 'cope-login' ); ?></label>
											</div>
										</div>
									</div>

									<div class="copewp-field-row-grid copewp-field-row-grid--2 copewp-gradient-field" <?php echo ! $options['bg_use_gradient'] ? 'style="display:none;"' : ''; ?>>
										<div class="copewp-field-group">
											<label><?php esc_html_e( 'Gradient Color 2', 'cope-login' ); ?></label>
											<input type="text" name="cope_login_options[bg_color_2]" value="<?php echo esc_attr( $options['bg_color_2'] ); ?>" class="copewp-color-picker">
										</div>
										<div class="copewp-field-group">
											<label><?php esc_html_e( 'Gradient Direction', 'cope-login' ); ?></label>
											<select name="cope_login_options[bg_gradient_dir]">
												<option value="to bottom" <?php selected( $options['bg_gradient_dir'], 'to bottom' ); ?>><?php esc_html_e( 'To Bottom', 'cope-login' ); ?></option>
												<option value="to top" <?php selected( $options['bg_gradient_dir'], 'to top' ); ?>><?php esc_html_e( 'To Top', 'cope-login' ); ?></option>
												<option value="to right" <?php selected( $options['bg_gradient_dir'], 'to right' ); ?>><?php esc_html_e( 'To Right', 'cope-login' ); ?></option>
												<option value="to bottom right" <?php selected( $options['bg_gradient_dir'], 'to bottom right' ); ?>><?php esc_html_e( 'To Bottom Right', 'cope-login' ); ?></option>
												<option value="45deg" <?php selected( $options['bg_gradient_dir'], '45deg' ); ?>><?php esc_html_e( '45 Degrees', 'cope-login' ); ?></option>
											</select>
										</div>
									</div>

									<div class="copewp-field-row">
										<div class="copewp-field-label">
											<label><?php esc_html_e( 'Background Image', 'cope-login' ); ?></label>
											<p class="description"><?php esc_html_e( 'Set a full-screen background image.', 'cope-login' ); ?></p>
										</div>
										<div class="copewp-field-control">
											<div class="copewp-media-upload">
												<input type="hidden" name="cope_login_options[bg_image_id]" id="cope_bg_image_id" value="<?php echo esc_attr( $options['bg_image_id'] ); ?>">
												<input type="hidden" name="cope_login_options[bg_image_url]" id="cope_bg_image_url" value="<?php echo esc_url( $options['bg_image_url'] ); ?>">
												<div id="cope_bg_image_preview" class="copewp-preview-box-modern">
													<?php if ( $options['bg_image_url'] ) : ?>
														<img alt="<?php esc_attr_e( 'Background preview', 'cope-login' ); ?>" src="<?php echo esc_url( $options['bg_image_url'] ); ?>">
													<?php else : ?>
														<div class="copewp-preview-placeholder">
															<span class="dashicons dashicons-format-image"></span>
														</div>
													<?php endif; ?>
												</div>
												<div class="copewp-media-actions">
													<button type="button" class="button button-secondary copewp-browse-media" data-target="cope_bg_image" data-title="<?php esc_attr_e( 'Select Background', 'cope-login' ); ?>" data-button="<?php esc_attr_e( 'Use Image', 'cope-login' ); ?>">
														<?php $options['bg_image_url'] ? esc_html_e( 'Change', 'cope-login' ) : esc_html_e( 'Upload Image', 'cope-login' ); ?>
													</button>
													<button type="button" class="button button-link-delete copewp-remove-media <?php echo ! $options['bg_image_url'] ? 'hidden' : ''; ?>" data-target="cope_bg_image">
														<?php esc_html_e( 'Remove', 'cope-login' ); ?>
													</button>
												</div>
											</div>
										</div>
									</div>
								</div>
							</div>
						</div>

						<!-- Login Page Improvement Section -->
						<div class="copewp-card" id="copewp-sec-form">
							<div class="copewp-card-header">
								<span class="dashicons dashicons-admin-appearance"></span>
								<h3><?php esc_html_e( 'Login Page Improvement', 'cope-login' ); ?></h3>
							</div>
							<div class="copewp-card-body">
								<div class="copewp-customizer-section">
									<div class="copewp-field-row-grid">
										<div class="copewp-field-group">
											<label><?php esc_html_e( 'Form Background', 'cope-login' ); ?></label>
											<input type="text" name="cope_login_options[form_bg_color]" value="<?php echo esc_attr( $options['form_bg_color'] ); ?>" class="copewp-color-picker">
										</div>
										<div class="copewp-field-group">
											<label><?php esc_html_e( 'Border Color', 'cope-login' ); ?></label>
											<input type="text" name="cope_login_options[form_border_color]" value="<?php echo esc_attr( $options['form_border_color'] ); ?>" class="copewp-color-picker">
										</div>
										<div class="copewp-field-group">
											<label><?php esc_html_e( 'Text Color', 'cope-login' ); ?></label>
											<input type="text" name="cope_login_options[form_text_color]" value="<?php echo esc_attr( $options['form_text_color'] ); ?>" class="copewp-color-picker">
										</div>
									</div>

									<div class="copewp-field-row-grid">
										<div class="copewp-field-group">
											<label><?php esc_html_e( 'Form Opacity', 'cope-login' ); ?></label>
											<div class="copewp-range-group">
												<input type="range" name="cope_login_options[form_opacity]" min="0" max="100" value="<?php echo esc_attr( $options['form_opacity'] ); ?>" data-unit="%">
												<output><?php echo esc_html( $options['form_opacity'] ); ?>%</output>
											</div>
										</div>
										<div class="copewp-field-group">
											<label><?php esc_html_e( 'Glass Blur', 'cope-login' ); ?></label>
											<div class="copewp-range-group">
												<input type="range" name="cope_login_options[form_blur]" min="0" max="20" value="<?php echo esc_attr( $options['form_blur'] ); ?>" data-unit="px">
												<output><?php echo esc_html( $options['form_blur'] ); ?>px</output>
											</div>
										</div>
										<div class="copewp-field-group">
											<label><?php esc_html_e( 'Form Width', 'cope-login' ); ?></label>
											<div class="copewp-range-group">
												<input type="range" name="cope_login_options[form_width]" min="250" max="600" step="10" value="<?php echo esc_attr( $options['form_width'] ); ?>" data-unit="px">
												<output><?php echo esc_html( $options['form_width'] ); ?>px</output>
											</div>
										</div>
									</div>
								</div>
							</div>
						</div>

						<!-- Login Button Section -->
						<div class="copewp-card" id="copewp-sec-button">
							<div class="copewp-card-header">
								<span class="dashicons dashicons-button"></span>
								<h3><?php esc_html_e( 'Login Button', 'cope-login' ); ?></h3>
							</div>
							<div class="copewp-card-body">
								<div class="copewp-customizer-section">
									<div class="copewp-field-row">
										<div class="copewp-field-label">
											<label for="btn_text"><?php esc_html_e( 'Button Text', 'cope-login' ); ?></label>
										</div>
										<div class="copewp-field-control">
											<input type="text" id="btn_text" name="cope_login_options[btn_text]" value="<?php echo esc_attr( $options['btn_text'] ); ?>" class="regular-text">
										</div>
									</div>

									<div class="copewp-field-row-grid">
										<div class="copewp-field-group">
											<label><?php esc_html_e( 'Normal Bg', 'cope-login' ); ?></label>
											<input type="text" name="cope_login_options[btn_bg_color]" value="<?php echo esc_attr( $options['btn_bg_color'] ); ?>" class="copewp-color-picker">
										</div>
										<div class="copewp-field-group">
											<label><?php esc_html_e( 'Hover Bg', 'cope-login' ); ?></label>
											<input type="text" name="cope_login_options[btn_hover_bg_color]" value="<?php echo esc_attr( $options['btn_hover_bg_color'] ); ?>" class="copewp-color-picker">
										</div>
										<div class="copewp-field-group">
											<label><?php esc_html_e( 'Text Color', 'cope-login' ); ?></label>
											<input type="text" name="cope_login_options[btn_text_color]" value="<?php echo esc_attr( $options['btn_text_color'] ); ?>" class="copewp-color-picker">
										</div>
									</div>

									<div class="copewp-field-row-grid">
										<div class="copewp-field-group">
											<label><?php esc_html_e( 'Font Size', 'cope-login' ); ?></label>
											<div class="mk-sec-input-group-compact">
												<input type="number" name="cope_login_options[btn_font_size]" value="<?php echo esc_attr( $options['btn_font_size'] ); ?>">
												<span class="mk-sec-input-group__suffix">px</span>
											</div>
										</div>
										<div class="copewp-field-group">
											<label><?php esc_html_e( 'Border Radius', 'cope-login' ); ?></label>
											<div class="mk-sec-input-group-compact">
												<input type="number" name="cope_login_options[btn_border_radius]" value="<?php echo esc_attr( $options['btn_border_radius'] ); ?>">
												<span class="mk-sec-input-group__suffix">px</span>
											</div>
										</div>
										<div class="copewp-field-group">
											<label><?php esc_html_e( 'Layout', 'cope-login' ); ?></label>
											<div class="copewp-switch-field">
												<input type="checkbox" id="btn_full_width" name="cope_login_options[btn_full_width]" value="1" <?php checked( $options['btn_full_width'], true ); ?>>
												<label for="btn_full_width"><?php esc_html_e( 'Full Width', 'cope-login' ); ?></label>
											</div>
										</div>
									</div>

									<div class="copewp-field-row">
										<div class="copewp-field-label">
											<label><?php esc_html_e( 'Button Padding', 'cope-login' ); ?></label>
											<p class="description"><?php esc_html_e( 'Vertical x Horizontal padding.', 'cope-login' ); ?></p>
										</div>
										<div class="copewp-field-control">
											<div class="mk-sec-input-row">
												<div class="mk-sec-input-group-compact">
													<input type="number" name="cope_login_options[btn_padding_v]" value="<?php echo esc_attr( $options['btn_padding_v'] ); ?>">
													<span class="mk-sec-input-group__suffix">V px</span>
												</div>
												<div class="mk-sec-input-group-compact">
													<input type="number" name="cope_login_options[btn_padding_h]" value="<?php echo esc_attr( $options['btn_padding_h'] ); ?>">
													<span class="mk-sec-input-group__suffix">H px</span>
												</div>
											</div>
										</div>
									</div>
								</div>
							</div>
						</div>

						<!-- Typography & Inputs Section -->
						<div class="copewp-card" id="copewp-sec-typo">
							<div class="copewp-card-header">
								<span class="dashicons dashicons-editor-spellcheck"></span>
								<h3><?php esc_html_e( 'Typography & Inputs', 'cope-login' ); ?></h3>
							</div>
							<div class="copewp-card-body">
								<div class="copewp-customizer-section">
									<div class="copewp-field-row-grid">
										<div class="copewp-field-group">
											<label for="font_family"><?php esc_html_e( 'Font Family', 'cope-login' ); ?></label>
											<select id="font_family" name="cope_login_options[font_family]">
												<option value="system" <?php selected( $options['font_family'], 'system' ); ?>><?php esc_html_e( 'System Default', 'cope-login' ); ?></option>
												<option value="modern-sans" <?php selected( in_array( $options['font_family'], array( 'modern-sans', 'Inter' ), true ), true ); ?>><?php esc_html_e( 'Modern Sans', 'cope-login' ); ?></option>
												<option value="geometric" <?php selected( in_array( $options['font_family'], array( 'geometric', 'Outfit' ), true ), true ); ?>><?php esc_html_e( 'Clean Geometric', 'cope-login' ); ?></option>
												<option value="serif" <?php selected( $options['font_family'], 'serif' ); ?>><?php esc_html_e( 'Editorial Serif', 'cope-login' ); ?></option>
												<option value="mono" <?php selected( $options['font_family'], 'mono' ); ?>><?php esc_html_e( 'Technical Mono', 'cope-login' ); ?></option>
											</select>
										</div>
										<div class="copewp-field-group">
											<label for="input_border_radius"><?php esc_html_e( 'Input Radius', 'cope-login' ); ?></label>
											<div class="mk-sec-input-group-compact">
												<input type="number" id="input_border_radius" name="cope_login_options[input_border_radius]" value="<?php echo esc_attr( $options['input_border_radius'] ); ?>">
												<span class="mk-sec-input-group__suffix">px</span>
											</div>
										</div>
										<div class="copewp-field-group">
											<label for="shadow_depth"><?php esc_html_e( 'Shadows', 'cope-login' ); ?></label>
											<select id="shadow_depth" name="cope_login_options[shadow_depth]">
												<option value="none" <?php selected( $options['shadow_depth'], 'none' ); ?>><?php esc_html_e( 'None', 'cope-login' ); ?></option>
												<option value="soft" <?php selected( $options['shadow_depth'], 'soft' ); ?>><?php esc_html_e( 'Soft', 'cope-login' ); ?></option>
												<option value="medium" <?php selected( $options['shadow_depth'], 'medium' ); ?>><?php esc_html_e( 'Medium', 'cope-login' ); ?></option>
												<option value="deep" <?php selected( $options['shadow_depth'], 'deep' ); ?>><?php esc_html_e( 'Deep', 'cope-login' ); ?></option>
											</select>
										</div>
									</div>

									<div class="copewp-field-row">
										<div class="copewp-field-label">
											<label><?php esc_html_e( 'Effects', 'cope-login' ); ?></label>
										</div>
										<div class="copewp-field-control">
											<div class="copewp-switch-field">
												<input type="checkbox" id="enable_animation" name="cope_login_options[enable_animation]" value="1" <?php checked( $options['enable_animation'], true ); ?>>
												<label for="enable_animation"><?php esc_html_e( 'Enable Entrance Animation', 'cope-login' ); ?></label>
											</div>
										</div>
									</div>
								</div>
							</div>
						</div>

						<!-- Custom Text Section -->
						<div class="copewp-card" id="copewp-sec-text">
							<div class="copewp-card-header">
								<span class="dashicons dashicons-editor-quote"></span>
								<h3><?php esc_html_e( 'Custom Text', 'cope-login' ); ?></h3>
							</div>
							<div class="copewp-card-body">
								<div class="copewp-customizer-section">
									<div class="copewp-field-row">
										<div class="copewp-field-label">
											<label for="tagline"><?php esc_html_e( 'Tagline Text', 'cope-login' ); ?></label>
											<p class="description"><?php esc_html_e( 'Displayed above the login form.', 'cope-login' ); ?></p>
										</div>
										<div class="copewp-field-control">
											<textarea id="tagline" name="cope_login_options[tagline]" rows="3" class="large-text"><?php echo esc_textarea( $options['tagline'] ); ?></textarea>
										</div>
									</div>
									<div class="copewp-field-row">
										<div class="copewp-field-label">
											<label for="footer_text"><?php esc_html_e( 'Footer Text', 'cope-login' ); ?></label>
											<p class="description"><?php esc_html_e( 'Displayed at the very bottom of the page.', 'cope-login' ); ?></p>
										</div>
										<div class="copewp-field-control">
											<textarea id="footer_text" name="cope_login_options[footer_text]" rows="3" class="large-text"><?php echo esc_textarea( $options['footer_text'] ); ?></textarea>
										</div>
									</div>
								</div>
							</div>
						</div>
							</div><!-- .copewp-customizer-controls -->

							<div class="copewp-customizer-preview-col">
								<div class="copewp-card copewp-preview-sticky">
									<div class="copewp-card-header">
										<span class="dashicons dashicons-visibility"></span>
										<h3><?php esc_html_e( 'Live Login Preview', 'cope-login' ); ?></h3>
									</div>
									<div class="copewp-card-body" style="padding: 16px;">
										<div id="copewp-live-preview-stage" class="copewp-live-stage">
											<div id="copewp-preview-login-wrap" class="copewp-preview-login-wrap">
												<div id="copewp-preview-logo" class="copewp-preview-logo"></div>
												<p id="copewp-preview-tagline" class="copewp-preview-tagline" style="display:none;"></p>
												<div id="copewp-preview-form" class="copewp-preview-form">
													<label class="copewp-preview-label"><?php esc_html_e( 'Username or Email Address', 'cope-login' ); ?></label>
													<div class="copewp-preview-input">admin@example.com</div>
													<label class="copewp-preview-label"><?php esc_html_e( 'Password', 'cope-login' ); ?></label>
													<div class="copewp-preview-input">••••••••••••</div>
													<div class="copewp-preview-actions">
														<span class="copewp-preview-remember"><span class="copewp-preview-chk"></span> <?php esc_html_e( 'Remember Me', 'cope-login' ); ?></span>
														<span id="copewp-preview-btn" class="copewp-preview-btn"><?php echo esc_html( $options['btn_text'] ); ?></span>
													</div>
												</div>
												<div id="copewp-preview-links" class="copewp-preview-links">
													<span><?php esc_html_e( 'Lost your password?', 'cope-login' ); ?></span>
													<span>&larr; <?php echo esc_html( get_bloginfo( 'name' ) ); ?></span>
												</div>
												<div id="copewp-preview-footer" class="copewp-preview-footer" style="display:none;"></div>
											</div>
										</div>
									</div>
								</div>
							</div>
						</div><!-- .copewp-customizer-layout -->
					</div> <!-- #tab-customization -->

					<?php require plugin_dir_path( __FILE__ ) . 'views/tab-activity.php'; ?>

					<div class="copewp-tab-content <?php echo 'whatsnew' === $active_tab ? 'active' : ''; ?>" id="tab-whatsnew">
						<div class="copewp-card copewp-card-features">
							<div class="copewp-card-header">
								<span class="dashicons dashicons-star-filled"></span>
								<h3><?php esc_html_e( "What's New in v1.4.0", 'cope-login' ); ?></h3>
							</div>
							<div class="copewp-card-body">
								<p><?php esc_html_e( 'Version 1.4.0 brings phishing-resistant WebAuthn Passkeys, one-time Magic Login email links, and expiring Temporary Access links—built natively with zero third-party SDK bloat.', 'cope-login' ); ?></p>

								<ul class="copewp-features-list">
									<li>
										<span class="dashicons dashicons-id"></span>
										<strong><?php esc_html_e( 'WebAuthn Passkeys (FIDO2):', 'cope-login' ); ?></strong>
										<?php esc_html_e( 'Sign in with Touch ID, Face ID, Windows Hello, or hardware keys directly on your custom login screen, manage devices in User Profile, and enforce passkeys by role.', 'cope-login' ); ?>
									</li>
									<li>
										<span class="dashicons dashicons-email-alt"></span>
										<strong><?php esc_html_e( 'Passwordless Magic Login Links:', 'cope-login' ); ?></strong>
										<?php esc_html_e( 'Send single-use, HMAC-signed login links with configurable TTL, strict per-IP/account rate limits, and anti-enumeration responses.', 'cope-login' ); ?>
									</li>
									<li>
										<span class="dashicons dashicons-clock"></span>
										<strong><?php esc_html_e( 'Temporary Admin Access Links:', 'cope-login' ); ?></strong>
										<?php esc_html_e( 'Generate scoped, password-locked support links capped at 48 hours and 1–3 uses, with creator attribution, creation counter, and automatic session revocation.', 'cope-login' ); ?>
									</li>
									<li>
										<span class="dashicons dashicons-sos"></span>
										<strong><?php esc_html_e( 'Device Recovery Codes & WP-CLI:', 'cope-login' ); ?></strong>
										<?php esc_html_e( '8 single-use hashed recovery codes per Passkey user plus wp cope-login reset-passkeys and revoke-temp emergency CLI commands.', 'cope-login' ); ?>
									</li>
									<li>
										<span class="dashicons dashicons-shield-alt"></span>
										<strong><?php esc_html_e( 'Brute-Force, Turnstile & Hardening:', 'cope-login' ); ?></strong>
										<?php esc_html_e( 'Configurable IP lockouts, CIDR allowlist, Cloudflare Turnstile, hidden honeypot, ?author=N & REST /wp/v2/users blocking, and XML-RPC guard.', 'cope-login' ); ?>
									</li>
									<li>
										<span class="dashicons dashicons-visibility"></span>
										<strong><?php esc_html_e( 'Live Customizer & Audit Log:', 'cope-login' ); ?></strong>
										<?php esc_html_e( 'Side-by-side live login preview, native zero-CDN system fonts, 1-click presets, role redirects, activity audit table, and session termination.', 'cope-login' ); ?>
									</li>
								</ul>

								<div class="copewp-whatsnew-prev">
									<strong><?php esc_html_e( 'Earlier in v1.3.0 & v1.2.1:', 'cope-login' ); ?></strong>
									<?php esc_html_e( 'Rate limiting, anti-enumeration, Turnstile, audit logging, role redirects, live customizer preview, full core wp-login.php delegation, and WordPress 7.2 + PHP 7.2–8.6 compatibility.', 'cope-login' ); ?>
									<div class="copewp-whatsnew-links">
										<a href="<?php echo esc_url( self::DOCS_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Read Official Documentation & WP-CLI Guides', 'cope-login' ); ?> &rarr;</a>
										<span aria-hidden="true">&middot;</span>
										<a href="<?php echo esc_url( self::SUPPORT_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Support Forum', 'cope-login' ); ?></a>
									</div>
								</div>
							</div>
						</div>
					</div> <!-- #tab-whatsnew -->
				</form>

				<div id="copewp-confirm-modal" class="copewp-modal" role="dialog" aria-modal="true" aria-labelledby="copewp-modal-title" hidden>
					<div class="copewp-modal-backdrop" data-close-modal="1"></div>
					<div class="copewp-modal-card">
						<h3 id="copewp-modal-title"><?php esc_html_e( 'Confirm Action', 'cope-login' ); ?></h3>
						<p id="copewp-modal-message"></p>
						<div class="copewp-modal-actions">
							<button type="button" class="button button-secondary" id="copewp-modal-cancel"><?php esc_html_e( 'Cancel', 'cope-login' ); ?></button>
							<button type="button" class="button button-primary" id="copewp-modal-confirm"><?php esc_html_e( 'Confirm', 'cope-login' ); ?></button>
						</div>
					</div>
				</div>
			</div>
			<?php
		}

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
			$value = is_scalar( $value ) ? sanitize_title_with_dashes( (string) $value ) : '';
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
			$value = is_scalar( $value ) ? trim( (string) $value ) : '';
			if ( '' === $value || '1' === $value ) {
				return '';
			}

			$sanitized = sanitize_title_with_dashes( $value );
			if ( '' === $sanitized || '1' === $sanitized ) {
				return '';
			}

			$login_slug = get_option( $this->slug_option, 'login' );
			if ( in_array( $sanitized, array( 'wp-login', 'wp-login-php', 'wp-admin', 'admin', $login_slug ), true ) ) {
				add_settings_error(
					$this->redirect_option,
					'invalid_redirect',
					__( 'Redirect slug cannot point to wp-login, wp-admin, or your custom login URL.', 'cope-login' )
				);
				$previous = get_option( $this->redirect_option, '' );
				return '1' === (string) $previous ? '' : $previous;
			}

			return $sanitized;
		}

		/**
		 * Sanitize a hex color value with empty-string fallback.
		 *
		 * @param mixed  $value    Raw value.
		 * @param string $fallback Fallback color or empty string.
		 * @return string
		 */
		private function sanitize_hex_or_default( $value, $fallback = '' ) {
			if ( ! is_scalar( $value ) ) {
				return $fallback;
			}
			$color = sanitize_hex_color( (string) $value );
			return $color ? $color : $fallback;
		}

		/**
		 * Sanitize a scalar single-line or multiline string option safely on PHP 8+.
		 *
		 * @param array  $options   Source options array.
		 * @param string $key       Key name.
		 * @param string $fallback  Default string value.
		 * @param bool   $multiline Whether to preserve newlines.
		 * @return string
		 */
		private function sanitize_string_option( $options, $key, $fallback = '', $multiline = false ) {
			if ( ! isset( $options[ $key ] ) || ! is_scalar( $options[ $key ] ) ) {
				return $fallback;
			}
			$raw = (string) $options[ $key ];
			return $multiline ? sanitize_textarea_field( $raw ) : sanitize_text_field( $raw );
		}

		/**
		 * Sanitize a URL option safely from scalar input.
		 *
		 * @param array  $options Source options array.
		 * @param string $key     Key name.
		 * @return string
		 */
		private function sanitize_url_option( $options, $key ) {
			if ( ! isset( $options[ $key ] ) || ! is_scalar( $options[ $key ] ) ) {
				return '';
			}
			return esc_url_raw( trim( (string) $options[ $key ] ) );
		}

		/**
		 * Sanitize the customization options before saving.
		 *
		 * @param array $options The options array entered by the user.
		 * @return array The sanitized options.
		 */
		public function sanitize_customization_options( $options ) {
			if ( ! is_array( $options ) ) {
				return array();
			}

			$sanitized = array();

			// Logo.
			$sanitized['logo_url']        = $this->sanitize_url_option( $options, 'logo_url' );
			$sanitized['logo_id']         = isset( $options['logo_id'] ) && is_scalar( $options['logo_id'] ) ? absint( $options['logo_id'] ) : 0;
			$sanitized['logo_width']      = isset( $options['logo_width'] ) && is_scalar( $options['logo_width'] ) ? absint( $options['logo_width'] ) : 80;
			$sanitized['logo_height']     = isset( $options['logo_height'] ) && is_scalar( $options['logo_height'] ) ? absint( $options['logo_height'] ) : 80;
			$sanitized['logo_center']     = ! empty( $options['logo_center'] );
			$sanitized['logo_link_url']   = $this->sanitize_url_option( $options, 'logo_link_url' );
			$sanitized['logo_hover_text'] = $this->sanitize_string_option( $options, 'logo_hover_text', '' );

			// Background.
			$allowed_grad_dirs            = array( 'to bottom', 'to top', 'to right', 'to bottom right', '45deg' );
			$grad_dir                     = $this->sanitize_string_option( $options, 'bg_gradient_dir', 'to bottom' );
			$sanitized['bg_color']        = $this->sanitize_hex_or_default( isset( $options['bg_color'] ) ? $options['bg_color'] : '', '' );
			$sanitized['bg_use_gradient'] = ! empty( $options['bg_use_gradient'] );
			$sanitized['bg_color_2']      = $this->sanitize_hex_or_default( isset( $options['bg_color_2'] ) ? $options['bg_color_2'] : '', '' );
			$sanitized['bg_gradient_dir'] = in_array( $grad_dir, $allowed_grad_dirs, true ) ? $grad_dir : 'to bottom';
			$sanitized['bg_image_url']    = $this->sanitize_url_option( $options, 'bg_image_url' );
			$sanitized['bg_image_id']     = isset( $options['bg_image_id'] ) && is_scalar( $options['bg_image_id'] ) ? absint( $options['bg_image_id'] ) : 0;

			// Form Styling.
			$sanitized['form_bg_color']     = $this->sanitize_hex_or_default( isset( $options['form_bg_color'] ) ? $options['form_bg_color'] : '', '' );
			$sanitized['form_border_color'] = $this->sanitize_hex_or_default( isset( $options['form_border_color'] ) ? $options['form_border_color'] : '', '' );
			$sanitized['form_text_color']   = $this->sanitize_hex_or_default( isset( $options['form_text_color'] ) ? $options['form_text_color'] : '', '' );

			// Form Advanced.
			$sanitized['form_opacity'] = isset( $options['form_opacity'] ) && is_scalar( $options['form_opacity'] ) ? min( 100, absint( $options['form_opacity'] ) ) : 100;
			$sanitized['form_blur']    = isset( $options['form_blur'] ) && is_scalar( $options['form_blur'] ) ? min( 50, absint( $options['form_blur'] ) ) : 0;
			$sanitized['form_width']   = isset( $options['form_width'] ) && is_scalar( $options['form_width'] ) ? max( 240, min( 600, absint( $options['form_width'] ) ) ) : 320;

			// Buttons.
			$sanitized['btn_text']           = $this->sanitize_string_option( $options, 'btn_text', '' );
			$sanitized['btn_bg_color']       = $this->sanitize_hex_or_default( isset( $options['btn_bg_color'] ) ? $options['btn_bg_color'] : '', '' );
			$sanitized['btn_hover_bg_color'] = $this->sanitize_hex_or_default( isset( $options['btn_hover_bg_color'] ) ? $options['btn_hover_bg_color'] : '', '' );
			$sanitized['btn_text_color']     = $this->sanitize_hex_or_default( isset( $options['btn_text_color'] ) ? $options['btn_text_color'] : '', '' );
			$sanitized['btn_font_size']      = isset( $options['btn_font_size'] ) && is_scalar( $options['btn_font_size'] ) ? absint( $options['btn_font_size'] ) : 13;
			$sanitized['btn_padding_v']      = isset( $options['btn_padding_v'] ) && is_scalar( $options['btn_padding_v'] ) ? absint( $options['btn_padding_v'] ) : 0;
			$sanitized['btn_padding_h']      = isset( $options['btn_padding_h'] ) && is_scalar( $options['btn_padding_h'] ) ? absint( $options['btn_padding_h'] ) : 12;
			$sanitized['btn_border_radius']  = isset( $options['btn_border_radius'] ) && is_scalar( $options['btn_border_radius'] ) ? absint( $options['btn_border_radius'] ) : 3;
			$sanitized['btn_full_width']     = ! empty( $options['btn_full_width'] );

			// Typography & Extra.
			$allowed_fonts                    = array( 'system', 'modern-sans', 'geometric', 'serif', 'mono', 'Inter', 'Outfit', 'Roboto' );
			$font                             = $this->sanitize_string_option( $options, 'font_family', 'system' );
			$allowed_shadows                  = array( 'none', 'soft', 'medium', 'deep' );
			$shadow                           = $this->sanitize_string_option( $options, 'shadow_depth', 'medium' );
			$sanitized['font_family']         = in_array( $font, $allowed_fonts, true ) ? $font : 'system';
			$sanitized['input_border_radius'] = isset( $options['input_border_radius'] ) && is_scalar( $options['input_border_radius'] ) ? absint( $options['input_border_radius'] ) : 4;
			$sanitized['shadow_depth']        = in_array( $shadow, $allowed_shadows, true ) ? $shadow : 'medium';
			$sanitized['enable_animation']    = ! empty( $options['enable_animation'] );
			$sanitized['tagline']             = $this->sanitize_string_option( $options, 'tagline', '', true );
			$sanitized['footer_text']         = $this->sanitize_string_option( $options, 'footer_text', '', true );

			return $sanitized;
		}

		/**
		 * Sanitize security & redirect options before saving.
		 *
		 * @param array $options Security options array.
		 * @return array
		 */
		public function sanitize_security_options( $options ) {
			if ( ! is_array( $options ) ) {
				return Copewp_Login_Security::get_defaults();
			}

			$defaults  = Copewp_Login_Security::get_defaults();
			$sanitized = array();

			$bool_keys = array(
				'enable_rate_limit',
				'trust_proxy_headers',
				'notify_on_lockout',
				'generic_login_errors',
				'block_author_enum',
				'block_rest_users',
				'disable_xmlrpc_auth',
				'disable_app_passwords',
				'enable_honeypot',
				'enable_turnstile',
				'smart_bookmark_cookie',
				'override_redirect_to',
				'enable_audit_log',
				'enable_magic_login',
				'enable_passkeys',
			);
			foreach ( $bool_keys as $key ) {
				$sanitized[ $key ] = ! empty( $options[ $key ] );
			}

			$sanitized['max_attempts']         = isset( $options['max_attempts'] ) ? max( 1, min( 50, absint( $options['max_attempts'] ) ) ) : $defaults['max_attempts'];
			$sanitized['attempt_window']       = isset( $options['attempt_window'] ) ? max( 1, min( 1440, absint( $options['attempt_window'] ) ) ) : $defaults['attempt_window'];
			$sanitized['lockout_duration']     = isset( $options['lockout_duration'] ) ? max( 1, min( 1440, absint( $options['lockout_duration'] ) ) ) : $defaults['lockout_duration'];
			$sanitized['audit_retention_days'] = isset( $options['audit_retention_days'] ) ? max( 1, min( 365, absint( $options['audit_retention_days'] ) ) ) : $defaults['audit_retention_days'];
			$sanitized['magic_link_ttl']       = isset( $options['magic_link_ttl'] ) ? max( 5, min( 60, absint( $options['magic_link_ttl'] ) ) ) : $defaults['magic_link_ttl'];

			$sanitized['passkey_required_roles'] = array();
			if ( ! empty( $options['passkey_required_roles'] ) && is_array( $options['passkey_required_roles'] ) ) {
				$valid_roles = function_exists( 'wp_roles' ) ? array_keys( wp_roles()->get_names() ) : array();
				foreach ( $options['passkey_required_roles'] as $role_key ) {
					$clean_role = is_scalar( $role_key ) ? sanitize_key( (string) $role_key ) : '';
					if ( '' !== $clean_role && ( empty( $valid_roles ) || in_array( $clean_role, $valid_roles, true ) ) && ! in_array( $clean_role, $sanitized['passkey_required_roles'], true ) ) {
						$sanitized['passkey_required_roles'][] = $clean_role;
					}
				}
			}

			$sanitized['ip_allowlist']         = isset( $options['ip_allowlist'] ) ? sanitize_textarea_field( (string) $options['ip_allowlist'] ) : '';
			$sanitized['turnstile_site_key']   = isset( $options['turnstile_site_key'] ) ? sanitize_text_field( trim( (string) $options['turnstile_site_key'] ) ) : '';
			$sanitized['turnstile_secret_key'] = isset( $options['turnstile_secret_key'] ) ? sanitize_text_field( trim( (string) $options['turnstile_secret_key'] ) ) : '';
			$theme                             = isset( $options['turnstile_theme'] ) ? sanitize_key( (string) $options['turnstile_theme'] ) : 'auto';
			$sanitized['turnstile_theme']      = in_array( $theme, array( 'auto', 'light', 'dark' ), true ) ? $theme : 'auto';

			foreach ( array( 'role_login_redirects', 'role_logout_redirects' ) as $map_key ) {
				$sanitized[ $map_key ] = array();
				if ( ! empty( $options[ $map_key ] ) && is_array( $options[ $map_key ] ) ) {
					foreach ( $options[ $map_key ] as $role => $url ) {
						$role = sanitize_key( (string) $role );
						$url  = trim( sanitize_text_field( (string) $url ) );
						if ( '' !== $role && '' !== $url ) {
							$sanitized[ $map_key ][ $role ] = $url;
						}
					}
				}
			}

			return $sanitized;
		}

		/**
		 * AJAX handler to save plugin settings.
		 *
		 * @return void
		 */
		public function copewp_save_settings() {
			$this->verify_ajax_admin_request( 'copewp_save_settings' );

			// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$raw_slug     = isset( $_POST[ $this->slug_option ] ) ? wp_unslash( $_POST[ $this->slug_option ] ) : 'login';
			$raw_redirect = isset( $_POST[ $this->redirect_option ] ) ? wp_unslash( $_POST[ $this->redirect_option ] ) : '';
			$raw_opts     = isset( $_POST['cope_login_options'] ) ? wp_unslash( $_POST['cope_login_options'] ) : array();
			$raw_sec_opts = isset( $_POST[ Copewp_Login_Security::OPTION_KEY ] ) ? wp_unslash( $_POST[ Copewp_Login_Security::OPTION_KEY ] ) : array();
			// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

			$slug        = $this->sanitize_slug( $raw_slug );
			$slug_errors = get_settings_errors( $this->slug_option );
			if ( ! empty( $slug_errors ) ) {
				wp_send_json_error( array( 'message' => $slug_errors[0]['message'] ), 400 );
			}

			update_option( $this->slug_option, $slug );

			$redirect        = $this->sanitize_redirect( $raw_redirect );
			$redirect_errors = get_settings_errors( $this->redirect_option );
			if ( ! empty( $redirect_errors ) ) {
				wp_send_json_error( array( 'message' => $redirect_errors[0]['message'] ), 400 );
			}

			$opts     = $this->sanitize_customization_options( $raw_opts );
			$sec_opts = $this->sanitize_security_options( $raw_sec_opts );

			update_option( $this->redirect_option, $redirect );
			update_option( 'cope_login_options', $opts );
			update_option( Copewp_Login_Security::OPTION_KEY, $sec_opts );

			wp_send_json_success(
				array(
					'message'   => __( 'Settings saved successfully!', 'cope-login' ),
					'login_url' => $this->get_login_url(),
				)
			);
		}

		/**
		 * AJAX handler to unlock a locked IP address or all IPs.
		 *
		 * @return void
		 */
		public function copewp_unlock_ip() {
			$this->verify_ajax_admin_request( 'copewp_admin_action' );
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce checked in verify_ajax_admin_request().
			$ip_hash = isset( $_POST['ip_hash'] ) ? sanitize_key( wp_unslash( $_POST['ip_hash'] ) ) : '';
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			if ( '' === $ip_hash ) {
				wp_send_json_error( array( 'message' => __( 'Missing IP identifier.', 'cope-login' ) ), 400 );
			}

			Copewp_Login_Security::unlock_ip( $ip_hash );
			wp_send_json_success( array( 'message' => __( 'IP lockout cleared.', 'cope-login' ) ) );
		}

		/**
		 * AJAX handler to clear stored audit logs.
		 *
		 * @return void
		 */
		public function copewp_clear_logs() {
			$this->verify_ajax_admin_request( 'copewp_admin_action' );
			if ( $this->audit ) {
				$this->audit->clear_logs();
			}
			wp_send_json_success( array( 'message' => __( 'Activity log cleared.', 'cope-login' ) ) );
		}

		/**
		 * AJAX handler to terminate all other active sessions across the site.
		 *
		 * @return void
		 */
		public function copewp_terminate_sessions() {
			$this->verify_ajax_admin_request( 'copewp_admin_action' );
			$cleared = $this->audit ? $this->audit->terminate_all_sessions( true ) : 0;
			wp_send_json_success(
				array(
					'message' => sprintf(
						/* translators: %d: Number of user accounts cleared. */
						__( 'Terminated other active sessions for %d user account(s).', 'cope-login' ),
						(int) $cleared
					),
				)
			);
		}

		/**
		 * AJAX handler to import JSON customization/security settings.
		 *
		 * @return void
		 */
		public function copewp_import_settings() {
			$this->verify_ajax_admin_request( 'copewp_admin_action' );
			// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce checked in verify_ajax_admin_request().
			$raw_json = isset( $_POST['payload'] ) ? wp_unslash( $_POST['payload'] ) : '';
			// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$decoded = json_decode( (string) $raw_json, true );

			if ( ! is_array( $decoded ) || ! isset( $decoded['cope_login_options'] ) || ! is_array( $decoded['cope_login_options'] ) ) {
				wp_send_json_error( array( 'message' => __( 'Invalid settings JSON file.', 'cope-login' ) ), 400 );
			}

			$opts = $this->sanitize_customization_options( $decoded['cope_login_options'] );
			update_option( 'cope_login_options', $opts );

			if ( isset( $decoded[ Copewp_Login_Security::OPTION_KEY ] ) && is_array( $decoded[ Copewp_Login_Security::OPTION_KEY ] ) ) {
				update_option( Copewp_Login_Security::OPTION_KEY, $this->sanitize_security_options( $decoded[ Copewp_Login_Security::OPTION_KEY ] ) );
			}

			wp_send_json_success( array( 'message' => __( 'Settings imported and applied.', 'cope-login' ) ) );
		}

		/**
		 * AJAX handler to generate an expiring temporary access link.
		 *
		 * @return void
		 */
		public function copewp_create_temp_link() {
			$this->verify_ajax_admin_request( 'copewp_admin_action' );
			if ( ! current_user_can( 'promote_users' ) && ! current_user_can( 'create_users' ) ) {
				wp_send_json_error( array( 'message' => __( 'You are not allowed to create temporary users.', 'cope-login' ) ), 403 );
			}
			if ( class_exists( 'Copewp_Login_Magic' ) && Copewp_Login_Magic::is_temp_user( get_current_user_id() ) ) {
				wp_send_json_error( array( 'message' => __( 'Temporary access accounts cannot generate new temporary links.', 'cope-login' ) ), 403 );
			}
			if ( ! $this->magic ) {
				wp_send_json_error( array( 'message' => __( 'Temporary access module is unavailable.', 'cope-login' ) ), 500 );
			}

			// phpcs:disable WordPress.Security.NonceVerification.Missing -- Checked in verify_ajax_admin_request().
			$label    = isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '';
			$role     = isset( $_POST['role'] ) ? sanitize_key( wp_unslash( $_POST['role'] ) ) : 'editor';
			$hours    = isset( $_POST['hours'] ) ? max( 1, min( 48, absint( $_POST['hours'] ) ) ) : 24;
			$max_uses = isset( $_POST['max_uses'] ) ? max( 1, min( 3, absint( $_POST['max_uses'] ) ) ) : 1;
			// phpcs:enable WordPress.Security.NonceVerification.Missing

			$created = $this->magic->create_temp_link( $label, $role, $hours, $max_uses );
			if ( is_wp_error( $created ) ) {
				wp_send_json_error( array( 'message' => $created->get_error_message() ), 400 );
			}

			$created['expires_formatted'] = function_exists( 'wp_date' ) ? wp_date( 'Y-m-d H:i', (int) $created['expires'] ) : date_i18n( 'Y-m-d H:i', (int) $created['expires'] );
			$created['created_formatted'] = function_exists( 'wp_date' ) ? wp_date( 'Y-m-d H:i', (int) $created['created_at'] ) : date_i18n( 'Y-m-d H:i', (int) $created['created_at'] );
			wp_send_json_success( $created );
		}

		/**
		 * AJAX handler to revoke an expiring temporary access link.
		 *
		 * @return void
		 */
		public function copewp_revoke_temp_link() {
			$this->verify_ajax_admin_request( 'copewp_admin_action' );
			if ( ! $this->magic ) {
				wp_send_json_error( array( 'message' => __( 'Temporary access module is unavailable.', 'cope-login' ) ), 500 );
			}

			// phpcs:disable WordPress.Security.NonceVerification.Missing -- Checked in verify_ajax_admin_request().
			$link_id = isset( $_POST['link_id'] ) ? sanitize_key( wp_unslash( $_POST['link_id'] ) ) : '';
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			if ( '' === $link_id || ! $this->magic->revoke_temp_link( $link_id ) ) {
				wp_send_json_error( array( 'message' => __( 'Temporary access link not found.', 'cope-login' ) ), 404 );
			}

			wp_send_json_success( array( 'message' => __( 'Temporary access link revoked.', 'cope-login' ) ) );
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