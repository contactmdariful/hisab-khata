<?php
require dirname(__DIR__) . '/inc/boot.php';

function admin_top(string $title, bool $nav = true): void {
    $p = $_GET['p'] ?? 'home'; ?>
<!doctype html><html lang="bn"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title><?= e($title) ?> | অ্যাডমিন</title><link rel="stylesheet" href="/assets/app.css"><link rel="stylesheet" href="/assets/admin.css"></head><body class="plain">
<header class="top adm"><b>হিসাব খাতা অ্যাডমিন</b><?php if ($nav): ?><nav>
<?php foreach (['home'=>'ড্যাশবোর্ড','orders'=>'অর্ডার','offers'=>'দাম ও অফার','content'=>'পেজের লেখা','app'=>'অ্যাপ ও কি','email'=>'ইমেইল','payment'=>'পেমেন্ট গেটওয়ে','tracking'=>'ট্র্যাকিং','security'=>'নিরাপত্তা'] as $k => $t) echo '<a class="' . ($p === $k ? 'on' : '') . '" href="?p=' . $k . '">' . $t . '</a>'; ?>
<form method="post" action="?p=logout"><?= csrf_field() ?><button>লগআউট</button></form></nav><?php endif ?></header>
<main class="wrap"><?php if (!empty($_SESSION['flash'])) { [$ok, $m] = $_SESSION['flash']; unset($_SESSION['flash']); echo '<p class="' . ($ok ? 'ok' : 'err') . '">' . e($m) . '</p>'; } ?>
<h1><?= e($title) ?></h1>
<?php }
function admin_end(): void { echo '</main></body></html>'; }
function done(string $p, string $msg, bool $ok = true): void { $_SESSION['flash'] = [$ok, $msg]; go('?p=' . $p); }
/** One form row. Secret fields are never sent back to the browser. */
function field(string $k, string $label, string $type = 'text', string $hint = '', array $options = []): void {
    $v = setting($k);
    echo '<label>' . e($label);
    if ($options) {
        echo "<select name=\"$k\">";
        foreach ($options as $ov => $ot) echo '<option value="' . e($ov) . '"' . ((string)$ov === $v ? ' selected' : '') . '>' . e($ot) . '</option>';
        echo '</select>';
    } elseif ($type === 'textarea') echo "<textarea name=\"$k\" rows=\"" . ($k === 'mail_body' ? 16 : 4) . '">' . e($v) . '</textarea>';
    elseif (in_array($k, SECRETS, true) && $k !== 'app_key_code') echo "<input name=\"$k\" type=\"password\" autocomplete=\"new-password\" placeholder=\"" . ($v !== '' ? 'সেভ করা আছে, বদলাতে চাইলে নতুনটি লিখুন' : '') . '">';
    else echo "<input name=\"$k\" type=\"$type\" value=\"" . e($v) . '">';
    if ($hint) echo '<small>' . e($hint) . '</small>';
    echo '</label>';
}
function save_fields(array $keys): void {
    foreach ($keys as $k) {
        if (!isset($_POST[$k])) continue;
        $v = str_replace("\r\n", "\n", trim((string)$_POST[$k]));
        if ($v === '' && in_array($k, SECRETS, true) && $k !== 'app_key_code') continue;
        save_setting($k, $v);
    }
}

$p = (string)($_GET['p'] ?? 'home');
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($post && !$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) done('app', 'ফাইলটি হোস্টিংয়ের আপলোড সীমার চেয়ে বড়। GitHub লিংক ব্যবহার করুন বা সীমা বাড়ান।', false);
if ($post) check_csrf();

