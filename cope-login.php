<?php
/**
 * Plugin Name: Cope Login
 * Plugin URI: https://easycopewp.github.io/cope-login/
 * Description: Change your wp-admin login URL to anything you want, for example: http://www.example.com/my-login. Use the "Cope Login" menu in your WordPress admin to set your custom login URL. After saving, be sure to bookmark your new login page so you don't lose access.
 * Version: 1.4.0
 * Requires at least: 5.2
 * Requires PHP: 7.2
 * Author: copewp
 * Author URI: https://github.com/copewp
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: cope-login
 *
 * @package Cope_Login
 */

defined( 'ABSPATH' ) || exit;

require_once plugin_dir_path( __FILE__ ) . 'includes/class-cope-login-audit.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-cope-login-security.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-cope-login-magic.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-cope-login-passkeys.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-cope-login-cli.php';
require_once plugin_dir_path( __FILE__ ) . 'admin/class-cope-login-admin.php';

if ( ! class_exists( 'Copewp_Admin_Login' ) ) {

	class Copewp_Admin_Login {
		private $wp_login_php;

		private $slug_option     = 'copewp_page_slug';
		private $redirect_option = 'copewp_page_redirect';

		/**
		 * Audit logger instance.
		 *
		 * @var Copewp_Login_Audit
		 */
		private $audit;

		/**
		 * Security handler instance.
		 *
		 * @var Copewp_Login_Security
		 */
		private $security;

		/**
		 * Magic login & temporary access instance.
		 *
		 * @var Copewp_Login_Magic
		 */
		private $magic;

		/**
		 * Passkeys instance.
		 *
		 * @var Copewp_Login_Passkeys
		 */
		private $passkeys;

		public function __construct() {
			$this->audit    = new Copewp_Login_Audit();
			$this->security = new Copewp_Login_Security( $this->audit );
			$this->magic    = new Copewp_Login_Magic( $this->audit, $this->security );
			$this->passkeys = new Copewp_Login_Passkeys( $this->audit, $this->security );
			new Copewp_Login_Admin( $this->audit, $this->magic );

			register_activation_hook( __FILE__, array( $this, 'activate' ) );
			register_uninstall_hook( __FILE__, array( 'Copewp_Admin_Login', 'uninstall' ) );

			add_action( 'plugins_loaded', array( $this, 'plugins_loaded' ), 1 );
			add_action( 'wp_loaded', array( $this, 'wp_loaded' ) );

			add_filter( 'site_url', array( $this, 'site_url' ), 10, 3 );
			add_filter( 'network_site_url', array( $this, 'network_site_url' ), 10, 3 );
			add_filter( 'wp_redirect', array( $this, 'wp_redirect' ), 10, 1 );
			add_filter( 'lostpassword_url', array( $this, 'lostpassword_url' ), 10, 2 );

			// Customization hooks.
			add_filter( 'login_headerurl', array( $this, 'login_headerurl' ), 10, 0 );
			add_filter( 'login_headertext', array( $this, 'login_headertext' ), 10, 0 );
			add_filter( 'login_message', array( $this, 'login_message' ) );
			add_action( 'login_footer', array( $this, 'login_footer' ) );
			add_action( 'login_enqueue_scripts', array( $this, 'login_enqueue_assets' ), 20 );

			remove_action( 'template_redirect', 'wp_redirect_admin_locations', 1000 );
		}

		public function activate() {
			add_option( $this->redirect_option, '' );
		}

		/**
		 * Delete all plugin options for the current site context.
		 *
		 * @return void
		 */
		private static function delete_site_options() {
			$option_keys = array(
				'copewp_page_slug',
				'copewp_page_redirect',
				'cope_login_options',
				'cope_login_security_options',
				'cope_login_lockouts',
				'cope_login_audit_log',
				'cope_login_temp_links',
				'cope_login_temp_stats',
				'cope_login_passkey_index',
			);
			foreach ( $option_keys as $option_key ) {
				delete_option( $option_key );
			}

			if ( function_exists( 'delete_metadata' ) ) {
				$user_meta_keys = array(
					'copewp_passkeys',
					'copewp_passkey_recovery',
					'copewp_magic_login_token',
					'_copewp_temp_access_id',
				);
				foreach ( $user_meta_keys as $meta_key ) {
					delete_metadata( 'user', 0, $meta_key, '', true );
				}
			}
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
						self::delete_site_options();
					}
					restore_current_blog();
				}
			} else {
				self::delete_site_options();
			}
		}

		private function use_trailing_slashes() {
			return '/' === substr( (string) get_option( 'permalink_structure', '' ), -1, 1 );
		}

		private function user_trailingslashit( $url_string ) {
			return $this->use_trailing_slashes() ? trailingslashit( $url_string ) : untrailingslashit( $url_string );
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

		private function get_redirect_slug() {
			$redirect = get_option( $this->redirect_option, '' );
			if ( empty( $redirect ) || '1' === (string) $redirect ) {
				return '';
			}
			return ltrim( (string) $redirect, '/' );
		}

		private function get_redirect_url() {
			$redirect = $this->get_redirect_slug();
			if ( '' === $redirect ) {
				return home_url( '/' );
			}
			return $this->user_trailingslashit( home_url( '/' . $redirect ) );
		}

		public function plugins_loaded() {
			global $pagenow;
			// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotValidated
			// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			// phpcs:disable WordPress.Security.ValidatedSanitizedInput.MissingUnslash
			$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
			$request     = wp_parse_url( rawurldecode( $request_uri ) );
			$path        = isset( $request['path'] ) ? untrailingslashit( $request['path'] ) : '';
			// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotValidated
			// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			// phpcs:enable WordPress.Security.ValidatedSanitizedInput.MissingUnslash

			if (
				( false !== strpos( rawurldecode( $request_uri ), 'wp-login.php' ) ||
					untrailingslashit( site_url( 'wp-login', 'relative' ) ) === $path ) &&
				! is_admin()
			) {
				$this->wp_login_php     = true;
				$_SERVER['REQUEST_URI'] = $this->user_trailingslashit( '/' . str_repeat( '-/', 10 ) );
				$pagenow                = 'index.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Core wp-login routing hide.
			} elseif (
				untrailingslashit( home_url( $this->new_login_slug(), 'relative' ) ) === $path ||
				// phpcs:disable WordPress.Security.NonceVerification.Recommended
				( ! get_option( 'permalink_structure' ) && isset( $_GET[ $this->new_login_slug() ] ) && '' === $_GET[ $this->new_login_slug() ] )
				// phpcs:enable WordPress.Security.NonceVerification.Recommended
			) {
				$pagenow = 'wp-login.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Intentional custom login URL delegation.
			} elseif (
				( false !== strpos( rawurldecode( $request_uri ), 'wp-register.php' ) ||
					untrailingslashit( site_url( 'wp-register', 'relative' ) ) === $path ) &&
				! is_admin()
			) {
				$this->wp_login_php     = true;
				$_SERVER['REQUEST_URI'] = $this->user_trailingslashit( '/' . str_repeat( '-/', 10 ) );
				$pagenow                = 'index.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Core wp-register routing hide.
			}
		}

		public function wp_loaded() {
			global $pagenow;

			if (
				is_admin() &&
				! is_user_logged_in() &&
				! wp_doing_ajax() &&
				! wp_installing() &&
				'admin-post.php' !== $pagenow
			) {
				if ( Copewp_Login_Security::has_valid_bookmark_cookie( $this->new_login_slug() ) ) {
					wp_safe_redirect( $this->new_login_url() );
				} else {
					wp_safe_redirect( $this->get_redirect_url() );
				}
				exit;
			}

			// phpcs:disable WordPress.Security.NonceVerification.Recommended
			// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotValidated
			// phpcs:disable WordPress.Security.ValidatedSanitizedInput.MissingUnslash
			$request_uri    = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
			$request        = wp_parse_url( rawurldecode( $request_uri ) );
			$request_method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';

			if (
				'wp-login.php' === $pagenow &&
				'POST' !== $request_method &&
				isset( $request['path'] ) &&
				$request['path'] !== $this->user_trailingslashit( $request['path'] ) &&
				get_option( 'permalink_structure' )
			) {
				$query_string = isset( $_SERVER['QUERY_STRING'] ) ? sanitize_text_field( wp_unslash( $_SERVER['QUERY_STRING'] ) ) : '';
				wp_safe_redirect( $this->user_trailingslashit( $this->new_login_url() ) . ( '' !== $query_string ? '?' . $query_string : '' ) );
				exit;
			} elseif ( $this->wp_login_php ) {
				if ( $this->audit ) {
					$this->audit->log( 'wp_login_blocked', '', $this->security->get_client_ip() );
				}
				wp_safe_redirect( $this->get_redirect_url() );
				exit;
			} elseif ( 'wp-login.php' === $pagenow ) {
				if ( ! defined( 'DONOTCACHEPAGE' ) ) {
					define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound
				}

				global $error, $interim_login, $action, $user_login, $errors;

				add_action( 'login_form', array( $this, 'maybe_filter_login_button_text' ) );

				require_once ABSPATH . 'wp-login.php';
				exit;
			}
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotValidated
			// phpcs:enable WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		}

		public function maybe_filter_login_button_text() {
			$options  = get_option( 'cope_login_options', array() );
			$btn_text = isset( $options['btn_text'] ) ? trim( (string) $options['btn_text'] ) : '';

			if ( '' === $btn_text || 'Log In' === $btn_text ) {
				return;
			}

			$callback = function ( $translation, $text, $domain ) use ( $btn_text, &$callback ) {
				if ( 'default' === $domain && 'Log In' === $text ) {
					remove_filter( 'gettext', $callback, 10 );
					return $btn_text;
				}
				return $translation;
			};

			add_filter( 'gettext', $callback, 10, 3 );
		}

		public function login_headerurl() {
			$options = get_option( 'cope_login_options', array() );
			if ( ! empty( $options['logo_link_url'] ) ) {
				return $options['logo_link_url'];
			}
			return home_url( '/' );
		}

		public function login_headertext() {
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

		public function login_enqueue_assets() {
			wp_add_inline_style( 'login', $this->build_login_css() );
		}

		public function build_login_css() {
			$options = get_option( 'cope_login_options', array() );

			// Default values.
			$defaults = array(
				'logo_url'            => '',
				'logo_id'             => 0,
				'logo_width'          => 80,
				'logo_height'         => 80,
				'logo_center'         => true,
				'bg_color'            => '#f1f1f1',
				'bg_use_gradient'     => false,
				'bg_color_2'          => '#f1f1f1',
				'bg_gradient_dir'     => 'to bottom',
				'bg_image_url'        => '',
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
				'font_family'         => 'system',
				'input_border_radius' => 4,
				'shadow_depth'        => 'medium',
				'enable_animation'    => false,
			);
			$options  = wp_parse_args( $options, $defaults );
			$css      = '';

			$font_stacks = array(
				'modern-sans' => 'ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif',
				'geometric'   => 'ui-rounded, "SF Pro Rounded", "Avenir Next", Avenir, "Segoe UI", sans-serif',
				'serif'       => 'ui-serif, Georgia, Cambria, "Times New Roman", Times, serif',
				'mono'        => 'ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace',
				'Inter'       => 'ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif',
				'Outfit'      => 'ui-rounded, "SF Pro Rounded", "Avenir Next", Avenir, "Segoe UI", sans-serif',
				'Roboto'      => 'system-ui, -apple-system, "Segoe UI", Roboto, sans-serif',
			);
			if ( isset( $font_stacks[ $options['font_family'] ] ) ) {
				$css .= 'body.login { font-family: ' . $font_stacks[ $options['font_family'] ] . ' !important; }';
			}

			// Background.
			$bg_color         = sanitize_hex_color( (string) $options['bg_color'] );
			$bg_color         = $bg_color ? $bg_color : '#f1f1f1';
			$bg_color_2       = sanitize_hex_color( (string) $options['bg_color_2'] );
			$bg_color_2       = $bg_color_2 ? $bg_color_2 : '#f1f1f1';
			$allowed_grad_dir = array( 'to bottom', 'to top', 'to right', 'to bottom right', '45deg' );
			$grad_dir         = in_array( $options['bg_gradient_dir'], $allowed_grad_dir, true ) ? $options['bg_gradient_dir'] : 'to bottom';

			$css .= 'body.login { background-color: ' . $bg_color . ' !important; }';
			if ( $options['bg_use_gradient'] ) {
				$css .= 'body.login { background-image: linear-gradient(' . $grad_dir . ', ' . $bg_color . ', ' . $bg_color_2 . ') !important; background-attachment: fixed !important; }';
			}
			if ( ! empty( $options['bg_image_url'] ) ) {
				$safe_bg_url = str_replace( array( '"', "'", '(', ')', ';', '{', '}' ), '', esc_url_raw( (string) $options['bg_image_url'] ) );
				$css        .= 'body.login { background-image: url("' . $safe_bg_url . '") !important; background-size: cover !important; background-position: center !important; background-repeat: no-repeat !important; background-attachment: fixed !important; }';
			}

			// Logo.
			if ( ! empty( $options['logo_url'] ) ) {
				$safe_logo_url = str_replace( array( '"', "'", '(', ')', ';', '{', '}' ), '', esc_url_raw( (string) $options['logo_url'] ) );
				$css          .= '.login h1 a { background-image: url("' . $safe_logo_url . '") !important; background-size: contain !important; width: ' . absint( $options['logo_width'] ) . 'px !important; height: ' . absint( $options['logo_height'] ) . 'px !important; margin-bottom: 20px !important; text-indent: -9999px !important; overflow: hidden !important; display: block !important; }';
				if ( $options['logo_center'] ) {
					$css .= '.login h1 a { margin-left: auto !important; margin-right: auto !important; }';
				} else {
					$css .= '.login h1 a { margin-left: 0 !important; margin-right: auto !important; }';
				}
			}

			// Form Styling.
			$form_bg_hex       = sanitize_hex_color( (string) $options['form_bg_color'] );
			$form_bg_hex       = $form_bg_hex ? $form_bg_hex : '#ffffff';
			$form_border_color = sanitize_hex_color( (string) $options['form_border_color'] );
			$form_border_color = $form_border_color ? $form_border_color : '#c3c4c7';
			$form_text_color   = sanitize_hex_color( (string) $options['form_text_color'] );
			$form_text_color   = $form_text_color ? $form_text_color : '#3c434a';
			$btn_bg_color      = sanitize_hex_color( (string) $options['btn_bg_color'] );
			$btn_bg_color      = $btn_bg_color ? $btn_bg_color : '#2271b1';
			$btn_hover_color   = sanitize_hex_color( (string) $options['btn_hover_bg_color'] );
			$btn_hover_color   = $btn_hover_color ? $btn_hover_color : '#135e96';
			$btn_text_color    = sanitize_hex_color( (string) $options['btn_text_color'] );
			$btn_text_color    = $btn_text_color ? $btn_text_color : '#ffffff';

			$form_bg      = $form_bg_hex;
			$form_opacity = max( 0, min( 100, (int) $options['form_opacity'] ) );
			if ( $form_opacity < 100 ) {
				$rgb     = $this->hex2rgb( $form_bg_hex );
				$opacity = $form_opacity / 100;
				$form_bg = "rgba({$rgb[0]}, {$rgb[1]}, {$rgb[2]}, {$opacity})";
			}

			$shadows = array(
				'none'   => 'none',
				'soft'   => '0 5px 15px rgba(0,0,0,0.03)',
				'medium' => '0 10px 25px rgba(0,0,0,0.05)',
				'deep'   => '0 20px 50px rgba(0,0,0,0.1)',
			);
			$shadow  = isset( $shadows[ $options['shadow_depth'] ] ) ? $shadows[ $options['shadow_depth'] ] : $shadows['medium'];

			$css .= '.login form { background: ' . $form_bg . ' !important; border: 1px solid ' . $form_border_color . ' !important; box-shadow: ' . $shadow . ' !important; margin-top: 20px !important; padding: 26px 24px 34px !important; border-radius: 8px !important; z-index: 1; position: relative; clear: both; ';
			if ( $options['form_blur'] > 0 ) {
				$css .= 'backdrop-filter: blur(' . absint( $options['form_blur'] ) . 'px) !important; -webkit-backdrop-filter: blur(' . absint( $options['form_blur'] ) . 'px) !important; ';
			}
			$css .= ' }';

			$css .= '.login form p, .login form .user-pass-wrap { margin-bottom: 16px !important; }';
			$css .= '.login form p.submit, .login form p.forgetmenot { margin-bottom: 0 !important; }';

			$css .= '#login { width: ' . absint( $options['form_width'] ) . 'px !important; padding: 40px 0 !important; z-index: 10; position: relative; ';
			if ( $options['enable_animation'] ) {
				$css .= 'animation: copeLoginFadeUp 0.6s ease-out forwards !important; ';
			}
			$css .= ' }';

			if ( $options['enable_animation'] ) {
				$css .= '@keyframes copeLoginFadeUp { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }';
			}

			$css .= '.login label { color: ' . $form_text_color . ' !important; font-weight: 500 !important; cursor: pointer; }';
			$css .= '.login input[type="text"], .login input[type="password"] { border-radius: ' . absint( $options['input_border_radius'] ) . 'px !important; border: 1px solid #ddd !important; padding: 8px 12px !important; margin-bottom: 5px !important; width: 100% !important; box-sizing: border-box !important; transition: border-color 0.2s, box-shadow 0.2s !important; }';
			$css .= '.login .wp-pwd .input { padding-right: 40px !important; }';
			$css .= '.login input[type="text"]:focus, .login input[type="password"]:focus { border-color: ' . $btn_bg_color . ' !important; box-shadow: 0 0 0 2px ' . $btn_bg_color . '33 !important; outline: none !important; }';

			// Button.
			$css .= '.login .button-primary { background: ' . $btn_bg_color . ' !important; border-color: ' . $btn_bg_color . ' !important; color: ' . $btn_text_color . ' !important; border-radius: ' . absint( $options['btn_border_radius'] ) . 'px !important; height: auto !important; min-height: 32px !important; padding: ' . absint( $options['btn_padding_v'] ) . 'px ' . absint( $options['btn_padding_h'] ) . 'px !important; font-size: ' . absint( $options['btn_font_size'] ) . 'px !important; font-weight: 400 !important; text-transform: none !important; transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1) !important; box-shadow: 0 1px 0 ' . $btn_hover_color . ' !important; text-shadow: none !important; cursor: pointer !important; display: inline-flex !important; align-items: center !important; justify-content: center !important; line-height: 30px !important; ';
			if ( $options['btn_full_width'] ) {
				$css .= 'width: 100% !important; float: none !important; margin-top: 15px !important; ';
			}
			$css .= ' }';
			$css .= '.login .button-primary:hover, .login .button-primary:focus { background: ' . $btn_hover_color . ' !important; border-color: ' . $btn_hover_color . ' !important; transform: translateY(-0.5px) !important; box-shadow: 0 2px 4px rgba(0,0,0,0.1) !important; }';
			$css .= '.login .button-primary:active { transform: translateY(0) !important; }';

			// Links.
			$css .= '.login #nav a, .login #backtoblog a { color: ' . $form_text_color . ' !important; opacity: 0.8; transition: opacity 0.2s; }';
			$css .= '.login #nav a:hover, .login #backtoblog a:hover { opacity: 1; }';

			return $css;
		}

		public function lostpassword_url( $url, $redirect ) {
			$args = array( 'action' => 'lostpassword' );
			if ( ! empty( $redirect ) ) {
				$args['redirect_to'] = rawurlencode( $redirect );
			}
			return add_query_arg( $args, $this->new_login_url() );
		}

		public function site_url( $url, $path, $scheme ) {
			unset( $path );
			return $this->filter_wp_login_php( $url, $scheme );
		}

		public function network_site_url( $url, $path, $scheme ) {
			unset( $path );
			return $this->filter_wp_login_php( $url, $scheme );
		}

		public function wp_redirect( $location ) {
			return $this->filter_wp_login_php( $location );
		}

		public function filter_wp_login_php( $url, $scheme = null ) {
			$parsed_path = wp_parse_url( $url, PHP_URL_PATH );
			$is_login    = is_string( $parsed_path ) && preg_match( '#(?:^|/)wp-login(?:\.php)?$#', untrailingslashit( $parsed_path ) );

			if ( $is_login ) {
				if ( is_ssl() ) {
					$scheme = 'https';
				}
				$query      = wp_parse_url( $url, PHP_URL_QUERY );
				$query_args = array();
				if ( $query ) {
					wp_parse_str( $query, $query_args );
				}

				if ( ! empty( $query_args ) ) {
					$url = add_query_arg( urlencode_deep( $query_args ), $this->new_login_url( $scheme ) );
				} else {
					$url = $this->new_login_url( $scheme );
				}
			}

			return $url;
		}

		/**
		 * Convert hex color string to an RGB integer triplet.
		 *
		 * @param string $hex Hex color string.
		 * @return array{0:int,1:int,2:int}
		 */
		private function hex2rgb( $hex ) {
			$hex = ltrim( trim( (string) $hex ), '#' );
			if ( 3 === strlen( $hex ) ) {
				return array(
					hexdec( $hex[0] . $hex[0] ),
					hexdec( $hex[1] . $hex[1] ),
					hexdec( $hex[2] . $hex[2] ),
				);
			}
			if ( 6 === strlen( $hex ) ) {
				return array(
					hexdec( substr( $hex, 0, 2 ) ),
					hexdec( substr( $hex, 2, 2 ) ),
					hexdec( substr( $hex, 4, 2 ) ),
				);
			}
			return array( 255, 255, 255 );
		}
	}

	new Copewp_Admin_Login();
}
