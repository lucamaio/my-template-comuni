<?php
/**
 * PSR Login Security - OTP via email obbligatorio per tutti gli account e lockout IP progressivo.
 * Modulo autonomo caricato dal tema, non esegue scansioni dei file.
 * Richiede PHP 7.4+ e posta WordPress configurata; gli OTP non sono mai salvati in chiaro.
 */
if (!defined('ABSPATH')) { exit; }
require_once __DIR__ . '/psr-auth-hardening.php';
require_once __DIR__ . '/psr-account-rate.php';
if (is_readable(__DIR__ . '/psr-otp-smtp.php')) {
    require_once __DIR__ . '/psr-otp-smtp.php';
}
/** Modulo opzionale, fail-closed: se manca, torna il normale OTP email. */
$psr_trust_module = __DIR__ . '/psr-trusted-browser.php';
if (is_file($psr_trust_module) && is_readable($psr_trust_module)) {
    require_once $psr_trust_module;
}

/** Rifiuta array/oggetti nei campi scalari prima delle funzioni di autenticazione. */
function psr_login_request_shape_valid($sources) {
    $fields = array('action','log','pwd','user_login','user_email','redirect_to','wp_lang',
        'key','login','rp_key','rp_login','pass1','pass2','psr_otp','psr_nonce','psr_reset_nonce');
    foreach ($sources as $source) {
        foreach ($fields as $field) {
            if (isset($source[$field]) && !is_string($source[$field])) { return false; }
        }
    }
    return true;
}
function psr_login_validate_request_shape() {
    if (psr_login_request_shape_valid(array($_GET, $_POST, $_REQUEST))) { return; }
    nocache_headers();
    wp_die('Richiesta di accesso non valida.', 'PSR - Richiesta non valida', array('response'=>400));
}
function psr_login_validate_request_on_init() {
    $script = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
    if ($script === 'wp-login.php') { psr_login_validate_request_shape(); }
}
add_action('init', 'psr_login_validate_request_on_init', -10);
add_action('login_init', 'psr_login_validate_request_shape', -10);

/** Difesa del modulo: controlla la rete prima di mostrare form o emettere OTP. */
function psr_login_access_error() {
    if ((defined('WP_CLI') && WP_CLI) || (defined('DOING_CRON') && DOING_CRON)) { return null; }
    if (!empty($GLOBALS['psr_auth_password_busy'])) { return new WP_Error('psr_login_busy', 'Accesso temporaneamente sospeso per motivi di sicurezza. Attendi qualche secondo e riprova.'); }
    if (!function_exists('psr_geo_decision') || !empty(psr_geo_decision()['blocked'])) {
        return new WP_Error('psr_login_ip_denied', 'Accesso riservato a connessioni da IP italiani verificati.');
    }
    if (psr_login_rate_blocked(psr_login_ip())) {
        return new WP_Error('psr_login_blocked', 'Accesso temporaneamente bloccato per motivi di sicurezza a causa dei troppi tentativi. Attendi alcuni minuti e riprova.');
    }
    return null;
}
function psr_login_require_authorized_ip() {
    $error = psr_login_access_error();
    if (!is_wp_error($error)) { return; }
    nocache_headers();
    wp_die(esc_html($error->get_error_message()), 'PSR - Accesso riservato', array('response'=>403));
}
add_action('login_init', 'psr_login_require_authorized_ip', 1);
add_action('login_enqueue_scripts', 'psr_login_require_authorized_ip', -1000);

/** I filtri core/plugin possono sostituire un WP_Error dei controlli iniziali. */
function psr_login_auth_network_gate($user, $username = '', $password = '') {
    $error = psr_login_access_error();
    return is_wp_error($error) ? $error : $user;
}
add_filter('authenticate', 'psr_login_auth_network_gate', 98, 3);
add_filter('authenticate', 'psr_login_auth_network_gate', PHP_INT_MAX, 3);


/**
 * PSR Login CAPTCHA leggero (solo wp-login.php, azione login).
 * La soluzione di un'operazione aritmetica e' anti-spam, NON una difesa contro
 * bot avanzati. Non rimuovere OTP, rate-limit o controlli IP.
 * Interruttore facoltativo solo sul server: PSR_LOGIN_CAPTCHA_ENABLED=false.
 */
function psr_login_captcha_enabled() {
    return !defined('PSR_LOGIN_CAPTCHA_ENABLED') || (bool) PSR_LOGIN_CAPTCHA_ENABLED;
}
function psr_login_captcha_native_login() {
    $script = basename((string) parse_url((string)($_SERVER['SCRIPT_NAME'] ?? ''), PHP_URL_PATH));
    if ($script !== 'wp-login.php') { return false; }
    // WordPress normalizza le azioni sconosciute a login prima di wp_signon().
    if (function_exists('did_action') && did_action('login_form_login')) { return true; }
    $action = $_REQUEST['action'] ?? 'login';
    return is_string($action) && ($action === '' || $action === 'login');
}
function psr_login_captcha_challenge($a, $b, $timestamp, $random) {
    $payload = implode(':', array((int)$a, (int)$b, (int)$timestamp, (string)$random));
    $signature = hash_hmac('sha256', 'psr-login-captcha-v1|' . $payload, wp_salt('auth'));
    return base64_encode($payload . ':' . $signature);
}
function psr_login_captcha_form() {
    if (!psr_login_captcha_enabled() || !psr_login_captcha_native_login()) { return; }
    try {
        $a = random_int(2, 9);
        $b = random_int(2, 9);
        $salt = bin2hex(random_bytes(12));
    } catch (Throwable $e) {
        // Non offrire un CAPTCHA che il server non puo' firmare.
        echo '<p class="message">Verifica antispam temporaneamente non disponibile.</p>';
        return;
    }
    $token = psr_login_captcha_challenge($a, $b, time(), $salt);
    echo '<div class="psr-login-captcha">';
    echo '<span class="psr-captcha-eyebrow">VERIFICA ANTISPAM</span>';
    echo '<label for="psr_login_captcha_answer">Quanto fa <strong>' . (int)$a . ' + ' . (int)$b . '</strong>?</label>';
    echo '<div class="psr-captcha-answer"><input type="text" inputmode="numeric" pattern="[0-9]{1,2}" maxlength="2" name="psr_login_captcha_answer" id="psr_login_captcha_answer" required autocomplete="off" aria-describedby="psr-captcha-help" placeholder="Risultato"></div>';
    echo '<span id="psr-captcha-help" class="psr-captcha-help">Una semplice verifica per ridurre gli accessi automatici.</span>';
    echo '<input type="hidden" name="psr_login_captcha_token" value="' . esc_attr($token) . '">';
    echo '<div class="psr-captcha-trap" aria-hidden="true"><label for="psr_login_captcha_contact">Lascia vuoto questo campo</label><input type="text" tabindex="-1" autocomplete="off" name="psr_login_captcha_contact" id="psr_login_captcha_contact" value=""></div>';
    echo '</div>';
}
add_action('login_form', 'psr_login_captcha_form');
/** Pure verifier: tokens are bound to this WordPress site's auth salt, not to a spoofable header. */
function psr_login_captcha_token_valid($token, $answer, $at = null) {
    if (!is_string($token) || strlen($token) < 90 || strlen($token) > 180
        || !is_string($answer) || !preg_match('/^[0-9]{1,2}$/D', $answer)) { return false; }
    $decoded = base64_decode($token, true);
    if (!is_string($decoded)) { return false; }
    $parts = explode(':', $decoded);
    if (count($parts) !== 5) { return false; }
    list($a, $b, $timestamp, $random, $signature) = $parts;
    if (!preg_match('/^[2-9]$/D', $a) || !preg_match('/^[2-9]$/D', $b)
        || !preg_match('/^[0-9]{10,11}$/D', $timestamp)
        || !preg_match('/^[a-f0-9]{24}$/D', $random)
        || !preg_match('/^[a-f0-9]{64}$/D', $signature)) { return false; }
    $now = $at === null ? time() : (int)$at;
    // 10 minuti di validita', piccola tolleranza per variazioni d'orologio.
    if ((int)$timestamp > $now + 30 || (int)$timestamp < $now - 600) { return false; }
    $payload = implode(':', array($a, $b, $timestamp, $random));
    $expected = hash_hmac('sha256', 'psr-login-captcha-v1|' . $payload, wp_salt('auth'));
    return hash_equals($expected, $signature) && (int)$answer === ((int)$a + (int)$b);
}
function psr_login_captcha_check($user, $username = '', $password = '') {
    if (!psr_login_captcha_enabled() || !psr_login_captcha_native_login()
        || strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST'
        || (defined('WP_CLI') && WP_CLI)) { return $user; }
    if (is_wp_error($user)) { return $user; }
    $answer = $_POST['psr_login_captcha_answer'] ?? null;
    $token = $_POST['psr_login_captcha_token'] ?? null;
    $trap = $_POST['psr_login_captcha_contact'] ?? '';
    if (!is_string($answer) || !is_string($token) || !is_string($trap) || $trap !== ''
        || !psr_login_captcha_token_valid($token, trim($answer))) {
        return new WP_Error('psr_login_captcha_invalid', 'Verifica antispam non corretta. Risolvi l’operazione e riprova.');
    }
    // Un CAPTCHA firmato non puo' essere riutilizzato per molte richieste.
    $use_key = 'psr_captcha_used_' . hash('sha256', $token);
    if (get_transient($use_key) !== false) {
        return new WP_Error('psr_login_captcha_reused', 'Verifica antispam gia\' utilizzata. Ricarica il login e riprova.');
    }
    if (!set_transient($use_key, 1, 10 * MINUTE_IN_SECONDS)) {
        return new WP_Error('psr_login_captcha_unavailable', 'Verifica antispam non disponibile. Riprova.');
    }
    return $user;
}
/** Conserva il verdetto CAPTCHA per l'intera richiesta, anche se il core
 * sostituisce un WP_Error con un WP_User in un filtro successivo. */