/* ---------- sign in ---------- */
if (empty($_SESSION['admin'])) {
    $err = '';
    if ($post && isset($_POST['email'])) {
        $email = strtolower(trim((string)$_POST['email']));
        if (throttled('adm:' . ip(), 8, 15)) $err = 'অনেকবার ভুল হয়েছে। ১৫ মিনিট পরে চেষ্টা করুন।';
        else {
            $a = row('SELECT * FROM admins WHERE email = ?', [$email]);
            if ($a && password_verify((string)$_POST['password'], $a['pass'])) {
                session_regenerate_id(true);
                if (setting('admin_2fa') === '1') {
                    $code = (string)random_int(100000, 999999);
                    $sent = send_mail($email, "অ্যাডমিন লগইন কোড: $code", "আপনার অ্যাডমিন লগইন কোড: $code\n১০ মিনিট কাজ করবে।");
                    if ($sent === '') { $_SESSION['adm2'] = ['id' => $a['id'], 'h' => password_hash($code, PASSWORD_DEFAULT), 'exp' => time() + 600, 'n' => 0]; go('?'); }
                    $err = 'কোড পাঠানো যায়নি: ' . $sent;
                } else { $_SESSION['admin'] = $a['id']; go('?'); }
            } else $err = 'ইমেইল বা পাসওয়ার্ড সঠিক নয়।';
        }
    } elseif ($post && isset($_POST['code']) && !empty($_SESSION['adm2'])) {
        $c = &$_SESSION['adm2'];
        if ($c['exp'] > time() && ++$c['n'] <= 5 && password_verify(trim((string)$_POST['code']), $c['h'])) {
            $_SESSION['admin'] = $c['id']; unset($_SESSION['adm2']); session_regenerate_id(true); go('?');
        }
        if ($c['n'] >= 5 || $c['exp'] <= time()) unset($_SESSION['adm2']);
        $err = 'কোড সঠিক নয়।';
    }
    admin_top('অ্যাডমিন লগইন', false);
    echo '<div class="card narrow">' . ($err ? '<p class="err">' . e($err) . '</p>' : '') . '<form method="post">' . csrf_field();
    if (!empty($_SESSION['adm2'])) echo '<label>ইমেইলে পাওয়া কোড<input name="code" inputmode="numeric" required></label>';
    else echo '<label>ইমেইল<input name="email" type="email" required></label><label>পাসওয়ার্ড<input name="password" type="password" required></label>';
    echo '<button class="btn">লগইন</button></form></div>';
    admin_end(); exit;
}
if ($p === 'logout' && $post) { $_SESSION = []; session_destroy(); go('?'); }

