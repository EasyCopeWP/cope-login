<?php
declare(strict_types=1);

error_reporting(E_ALL);

define('ABSPATH', dirname(__DIR__) . '/');
define('OBJECT', 'OBJECT');
define('DAY_IN_SECONDS', 86400);
define('COOKIEPATH', '/');
define('COOKIE_DOMAIN', '');

if (!class_exists('WP_Error')) {
    class WP_Error {
        public $errors = [];
        public $error_data = [];
        public function __construct($code = '', $message = '', $data = '') {
            if ($code !== '') {
                $this->errors[$code][] = $message;
                if ($data !== '') $this->error_data[$code] = $data;
            }
        }
        public function add($code, $message, $data = '') {
            $this->errors[$code][] = $message;
            if ($data !== '') $this->error_data[$code] = $data;
        }
        public function remove($code) {
            unset($this->errors[$code], $this->error_data[$code]);
        }
        public function get_error_codes() { return array_keys($this->errors); }
        public function get_error_code() { $c = $this->get_error_codes(); return $c[0] ?? ''; }
        public function get_error_messages($code = '') {
            if ($code === '') {
                $all = [];
                foreach ($this->errors as $msgs) $all = array_merge($all, $msgs);
                return $all;
            }
            return $this->errors[$code] ?? [];
        }
        public function get_error_message($code = '') {
            if ($code === '') $code = $this->get_error_code();
            return $this->errors[$code][0] ?? '';
        }
        public function has_errors() { return !empty($this->errors); }
    }
}
if (!class_exists('WP_User')) {
    class WP_User {
        public $ID = 1;
        public $roles = [];
        public function __construct($id = 1, $roles = []) { $this->ID = $id; $this->roles = $roles; }
        public function has_cap($cap) { return true; }
    }
}
function is_wp_error($thing) { return $thing instanceof WP_Error; }

$GLOBALS['wp_test_options'] = [
    'permalink_structure' => '/%postname%/',
    'home'                => 'https://example.com',
    'siteurl'             => 'https://example.com',
    'copewp_page_slug'    => 'my-login',
    'copewp_page_redirect'=> '',
    'cope_login_options'  => [],
    'cope_login_security_options' => [],
    'admin_email'         => 'admin@example.com',
];
$GLOBALS['wp_test_transients'] = [];
$GLOBALS['wp_test_actions']    = [];
$GLOBALS['wp_test_filters']    = [];
$GLOBALS['wp_test_errors']     = [];
$GLOBALS['wp_test_posts']      = ['existing-page'];
$GLOBALS['wp_test_logged_in']  = false;
$GLOBALS['wp_test_can_list_users'] = false;
$GLOBALS['wp_test_mails']      = [];
$GLOBALS['wp_test_enqueued_styles'] = [];
$GLOBALS['wp_test_inline_styles']   = [];
$GLOBALS['pagenow'] = 'index.php';

