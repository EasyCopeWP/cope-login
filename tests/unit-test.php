<?php
declare(strict_types=1);

error_reporting(E_ALL);

define('ABSPATH', dirname(__DIR__) . '/');
define('OBJECT', 'OBJECT');
define('MINUTE_IN_SECONDS', 60);
define('HOUR_IN_SECONDS', 3600);
define('DAY_IN_SECONDS', 86400);
define('COOKIEPATH', '/');
define('COOKIE_DOMAIN', '');

if (!class_exists('WP_Error')) {
    class WP_Error
    {
        public $errors = [];
        public $error_data = [];
        public function __construct($code = '', $message = '', $data = '')
        {
            if ($code !== '') {
                $this->errors[$code][] = $message;
                if ($data !== '')
                    $this->error_data[$code] = $data;
            }
        }
        public function add($code, $message, $data = '')
        {
            $this->errors[$code][] = $message;
            if ($data !== '')
                $this->error_data[$code] = $data;
        }
        public function remove($code)
        {
            unset($this->errors[$code], $this->error_data[$code]);
        }
        public function get_error_codes()
        {
            return array_keys($this->errors);
        }
        public function get_error_code()
        {
            $c = $this->get_error_codes();
            return $c[0] ?? '';
        }
        public function get_error_messages($code = '')
        {
            if ($code === '') {
                $all = [];
                foreach ($this->errors as $msgs)
                    $all = array_merge($all, $msgs);
                return $all;
            }
            return $this->errors[$code] ?? [];
        }
        public function get_error_message($code = '')
        {
            if ($code === '')
                $code = $this->get_error_code();
            return $this->errors[$code][0] ?? '';
        }
        public function has_errors()
        {
            return !empty($this->errors);
        }
    }
}
if (!class_exists('WP_User')) {
    class WP_User
    {
        public $ID = 1;
        public $user_login = 'admin';
        public $user_email = 'admin@example.com';
        public $user_pass = '';
        public $display_name = 'Admin';
        public $roles = [];
        public function __construct($id = 1, $roles = [], $login = 'admin', $email = 'admin@example.com')
        {
            $this->ID = $id;
            $this->roles = $roles;
            $this->user_login = $login;
            $this->user_email = $email;
        }
        public function has_cap($cap)
        {
            return true;
        }
    }
}
if (!class_exists('WP_Roles')) {
    class WP_Roles
    {
        public function get_names()
        {
            return [
                'administrator' => 'Administrator',
                'editor' => 'Editor',
                'author' => 'Author',
                'contributor' => 'Contributor',
                'subscriber' => 'Subscriber',
            ];
        }
        public function is_role($role)
        {
            return array_key_exists($role, $this->get_names());
        }
    }
}
if (!class_exists('WP_Session_Tokens')) {
    class WP_Session_Tokens
    {
        public static function get_instance($user_id)
        {
            return new class {
                public function destroy_all()
                {}
            };
        }
    }
}
function is_wp_error($thing)
{
    return $thing instanceof WP_Error;
}

$GLOBALS['wp_test_options'] = [
    'permalink_structure' => '/%postname%/',
    'home' => 'https://example.com',
    'siteurl' => 'https://example.com',
    'copewp_page_slug' => 'my-login',
    'copewp_page_redirect' => '',
    'cope_login_options' => [],
    'cope_login_security_options' => [],
    'admin_email' => 'admin@example.com',
];
$GLOBALS['wp_test_transients'] = [];
$GLOBALS['wp_test_actions'] = [];
$GLOBALS['wp_test_filters'] = [];
$GLOBALS['wp_test_errors'] = [];
$GLOBALS['wp_test_posts'] = ['existing-page'];
$GLOBALS['wp_test_logged_in'] = false;
$GLOBALS['wp_test_can_list_users'] = false;
$GLOBALS['wp_test_mails'] = [];
$GLOBALS['wp_test_enqueued_styles'] = [];
$GLOBALS['wp_test_enqueued_scripts'] = [];
$GLOBALS['wp_test_inline_styles'] = [];
$GLOBALS['wp_test_users'] = [
    1 => new WP_User(1, ['administrator'], 'admin', 'admin@example.com'),
    2 => new WP_User(2, ['subscriber'], 'mike', 'mike@example.com'),
    3 => new WP_User(3, ['editor'], 'editor', 'editor@example.com'),
];
$GLOBALS['wp_test_user_meta'] = [];
$GLOBALS['wp_test_current_uid'] = 0;
$GLOBALS['wp_test_auth_cookie'] = 0;
$GLOBALS['wp_test_next_uid'] = 10;
$GLOBALS['pagenow'] = 'index.php';