/* ---------- actions ---------- */
if ($post) {
    $do = (string)($_POST['do'] ?? '');
    if ($p === 'orders') {
        $o = row('SELECT * FROM orders WHERE id = ?', [(int)($_POST['id'] ?? 0)]);
        if (!$o) done('orders', 'অর্ডার পাওয়া যায়নি।', false);
        $back = 'orders&id=' . $o['id'];
        if ($do === 'mail') { $err = send_order_mail($o); done($back, $err === '' ? 'ইমেইল পাঠানো হয়েছে।' : 'পাঠানো যায়নি: ' . $err, $err === ''); }
        if ($do === 'paid') { $ok = mark_paid((int)$o['id'], 'manual', trim((string)($_POST['trx'] ?? ''))); done($back, $ok ? 'পেইড করা হয়েছে এবং ইমেইল পাঠানোর চেষ্টা হয়েছে।' : 'এই অর্ডার বদলানো যায় না।', $ok); }
        if ($do === 'verify') {
            foreach (rows('SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC', [$o['id']]) as $pm) $pm['gateway'] === 'bkash' ? verify_bkash($pm['ref'], false) : verify_paystation($pm['ref']);
            $st = row('SELECT status FROM orders WHERE id = ?', [$o['id']])['status'];
            done($back, 'গেটওয়ের সাথে মিলিয়ে দেখা হয়েছে। অবস্থা: ' . $st);
        }
        if ($do === 'refund') { q("UPDATE orders SET status = 'refunded' WHERE id = ? AND status = 'paid'", [$o['id']]); done($back, 'রিফান্ড হিসেবে চিহ্নিত হয়েছে। টাকা আপনাকে বিকাশ/PayStation থেকে ফেরত দিতে হবে।'); }
        done($back, 'কিছু হয়নি।', false);
    }
    if ($p === 'offers') {
        if ($do === 'price') {
            if ((int)($_POST['price'] ?? 0) < 1) done('offers', 'দাম ঠিকভাবে লিখুন।', false);
            save_fields(['price', 'regular_price', 'offer_title', 'offer_ends']); done('offers', 'দাম ও অফার সেভ হয়েছে।');
        }
        if ($do === 'coupon') {
            $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)($_POST['code'] ?? '')));
            $val = (int)($_POST['value'] ?? 0);
            if ($code === '' || $val < 1) done('offers', 'কুপন কোড ও ছাড় লিখুন।', false);
            q('DELETE FROM coupons WHERE code = ?', [$code]);
            q('INSERT INTO coupons (code, kind, value, active, expires_at, max_uses) VALUES (?,?,?,1,?,?)',
              [$code, $_POST['kind'] === 'percent' ? 'percent' : 'flat', $val, ($_POST['expires'] ?? '') ?: null, max(0, (int)($_POST['max'] ?? 0))]);
            done('offers', 'কুপন সেভ হয়েছে।');
        }
        if ($do === 'delcoupon') { q('DELETE FROM coupons WHERE code = ?', [(string)$_POST['code']]); done('offers', 'কুপন মুছে ফেলা হয়েছে।'); }
    }
    if ($p === 'content') { save_fields(['hero_title', 'hero_mark', 'hero_text', 'guarantee_text', 'whatsapp']); done('content', 'সেভ হয়েছে।'); }
    if ($p === 'app') {
        $f = $_FILES['apk'] ?? null;
        if ($do === 'remove') { @unlink(ROOT . '/storage/apk/' . basename(setting('app_file'))); save_setting('app_file', ''); done('app', 'আপলোড করা ফাইল সরানো হয়েছে। এখন লিংক থেকে ডাউনলোড হবে।'); }
        if (($_POST['app_url'] ?? '') !== '' && !preg_match('~^https://~', trim($_POST['app_url']))) done('app', 'লিংক https:// দিয়ে শুরু হতে হবে।', false);
        save_fields(['app_url', 'app_version', 'app_key_code']);
        if ($f && $f['error'] !== UPLOAD_ERR_NO_FILE) {
            if ($f['error'] !== UPLOAD_ERR_OK) done('app', 'আপলোড হয়নি। ফাইল হয়তো হোস্টিংয়ের সীমার চেয়ে বড়।', false);
            if (!str_ends_with(strtolower($f['name']), '.apk') || file_get_contents($f['tmp_name'], false, null, 0, 2) !== 'PK') done('app', 'শুধু APK ফাইল দিন।', false);
            $name = bin2hex(random_bytes(12)) . '.apk';
            if (!move_uploaded_file($f['tmp_name'], ROOT . '/storage/apk/' . $name)) done('app', 'ফাইল রাখা যায়নি।', false);
            $old = setting('app_file'); if ($old !== '') @unlink(ROOT . '/storage/apk/' . basename($old));
            save_setting('app_file', $name);
        }
        done('app', 'সেভ হয়েছে।');
    }
    if ($p === 'email') {
        save_fields(['smtp_host', 'smtp_port', 'smtp_secure', 'smtp_user', 'smtp_pass', 'smtp_from', 'smtp_name', 'notify_email', 'mail_subject', 'mail_body']);
        if ($do === 'test') {
            $to = trim((string)($_POST['test_to'] ?? ''));
            if (!filter_var($to, FILTER_VALIDATE_EMAIL)) done('email', 'টেস্টের জন্য সঠিক ইমেইল দিন।', false);
            $v = order_vars(['name' => 'টেস্ট ক্রেতা', 'order_no' => 'HK-TEST', 'amount' => pricing()['price'], 'token' => str_repeat('0', 32)]);
            $err = send_mail($to, strtr(setting('mail_subject'), $v), strtr(setting('mail_body'), $v));
            done('email', $err === '' ? "টেস্ট ইমেইল $to-এ পাঠানো হয়েছে।" : 'পাঠানো যায়নি: ' . $err, $err === '');
        }
        done('email', 'সেভ হয়েছে।');
    }
    if ($p === 'payment') {
        save_fields(['bkash_on', 'bkash_mode', 'bkash_user', 'bkash_pass', 'bkash_app_key', 'bkash_app_secret', 'ps_on', 'ps_mode', 'ps_merchant', 'ps_pass']);
        if ($do === 'testbkash') { $t = bkash_token(true); done('payment', isset($t['error']) ? 'বিকাশ সংযোগ হয়নি: ' . $t['error'] : 'বিকাশ সংযোগ ঠিক আছে।', !isset($t['error'])); }
        done('payment', 'সেভ হয়েছে।');
    }
    if ($p === 'tracking') { save_fields(['meta_pixel', 'meta_capi_token', 'meta_test_code', 'ga4_id', 'ga4_secret', 'gads_id', 'gads_label', 'clarity_id']); done('tracking', 'সেভ হয়েছে।'); }
    if ($p === 'security') {
        $a = row('SELECT * FROM admins WHERE id = ?', [$_SESSION['admin']]);
        if ($do === 'pass') {
            if (!password_verify((string)$_POST['old'], $a['pass'])) done('security', 'বর্তমান পাসওয়ার্ড সঠিক নয়।', false);
            if (strlen((string)$_POST['new']) < 10) done('security', 'নতুন পাসওয়ার্ড কমপক্ষে ১০ অক্ষর দিন।', false);
            q('UPDATE admins SET pass = ? WHERE id = ?', [password_hash((string)$_POST['new'], PASSWORD_DEFAULT), $a['id']]);
            done('security', 'পাসওয়ার্ড বদলানো হয়েছে।');
        }
        if ($do === '2fa') {
            if ($_POST['admin_2fa'] === '1') {
                $err = send_mail($a['email'], 'ইমেইল কোড চালু হচ্ছে', 'এই মেইলটি পেলে আপনার অ্যাডমিন লগইনে ইমেইল কোড কাজ করবে।');
                if ($err !== '') done('security', 'আগে SMTP ঠিক করুন, না হলে লগইন আটকে যাবে: ' . $err, false);
            }
            save_fields(['admin_2fa']); done('security', 'সেভ হয়েছে।');
        }
    }
}