function psr_login_captcha_gate($user) {
    if (!psr_login_captcha_enabled() || !psr_login_captcha_native_login()
        || strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST'
        || (defined('WP_CLI') && WP_CLI)) { return $user; }
    static $checked = false, $failure = null;
    if (!$checked) {
        $checked = true;
        // Un solo consumo del token, anche con il modulo v2 opzionale.
        remove_filter('authenticate', 'psr_login_captcha_check', 12);
        remove_filter('authenticate', 'psr_captcha_v2_check', 12);
        $result = function_exists('psr_captcha_v2_check')
            ? psr_captcha_v2_check(null) : psr_login_captcha_check(null);
        if (is_wp_error($result)) { $failure = $result; }
    }
    return is_wp_error($failure) ? $failure : $user;
}
add_filter('authenticate', 'psr_login_captcha_gate', 11, 1);
add_filter('wp_authenticate_user', 'psr_login_captcha_gate', PHP_INT_MAX, 1);

add_filter('login_headerurl', static function () { return home_url('/'); });

function psr_login_main_admin($user) {
    return $user instanceof WP_User && (int) $user->ID === 1;
}
/** OTP per ogni account. Recupero consentito soltanto da wp-config.php / Plesk. */
function psr_login_requires_otp($user) {
    return $user instanceof WP_User && (int)$user->ID > 0
        && (!defined('PSR_REQUIRE_EMAIL_OTP') || (bool)PSR_REQUIRE_EMAIL_OTP);
}
/** Una sessione e' considerata valida solo se creata dopo un OTP corretto. */
function psr_login_session_verified($user_id) {
    $user_id=(int)$user_id;
    if ($user_id <= 0 || !function_exists('wp_get_session_token')) { return false; }
    $token=wp_get_session_token();
    if (!is_string($token) || $token === '') { return false; }
    $sessions=get_user_meta($user_id,'_psr_login_email_sessions',true);
    return is_array($sessions) && (int)($sessions[psr_login_session_key($token)] ?? 0)>time();
}

function psr_login_ip() {
    // Non fidarsi mai di X-Forwarded-For/CF-Connecting-IP senza un proxy configurato.
    if (function_exists('psr_geo_public_ip')) { return psr_geo_public_ip(); }
    $ip = isset($_SERVER['REMOTE_ADDR']) ? trim((string) $_SERVER['REMOTE_ADDR']) : '';
    return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) ? $ip : '';
}
function psr_login_ip_key($ip) {
    return 'psr_login_ip_' . hash_hmac('sha256', $ip, wp_salt('auth'));
}
function psr_login_rate_state($ip) {
    if ($ip === '') { return array('n'=>0, 'until'=>0, 'start'=>0); }
    $state = psr_auth_fresh_transient(psr_login_ip_key($ip));
    return is_array($state) ? $state : array('n'=>0, 'until'=>0, 'start'=>0);
}
function psr_login_rate_blocked($ip) {
    if (!$ip) { return 0; }
    $state = psr_login_rate_state($ip);
    // v4: soltanto ban manuali ed IP esteri con probe di autenticazione.
    // I vecchi ban automatici da password NON possono piu' bloccare un ufficio.
    if (!empty($state['site_ban']) || !empty($state['foreign_probe'])) {
        return max(0, (int)($state['until'] ?? 0) - time());
    }
    if ((int)($state['until'] ?? 0) > 0 && !empty($GLOBALS['psr_geo_request_decision'])
        && ($GLOBALS['psr_geo_request_decision']['country'] ?? '') === 'IT'
        && empty($GLOBALS['psr_geo_request_decision']['blocked'])) {
        // Pulizia opportunistica: una sola scrittura per IP italiano.
        $lock = psr_auth_lock('rate|' . psr_login_ip_key($ip), 0);
        if ($lock) {
            try {
                $current = psr_login_rate_state($ip);
                if (empty($current['site_ban']) && empty($current['foreign_probe'])) {
                    delete_transient(psr_login_ip_key($ip));
                    if (function_exists('psr_center_remove_ip')) { psr_center_remove_ip($ip); }
                }
            } finally { psr_auth_unlock($lock); }
        }
    }
    return 0;
}
function psr_login_rate_failure($ip, $reason = 'password', $username = '', $source = 'login') {
    // Compatibilita': nessun chiamante esterno puo' bannare una sede con password/OTP errati.
    if ($reason !== 'auth_probe') { return psr_account_rate_failure($ip, (string)$username, $reason); }
    if ($ip === '') { return; }
    $lock = psr_auth_lock('rate|' . psr_login_ip_key($ip));
    if (!$lock) { return false; }
    try {
    $state = psr_login_rate_state($ip);
    $now = time();
    if (empty($state['start']) || $now - (int) $state['start'] > 7 * DAY_IN_SECONDS) {
        $state = array('n'=>0,'until'=>0,'start'=>$now);
    }
    $state['n'] = (int) ($state['n'] ?? 0) + 1;
    if ($reason === 'auth_probe') { $state['foreign_probe'] = true; }
    // 5 errori: 10 minuti; 10: 1 ora; 15: 1 giorno; 25: ban 7 giorni.
    $count = $state['n'];
    if ($count >= 25) { $state['until'] = max((int)$state['until'], $now + 7 * DAY_IN_SECONDS); }
    elseif ($count >= 15) { $state['until'] = max((int)$state['until'], $now + DAY_IN_SECONDS); }
    elseif ($count >= 10) { $state['until'] = max((int)$state['until'], $now + HOUR_IN_SECONDS); }
    elseif ($count >= 5) { $state['until'] = max((int)$state['until'], $now + 10 * MINUTE_IN_SECONDS); }
    if (!set_transient(psr_login_ip_key($ip), $state, 8 * DAY_IN_SECONDS)) { return false; }
    if (function_exists('psr_center_sync_ip')) { psr_center_sync_ip($ip, $state); }
    if ($reason === 'auth_probe') {
        // Non attribuire una password errata: GeoIP ha bloccato PRIMA di verificarla.
        // Campiona gli eventi per evitare migliaia di scritture da un bot.
        if (function_exists('psr_center_log_limited')) {
            $d = function_exists('psr_geo_decision') ? psr_geo_decision() : array();
            psr_center_log_limited('auth_probe', $count >= 15 ? 'critical' : 'warning',
                $ip, $username, (string)($d['country'] ?? ''), $source,
                'Tentativo autenticazione estero n. ' . $count
                . (!empty($state['until']) && $state['until'] > $now ? '; IP bloccato' : ''), 60);
        }
    } elseif (function_exists('psr_center_log_event')) {
        psr_center_log_event($reason === 'otp' ? 'otp_failed' : 'login_failed',
            $count >= 15 ? 'critical' : 'warning', $ip, $username, '', $reason === 'otp' ? 'otp' : 'login',
            'Tentativo ' . $count . ($state['until'] > $now ? '; blocco fino a ' . gmdate('Y-m-d H:i:s', $state['until']) . ' UTC' : ''));
    }
    return true;
    } finally { psr_auth_unlock($lock); }
}
function psr_login_auth_precheck($user, $username, $password) {
    if (defined('WP_CLI') && WP_CLI) { return $user; }
    $access=psr_login_access_error();
    if (is_wp_error($access)) { return $access; }
    // Prima esegui CAPTCHA (priority 11): i bot non causano lookup account se sbagliano.
    if (is_wp_error($user)) { return $user; }
    $ip = psr_login_ip();
    $username = is_string($username) ? $username : '';
    $remaining = psr_login_rate_blocked($ip);
    if ($remaining || ($username !== '' && (psr_account_rate_blocked($ip, $username)
        || psr_account_rate_unknown_limited($ip, $username)))) {
        if (function_exists('psr_center_log_limited')) {
            psr_center_log_limited('login_blocked','warning',$ip,$username,'','login',
                $remaining ? 'IP sotto blocco manuale/geografico' : 'Limite account/IP',60);
        }
        return new WP_Error('psr_login_blocked', 'Accesso temporaneamente bloccato per motivi di sicurezza a causa dei troppi tentativi. Attendi alcuni minuti e riprova.');
    }
    // Richieste gia' bloccate non acquisiscono lock o slot di controllo password.
    if ($username!=='' && $password!=='' && empty($GLOBALS['psr_auth_capacity_lock'])) {
        $capacity=psr_auth_capacity();
        if (!$capacity) { $GLOBALS['psr_auth_password_busy']=true; return new WP_Error('psr_login_busy','Accesso temporaneamente sospeso per motivi di sicurezza. Attendi qualche secondo e riprova.'); }
        $GLOBALS['psr_auth_capacity_lock']=$capacity;
    }
    // Serializzazione per account/IP, non dell'intera sede. Lo slot globale resta limitato.
    if ($ip !== '' && $username !== '' && empty($GLOBALS['psr_auth_password_lock'])) {
        $identity=psr_account_rate_identity($username);
        $resource='password|' . psr_account_rate_key($ip, $identity['subject']);
        $lock=psr_auth_lock($resource, 0);
        if (!$lock) { $GLOBALS['psr_auth_password_busy']=true; return new WP_Error('psr_login_busy', 'Accesso temporaneamente sospeso per motivi di sicurezza. Attendi qualche secondo e riprova.'); }
        $GLOBALS['psr_auth_password_lock']=$lock;
    }
    return $user;
}
add_filter('authenticate', 'psr_login_auth_precheck', 15, 3);

