<?php
require __DIR__ . '/inc/boot.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') go('/#checkout');
check_csrf();
$name = trim(mb_substr((string)($_POST['name'] ?? ''), 0, 120));
$email = strtolower(trim((string)($_POST['email'] ?? '')));
$phone = clean_phone((string)($_POST['phone'] ?? ''));
$fail = function (string $m) { $_SESSION['form'] = ['error' => $m] + array_intersect_key($_POST, array_flip(['name', 'email', 'phone', 'coupon'])); go('/#checkout'); };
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
// অ্যাডমিনকে খবর: ক্রেতাকে পেমেন্ট পেজে পাঠানোর পরে, যাতে তাকে অপেক্ষা করতে না হয়
$order = row('SELECT * FROM orders WHERE token = ?', [$token]);
register_shutdown_function(function () use ($order) {
    session_write_close();
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    notify_admin('New order submitted', $order, 'Payment: not completed yet');
});
go('/pay.php?o=' . $token);
