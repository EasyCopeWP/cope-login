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

			wp_enqueue_style(
				'copewp-admin-css',
				plugin_dir_url( __DIR__ ) . 'admin/css/copewp-admin.css',
				array( 'wp-color-picker' ),
				'1.0'
			);
			wp_enqueue_script(
				'copewp-admin-js',
				plugin_dir_url( __DIR__ ) . 'admin/js/copewp-admin.js',
				array( 'jquery', 'wp-color-picker' ),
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
				</nav>

				<form method="post" action="options.php?tab=<?php echo esc_attr( $active_tab ); ?>" autocomplete="off">
					<?php settings_fields( 'copewp_page_settings_group' ); ?>
					<input type="hidden" name="active_tab" id="copewp_active_tab" value="<?php echo esc_attr( $active_tab ); ?>">

					<div class="copewp-tab-content <?php echo 'general' === $active_tab ? 'active' : ''; ?>" id="tab-general">
						<div class="notice-warning" style="margin-top: 20px;">
							<strong><?php esc_html_e( 'Important:', 'cope-login' ); ?></strong>
							<?php esc_html_e( 'Changing your login URL helps protect your site from brute-force attacks. Be sure to bookmark your new login page after saving!', 'cope-login' ); ?>
						</div>
						<?php if ( $settings_updated && 'general' === $active_tab ) : ?>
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
					</div>

					<div class="copewp-tab-content <?php echo 'customization' === $active_tab ? 'active' : ''; ?>" id="tab-customization">
						<?php if ( $settings_updated && 'customization' === $active_tab ) : ?>
							<div class="notice notice-success is-dismissible" style="margin: 20px 0;">
								<p><?php esc_html_e( 'Customization settings saved successfully!', 'cope-login' ); ?></p>
							</div>
						<?php endif; ?>

						<!-- Logo Section -->
						<h2 class="title"><?php esc_html_e( 'Logo Customization', 'cope-login' ); ?></h2>
						<table class="form-table">
							<tr>
								<th scope="row"><?php esc_html_e( 'Custom Logo', 'cope-login' ); ?></th>
								<td>
									<div class="copewp-media-upload">
										<input type="hidden" name="cope_login_options[logo_id]" id="cope_logo_id" value="<?php echo esc_attr( $options['logo_id'] ); ?>">
										<input type="hidden" name="cope_login_options[logo_url]" id="cope_logo_url" value="<?php echo esc_url( $options['logo_url'] ); ?>">
										<div id="cope_logo_preview" class="copewp-preview-box">
											<?php if ( $options['logo_url'] ) : ?>
												<img src="<?php echo esc_url( $options['logo_url'] ); ?>" style="max-width: 200px; display: block; margin-bottom: 10px;">
											<?php endif; ?>
										</div>
										<button type="button" class="button copewp-browse-media" data-target="cope_logo" data-title="<?php esc_attr_e( 'Select Logo', 'cope-login' ); ?>" data-button="<?php esc_attr_e( 'Use Logo', 'cope-login' ); ?>">
											<?php $options['logo_url'] ? esc_html_e( 'Change Logo', 'cope-login' ) : esc_html_e( 'Upload Logo', 'cope-login' ); ?>
										</button>
										<button type="button" class="button copewp-remove-media <?php echo ! $options['logo_url'] ? 'hidden' : ''; ?>" data-target="cope_logo">
											<?php esc_html_e( 'Remove', 'cope-login' ); ?>
										</button>
									</div>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Logo Width', 'cope-login' ); ?></th>
								<td>
									<input type="number" name="cope_login_options[logo_width]" value="<?php echo esc_attr( $options['logo_width'] ); ?>" class="small-text"> px
									<p class="description"><?php esc_html_e( 'Set the width of your logo.', 'cope-login' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Logo Height', 'cope-login' ); ?></th>
								<td>
									<input type="number" name="cope_login_options[logo_height]" value="<?php echo esc_attr( $options['logo_height'] ); ?>" class="small-text"> px
									<p class="description"><?php esc_html_e( 'Set the height of your logo (default is 80px).', 'cope-login' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Logo Hover Text', 'cope-login' ); ?></th>
								<td>
									<input type="text" name="cope_login_options[logo_hover_text]" value="<?php echo esc_attr( $options['logo_hover_text'] ); ?>" class="regular-text" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>">
									<p class="description"><?php esc_html_e( 'Text displayed when hovering over the logo.', 'cope-login' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Center Logo', 'cope-login' ); ?></th>
								<td>
									<input type="checkbox" name="cope_login_options[logo_center]" value="1" <?php checked( $options['logo_center'], true ); ?>>
									<?php esc_html_e( 'Center the logo horizontally.', 'cope-login' ); ?>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Logo Link URL', 'cope-login' ); ?></th>
								<td>
									<input type="url" name="cope_login_options[logo_link_url]" value="<?php echo esc_url( $options['logo_link_url'] ); ?>" class="regular-text" placeholder="https://example.com">
									<p class="description"><?php esc_html_e( 'Leave empty to link to your homepage.', 'cope-login' ); ?></p>
								</td>
							</tr>
						</table>

						<hr>

						<!-- Background Section -->
						<h2 class="title"><?php esc_html_e( 'Background Settings', 'cope-login' ); ?></h2>
						<table class="form-table">
							<tr>
								<th scope="row"><?php esc_html_e( 'Background Color', 'cope-login' ); ?></th>
								<td>
									<input type="text" name="cope_login_options[bg_color]" value="<?php echo esc_attr( $options['bg_color'] ); ?>" class="copewp-color-picker">
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Use Gradient', 'cope-login' ); ?></th>
								<td>
									<input type="checkbox" name="cope_login_options[bg_use_gradient]" value="1" <?php checked( $options['bg_use_gradient'], true ); ?>>
									<?php esc_html_e( 'Enable background gradient.', 'cope-login' ); ?>
								</td>
							</tr>
							<tr class="copewp-gradient-field" <?php echo ! $options['bg_use_gradient'] ? 'style="display:none;"' : ''; ?>>
								<th scope="row"><?php esc_html_e( 'Gradient Color 2', 'cope-login' ); ?></th>
								<td>
									<input type="text" name="cope_login_options[bg_color_2]" value="<?php echo esc_attr( $options['bg_color_2'] ); ?>" class="copewp-color-picker">
								</td>
							</tr>
							<tr class="copewp-gradient-field" <?php echo ! $options['bg_use_gradient'] ? 'style="display:none;"' : ''; ?>>
								<th scope="row"><?php esc_html_e( 'Gradient Direction', 'cope-login' ); ?></th>
								<td>
									<select name="cope_login_options[bg_gradient_dir]">
										<option value="to bottom" <?php selected( $options['bg_gradient_dir'], 'to bottom' ); ?>><?php esc_html_e( 'To Bottom', 'cope-login' ); ?></option>
										<option value="to top" <?php selected( $options['bg_gradient_dir'], 'to top' ); ?>><?php esc_html_e( 'To Top', 'cope-login' ); ?></option>
										<option value="to right" <?php selected( $options['bg_gradient_dir'], 'to right' ); ?>><?php esc_html_e( 'To Right', 'cope-login' ); ?></option>
										<option value="to bottom right" <?php selected( $options['bg_gradient_dir'], 'to bottom right' ); ?>><?php esc_html_e( 'To Bottom Right', 'cope-login' ); ?></option>
										<option value="45deg" <?php selected( $options['bg_gradient_dir'], '45deg' ); ?>><?php esc_html_e( '45 Degrees', 'cope-login' ); ?></option>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Background Image', 'cope-login' ); ?></th>
								<td>
									<div class="copewp-media-upload">
										<input type="hidden" name="cope_login_options[bg_image_id]" id="cope_bg_image_id" value="<?php echo esc_attr( $options['bg_image_id'] ); ?>">
										<input type="hidden" name="cope_login_options[bg_image_url]" id="cope_bg_image_url" value="<?php echo esc_url( $options['bg_image_url'] ); ?>">
										<div id="cope_bg_image_preview" class="copewp-preview-box">
											<?php if ( $options['bg_image_url'] ) : ?>
												<img src="<?php echo esc_url( $options['bg_image_url'] ); ?>" style="max-width: 200px; display: block; margin-bottom: 10px;">
											<?php endif; ?>
										</div>
										<button type="button" class="button copewp-browse-media" data-target="cope_bg_image" data-title="<?php esc_attr_e( 'Select Background Image', 'cope-login' ); ?>" data-button="<?php esc_attr_e( 'Use Image', 'cope-login' ); ?>">
											<?php $options['bg_image_url'] ? esc_html_e( 'Change Image', 'cope-login' ) : esc_html_e( 'Upload Image', 'cope-login' ); ?>
										</button>
										<button type="button" class="button copewp-remove-media <?php echo ! $options['bg_image_url'] ? 'hidden' : ''; ?>" data-target="cope_bg_image">
											<?php esc_html_e( 'Remove', 'cope-login' ); ?>
										</button>
									</div>
								</td>
							</tr>
						</table>

						<hr>

						<!-- Login Page Improvement Section -->
						<h2 class="title"><?php esc_html_e( 'Login Page Improvement', 'cope-login' ); ?></h2>
						<table class="form-table">
							<tr>
								<th scope="row"><?php esc_html_e( 'Form Background Color', 'cope-login' ); ?></th>
								<td>
									<input type="text" name="cope_login_options[form_bg_color]" value="<?php echo esc_attr( $options['form_bg_color'] ); ?>" class="copewp-color-picker">
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Form Opacity', 'cope-login' ); ?></th>
								<td>
									<input type="range" name="cope_login_options[form_opacity]" min="0" max="100" value="<?php echo esc_attr( $options['form_opacity'] ); ?>" oninput="this.nextElementSibling.value = this.value + '%'">
									<output><?php echo esc_attr( $options['form_opacity'] ); ?>%</output>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Glassmorphism Blur', 'cope-login' ); ?></th>
								<td>
									<input type="range" name="cope_login_options[form_blur]" min="0" max="20" value="<?php echo esc_attr( $options['form_blur'] ); ?>" oninput="this.nextElementSibling.value = this.value + 'px'">
									<output><?php echo esc_attr( $options['form_blur'] ); ?>px</output>
									<p class="description"><?php esc_html_e( 'Adds a "frosted glass" effect (backdrop-blur).', 'cope-login' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Form Border Color', 'cope-login' ); ?></th>
								<td>
									<input type="text" name="cope_login_options[form_border_color]" value="<?php echo esc_attr( $options['form_border_color'] ); ?>" class="copewp-color-picker">
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Form Text Color', 'cope-login' ); ?></th>
								<td>
									<input type="text" name="cope_login_options[form_text_color]" value="<?php echo esc_attr( $options['form_text_color'] ); ?>" class="copewp-color-picker">
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Form Width', 'cope-login' ); ?></th>
								<td>
									<input type="range" name="cope_login_options[form_width]" min="250" max="600" step="10" value="<?php echo esc_attr( $options['form_width'] ); ?>" oninput="this.nextElementSibling.value = this.value">
									<output><?php echo esc_attr( $options['form_width'] ); ?></output> px
								</td>
							</tr>
						</table>

						<hr>

						<!-- Login Button Section -->
						<h2 class="title"><?php esc_html_e( 'Login Button', 'cope-login' ); ?></h2>
						<table class="form-table">
							<tr>
								<th scope="row"><?php esc_html_e( 'Button Text', 'cope-login' ); ?></th>
								<td>
									<input type="text" name="cope_login_options[btn_text]" value="<?php echo esc_attr( $options['btn_text'] ); ?>" class="regular-text">
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Button Background Color', 'cope-login' ); ?></th>
								<td>
									<input type="text" name="cope_login_options[btn_bg_color]" value="<?php echo esc_attr( $options['btn_bg_color'] ); ?>" class="copewp-color-picker">
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Button Hover Background Color', 'cope-login' ); ?></th>
								<td>
									<input type="text" name="cope_login_options[btn_hover_bg_color]" value="<?php echo esc_attr( $options['btn_hover_bg_color'] ); ?>" class="copewp-color-picker">
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Button Text Color', 'cope-login' ); ?></th>
								<td>
									<input type="text" name="cope_login_options[btn_text_color]" value="<?php echo esc_attr( $options['btn_text_color'] ); ?>" class="copewp-color-picker">
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Button Font Size', 'cope-login' ); ?></th>
								<td>
									<input type="number" name="cope_login_options[btn_font_size]" value="<?php echo esc_attr( $options['btn_font_size'] ); ?>" class="small-text"> px
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Button Padding', 'cope-login' ); ?></th>
								<td>
									<input type="number" name="cope_login_options[btn_padding_v]" value="<?php echo esc_attr( $options['btn_padding_v'] ); ?>" class="small-text" title="Vertical Padding"> x
									<input type="number" name="cope_login_options[btn_padding_h]" value="<?php echo esc_attr( $options['btn_padding_h'] ); ?>" class="small-text" title="Horizontal Padding"> px
									<p class="description"><?php esc_html_e( 'Vertical x Horizontal padding.', 'cope-login' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Button Border Radius', 'cope-login' ); ?></th>
								<td>
									<input type="number" name="cope_login_options[btn_border_radius]" value="<?php echo esc_attr( $options['btn_border_radius'] ); ?>" class="small-text"> px
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Full Width Button', 'cope-login' ); ?></th>
								<td>
									<input type="checkbox" name="cope_login_options[btn_full_width]" value="1" <?php checked( $options['btn_full_width'], true ); ?>>
									<?php esc_html_e( 'Make the login button full width.', 'cope-login' ); ?>
								</td>
							</tr>
						</table>
						<hr>

						<!-- Typography & Inputs Section -->
						<h2 class="title"><?php esc_html_e( 'Typography & Inputs', 'cope-login' ); ?></h2>
						<table class="form-table">
							<tr>
								<th scope="row"><?php esc_html_e( 'Font Family', 'cope-login' ); ?></th>
								<td>
									<select name="cope_login_options[font_family]">
										<option value="system" <?php selected( $options['font_family'], 'system' ); ?>><?php esc_html_e( 'System Default', 'cope-login' ); ?></option>
										<option value="Inter" <?php selected( $options['font_family'], 'Inter' ); ?>>Inter</option>
										<option value="Outfit" <?php selected( $options['font_family'], 'Outfit' ); ?>>Outfit</option>
										<option value="Roboto" <?php selected( $options['font_family'], 'Roboto' ); ?>>Roboto</option>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Input Border Radius', 'cope-login' ); ?></th>
								<td>
									<input type="number" name="cope_login_options[input_border_radius]" value="<?php echo esc_attr( $options['input_border_radius'] ); ?>" class="small-text"> px
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Login Form Shadow', 'cope-login' ); ?></th>
								<td>
									<select name="cope_login_options[shadow_depth]">
										<option value="none" <?php selected( $options['shadow_depth'], 'none' ); ?>><?php esc_html_e( 'None', 'cope-login' ); ?></option>
										<option value="soft" <?php selected( $options['shadow_depth'], 'soft' ); ?>><?php esc_html_e( 'Soft (Subtle)', 'cope-login' ); ?></option>
										<option value="medium" <?php selected( $options['shadow_depth'], 'medium' ); ?>><?php esc_html_e( 'Medium', 'cope-login' ); ?></option>
										<option value="deep" <?php selected( $options['shadow_depth'], 'deep' ); ?>><?php esc_html_e( 'Deep (Premium)', 'cope-login' ); ?></option>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Entrance Animation', 'cope-login' ); ?></th>
								<td>
									<input type="checkbox" name="cope_login_options[enable_animation]" value="1" <?php checked( $options['enable_animation'], true ); ?>>
									<?php esc_html_e( 'Enable subtle slide-up animation.', 'cope-login' ); ?>
								</td>
							</tr>
						</table>

						<hr>

						<!-- Custom Text Section -->
						<h2 class="title"><?php esc_html_e( 'Custom Text', 'cope-login' ); ?></h2>
						<table class="form-table">
							<tr>
								<th scope="row"><?php esc_html_e( 'Tagline / Welcome Message', 'cope-login' ); ?></th>
								<td>
									<textarea name="cope_login_options[tagline]" rows="3" class="large-text"><?php echo esc_textarea( $options['tagline'] ); ?></textarea>
									<p class="description"><?php esc_html_e( 'Displayed above the login form.', 'cope-login' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Footer Text', 'cope-login' ); ?></th>
								<td>
									<textarea name="cope_login_options[footer_text]" rows="3" class="large-text"><?php echo esc_textarea( $options['footer_text'] ); ?></textarea>
									<p class="description"><?php esc_html_e( 'Displayed at the bottom of the page.', 'cope-login' ); ?></p>
								</td>
							</tr>
						</table>
					</div>

					<?php submit_button( __( 'Save Changes', 'cope-login' ), 'primary', 'submit', true, array( 'style' => 'margin-top: 24px;' ) ); ?>
				</form>
			</div>
			<style>
				.copewp-tab-content { display: none; }
				.copewp-tab-content.active { display: block; }
				.copewp-preview-box img { max-width: 100%; height: auto; border: 1px solid #ccd0d4; padding: 5px; background: #fff; margin-bottom: 10px; }
				.copewp-media-upload .hidden { display: none; }
			</style>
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
			$sanitized['btn_bg_color']       = isset( $options['btn_bg_color'] ) ? sanitize_hex_color( $options['btn_bg_color'] ) : '';
			$sanitized['btn_text_color']     = isset( $options['btn_text_color'] ) ? sanitize_hex_color( $options['btn_text_color'] ) : '';
			$sanitized['btn_hover_bg_color'] = isset( $options['btn_hover_bg_color'] ) ? sanitize_hex_color( $options['btn_hover_bg_color'] ) : '';
			$sanitized['btn_text']           = isset( $options['btn_text'] ) ? sanitize_text_field( $options['btn_text'] ) : '';
			$sanitized['btn_font_size']      = isset( $options['btn_font_size'] ) ? absint( $options['btn_font_size'] ) : 14;
			$sanitized['btn_padding_v']      = isset( $options['btn_padding_v'] ) ? absint( $options['btn_padding_v'] ) : 12;
			$sanitized['btn_padding_h']      = isset( $options['btn_padding_h'] ) ? absint( $options['btn_padding_h'] ) : 24;
			$sanitized['btn_border_radius']  = isset( $options['btn_border_radius'] ) ? absint( $options['btn_border_radius'] ) : 4;
			$sanitized['btn_full_width']     = isset( $options['btn_full_width'] ) ? (bool) $options['btn_full_width'] : false;
			$sanitized['form_width']         = isset( $options['form_width'] ) ? absint( $options['form_width'] ) : 320;
			$sanitized['form_opacity']       = isset( $options['form_opacity'] ) ? absint( $options['form_opacity'] ) : 100;
			$sanitized['form_blur']          = isset( $options['form_blur'] ) ? absint( $options['form_blur'] ) : 0;
			$sanitized['font_family']        = isset( $options['font_family'] ) ? sanitize_text_field( $options['font_family'] ) : 'system';
			$sanitized['input_border_radius']= isset( $options['input_border_radius'] ) ? absint( $options['input_border_radius'] ) : 4;
			$sanitized['shadow_depth']       = isset( $options['shadow_depth'] ) ? sanitize_text_field( $options['shadow_depth'] ) : 'medium';
			$sanitized['enable_animation']   = isset( $options['enable_animation'] ) ? (bool) $options['enable_animation'] : false;

			// Custom Text
			$sanitized['tagline']     = isset( $options['tagline'] ) ? sanitize_textarea_field( $options['tagline'] ) : '';
			$sanitized['footer_text'] = isset( $options['footer_text'] ) ? sanitize_textarea_field( $options['footer_text'] ) : '';

			return $sanitized;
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