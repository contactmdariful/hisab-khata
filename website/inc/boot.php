<?php
declare(strict_types=1);
define('ROOT', dirname(__DIR__));
date_default_timezone_set('Asia/Dhaka');
ini_set('display_errors', '0');

$cfgFile = getenv('HK_CONFIG') ?: ROOT . '/storage/config.php';
if (!is_file($cfgFile)) {
    if (basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'install.php') { header('Location: /install.php'); exit; }
    $CFG = null;
} else {
    $CFG = require $cfgFile;
}

if (PHP_SAPI !== 'cli') {
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
    session_start();
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

function db(): PDO {
    static $pdo;
    global $CFG;
    if (!$pdo) {
        $pdo = new PDO($CFG['dsn'], $CFG['db_user'] ?? null, $CFG['db_pass'] ?? null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $pdo;
}
function q(string $sql, array $p = []): PDOStatement { $s = db()->prepare($sql); $s->execute($p); return $s; }
function row(string $sql, array $p = []): ?array { return q($sql, $p)->fetch() ?: null; }
function rows(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(); }
function now(): string { return date('Y-m-d H:i:s'); }

function schema(PDO $pdo): void {
    $my = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $id = $my ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $end = $my ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    foreach ([
        "settings (k VARCHAR(64) PRIMARY KEY, v TEXT)",
        "admins (id $id, email VARCHAR(190) UNIQUE, pass VARCHAR(255), created_at DATETIME)",
        "orders (id $id, order_no VARCHAR(20) UNIQUE, token CHAR(32) UNIQUE, name VARCHAR(120), email VARCHAR(190), phone VARCHAR(20),
            amount INT, coupon VARCHAR(40), status VARCHAR(12), gateway VARCHAR(20), trx_id VARCHAR(80), meta TEXT,
            emailed_at DATETIME, mail_error TEXT, downloads INT DEFAULT 0, created_at DATETIME, paid_at DATETIME)",
        "payments (id $id, order_id INT, gateway VARCHAR(20), ref VARCHAR(80) UNIQUE, status VARCHAR(20), trx_id VARCHAR(80), note TEXT, created_at DATETIME)",
        "coupons (code VARCHAR(40) PRIMARY KEY, kind VARCHAR(8), value INT, active INT, expires_at DATE, max_uses INT)",
        "otps (id $id, email VARCHAR(190), code VARCHAR(255), tries INT DEFAULT 0, expires_at DATETIME, created_at DATETIME, ip VARCHAR(45))",
        "throttle (id $id, k VARCHAR(120), at DATETIME)",
        "events (id $id, name VARCHAR(40), channel VARCHAR(10), ok INT, note VARCHAR(300), at DATETIME)",
        "refund_requests (id $id, order_id INT, reason VARCHAR(600), status VARCHAR(12), created_at DATETIME)",
    ] as $t) $pdo->exec("CREATE TABLE IF NOT EXISTS $t$end");
}

const DEFAULTS = [
    'price' => '199', 'regular_price' => '499', 'offer_title' => 'লঞ্চ অফার', 'offer_ends' => '',
    'hero_title' => 'মাস শেষে ভাবছেন,', 'hero_mark' => 'টাকাগুলো গেল কোথায়?',
    'hero_text' => 'আয়, খরচ, ধার-দেনা আর বাজারের হিসাব গুছিয়ে রাখুন এক জায়গায়। লিখতে লাগে কয়েক সেকেন্ড, আর হিসাব থাকে আপনার নিজের হাতে।',
    'guarantee_text' => 'অ্যাপটি কিনে ৭ দিন ব্যবহার করুন। যদি মনে হয় আপনার কোনো উপকার হচ্ছে না, কেনার ৭ দিনের মধ্যে WhatsApp-এ জানান। আপনার টাকা ফেরত দেওয়া হবে।',
    'whatsapp' => '01976362960',
    'app_url' => 'https://github.com/contactmdariful/hisab-khata/releases/latest/download/hisab-khata.apk',
    'app_file' => '', 'app_version' => '', 'app_key_code' => '',
    'mail_subject' => 'আপনার হিসাব খাতা অ্যাপ ও অ্যাক্টিভেশন কি (অর্ডার {order_no})',
    'mail_body' => "আসসালামু আলাইকুম {name},\n\nহিসাব খাতা কেনার জন্য ধন্যবাদ। আপনার ৳{amount} পেমেন্ট আমরা পেয়েছি।\n\nঅ্যাপ ডাউনলোড: {download_link}\nঅ্যাক্টিভেশন কি: {key}\n\nইনস্টল করার নিয়ম:\n১. অ্যান্ড্রয়েড ফোনে ডাউনলোড লিংকে চাপ দিন।\n২. ফাইলটি খুলে ইনস্টল করুন। ফোন অনুমতি চাইলে অনুমতি দিন।\n৩. অ্যাপ খুলে আপনার Gmail দিন, তারপর অ্যাক্টিভেশন কি লিখুন।\n\nআপনার অর্ডার ও ডাউনলোড পরে দেখতে: {account_link}\n\nকোনো সমস্যা হলে WhatsApp: {whatsapp}",
    'smtp_host' => '', 'smtp_port' => '465', 'smtp_secure' => 'ssl', 'smtp_user' => '', 'smtp_pass' => '', 'smtp_from' => '', 'smtp_name' => 'হিসাব খাতা', 'notify_email' => '',
    'bkash_on' => '0', 'bkash_mode' => 'sandbox', 'bkash_user' => '', 'bkash_pass' => '', 'bkash_app_key' => '', 'bkash_app_secret' => '',
    'ps_on' => '0', 'ps_mode' => 'sandbox', 'ps_merchant' => '', 'ps_pass' => '',
    'meta_pixel' => '', 'meta_capi_token' => '', 'meta_test_code' => '', 'ga4_id' => '', 'ga4_secret' => '', 'gads_id' => '', 'gads_label' => '', 'clarity_id' => '',
    'admin_2fa' => '0', 'bkash_token' => '',
];
const SECRETS = ['smtp_pass', 'bkash_pass', 'bkash_app_key', 'bkash_app_secret', 'ps_pass', 'meta_capi_token', 'ga4_secret', 'app_key_code'];

function seal(string $s): string {
    global $CFG;
    if ($s === '') return '';
    $iv = random_bytes(12);
    $c = openssl_encrypt($s, 'aes-256-gcm', hash('sha256', $CFG['secret'], true), OPENSSL_RAW_DATA, $iv, $tag);
    return base64_encode($iv . $tag . $c);
}
function unseal(string $s): string {
    global $CFG;
    $r = base64_decode($s, true);
    if ($r === false || strlen($r) < 29) return '';
    $p = openssl_decrypt(substr($r, 28), 'aes-256-gcm', hash('sha256', $CFG['secret'], true), OPENSSL_RAW_DATA, substr($r, 0, 12), substr($r, 12, 16));
    return $p === false ? '' : $p;
}
function setting(string $k): string {
    static $all;
    if ($all === null || $k === '__reload') {
        $all = [];
        foreach (rows('SELECT k, v FROM settings') as $r) $all[$r['k']] = (string)$r['v'];
        if ($k === '__reload') return '';
    }
    if (!isset($all[$k])) return DEFAULTS[$k] ?? '';
    return in_array($k, SECRETS, true) ? unseal($all[$k]) : $all[$k];
}
function save_setting(string $k, string $v): void {
    if (in_array($k, SECRETS, true)) $v = seal($v);
    q('DELETE FROM settings WHERE k = ?', [$k]);
    q('INSERT INTO settings (k, v) VALUES (?, ?)', [$k, $v]);
    setting('__reload');
}

function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function base_url(): string {
    global $CFG;
    return rtrim($CFG['base_url'], '/');
}
function go(string $to): void { header('Location: ' . $to); exit; }
function ip(): string { return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45); }
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(16)); }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . csrf() . '">'; }
function check_csrf(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '-', (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('পেজটির মেয়াদ শেষ। পেছনে গিয়ে পেজ রিফ্রেশ করে আবার চেষ্টা করুন।');
    }
}
function throttled(string $k, int $max, int $minutes): bool {
    q('DELETE FROM throttle WHERE at < ?', [date('Y-m-d H:i:s', time() - 86400)]);
    $n = (int)row('SELECT COUNT(*) n FROM throttle WHERE k = ? AND at > ?', [$k, date('Y-m-d H:i:s', time() - $minutes * 60)])['n'];
    if ($n >= $max) return true;
    q('INSERT INTO throttle (k, at) VALUES (?, ?)', [$k, now()]);
    return false;
}

