<?php
/**
 * WordPress core integration smoke test executed via `wp eval-file` in CI.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}

$assert = static function ( $condition, $label ) {
	if ( ! $condition ) {
		WP_CLI::error( "Smoke test failed: {$label}" );
	}
	WP_CLI::log( "PASS [{$label}]" );
};

$assert( class_exists( 'Copewp_Admin_Login' ), 'Copewp_Admin_Login loaded' );
$assert( class_exists( 'Copewp_Login_Security' ), 'Copewp_Login_Security loaded' );
$assert( class_exists( 'Copewp_Login_Audit' ), 'Copewp_Login_Audit loaded' );
$assert( class_exists( 'Copewp_Login_Magic' ), 'Copewp_Login_Magic loaded' );
$assert( class_exists( 'Copewp_Login_Passkeys' ), 'Copewp_Login_Passkeys loaded' );
$assert( class_exists( 'Copewp_Login_CLI' ), 'Copewp_Login_CLI loaded' );

// Verify custom login URL rewriting works against live WordPress options.
update_option( 'permalink_structure', '/%postname%/' );
update_option( 'copewp_page_slug', 'ci-secret-login' );
$assert( false !== strpos( wp_login_url(), '/ci-secret-login/' ), 'wp_login_url rewrites to custom slug' );
$assert( false !== strpos( wp_lostpassword_url(), '/ci-secret-login/' ), 'wp_lostpassword_url rewrites to custom slug' );

// Verify rate-limit lockout & unlock cycle against real WordPress transients/options.
update_option(
	Copewp_Login_Security::OPTION_KEY,
	array(
		'enable_rate_limit' => true,
		'max_attempts'      => 2,
		'attempt_window'    => 15,
		'lockout_duration'  => 10,
		'block_rest_users'  => true,
		'enable_audit_log'  => true,
	)
);
$_SERVER['REMOTE_ADDR'] = '203.0.113.77';
$audit                  = new Copewp_Login_Audit();
$security               = new Copewp_Login_Security( $audit );
$security->record_failed_attempt( 'ci-probe' );
$security->record_failed_attempt( 'ci-probe' );
$locked = $security->check_ip_lockout( null, 'ci-probe', 'badpass' );
$assert( is_wp_error( $locked ) && 'copewp_locked_out' === $locked->get_error_code(), 'Real DB lockout triggered' );

Copewp_Login_Security::unlock_ip( md5( '203.0.113.77' ) );
$assert( empty( Copewp_Login_Security::get_active_lockouts() ), 'Lockout cleared cleanly' );

// Verify Temporary Access Links lifecycle against real WordPress user & options tables.
$magic     = new Copewp_Login_Magic( $audit, $security );
$temp_link = $magic->create_temp_link( 'CI Smoke Agency', 'editor', 168, 0 );
$assert( ! is_wp_error( $temp_link ) && ! empty( $temp_link['link_id'] ) && 48 === (int) $temp_link['hours'] && 1 === (int) $temp_link['max_uses'], 'Real DB temporary link created with 48h & 1-use security caps' );
$revoked = $magic->revoke_temp_link( $temp_link['link_id'] );
$assert( true === $revoked, 'Temporary link revoked cleanly' );

// Verify Activity & Security view rendering produces no fatal errors on target WP version.
$sec_opts     = Copewp_Login_Security::get_options();
$lockouts     = Copewp_Login_Security::get_active_lockouts();
$audit_logs   = $audit->get_logs();
$temp_links   = Copewp_Login_Magic::get_temp_links();
$temp_stats   = Copewp_Login_Magic::get_temp_stats();
$roles        = wp_roles()->get_names();
$event_filter = 'all';

$copewp_plugin_root = trailingslashit( dirname( __DIR__ ) );
ob_start();
require $copewp_plugin_root . 'admin/views/tab-security.php';
require $copewp_plugin_root . 'admin/views/tab-activity.php';
$rendered = ob_get_clean();
$assert( false !== strpos( $rendered, 'tab-security' ) && false !== strpos( $rendered, 'tab-activity' ), 'Admin views render cleanly on active WP version' );
