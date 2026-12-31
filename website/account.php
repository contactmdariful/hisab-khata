<?php
require __DIR__ . '/inc/boot.php';
$verified = !empty($_SESSION['customer']);   // ইমেইল কোড দিয়ে লগইন করা
if ($verified) {
    $list = rows("SELECT * FROM orders WHERE email = ? AND status IN ('paid','refunded') ORDER BY id DESC", [$_SESSION['customer']]);
} else {
    $list = [];
    foreach (array_keys($_SESSION['orders'] ?? []) as $t) { $o = order_by_token((string)$t); if ($o && $o['status'] === 'paid') $list[] = $o; }
    if (!$list) go('/login.php');
}
$menu = ['home' => ['ড্যাশবোর্ড', '', ''], 'download' => ['ডাউনলোড ও কি', '', ''], 'orders' => ['আমার অর্ডার', '', ''], 'help' => ['সাহায্য', '', ''], 'refund' => ['রিফান্ড', '', ''], 'profile' => ['প্রোফাইল', '', '']];
$p = (string)($_GET['p'] ?? 'home');
if (!isset($menu[$p]) && $p !== 'receipt') $p = 'home';
$mine = fn(int $id) => current(array_filter($list, fn($o) => (int)$o['id'] === $id)) ?: null;
$days = fn(array $o) => 7 - (int)floor((time() - strtotime((string)$o['paid_at'])) / 86400);   // গ্যারান্টির বাকি দিন
$done = function (string $p, string $m, bool $ok = true) { $_SESSION['flash'] = [$ok, $m]; go('?p=' . $p); };

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    if ($p === 'refund') {
        $o = $mine((int)($_POST['id'] ?? 0));
        $reason = trim(mb_substr((string)($_POST['reason'] ?? ''), 0, 500));
        if (!$o || $o['status'] !== 'paid' || $days($o) <= 0) $done('refund', 'এই অর্ডারে অনুরোধ করা যাবে না।', false);
        if ($reason === '') $done('refund', 'কারণটি লিখুন।', false);
        if (row('SELECT id FROM refund_requests WHERE order_id = ?', [$o['id']])) $done('refund', 'এই অর্ডারে আগেই অনুরোধ করা হয়েছে।', false);
        q("INSERT INTO refund_requests (order_id, reason, status, created_at) VALUES (?,?,'open',?)", [$o['id'], $reason, now()]);
        if (setting('notify_email') !== '') send_mail(setting('notify_email'), 'রিফান্ড অনুরোধ ' . $o['order_no'], "{$o['name']}\n{$o['phone']}\n৳{$o['amount']}\n\n$reason");
        $done('refund', 'অনুরোধ পাঠানো হয়েছে। আমরা WhatsApp-এ যোগাযোগ করব।');
    }
    if ($p === 'profile' && $verified) {
        $name = trim(mb_substr((string)($_POST['name'] ?? ''), 0, 120));
        $phone = clean_phone((string)($_POST['phone'] ?? ''));
        if ($name === '' || $phone === '') $done('profile', 'নাম ও সঠিক মোবাইল নম্বর দিন।', false);
        // অন্যের নম্বর বসিয়ে তার লগইন আটকানো ঠেকাতে
        if (row('SELECT id FROM orders WHERE phone = ? AND email <> ? LIMIT 1', [$phone, $_SESSION['customer']])) $done('profile', 'এই নম্বরটি ব্যবহার করা যাচ্ছে না। WhatsApp-এ জানান।', false);
        q('UPDATE orders SET name = ?, phone = ? WHERE email = ?', [$name, $phone, $_SESSION['customer']]);
        $done('profile', 'সেভ হয়েছে।');
    }
    go('?p=' . $p);
}

