<?php
/**
 * Admin Page for Cope Login Plugin
 * Handles settings UI and registration.
 *
 * @package Cope_Login
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Cope_Login_Admin' ) ) {

	class Cope_Login_Admin {

		private $slug_option = 'copewp_page_slug';
		private $redirect_option = 'copewp_page_redirect';
		private $settings_page = 'copewp_page_settings';

		public function __construct() {
			add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
			add_action( 'admin_init', array( $this, 'register_settings' ) );
			add_filter( 'plugin_action_links_' . plugin_basename( dirname( __DIR__ ) . '/cope-login.php' ), array( $this, 'settings_link' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		}

		/**
		 * Enqueue admin CSS and JS for settings page.
		 *
		 * @param string $hook The current admin page.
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
				array(),
				'1.0',
				true
			);
		}

		public function add_settings_page() {
			add_menu_page(
				__( 'Cope Login Settings', 'cope-login' ),
				__( 'Cope Login', 'cope-login' ),
				'manage_options',
				$this->settings_page,
				array( $this, 'render_settings_page' ),
				'dashicons-shield-alt',
				60
			);
		}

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

		public function render_settings_page() {
			$login_url = $this->get_login_url();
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
				<?php if ( isset( $_GET['settings-updated'] ) && $_GET['settings-updated'] ) : ?>
					<div class="copewp-login-url-box">
						<?php
						printf(
							esc_html__( 'Login URL updated! Your new login page is: %s', 'cope-login' ),
							'<strong><a href="' . esc_url( $login_url ) . '">' . esc_html( $login_url ) . '</a></strong>'
						);
						?>
						<br />
						<span class="copewp-warning">
							<?php esc_html_e( 'Don’t forget to bookmark your new login page — you’ll need it to access your site.', 'cope-login' ); ?>
						</span>
					</div>
				<?php endif; ?>
				<div class="copewp-fields">
					<form method="post" action="options.php">
						<?php
						settings_fields( 'copewp_page_settings_group' );
						do_settings_sections( $this->settings_page );
						submit_button( __( 'Save Changes', 'cope-login' ), 'primary', '', true, array( 'style' => 'margin-top: 24px;' ) );
						?>
					</form>
				</div>
			</div>
			<?php
		}

		public function section_description() {
			echo '<p>' . esc_html__( 'Customize your login page and where users are redirected if they try to access the default login page.', 'cope-login' ) . '</p>';
		}

		public function slug_field() {
			$value    = get_option( $this->slug_option, 'login' );
			$home_url = trailingslashit( home_url() );
			?>
			<table class="form-table">
				<tr>
					<th scope="row"><label for="<?php echo esc_attr( $this->slug_option ); ?>"><?php esc_html_e( 'Login URL', 'cope-login' ); ?></label></th>
					<td>
						<div style="display:flex;align-items:center;gap:10px;">
							<code><?php echo esc_html( $home_url ); ?></code>
							<input
								type="text"
								id="<?php echo esc_attr( $this->slug_option ); ?>"
								name="<?php echo esc_attr( $this->slug_option ); ?>"
								value="<?php echo esc_attr( $value ); ?>"
								class="regular-text"
								maxlength="64"
								placeholder="<?php esc_attr_e( 'your-login', 'cope-login' ); ?>"
								title="<?php esc_attr_e( 'This will be your new login URL slug. Example: your-login', 'cope-login' ); ?>"
								autocomplete="off"
							/>
							<code>/</code>
						</div>
						<p class="description">
							<?php esc_html_e( 'This will be your new login URL slug. Example: https://yoursite.com/your-login/', 'cope-login' ); ?>
						</p>
					</td>
				</tr>
			</table>
			<?php
		}

		public function redirect_field() {
			$value    = get_option( $this->redirect_option, '' );
			$home_url = trailingslashit( home_url() );
			?>
			<table class="form-table">
				<tr>
					<th scope="row"><label for="<?php echo esc_attr( $this->redirect_option ); ?>"><?php esc_html_e( 'Redirect URL', 'cope-login' ); ?></label></th>
					<td>
						<div style="display:flex;align-items:center;gap:10px;">
							<code><?php echo esc_html( $home_url ); ?></code>
							<input
								type="text"
								id="<?php echo esc_attr( $this->redirect_option ); ?>"
								name="<?php echo esc_attr( $this->redirect_option ); ?>"
								value="<?php echo esc_attr( $value ); ?>"
								class="regular-text"
								maxlength="64"
								placeholder="<?php esc_attr_e( 'redirect-url', 'cope-login' ); ?>"
								title="<?php esc_attr_e( 'Leave this empty to redirect to homepage.', 'cope-login' ); ?>"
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
		}

		public function sanitize_slug( $value ) {
			$value = sanitize_title_with_dashes( $value );
			if ( in_array( $value, array( 'wp-login', 'wp-admin', 'admin', '' ), true ) ) {
				add_settings_error( $this->slug_option, 'invalid_slug', __( 'This slug is not allowed.', 'cope-login' ) );
				return get_option( $this->slug_option, 'login' );
			}
			return $value;
		}

		public function sanitize_redirect( $value ) {
			$value = sanitize_title_with_dashes( $value );
			return $value;
		}

		private function get_login_url() {
			$slug = get_option( $this->slug_option, 'login' );
			if ( get_option( 'permalink_structure' ) ) {
				return trailingslashit( home_url( '/' . $slug ) );
			}
			return home_url( '/?' . $slug );
		}
	}
}