function plugin_dir_path($file) { return rtrim(dirname($file), '/') . '/'; }
function plugin_dir_url($file) { return 'https://example.com/wp-content/plugins/cope-login/'; }
function plugin_basename($file) { return 'cope-login/cope-login.php'; }
function register_activation_hook($file, $cb) { $GLOBALS['wp_test_activation'] = $cb; }
function register_uninstall_hook($file, $cb) { $GLOBALS['wp_test_uninstall'] = $cb; }
function add_action($hook, $cb, $prio = 10, $args = 1) { $GLOBALS['wp_test_actions'][$hook][$prio][] = $cb; }
function add_filter($hook, $cb, $prio = 10, $args = 1) { $GLOBALS['wp_test_filters'][$hook][$prio][] = $cb; }
function remove_filter($hook, $cb, $prio = 10) {
    if (!isset($GLOBALS['wp_test_filters'][$hook][$prio])) return false;
    foreach ($GLOBALS['wp_test_filters'][$hook][$prio] as $idx => $fn) {
        if ($fn === $cb) { unset($GLOBALS['wp_test_filters'][$hook][$prio][$idx]); return true; }
    }
    return false;
}
function remove_action($hook, $cb, $prio = 10) { return remove_filter($hook, $cb, $prio); }
function apply_filters($hook, $value, ...$args) {
    if (!isset($GLOBALS['wp_test_filters'][$hook])) return $value;
    ksort($GLOBALS['wp_test_filters'][$hook]);
    foreach ($GLOBALS['wp_test_filters'][$hook] as $cbs) {
        foreach ($cbs as $cb) $value = $cb($value, ...$args);
    }
    return $value;
}
function do_action($hook, ...$args) {
    if (!isset($GLOBALS['wp_test_actions'][$hook])) return;
    ksort($GLOBALS['wp_test_actions'][$hook]);
    foreach ($GLOBALS['wp_test_actions'][$hook] as $cbs) {
        foreach ($cbs as $cb) $cb(...$args);
    }
}
function get_option($name, $default = false) {
    return array_key_exists($name, $GLOBALS['wp_test_options']) ? $GLOBALS['wp_test_options'][$name] : $default;
}
function add_option($name, $value) {
    if (!array_key_exists($name, $GLOBALS['wp_test_options'])) { $GLOBALS['wp_test_options'][$name] = $value; return true; }
    return false;
}
function update_option($name, $value, $autoload = null) { $GLOBALS['wp_test_options'][$name] = $value; return true; }
function delete_option($name) { unset($GLOBALS['wp_test_options'][$name]); return true; }
function get_transient($key) { return $GLOBALS['wp_test_transients'][$key] ?? false; }
function set_transient($key, $val, $exp = 0) { $GLOBALS['wp_test_transients'][$key] = $val; return true; }
function delete_transient($key) { unset($GLOBALS['wp_test_transients'][$key]); return true; }
function is_multisite() { return false; }
function is_admin() { return false; }
function is_user_logged_in() { return $GLOBALS['wp_test_logged_in']; }
function is_ssl() { return true; }
function wp_doing_ajax() { return false; }
function wp_installing() { return false; }
function current_user_can($cap) {
    if ($cap === 'list_users') return $GLOBALS['wp_test_can_list_users'];
    return true;
}
function is_super_admin() { return true; }
function __($text, $domain = 'default') { return apply_filters('gettext', $text, $text, $domain); }
function esc_html__($text, $domain = 'default') { return htmlspecialchars(__($text, $domain), ENT_QUOTES, 'UTF-8'); }
function esc_attr__($text, $domain = 'default') { return htmlspecialchars(__($text, $domain), ENT_QUOTES, 'UTF-8'); }
function esc_html_e($text, $domain = 'default') { echo esc_html__($text, $domain); }
function esc_attr_e($text, $domain = 'default') { echo esc_attr__($text, $domain); }
function esc_attr($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function esc_html($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function esc_url($s) { return filter_var((string)$s, FILTER_SANITIZE_URL); }
function esc_url_raw($s) { return trim((string)$s); }
function esc_textarea($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function absint($n) { return abs((int)$n); }
function wp_unslash($v) { return is_array($v) ? array_map('wp_unslash', $v) : stripslashes((string)$v); }
function sanitize_text_field($s) { return trim(strip_tags((string)$s)); }
function sanitize_textarea_field($s) { return trim(strip_tags((string)$s)); }
function sanitize_key($k) { return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string)$k)); }
function sanitize_title_with_dashes($s) {
    $s = strtolower(trim((string)$s));
    $s = preg_replace('/[^a-z0-9\-_]+/', '-', $s);
    return trim($s, '-');
}
function sanitize_hex_color($c) {
    $c = trim((string)$c);
    if ($c === '') return '';
    return preg_match('/^#([A-Fa-f0-9]{3}){1,2}$/', $c) ? $c : null;
}
function wp_kses_post($s) { return (string)$s; }
function wp_parse_args($args, $defaults = []) { return array_merge($defaults, (array)$args); }
function wp_parse_url($url, $component = -1) { return parse_url($url, $component); }
function wp_parse_str($str, &$arr) { parse_str((string)$str, $arr); }
function urlencode_deep($value) { return is_array($value) ? array_map('urlencode_deep', $value) : urlencode((string)$value); }
function trailingslashit($s) { return rtrim((string)$s, '/\\') . '/'; }
function untrailingslashit($s) { return rtrim((string)$s, '/\\'); }
function home_url($path = '', $scheme = null) {
    if ('relative' === $scheme) return '/' . ltrim((string)$path, '/');
    return 'https://example.com/' . ltrim((string)$path, '/');
}
function site_url($path = '', $scheme = null) {
    if ('relative' === $scheme) return '/' . ltrim((string)$path, '/');
    return 'https://example.com/' . ltrim((string)$path, '/');
}
function admin_url($path = '') { return 'https://example.com/wp-admin/' . ltrim((string)$path, '/'); }
function add_query_arg($args, $url) {
    $sep = (strpos($url, '?') === false) ? '?' : '&';
    $pairs = [];
    foreach ($args as $k => $v) $pairs[] = $k . '=' . $v;
    return $url . $sep . implode('&', $pairs);
}
function get_bloginfo($show = '') { return 'My WP Site'; }
function get_post_types($args = [], $output = 'names') { return ['post' => 'post', 'page' => 'page', 'attachment' => 'attachment']; }
function get_page_by_path($path, $output = 'OBJECT', $post_types = 'page') {
    return in_array($path, $GLOBALS['wp_test_posts'], true) ? (object)['post_name' => $path] : null;
}
function add_settings_error($setting, $code, $message, $type = 'error') {
    $GLOBALS['wp_test_errors'][$setting][] = ['code' => $code, 'message' => $message, 'type' => $type];
}
function get_settings_errors($setting = '') { return $GLOBALS['wp_test_errors'][$setting] ?? []; }
function wp_enqueue_style($handle, $src = '', $deps = [], $ver = false, $media = 'all') {
    $GLOBALS['wp_test_enqueued_styles'][$handle] = ['src' => $src, 'ver' => $ver];
}
function wp_add_inline_style($handle, $data) {
    $GLOBALS['wp_test_inline_styles'][$handle][] = $data;
}
function wp_salt($scheme = 'auth') { return 'test-salt-secret-key'; }
function is_email($email) { return filter_var($email, FILTER_VALIDATE_EMAIL) !== false; }
function wp_specialchars_decode($str, $quotes = ENT_NOQUOTES) { return htmlspecialchars_decode((string)$str, $quotes); }
function wp_mail($to, $subject, $body) { $GLOBALS['wp_test_mails'][] = compact('to', 'subject', 'body'); return true; }
function rest_authorization_required_code() { return 401; }

