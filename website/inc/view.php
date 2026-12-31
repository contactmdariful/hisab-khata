<?php
declare(strict_types=1);

/** Shared shell for the small public pages (payment, thank-you, login, account). */
function page_top(string $title, string $head = '', bool $noindex = true): void { ?>
<!doctype html><html lang="bn"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($title) ?> | হিসাব খাতা</title><?= $noindex ? '<meta name="robots" content="noindex">' : '' ?>
<link rel="icon" href="/assets/img/logo.png">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Anek+Bangla:wght@600;700;800&family=Noto+Sans+Bengali:wght@400;500;600&display=swap">
<link rel="stylesheet" href="/assets/app.css"><?= $head ?></head><body class="plain">
<header class="top"><a href="/" class="brand"><img src="/assets/img/logo.png" alt="হিসাব খাতার লোগো"><span>হিসাব <b>খাতা</b></span></a></header>
<main class="box">
<?php }
function page_end(): void { ?>
</main><footer class="foot">সাহায্য: WhatsApp <a href="https://wa.me/88<?= e(setting('whatsapp')) ?>"><?= e(setting('whatsapp')) ?></a> ·
<a href="/page.php?p=privacy">প্রাইভেসি</a> · <a href="/page.php?p=terms">শর্তাবলি</a> · <a href="/page.php?p=refund">রিফান্ড</a></footer></body></html>
<?php }

/** Key and download block for one paid order. */
function order_card(array $o): void { ?>
<div class="card">
  <p class="muted">অর্ডার <?= e($o['order_no']) ?> · ৳<?= e($o['amount']) ?> · <?= e(date('d/m/Y', strtotime($o['created_at']))) ?></p>
  <?php if ($o['status'] === 'paid'): ?>
    <a class="btn green" href="/download.php?o=<?= e($o['token']) ?>">অ্যাপ ডাউনলোড করুন</a>
    <p>অ্যাক্টিভেশন কি</p>
    <p class="key"><?= e(setting('app_key_code') ?: 'WhatsApp-এ যোগাযোগ করুন') ?></p>
  <?php elseif ($o['status'] === 'refunded'): ?>
    <p>এই অর্ডারের টাকা ফেরত দেওয়া হয়েছে।</p>
  <?php else: ?>
    <p>পেমেন্ট সম্পন্ন হয়নি।</p><a class="btn" href="/pay.php?o=<?= e($o['token']) ?>">পেমেন্ট করুন</a>
  <?php endif ?>
</div>
<?php }

/** সাইড মেনুসহ প্যানেল (অ্যাডমিন ও ক্রেতা দুটোতেই)। $menu: key => [label, group, badge] */
function panel_top(string $title, array $menu, string $active, string $logout, string $cls = ''): void { ?>
<!doctype html><html lang="bn"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title><?= e($title) ?> | হিসাব খাতা</title><link rel="icon" href="/assets/img/logo.png">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Anek+Bangla:wght@600;700;800&family=Noto+Sans+Bengali:wght@400;500;600&display=swap">
<link rel="stylesheet" href="/assets/app.css"><link rel="stylesheet" href="/assets/admin.css"><link rel="stylesheet" href="/assets/panel.css?v=3"></head><body class="plain panel <?= e($cls) ?>">
<input type="checkbox" id="nav" class="navtoggle" aria-label="মেনু">
<div class="shell">
  <aside class="side">
    <a class="logo" href="/"><img src="/assets/img/logo.png" alt=""><span>হিসাব খাতা</span></a>
    <nav><?php foreach ($menu as $k => [$label, $group, $badge]) {
        if ($group !== '') echo '<p>' . e($group) . '</p>';
        echo '<a href="?p=' . e($k) . '"' . ($k === $active ? ' class="on" aria-current="page"' : '') . '><span>' . e($label) . '</span>' . ($badge !== '' ? '<em>' . e($badge) . '</em>' : '') . '</a>';
    } ?></nav>
    <form method="post" action="<?= e($logout) ?>"><?= csrf_field() ?><button class="out">লগআউট</button></form>
  </aside>
  <label for="nav" class="veil" aria-hidden="true"></label>
  <div class="content">
    <header class="bar"><label for="nav" class="burger" aria-hidden="true"><i></i><i></i><i></i></label><h1><?= e($title) ?></h1><a href="/" class="visit">সাইট দেখুন</a></header>
    <main>
<?php }
function panel_end(): void { echo '</main></div></div></body></html>'; }