function psr_login_failed_password($username, $error = null) {
    if ($error instanceof WP_Error) {
        $codes = $error->get_error_codes();
        // Non contare OTP richiesto, login non interattivo o IP gia' bloccato.
        foreach ($codes as $code) { if (strpos((string) $code, 'psr_') === 0) { return; } }
        // Account inesistente o password errata sono i soli errori conteggiati.
        if (!array_intersect($codes, array('incorrect_password','invalid_username','invalid_email','authentication_failed','invalid_password','invalid_credentials'))) { return; }
    }
    psr_account_rate_failure(psr_login_ip(), (string)$username, 'password');
}
add_action('wp_login_failed', 'psr_login_failed_password', 10, 2);

/**
 * L'indirizzo dell'ID 1 viene bloccato dopo la prima verifica.
 * Gli altri utenti ricevono OTP alla mail del proprio profilo (da proteggere).
 */
function psr_login_email_target($user) {
    if (psr_login_main_admin($user)) { return psr_auth_admin_email(); }
    $pinned = psr_login_main_admin($user) ? get_option('_psr_login_email_to', '') : '';
    $email = is_string($pinned) && $pinned !== '' ? $pinned : ($user instanceof WP_User ? $user->user_email : '');
    return is_string($email) && is_email($email) ? $email : '';
}
/**
 * Mascheramento esclusivamente visivo della destinazione OTP.
 * Su indirizzi lunghi lascia visibili pochi caratteri aggiuntivi; gli
 * indirizzi corti restano oscurati come nel fix precedente.
 * Non modifica il destinatario reale degli OTP.
 */
