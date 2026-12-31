<?php
require __DIR__ . '/inc/boot.php';
if ($CFG !== null) { http_response_code(404); exit('ইনস্টল আগেই হয়ে গেছে।'); }
$err = '';
$https = !empty($_SERVER['HTTPS']) || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $f = array_map('trim', $_POST);
    if (!filter_var($f['email'], FILTER_VALIDATE_EMAIL)) $err = 'অ্যাডমিনের সঠিক ইমেইল দিন।';
    elseif (strlen($_POST['password']) < 10) $err = 'অ্যাডমিন পাসওয়ার্ড কমপক্ষে ১০ অক্ষর দিন।';
    else try {
        $CFG = [
            'dsn' => 'mysql:host=' . ($f['host'] ?: 'localhost') . ';dbname=' . $f['name'] . ';charset=utf8mb4',
            'db_user' => $f['user'], 'db_pass' => $_POST['dbpass'],
            'base_url' => ($https ? 'https://' : 'http://') . preg_replace('/[^A-Za-z0-9.\-:]/', '', $_SERVER['HTTP_HOST']),
            'secret' => bin2hex(random_bytes(32)),
        ];
        schema(db());
        if (!row('SELECT id FROM admins LIMIT 1')) q('INSERT INTO admins (email, pass, created_at) VALUES (?,?,?)', [strtolower($f['email']), password_hash($_POST['password'], PASSWORD_DEFAULT), now()]);
        if (!is_dir(ROOT . '/storage/apk')) mkdir(ROOT . '/storage/apk', 0750, true);
        if (file_put_contents(ROOT . '/storage/config.php', "<?php\nreturn " . var_export($CFG, true) . ";\n", LOCK_EX) === false) throw new RuntimeException('storage ফোল্ডারে লেখা যাচ্ছে না।');
        @chmod(ROOT . '/storage/config.php', 0640);
        go('/admin/');
    } catch (Throwable $ex) { $err = 'হয়নি: ' . $ex->getMessage(); $CFG = null; }
}
?><!doctype html><html lang="bn"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>ইনস্টল</title><meta name="robots" content="noindex"><link rel="stylesheet" href="/assets/app.css"></head><body class="plain"><main class="box"><div class="card">
<h1>হিসাব খাতা ওয়েবসাইট ইনস্টল</h1>
<?php if ($err): ?><p class="err"><?= e($err) ?></p><?php endif ?>
<?php if (!$https): ?><p class="err">SSL (https) চালু নেই। আগে হোস্টিং থেকে SSL চালু করে https দিয়ে এই পেজ খুলুন।</p><?php endif ?>
<form method="post"><?= csrf_field() ?>
<h3>ডাটাবেস (হোস্টিং প্যানেলে বানানো)</h3>
<label>ডাটাবেস হোস্ট<input name="host" value="localhost" required></label>
<label>ডাটাবেস নাম<input name="name" required></label>
<label>ডাটাবেস ইউজার<input name="user" required></label>
<label>ডাটাবেস পাসওয়ার্ড<input name="dbpass" type="password" required></label>
<h3>আপনার অ্যাডমিন লগইন</h3>
<label>ইমেইল<input name="email" type="email" required></label>
<label>পাসওয়ার্ড (কমপক্ষে ১০ অক্ষর)<input name="password" type="password" minlength="10" required></label>
<button class="btn">ইনস্টল করুন</button>
</form></div></main></body></html>
