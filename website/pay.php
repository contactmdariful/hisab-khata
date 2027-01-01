<?php
require __DIR__ . '/inc/boot.php';
$o = order_by_token((string)($_GET['o'] ?? ''));
if (!$o) go('/#checkout');
if ($o['status'] === 'paid') go('/thankyou.php?o=' . $o['token']);
$gws = gateways_enabled();
$error = empty($_GET['err']) ? '' : 'পেমেন্ট শুরু করা যায়নি। একটু পরে আবার চেষ্টা করুন, অথবা WhatsApp-এ জানান।';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $g = (string)($_POST['gateway'] ?? '');
    if (isset($gws[$g]) && $o['status'] !== 'refunded' && !throttled('pay:' . $o['id'], 8, 30)) {
        $r = start_payment($o, $g);
        if (isset($r['url'])) go($r['url']);
        error_log("hisab pay $g: " . $r['error']);
    }
    $error = 'পেমেন্ট শুরু করা যায়নি। একটু পরে আবার চেষ্টা করুন, অথবা WhatsApp-এ জানান।';
}
page_top('পেমেন্ট', '<link rel="stylesheet" href="/assets/pay.css">' . tracking_head(null, $o + ['lead_done' => !empty($_SESSION['lead'][$o['token']])])); ?>
<div class="card">
  <h1>পেমেন্ট করুন</h1>
  <p>অর্ডার <?= e($o['order_no']) ?></p>
  <p class="total"><span>মোট</span><b>৳<?= e($o['amount']) ?></b></p>
  <?php if (!empty($_GET['failed']) || $o['status'] === 'failed' || $o['status'] === 'cancelled'): ?><p class="err">আগের পেমেন্টটি সম্পন্ন হয়নি। আবার চেষ্টা করুন।</p><?php endif ?>
  <?php if ($error): ?><p class="err"><?= e($error) ?></p><?php endif ?>
  <?php if (!$gws): ?><p class="err">অনলাইন পেমেন্ট এখন বন্ধ আছে। অর্ডার করতে WhatsApp-এ <?= e(setting('whatsapp')) ?> নম্বরে জানান।</p><?php endif ?>
  <form method="post"><?= csrf_field() ?>
    <?php if ($gws): ?><p>যে মাধ্যমে পেমেন্ট করবেন সেটিতে চাপ দিন</p><?= gateway_cards($gws, 'button') ?><?php endif ?>
  </form>
  <?= secure_note() ?>
</div>
<?php page_end();