$first = $list ? (string)strtok($list[0]['name'], ' ') : '';
$titles = ['home' => 'আসসালামু আলাইকুম' . ($first !== '' ? ", $first" : ''), 'receipt' => 'রসিদ'];
panel_top($titles[$p] ?? $menu[$p][0], $menu, $p === 'receipt' ? 'orders' : $p, '/logout.php', 'buyer', $list[0]['name'] ?? '');
if (!empty($_SESSION['flash'])) { [$ok, $m] = $_SESSION['flash']; unset($_SESSION['flash']); echo '<p class="' . ($ok ? 'ok' : 'err') . '" role="status">' . e($m) . '</p>'; }
$paid = array_values(array_filter($list, fn($o) => $o['status'] === 'paid'));
$wa = e(setting('whatsapp'));
$orderCard = fn(array $o) => '<div class="card ordercard"><div><b>অর্ডার ' . e($o['order_no']) . ' · ৳' . e($o['amount']) . '</b><p class="muted">' . e(date('d/m/Y', strtotime($o['created_at']))) . ' · ' . e($o['gateway']) . ' · TrxID ' . e($o['trx_id']) . '</p><span class="tag ' . e($o['status']) . '">' . ($o['status'] === 'paid' ? 'পেমেন্ট সম্পন্ন' : 'টাকা ফেরত দেওয়া হয়েছে') . '</span></div><a class="sm" href="?p=receipt&id=' . e($o['id']) . '">রসিদ দেখুন / প্রিন্ট</a></div>';
$waBtn = '<a class="btn green" href="https://wa.me/88' . $wa . '" target="_blank" rel="noreferrer">WhatsApp-এ সাহায্য নিন</a>';