if ($p === 'export') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="orders.csv"');
    $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['order', 'date', 'name', 'phone', 'email', 'amount', 'coupon', 'status', 'gateway', 'trx'], ',', '"', '');
    $safe = fn($v) => preg_match('/^[=+\-@\t\r]/', (string)$v) ? "'" . $v : $v;
    foreach (rows('SELECT * FROM orders ORDER BY id DESC') as $o) fputcsv($out, array_map($safe, [$o['order_no'], $o['created_at'], $o['name'], $o['phone'], $o['email'], $o['amount'], $o['coupon'], $o['status'], $o['gateway'], $o['trx_id']]), ',', '"', '');
    exit;
}

/* ---------- pages ---------- */
$names = ['paid' => 'পেইড', 'pending' => 'অসম্পূর্ণ', 'failed' => 'ব্যর্থ', 'cancelled' => 'বাতিল', 'refunded' => 'রিফান্ড'];
function table_orders(array $list, array $names): void {
    echo '<div class="scroll"><table><tr><th>অর্ডার</th><th>ক্রেতা</th><th>টাকা</th><th>অবস্থা</th><th>সময়</th></tr>';
    foreach ($list as $o) echo '<tr><td><a href="?p=orders&id=' . $o['id'] . '">' . e($o['order_no']) . '</a></td><td>' . e($o['name']) . '<br><small>' . e($o['phone']) . '</small></td><td>৳' . e($o['amount']) . '</td><td><span class="tag ' . e($o['status']) . '">' . e($names[$o['status']] ?? $o['status']) . '</span></td><td>' . e(date('d/m H:i', strtotime($o['created_at']))) . '</td></tr>';
    if (!$list) echo '<tr><td colspan="5">এখনো কোনো অর্ডার নেই।</td></tr>';
    echo '</table></div>';
}