function psr_login_mask_email_for_display($email) {
    if (!is_string($email) || !is_email($email)) { return ''; }
    $parts = explode('@', $email, 2);
    if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') { return ''; }

    $local = $parts[0];
    $length = strlen($local);
    if ($length === 1) {
        $masked_local = '*';
    } elseif ($length === 2) {
        $masked_local = substr($local, 0, 1) . '*';
    } else {
        // Rivelare piu' caratteri soltanto su caselle abbastanza lunghe.
        $visible = $length >= 18 ? 3 : ($length >= 10 ? 2 : 1);
        $masked_local = substr($local, 0, $visible)
            . str_repeat('*', min(6, $length - 2 * $visible))
            . substr($local, -$visible);
    }

    $labels = explode('.', $parts[1]);
    $last = count($labels) - 1;
    if ($last < 1) { return ''; }
    $domain_index = $last - 1;

    // Mantieni oscurati gli eventuali sottodomini, come nel fix precedente.
    for ($i = 0; $i < $domain_index; $i++) {
        $labels[$i] = str_repeat('*', min(6, strlen($labels[$i])));
    }

    $name = $labels[$domain_index];
    $name_length = strlen($name);
    if ($name_length <= 2) {
        $masked_domain = str_repeat('*', $name_length);
    } elseif ($name_length <= 4) {
        $masked_domain = substr($name, 0, 1)
            . str_repeat('*', $name_length - 2)
            . substr($name, -1);
    } else {
        // Esempio indirizzo corto: p-service -> p-******ce (invariato).
        $hyphen_prefix = substr($name, 1, 1) === '-';
        $prefix_length = $hyphen_prefix ? 2 : 1;
        $suffix_length = 2;
        if ($name_length >= 12) {
            $prefix_length = $hyphen_prefix ? 3 : 2;
            $suffix_length = 3;
        }
        if ($name_length >= 20) {
            $prefix_length = $hyphen_prefix ? 4 : 3;
            $suffix_length = 3;
        }
        $masked_domain = substr($name, 0, $prefix_length)
            . '******'
            . substr($name, -$suffix_length);
    }
    $labels[$domain_index] = $masked_domain;

    return $masked_local . '@' . implode('.', $labels);
}
function psr_login_email_digest($ticket, $code) {
    return hash_hmac('sha256', 'psr-login-email-v1|' . $ticket . '|' . $code, wp_salt('secure_auth'));
}
function psr_login_email_matches($pending, $ticket, $code) {
    if (!is_array($pending) || !preg_match('/^[0-9]{8}$/D', (string)$code)) { return false; }
    if ((int)($pending['code_expires'] ?? 0) < time() || (int)($pending['deadline'] ?? 0) < time()) { return false; }
    $expected = $pending['digest'] ?? '';
    return is_string($expected) && strlen($expected) === 64
        && hash_equals($expected, psr_login_email_digest($ticket, (string)$code));
}
/** Limiti anti-abuso per ogni account e per IP, senza penalizzare tutti gli utenti. */
function psr_login_email_can_send($user, &$reservation = null, &$error = null) {
    $reservation = null;
    $error = new WP_Error('psr_login_email_busy', 'Invio OTP temporaneamente sospeso per motivi di sicurezza. Attendi qualche secondo e riprova.');
    if (!($user instanceof WP_User)) { return false; }
    $key = '_psr_login_email_limit_' . (int)$user->ID;
    $ip = psr_login_ip();
    $ip_key = $ip !== '' ? '_psr_login_mail_ip_' . substr(hash_hmac('sha256',$ip,wp_salt('auth')),0,32) : '';
    $locks=array();
    try {
    foreach (array_filter(array($ip_key,$key)) as $resource) {
        $lock=psr_auth_lock('mail|' . $resource);
        if (!$lock) { return false; }
        $locks[]=$lock;
    }
    if ($ip_key !== '') {
        $istate=psr_auth_fresh_transient($ip_key);
        if (!is_array($istate) || time()-(int)($istate['start']??0)>=HOUR_IN_SECONDS) {
            $istate=array('start'=>time(),'n'=>0);
        }
        if ((int)$istate['n'] >= 180) {
            $error = new WP_Error('psr_login_email_ip_limit', 'Invio OTP temporaneamente limitato per motivi di sicurezza. Riprova più tardi.');
            return false;
        }
    }

    $now = time();
    $state = psr_auth_fresh_transient($key);
    if (!is_array($state) || $now - (int)($state['start'] ?? 0) >= HOUR_IN_SECONDS) {
        $state = array('start'=>$now, 'last'=>0, 'n'=>0);
    }
    if ((int)($state['n'] ?? 0) >= 10) {
        $error = new WP_Error('psr_login_email_user_limit', 'Limite orario OTP del tuo account raggiunto per motivi di sicurezza. Riprova più tardi.');
        return false;
    }
    $retry_at = (int)($state['retry_at'] ?? ((int)($state['last'] ?? 0) + 60));
    if ($retry_at > $now) {
        $error = new WP_Error('psr_login_email_throttled', 'Invio OTP temporaneamente limitato per motivi di sicurezza. Riprova tra ' . ($retry_at - $now) . ' secondi.');
        return false;
    }
    $state['last'] = $now;
    $state['retry_at'] = $now + 60;
    $state['reservation'] = bin2hex(random_bytes(16));
    $state['n'] = (int)$state['n'] + 1;
    if (!set_transient($key, $state, HOUR_IN_SECONDS)) { return false; }
    if ($ip_key !== '') {
        $istate['n']++;
        if (!set_transient($ip_key, $istate, HOUR_IN_SECONDS)) { return false; }
    }
    $reservation = $state['reservation'];
    return true;
    } finally { foreach(array_reverse($locks) as $lock) { psr_auth_unlock($lock); } }
}
/** Solo un errore di trasporto confermato abbrevia la pausa; mai azzerare le quote. */
function psr_login_email_mark_failed($user, $reservation) {
    if (!($user instanceof WP_User) || !is_string($reservation) || $reservation === '') { return; }
    $key = '_psr_login_email_limit_' . (int)$user->ID;
    $lock = psr_auth_lock('mail|' . $key);
    if (!$lock) { return; }
    try {
        $state = psr_auth_fresh_transient($key);
        if (!is_array($state) || !hash_equals((string)($state['reservation'] ?? ''), $reservation)) { return; }
        $ttl = (int)($state['start'] ?? 0) + HOUR_IN_SECONDS - time();
        if ($ttl <= 0) { return; }
        $state['retry_at'] = min((int)$state['retry_at'], time() + 15);
        set_transient($key, $state, $ttl);
    } finally { psr_auth_unlock($lock); }
}
/** Dati indicativi della richiesta OTP, senza usare header proxy non attendibili. */
function psr_login_mail_request_details($timestamp, $ip) {
    $ua = isset($_SERVER['HTTP_USER_AGENT']) && is_string($_SERVER['HTTP_USER_AGENT'])
        ? substr($_SERVER['HTTP_USER_AGENT'], 0, 600) : '';
    if (stripos($ua, 'Android') !== false) { $os = 'Android'; }
    elseif (stripos($ua, 'iPhone') !== false || stripos($ua, 'iPad') !== false) { $os = 'iOS / iPadOS'; }
    elseif (stripos($ua, 'Windows') !== false) { $os = 'Windows'; }
    elseif (stripos($ua, 'Mac OS') !== false || stripos($ua, 'Macintosh') !== false) { $os = 'macOS'; }
    elseif (stripos($ua, 'Linux') !== false) { $os = 'Linux'; }
    else { $os = 'Non rilevabile'; }
    if (stripos($ua, 'Edg/') !== false || stripos($ua, 'Edge/') !== false) { $browser = 'Microsoft Edge'; }
    elseif (stripos($ua, 'OPR/') !== false || stripos($ua, 'Opera') !== false) { $browser = 'Opera'; }
    elseif (stripos($ua, 'Firefox/') !== false || stripos($ua, 'FxiOS/') !== false) { $browser = 'Mozilla Firefox'; }
    elseif (stripos($ua, 'Chrome/') !== false || stripos($ua, 'CriOS/') !== false) { $browser = 'Google Chrome'; }
    elseif (stripos($ua, 'Safari/') !== false) { $browser = 'Safari'; }
    else { $browser = 'Non rilevabile'; }
    $device = stripos($ua, 'iPad') !== false || stripos($ua, 'Tablet') !== false ? 'Tablet'
        : (stripos($ua, 'Mobile') !== false || stripos($ua, 'iPhone') !== false || stripos($ua, 'Android') !== false ? 'Smartphone' : ($os === 'Non rilevabile' ? 'Non rilevabile' : 'Computer'));
    $country = '';
    if ($ip !== '' && function_exists('psr_geo_decision')) {
        $decision = psr_geo_decision(); // gia' in cache per la stessa richiesta di login
        $country = isset($decision['country']) && is_string($decision['country']) ? $decision['country'] : '';
    }
    if ($country === 'IT') { $country = 'Italia (IT)'; }
    elseif ($country !== '' && preg_match('/^[A-Z]{2}$/D', $country)) { $country = $country . ' (GeoIP)'; }
    else { $country = 'Non determinabile'; }
    return array(
        'Data e ora (sito)' => function_exists('wp_date') ? wp_date('d/m/Y H:i:s T', $timestamp) : gmdate('d/m/Y H:i:s', $timestamp) . ' UTC',
        'IP pubblico' => $ip !== '' ? $ip : 'Non disponibile (rete locale/proxy)',
        'Paese stimato (GeoIP)' => $country,
        'Tipo dispositivo (indicativo)' => $device,
        'Sistema operativo (indicativo)' => $os,
        'Browser (indicativo)' => $browser,
    );
}
/** Emette OTP: salva soltanto HMAC e metadati, non il codice in chiaro. */
function psr_login_email_issue($user, $ticket, &$pending) {
    $email = psr_login_email_target($user);
    if ($email === '') { return new WP_Error('psr_login_email_missing', 'Email OTP non configurata. Contattare il responsabile del server.'); }
    if (!function_exists('wp_mail') || !function_exists('random_int')) {
        return new WP_Error('psr_login_email_unavailable', 'Servizio OTP via email non disponibile. Accesso negato.');
    }
    $reservation = null; $limit_error = null;
    if (!psr_login_email_can_send($user, $reservation, $limit_error)) { return $limit_error; }
    $now = time();
    $code = str_pad((string)random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
    $pending['digest'] = psr_login_email_digest($ticket, $code);
    $pending['code_expires'] = min($now + 300, (int)($pending['deadline'] ?? ($now + 300)));
    $pending['sent_at'] = $now;
    // The owner always uses the unchanged WordPress/Plesk transport, even when SMTP is enabled or broken.
    $use_dedicated_smtp = !psr_login_main_admin($user) && function_exists('psr_otp_smtp_for_user')
        && psr_otp_smtp_for_user((int)$user->ID);
    $subject = '[PSR] Codice di accesso WordPress';
    if ($use_dedicated_smtp) {
        $subject = '[' . wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES) . '] Codice di accesso WordPress';
    }
    $ip = psr_login_ip();
    $info = psr_login_mail_request_details($now, $ip);
    $body = "PSR SECURITY  |  VERIFICA ACCESSO\n";
    $body .= "========================================\n\n";
    $body .= "E' stata richiesta una verifica di accesso all'area riservata.\n\n";
    $body .= "SITO\n" . home_url('/') . "\n\n";
    $body .= "CODICE DI VERIFICA\n" . $code . "\n";
    $body .= "Valido 5 minuti, per un solo utilizzo.\n\n";
    $body .= "----------------------------------------\n";
    $body .= "DETTAGLI DELLA RICHIESTA\n";
    foreach ($info as $label => $value) { $body .= $label . ': ' . $value . "\n"; }
    $body .= "----------------------------------------\n\n";
    $body .= "NON HAI RICHIESTO QUESTO CODICE?\n";
    $body .= "Non comunicarlo a nessuno. Se non riconosci la richiesta,\n";
    $body .= "cambia la password e informa il gestore del portale.\n\n";
    $body .= "IP e Paese riguardano la connessione, non la persona.\n";
    $body .= "Browser, sistema e dispositivo sono indicativi (User-Agent).\n";
    $body .= "Messaggio automatico PSR - non rispondere.\n";
    if ($use_dedicated_smtp) {
        // Explicit opt-in per Comune. A failed dedicated transport never falls back silently.
        $sent = function_exists('psr_otp_smtp_send')
            ? psr_otp_smtp_send($email, $subject, $body)
            : new WP_Error('psr_otp_smtp_module_missing', 'Servizio OTP temporaneamente non disponibile.');
        if (is_wp_error($sent)) {
            psr_login_email_mark_failed($user, $reservation);
            unset($pending['digest'], $pending['code_expires']);
            return $sent;
        }
    } else {
        $GLOBALS['psr_auth_sensitive_mail']=array('to'=>$email,'subject'=>$subject,'message'=>$body,'headers'=>array('Content-Type: text/plain; charset=UTF-8'));
        try { $sent = wp_mail($email, $subject, $body, array('Content-Type: text/plain; charset=UTF-8')); }
        catch (Throwable $e) { $sent = false; }
        finally { psr_auth_mail_done(); }
    }
    // Restituzione true da wp_mail significa accettazione dal trasporto, NON consegna garantita.
    if (!$sent) {
        psr_login_email_mark_failed($user, $reservation);
        unset($pending['digest'], $pending['code_expires']);
        return new WP_Error('psr_login_email_send_failed', 'Invio OTP non riuscito. Verificare SMTP da Plesk: accesso negato.');
    }
    return true;
}
function psr_login_session_key($token) {
    return hash_hmac('sha256', $token, wp_salt('logged_in'));
}
function psr_login_mark_auth_cookie($auth_cookie, $expire, $expiration, $user_id, $scheme, $token) {
    if (empty($GLOBALS['psr_login_granting']) || (int)$user_id <= 0 || !is_string($token)) { return; }
    $owned=empty($GLOBALS['psr_auth_session_lock']);
    $lock=$owned ? psr_auth_lock('session|' . (int)$user_id) : $GLOBALS['psr_auth_session_lock'];
    if (!$lock) { WP_Session_Tokens::get_instance((int)$user_id)->destroy($token); wp_die('Sessione non disponibile. Riprova.', '', array('response'=>503)); }
    try {
    wp_cache_delete((int)$user_id, 'user_meta');
    $sessions = get_user_meta((int)$user_id, '_psr_login_email_sessions', true);
    if (!is_array($sessions)) { $sessions = array(); }
    $sessions = array_filter($sessions, static function ($expiry) { return (int)$expiry > time(); });
    $sessions[psr_login_session_key($token)] = (int)$expiration;
    // Evitare accumuli a tempo indefinito di sessioni vecchie.
    if (count($sessions) > 25) { asort($sessions, SORT_NUMERIC); $sessions = array_slice($sessions, -25, null, true); }
    if (update_user_meta((int)$user_id, '_psr_login_email_sessions', $sessions) === false) {
        WP_Session_Tokens::get_instance((int)$user_id)->destroy($token);
        wp_die('Impossibile verificare la sessione. Riprova.', '', array('response'=>503));
    }
    } finally { if ($owned) { psr_auth_unlock($lock); } }
}
add_action('set_auth_cookie', 'psr_login_mark_auth_cookie', 10, 6);