require_once dirname(__DIR__) . '/cope-login.php';

$plugin = new Copewp_Admin_Login();
$audit  = new Copewp_Login_Audit();
$sec    = new Copewp_Login_Security($audit);
$admin  = new Copewp_Login_Admin($audit);

$failures = 0;
function assert_eq($actual, $expected, $label) {
    global $failures;
    if ($actual !== $expected) {
        echo "FAIL [$label]: expected " . var_export($expected, true) . ", got " . var_export($actual, true) . "\n";
        $failures++;
    } else {
        echo "PASS [$label]\n";
    }
}

// 1. Activate & Uninstall (including v1.3.0 options)
unset($GLOBALS['wp_test_options']['copewp_page_redirect']);
$plugin->activate();
assert_eq(get_option('copewp_page_redirect'), '', 'activate initializes redirect to empty string');

$GLOBALS['wp_test_options']['copewp_page_slug'] = 'secret';
$GLOBALS['wp_test_options']['copewp_page_redirect'] = 'away';
$GLOBALS['wp_test_options']['cope_login_options'] = ['btn_text' => 'Enter'];
$GLOBALS['wp_test_options']['cope_login_security_options'] = ['enable_rate_limit' => true];
$GLOBALS['wp_test_options']['cope_login_lockouts'] = ['abc' => ['ip' => '1.2.3.4']];
$GLOBALS['wp_test_options']['cope_login_audit_log'] = [['event' => 'success']];
Copewp_Admin_Login::uninstall();
assert_eq(array_key_exists('copewp_page_slug', $GLOBALS['wp_test_options']), false, 'uninstall deletes copewp_page_slug');
assert_eq(array_key_exists('copewp_page_redirect', $GLOBALS['wp_test_options']), false, 'uninstall deletes copewp_page_redirect');
assert_eq(array_key_exists('cope_login_options', $GLOBALS['wp_test_options']), false, 'uninstall deletes cope_login_options');
assert_eq(array_key_exists('cope_login_security_options', $GLOBALS['wp_test_options']), false, 'uninstall deletes cope_login_security_options');
assert_eq(array_key_exists('cope_login_lockouts', $GLOBALS['wp_test_options']), false, 'uninstall deletes cope_login_lockouts');
assert_eq(array_key_exists('cope_login_audit_log', $GLOBALS['wp_test_options']), false, 'uninstall deletes cope_login_audit_log');

