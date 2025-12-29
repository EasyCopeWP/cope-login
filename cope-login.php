<?php
/**
 * Plugin Name: Cope Login
 * Description: Change your wp-admin login URL to anything you want, for example: http://www.example.com/my-login. Use the "Cope Login" menu in your WordPress admin to set your custom login URL. After saving, be sure to bookmark your new login page so you don't lose access.
 * Version: 1.0
 * Author: copewp
 * Author URI: https://copewp.com/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: cope-login
 *
 * @package Cope_Login
 */

defined( 'ABSPATH' ) or die();

require_once plugin_dir_path( __FILE__ ) . 'admin/class-cope-login-admin.php';

if ( ! class_exists( 'Copewp_Admin_Login' ) ) {

	class Copewp_Admin_Login {
		private $wp_login_php;

		private $slug_option = 'copewp_page_slug';
		private $redirect_option = 'copewp_page_redirect';

		public function __construct() {
			new Copewp_Login_Admin();

			register_activation_hook( __FILE__, array( $this, 'activate' ) );
			register_uninstall_hook( __FILE__, array( 'Copewp_Admin_Login', 'uninstall' ) );

			add_action( 'plugins_loaded', array( $this, 'plugins_loaded' ), 1 );
			add_action( 'wp_loaded', array( $this, 'wp_loaded' ) );

			add_filter( 'site_url', array( $this, 'site_url' ), 10, 4 );
			add_filter( 'network_site_url', array( $this, 'network_site_url' ), 10, 3 );
			add_filter( 'wp_redirect', array( $this, 'wp_redirect' ), 10, 2 );

			remove_action( 'template_redirect', 'wp_redirect_admin_locations', 1000 );
		}

		public function activate() {
			add_option( 'copewp_page_redirect', '1' );
		}

		public static function uninstall() {
			global $wpdb;
			if ( is_multisite() ) {
				// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching
				$blogs = $wpdb->get_col( "SELECT blog_id FROM {$wpdb->blogs}" );
				// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery
				if ( $blogs ) {
					foreach ( $blogs as $blog ) {
						switch_to_blog( $blog );
						delete_option( 'copewp_page_slug' );
						delete_option( 'copewp_page_redirect' );
					}
					restore_current_blog();
				}
			} else {
				delete_option( 'copewp_page_slug' );
				delete_option( 'copewp_page_redirect' );
			}
		}

		private function use_trailing_slashes() {
			return '/' === substr( get_option( 'permalink_structure' ), -1, 1 );
		}

		private function user_trailingslashit( $string ) {
			return $this->use_trailing_slashes() ? trailingslashit( $string ) : untrailingslashit( $string );
		}

		private function new_login_slug() {
			$slug = get_option( $this->slug_option, 'login' );
			return $slug ? $slug : 'login';
		}

		public function new_login_url( $scheme = null ) {
			if ( get_option( 'permalink_structure' ) ) {
				return $this->user_trailingslashit( home_url( '/', $scheme ) . $this->new_login_slug() );
			}
			return home_url( '/', $scheme ) . '?' . $this->new_login_slug();
		}

		public function plugins_loaded() {
			global $pagenow;
			// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotValidated
			// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			// phpcs:disable WordPress.Security.ValidatedSanitizedInput.MissingUnslash
			// phpcs:disable WordPress.WP.AlternativeFunctions.parse_url_parse_url
			$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
			$request     = parse_url( rawurldecode( $request_uri ) );
			// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotValidated			
			if (
				// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotValidated
				// phpcs:disable WordPress.Security.ValidatedSanitizedInput.MissingUnslash
				( false !== strpos( rawurldecode( $request_uri ), 'wp-login.php' ) ||
				  ( isset( $request['path'] ) && untrailingslashit( $request['path'] ) === site_url( 'wp-login', 'relative' ) ) ) &&
				! is_admin()
			) {
				$this->wp_login_php = true;
				$_SERVER['REQUEST_URI'] = $this->user_trailingslashit( '/' . str_repeat( '-/', 10 ) );
				$pagenow = 'index.php';
			} elseif (
				( isset( $request['path'] ) && untrailingslashit( $request['path'] ) === home_url( $this->new_login_slug(), 'relative' ) ) ||
				// phpcs:disable WordPress.Security.NonceVerification.Recommended
				( ! get_option( 'permalink_structure' ) && isset( $_GET[ $this->new_login_slug() ] ) && empty( $_GET[ $this->new_login_slug() ] ) )
			) {
				$pagenow = 'wp-login.php';
			} elseif (
			// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotValidated
			// phpcs:disable WordPress.Security.ValidatedSanitizedInput.MissingUnslash
				( false !== strpos( rawurldecode( $request_uri ), 'wp-register.php' ) ||
				  ( isset( $request['path'] ) && untrailingslashit( $request['path'] ) === site_url( 'wp-register', 'relative' ) ) ) &&
				! is_admin()
			) {
				$this->wp_login_php = true;
				$_SERVER['REQUEST_URI'] = $this->user_trailingslashit( '/' . str_repeat( '-/', 10 ) );
				$pagenow = 'index.php';
			}
		}

		public function wp_loaded() {
			global $pagenow;

			if ( is_admin() && ! is_user_logged_in() && ! defined( 'DOING_AJAX' ) ) {
				$redirect = get_option( $this->redirect_option );
				if ( empty( $redirect ) ) {
					wp_safe_redirect( home_url( '/' ) );
				} else {
					wp_safe_redirect( home_url( '/' . $redirect . '/' ) );
				}
				exit;
			}
			// phpcs:disable WordPress.Security.NonceVerification.Recommended
			// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotValidated 
			// phpcs:disable WordPress.Security.ValidatedSanitizedInput.MissingUnslash
			$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
			$request     = parse_url( rawurldecode( $request_uri ) );

			if (
				'wp-login.php' === $pagenow &&
				$request['path'] !== $this->user_trailingslashit( $request['path'] ) &&
				get_option( 'permalink_structure' )
			) {
				// phpcs:disable WordPress.Security.ValidatedSanitizedInput.MissingUnslash
				wp_safe_redirect( $this->user_trailingslashit( $this->new_login_url() ) . ( ! empty( $_SERVER['QUERY_STRING'] ) ? '?' . $_SERVER['QUERY_STRING'] : '' ) );
				// phpcs:enable WordPress.Security.ValidatedSanitizedInput.MissingUnslash
				exit;
			} elseif ( $this->wp_login_php ) {
				$this->render_404_page();
			} elseif ( 'wp-login.php' === $pagenow ) {
				global $error, $interim_login, $action, $user_login;
				$this->render_login_page();
				exit;
			}
		}

		private function render_404_page() {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			include get_query_template( '404' );
			exit;
		}

		private function render_login_page() {
			// Enqueue login styles.
			add_action( 'login_enqueue_scripts', function () {
				wp_enqueue_style( 'login' );
			} );

			// Output the login page.
			?>
			<!DOCTYPE html>
			<html <?php language_attributes(); ?>>
			<head>
				<meta charset="<?php bloginfo( 'charset' ); ?>">
				<meta name="viewport" content="width=device-width, initial-scale=1.0">
				<title><?php echo esc_html__( 'Log In', 'cope-login' ); ?></title>
				<?php
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
				do_action( 'login_enqueue_scripts' );
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
				do_action( 'login_head' );
				?>
			</head>
			<body class="login">
				<div id="login">
					<h1><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php bloginfo( 'name' ); ?></a></h1>
					<?php wp_login_form(); ?>
					<p id="nav">
						<a href="<?php echo esc_url( wp_lostpassword_url() ); ?>"><?php esc_html_e( 'Lost your password?', 'cope-login' ); ?></a>
					</p>
					<p id="backtoblog">
						<a href="<?php echo esc_url( home_url( '/' ) ); ?>">&larr; <?php
						/* translators: %s: Site name */
						printf( esc_html__( 'Go to %s', 'cope-login' ), esc_html( get_bloginfo( 'name' ) ) );
						?></a>
					</p>
				</div>
				<?php
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
				do_action( 'login_footer' );
				?>
			</body>
			</html>
			<?php
			exit;
		}

		public function site_url( $url, $path, $scheme, $blog_id ) {
			return $this->filter_wp_login_php( $url, $scheme );
		}

		public function network_site_url( $url, $path, $scheme ) {
			return $this->filter_wp_login_php( $url, $scheme );
		}

		public function wp_redirect( $location, $status ) {
			return $this->filter_wp_login_php( $location );
		}

		public function filter_wp_login_php( $url, $scheme = null ) {
			$current_url = isset( $_SERVER['PHP_SELF'] ) ? sanitize_text_field( wp_unslash( $_SERVER['PHP_SELF'] ) ) : '';
			if ( strpos( $url, 'wp-login.php' ) !== false || strpos( $url, 'wp-login' ) !== false ) {
				if ( is_ssl() ) {
					$scheme = 'https';
				}
				$args = explode( '?', $url );
				if ( isset( $args[1] ) ) {
					wp_parse_str( $args[1], $args );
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
				$redirect_url = get_option( $this->redirect_option );
				if ( is_null( $redirect_url ) ) {
					$redirect_url = '';
				}
				return '/' . $redirect_url;
			}
			return $url;
		}
	}

	new Copewp_Admin_Login();
}
?>