/**
 * PSR Session Guard v3 — tutti gli utenti, sempre attivo salvo esplicito
 * ripristino di emergenza da wp-config.php. Non e' un legame hardware:
 * il furto contemporaneo di entrambi i cookie resta un rischio residuo.
 * Richiede HTTPS; nessun blocco e' applicato al traffico anonimo.
 */
function psr_login_device_binding_enabled() {
    return !defined('PSR_DEVICE_BINDING_ENABLED') || PSR_DEVICE_BINDING_ENABLED !== false;
}
function psr_login_device_cookie_name() {
    return 'psr_session_proof_' . substr(hash('sha256', site_url('/')), 0, 16);
}
function psr_login_session_policy_version() { return 'psr-all-users-session-v3'; }
function psr_login_session_max_seconds() { return 12 * HOUR_IN_SECONDS; }
function psr_login_session_idle_seconds() { return HOUR_IN_SECONDS; }

/** Niente estensione oltre 12 ore, nemmeno con Ricordami. */
function psr_login_limit_auth_expiration($seconds, $user_id, $remember) {
    return (int)$user_id > 0 ? min((int)$seconds, psr_login_session_max_seconds()) : $seconds;
}
add_filter('auth_cookie_expiration','psr_login_limit_auth_expiration',PHP_INT_MAX,3);

/**
 * Operazione globale una tantum: al primo avvio con v3 tutti i token vecchi
 * vengono eliminati per qualunque ruolo. Le sessioni senza v3 sono comunque
 * rifiutate, anche durante la breve finestra di concorrenza del deploy.
 */
function psr_login_revoke_legacy_sessions_once() {
    $key = '_psr_all_users_session_v3_reset';
    if (get_option($key, '') !== '') { return; }
    if (!add_option($key, 'running', '', false)) { return; }
    try {
        // Implementazione ufficiale del gestore sessioni WordPress.
        if (class_exists('WP_User_Meta_Session_Tokens') && is_callable(array('WP_User_Meta_Session_Tokens','drop_sessions'))) {
            WP_User_Meta_Session_Tokens::drop_sessions();
        } else {
            // Fallback supportato da WordPress per il metadata session_tokens.
            delete_metadata('user', 0, 'session_tokens', false, true);
        }
        // Le prove OTP PSR sono gia' rese inutilizzabili dai token WP revocati.
        // Non cancellarle in massa: evitiamo di colpire un nuovo login concorrente.
        update_option($key, 'completed:' . time(), false);
    } catch (Throwable $e) {
        delete_option($key); // La successiva richiesta ritentera'; guard v3 intanto e' fail-closed.
        error_log('PSR Session Guard: inizializzazione revoca non riuscita.');
    }
}
add_action('init','psr_login_revoke_legacy_sessions_once',-5);

/** Dati associati esclusivamente a sessioni create dopo verifica OTP PSR. */
function psr_login_attach_device_session($session, $user_id) {
    if ((int)$user_id <= 0 || empty($GLOBALS['psr_login_granting']) || !is_array($session)) { return $session; }
    try {
        $sid = bin2hex(random_bytes(12));
        $secret = psr_login_device_binding_enabled() ? bin2hex(random_bytes(32)) : '';
    } catch (Throwable $e) {
        wp_die('Generatore crittografico non disponibile. Sessione non creata.', 'PSR - Sessione protetta',array('response'=>503));
    }
    $now = time();
    $session['psr_policy_version'] = psr_login_session_policy_version();
    $session['psr_device_id'] = $sid;
    $session['psr_otp_verified_at'] = $now;
    $session['psr_last_activity'] = $now;
    $session['psr_device_ip'] = psr_login_ip();
    $GLOBALS['psr_device_new_sid'] = $sid;
    if (psr_login_device_binding_enabled()) {
        $session['psr_device_proof'] = hash_hmac('sha256', $sid . '|' . $secret, wp_salt('logged_in'));
        $GLOBALS['psr_device_new_secret'] = $secret;
    }
    return $session;
}
add_filter('attach_session_information', 'psr_login_attach_device_session',20,2);

function psr_login_set_device_cookie($value, $expiry) {
    if (headers_sent() || !is_ssl()) { return false; }
    // Stessa prova sul frontend, wp-admin e REST anche con WP in sottocartella.
    return setcookie(psr_login_device_cookie_name(), $value, array(
        'expires' => max(0, (int)$expiry),
        'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax'
    ));
}
function psr_login_issue_device_cookie($auth_cookie,$expire,$expiration,$user_id,$scheme,$token) {
    if ((int)$user_id <= 0 || empty($GLOBALS['psr_login_granting'])) { return; }
    $GLOBALS['psr_device_new_token'] = $token;
    $GLOBALS['psr_device_cookie_set'] = false;
    if (!psr_login_device_binding_enabled()) { return; }
    if (empty($GLOBALS['psr_device_new_sid']) || empty($GLOBALS['psr_device_new_secret'])) { return; }
    $GLOBALS['psr_device_cookie_set'] = psr_login_set_device_cookie(
        $GLOBALS['psr_device_new_sid'] . '.' . $GLOBALS['psr_device_new_secret'], $expiration);
    unset($GLOBALS['psr_device_new_secret']);
}
add_action('set_auth_cookie','psr_login_issue_device_cookie',30,6);
function psr_login_clear_device_cookie() {
    if (is_ssl()) { psr_login_set_device_cookie('', time()-3600); }
}
add_action('clear_auth_cookie','psr_login_clear_device_cookie');

/** Verifica server-side di token, eta', inattivita' e prova di browser. */
function psr_login_validate_device_session($user_id) {
    $user_id=(int)$user_id;
    if ($user_id <= 0) { return false; }
    $token=wp_get_session_token();
    if (!is_string($token) || $token==='') { return false; }
    $manager=WP_Session_Tokens::get_instance($user_id);
    $session=$manager->get($token);
    if (!is_array($session) || ($session['psr_policy_version']??'')!==psr_login_session_policy_version()) { return false; }
    $now=time();
    $created=(int)($session['psr_otp_verified_at']??0);
    $last=(int)($session['psr_last_activity']??0);
    // Il valore expiration e' gia' validato da WP_Session_Tokens::get().
    if ($created <= 0 || $created > $now || ($now-$created) >= psr_login_session_max_seconds()
        || $last <= 0 || $last > $now || ($now-$last) >= psr_login_session_idle_seconds()) { return false; }
    if (psr_login_device_binding_enabled()) {
        if (!is_ssl() || empty($session['psr_device_proof']) || empty($session['psr_device_id'])) { return false; }
        $cookie=$_COOKIE[psr_login_device_cookie_name()]??'';
        if (!is_string($cookie) || strlen($cookie)>180 ||
            !preg_match('/^([a-f0-9]{24})\.([a-f0-9]{64})$/D',$cookie,$m) ||
            !hash_equals((string)$session['psr_device_id'],$m[1])) { return false; }
        $proof=hash_hmac('sha256',$m[1].'|'.$m[2],wp_salt('logged_in'));
        if (!hash_equals((string)$session['psr_device_proof'],$proof)) { return false; }
    }
    // Limite di scrittura a una volta al minuto per account/sessione.
    if ($now-$last>=60) {
        $session['psr_last_activity']=$now;
        $manager->update($token,$session);
    }
    return true;
}
function psr_login_revoke_current_device_session($user_id) {
    if (function_exists('psr_center_log_limited')) {
        $user = get_userdata((int)$user_id);
        psr_center_log_limited('device_mismatch','warning',psr_login_ip(),
            $user instanceof WP_User ? $user->user_login : '','','session',
            'Sessione precedente, scaduta o prova browser mancante: revoca',60);
    }
    if (function_exists('wp_destroy_current_session')) { wp_destroy_current_session(); }
    wp_clear_auth_cookie();
    wp_set_current_user(0);
}
function psr_login_enforce_device_cookie() {
    if ((defined('WP_CLI') && WP_CLI) || (defined('DOING_CRON') && DOING_CRON)) { return; }
    $uid=(int)get_current_user_id();
    if ($uid>0 && !psr_login_validate_device_session($uid)) { psr_login_revoke_current_device_session($uid); }
}
add_action('init','psr_login_enforce_device_cookie',5);
add_action('admin_init','psr_login_enforce_device_cookie',5);