/** Current price; after the offer end date the regular price applies again. */
function pricing(): array {
    $price = max(1, (int)setting('price'));
    $reg = (int)setting('regular_price');
    $ends = setting('offer_ends');
    $title = setting('offer_title');
    if ($ends !== '' && date('Y-m-d') > $ends) {
        if ($reg > 0) $price = $reg;
        $reg = 0; $title = ''; $ends = '';
    }
    return ['price' => $price, 'regular' => $reg > $price ? $reg : 0, 'title' => $title, 'ends' => $ends];
}
/** Returns [amount, coupon code or '', error or '']. */
function apply_coupon(int $price, string $code): array {
    $code = strtoupper(trim($code));
    if ($code === '') return [$price, '', ''];
    $c = row('SELECT * FROM coupons WHERE code = ? AND active = 1', [$code]);
    $used = $c ? (int)row("SELECT COUNT(*) n FROM orders WHERE coupon = ? AND status = 'paid'", [$code])['n'] : 0;
    if (!$c || ($c['expires_at'] && date('Y-m-d') > $c['expires_at']) || ($c['max_uses'] > 0 && $used >= $c['max_uses']))
        return [$price, '', 'কুপন কোডটি সঠিক নয় বা মেয়াদ শেষ।'];
    $off = $c['kind'] === 'percent' ? (int)floor($price * min(100, (int)$c['value']) / 100) : (int)$c['value'];
    return [max(1, $price - $off), $code, ''];
}
function clean_phone(string $p): string {
    $p = strtr($p, ['০'=>'0','১'=>'1','২'=>'2','৩'=>'3','৪'=>'4','৫'=>'5','৬'=>'6','৭'=>'7','৮'=>'8','৯'=>'9']);
    $p = preg_replace('/\D/', '', $p);
    if (str_starts_with($p, '880')) $p = substr($p, 2);
    return preg_match('/^01[3-9]\d{8}$/', $p) ? $p : '';
}
function order_by_token(string $t): ?array {
    return preg_match('/^[a-f0-9]{32}$/', $t) ? row('SELECT * FROM orders WHERE token = ?', [$t]) : null;
}
function http_json(string $url, array $headers, ?array $body, bool $form = false): array {
    $ch = curl_init($url);
    $h = $headers;
    $h[] = 'Accept: application/json';
    $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10];
    if ($body !== null) {
        $o[CURLOPT_POST] = true;
        $o[CURLOPT_POSTFIELDS] = $form ? http_build_query($body) : json_encode($body);
        $h[] = 'Content-Type: ' . ($form ? 'application/x-www-form-urlencoded' : 'application/json');
    }
    $o[CURLOPT_HTTPHEADER] = $h;
    curl_setopt_array($ch, $o);
    $res = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);
    if ($res === false) return ['_error' => $err ?: 'network'];
    return json_decode((string)$res, true) ?: ['_error' => 'invalid response'];
}

require_once __DIR__ . '/mail.php';
require_once __DIR__ . '/track.php';
require_once __DIR__ . '/gateways.php';
require_once __DIR__ . '/view.php';

const SCHEMA_V = '2';
if ($CFG !== null && basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'install.php') {
    try { $v = setting('schema_v'); if ($v !== SCHEMA_V) { schema(db()); save_setting('schema_v', SCHEMA_V); } }
    catch (Throwable $ex) { error_log('hisab schema: ' . $ex->getMessage()); }
    capture_source();
}