// Restore options
$GLOBALS['wp_test_options']['copewp_page_slug'] = 'my-login';
$GLOBALS['wp_test_options']['copewp_page_redirect'] = '';
$GLOBALS['wp_test_options']['permalink_structure'] = '/%postname%/';

// 2. Core URL & Routing
assert_eq($plugin->lostpassword_url('', ''), 'https://example.com/my-login/?action=lostpassword', 'lostpassword_url uses custom login URL');
assert_eq($plugin->filter_wp_login_php('https://example.com/wp-login.php'), 'https://example.com/my-login/', 'filter_wp_login_php rewrites wp-login.php');
assert_eq($plugin->filter_wp_login_php('https://example.com/wp-login.php?action=lostpassword&foo=bar%20baz'), 'https://example.com/my-login/?action=lostpassword&foo=bar+baz', 'filter_wp_login_php preserves query args');
assert_eq($plugin->filter_wp_login_php('https://example.com/how-to-secure-wp-login/'), 'https://example.com/how-to-secure-wp-login/', 'ignores posts containing wp-login in slug');

// 3. Zero third-party fonts & inline CSS
$GLOBALS['wp_test_enqueued_styles'] = [];
$GLOBALS['wp_test_inline_styles']   = [];
$GLOBALS['wp_test_options']['cope_login_options'] = [
    'font_family' => 'modern-sans',
    'logo_url'    => 'https://example.com/logo.png?a=1&b=2',
];
$plugin->login_enqueue_assets();
assert_eq(isset($GLOBALS['wp_test_enqueued_styles']['copewp-login-font']), false, 'no third-party font stylesheet enqueued');
$css_output = $GLOBALS['wp_test_inline_styles']['login'][0] ?? '';
assert_eq(strpos($css_output, 'ui-sans-serif') !== false, true, 'modern-sans applies native system font stack');
assert_eq(strpos($css_output, 'https://example.com/logo.png?a=1&b=2') !== false, true, 'CSS url() preserves query args');
assert_eq(strpos($css_output, '.login .wp-pwd .input { padding-right: 40px !important; }') !== false, true, 'wp-pwd padding included');

// 4. Security: Rate limiting, IP allowlist CIDR & unlock
$GLOBALS['wp_test_options']['cope_login_security_options'] = [
    'enable_rate_limit'   => true,
    'max_attempts'        => 3,
    'attempt_window'      => 15,
    'lockout_duration'    => 30,
    'trust_proxy_headers' => false,
    'ip_allowlist'        => "10.0.0.0/8\n203.0.113.99",
    'notify_on_lockout'   => true,
    'enable_audit_log'    => true,
];
$_SERVER['REMOTE_ADDR'] = '198.51.100.42';
$_SERVER['HTTP_X_FORWARDED_FOR'] = '1.1.1.1';
assert_eq($sec->get_client_ip(), '198.51.100.42', 'ignores untrusted X-Forwarded-For when trust_proxy_headers is false');
assert_eq($sec->is_ip_allowlisted('10.20.30.40'), true, 'CIDR IPv4 allowlist matches 10.0.0.0/8');
assert_eq($sec->is_ip_allowlisted('198.51.100.42'), false, 'non-allowlisted IP returns false');