function psr_login_force_proved_session() {
    if ((defined('WP_CLI') && WP_CLI) || (defined('DOING_CRON') && DOING_CRON)) { return; }
    if (defined('PSR_REQUIRE_EMAIL_OTP') && !PSR_REQUIRE_EMAIL_OTP) { return; }
    // Nessun costo DB aggiuntivo per un visitatore anonimo senza cookie WordPress.
    $has_wp_cookie = false;
    foreach (array('LOGGED_IN_COOKIE','AUTH_COOKIE','SECURE_AUTH_COOKIE') as $cookie_const) {
        if (defined($cookie_const) && !empty($_COOKIE[constant($cookie_const)])) { $has_wp_cookie = true; break; }
    }
    if (!$has_wp_cookie && empty($GLOBALS['current_user'])) { return; }
    $uid=(int)get_current_user_id();
    if ($uid<=0 || psr_login_session_verified($uid)) { return; }
    // Token precedenti o emessi da altri plugin NON provano l'OTP.
    if (function_exists('wp_destroy_current_session')) { wp_destroy_current_session(); }
    wp_clear_auth_cookie();
    wp_set_current_user(0);
}
add_action('init', 'psr_login_force_proved_session', 1);
add_action('admin_init', 'psr_login_force_proved_session', 1);

/** Un provider REST puo' impostare l'utente dopo init: richiedere comunque prova OTP. */
function psr_login_rest_proved_session($result) {
    if (is_wp_error($result)) { return $result; }
    $user = wp_get_current_user();
    if ($user instanceof WP_User && (int)$user->ID > 0) {
        $error = psr_login_access_error();
        if (is_wp_error($error)) { $error->add_data(array('status'=>403)); return $error; }
    }
    if ($user instanceof WP_User && (int)$user->ID>0 && !psr_login_validate_device_session($user->ID)) {
        $uid=(int)$user->ID;
        psr_login_revoke_current_device_session($uid);
        return new WP_Error('psr_session_proof_required','Sessione non valida o scaduta. Effettua nuovamente il login con OTP.',array('status'=>403));
    }
    if (psr_login_requires_otp($user) && !psr_login_session_verified($user->ID)) {
        return new WP_Error('psr_login_rest_otp_required', 'Sessione OTP richiesta.', array('status'=>403));
    }
    return $result;
}
add_filter('rest_authentication_errors', 'psr_login_rest_proved_session', PHP_INT_MAX);

function psr_login_disable_app_passwords_for_id1($available, $user) {
    return psr_login_requires_otp($user) ? false : $available;
}
add_filter('wp_is_application_passwords_available_for_user', 'psr_login_disable_app_passwords_for_id1', 10, 2);

function psr_login_interactive() {
    $script = basename((string)parse_url((string)($_SERVER['SCRIPT_NAME'] ?? ''), PHP_URL_PATH));
    return $script === 'wp-login.php' && strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST';
}
function psr_login_cookie_name() { return 'psr_login_pending'; }
function psr_login_pending_key($ticket) { return 'psr_login_pending_' . hash('sha256', $ticket); }
function psr_login_set_pending_cookie($ticket, $expiry) {
    $path = defined('COOKIEPATH') ? COOKIEPATH : '/';
    $path = $path ?: '/';
    setcookie(psr_login_cookie_name(), $ticket, array('expires'=>$expiry, 'path'=>$path, 'secure'=>is_ssl(), 'httponly'=>true, 'samesite'=>'Strict'));
}
function psr_login_cancel_ticket($ticket) {
    if ($ticket !== '') { delete_transient(psr_login_pending_key($ticket)); }
    psr_login_set_pending_cookie('', time()-3600);
}
/** Il core puo' aggiornare l'hash durante wp_authenticate, lasciando il WP_User precedente. */
function psr_login_current_password_hash($user) {
    global $wpdb;
    if (!($user instanceof WP_User) || (int)$user->ID <= 0) { return ''; }
    $hash = $wpdb->get_var($wpdb->prepare("SELECT user_pass FROM $wpdb->users WHERE ID=%d", (int)$user->ID));
    return is_string($hash) ? $hash : '';
}
function psr_login_password_stamp_after_auth($user, $password) {
    $hash = psr_login_current_password_hash($user);
    if ($hash === '') { return ''; }
    // Se nel frattempo la password e' cambiata, quella appena fornita deve essere ancora valida.
    if (!hash_equals((string)$user->user_pass, $hash) &&
        (!is_string($password) || !wp_check_password($password, $hash, (int)$user->ID))) { return ''; }
    return hash_hmac('sha256', $hash, wp_salt('auth'));
}
function psr_login_reusable_pending($user, $stamp) {
    list($ticket, $pending) = psr_login_pending();
    return $stamp !== '' && is_array($pending) && (int)$pending['uid'] === (int)$user->ID &&
        hash_equals((string)($pending['password_stamp'] ?? ''), $stamp) ? $pending : false;
}
function psr_login_start_otp($user, $username, $password) {
    $error = psr_login_access_error();
    if (is_wp_error($error)) { return $error; }
    $user = psr_login_captcha_gate($user);
    if (is_wp_error($user)) { return $user; }
    if (!psr_login_requires_otp($user) || (defined('WP_CLI') && WP_CLI)) { return $user; }
    if (psr_account_rate_blocked(psr_login_ip(), $user->user_login) > 0) {
        return new WP_Error('psr_login_account_limited', 'Accesso temporaneamente bloccato per motivi di sicurezza a causa dei troppi tentativi. Attendi alcuni minuti e riprova.');
    }
    // Niente bypass via XML-RPC, REST, application passwords, login alternativi.
    if (!psr_login_interactive()) {
        return new WP_Error('psr_login_interactive_only', 'Accesso WordPress disponibile solo tramite login con OTP via email.');
    }
    /*
     * Skip dell'OTP solamente per un browser che ha GIA' superato un OTP
     * su questo specifico Comune, e solo dall'IP esatto dell'ufficio.
     * Password, CAPTCHA, rate-limit, controlli geografici e session proof
     * vengono comunque verificati da questo login e da PSR Session Guard.
     */
    if (function_exists('psr_trust_can_login') && psr_trust_can_login($user)) {
        $office_login = array('remember' => !empty($_POST['rememberme']));
        psr_login_grant_session($user, $office_login);
        psr_account_rate_clear(psr_login_ip(), $user->user_login);
        $redirect = isset($_REQUEST['redirect_to']) && is_string($_REQUEST['redirect_to'])
            ? wp_unslash($_REQUEST['redirect_to']) : '';
        wp_safe_redirect(wp_validate_redirect($redirect, admin_url()) ?: admin_url());
        exit;
    }
    $stamp = psr_login_password_stamp_after_auth($user, $password);
    if ($stamp === '') {
        return new WP_Error('psr_login_credentials_changed', 'La verifica delle credenziali non è più valida. Ripeti il login.');
    }
    // Dopo password e controlli di sicurezza, riprendi solo il ticket valido di questo browser/account.
    if (psr_login_reusable_pending($user, $stamp)) {
        wp_safe_redirect(add_query_arg('action', 'psr_mfa', wp_login_url()));
        exit;
    }
    if (!function_exists('random_bytes')) {
        return new WP_Error('psr_login_crypto_missing', 'Generatore crittografico OTP non disponibile. Accesso negato.');
    }
    $ticket = bin2hex(random_bytes(32));
    $now = time();
    $pending = array(
        'uid'=>(int)$user->ID, 'created'=>$now, 'deadline'=>$now + 900,
        'password_stamp'=>$stamp,
        'ua'=>hash('sha256', (string)($_SERVER['HTTP_USER_AGENT'] ?? '')),
        'ip'=>psr_login_ip(), 'tries'=>0, 'resends'=>0,
        'remember'=>!empty($_POST['rememberme']),
        'redirect'=>wp_validate_redirect(isset($_REQUEST['redirect_to']) && is_string($_REQUEST['redirect_to']) ? wp_unslash($_REQUEST['redirect_to']) : '', admin_url()) ?: admin_url(),
    );
    $sent = psr_login_email_issue($user, $ticket, $pending);
    if (is_wp_error($sent)) {
        if (function_exists('psr_center_log_event')) {
            psr_center_log_event('otp_delivery_failed','critical',psr_login_ip(),$user->user_login,'','otp', $sent->get_error_code());
        }
        return $sent;
    } // Mai creare sessioni senza OTP inviato.
    if (function_exists('psr_center_log_event')) {
        psr_center_log_event('otp_sent','info',psr_login_ip(),$user->user_login,'','otp','OTP richiesto dopo password corretta');
    }
    if (!set_transient(psr_login_pending_key($ticket), $pending, 5 * MINUTE_IN_SECONDS)) {
        return new WP_Error('psr_login_storage_failed','Impossibile salvare la verifica OTP. Accesso negato: riprova.');
    }
    psr_login_set_pending_cookie($ticket, $pending['code_expires']);
    wp_safe_redirect(add_query_arg('action', 'psr_mfa', wp_login_url()));
    exit;
}
// Dopo i filtri core/plugin ordinari: nessun WP_User restituito tardi salta l'OTP.
add_filter('authenticate', 'psr_login_start_otp', PHP_INT_MAX, 3);

