<?php
/**
 * Plugin Name: Cope Login
 * Description: Change wp-admin login to whatever you want. example: http://www.example.com/my-login. Go under Settings and then click on "Permalinks" and change your URL under "Change wp-admin login".
 * Version: 1.0
 * Author: copewp
 * Author URI: http://copewp.com/
 * Text Domain: cope-login
 *
 * @package Cope_Login
 */

defined( 'ABSPATH' ) or die();

if ( ! class_exists( 'Cope_WP_Admin_Login' ) ) {

	/**
	 * Main class for the Cope Login plugin to change the wp-login.php URL.
	 */
	class Cope_WP_Admin_Login {
		/**
		 * Flag to indicate if wp-login.php is being accessed.
		 *
		 * @var bool
		 */
		private $wp_login_php;

		/**
		 * Returns the plugin basename.
		 *
		 * @return string Plugin basename.
		 */
		private function basename() {
			return plugin_basename( __FILE__ );
		}

		/**
		 * Returns the plugin directory path with trailing slash.
		 *
		 * @return string Plugin directory path.
		 */
		private function path() {
			return trailingslashit( dirname( __FILE__ ) );
		}

		/**
		 * Checks if permalinks use a trailing slash.
		 *
		 * @return bool True if permalinks end with a slash, false otherwise.
		 */
		private function use_trailing_slashes() {
			return '/' === substr( get_option( 'permalink_structure' ), -1, 1 );
		}

		/**
		 * Adds or removes trailing slash based on permalink structure.
		 *
		 * @param string $string The string to process.
		 * @return string The processed string with or without trailing slash.
		 */
		private function user_trailingslashit( $string ) {
			return $this->use_trailing_slashes() ? trailingslashit( $string ) : untrailingslashit( $string );
		}

		/**
		 * Loads the WordPress template for the custom login page.
		 */
		private function wp_template_loader() {
			global $pagenow;

			$pagenow = 'index.php';

			if ( ! defined( 'WP_USE_THEMES' ) ) {
				define( 'WP_USE_THEMES', true );
			}

			wp();

			if ( $_SERVER['REQUEST_URI'] === $this->user_trailingslashit( str_repeat( '-/', 10 ) ) ) {
				$_SERVER['REQUEST_URI'] = $this->user_trailingslashit( '/wp-login-php/' );
			}

			require_once ABSPATH . WPINC . '/template-loader.php';
			die;
		}

		/**
		 * Retrieves the custom login slug.
		 *
		 * @return string The custom login slug or 'login' if not set.
		 */
		private function new_login_slug() {
			if (
				( $slug = get_option( 'rwl_page' ) ) ||
				( is_multisite() && is_plugin_active_for_network( $this->basename() ) && ( $slug = get_site_option( 'rwl_page', 'login' ) ) ) ||
				( $slug = 'login' )
			) {
				return $slug;
			}
		}

		/**
		 * Generates the custom login URL.
		 *
		 * @param string|null $scheme The URL scheme (e.g., 'http' or 'https').
		 * @return string The custom login URL.
		 */
		public function new_login_url( $scheme = null ) {
			if ( get_option( 'permalink_structure' ) ) {
				return $this->user_trailingslashit( home_url( '/', $scheme ) . $this->new_login_slug() );
			}
			return home_url( '/', $scheme ) . '?' . $this->new_login_slug();
		}

		/**
		 * Constructor to initialize hooks and filters.
		 */
		public function __construct() {
			global $wp_version;

			if ( version_compare( $wp_version, '4.0-RC1-src', '<' ) ) {
				add_action( 'admin_notices', array( $this, 'admin_notices_incompatible' ) );
				add_action( 'network_admin_notices', array( $this, 'admin_notices_incompatible' ) );
				return;
			}

			register_activation_hook( $this->basename(), array( $this, 'activate' ) );
			register_uninstall_hook( $this->basename(), array( 'Cope_WP_Admin_Login', 'uninstall' ) );

			add_action( 'admin_init', array( $this, 'admin_init' ) );
			add_action( 'admin_notices', array( $this, 'admin_notices' ) );
			add_action( 'network_admin_notices', array( $this, 'admin_notices' ) );

			if ( is_multisite() && ! function_exists( 'is_plugin_active_for_network' ) ) {
				require_once ABSPATH . '/wp-admin/includes/plugin.php';
			}

			add_filter( 'plugin_action_links_' . $this->basename(), array( $this, 'plugin_action_links' ) );

			if ( is_multisite() && is_plugin_active_for_network( $this->basename() ) ) {
				add_filter( 'network_admin_plugin_action_links_' . $this->basename(), array( $this, 'plugin_action_links' ) );
				add_action( 'wpmu_options', array( $this, 'wpmu_options' ) );
				add_action( 'update_wpmu_options', array( $this, 'update_wpmu_options' ) );
			}

			add_action( 'plugins_loaded', array( $this, 'plugins_loaded' ), 1 );
			add_action( 'wp_loaded', array( $this, 'wp_loaded' ) );

			add_filter( 'site_url', array( $this, 'site_url' ), 10, 4 );
			add_filter( 'network_site_url', array( $this, 'network_site_url' ), 10, 3 );
			add_filter( 'wp_redirect', array( $this, 'wp_redirect' ), 10, 2 );

			remove_action( 'template_redirect', 'wp_redirect_admin_locations', 1000 );
		}

		/**
		 * Displays an admin notice for incompatible WordPress versions.
		 */
		public function admin_notices_incompatible() {
			?>
			<div class="error">
				<p>
					<?php
					/* translators: %s: Plugin name */
					printf(
						esc_html__( 'Please upgrade to the latest version of WordPress to activate %s.', 'cope-login' ),
						'<strong>' . esc_html__( 'Change wp-admin login', 'cope-login' ) . '</strong>'
					);
					?>
				</p>
			</div>
			<?php
		}

		/**
		 * Handles plugin activation tasks.
		 */
		public function activate() {
			add_option( 'rwl_redirect', '1' );
			delete_option( 'rwl_admin' );
		}

		/**
		 * Handles plugin uninstallation tasks.
		 */
		public static function uninstall() {
			global $wpdb;

			if ( is_multisite() ) {
				$blogs = $wpdb->get_col( "SELECT blog_id FROM {$wpdb->blogs}" );

				if ( $blogs ) {
					foreach ( $blogs as $blog ) {
						switch_to_blog( $blog );
						delete_option( 'rwl_page' );
					}
					restore_current_blog();
				}

				delete_site_option( 'rwl_page' );
			} else {
				delete_option( 'rwl_page' );
			}
		}

		/**
		 * Outputs multisite network settings form.
		 */
		public function wpmu_options() {
			?>
			<h3><?php esc_html_e( 'Change wp-admin login', 'cope-login' ); ?></h3>
			<p><?php esc_html_e( 'This option allows you to set a networkwide default, which can be overridden by individual sites. Simply go to to the site’s permalink settings to change the url.', 'cope-login' ); ?></p>
			<table class="form-table">
				<tr valign="top">
					<th scope="row"><?php esc_html_e( 'Networkwide default', 'cope-login' ); ?></th>
					<td>
						<input id="rwl-page-input" type="text" name="rwl_page" value="<?php echo esc_attr( get_site_option( 'rwl_page', 'login' ) ); ?>">
					</td>
				</tr>
			</table>
			<?php
		}

		/**
		 * Updates multisite network settings.
		 */
		public function update_wpmu_options() {
			if (
				( $rwl_page = sanitize_title_with_dashes( wp_unslash( $_POST['rwl_page'] ) ) ) &&
				false === strpos( $rwl_page, 'wp-login' ) &&
				! in_array( $rwl_page, $this->forbidden_slugs(), true )
			) {
				update_site_option( 'rwl_page', $rwl_page );
			}
		}

		/**
		 * Initializes admin settings and handles form submissions.
		 */
		public function admin_init() {
			global $pagenow;

			add_settings_section(
				'cope_login_section',
				esc_html__( 'Change wp-admin login', 'cope-login' ),
				array( $this, 'rwl_section_desc' ),
				'permalink'
			);

			add_settings_field(
				'rwl_page',
				'<label for="rwl-page-input">' . esc_html__( 'Login URL', 'cope-login' ) . '</label>',
				array( $this, 'rwl_page_input' ),
				'permalink',
				'cope_login_section'
			);

			add_settings_field(
				'rwl_redirect_field',
				'<label for="rwl_redirect_field">' . esc_html__( 'Redirect URL', 'cope-login' ) . '</label>',
				array( $this, 'rwl_redirect_func' ),
				'permalink',
				'cope_login_section'
			);

			register_setting( 'permalink', 'rwl_page' );
			register_setting( 'permalink', 'rwl_redirect_field' );

			if ( current_user_can( 'manage_options' ) && isset( $_POST['_wpnonce'] ) && wp_verify_nonce( $_POST['_wpnonce'], 'update-permalink' ) ) {
				if ( isset( $_POST['permalink_structure'] ) && isset( $_POST['rwl_redirect_field'] ) ) {
					$short_domain = sanitize_title_with_dashes( wp_unslash( $_POST['rwl_redirect_field'] ) );
					update_option( 'rwl_redirect_field', $short_domain );
				}

				if ( isset( $_POST['permalink_structure'] ) && isset( $_POST['rwl_page'] ) ) {
					$rwl_page = sanitize_title_with_dashes( wp_unslash( $_POST['rwl_page'] ) );
					if (
						$rwl_page &&
						false === strpos( $rwl_page, 'wp-login' ) &&
						! in_array( $rwl_page, $this->forbidden_slugs(), true )
					) {
						if ( is_multisite() && $rwl_page === get_site_option( 'rwl_page', 'login' ) ) {
							delete_option( 'rwl_page' );
						} else {
							update_option( 'rwl_page', $rwl_page );
						}
					}
				}
			}

			if ( get_option( 'rwl_redirect' ) ) {
				delete_option( 'rwl_redirect' );

				if ( is_multisite() && is_super_admin() && is_plugin_active_for_network( $this->basename() ) ) {
					$redirect = network_admin_url( 'settings.php#rwl-page-input' );
				} else {
					$redirect = admin_url( 'options-permalink.php#rwl-page-input' );
				}

				wp_safe_redirect( esc_url_raw( $redirect ) );
				die;
			}
		}

		/**
		 * Outputs the settings section description.
		 */
		public function rwl_section_desc() {
			if ( is_multisite() && is_super_admin() && is_plugin_active_for_network( $this->basename() ) ) {
				?>
				<p>
					<?php
					/* translators: %s: Network settings link */
					printf(
						esc_html__( 'To set a networkwide default, go to %s.', 'cope-login' ),
						'<a href="' . esc_url( network_admin_url( 'settings.php#rwl-page-input' ) ) . '">' . esc_html__( 'Network Settings', 'cope-login' ) . '</a>'
					);
					?>
				</p>
				<?php
			}
		}

		/**
		 * Outputs the input field for the custom login slug.
		 */
		public function rwl_page_input() {
			if ( get_option( 'permalink_structure' ) ) {
				?>
				<code><?php echo esc_html( trailingslashit( home_url() ) ); ?></code>
				<input id="rwl-page-input" type="text" name="rwl_page" value="<?php echo esc_attr( $this->new_login_slug() ); ?>">
				<?php if ( $this->use_trailing_slashes() ) : ?>
					<code>/</code>
				<?php endif; ?>
				<?php
			} else {
				?>
				<code><?php echo esc_html( trailingslashit( home_url() ) ); ?>?</code>
				<input id="rwl-page-input" type="text" name="rwl_page" value="<?php echo esc_attr( $this->new_login_slug() ); ?>">
				<?php
			}
		}

		/**
		 * Outputs the input field for the redirect URL.
		 */
		public function rwl_redirect_func() {
			$value = get_option( 'rwl_redirect_field' );
			?>
			<code><?php echo esc_html( trailingslashit( home_url() ) ); ?></code>
			<input type="text" value="<?php echo esc_attr( $value ); ?>" name="rwl_redirect_field" id="rwl_redirect_field" class="regular-text">
			<code>/</code>
			<p class="description">
				<strong><?php esc_html_e( 'If you leave the above field empty the plugin will add a redirect to the website homepage.', 'cope-login' ); ?></strong>
			</p>
			<?php
		}

		/**
		 * Displays admin notices for settings updates.
		 */
		public function admin_notices() {
			global $pagenow;

			if ( ! is_network_admin() && 'options-permalink.php' === $pagenow && isset( $_GET['settings-updated'] ) ) {
				?>
				<div class="updated">
					<p>
						<?php
						/* translators: %s: Login URL */
						printf(
							esc_html__( 'Your login page is now here: %s. Bookmark this page!', 'cope-login' ),
							'<strong><a href="' . esc_url( $this->new_login_url() ) . '">' . esc_url( $this->new_login_url() ) . '</a></strong>'
						);
						?>
					</p>
				</div>
				<?php
			}
		}

		/**
		 * Adds settings link to plugin action links.
		 *
		 * @param array $links Existing action links.
		 * @return array Modified action links.
		 */
		public function plugin_action_links( $links ) {
			if ( is_network_admin() && is_plugin_active_for_network( $this->basename() ) ) {
				array_unshift(
					$links,
					'<a href="' . esc_url( network_admin_url( 'settings.php#rwl-page-input' ) ) . '">' . esc_html__( 'Settings', 'cope-login' ) . '</a>'
				);
			} elseif ( ! is_network_admin() ) {
				array_unshift(
					$links,
					'<a href="' . esc_url( admin_url( 'options-permalink.php#rwl-page-input' ) ) . '">' . esc_html__( 'Settings', 'cope-login' ) . '</a>'
				);
			}

			return $links;
		}

		/**
		 * Handles logic during the plugins_loaded action.
		 */
		public function plugins_loaded() {
			global $pagenow;

			if (
				! is_multisite() &&
				( false !== strpos( rawurldecode( $_SERVER['REQUEST_URI'] ), 'wp-signup' ) ||
				  false !== strpos( rawurldecode( $_SERVER['REQUEST_URI'] ), 'wp-activate' ) )
			) {
				wp_die( esc_html__( 'This feature is not enabled.', 'cope-login' ) );
			}

			$request = parse_url( rawurldecode( $_SERVER['REQUEST_URI'] ) );

			if (
				( false !== strpos( rawurldecode( $_SERVER['REQUEST_URI'] ), 'wp-login.php' ) ||
				  ( isset( $request['path'] ) && untrailingslashit( $request['path'] ) === site_url( 'wp-login', 'relative' ) ) ) &&
				! is_admin()
			) {
				$this->wp_login_php = true;
				$_SERVER['REQUEST_URI'] = $this->user_trailingslashit( '/' . str_repeat( '-/', 10 ) );
				$pagenow = 'index.php';
			} elseif (
				( isset( $request['path'] ) && untrailingslashit( $request['path'] ) === home_url( $this->new_login_slug(), 'relative' ) ) ||
				( ! get_option( 'permalink_structure' ) && isset( $_GET[ $this->new_login_slug() ] ) && empty( $_GET[ $this->new_login_slug() ] ) )
			) {
				$pagenow = 'wp-login.php';
			} elseif (
				( false !== strpos( rawurldecode( $_SERVER['REQUEST_URI'] ), 'wp-register.php' ) ||
				  ( isset( $request['path'] ) && untrailingslashit( $request['path'] ) === site_url( 'wp-register', 'relative' ) ) ) &&
				! is_admin()
			) {
				$this->wp_login_php = true;
				$_SERVER['REQUEST_URI'] = $this->user_trailingslashit( '/' . str_repeat( '-/', 10 ) );
				$pagenow = 'index.php';
			}
		}

		/**
		 * Handles logic during the wp_loaded action.
		 */
		public function wp_loaded() {
			global $pagenow;

			if ( is_admin() && ! is_user_logged_in() && ! defined( 'DOING_AJAX' ) ) {
				if ( 'false' === get_option( 'rwl_redirect_field' ) ) {
					wp_safe_redirect( '/' );
				} else {
					wp_safe_redirect( '/' . get_option( 'rwl_redirect_field' ) );
				}
				die;
			}

			$request = parse_url( rawurldecode( $_SERVER['REQUEST_URI'] ) );

			if (
				'wp-login.php' === $pagenow &&
				$request['path'] !== $this->user_trailingslashit( $request['path'] ) &&
				get_option( 'permalink_structure' )
			) {
				wp_safe_redirect( $this->user_trailingslashit( $this->new_login_url() ) . ( ! empty( $_SERVER['QUERY_STRING'] ) ? '?' . $_SERVER['QUERY_STRING'] : '' ) );
				die;
			} elseif ( $this->wp_login_php ) {
				if (
					( $referer = wp_get_referer() ) &&
					false !== strpos( $referer, 'wp-activate.php' ) &&
					( $referer = parse_url( $referer ) ) &&
					! empty( $referer['query'] )
				) {
					parse_str( $referer['query'], $referer );

					if (
						! empty( $referer['key'] ) &&
						( $result = wpmu_activate_signup( $referer['key'] ) ) &&
						is_wp_error( $result ) &&
						( 'already_active' === $result->get_error_code() || 'blog_taken' === $result->get_error_code() )
					) {
						wp_safe_redirect( $this->new_login_url() . ( ! empty( $_SERVER['QUERY_STRING'] ) ? '?' . $_SERVER['QUERY_STRING'] : '' ) );
						die;
					}
				}

				$this->wp_template_loader();
			} elseif ( 'wp-login.php' === $pagenow ) {
				global $error, $interim_login, $action, $user_login;
				require_once ABSPATH . 'wp-login.php';
				die;
			}
		}

		/**
		 * Filters site_url to replace wp-login.php with custom login URL.
		 *
		 * @param string $url    The complete site URL.
		 * @param string $path   Relative path.
		 * @param string $scheme The URL scheme.
		 * @param int    $blog_id Blog ID.
		 * @return string Filtered URL.
		 */
		public function site_url( $url, $path, $scheme, $blog_id ) {
			return $this->filter_wp_login_php( $url, $scheme );
		}

		/**
		 * Filters network_site_url to replace wp-login.php with custom login URL.
		 *
		 * @param string $url    The complete network site URL.
		 * @param string $path   Relative path.
		 * @param string $scheme The URL scheme.
		 * @return string Filtered URL.
		 */
		public function network_site_url( $url, $path, $scheme ) {
			return $this->filter_wp_login_php( $url, $scheme );
		}

		/**
		 * Filters wp_redirect to replace wp-login.php with custom login URL.
		 *
		 * @param string $location The redirect location.
		 * @param int    $status   The status code.
		 * @return string Filtered location.
		 */
		public function wp_redirect( $location, $status ) {
			return $this->filter_wp_login_php( $location );
		}

		/**
		 * Filters URLs to replace wp-login.php with the custom login URL.
		 *
		 * @param string      $url    The original URL.
		 * @param string|null $scheme The URL scheme.
		 * @return string Filtered URL.
		 */
		public function filter_wp_login_php( $url, $scheme = null ) {
			$current_url = isset( $_SERVER['PHP_SELF'] ) ? sanitize_text_field( wp_unslash( $_SERVER['PHP_SELF'] ) ) : '';
			if ( is_int( strpos( $url, 'wp-login.php' ) ) || is_int( strpos( $url, 'wp-login' ) ) ) {
				if ( is_ssl() ) {
					$scheme = 'https';
				}
				$args = explode( '?', $url );
				if ( isset( $args[1] ) ) {
					wp_parse_str( $args[1], $args );
					$args = $this->sanitize_nested_args( $args );
					$url = add_query_arg( $args, $this->new_login_url( $scheme ) );
				} else {
					$url = $this->new_login_url( $scheme );
				}
			}

			if ( ! is_int( strpos( $current_url, 'wp-admin' ) ) ) {
				return $url;
			}

			if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
				return $url;
			}

			if ( ! function_exists( 'is_user_logged_in' ) ) {
				return $url;
			}

			if ( ! is_user_logged_in() ) {
				$redirect_url = get_option( 'rwl_redirect_field' );
				if ( is_null( $redirect_url ) ) {
					$redirect_url = '';
				}
				return '/' . $redirect_url;
			}

			return $url;
		}

		/**
		 * Sanitizes nested query arguments.
		 *
		 * @param array $args Query arguments to sanitize.
		 * @return array Sanitized arguments.
		 */
		private function sanitize_nested_args( $args ) {
			foreach ( $args as $key => $value ) {
				if ( is_array( $value ) ) {
					$args[ $key ] = $this->sanitize_nested_args( $value );
				} else {
					$args[ $key ] = rawurlencode( $value );
				}
			}
			return $args;
		}

		/**
		 * Returns an array of forbidden slugs to prevent conflicts.
		 *
		 * @return array Forbidden slugs.
		 */
		public function forbidden_slugs() {
			$wp = new WP();
			return array_merge( $wp->public_query_vars, $wp->private_query_vars );
		}
	}

	new Cope_WP_Admin_Login();
}
?>