<?php
require __DIR__ . '/inc/boot.php';
$o = order_by_token((string)($_GET['o'] ?? ''));
if (!$o) go('/');
if ($o['status'] !== 'paid') go('/pay.php?o=' . $o['token']);
// Only the browser that placed the order is signed in to it; anyone else must log in by e-mail code.
if (empty($_SESSION['orders'][$o['token']])) go('/login.php');
$first = empty($_SESSION['tracked'][$o['order_no']]);
$_SESSION['tracked'][$o['order_no']] = true;
page_top('ধন্যবাদ', tracking_head($first ? $o : null)); ?>
<h1>ধন্যবাদ, <?= e($o['name']) ?>! পেমেন্ট সফল হয়েছে।</h1>
<?php order_card($o); ?>
<p><?= $o['emailed_at'] ? 'ডাউনলোড লিংক ও কি আপনার ইমেইলে পাঠানো হয়েছে। না পেলে Spam ফোল্ডার দেখুন।' : 'ইমেইলটি এখনো পাঠানো যায়নি। এই পেজ থেকে ডাউনলোড করে কি লিখে রাখুন।' ?></p>
<div class="card"><b>ইনস্টল করার নিয়ম</b><ol><li>অ্যান্ড্রয়েড ফোনে "অ্যাপ ডাউনলোড করুন" চাপুন।</li><li>ফাইলটি খুলে ইনস্টল করুন।</li><li>অ্যাপে আপনার Gmail দিন, তারপর অ্যাক্টিভেশন কি লিখুন।</li></ol></div>
<p><a href="/account.php">আমার ড্যাশবোর্ড</a></p>
<?php page_end();
