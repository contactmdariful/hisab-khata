<?php
require __DIR__ . '/inc/boot.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') go('/#checkout');
check_csrf();
$name = trim(mb_substr((string)($_POST['name'] ?? ''), 0, 120));
$email = strtolower(trim((string)($_POST['email'] ?? '')));
$phone = clean_phone((string)($_POST['phone'] ?? ''));
$fail = function (string $m) { $_SESSION['form'] = ['error' => $m] + array_intersect_key($_POST, array_flip(['name', 'email', 'phone', 'coupon', 'gateway'])); go('/#checkout'); };
if ($name === '') $fail('আপনার নাম লিখুন।');
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) $fail('সঠিক ইমেইল লিখুন।');
if ($phone === '') $fail('১১ সংখ্যার সঠিক মোবাইল নম্বর লিখুন।');
[$amount, $coupon, $err] = apply_coupon(pricing()['price'], (string)($_POST['coupon'] ?? ''));
if ($err !== '') $fail($err);
if (throttled('order:' . ip(), 10, 60)) $fail('অনেকবার চেষ্টা হয়েছে। কিছুক্ষণ পরে আবার চেষ্টা করুন।');
$token = bin2hex(random_bytes(16));
$no = 'HK' . date('ymd') . strtoupper(bin2hex(random_bytes(3)));
q('INSERT INTO orders (order_no, token, name, email, phone, amount, coupon, status, meta, created_at) VALUES (?,?,?,?,?,?,?,?,?,?)',
  [$no, $token, $name, $email, $phone, $amount, $coupon, 'pending', json_encode(visitor_meta()), now()]);
$_SESSION['orders'][$token] = true;
unset($_SESSION['form']);
$order = row('SELECT * FROM orders WHERE token = ?', [$token]);

// ফর্মে বাছা গেটওয়েতে সরাসরি; শুরু না হলে পেমেন্ট পেজে আবার চেষ্টা করা যাবে
$gws = gateways_enabled();
$gateway = (string)($_POST['gateway'] ?? '');
if (!isset($gws[$gateway])) $gateway = count($gws) === 1 ? (string)array_key_first($gws) : '';
$next = '/pay.php?o=' . $token;
if ($gateway !== '') {
    $_SESSION['lead'][$token] = true;
    $r = start_payment($order, $gateway);
    if (isset($r['url'])) $next = $r['url'];
    else { error_log("hisab pay $gateway: " . $r['error']); $next .= '&err=1'; }
}

// ক্রেতাকে পাঠানোর পরে: অ্যাডমিনকে ইমেইল ও সার্ভার ইভেন্ট
$eid = fn(string $k) => preg_match('/^[A-Za-z0-9.]{8,60}$/', (string)($_POST[$k] ?? '')) ? (string)$_POST[$k] : $k . '.' . bin2hex(random_bytes(6));
$events = $gateway !== '' ? ['Lead' => $eid('eid_lead'), 'AddPaymentInfo' => $eid('eid_pay')] : [];
register_shutdown_function(function () use ($order, $events) {
    session_write_close();
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    notify_admin('New order submitted', $order, 'Payment: not completed yet');
    if (tid('meta_pixel') !== '' && setting('meta_capi_token') !== '') {
        $visitor = json_decode((string)$order['meta'], true) ?: [];
        foreach ($events as $name => $id) send_meta($name, meta_payload($name, $id, (int)$order['amount'], $visitor, $order, base_url() . '/'));
    }
});
go($next);