if ($p === 'orders' && isset($_GET['id'])) {
    $o = row('SELECT * FROM orders WHERE id = ?', [(int)$_GET['id']]);
    if (!$o) done('orders', 'অর্ডার পাওয়া যায়নি।', false);
    admin_top('অর্ডার ' . $o['order_no']);
    echo '<div class="card"><dl>';
    foreach (['নাম' => $o['name'], 'মোবাইল' => $o['phone'], 'ইমেইল' => $o['email'], 'টাকা' => '৳' . $o['amount'], 'কুপন' => $o['coupon'] ?: '-', 'অবস্থা' => $names[$o['status']] ?? $o['status'], 'গেটওয়ে' => $o['gateway'] ?: '-', 'ট্রানজ্যাকশন আইডি' => $o['trx_id'] ?: '-', 'অর্ডারের সময়' => $o['created_at'], 'পেমেন্টের সময়' => $o['paid_at'] ?: '-', 'ডাউনলোড' => $o['downloads'] . ' বার', 'ইমেইল' . ' গেছে' => $o['emailed_at'] ?: ($o['mail_error'] ?: '-')] as $k => $v) echo '<dt>' . e($k) . '</dt><dd>' . e($v) . '</dd>';
    echo '</dl><p><a href="https://wa.me/88' . e($o['phone']) . '" rel="noreferrer">WhatsApp-এ মেসেজ দিন</a></p></div><div class="card">';
    $act = function (string $do, string $label, string $cls = '', string $extra = '') use ($o) {
        echo '<form method="post" action="?p=orders">' . csrf_field() . '<input type="hidden" name="id" value="' . $o['id'] . '"><input type="hidden" name="do" value="' . $do . '">' . $extra . '<button class="btn ' . $cls . '">' . $label . '</button></form>';
    };
    if ($o['status'] === 'paid') { $act('mail', 'ইমেইল আবার পাঠান'); $act('refund', 'রিফান্ড হিসেবে চিহ্নিত করুন', 'line', '<label class="check"><input type="checkbox" required> টাকা ফেরত দিয়েছি বা দিচ্ছি</label>'); }
    elseif ($o['status'] !== 'refunded') {
        $act('verify', 'গেটওয়ের সাথে মিলিয়ে দেখুন', 'green');
        $act('paid', 'হাতে পেইড করুন', 'line', '<label>ট্রানজ্যাকশন আইডি বা নোট<input name="trx" required></label>');
    }
    echo '</div><h3>পেমেন্টের চেষ্টা</h3><div class="scroll"><table><tr><th>গেটওয়ে</th><th>রেফারেন্স</th><th>ফল</th><th>TrxID</th></tr>';
    foreach (rows('SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC', [$o['id']]) as $pm) echo '<tr><td>' . e($pm['gateway']) . '</td><td>' . e($pm['ref']) . '</td><td>' . e($pm['status']) . '</td><td>' . e($pm['trx_id']) . '</td></tr>';
    echo '</table></div>';
} elseif ($p === 'orders') {
    admin_top('অর্ডার');
    $st = (string)($_GET['s'] ?? ''); $find = trim((string)($_GET['q'] ?? ''));
    $w = []; $a = [];
    if ($st === 'open') $w[] = "status IN ('pending','failed','cancelled')";
    elseif (isset($names[$st])) { $w[] = 'status = ?'; $a[] = $st; }
    if ($find !== '') { $w[] = '(order_no LIKE ? OR name LIKE ? OR phone LIKE ? OR email LIKE ? OR trx_id LIKE ?)'; array_push($a, ...array_fill(0, 5, "%$find%")); }
    echo '<form class="filter"><input type="hidden" name="p" value="orders"><input name="q" value="' . e($find) . '" placeholder="নাম, নম্বর, ইমেইল, অর্ডার বা TrxID"><select name="s"><option value="">সব</option><option value="paid"' . ($st === 'paid' ? ' selected' : '') . '>পেইড</option><option value="open"' . ($st === 'open' ? ' selected' : '') . '>অসম্পূর্ণ অর্ডার</option><option value="refunded"' . ($st === 'refunded' ? ' selected' : '') . '>রিফান্ড</option></select><button class="btn">খুঁজুন</button></form>';
    table_orders(rows('SELECT * FROM orders' . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY id DESC LIMIT 200', $a), $names);
    echo '<p><a href="?p=export">সব অর্ডার CSV ডাউনলোড</a></p>';
} elseif ($p === 'offers') {
    admin_top('দাম ও অফার');
    echo '<div class="card"><form method="post" action="?p=offers">' . csrf_field() . '<input type="hidden" name="do" value="price">';
    field('price', 'বিক্রয় দাম (৳)', 'number');
    field('regular_price', 'আসল দাম (৳)', 'number', 'বিক্রয় দামের চেয়ে বেশি হলে কাটা দাগসহ দেখাবে। না থাকলে ফাঁকা রাখুন।');
    field('offer_title', 'অফারের নাম', 'text', 'যেমন: নতুন বছরের অফার');
    field('offer_ends', 'অফার শেষের তারিখ', 'date', 'এই দিনের পর দাম নিজে থেকে আসল দামে ফিরে যাবে।');
    echo '<button class="btn">সেভ করুন</button></form></div><div class="card"><h3>কুপন</h3><form method="post" action="?p=offers">' . csrf_field() . '<input type="hidden" name="do" value="coupon">
      <label>কোড<input name="code" required></label><label>ছাড়ের ধরন<select name="kind"><option value="flat">টাকা</option><option value="percent">শতাংশ</option></select></label>
      <label>ছাড়<input name="value" type="number" min="1" required></label><label>মেয়াদ<input name="expires" type="date"></label><label>সর্বোচ্চ কতবার (0 = সীমা নেই)<input name="max" type="number" value="0" min="0"></label><button class="btn">কুপন যোগ করুন</button></form>';
    foreach (rows('SELECT * FROM coupons ORDER BY code') as $c) echo '<form class="row" method="post" action="?p=offers">' . csrf_field() . '<input type="hidden" name="do" value="delcoupon"><input type="hidden" name="code" value="' . e($c['code']) . '"><span><b>' . e($c['code']) . '</b> · ' . ($c['kind'] === 'percent' ? e($c['value']) . '%' : '৳' . e($c['value'])) . ($c['expires_at'] ? ' · ' . e($c['expires_at']) . ' পর্যন্ত' : '') . '</span><button>মুছুন</button></form>';
    echo '</div>';
} elseif ($p === 'content') {
    admin_top('পেজের লেখা');
    echo '<div class="card"><form method="post" action="?p=content">' . csrf_field();
    field('hero_title', 'হিরো শিরোনাম (সাদা অংশ)'); field('hero_mark', 'হিরো শিরোনাম (হলুদ অংশ)'); field('hero_text', 'হিরোর বর্ণনা', 'textarea');
    field('guarantee_text', 'গ্যারান্টির লেখা', 'textarea'); field('whatsapp', 'WhatsApp নম্বর');
    echo '<button class="btn">সেভ করুন</button></form></div>';
} elseif ($p === 'app') {
    admin_top('অ্যাপ ও অ্যাক্টিভেশন কি');
    echo '<div class="card"><form method="post" action="?p=app" enctype="multipart/form-data">' . csrf_field();
    field('app_key_code', 'অ্যাক্টিভেশন কি', 'text', 'পেমেন্টের পর ক্রেতা এটি পেজে ও ইমেইলে পাবেন।');
    field('app_url', 'অ্যাপ ডাউনলোড লিংক', 'url', 'GitHub-এর লিংক দেওয়া থাকলে নতুন ভার্সন নিজে থেকেই পাওয়া যাবে।');
    field('app_version', 'ভার্সন (শুধু আপনার মনে রাখার জন্য)');
    echo '<label>অথবা APK ফাইল আপলোড<input type="file" name="apk" accept=".apk"><small>ফাইল আপলোড করলে লিংকের বদলে এই ফাইলই দেওয়া হবে। সীমা ' . e(ini_get('upload_max_filesize')) . '।</small></label><button class="btn">সেভ করুন</button></form>';
    if (setting('app_file') !== '') echo '<form method="post" action="?p=app">' . csrf_field() . '<input type="hidden" name="do" value="remove"><p class="ok">আপলোড করা APK থেকে ডাউনলোড হচ্ছে।</p><button class="btn line">ফাইলটি সরান</button></form>';
    echo '</div>';
} elseif ($p === 'email') {
    admin_top('ইমেইল (SMTP ও টেমপ্লেট)');
    echo '<form method="post" action="?p=email">' . csrf_field() . '<div class="card"><h3>SMTP</h3>';
    field('smtp_host', 'SMTP হোস্ট', 'text', 'যেমন: mail.hisabkhata.site'); field('smtp_port', 'পোর্ট', 'number'); field('smtp_secure', 'নিরাপত্তা', 'text', '', ['ssl' => 'SSL (465)', 'tls' => 'TLS (587)']);
    field('smtp_user', 'ইউজার (ইমেইল)'); field('smtp_pass', 'পাসওয়ার্ড'); field('smtp_from', 'প্রেরক ইমেইল', 'email'); field('smtp_name', 'প্রেরকের নাম'); field('notify_email', 'নতুন অর্ডারের খবর যে ইমেইলে চান', 'email');
    echo '</div><div class="card"><h3>অর্ডারের ইমেইল</h3>';
    field('mail_subject', 'বিষয়'); field('mail_body', 'লেখা', 'textarea', 'ব্যবহার করতে পারেন: {name} {order_no} {amount} {download_link} {key} {account_link} {whatsapp}');
    echo '<button class="btn" name="do" value="save">সেভ করুন</button><label>টেস্ট ইমেইল যাবে<input name="test_to" type="email"></label><button class="btn line" name="do" value="test">সেভ করে টেস্ট পাঠান</button></div></form>';
} elseif ($p === 'payment') {
    admin_top('পেমেন্ট গেটওয়ে');
    $mode = ['sandbox' => 'টেস্ট (Sandbox)', 'live' => 'লাইভ'];
    echo '<form method="post" action="?p=payment">' . csrf_field() . '<div class="card"><h3>বিকাশ (Tokenized Checkout)</h3>';
    field('bkash_on', 'অবস্থা', 'text', '', ['0' => 'বন্ধ', '1' => 'চালু']); field('bkash_mode', 'মোড', 'text', '', $mode);
    field('bkash_user', 'Username'); field('bkash_pass', 'Password'); field('bkash_app_key', 'App Key'); field('bkash_app_secret', 'App Secret');
    echo '<button class="btn line" name="do" value="testbkash">সেভ করে সংযোগ পরীক্ষা</button></div><div class="card"><h3>PayStation</h3>';
    field('ps_on', 'অবস্থা', 'text', '', ['0' => 'বন্ধ', '1' => 'চালু']); field('ps_mode', 'মোড', 'text', '', $mode);
    field('ps_merchant', 'Merchant ID'); field('ps_pass', 'Password');
    echo '<p class="muted">PayStation ড্যাশবোর্ডে IPN URL দিন: <b>' . e(base_url()) . '/ipn-paystation.php</b></p><button class="btn" name="do" value="save">সেভ করুন</button></div></form>';
} elseif ($p === 'tracking') {
    admin_top('ট্র্যাকিং');
    echo '<div class="card"><form method="post" action="?p=tracking">' . csrf_field();
    field('meta_pixel', 'Meta Pixel ID'); field('meta_capi_token', 'Conversions API Access Token (সার্ভার ট্র্যাকিং)'); field('meta_test_code', 'Test Event Code', 'text', 'পরীক্ষা শেষে ফাঁকা করে দিন।');
    field('ga4_id', 'GA4 Measurement ID', 'text', 'G-XXXXXXX'); field('ga4_secret', 'GA4 API Secret (সার্ভার থেকে purchase পাঠাতে)');
    field('gads_id', 'Google Ads Conversion ID', 'text', 'AW-XXXXXXX'); field('gads_label', 'Google Ads Conversion Label'); field('clarity_id', 'Microsoft Clarity Project ID');
    echo '<button class="btn">সেভ করুন</button></form></div>';
} elseif ($p === 'security') {
    admin_top('নিরাপত্তা');
    echo '<div class="card"><h3>পাসওয়ার্ড বদলান</h3><form method="post" action="?p=security">' . csrf_field() . '<input type="hidden" name="do" value="pass"><label>বর্তমান পাসওয়ার্ড<input name="old" type="password" required></label><label>নতুন পাসওয়ার্ড<input name="new" type="password" minlength="10" required></label><button class="btn">বদলান</button></form></div>';
    echo '<div class="card"><form method="post" action="?p=security">' . csrf_field() . '<input type="hidden" name="do" value="2fa">';
    field('admin_2fa', 'লগইনে ইমেইল কোড', 'text', 'চালু করার আগে SMTP ঠিক থাকতে হবে।', ['0' => 'বন্ধ', '1' => 'চালু']);
    echo '<button class="btn">সেভ করুন</button></form></div>';
} else {
    admin_top('ড্যাশবোর্ড');
    $sum = fn(string $from) => row("SELECT COUNT(*) n, COALESCE(SUM(amount),0) t FROM orders WHERE status = 'paid' AND paid_at >= ?", [$from]);
    $today = $sum(date('Y-m-d 00:00:00')); $month = $sum(date('Y-m-01 00:00:00')); $all = $sum('2000-01-01');
    $open = row("SELECT COUNT(*) n FROM orders WHERE status IN ('pending','failed','cancelled')")['n'];
    echo '<div class="stats">';
    foreach (['আজকের বিক্রি' => ['৳' . $today['t'], $today['n'] . 'টি'], 'এই মাসে' => ['৳' . $month['t'], $month['n'] . 'টি'], 'মোট বিক্রি' => ['৳' . $all['t'], $all['n'] . 'টি'], 'অসম্পূর্ণ অর্ডার' => [$open, 'ফলোআপ করুন']] as $k => $v) echo '<div class="card"><small>' . $k . '</small><strong>' . e($v[0]) . '</strong><small>' . e($v[1]) . '</small></div>';
    echo '</div>';
    $todo = [];
    if (setting('app_key_code') === '') $todo['app'] = 'অ্যাক্টিভেশন কি বসান';
    if (setting('smtp_host') === '') $todo['email'] = 'SMTP সেট করুন';
    if (!gateways_enabled()) $todo['payment'] = 'পেমেন্ট গেটওয়ে চালু করুন';
    if ($todo) { echo '<div class="card"><h3>চালু করার আগে বাকি</h3><ul>'; foreach ($todo as $k => $t) echo '<li><a href="?p=' . $k . '">' . $t . '</a></li>'; echo '</ul></div>'; }
    echo '<h3>সাম্প্রতিক অর্ডার</h3>';
    table_orders(rows('SELECT * FROM orders ORDER BY id DESC LIMIT 10'), $names);
}
admin_end();
