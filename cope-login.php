<?php
/**
 * Plugin Name: Cope Login
 * Description: Change your wp-admin login URL to anything you want, for example: http://www.example.com/my-login. Use the "Cope Login" menu in your WordPress admin to set your custom login URL. After saving, be sure to bookmark your new login page so you don't lose access.
 * Version: 1.2.0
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
			add_filter( 'lostpassword_url', array( $this, 'lostpassword_url' ), 10, 2 );

			// Customization hooks.
			add_filter( 'login_headerurl', array( $this, 'login_headerurl' ) );
			add_filter( 'login_headertext', array( $this, 'login_headertext' ) );
			add_filter( 'login_message', array( $this, 'login_message' ) );
			add_action( 'login_footer', array( $this, 'login_footer' ) );
			add_action( 'login_head', array( $this, 'login_head_css' ) );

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
				// Only block if it's the login action or no action is specified.
				$query = isset( $_SERVER['QUERY_STRING'] ) ? $_SERVER['QUERY_STRING'] : '';
				$query_args = array();
				wp_parse_str( $query, $query_args );
				$action = isset( $query_args['action'] ) ? $query_args['action'] : 'login';

				if ( in_array( $action, array( 'login', 'postpass' ), true ) ) {
					$this->wp_login_php = true;
					$_SERVER['REQUEST_URI'] = $this->user_trailingslashit( '/' . str_repeat( '-/', 10 ) );
					$pagenow = 'index.php';
				}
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
				$query_args = array();
				wp_parse_str( isset( $_SERVER['QUERY_STRING'] ) ? $_SERVER['QUERY_STRING'] : '', $query_args );
				$action = isset( $query_args['action'] ) ? $query_args['action'] : 'login';

				if ( in_array( $action, array( 'login', 'postpass' ), true ) ) {
					// phpcs:disable WordPress.Security.ValidatedSanitizedInput.MissingUnslash
					wp_safe_redirect( $this->user_trailingslashit( $this->new_login_url() ) . ( ! empty( $_SERVER['QUERY_STRING'] ) ? '?' . $_SERVER['QUERY_STRING'] : '' ) );
					// phpcs:enable WordPress.Security.ValidatedSanitizedInput.MissingUnslash
					exit;
				}
			} elseif ( $this->wp_login_php ) {
				$this->render_404_page();
			} elseif ( 'wp-login.php' === $pagenow ) {
				global $error, $interim_login, $action, $user_login;

				$action = isset( $_REQUEST['action'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['action'] ) ) : 'login';

				// Handle Login POST
				if ( 'login' === $action && 'POST' === $_SERVER['REQUEST_METHOD'] && isset( $_POST['log'] ) ) {
					// phpcs:ignore WordPress.Security.NonceVerification.Recommended
					$creds = array(
						'user_login'    => isset( $_POST['log'] ) ? sanitize_text_field( wp_unslash( $_POST['log'] ) ) : '',
						'user_password' => isset( $_POST['pwd'] ) ? $_POST['pwd'] : '',
						'remember'      => isset( $_POST['rememberme'] ),
					);

					$user = wp_signon( $creds, is_ssl() );

					if ( is_wp_error( $user ) ) {
						$error = $user->get_error_message();
					} else {
						$redirect = ! empty( $_REQUEST['redirect_to'] ) ? esc_url_raw( wp_unslash( $_REQUEST['redirect_to'] ) ) : admin_url();
						wp_safe_redirect( $redirect );
						exit;
					}
				}

				if ( 'login' === $action ) {
					$this->render_login_page();
					exit;
				}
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
			global $error;

			// Enqueue login styles.
			add_action( 'login_enqueue_scripts', function () {
				wp_enqueue_style( 'login' );
			} );

			$redirect_to = ! empty( $_REQUEST['redirect_to'] ) ? esc_url_raw( wp_unslash( $_REQUEST['redirect_to'] ) ) : admin_url();
			$options     = get_option( 'cope_login_options', array() );
			$defaults    = array( 'btn_text' => __( 'Log In', 'cope-login' ) );
			$options     = wp_parse_args( $options, $defaults );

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
					<h1><a href="<?php echo esc_url( apply_filters( 'login_headerurl', home_url( '/' ) ) ); ?>"><?php echo esc_html( apply_filters( 'login_headertext', get_bloginfo( 'name' ) ) ); ?></a></h1>
					
					<?php
					if ( ! empty( $error ) ) {
						echo '<div id="login_error">' . $error . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					}

					$message = apply_filters( 'login_message', '' );
					if ( ! empty( $message ) ) {
						echo '<div class="message">' . $message . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					}
					?>

					<form name="loginform" id="loginform" action="<?php echo esc_url( $this->new_login_url() ); ?>" method="post">
						<p>
							<label for="user_login"><?php esc_html_e( 'Username or Email Address', 'cope-login' ); ?></label>
							<input type="text" name="log" id="user_login" class="input" value="" size="20" autocapitalize="off" autocomplete="username" />
						</p>
						<p>
							<label for="user_pass"><?php esc_html_e( 'Password', 'cope-login' ); ?></label>
							<input type="password" name="pwd" id="user_pass" class="input" value="" size="20" autocomplete="current-password" />
						</p>
						<?php
						/**
						 * Fires after the password field in the login form.
						 *
						 * @since 2.1.0
						 */
						do_action( 'login_form' );
						?>
						<p class="forgetmenot">
							<label for="rememberme"><input name="rememberme" type="checkbox" id="rememberme" value="forever" /> <?php esc_html_e( 'Remember Me', 'cope-login' ); ?></label>
						</p>
						<p class="submit">
							<input type="submit" name="wp-submit" id="wp-submit" class="button button-primary button-large" value="<?php echo esc_attr( $options['btn_text'] ); ?>" />
							<input type="hidden" name="redirect_to" value="<?php echo esc_url( $redirect_to ); ?>" />
							<input type="hidden" name="testcookie" value="1" />
						</p>
					</form>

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

		public function login_headerurl( $url ) {
			$options = get_option( 'cope_login_options', array() );
			if ( ! empty( $options['logo_link_url'] ) ) {
				return $options['logo_link_url'];
			}
			return home_url( '/' );
		}

		public function login_headertext( $title ) {
			$options = get_option( 'cope_login_options', array() );
			if ( ! empty( $options['logo_hover_text'] ) ) {
				return $options['logo_hover_text'];
			}
			return get_bloginfo( 'name' );
		}

		public function login_message( $message ) {
			$options = get_option( 'cope_login_options', array() );
			if ( ! empty( $options['tagline'] ) ) {
				$message .= '<p class="message login-custom-tagline">' . esc_html( $options['tagline'] ) . '</p>';
			}
			return $message;
		}

		public function login_footer() {
			$options = get_option( 'cope_login_options', array() );
			if ( ! empty( $options['footer_text'] ) ) {
				echo '<div class="login-custom-footer" style="text-align: center; margin-top: 20px; color: #666;">' . esc_html( $options['footer_text'] ) . '</div>';
			}
		}

		public function login_head_css() {
			$options = get_option( 'cope_login_options', array() );

			// Default values.
			$defaults = array(
				'logo_url'           => '',
				'logo_id'            => 0,
				'logo_width'         => 80,
				'logo_height'        => 80,
				'logo_center'        => true,
				'bg_color'           => '#f1f1f1',
				'bg_use_gradient'    => false,
				'bg_color_2'         => '#f1f1f1',
				'bg_gradient_dir'    => 'to bottom',
				'bg_image_url'       => '',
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
				'font_family'        => 'system',
				'input_border_radius' => 4,
				'shadow_depth'       => 'medium',
				'enable_animation'   => false,
			);
			$options = wp_parse_args( $options, $defaults );

			echo '<style type="text/css">';

			if ( 'system' !== $options['font_family'] ) {
				$font_url = 'https://fonts.googleapis.com/css2?family=' . urlencode( $options['font_family'] ) . ':wght@400;500;600;700&display=swap';
				echo "@import url('" . esc_url( $font_url ) . "');";
				echo 'body.login { font-family: "' . esc_attr( $options['font_family'] ) . '", sans-serif !important; }';
			}

			// Background
			echo 'body.login { background-color: ' . esc_attr( $options['bg_color'] ) . ' !important; }';
			if ( $options['bg_use_gradient'] ) {
				echo 'body.login { background-image: linear-gradient(' . esc_attr( $options['bg_gradient_dir'] ) . ', ' . esc_attr( $options['bg_color'] ) . ', ' . esc_attr( $options['bg_color_2'] ) . ') !important; background-attachment: fixed !important; }';
			}
			if ( ! empty( $options['bg_image_url'] ) ) {
				echo 'body.login { background-image: url(' . esc_url( $options['bg_image_url'] ) . ') !important; background-size: cover !important; background-position: center !important; background-repeat: no-repeat !important; background-attachment: fixed !important; }';
			}

			// Logo
			if ( ! empty( $options['logo_url'] ) ) {
				echo '.login h1 a { background-image: url(' . esc_url( $options['logo_url'] ) . ') !important; background-size: contain !important; width: ' . absint( $options['logo_width'] ) . 'px !important; height: ' . absint( $options['logo_height'] ) . 'px !important; margin-bottom: 20px !important; text-indent: -9999px !important; overflow: hidden !important; display: block !important; }';
				if ( $options['logo_center'] ) {
					echo '.login h1 a { margin-left: auto !important; margin-right: auto !important; }';
				} else {
					echo '.login h1 a { margin-left: 0 !important; margin-right: auto !important; }';
				}
			}

			// Form Styling
			$form_bg = $options['form_bg_color'];
			if ( $options['form_opacity'] < 100 ) {
				$rgb     = $this->hex2rgb( $form_bg );
				$opacity = $options['form_opacity'] / 100;
				$form_bg = "rgba({$rgb[0]}, {$rgb[1]}, {$rgb[2]}, {$opacity})";
			}

			$shadows = array(
				'none'   => 'none',
				'soft'   => '0 5px 15px rgba(0,0,0,0.03)',
				'medium' => '0 10px 25px rgba(0,0,0,0.05)',
				'deep'   => '0 20px 50px rgba(0,0,0,0.1)',
			);
			$shadow  = isset( $shadows[ $options['shadow_depth'] ] ) ? $shadows[ $options['shadow_depth'] ] : $shadows['medium'];

			echo '.login form { background: ' . $form_bg . ' !important; border: 1px solid ' . esc_attr( $options['form_border_color'] ) . ' !important; box-shadow: ' . $shadow . ' !important; margin-top: 20px !important; padding: 26px 24px 34px !important; border-radius: 8px !important; z-index: 1; position: relative; clear: both; ';
			if ( $options['form_blur'] > 0 ) {
				echo 'backdrop-filter: blur(' . absint( $options['form_blur'] ) . 'px) !important; -webkit-backdrop-filter: blur(' . absint( $options['form_blur'] ) . 'px) !important; ';
			}
			echo ' }';

			echo '.login form p { margin-bottom: 16px !important; }';
			echo '.login form p.submit, .login form p.forgetmenot { margin-bottom: 0 !important; }';

			echo '#login { width: ' . absint( $options['form_width'] ) . 'px !important; padding: 40px 0 !important; z-index: 10; position: relative; ';
			if ( $options['enable_animation'] ) {
				echo 'animation: copeLoginFadeUp 0.6s ease-out forwards !important; ';
			}
			echo ' }';

			if ( $options['enable_animation'] ) {
				echo '@keyframes copeLoginFadeUp { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }';
			}

			echo '.login label { color: ' . esc_attr( $options['form_text_color'] ) . ' !important; font-weight: 500 !important; cursor: pointer; }';
			echo '.login input[type="text"], .login input[type="password"] { border-radius: ' . absint( $options['input_border_radius'] ) . 'px !important; border: 1px solid #ddd !important; padding: 8px 12px !important; margin-bottom: 5px !important; width: 100% !important; box-sizing: border-box !important; transition: border-color 0.2s, box-shadow 0.2s !important; }';
			echo '.login input[type="text"]:focus, .login input[type="password"]:focus { border-color: ' . esc_attr( $options['btn_bg_color'] ) . ' !important; box-shadow: 0 0 0 2px ' . esc_attr( $options['btn_bg_color'] ) . '33 !important; outline: none !important; }';

			// Button
			echo '.login .button-primary { background: ' . esc_attr( $options['btn_bg_color'] ) . ' !important; border-color: ' . esc_attr( $options['btn_bg_color'] ) . ' !important; color: ' . esc_attr( $options['btn_text_color'] ) . ' !important; border-radius: ' . absint( $options['btn_border_radius'] ) . 'px !important; height: auto !important; min-height: 32px !important; padding: ' . absint( $options['btn_padding_v'] ) . 'px ' . absint( $options['btn_padding_h'] ) . 'px !important; font-size: ' . absint( $options['btn_font_size'] ) . 'px !important; font-weight: 400 !important; text-transform: none !important; transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1) !important; box-shadow: 0 1px 0 ' . esc_attr( $options['btn_hover_bg_color'] ) . ' !important; text-shadow: none !important; cursor: pointer !important; display: inline-flex !important; align-items: center !important; justify-content: center !important; line-height: 30px !important; ';
			if ( $options['btn_full_width'] ) {
				echo 'width: 100% !important; float: none !important; margin-top: 15px !important; ';
			}
			echo ' }';
			echo '.login .button-primary:hover, .login .button-primary:focus { background: ' . esc_attr( $options['btn_hover_bg_color'] ) . ' !important; border-color: ' . esc_attr( $options['btn_hover_bg_color'] ) . ' !important; transform: translateY(-0.5px) !important; box-shadow: 0 2px 4px rgba(0,0,0,0.1) !important; }';
			echo '.login .button-primary:active { transform: translateY(0) !important; }';

			// Links
			echo '.login #nav a, .login #backtoblog a { color: ' . esc_attr( $options['form_text_color'] ) . ' !important; opacity: 0.8; transition: opacity 0.2s; }';
			echo '.login #nav a:hover, .login #backtoblog a:hover { opacity: 1; }';

			echo '</style>';
		}

		public function lostpassword_url( $url, $redirect ) {
			return home_url( 'wp-login.php?action=lostpassword' . ( $redirect ? '&redirect_to=' . urlencode( $redirect ) : '' ) );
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
				$args = array();
				$query = parse_url( $url, PHP_URL_QUERY );
				if ( $query ) {
					wp_parse_str( $query, $args );
				}

				// Only filter if action is login, or no action is specified.
				if ( ! isset( $args['action'] ) || in_array( $args['action'], array( 'login', 'postpass' ), true ) ) {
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

		/**
		 * Convert hex to rgb
		 */
		private function hex2rgb( $hex ) {
			$hex = str_replace( '#', '', $hex );
			if ( strlen( $hex ) === 3 ) {
				$r = hexdec( substr( $hex, 0, 1 ) . substr( $hex, 0, 1 ) );
				$g = hexdec( substr( $hex, 1, 1 ) . substr( $hex, 1, 1 ) );
				$b = hexdec( substr( $hex, 2, 1 ) . substr( $hex, 2, 1 ) );
			} else {
				$r = hexdec( substr( $hex, 0, 2 ) );
				$g = hexdec( substr( $hex, 2, 2 ) );
				$b = hexdec( substr( $hex, 4, 2 ) );
			}
			return array( $r, $g, $b );
		}
	}

	new Copewp_Admin_Login();
}
?>