function psr_login_pending() {
    $ticket = isset($_COOKIE[psr_login_cookie_name()]) && is_string($_COOKIE[psr_login_cookie_name()]) ? $_COOKIE[psr_login_cookie_name()] : '';
    if (!preg_match('/^[a-f0-9]{64}$/D', $ticket)) { return array('', false); }
    $p = psr_auth_fresh_transient(psr_login_pending_key($ticket));
    if (!is_array($p) || (int)($p['code_expires'] ?? 0) < time() || (int)($p['deadline'] ?? 0) < time() ||
        !hash_equals((string)($p['ua'] ?? ''), hash('sha256', (string)($_SERVER['HTTP_USER_AGENT'] ?? ''))) ||
        (string)($p['ip'] ?? '') !== psr_login_ip() || (int)($p['uid'] ?? 0) <= 0) {
        return array($ticket, false);
    }
    return array($ticket, $p);
}
function psr_login_grant_session($user, $pending) {
    if (psr_login_device_binding_enabled() && !is_ssl()) {
        wp_die('PSR richiede HTTPS riconosciuto da WordPress per proteggere le sessioni. Verificare TLS/proxy da Plesk prima di accedere.', 'PSR - HTTPS richiesto', array('response'=>503));
    }
    $lock=psr_auth_lock('session|' . (int)$user->ID);
    if (!$lock) { wp_die('Accesso temporaneamente sospeso per motivi di sicurezza. Attendi qualche secondo e riprova.', '', array('response'=>503)); }
    $GLOBALS['psr_auth_session_lock']=$lock;
    try {
    wp_cache_delete((int)$user->ID, 'user_meta');
    $GLOBALS['psr_login_granting'] = true;
    unset($GLOBALS['psr_device_cookie_set'], $GLOBALS['psr_device_new_token'], $GLOBALS['psr_device_new_sid'], $GLOBALS['psr_device_new_secret']);
    wp_set_auth_cookie($user->ID, !empty($pending['remember']));
    unset($GLOBALS['psr_login_granting']);
    if (psr_login_device_binding_enabled() && empty($GLOBALS['psr_device_cookie_set'])) {
        // Non lasciare token gia' autenticati se non siamo riusciti a inviare la prova.
        if (!empty($GLOBALS['psr_device_new_token'])) {
            WP_Session_Tokens::get_instance((int)$user->ID)->destroy($GLOBALS['psr_device_new_token']);
        }
        wp_clear_auth_cookie();
        wp_die('Cookie di sicurezza non emesso; accesso annullato. Verificare HTTPS, cache e intestazioni HTTP.', 'PSR - Sessione non creata', array('response'=>503));
    }
    wp_set_current_user($user->ID);
    do_action('wp_login', $user->user_login, $user);
    } finally {
        unset($GLOBALS['psr_login_granting'], $GLOBALS['psr_auth_session_lock']);
        psr_auth_unlock($lock);
    }
}
function psr_login_otp_page() {
    psr_login_require_authorized_ip();
    $otp_lock=false;
    $raw_ticket=$_COOKIE[psr_login_cookie_name()]??'';
    if (($_SERVER['REQUEST_METHOD']??'GET')==='POST' && is_string($raw_ticket) && preg_match('/^[a-f0-9]{64}$/D',$raw_ticket)) {
        $otp_lock=psr_auth_lock('otp|' . $raw_ticket);
        if (!$otp_lock) { wp_die('Accesso temporaneamente sospeso per motivi di sicurezza. Attendi qualche secondo e riprova.', '', array('response'=>429)); }
    }
    list($ticket, $pending) = psr_login_pending();
    if (psr_login_rate_blocked(psr_login_ip())) { psr_login_cancel_ticket($ticket); $pending = false; }
    if (!$pending) {
        wp_die('Verifica scaduta o non valida. <a href="' . esc_url(wp_login_url()) . '">Ricomincia dal login</a>.', 'PSR - OTP email', array('response'=>403));
    }
    $user = get_userdata((int)$pending['uid']);
    $current_hash = psr_login_current_password_hash($user);
    if (!psr_login_requires_otp($user) || $current_hash === '' ||
        !hash_equals((string)($pending['password_stamp']??''),
            hash_hmac('sha256',$current_hash,wp_salt('auth')))) {
        psr_login_cancel_ticket($ticket); wp_die('Account o credenziali non piu valide.');
    }
    if (psr_account_rate_blocked(psr_login_ip(), $user->user_login) > 0) {
        psr_login_cancel_ticket($ticket);
        wp_die('Accesso temporaneamente bloccato per motivi di sicurezza a causa dei troppi tentativi. Attendi alcuni minuti e riprova.',
            'PSR - Account temporaneamente limitato', array('response'=>403));
    }
    $message = '';
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $nonce = (isset($_POST['psr_nonce']) && is_string($_POST['psr_nonce'])) ? sanitize_text_field(wp_unslash($_POST['psr_nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'psr_mfa_' . $ticket)) {
            wp_die('Richiesta non valida.', 'PSR - OTP email', array('response'=>403));
        }
        if (isset($_POST['psr_resend'])) {
            if ((int)($pending['resends'] ?? 0) >= 3) {
                $message = 'Limite di reinvii raggiunto: ricomincia dal login.';
            } elseif ((int)($pending['sent_at'] ?? 0) > time() - 60) {
                $message = 'Attendi almeno 60 secondi prima del reinvio.';
            } else {
                // Prepara un nuovo OTP senza modificare il ticket salvato se SMTP fallisce.
                $next_pending = $pending;
                $sent = psr_login_email_issue($user, $ticket, $next_pending);
                if (!is_wp_error($sent)) {
                    $next_pending['resends'] = (int)($pending['resends'] ?? 0) + 1;
                    if (!set_transient(psr_login_pending_key($ticket), $next_pending, max(1, $next_pending['code_expires'] - time()))) {
                        psr_login_cancel_ticket($ticket); wp_die('Verifica non salvata. Ricomincia dal login.', '', array('response'=>503));
                    }
                    $pending = $next_pending;
                    psr_login_set_pending_cookie($ticket, $pending['code_expires']);
                    $message = 'Nuovo codice richiesto: controlla la posta. Il codice precedente non e\' piu\' valido.';
                    if (function_exists('psr_center_log_event')) {
                        psr_center_log_event('otp_resent', 'info', psr_login_ip(), $user->user_login, '', 'otp',
                            'Reinvio OTP confermato dal trasporto; codice precedente invalidato');
                    }
                } else {
                    $message = $sent->get_error_message();
                    if (function_exists('psr_center_log_event')) {
                        psr_center_log_event('otp_delivery_failed','warning',psr_login_ip(),$user->user_login,'','otp', $sent->get_error_code());
                    }
                }
            }
        } else {
            $input = (isset($_POST['psr_otp']) && is_string($_POST['psr_otp'])) ? trim(wp_unslash($_POST['psr_otp'])) : '';
            if (psr_login_email_matches($pending, $ticket, $input)) {
                if (!psr_auth_claim_ticket($ticket, (int)$pending['deadline'])) {
                    psr_login_cancel_ticket($ticket);
                    wp_die('Codice gia\' utilizzato o verifica non disponibile. Ricomincia dal login.', '', array('response'=>403));
                }
                // Usa un token monouso: invalida il ticket PRIMA di creare la sessione.
                psr_login_cancel_ticket($ticket);
                if (psr_login_main_admin($user) && !get_option('_psr_login_email_to', '')) {
                    update_option('_psr_login_email_to', psr_login_email_target($user), false);
                }
                // L'OTP valido azzera solo gli errori di questo account/IP, MAI ban di rete manuali.
                psr_account_rate_clear(psr_login_ip(), $user->user_login);
                if (function_exists('psr_center_log_event')) {
                    psr_center_log_event('otp_verified','info',psr_login_ip(),$user->user_login,'','otp','Codice monouso verificato');
                }
                psr_auth_unlock($otp_lock);
                psr_login_grant_session($user, $pending);
                // Prima associazione del browser SOLO dopo OTP valido.
                if (function_exists('psr_trust_after_otp')) {
                    psr_trust_after_otp($user);
                }
                wp_safe_redirect($pending['redirect']); exit;
            }
            $pending['tries'] = (int)$pending['tries'] + 1;
            psr_account_rate_failure(psr_login_ip(), $user->user_login, 'otp');
            if ($pending['tries'] >= 5 || psr_account_rate_blocked(psr_login_ip(), $user->user_login) || psr_login_rate_blocked(psr_login_ip())) {
                psr_login_cancel_ticket($ticket);
                wp_die('Accesso temporaneamente bloccato per motivi di sicurezza: troppi codici OTP errati. Attendi alcuni minuti, poi ricomincia dal login.', 'PSR - OTP email', array('response'=>403));
            }
            if (!set_transient(psr_login_pending_key($ticket), $pending, max(1, (int)$pending['code_expires'] - time()))) {
                psr_login_cancel_ticket($ticket); wp_die('Verifica non salvata. Ricomincia dal login.', '', array('response'=>503));
            }
            $message = 'Codice non valido o scaduto.';
        }
    }
    psr_auth_unlock($otp_lock);
    nocache_headers();
    login_header('PSR - Verifica email obbligatoria');
    echo '<div class="psr-otp-intro"><span class="psr-otp-kicker">SECONDO LIVELLO DI SICUREZZA</span><h2>Conferma il tuo accesso</h2>';
    $masked_recipient = psr_login_mask_email_for_display(psr_login_email_target($user));
    echo '<p id="psr-otp-instructions">Inserisci il codice di 8 cifre ricevuto via email. Scade dopo 5 minuti ed e\' valido una sola volta.</p>';
    if ($masked_recipient !== '') {
        echo '<p>Codice inviato a <span class="psr-otp-email">' . esc_html($masked_recipient) . '</span></p>';
    }
    echo '</div>';
    if ($message) { echo '<div class="message" role="alert">' . esc_html($message) . '</div>'; }
    echo '<form method="post" autocomplete="off">';
    wp_nonce_field('psr_mfa_' . $ticket, 'psr_nonce');
    echo '<p><label for="psr_otp">Codice ricevuto via email</label>';
    echo '<input class="input" type="text" id="psr_otp" name="psr_otp" required maxlength="8" pattern="[0-9]{8}" autocomplete="one-time-code" inputmode="numeric" aria-describedby="psr-otp-instructions" autofocus></p>';
    echo '<p class="submit"><input type="submit" class="button button-primary button-large" value="Verifica e accedi"></p>';
    echo '</form>';
    echo '<form method="post" class="psr-otp-resend">';
    wp_nonce_field('psr_mfa_' . $ticket, 'psr_nonce');
    echo '<input type="hidden" name="psr_resend" value="1">';
    echo '<p><button type="submit" class="button">Invia nuovamente il codice (max 3)</button></p></form>';
    echo '<p class="psr-otp-help">Se la posta non arriva, contatta il gestore del portale.</p>';
    echo '<p class="psr-otp-help"><a href="' . esc_url(wp_login_url()) . '">Torna al login</a></p>';
    login_footer(); exit;
}
add_action('login_form_psr_mfa', 'psr_login_otp_page');

function psr_login_admin_menu() {
    if ((int)get_current_user_id() !== 1 || !current_user_can('manage_options')) { return; }
    add_management_page('PSR Sicurezza accessi', 'PSR Sicurezza accessi', 'manage_options', 'psr-login-security', 'psr_login_admin_page');
}
add_action('admin_menu', 'psr_login_admin_menu');
function psr_login_admin_page() {
    if ((int)get_current_user_id() !== 1 || !current_user_can('manage_options')) { wp_die('Non autorizzato', '', array('response'=>403)); }
    if (function_exists('psr_center_page')) { psr_center_page('otp'); return; }
    $user = get_userdata(1);
    $target = psr_login_email_target($user);
    $pinned = get_option('_psr_login_email_to', '');
    echo '<div class="wrap"><h1>PSR Sicurezza accessi (solo ID 1)</h1>';
    echo '<p><strong>OTP obbligatorio via email</strong> (8 cifre, 5 minuti, una sola volta).</p>';
    echo '<p>Destinatario: <strong>' . esc_html($target ? psr_login_mask_email_for_display($target) : 'NON CONFIGURATO') . '</strong>'; 
    echo $pinned ? ' (bloccato dopo prima verifica)</p>' : ' (sara\' bloccato alla prima verifica riuscita)</p>';
    echo '<p>Verifica che la consegna email WordPress/SMTP funzioni prima di distribuire questo modulo.</p>';
    echo '<p>Blocco IP: 5 tentativi = 10 min; 10 = 1 ora; 15 = 24 ore; 25 = 7 giorni.</p>';
    if (isset($_POST['psr_unban_ip'])) {
        check_admin_referer('psr_unban_ip');
        $ip = sanitize_text_field(wp_unslash($_POST['psr_unban_ip']));
        if (filter_var($ip, FILTER_VALIDATE_IP)) {
            delete_transient(psr_login_ip_key($ip));
            echo '<div class="notice notice-success"><p>Blocco IP revocato per ' . esc_html($ip) . '.</p></div>';
        } else { echo '<div class="notice notice-error"><p>Indirizzo IP non valido.</p></div>'; }
    }
    echo '<form method="post">'; wp_nonce_field('psr_unban_ip');
    echo '<label for="psr_unban_ip">Sblocca IP autorizzato:</label> <input id="psr_unban_ip" name="psr_unban_ip" type="text" placeholder="203.0.113.5" required> ';
    submit_button('Rimuovi blocco IP', 'secondary', 'submit', false);
    echo '</form><p>Se cambia la casella email o SMTP si interrompe, il recupero richiede accesso amministrativo a Plesk/WP-CLI, non dal login pubblico.</p></div>';
}

/** XML-RPC con password non supporta il passaggio OTP: negare autenticazioni legacy. */
function psr_login_xmlrpc_otp_gate($enabled) {
    if (defined('PSR_REQUIRE_EMAIL_OTP') && !PSR_REQUIRE_EMAIL_OTP) { return $enabled; }
    return false;
}
add_filter('xmlrpc_enabled','psr_login_xmlrpc_otp_gate',50);

/** Vietare a utenti differenti da ID 1 la gestione dei privilegi amministrativi. */
function psr_login_admin_guard_enabled() {
    return !defined('PSR_ADMIN_PRIVILEGE_GUARD') || (bool)PSR_ADMIN_PRIVILEGE_GUARD;
}
function psr_login_privilege_authorized() {
    if ((defined('WP_CLI') && WP_CLI)) { return true; }
    return (int)get_current_user_id() === 1 && current_user_can('manage_options') && psr_login_session_verified(1);
}
function psr_login_protect_privilege_caps($caps,$cap,$user_id,$args) {
    if (!psr_login_admin_guard_enabled() || (defined('WP_CLI') && WP_CLI)) { return $caps; }
    if ($cap==='edit_user' && (int)($args[0]??0)===1 && !psr_login_privilege_authorized()) { return array('do_not_allow'); }
    if (in_array($cap,array('promote_users','promote_user','delete_users','delete_user','remove_user',
        'install_plugins','upload_plugins','activate_plugins','update_plugins','delete_plugins','edit_plugins',
        'edit_files','switch_themes','edit_themes','install_themes','upload_themes','delete_themes','update_themes','update_core'),true)
        && !psr_login_privilege_authorized()) { return array('do_not_allow'); }
    return $caps;
}
add_filter('map_meta_cap','psr_login_protect_privilege_caps',20,4);
/** Protegge anche gli aggiornamenti effettuati da codice che ignora i normali capability check. */
function psr_login_guard_admin_role($user_id,$role,$old_roles) {
    static $reverting=false;
    if ($reverting || !psr_login_admin_guard_enabled() || $role!=='administrator'
        || in_array('administrator',(array)$old_roles,true) || (int)$user_id===1
        || psr_login_privilege_authorized()) { return; }
    $reverting=true;
    $user=get_userdata((int)$user_id);
    if ($user instanceof WP_User) {
        // La nuova creazione resta possibile, ma senza privilegi amministrativi.
        $previous=array_values(array_filter((array)$old_roles,'is_string'));
        $user->set_role($previous ? $previous[0] : 'subscriber');
    }
    $reverting=false;
    if (function_exists('psr_center_log_event')) {
        psr_center_log_event('admin_role_denied','critical',psr_login_ip(),
            $user instanceof WP_User ? $user->user_login : '','','users',
            'Promozione ad amministratore annullata; autore ID '.(int)get_current_user_id());
    }
}
add_action('set_user_role','psr_login_guard_admin_role',5,3);
function psr_login_guard_added_role($user_id,$role) {
    if ($role!=='administrator') { return; }
    psr_login_guard_admin_role($user_id,$role,array());
}
add_action('add_user_role','psr_login_guard_added_role',5,2);