$sec->record_failed_attempt('attacker');
$sec->record_failed_attempt('attacker');
assert_eq($sec->check_ip_lockout(null, 'attacker', 'pass'), null, 'not locked out before threshold');
$sec->record_failed_attempt('attacker');
$locked = $sec->check_ip_lockout(null, 'attacker', 'pass');
assert_eq(is_wp_error($locked), true, '3rd failure triggers IP lockout');
assert_eq($locked->get_error_code(), 'copewp_locked_out', 'lockout returns expected WP_Error code');
assert_eq(count($GLOBALS['wp_test_mails']), 1, 'lockout triggers 1 admin email');

Copewp_Login_Security::unlock_ip(md5('198.51.100.42'));
assert_eq($sec->check_ip_lockout(null, 'attacker', 'pass'), null, 'unlock_ip clears lockout');

// 5. Security: Anti-enumeration (login errors & REST /wp/v2/users)
$err = new WP_Error('invalid_username', 'Unknown user bob.');
$filtered_err = $sec->filter_wp_login_errors($err, '');
assert_eq($filtered_err->get_error_code(), 'copewp_generic_auth_error', 'replaces invalid_username with generic error');

$GLOBALS['wp_test_can_list_users'] = false;
$req = new class { public function get_route() { return '/wp/v2/users'; } };
$rest_res = $sec->block_rest_users_endpoint(null, null, $req);
assert_eq(is_wp_error($rest_res), true, 'blocks anonymous REST /wp/v2/users');

// 6. Security: Honeypot, Proxy Spoof Protection, & XML-RPC
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST['copewp_hp_email'] = 'bot@spam.test';
$hp_res = $sec->validate_honeypot_login(null, 'user', 'pw');
assert_eq(is_wp_error($hp_res) && $hp_res->get_error_code() === 'copewp_honeypot', true, 'honeypot rejects filled trap field');
unset($_POST['copewp_hp_email']);

$GLOBALS['wp_test_options']['cope_login_security_options']['trust_proxy_headers'] = true;
$_SERVER['REMOTE_ADDR'] = '198.51.100.42';
$_SERVER['HTTP_CF_CONNECTING_IP'] = '10.0.0.1';
unset($_SERVER['HTTP_CF_RAY']);
$_SERVER['HTTP_X_FORWARDED_FOR'] = '203.0.113.55';
assert_eq($sec->get_client_ip(), '203.0.113.55', 'ignores forged CF-Connecting-IP when HTTP_CF_RAY is absent');
$_SERVER['HTTP_CF_RAY'] = '8a1234567890-IAD';
assert_eq($sec->get_client_ip(), '10.0.0.1', 'accepts CF-Connecting-IP when HTTP_CF_RAY is present');
unset($_SERVER['HTTP_CF_RAY'], $_SERVER['HTTP_CF_CONNECTING_IP'], $_SERVER['HTTP_X_FORWARDED_FOR']);
$GLOBALS['wp_test_options']['cope_login_security_options']['trust_proxy_headers'] = false;

define('XMLRPC_REQUEST', true);
$xml_res = $sec->block_xmlrpc_authenticate(null, 'admin', 'pw');
assert_eq(is_wp_error($xml_res) && $xml_res->get_error_code() === 'copewp_xmlrpc_disabled', true, 'blocks XML-RPC authentication');

