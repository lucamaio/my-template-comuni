<?php
/** Test CLI: one fresh PHP process per simulated native login request. */
if (PHP_SAPI !== 'cli') { exit; }
define('ABSPATH', __DIR__);
define('MINUTE_IN_SECONDS', 60);
define('HOUR_IN_SECONDS', 3600);
$case = $argv[1] ?? '';
if ($case === 'disabled') { define('PSR_LOGIN_CAPTCHA_ENABLED', false); }
if ($case === 'cli') { define('WP_CLI', true); }
class WP_Error {
    public $code;
    public function __construct($code, $message) { $this->code = $code; }
}
class WP_User { public $ID = 2; }
function is_wp_error($u) { return $u instanceof WP_Error; }
function wp_salt($s) { return 'captcha-test-only'; }
function esc_attr($s) { return htmlspecialchars($s, ENT_QUOTES); }
function did_action($s) { return !empty($GLOBALS['resolved']) && $s === 'login_form_login'; }
function add_filter($hook, $cb, $p = 10, $n = 1) {
    $GLOBALS['hooks'][$hook][$p][is_string($cb) ? $cb : spl_object_hash($cb)] = [$cb, $n];
}
function remove_filter($hook, $cb, $p = 10) { unset($GLOBALS['hooks'][$hook][$p][$cb]); }
function add_action(...$args) {}
function remove_action(...$args) {}
function get_transient($k) { return $GLOBALS['transients'][$k] ?? false; }
function set_transient($k, $v, $ttl) {
    if ($GLOBALS['case'] === 'storage') { return false; }
    $GLOBALS['writes']++;
    $GLOBALS['transients'][$k] = $v;
    return true;
}
function psr_geo_decision() { return ['blocked' => false]; }
function psr_geo_public_ip() { return ''; }
function check($ok, $msg) { if (!$ok) { fwrite(STDERR, "FAIL $msg\n"); exit(1); } }
$GLOBALS['writes'] = 0;
require dirname(__DIR__) . '/inc/psr-login-security.php';
if ($case !== 'v1') { require dirname(__DIR__) . '/inc/psr-captcha-upgrade.php'; }
$_SERVER['SCRIPT_NAME'] = '/wp-login.php';
$_SERVER['REQUEST_METHOD'] = 'POST';
$_REQUEST = ['action'=>'login'];
if ($case === 'resolved') { $_REQUEST['action'] = 'unrecognized'; $GLOBALS['resolved'] = true; }
if ($case === 'otp') { $_REQUEST['action'] = 'psr_mfa'; }
if ($case === 'reset') { $_REQUEST['action'] = 'resetpass'; }
if ($case === 'logout') { $_REQUEST['action'] = 'logout'; }
if ($case === 'get') { $_SERVER['REQUEST_METHOD'] = 'GET'; }
if ($case === 'other') { $_SERVER['SCRIPT_NAME'] = '/index.php'; }
if ($case === 'generate') {
    $_SERVER['REQUEST_METHOD'] = 'GET';
    for ($i = 0; $i < 500; $i++) {
        ob_start(); psr_captcha_v2_form(); $form = ob_get_clean();
        check(preg_match('/<strong>(\d+) (\+|&minus;) (\d+)<\/strong>/', $form, $m) === 1, 'challenge printed');
        $n = $m[2] === '+' ? (int)$m[1]+(int)$m[3] : (int)$m[1]-(int)$m[3];
        check($n > 0, 'positive challenge');
        check(preg_match('/name="psr_login_captcha_token" value="([^"]+)"/', $form, $t) === 1, 'token');
        check(psr_captcha_v2_valid($t[1], (string)$n), 'correct generated answer');
        check(!psr_captcha_v2_valid($t[1], '0'), 'zero rejected on fresh challenge');
    }
    echo "PASS 500 generated forms\n"; exit;
}
$token = $case === 'v1' ? psr_login_captcha_challenge(5, 7, time(), str_repeat('a', 24))
    : psr_captcha_v2_token(12, str_repeat('b', 32), $case === 'expired' ? time()-601 : time());
$_POST = ['psr_login_captcha_token'=>$token, 'psr_login_captcha_answer'=>'12', 'psr_login_captcha_contact'=>''];
if (in_array($case, ['zero','resolved'], true)) { $_POST['psr_login_captcha_answer'] = '0'; }
if ($case === 'wrong') { $_POST['psr_login_captcha_answer'] = '11'; }
if ($case === 'blank') { $_POST['psr_login_captcha_answer'] = ''; }
if ($case === 'array') { $_POST['psr_login_captcha_answer'] = ['12']; }
if ($case === 'token') { $_POST['psr_login_captcha_token'] = 'invalid'; }
if ($case === 'missing') { unset($_POST['psr_login_captcha_answer']); }
if ($case === 'trap') { $_POST['psr_login_captcha_contact'] = 'robot'; }
if ($case === 'replay') { $GLOBALS['transients']['psr_captcha_used_'.hash('sha256',$token)] = 1; }
if ($case === 'oldzero') {
    $_POST['psr_login_captcha_token'] = psr_captcha_v2_token(0, str_repeat('b',32), time());
    $_POST['psr_login_captcha_answer'] = '0';
}
check(isset($GLOBALS['hooks']['authenticate'][11]['psr_login_captcha_gate']), 'early hook');
check(isset($GLOBALS['hooks']['wp_authenticate_user'][PHP_INT_MAX]['psr_login_captcha_gate']), 'pre-password hook');
$initial = psr_login_captcha_gate(null);
$user = new WP_User();
// Emulate core/plugin replacing the initial error with a WP_User.
$beforeHash = psr_login_captcha_gate($user);
$beforeOtp = psr_login_captcha_gate($user);
$blocked = in_array($case,['zero','wrong','blank','array','token','missing','trap','replay','expired','storage','resolved'],true);
if ($blocked) {
    check(is_wp_error($initial) && $initial === $beforeHash && $initial === $beforeOtp, 'sticky rejection');
    check(psr_login_start_otp($user, 'test', 'test') === $initial, 'real OTP entry rejects before any session or delivery');
} else {
    check($initial === null && $beforeHash === $user && $beforeOtp === $user, 'preserved authentication');
}
check($GLOBALS['writes'] === (in_array($case,['valid','v1','oldzero'],true)?1:0), 'one token consumption only');
if (!in_array($case,['disabled','cli','otp','reset','logout','get','other','v1'],true)) {
    check(!isset($GLOBALS['hooks']['authenticate'][12]['psr_captcha_v2_check']), 'duplicate callback removed');
}
echo "PASS $case\n";