if (!$list) echo '<div class="card">কোনো অর্ডার পাওয়া যায়নি।</div>';
elseif ($p === 'home' || $p === 'download') {
    if (!$paid) echo '<div class="card">আপনার কোনো সক্রিয় অর্ডার নেই।</div>';
    else {
        $o = $paid[0];
        echo '<div class="card hero-card"><div><b>আপনার অ্যাপ প্রস্তুত</b><h2>হিসাব খাতা · লাইফটাইম</h2><span>অ্যান্ড্রয়েড অ্যাপ</span></div><a class="btn" href="/download.php?o=' . e($o['token']) . '">অ্যাপ ডাউনলোড করুন</a></div>';
        echo '<div class="card"><p class="muted">অ্যাক্টিভেশন কি</p><p class="key" id="key">' . e(setting('app_key_code') ?: 'WhatsApp-এ যোগাযোগ করুন') . '</p><button type="button" class="btn line copy" onclick="navigator.clipboard&&navigator.clipboard.writeText(document.getElementById(\'key\').textContent).then(()=>this.textContent=\'কপি হয়েছে ✓\')">কি কপি করুন</button></div>';
        echo '<div class="how">';
        foreach ([['ডাউনলোড করুন', 'অ্যান্ড্রয়েড ফোনে ফাইলটি নামান।'], ['ইনস্টল করুন', 'ফাইল খুলে অনুমতি দিন।'], ['কি বসান', 'অ্যাপ খুলে কি পেস্ট করুন।']] as $i => [$t, $d]) echo '<div class="card"><span>' . ($i + 1) . '</span><p><b>' . $t . '</b><br>' . $d . '</p></div>';
        echo '</div>';
        if ($p === 'home') echo $orderCard($o) . $waBtn;
    }
} elseif ($p === 'orders') {
    foreach ($list as $o) echo $orderCard($o);
} elseif ($p === 'receipt') {
    $o = $mine((int)($_GET['id'] ?? 0));
    if (!$o) echo '<div class="card">রসিদ পাওয়া যায়নি।</div>';
    else {
        echo '<div class="card"><h2>হিসাব খাতা · রসিদ</h2><p class="muted">Hatmee IT Academy · hisabkhata.site · WhatsApp ' . $wa . '</p><dl>';
        foreach (['অর্ডার' => $o['order_no'], 'তারিখ' => date('d/m/Y', strtotime((string)($o['paid_at'] ?: $o['created_at']))), 'ক্রেতা' => $o['name'], 'মোবাইল' => $o['phone'], 'পণ্য' => 'হিসাব খাতা অ্যান্ড্রয়েড অ্যাপ (লাইফটাইম)', 'টাকা' => '৳' . $o['amount'], 'মাধ্যম' => $o['gateway'], 'TrxID' => $o['trx_id'], 'অবস্থা' => $o['status'] === 'paid' ? 'পরিশোধিত' : 'ফেরত'] as $k => $v) echo '<dt>' . e($k) . '</dt><dd>' . e($v) . '</dd>';
        echo '</dl></div><button type="button" class="btn noprint" onclick="print()">প্রিন্ট বা PDF সেভ করুন</button>';
    }
} elseif ($p === 'help') {
    echo '<div class="card">';
    foreach (['অ্যাপ ইনস্টল হচ্ছে না' => 'ফোন জানতে চাইলে সেটিংস থেকে এই উৎস থেকে ইনস্টল করার অনুমতি দিন।', 'নতুন ফোনে হিসাব আনব কীভাবে' => 'অ্যাপ ইনস্টল করে একই Gmail দিয়ে সাইন ইন করুন।', 'আপডেট কীভাবে পাব' => 'নতুন ভার্সন এলে অ্যাপের ভেতরেই জানাবে।'] as $k => $v) echo '<details><summary>' . $k . '</summary><p>' . $v . '</p></details>';
    echo $waBtn . '</div>';
} elseif ($p === 'refund') {
    echo '<div class="card"><h3>৭ দিনের মানি-ব্যাক গ্যারান্টি</h3><p>' . e(setting('guarantee_text')) . '</p></div>';
    foreach ($list as $o) {
        echo '<div class="card"><b>অর্ডার ' . e($o['order_no']) . ' · ৳' . e($o['amount']) . '</b>';
        $r = row('SELECT * FROM refund_requests WHERE order_id = ?', [$o['id']]);
        if ($o['status'] === 'refunded') echo '<p>টাকা ফেরত দেওয়া হয়েছে।</p>';
        elseif ($r) echo '<p>' . ($r['status'] === 'open' ? 'আপনার অনুরোধ পেয়েছি, দেখা হচ্ছে।' : 'অনুরোধটি বন্ধ করা হয়েছে। প্রশ্ন থাকলে WhatsApp-এ জানান।') . '</p>';
        elseif ($days($o) <= 0) echo '<p class="muted">৭ দিনের সময় শেষ হয়েছে।</p>';
        else echo '<p class="muted">আর ' . $days($o) . ' দিন বাকি।</p><form method="post" action="?p=refund">' . csrf_field() . '<input type="hidden" name="id" value="' . e($o['id']) . '"><label>কেন ফেরত চাইছেন<textarea name="reason" rows="3" required maxlength="500"></textarea></label><button class="btn line">রিফান্ডের অনুরোধ পাঠান</button></form>';
        echo '</div>';
    }
} elseif ($p === 'profile') {
    if (!$verified) echo '<div class="card">তথ্য বদলাতে আগে ইমেইল কোড দিয়ে লগইন করুন।<a class="btn" href="/logout.php" onclick="event.preventDefault();document.querySelector(\'.side form\').submit()">লগআউট করে লগইন করুন</a></div>';
    else echo '<div class="card narrow" style="margin-left:0"><form method="post" action="?p=profile" data-clarity-mask="true">' . csrf_field() . '<label>নাম<input name="name" required value="' . e($list[0]['name']) . '"></label><label>WhatsApp নম্বর<input name="phone" type="tel" required value="' . e($list[0]['phone']) . '"></label><label>ইমেইল<input value="' . e($list[0]['email']) . '" disabled></label><small>ইমেইল বদলাতে WhatsApp-এ জানান।</small><button class="btn">সেভ করুন</button></form></div>';
}
panel_end();
