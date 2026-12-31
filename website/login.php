<?php
require __DIR__ . '/inc/boot.php';
if (!empty($_SESSION['customer'])) go('/account.php');
$msg = ''; $step = empty($_SESSION['otp_for']) ? 1 : 2;
if (isset($_GET['new'])) { unset($_SESSION['otp_for']); $step = 1; }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    if (isset($_POST['who'])) {
        $who = strtolower(trim((string)$_POST['who']));
        $phone = clean_phone($who);
        if ($phone === '' && !filter_var($who, FILTER_VALIDATE_EMAIL)) $msg = 'সঠিক মোবাইল নম্বর বা ইমেইল লিখুন।';
        elseif (throttled('otp:' . ip(), 6, 30) || throttled('otpw:' . ($phone ?: $who), 4, 30)) $msg = 'অনেকবার চেষ্টা হয়েছে। ৩০ মিনিট পরে আবার চেষ্টা করুন।';
        else {
            $o = row('SELECT email FROM orders WHERE ' . ($phone !== '' ? 'phone' : 'email') . " = ? AND status IN ('paid','refunded') ORDER BY id DESC LIMIT 1", [$phone ?: $who]);
            $email = $o['email'] ?? '';
            if ($email !== '') {
                $code = (string)random_int(100000, 999999);
                q('DELETE FROM otps WHERE email = ?', [$email]);
                q('INSERT INTO otps (email, code, expires_at, created_at, ip) VALUES (?,?,?,?,?)', [$email, password_hash($code, PASSWORD_DEFAULT), date('Y-m-d H:i:s', time() + 600), now(), ip()]);
                $err = send_mail($email, "হিসাব খাতা লগইন কোড: $code", "আপনার লগইন কোড: $code\n\nকোডটি ১০ মিনিট কাজ করবে। আপনি লগইন করতে না চাইলে কিছু করতে হবে না।");
                if ($err !== '') error_log('hisab otp mail: ' . $err);
            }
            $_SESSION['otp_for'] = $email ?: '-';   // same screen whether or not an order exists
            $step = 2;
        }
    } elseif (isset($_POST['code'])) {
        $email = $_SESSION['otp_for'] ?? '';
        $r = row('SELECT * FROM otps WHERE email = ? AND expires_at > ?', [$email, now()]);
        if ($r && $r['tries'] < 5 && password_verify(preg_replace('/\D/', '', (string)$_POST['code']), $r['code'])) {
            q('DELETE FROM otps WHERE email = ?', [$email]);
            session_regenerate_id(true);
            $_SESSION['customer'] = $email;
            unset($_SESSION['otp_for']);
            go('/account.php');
        }
        if ($r) q('UPDATE otps SET tries = tries + 1 WHERE id = ?', [$r['id']]);
        $msg = 'কোডটি সঠিক নয় বা মেয়াদ শেষ।';
        $step = 2;
    }
}
page_top('লগইন'); ?>
<div class="card">
  <h1>লগইন</h1>
  <?php if ($msg): ?><p class="err"><?= e($msg) ?></p><?php endif ?>
  <form method="post"><?= csrf_field() ?>
  <?php if ($step === 1): ?>
    <label>মোবাইল নম্বর বা ইমেইল<input name="who" required autocomplete="username" data-clarity-mask="true"></label>
    <button class="btn">কোড পাঠান</button>
    <p class="muted">পাসওয়ার্ড লাগবে না। অর্ডারের ইমেইলে ৬ সংখ্যার কোড যাবে।</p>
  <?php else: ?>
    <label>ইমেইলে পাওয়া ৬ সংখ্যার কোড<input name="code" required inputmode="numeric" maxlength="6" autocomplete="one-time-code" data-clarity-mask="true"></label>
    <button class="btn">লগইন করুন</button>
    <p class="muted">অর্ডার থাকলে কোড চলে গেছে। Spam ফোল্ডারও দেখুন। <a href="/login.php?new=1">আবার চেষ্টা</a></p>
  <?php endif ?>
  </form>
</div>
<?php page_end();