// 7. Security: Role redirects & Smart Bookmark Cookie
$GLOBALS['wp_test_options']['cope_login_security_options']['role_login_redirects'] = [
    'subscriber' => '/my-account/',
    'editor'     => '//evil.test/phish',
];
$GLOBALS['wp_test_options']['cope_login_security_options']['smart_bookmark_cookie'] = true;
$sub_user = new WP_User(2, ['subscriber']);
$ed_user  = new WP_User(3, ['editor']);
assert_eq($sec->filter_role_login_redirect(admin_url(), '', $sub_user), 'https://example.com/my-account/', 'role login redirect routes subscriber to /my-account/');
assert_eq($sec->filter_role_login_redirect('https://example.com/checkout/', 'https://example.com/checkout/', $sub_user), 'https://example.com/checkout/', 'respects explicit redirect_to when override is false');
assert_eq($sec->filter_role_login_redirect(admin_url(), '', $ed_user), admin_url(), 'rejects protocol-relative // role redirect target');

$_COOKIE[Copewp_Login_Security::BOOKMARK_COOKIE] = hash_hmac('sha256', 'my-login', wp_salt('auth'));
assert_eq(Copewp_Login_Security::has_valid_bookmark_cookie('my-login'), true, 'valid smart bookmark cookie verifies');
assert_eq(Copewp_Login_Security::has_valid_bookmark_cookie('other-slug'), false, 'tampered or mismatched slug cookie fails');

// 8. Audit Log
$audit->clear_logs();
$audit->log('success', 'mike', '127.0.0.1');
$audit->log('failed', 'bot', '198.51.100.1');
assert_eq(count($audit->get_logs('all')), 2, 'audit log records events');
assert_eq(count($audit->get_logs('failed')), 1, 'audit log filters by event type');
$audit->clear_logs();
assert_eq(count($audit->get_logs('all')), 0, 'clear_logs empties audit log');

// 9. Admin security sanitization
$san_sec = $admin->sanitize_security_options([
    'enable_rate_limit' => '1',
    'max_attempts'      => '999',
    'turnstile_theme'   => 'invalid-theme',
    'role_login_redirects' => ['subscriber' => '/portal/'],
]);
assert_eq($san_sec['enable_rate_limit'], true, 'sanitize_security_options casts booleans');
assert_eq($san_sec['max_attempts'], 50, 'sanitize_security_options clamps max_attempts to 50');
assert_eq($san_sec['turnstile_theme'], 'auto', 'sanitize_security_options falls back invalid turnstile theme to auto');
assert_eq($san_sec['role_login_redirects']['subscriber'], '/portal/', 'sanitize_security_options preserves role redirects');

// 10. Sanitization & CSS Injection / PHP 8 compatibility
$san_custom = $admin->sanitize_customization_options([
    'bg_color'        => 'not-a-color',
    'bg_gradient_dir' => 'to bottom); background: red;',
    'font_family'     => 'evil-font',
    'shadow_depth'    => 'huge-shadow',
    'btn_text'        => ['array-payload'],
]);
assert_eq($san_custom['bg_color'], '', 'invalid hex coerces to empty string instead of null');
assert_eq($san_custom['bg_gradient_dir'], 'to bottom', 'bg_gradient_dir enforces allowlist');
assert_eq($san_custom['font_family'], 'system', 'font_family enforces allowlist');
assert_eq($san_custom['shadow_depth'], 'medium', 'shadow_depth enforces allowlist');
assert_eq($san_custom['btn_text'], '', 'non-scalar array input safely falls back to empty string');
assert_eq($admin->sanitize_slug(['bad-array']), 'my-login', 'sanitize_slug rejects non-scalar arrays without TypeError');

$GLOBALS['wp_test_options']['cope_login_options'] = [
    'bg_image_url'    => 'https://example.com/bg.jpg");background:url(evil',
    'bg_gradient_dir' => 'to bottom);}',
    'form_opacity'    => 90,
    'form_bg_color'   => '#bad',
];
$hardened_css = $plugin->build_login_css();
assert_eq(strpos($hardened_css, '");') === false && strpos($hardened_css, 'url("https://example.com/bg.jpgbackground:urlevil")') !== false, true, 'build_login_css strips CSS url() closing delimiters');

echo "\nTotal failures: $failures\n";
exit($failures > 0 ? 1 : 0);
