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
		 * Copewp_Login_Admin constructor.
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
			add_action( 'wp_ajax_copewp_save_settings', array( $this, 'copewp_save_settings' ) );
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

			// Enqueue Google Fonts for modern typography.
			wp_enqueue_style( 'copewp-google-fonts', 'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap', array(), '1.2.1' );

			$css_path = plugin_dir_path( __DIR__ ) . 'admin/css/copewp-admin.css';
			$js_path  = plugin_dir_path( __DIR__ ) . 'admin/js/copewp-admin.js';

			wp_enqueue_style(
				'copewp-admin-css',
				plugin_dir_url( __DIR__ ) . 'admin/css/copewp-admin.css',
				array( 'wp-color-picker', 'copewp-google-fonts' ),
				file_exists( $css_path ) ? (string) filemtime( $css_path ) : '1.2.0'
			);
			wp_enqueue_script(
				'copewp-admin-js',
				plugin_dir_url( __DIR__ ) . 'admin/js/copewp-admin.js',
				array( 'jquery', 'wp-color-picker' ),
				file_exists( $js_path ) ? (string) filemtime( $js_path ) : '1.2.0',
				true
			);
			// Pass the AJAX nonce to JS
			wp_localize_script(
				'copewp-admin-js',
				'copewp_vars',
				array(
					'ajax_nonce' => wp_create_nonce( 'copewp_check_slug' ),
					'save_nonce' => wp_create_nonce( 'copewp_save_settings' ),
					'ajax_url'   => admin_url( 'admin-ajax.php' ),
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

			// Prevent duplicate menu pages if the hook fires multiple times.
			if ( ! has_action( 'toplevel_page_' . $this->settings_page ) ) {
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
			$options       = get_option( 'cope_login_options', array() );
			$home_url      = trailingslashit( home_url() );

			// Default values for options.
			$defaults = array(
				'logo_url'           => '',
				'logo_id'            => 0,
				'logo_width'         => 80,
				'logo_height'        => 80,
				'logo_center'        => true,
				'logo_link_url'      => '',
				'logo_hover_text'    => '',
				'bg_color'           => '#f1f1f1',
				'bg_use_gradient'    => false,
				'bg_color_2'         => '#f1f1f1',
				'bg_gradient_dir'    => 'to bottom',
				'bg_image_url'       => '',
				'bg_image_id'        => 0,
				'form_bg_color'      => '#ffffff',
				'form_border_color'  => '#c3c4c7',
				'form_text_color'    => '#3c434a',
				'btn_bg_color'       => '#2271b1',
				'btn_text_color'     => '#ffffff',
				'btn_hover_bg_color' => '#135e96',
				'btn_text'           => __( 'Log In', 'cope-login' ),
				'btn_font_size'      => 13,
				'btn_padding_v'      => 0,
				'btn_padding_h'      => 12,
				'btn_border_radius'  => 3,
				'btn_full_width'     => false,
				'form_width'         => 320,
				'form_opacity'       => 100,
				'form_blur'          => 0,
				'tagline'            => '',
				'footer_text'        => '',
				'font_family'        => 'system',
				'input_border_radius' => 4,
				'shadow_depth'       => 'medium',
				'enable_animation'   => false,
			);
			$options = wp_parse_args( $options, $defaults );

			// phpcs:disable WordPress.Security.NonceVerification.Recommended
			$settings_updated = isset( $_GET['settings-updated'] ) ? sanitize_text_field( wp_unslash( $_GET['settings-updated'] ) ) : '';
			$active_tab       = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : 'general';
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			?>
			<div class="wrap" id="copewp-login-settings-wrap">
				<h1>
					<span class="dashicons dashicons-shield-alt" aria-hidden="true"></span>
					<?php esc_html_e( 'Cope Login Settings', 'cope-login' ); ?>
				</h1>

				<nav class="nav-tab-wrapper">
					<a href="?page=<?php echo esc_attr( $this->settings_page ); ?>&tab=general" class="nav-tab <?php echo 'general' === $active_tab ? 'nav-tab-active' : ''; ?>">
						<?php esc_html_e( 'General Settings', 'cope-login' ); ?>
					</a>
					<a href="?page=<?php echo esc_attr( $this->settings_page ); ?>&tab=customization" class="nav-tab <?php echo 'customization' === $active_tab ? 'nav-tab-active' : ''; ?>">
						<?php esc_html_e( 'Login Page Customization', 'cope-login' ); ?>
					</a>
					<a href="?page=<?php echo esc_attr( $this->settings_page ); ?>&tab=whatsnew" class="nav-tab <?php echo 'whatsnew' === $active_tab ? 'nav-tab-active' : ''; ?>">
						<?php esc_html_e( 'What\'s New', 'cope-login' ); ?>
					</a>
				</nav>

				<form method="post" action="<?php echo esc_url( add_query_arg( 'tab', $active_tab, admin_url( 'options.php' ) ) ); ?>" autocomplete="off" class="copewp-settings-form">
					<?php settings_fields( 'copewp_page_settings_group' ); ?>
					<input type="hidden" name="active_tab" id="copewp_active_tab" value="<?php echo esc_attr( $active_tab ); ?>">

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

					<div class="copewp-tab-content <?php echo 'customization' === $active_tab ? 'active' : ''; ?>" id="tab-customization">
						<?php if ( $settings_updated && 'customization' === $active_tab ) : ?>
							<div class="notice notice-success is-dismissible" style="margin: 20px 0;">
								<p><?php esc_html_e( 'Customization settings saved successfully!', 'cope-login' ); ?></p>
							</div>
						<?php endif; ?>

						<!-- Logo Section -->
						<div class="copewp-card">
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
														<img src="<?php echo esc_url( $options['logo_url'] ); ?>" alt="">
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
						<div class="copewp-card">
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
														<img src="<?php echo esc_url( $options['bg_image_url'] ); ?>" alt="">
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
						<div class="copewp-card">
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
						<div class="copewp-card">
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
						<div class="copewp-card">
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
												<option value="Inter" <?php selected( $options['font_family'], 'Inter' ); ?>>Inter</option>
												<option value="Outfit" <?php selected( $options['font_family'], 'Outfit' ); ?>>Outfit</option>
												<option value="Roboto" <?php selected( $options['font_family'], 'Roboto' ); ?>>Roboto</option>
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
						<div class="copewp-card">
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
					</div> <!-- #tab-customization -->

					<div class="copewp-tab-content <?php echo 'whatsnew' === $active_tab ? 'active' : ''; ?>" id="tab-whatsnew">
						<div class="copewp-card copewp-card-features">
							<div class="copewp-card-header">
								<span class="dashicons dashicons-star-filled"></span>
								<h3><?php esc_html_e( "What's New in v1.2.1", 'cope-login' ); ?></h3>
							</div>
							<div class="copewp-card-body">
								<p><?php esc_html_e( 'Version 1.2.1 strengthens WordPress core compatibility through WordPress 7.2, fixes customizer and AJAX edge cases, and upgrades the custom login flow.', 'cope-login' ); ?></p>

								<ul class="copewp-features-list">
									<li>
										<span class="dashicons dashicons-lock"></span>
										<strong><?php esc_html_e( 'Full WordPress Core Login Flow:', 'cope-login' ); ?></strong>
										<?php esc_html_e( 'Custom login URLs now delegate directly to WordPress core login handling so Lost Password, Registration, Password Reset, Logout, password visibility toggles, and 2FA/security plugins work natively.', 'cope-login' ); ?>
									</li>
									<li>
										<span class="dashicons dashicons-yes-alt"></span>
										<strong><?php esc_html_e( 'WordPress 7.2 & PHP 8.5 Tested:', 'cope-login' ); ?></strong>
										<?php esc_html_e( 'Verified against WordPress 7.2 and PHP 7.2–8.5 with updated coding standards, proper style/font enqueuing, and complete option cleanup on uninstall.', 'cope-login' ); ?>
									</li>
									<li>
										<span class="dashicons dashicons-admin-links"></span>
										<strong><?php esc_html_e( 'Smarter Redirect & Slug Safety:', 'cope-login' ); ?></strong>
										<?php esc_html_e( 'Fixes the fresh-activation redirect slug bug, prevents redirect loops to wp-admin or your login URL, and surfaces slug/redirect validation errors during AJAX saves.', 'cope-login' ); ?>
									</li>
									<li>
										<span class="dashicons dashicons-art"></span>
										<strong><?php esc_html_e( 'Polished Customizer & Uploaders:', 'cope-login' ); ?></strong>
										<?php esc_html_e( 'Isolates Logo and Background Image media uploaders, updates the Active Login URL badge instantly on save, and refines compact unit inputs.', 'cope-login' ); ?>
									</li>
								</ul>

								<div class="copewp-whatsnew-prev">
									<strong><?php esc_html_e( 'Earlier in v1.2.0:', 'cope-login' ); ?></strong>
									<?php esc_html_e( 'Introduced the modern card-based settings UI, instant AJAX saving, Active Login URL badge with one-click copy, glassmorphism blur, and strictly scoped admin assets.', 'cope-login' ); ?>
								</div>

								<div class="copewp-alert notice-info">
									<div class="copewp-alert-icon"><span class="dashicons dashicons-info"></span></div>
									<div class="copewp-alert-content">
										<strong><?php esc_html_e( 'Pro Tip:', 'cope-login' ); ?></strong>
										<?php esc_html_e( 'Try the Login Page Customization tab to add glassmorphism blur, custom Google Fonts, and branded logo styling—and always bookmark your custom login URL.', 'cope-login' ); ?>
									</div>
								</div>
							</div>
						</div>
					</div> <!-- #tab-whatsnew -->

					<?php submit_button( __( 'Save Changes', 'cope-login' ), 'primary', 'submit', true, array( 'style' => 'margin-top: 24px;' ) ); ?>
				</form>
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
			$value = trim( (string) $value );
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

			// Logo
			$sanitized['logo_url']        = isset( $options['logo_url'] ) ? esc_url_raw( $options['logo_url'] ) : '';
			$sanitized['logo_id']         = isset( $options['logo_id'] ) ? absint( $options['logo_id'] ) : 0;
			$sanitized['logo_width']      = isset( $options['logo_width'] ) ? absint( $options['logo_width'] ) : 80;
			$sanitized['logo_height']     = isset( $options['logo_height'] ) ? absint( $options['logo_height'] ) : 80;
			$sanitized['logo_center']     = isset( $options['logo_center'] ) ? (bool) $options['logo_center'] : false;
			$sanitized['logo_link_url']   = isset( $options['logo_link_url'] ) ? esc_url_raw( $options['logo_link_url'] ) : '';
			$sanitized['logo_hover_text'] = isset( $options['logo_hover_text'] ) ? sanitize_text_field( $options['logo_hover_text'] ) : '';

			// Background
			$sanitized['bg_color']        = isset( $options['bg_color'] ) ? sanitize_hex_color( $options['bg_color'] ) : '';
			$sanitized['bg_use_gradient'] = isset( $options['bg_use_gradient'] ) ? (bool) $options['bg_use_gradient'] : false;
			$sanitized['bg_color_2']      = isset( $options['bg_color_2'] ) ? sanitize_hex_color( $options['bg_color_2'] ) : '';
			$sanitized['bg_gradient_dir'] = isset( $options['bg_gradient_dir'] ) ? sanitize_text_field( $options['bg_gradient_dir'] ) : 'to bottom';
			$sanitized['bg_image_url']    = isset( $options['bg_image_url'] ) ? esc_url_raw( $options['bg_image_url'] ) : '';
			$sanitized['bg_image_id']     = isset( $options['bg_image_id'] ) ? absint( $options['bg_image_id'] ) : 0;

			// Form Styling
			$sanitized['form_bg_color']     = isset( $options['form_bg_color'] ) ? sanitize_hex_color( $options['form_bg_color'] ) : '';
			$sanitized['form_border_color'] = isset( $options['form_border_color'] ) ? sanitize_hex_color( $options['form_border_color'] ) : '';
			$sanitized['form_text_color']   = isset( $options['form_text_color'] ) ? sanitize_hex_color( $options['form_text_color'] ) : '';
			
			// Form Advanced
			$sanitized['form_opacity']      = isset( $options['form_opacity'] ) ? absint( $options['form_opacity'] ) : 100;
			$sanitized['form_blur']         = isset( $options['form_blur'] ) ? absint( $options['form_blur'] ) : 0;
			$sanitized['form_width']        = isset( $options['form_width'] ) ? absint( $options['form_width'] ) : 320;
			
			// Buttons
			$sanitized['btn_text']          = isset( $options['btn_text'] ) ? sanitize_text_field( $options['btn_text'] ) : '';
			$sanitized['btn_bg_color']      = isset( $options['btn_bg_color'] ) ? sanitize_hex_color( $options['btn_bg_color'] ) : '';
			$sanitized['btn_hover_bg_color'] = isset( $options['btn_hover_bg_color'] ) ? sanitize_hex_color( $options['btn_hover_bg_color'] ) : '';
			$sanitized['btn_text_color']    = isset( $options['btn_text_color'] ) ? sanitize_hex_color( $options['btn_text_color'] ) : '';
			$sanitized['btn_font_size']     = isset( $options['btn_font_size'] ) ? absint( $options['btn_font_size'] ) : 13;
			$sanitized['btn_padding_v']     = isset( $options['btn_padding_v'] ) ? absint( $options['btn_padding_v'] ) : 0;
			$sanitized['btn_padding_h']     = isset( $options['btn_padding_h'] ) ? absint( $options['btn_padding_h'] ) : 12;
			$sanitized['btn_border_radius'] = isset( $options['btn_border_radius'] ) ? absint( $options['btn_border_radius'] ) : 3;
			$sanitized['btn_full_width']    = isset( $options['btn_full_width'] ) ? (bool) $options['btn_full_width'] : false;
			
			// Typography & Extra
			$sanitized['font_family']       = isset( $options['font_family'] ) ? sanitize_text_field( $options['font_family'] ) : 'system';
			$sanitized['input_border_radius'] = isset( $options['input_border_radius'] ) ? absint( $options['input_border_radius'] ) : 4;
			$sanitized['shadow_depth']      = isset( $options['shadow_depth'] ) ? sanitize_text_field( $options['shadow_depth'] ) : 'medium';
			$sanitized['enable_animation']  = isset( $options['enable_animation'] ) ? (bool) $options['enable_animation'] : false;
			$sanitized['tagline']           = isset( $options['tagline'] ) ? sanitize_textarea_field( $options['tagline'] ) : '';
			$sanitized['footer_text']       = isset( $options['footer_text'] ) ? sanitize_textarea_field( $options['footer_text'] ) : '';

			return $sanitized;
		}

		/**
		 * AJAX handler to save plugin settings.
		 *
		 * @return void
		 */
		public function copewp_save_settings() {
			if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'copewp_save_settings' ) ) {
				wp_send_json_error( array( 'message' => __( 'Invalid security token. Please refresh and try again.', 'cope-login' ) ), 403 );
			}

			if (
				( is_multisite() && ! is_super_admin() ) ||
				( ! is_multisite() && ! current_user_can( 'manage_options' ) )
			) {
				wp_send_json_error( array( 'message' => __( 'You are not authorized to change these settings.', 'cope-login' ) ), 403 );
			}

			$raw_slug     = isset( $_POST[ $this->slug_option ] ) ? wp_unslash( $_POST[ $this->slug_option ] ) : 'login';
			$raw_redirect = isset( $_POST[ $this->redirect_option ] ) ? wp_unslash( $_POST[ $this->redirect_option ] ) : '';
			$raw_opts     = isset( $_POST['cope_login_options'] ) ? wp_unslash( $_POST['cope_login_options'] ) : array();

			$slug = $this->sanitize_slug( $raw_slug );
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

			$opts = $this->sanitize_customization_options( $raw_opts );

			update_option( $this->redirect_option, $redirect );
			update_option( 'cope_login_options', $opts );

			wp_send_json_success(
				array(
					'message'   => __( 'Settings saved successfully!', 'cope-login' ),
					'login_url' => $this->get_login_url(),
				)
			);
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