<?php
require __DIR__ . '/inc/boot.php';
if (!empty($_SESSION['customer'])) {
    $list = rows("SELECT * FROM orders WHERE email = ? AND status IN ('paid','refunded') ORDER BY id DESC", [$_SESSION['customer']]);
} else {
    $list = [];
    foreach (array_keys($_SESSION['orders'] ?? []) as $t) { $o = order_by_token((string)$t); if ($o && $o['status'] === 'paid') $list[] = $o; }
    if (!$list) go('/login.php');
}
page_top('আমার ড্যাশবোর্ড'); ?>
<h1>আমার অর্ডার</h1>
<?php foreach ($list as $o) order_card($o); if (!$list) echo '<p>কোনো অর্ডার পাওয়া যায়নি।</p>'; ?>
<p class="muted">নতুন ভার্সন এলে অ্যাপের ভেতরেই আপডেট পাবেন।</p>
<form method="post" action="/logout.php"><?= csrf_field() ?><button class="btn line">লগআউট</button></form>
<?php page_end();