function plugin_dir_path($file)
{
    return rtrim(dirname($file), '/') . '/';
}
function plugin_dir_url($file)
{
    return 'https://example.com/wp-content/plugins/cope-login/';
}
function plugin_basename($file)
{
    return 'cope-login/cope-login.php';
}
function register_activation_hook($file, $cb)
{
    $GLOBALS['wp_test_activation'] = $cb;
}
function register_uninstall_hook($file, $cb)
{
    $GLOBALS['wp_test_uninstall'] = $cb;
}
function add_action($hook, $cb, $prio = 10, $args = 1)
{
    $GLOBALS['wp_test_actions'][$hook][$prio][] = $cb;
}
function add_filter($hook, $cb, $prio = 10, $args = 1)
{
    $GLOBALS['wp_test_filters'][$hook][$prio][] = $cb;
}
function remove_filter($hook, $cb, $prio = 10)
{
    if (!isset($GLOBALS['wp_test_filters'][$hook][$prio]))
        return false;
    foreach ($GLOBALS['wp_test_filters'][$hook][$prio] as $idx => $fn) {
        if ($fn === $cb) {
            unset($GLOBALS['wp_test_filters'][$hook][$prio][$idx]);
            return true;
        }
    }
    return false;
}
function remove_action($hook, $cb, $prio = 10)
{
    return remove_filter($hook, $cb, $prio);
}
function apply_filters($hook, $value, ...$args)
{
    if (!isset($GLOBALS['wp_test_filters'][$hook]))
        return $value;
    ksort($GLOBALS['wp_test_filters'][$hook]);
    foreach ($GLOBALS['wp_test_filters'][$hook] as $cbs) {
        foreach ($cbs as $cb)
            $value = $cb($value, ...$args);
    }
    return $value;
}
function do_action($hook, ...$args)
{
    if (!isset($GLOBALS['wp_test_actions'][$hook]))
        return;
    ksort($GLOBALS['wp_test_actions'][$hook]);
    foreach ($GLOBALS['wp_test_actions'][$hook] as $cbs) {
        foreach ($cbs as $cb)
            $cb(...$args);
    }
}
function get_option($name, $default = false)
{
    return array_key_exists($name, $GLOBALS['wp_test_options']) ? $GLOBALS['wp_test_options'][$name] : $default;
}
function add_option($name, $value)
{
    if (!array_key_exists($name, $GLOBALS['wp_test_options'])) {
        $GLOBALS['wp_test_options'][$name] = $value;
        return true;
    }
    return false;
}
function update_option($name, $value, $autoload = null)
{
    $GLOBALS['wp_test_options'][$name] = $value;
    return true;
}
function delete_option($name)
{
    unset($GLOBALS['wp_test_options'][$name]);
    return true;
}
function get_transient($key)
{
    return $GLOBALS['wp_test_transients'][$key] ?? false;
}
function set_transient($key, $val, $exp = 0)
{
    $GLOBALS['wp_test_transients'][$key] = $val;
    return true;
}
function delete_transient($key)
{
    unset($GLOBALS['wp_test_transients'][$key]);
    return true;
}
function is_multisite()
{
    return false;
}
function is_admin()
{
    return false;
}
function is_user_logged_in()
{
    return $GLOBALS['wp_test_logged_in'];
}
function is_ssl()
{
    return true;
}
function wp_doing_ajax()
{
    return false;
}
function wp_installing()
{
    return false;
}
function current_user_can($cap)
{
    if ($cap === 'list_users')
        return $GLOBALS['wp_test_can_list_users'];
    return true;
}
function is_super_admin()
{
    return true;
}
function __($text, $domain = 'default')
{
    return apply_filters('gettext', $text, $text, $domain);
}
function esc_html__($text, $domain = 'default')
{
    return htmlspecialchars(__($text, $domain), ENT_QUOTES, 'UTF-8');
}
function esc_attr__($text, $domain = 'default')
{
    return htmlspecialchars(__($text, $domain), ENT_QUOTES, 'UTF-8');
}
function esc_html_e($text, $domain = 'default')
{
    echo esc_html__($text, $domain);
}
function esc_attr_e($text, $domain = 'default')
{
    echo esc_attr__($text, $domain);
}
function esc_attr($s)
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}
function esc_html($s)
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}
function esc_url($s)
{
    return filter_var((string) $s, FILTER_SANITIZE_URL);
}
function esc_url_raw($s)
{
    return trim((string) $s);
}
function esc_textarea($s)
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}
function absint($n)
{
    return abs((int) $n);
}
function wp_unslash($v)
{
    return is_array($v) ? array_map('wp_unslash', $v) : stripslashes((string) $v);
}
function sanitize_text_field($s)
{
    return trim(strip_tags((string) $s));
}
function sanitize_textarea_field($s)
{
    return trim(strip_tags((string) $s));
}
function sanitize_key($k)
{
    return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $k));
}
function sanitize_title_with_dashes($s)
{
    $s = strtolower(trim((string) $s));
    $s = preg_replace('/[^a-z0-9\-_]+/', '-', $s);
    return trim($s, '-');
}
function sanitize_hex_color($c)
{
    $c = trim((string) $c);
    if ($c === '')
        return '';
    return preg_match('/^#([A-Fa-f0-9]{3}){1,2}$/', $c) ? $c : null;
}
function wp_kses_post($s)
{
    return (string) $s;
}
function wp_parse_args($args, $defaults = [])
{
    return array_merge($defaults, (array) $args);
}
function wp_parse_url($url, $component = -1)
{
    return parse_url($url, $component);
}
function wp_parse_str($str, &$arr)
{
    parse_str((string) $str, $arr);
}
function urlencode_deep($value)
{
    return is_array($value) ? array_map('urlencode_deep', $value) : urlencode((string) $value);
}
function trailingslashit($s)
{
    return rtrim((string) $s, '/\\') . '/';
}
function untrailingslashit($s)
{
    return rtrim((string) $s, '/\\');
}
function home_url($path = '', $scheme = null)
{
    if ('relative' === $scheme)
        return '/' . ltrim((string) $path, '/');
    return 'https://example.com/' . ltrim((string) $path, '/');
}
function site_url($path = '', $scheme = null)
{
    if ('relative' === $scheme)
        return '/' . ltrim((string) $path, '/');
    return 'https://example.com/' . ltrim((string) $path, '/');
}
function admin_url($path = '')
{
    return 'https://example.com/wp-admin/' . ltrim((string) $path, '/');
}
function add_query_arg($args, $url)
{
    $sep = (strpos($url, '?') === false) ? '?' : '&';
    $pairs = [];
    foreach ($args as $k => $v)
        $pairs[] = $k . '=' . $v;
    return $url . $sep . implode('&', $pairs);
}
function get_bloginfo($show = '')
{
    return 'My WP Site';
}
function get_post_types($args = [], $output = 'names')
{
    return ['post' => 'post', 'page' => 'page', 'attachment' => 'attachment'];
}
function get_page_by_path($path, $output = 'OBJECT', $post_types = 'page')
{
    return in_array($path, $GLOBALS['wp_test_posts'], true) ? (object) ['post_name' => $path] : null;
}
function add_settings_error($setting, $code, $message, $type = 'error')
{
    $GLOBALS['wp_test_errors'][$setting][] = ['code' => $code, 'message' => $message, 'type' => $type];
}
function get_settings_errors($setting = '')
{
    return $GLOBALS['wp_test_errors'][$setting] ?? [];
}
function wp_enqueue_style($handle, $src = '', $deps = [], $ver = false, $media = 'all')
{
    $GLOBALS['wp_test_enqueued_styles'][$handle] = ['src' => $src, 'ver' => $ver];
}
function wp_add_inline_style($handle, $data)
{
    $GLOBALS['wp_test_inline_styles'][$handle][] = $data;
}
function wp_salt($scheme = 'auth')
{
    return 'test-salt-secret-key';
}
function is_email($email)
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}
function wp_specialchars_decode($str, $quotes = ENT_NOQUOTES)
{
    return htmlspecialchars_decode((string) $str, $quotes);
}
function wp_mail($to, $subject, $body)
{
    $GLOBALS['wp_test_mails'][] = compact('to', 'subject', 'body');
    return true;
}
function rest_authorization_required_code()
{
    return 401;
}
function wp_roles()
{
    return new WP_Roles();
}
function sanitize_email($e)
{
    $e = trim((string) $e);
    return filter_var($e, FILTER_VALIDATE_EMAIL) ? $e : '';
}
function sanitize_user($u, $strict = false)
{
    return preg_replace('/[^a-zA-Z0-9_\-\.@]/', '', (string) $u);
}
function is_email_address_unsafe($e)
{
    return false;
}
function wp_rand($min = 0, $max = 0)
{
    return random_int((int) $min, (int) $max);
}
function wp_generate_password($len = 12, $special = true, $extra = false)
{
    return substr(bin2hex(random_bytes((int) ceil($len / 2) + 4)), 0, $len);
}
function wp_hash_password($pw)
{
    return password_hash((string) $pw, PASSWORD_DEFAULT);
}
function wp_check_password($pw, $hash, $uid = '')
{
    return password_verify((string) $pw, (string) $hash);
}
function get_userdata($uid)
{
    return $GLOBALS['wp_test_users'][(int) $uid] ?? false;
}
function get_user_by($field, $value)
{
    foreach ($GLOBALS['wp_test_users'] as $u) {
        if ($field === 'id' || $field === 'ID') {
            if ((int) $u->ID === (int) $value)
                return $u;
        } elseif ($field === 'login') {
            if ($u->user_login === (string) $value)
                return $u;
        } elseif ($field === 'email') {
            if (strtolower($u->user_email) === strtolower((string) $value))
                return $u;
        } elseif ($field === 'slug') {
            if ($u->user_login === (string) $value)
                return $u;
        }
    }
    return false;
}
function email_exists($email)
{
    $u = get_user_by('email', $email);
    return $u ? $u->ID : false;
}
function username_exists($login)
{
    $u = get_user_by('login', $login);
    return $u ? $u->ID : false;
}
function wp_insert_user($data)
{
    $id = $GLOBALS['wp_test_next_uid']++;
    $role = !empty($data['role']) ? [$data['role']] : ['subscriber'];
    $u = new WP_User($id, $role, $data['user_login'] ?? ('user' . $id), $data['user_email'] ?? ('user' . $id . '@example.com'));
    if (!empty($data['display_name']))
        $u->display_name = $data['display_name'];
    if (!empty($data['user_pass']))
        $u->user_pass = wp_hash_password($data['user_pass']);
    $GLOBALS['wp_test_users'][$id] = $u;
    return $id;
}
function wp_update_user($data)
{
    $id = (int) ($data['ID'] ?? 0);
    if (!isset($GLOBALS['wp_test_users'][$id]))
        return new WP_Error('invalid_user', 'No user');
    if (isset($data['user_pass']))
        $GLOBALS['wp_test_users'][$id]->user_pass = wp_hash_password($data['user_pass']);
    return $id;
}
function wp_delete_user($id, $reassign = null)
{
    unset($GLOBALS['wp_test_users'][(int) $id], $GLOBALS['wp_test_user_meta'][(int) $id]);
    return true;
}
function get_user_meta($uid, $key = '', $single = false)
{
    $meta = $GLOBALS['wp_test_user_meta'][(int) $uid][$key] ?? null;
    if ($meta === null)
        return $single ? '' : [];
    return $single ? $meta : [$meta];
}
function update_user_meta($uid, $key, $val)
{
    $GLOBALS['wp_test_user_meta'][(int) $uid][$key] = $val;
    return true;
}
function delete_user_meta($uid, $key)
{
    unset($GLOBALS['wp_test_user_meta'][(int) $uid][$key]);
    return true;
}
function get_users($args = [])
{
    $out = [];
    foreach ($GLOBALS['wp_test_users'] as $u) {
        if (!empty($args['meta_key'])) {
            if (!isset($GLOBALS['wp_test_user_meta'][$u->ID][$args['meta_key']]))
                continue;
        }
        $out[] = (!empty($args['fields']) && $args['fields'] === 'ID') ? $u->ID : $u;
    }
    return $out;
}
function wp_set_current_user($id, $name = '')
{
    $GLOBALS['wp_test_current_uid'] = (int) $id;
    $GLOBALS['wp_test_logged_in'] = ($id > 0);
    return get_userdata($id);
}
function get_current_user_id() { return $GLOBALS['wp_test_current_uid']; }
function wp_logout() {
    $GLOBALS['wp_test_current_uid'] = 0;
    $GLOBALS['wp_test_logged_in'] = false;
    $GLOBALS['wp_test_auth_cookie'] = 0;
}
function wp_set_auth_cookie($user_id, $remember = false, $secure = '', $token = '')
{
    $GLOBALS['wp_test_auth_cookie'] = (int) $user_id;
}
function wp_create_nonce($action = -1)
{
    return 'nonce-' . $action;
}
function wp_enqueue_script($handle, $src = '', $deps = [], $ver = false, $in_footer = false)
{
    $GLOBALS['wp_test_enqueued_scripts'][$handle] = ['src' => $src, 'ver' => $ver];
}
function wp_localize_script($handle, $obj, $l10n)
{
}
function wp_date($format, $timestamp = null, $timezone = null)
{
    return gmdate($format, $timestamp ?? time());
}
function wp_json_encode($data, $flags = 0, $depth = 512)
{
    return json_encode($data, $flags, $depth);
}
function wp_die($message = '', $title = '', $args = [])
{
    throw new RuntimeException((string) $message);
}

require_once dirname(__DIR__) . '/cope-login.php';

$plugin = new Copewp_Admin_Login();
$audit = new Copewp_Login_Audit();
$sec = new Copewp_Login_Security($audit);
$admin = new Copewp_Login_Admin($audit);

$failures = 0;
function assert_eq($actual, $expected, $label)
{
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
$GLOBALS['wp_test_options']['cope_login_temp_links'] = ['tl1' => ['label' => 'tmp']];
$GLOBALS['wp_test_options']['cope_login_temp_stats'] = ['total_created' => 2];
$GLOBALS['wp_test_options']['cope_login_passkey_index'] = ['cred' => 1];
Copewp_Admin_Login::uninstall();
assert_eq(array_key_exists('copewp_page_slug', $GLOBALS['wp_test_options']), false, 'uninstall deletes copewp_page_slug');
assert_eq(array_key_exists('copewp_page_redirect', $GLOBALS['wp_test_options']), false, 'uninstall deletes copewp_page_redirect');
assert_eq(array_key_exists('cope_login_options', $GLOBALS['wp_test_options']), false, 'uninstall deletes cope_login_options');
assert_eq(array_key_exists('cope_login_security_options', $GLOBALS['wp_test_options']), false, 'uninstall deletes cope_login_security_options');
assert_eq(array_key_exists('cope_login_lockouts', $GLOBALS['wp_test_options']), false, 'uninstall deletes cope_login_lockouts');
assert_eq(array_key_exists('cope_login_audit_log', $GLOBALS['wp_test_options']), false, 'uninstall deletes cope_login_audit_log');
assert_eq(array_key_exists('cope_login_temp_links', $GLOBALS['wp_test_options']), false, 'uninstall deletes cope_login_temp_links');
assert_eq(array_key_exists('cope_login_temp_stats', $GLOBALS['wp_test_options']), false, 'uninstall deletes cope_login_temp_stats');
assert_eq(array_key_exists('cope_login_passkey_index', $GLOBALS['wp_test_options']), false, 'uninstall deletes cope_login_passkey_index');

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
$GLOBALS['wp_test_inline_styles'] = [];
$GLOBALS['wp_test_options']['cope_login_options'] = [
    'font_family' => 'modern-sans',
    'logo_url' => 'https://example.com/logo.png?a=1&b=2',
];
$plugin->login_enqueue_assets();
assert_eq(isset($GLOBALS['wp_test_enqueued_styles']['copewp-login-font']), false, 'no third-party font stylesheet enqueued');
$css_output = $GLOBALS['wp_test_inline_styles']['login'][0] ?? '';
assert_eq(strpos($css_output, 'ui-sans-serif') !== false, true, 'modern-sans applies native system font stack');
assert_eq(strpos($css_output, 'https://example.com/logo.png?a=1&b=2') !== false, true, 'CSS url() preserves query args');
assert_eq(strpos($css_output, '.login .wp-pwd .input { padding-right: 40px !important; }') !== false, true, 'wp-pwd padding included');

// 4. Security: Rate limiting, IP allowlist CIDR & unlock
$GLOBALS['wp_test_options']['cope_login_security_options'] = [
    'enable_rate_limit' => true,
    'max_attempts' => 3,
    'attempt_window' => 15,
    'lockout_duration' => 30,
    'trust_proxy_headers' => false,
    'ip_allowlist' => "10.0.0.0/8\n203.0.113.99",
    'notify_on_lockout' => true,
    'enable_audit_log' => true,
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
$req = new class {
    public function get_route()
    {
        return '/wp/v2/users'; }
};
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

// 7. Security: Role redirects & Smart Bookmark Cookie
$GLOBALS['wp_test_options']['cope_login_security_options']['role_login_redirects'] = [
    'subscriber' => '/my-account/',
    'editor' => '//evil.test/phish',
];
$GLOBALS['wp_test_options']['cope_login_security_options']['smart_bookmark_cookie'] = true;
$sub_user = new WP_User(2, ['subscriber']);
$ed_user = new WP_User(3, ['editor']);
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

// 8b. Admin Plugin Row Meta Documentation Links
$row_links_match = $admin->plugin_row_meta([], plugin_basename(dirname(__DIR__) . '/cope-login.php'));
assert_eq(count($row_links_match), 2, 'plugin_row_meta appends Documentation and Support links for cope-login');
assert_eq(strpos($row_links_match[0], 'https://easycopewp.github.io/cope-login/') !== false, true, 'plugin_row_meta links to official documentation');
assert_eq(count($admin->plugin_row_meta([], 'other-plugin/other-plugin.php')), 0, 'plugin_row_meta ignores unrelated plugins');

// 9. Admin security sanitization
$san_sec = $admin->sanitize_security_options([
    'enable_rate_limit' => '1',
    'max_attempts' => '999',
    'turnstile_theme' => 'invalid-theme',
    'role_login_redirects' => ['subscriber' => '/portal/'],
    'enable_magic_login' => '1',
    'magic_link_ttl' => '120',
    'enable_passkeys' => '1',
    'passkey_required_roles' => ['administrator', 'nonexistent_role'],
]);
assert_eq($san_sec['enable_rate_limit'], true, 'sanitize_security_options casts booleans');
assert_eq($san_sec['max_attempts'], 50, 'sanitize_security_options clamps max_attempts to 50');
assert_eq($san_sec['turnstile_theme'], 'auto', 'sanitize_security_options falls back invalid turnstile theme to auto');
assert_eq($san_sec['role_login_redirects']['subscriber'], '/portal/', 'sanitize_security_options preserves role redirects');
assert_eq($san_sec['enable_magic_login'], true, 'sanitize_security_options saves enable_magic_login');
assert_eq($san_sec['magic_link_ttl'], 60, 'sanitize_security_options clamps magic_link_ttl to 60');
assert_eq($san_sec['enable_passkeys'], true, 'sanitize_security_options saves enable_passkeys');
assert_eq($san_sec['passkey_required_roles'], ['administrator'], 'sanitize_security_options filters passkey_required_roles to valid roles');

// 10. Sanitization & CSS Injection / PHP 8 compatibility
$san_custom = $admin->sanitize_customization_options([
    'bg_color' => 'not-a-color',
    'bg_gradient_dir' => 'to bottom); background: red;',
    'font_family' => 'evil-font',
    'shadow_depth' => 'huge-shadow',
    'btn_text' => ['array-payload'],
]);
assert_eq($san_custom['bg_color'], '', 'invalid hex coerces to empty string instead of null');
assert_eq($san_custom['bg_gradient_dir'], 'to bottom', 'bg_gradient_dir enforces allowlist');
assert_eq($san_custom['font_family'], 'system', 'font_family enforces allowlist');
assert_eq($san_custom['shadow_depth'], 'medium', 'shadow_depth enforces allowlist');
assert_eq($san_custom['btn_text'], '', 'non-scalar array input safely falls back to empty string');
assert_eq($admin->sanitize_slug(['bad-array']), 'my-login', 'sanitize_slug rejects non-scalar arrays without TypeError');

$GLOBALS['wp_test_options']['cope_login_options'] = [
    'bg_image_url' => 'https://example.com/bg.jpg");background:url(evil',
    'bg_gradient_dir' => 'to bottom);}',
    'form_opacity' => 90,
    'form_bg_color' => '#bad',
];
$hardened_css = $plugin->build_login_css();
assert_eq(strpos($hardened_css, '");') === false && strpos($hardened_css, 'url("https://example.com/bg.jpgbackground:urlevil")') !== false, true, 'build_login_css strips CSS url() closing delimiters');

// 11. v1.4.0: Magic Login & Temporary Access Links
$GLOBALS['wp_test_options']['cope_login_security_options'] = [
    'enable_magic_login' => true,
    'magic_link_ttl' => 15,
    'enable_passkeys' => true,
    'enable_audit_log' => true,
];
$magic = new Copewp_Login_Magic($audit, $sec);
$GLOBALS['wp_test_mails'] = [];
$GLOBALS['wp_test_transients'] = [];
$_SERVER['REMOTE_ADDR'] = '198.51.100.77';

// Dispatch returns generic true for both unknown and existing users (anti-enumeration), but only emails existing user.
$magic->dispatch_magic_login_email('nobody@example.com', '198.51.100.77', Copewp_Login_Security::get_options());
assert_eq(count($GLOBALS['wp_test_mails']), 0, 'magic login does not send email to nonexistent account');

$magic->dispatch_magic_login_email('mike@example.com', '198.51.100.77', Copewp_Login_Security::get_options());
assert_eq(count($GLOBALS['wp_test_mails']), 1, 'magic login sends email to existing user');
$magic_body = $GLOBALS['wp_test_mails'][0]['body'];
preg_match('/copewp_magic_uid=(\d+)&copewp_magic_token=([a-f0-9]+)/i', $magic_body, $m_match);
assert_eq(!empty($m_match[1]) && !empty($m_match[2]), true, 'magic login email contains valid token query params');

// Token verification succeeds once and logs in, then fails on replay.
$GLOBALS['wp_test_auth_cookie'] = 0;
$magic_res = $magic->process_magic_token((int) $m_match[1], $m_match[2]);
assert_eq($magic_res, true, 'valid magic login token verifies and authenticates user');
assert_eq($GLOBALS['wp_test_auth_cookie'], 2, 'magic login sets auth cookie for matched user');
$magic_replay = $magic->process_magic_token((int) $m_match[1], $m_match[2]);
assert_eq($magic_replay, false, 'magic login token cannot be replayed');

// Temporary Access Links (max 48h / 2 days lifetime, 1–3 max uses, creator tracking)
delete_option(Copewp_Login_Magic::TEMP_STATS_OPTION);
wp_set_current_user(1);
$temp_created = $magic->create_temp_link('Agency Support', 'editor', 168, 0);
assert_eq(!is_wp_error($temp_created) && !empty($temp_created['link_id']) && !empty($temp_created['url']), true, 'create_temp_link creates temporary user and link');
assert_eq($temp_created['hours'], 48, 'create_temp_link caps expiration lifetime at 48 hours (2 days max)');
assert_eq($temp_created['max_uses'], 1, 'create_temp_link forces minimum 1-use limit (never unlimited)');
assert_eq($temp_created['created_by_login'], 'admin', 'create_temp_link records creator username');
assert_eq($temp_created['total_created'], 1, 'create_temp_link increments cumulative creation counter');

$temp_capped = $magic->create_temp_link('Second Contractor', 'editor', 24, 99);
assert_eq($temp_capped['max_uses'], 3, 'create_temp_link caps max_uses at 3');
$t_stats = Copewp_Login_Magic::get_temp_stats();
assert_eq($t_stats['total_created'], 2, 'get_temp_stats returns total created count across creations');
assert_eq($t_stats['by_user']['admin'], 2, 'get_temp_stats tracks creation count per creator');
assert_eq(count($t_stats['history']), 2, 'get_temp_stats stores creation history log');
$magic->revoke_temp_link($temp_capped['link_id']);
wp_set_current_user(0);
$temp_links_map = $magic->get_temp_links();
$temp_uid = (int) ($temp_links_map[$temp_created['link_id']]['user_id'] ?? 0);
assert_eq($temp_uid > 0, true, 'temporary link record maps to valid user_id');
preg_match('/copewp_temp_id=([a-z0-9_]+)&copewp_temp_token=([a-f0-9]+)/i', $temp_created['url'], $t_match);
assert_eq(!empty($t_match[1]) && !empty($t_match[2]), true, 'temporary link URL contains link id and raw token');

// Password & Magic/App-Password/Reset Lockdown on Temporary Accounts:
$temp_user_obj = get_userdata($temp_uid);
$pw_block = $magic->block_expired_temp_user_password_login($temp_user_obj, $temp_user_obj->user_login, 'anypass');
assert_eq(is_wp_error($pw_block), true, 'temporary user account cannot sign in with username + password');
$email_pw_block = $magic->block_expired_temp_user_password_login(null, $temp_user_obj->user_email, 'anypass');
assert_eq(is_wp_error($email_pw_block), true, 'temporary user account cannot sign in with email + password');
assert_eq($magic->block_temp_user_password_reset(true, $temp_uid), false, 'temporary user account cannot trigger password reset');
assert_eq($magic->block_temp_user_password_fields(true, $temp_user_obj), false, 'temporary user account cannot access password fields');
assert_eq($magic->block_temp_user_app_passwords(true, $temp_user_obj), false, 'temporary user account cannot use application passwords');
$GLOBALS['wp_test_mails'] = [];
$temp_magic_sent = $magic->dispatch_magic_login_email($temp_user_obj->user_login, '198.51.100.77', Copewp_Login_Security::get_options());
assert_eq($temp_magic_sent, false, 'magic login refuses to email temporary access account');
assert_eq(count($GLOBALS['wp_test_mails']), 0, 'no magic email sent to temporary account');

// Single-use temp link works once then expires/blocks 2nd use.
$GLOBALS['wp_test_auth_cookie'] = 0;
$t_ok = $magic->process_temp_link_token($t_match[1], $t_match[2]);
assert_eq($t_ok, true, 'valid temporary link logs in user');
assert_eq($GLOBALS['wp_test_auth_cookie'], $temp_uid, 'temp link sets auth cookie for temp user');
$t_second = $magic->process_temp_link_token($t_match[1], $t_match[2]);
assert_eq($t_second, false, 'exhausted 1-use temporary link rejects second login');

// Hard expiry terminates active temp session immediately.
$temp_exp = $magic->create_temp_link('Expiring Temp', 'editor', 24, 0);
$exp_map = $magic->get_temp_links();
$exp_uid = (int)$exp_map[$temp_exp['link_id']]['user_id'];
$exp_map[$temp_exp['link_id']]['expires'] = time() - 60;
update_option(Copewp_Login_Magic::TEMP_LINKS_OPTION, $exp_map);
wp_set_current_user($exp_uid);
$magic->enforce_active_temp_session();
assert_eq(is_user_logged_in(), false, 'expired temporary user session is logged out immediately');
assert_eq(get_userdata($exp_uid), false, 'expired temporary user account is deleted automatically');

// 12. v1.4.0: WebAuthn Passkeys CBOR + ES256 OpenSSL + Recovery Codes + Role Policy
$passkeys = new Copewp_Login_Passkeys($audit, $sec);

// Generate real EC P-256 keypair (skip gracefully only if OpenSSL EC unsupported in ancient build)
$ec_key = function_exists('openssl_pkey_new') ? @openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]) : false;
if ($ec_key) {
    $ec_details = openssl_pkey_get_details($ec_key);
    $ec_x = str_pad($ec_details['ec']['x'], 32, "\x00", STR_PAD_LEFT);
    $ec_y = str_pad($ec_details['ec']['y'], 32, "\x00", STR_PAD_LEFT);
    $b64u = static function ($bin) {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    };

    // COSE EC2 map: {1: 2, 3: -7, -1: 1, -2: x, -3: y}
    $cose_key = "\xa5\x01\x02\x03\x26\x20\x01\x21\x58\x20" . $ec_x . "\x22\x58\x20" . $ec_y;
    $cred_raw = random_bytes(16);
    $cred_b64 = $b64u($cred_raw);
    $rp_hash = hash('sha256', 'example.com', true);
    $reg_auth = $rp_hash . "\x45" . pack('N', 1) . str_repeat("\x00", 16) . pack('n', strlen($cred_raw)) . $cred_raw . $cose_key;
    $att_obj = "\xa3\x63fmt\x64none\x68authData\x59" . pack('n', strlen($reg_auth)) . $reg_auth . "\x67attStmt\xa0";

    $reg_chal = random_bytes(32);
    $reg_cid = 'chalreg1';
    set_transient(
        'copewp_wa_' . $reg_cid,
        ['challenge' => $b64u($reg_chal), 'user_id' => 1, 'mode' => 'register'],
        300
    );
    $reg_client = wp_json_encode([
        'type' => 'webauthn.create',
        'challenge' => $b64u($reg_chal),
        'origin' => 'https://example.com',
    ]);
    $reg_res = $passkeys->verify_registration_payload(1, $reg_cid, $b64u($reg_client), $b64u($att_obj), 'Test MacBook');
    assert_eq(!is_wp_error($reg_res) && !empty($reg_res['credential_id']), true, 'verify_registration_payload verifies CBOR ES256 attestation');

    // Valid assertion
    $auth_chal = random_bytes(32);
    $auth_cid = 'chalauth1';
    set_transient(
        'copewp_wa_' . $auth_cid,
        ['challenge' => $b64u($auth_chal), 'mode' => 'assert'],
        300
    );
    $auth_client = wp_json_encode([
        'type' => 'webauthn.get',
        'challenge' => $b64u($auth_chal),
        'origin' => 'https://example.com',
    ]);
    $assert_auth_data = $rp_hash . "\x05" . pack('N', 2);
    $sig_payload = $assert_auth_data . hash('sha256', $auth_client, true);
    openssl_sign($sig_payload, $der_sig, $ec_key, OPENSSL_ALGO_SHA256);

    $auth_user = $passkeys->verify_assertion_payload($auth_cid, $cred_b64, $b64u($auth_client), $b64u($assert_auth_data), $b64u($der_sig));
    assert_eq($auth_user instanceof WP_User && (int) $auth_user->ID === 1, true, 'verify_assertion_payload authenticates user via ES256 signature');

    // Clone/replay detection: signCount rollback (signCount = 1 <= stored 2)
    $auth_cid2 = 'chalauth2';
    set_transient(
        'copewp_wa_' . $auth_cid2,
        ['challenge' => $b64u($auth_chal), 'mode' => 'assert'],
        300
    );
    $rollback_data = $rp_hash . "\x05" . pack('N', 1);
    openssl_sign($rollback_data . hash('sha256', $auth_client, true), $der_sig2, $ec_key, OPENSSL_ALGO_SHA256);
    $rollback_res = $passkeys->verify_assertion_payload($auth_cid2, $cred_b64, $b64u($auth_client), $b64u($rollback_data), $b64u($der_sig2));
    assert_eq(is_wp_error($rollback_res) && $rollback_res->get_error_code() === 'cloned_authenticator', true, 'signCount rollback triggers cloned authenticator rejection');

    // Recovery codes & role policy
    $codes = $passkeys->generate_and_store_recovery_codes(1);
    assert_eq(count($codes), 8, 'generates 8 recovery codes');
    assert_eq($passkeys->verify_recovery_code(1, $codes[0]), true, 'valid recovery code verifies once');
    assert_eq($passkeys->verify_recovery_code(1, strtolower(str_replace('-', ' ', $codes[1]))), true, 'normalizes lowercase/space recovery code formatting');
    assert_eq($passkeys->verify_recovery_code(1, $codes[0]), false, 'consumed recovery code cannot be reused');

    $GLOBALS['wp_test_options']['cope_login_security_options']['passkey_required_roles'] = ['administrator'];
    $enforced = $passkeys->enforce_role_passkey_policy($GLOBALS['wp_test_users'][1], 'admin', 'pw');
    assert_eq(is_wp_error($enforced) && $enforced->get_error_code() === 'copewp_passkey_required', true, 'blocks password login when role mandates enrolled passkey');

    $sub_allowed = $passkeys->enforce_role_passkey_policy($GLOBALS['wp_test_users'][2], 'mike', 'pw');
    assert_eq($sub_allowed instanceof WP_User, true, 'does not block password login for non-enforced roles');

    $passkeys->reset_user_credentials(1);
    $after_reset = $passkeys->enforce_role_passkey_policy($GLOBALS['wp_test_users'][1], 'admin', 'pw');
    assert_eq($after_reset instanceof WP_User, true, 'allows password login gracefully after reset-passkeys clears credentials');
}

// 13. XML-RPC guard (run last so XMLRPC_REQUEST constant does not bypass Passkey policy check above)
define('XMLRPC_REQUEST', true);
$xml_res = $sec->block_xmlrpc_authenticate(null, 'admin', 'pw');
assert_eq(is_wp_error($xml_res) && $xml_res->get_error_code() === 'copewp_xmlrpc_disabled', true, 'blocks XML-RPC authentication');

echo "\nTotal failures: $failures\n";
exit($failures > 0 ? 1 : 0);
