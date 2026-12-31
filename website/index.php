<?php
require __DIR__ . '/inc/boot.php';
$pr = pricing();
$form = $_SESSION['form'] ?? [];
unset($_SESSION['form']);
$hasCoupons = (bool)row('SELECT code FROM coupons WHERE active = 1 LIMIT 1');
$features = [
  ['দ্রুত হিসাব লেখা', 'টাকার অংক লিখুন, খাত বেছে নিন, সেভ।', 'receipt.jpg'],
  ['ধার-দেনার খাতা', 'কার কাছে পাবেন, কাকে দেবেন, এক নজরে।', 'debt.jpg'],
  ['ভদ্রভাবে তাগাদা', 'তৈরি মেসেজ SMS বা WhatsApp-এ পাঠান।', 'person.jpg'],
  ['রিপোর্ট ও চার্ট', 'কোন খাতে বেশি যাচ্ছে, সাথে সাথে দেখুন।', 'rsum.jpg'],
  ['বাজার ফর্দ', 'ফর্দ বানান, দাম লিখুন, খরচে তুলে দিন।', 'bz1.jpg'],
  ['সঞ্চয়ের লক্ষ্য', 'ল্যাপটপ বা ভ্রমণ, কতটা জমল দেখুন।', 'goals.jpg']];
?><!doctype html>
<html lang="bn">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>হিসাব খাতা | বাংলায় টাকার হিসাব রাখার অ্যান্ড্রয়েড অ্যাপ</title>
<meta name="description" content="আয়, খরচ, ধার-দেনা আর বাজারের হিসাব এক অ্যাপে। একবার কিনে আজীবন, কোনো বিজ্ঞাপন নেই।">
<meta property="og:title" content="হিসাব খাতা"><meta property="og:image" content="<?= e(base_url()) ?>/assets/img/hero.jpg">
<link rel="icon" href="/assets/img/logo.png">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Anek+Bangla:wght@600;700;800&family=Noto+Sans+Bengali:wght@400;500;600&display=swap">
<style>
body{margin:0}
html{scroll-behavior:smooth}
a{color:#8a1030}a:hover{color:#5c0a20}
.h{font-family:'Anek Bangla','Noto Sans Bengali',sans-serif}
.btn{transition:transform .2s,box-shadow .2s}.btn:hover{transform:translateY(-3px)}
.lift{transition:transform .25s,box-shadow .25s}.lift:hover{transform:translateY(-6px);box-shadow:0 22px 44px #8a103026}
@keyframes s1{0%,28%{opacity:1}34%,94%{opacity:0}100%{opacity:1}}
@keyframes s2{0%,28%{opacity:0}34%,61%{opacity:1}67%,100%{opacity:0}}
@keyframes s3{0%,61%{opacity:0}67%,94%{opacity:1}100%{opacity:0}}
@keyframes float{0%,100%{transform:translateY(0)}50%{transform:translateY(-14px)}}
@keyframes up{from{opacity:0;transform:translateY(26px)}}
@keyframes run{to{transform:translateX(-50%)}}
@keyframes back{from{transform:translateX(-50%)}}
@keyframes pulse{0%,100%{box-shadow:0 0 0 0 #f9bb3a88}50%{box-shadow:0 0 0 14px #f9bb3a00}}
.sc1{animation:s1 12s infinite}.sc2{animation:s2 12s infinite}.sc3{animation:s3 12s infinite}
.fl{animation:float 5s ease-in-out infinite}
.up{animation:up .8s ease-out both}
@supports (animation-timeline:view()){.reveal{animation:up linear both;animation-timeline:view();animation-range:entry 0% entry 45%}}
.run{animation:run 34s linear infinite}.rev{animation:back 38s linear infinite}
.pulse{animation:pulse 2.2s infinite}
.dock{display:none}
.hero{background:radial-gradient(900px 600px at 82% 30%,#b3264a 0%,transparent 60%),radial-gradient(700px 500px at 0% 100%,#7a3a08 0%,transparent 60%),linear-gradient(135deg,#2b030e,#56091f)}
.dots{position:absolute;inset:0;background-image:radial-gradient(#ffffff1c 1.5px,transparent 1.5px);background-size:26px 26px;pointer-events:none}
.soft{background:radial-gradient(600px 400px at 100% 0%,#f9bb3a2e,transparent 70%),radial-gradient(600px 400px at 0% 100%,#b3264a1c,transparent 70%),#fbf6f4}
.tk{position:absolute;font-family:'Anek Bangla',sans-serif;font-weight:800;color:#f9bb3a22;line-height:1;pointer-events:none}
.heroimg{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;object-position:70% 28%}
.shade{position:absolute;inset:0;background:linear-gradient(90deg,#230308f2 0%,#230308cc 36%,#23030800 58%);pointer-events:none}
.herotext{position:relative;max-width:1160px;margin:0 auto;padding:72px 20px 96px;min-height:660px;box-sizing:border-box;display:flex;flex-direction:column;justify-content:center}
.herocopy{max-width:560px}
@media (max-width:900px){.heroimg{position:static;display:block;height:auto;aspect-ratio:1/1;object-position:100% 50%;margin-top:-24px;-webkit-mask-image:linear-gradient(transparent,#000 22%);mask-image:linear-gradient(transparent,#000 22%)}.shade{display:none}.herotext{min-height:0;padding:40px 20px 24px}}
.stage{position:relative;width:520px;height:620px;flex:none}
@media (max-width:1100px) and (min-width:761px){.stage{transform:scale(.88);margin:-30px -30px}}
@media (max-width:560px){.stage{transform:scale(.66);margin:-105px -90px}}
@media (max-width:760px){.dock{display:flex}.nl{display:none!important}.chip{display:none}}
@media (prefers-reduced-motion:reduce){*{animation:none!important;transition:none!important}html{scroll-behavior:auto}}
</style>
<style>.feat{text-align:left;padding:16px 20px;border-radius:18px;border:2px solid #f0e0e3;background:#fff;color:#2a0f17;font:inherit;cursor:pointer}.feat[aria-pressed=true]{border-color:#8a1030;background:#f9e7eb}</style>
<?= tracking_head() ?>
</head>
<body>
<div style="background: #fbf6f4; color: #2a0f17; font-family: 'Noto Sans Bengali', sans-serif; font-size: 17px; line-height: 1.65">

<header style="background: #3d0514; color: #fff">
  <div style="max-width: 1120px; margin: 0 auto; padding: 16px 20px; display: flex; flex-wrap: wrap; gap: 12px; align-items: center; justify-content: space-between">
    <div style="display: flex; align-items: center; gap: 12px"><img src="/assets/img/logo.png" alt="হিসাব খাতার লোগো" style="width: 56px; height: 56px; border-radius: 14px; border: 1px solid #ffffff40"><span class="h" style="font-size: 26px; font-weight: 800">হিসাব <span style="color: #f9bb3a">খাতা</span></span></div>
    <nav style="display: flex; flex-wrap: wrap; gap: 18px; align-items: center">
      <a class="nl" href="#features" style="color: #fff; text-decoration: none; min-height: 44px; display: flex; align-items: center">ফিচার</a>
      <a class="nl" href="#faq" style="color: #fff; text-decoration: none; min-height: 44px; display: flex; align-items: center">প্রশ্নোত্তর</a>
      <a href="/login.php" style="min-height: 44px; padding: 0 18px; border-radius: 12px; border: 1px solid #ffffff66; background: transparent; color: #fff; font: inherit; cursor: pointer; display: flex; align-items: center; text-decoration: none; box-sizing: border-box">লগইন</a>
    </nav>
  </div>
  
</header>

<section style="position: relative; color: #fff; overflow: hidden; background: #2b060d; display: flex; flex-direction: column">
  <img class="heroimg" src="/assets/img/hero.jpg" alt="ঘরে বসে ফোন হাতে হাসিমুখে হিসাব দেখছেন একজন তরুণ" style="order: 2">
  <div class="shade" aria-hidden="true"></div>
  <div class="herotext" style="order: 1; width: 100%">
    <div class="up herocopy">
      <p style="margin: 0 0 16px; display: inline-block; padding: 6px 16px; border-radius: 99px; background: #ffffff1f; font-size: 15px">বাংলায় টাকার হিসাব রাখার অ্যান্ড্রয়েড অ্যাপ</p>
      <h1 class="h" style="margin: 0; font-size: clamp(38px, 6vw, 68px); line-height: 1.2; font-weight: 800"><?= e(setting('hero_title')) ?> <span style="color: #f9bb3a"><?= e(setting('hero_mark')) ?></span></h1>
      <p style="margin: 20px 0 28px; font-size: 20px; color: #f7dde3; max-width: 540px"><?= e(setting('hero_text')) ?></p>
      <div style="display: flex; flex-wrap: wrap; gap: 14px; align-items: center">
        <a class="btn pulse" href="#checkout" style="padding: 16px 32px; border-radius: 16px; background: #f9bb3a; color: #3d0514; font-weight: 600; font-size: 20px; text-decoration: none">অর্ডার করুন — ৳<?= $pr['price'] ?></a>
        <a class="btn" href="#features" style="padding: 16px 26px; border-radius: 16px; border: 1px solid #ffffff66; color: #fff; text-decoration: none">অ্যাপটি দেখুন</a>
      </div>
      <ul style="margin: 26px 0 0; padding: 0; list-style: none; display: flex; flex-wrap: wrap; gap: 8px 22px; color: #f7dde3; font-size: 16px">
        <li>✓ একবার কিনে আজীবন</li><li>✓ কোনো বিজ্ঞাপন নেই</li><li>✓ ফ্রি আপডেট</li><li>✓ ৭ দিনের মানি-ব্যাক গ্যারান্টি</li>
      </ul>
    </div>
  </div>
</section>

<div aria-label="অ্যাপের ফিচার" style="position: relative; height: 210px; overflow: hidden; background: #fbf6f4">
  <div style="position: absolute; left: -5%; width: 110%; top: 62px; transform: rotate(-3deg); background: #f9bb3a; padding: 14px 0; white-space: nowrap; box-shadow: 0 10px 24px #3d051430"><div class="run" style="display: inline-block"><span style="display: inline-flex; align-items: center; gap: 10px; margin-right: 16px; padding: 10px 22px; border-radius: 99px; background: #ffffff; color: #8a1030; font-weight: 600; box-shadow: 0 6px 16px #0003"><span style="width: 30px; height: 30px; border-radius: 50%; background: #8a1030; color: #ffffff; display: inline-flex; align-items: center; justify-content: center; font-size: 15px">৳</span>আয়-খরচ</span><span style="display: inline-flex; align-items: center; gap: 10px; margin-right: 16px; padding: 10px 22px; border-radius: 99px; background: #ffffff; color: #8a1030; font-weight: 600; box-shadow: 0 6px 16px #0003"><span style="width: 30px; height: 30px; border-radius: 50%; background: #8a1030; color: #ffffff; display: inline-flex; align-items: center; justify-content: center; font-size: 15px">⇄</span>ধার-দেনা</span><span style="display: inline-flex; align-items: center; gap: 10px; margin-right: 16px; padding: 10px 22px; border-radius: 99px; background: #ffffff; color: #8a1030; font-weight: 600; box-shadow: 0 6px 16px #0003"><span style="width: 30px; height: 30px; border-radius: 50%; background: #8a1030; color: #ffffff; display: inline-flex; align-items: center; justify-content: center; font-size: 15px">✓</span>বাজার ফর্দ</span><span style="display: inline-flex; align-items: center; gap: 10px; margin-right: 16px; padding: 10px 22px; border-radius: 99px; background: #ffffff; color: #8a1030; font-weight: 600; box-shadow: 0 6px 16px #0003"><span style="width: 30px; height: 30px; border-radius: 50%; background: #8a1030; color: #ffffff; display: inline-flex; align-items: center; justify-content: center; font-size: 15px">▤</span>মাসিক বিল</span><span style="display: inline-flex; align-items: center; gap: 10px; margin-right: 16px; padding: 10px 22px; border-radius: 99px; background: #ffffff; color: #8a1030; font-weight: 600; box-shadow: 0 6px 16px #0003"><span style="width: 30px; height: 30px; border-radius: 50%; background: #8a1030; color: #ffffff; display: inline-flex; align-items: center; justify-content: center; font-size: 15px">◎</span>সঞ্চয়</span><span style="display: inline-flex; align-items: center; gap: 10px; margin-right: 16px; padding: 10px 22px; border-radius: 99px; background: #ffffff; color: #8a1030; font-weight: 600; box-shadow: 0 6px 16px #0003"><span style="width: 30px; height: 30px; border-radius: 50%; background: #8a1030; color: #ffffff; display: inline-flex; align-items: center; justify-content: center; font-size: 15px">%</span>কিস্তি</span><span aria-hidden="true"><span style="display: inline-flex; align-items: center; gap: 10px; margin-right: 16px; padding: 10px 22px; border-radius: 99px; background: #ffffff; color: #8a1030; font-weight: 600; box-shadow: 0 6px 16px #0003"><span style="width: 30px; height: 30px; border-radius: 50%; background: #8a1030; color: #ffffff; display: inline-flex; align-items: center; justify-content: center; font-size: 15px">৳</span>আয়-খরচ</span><span style="display: inline-flex; align-items: center; gap: 10px; margin-right: 16px; padding: 10px 22px; border-radius: 99px; background: #ffffff; color: #8a1030; font-weight: 600; box-shadow: 0 6px 16px #0003"><span style="width: 30px; height: 30px; border-radius: 50%; background: #8a1030; color: #ffffff; display: inline-flex; align-items: center; justify-content: center; font-size: 15px">⇄</span>ধার-দেনা</span><span style="display: inline-flex; align-items: center; gap: 10px; margin-right: 16px; padding: 10px 22px; border-radius: 99px; background: #ffffff; color: #8a1030; font-weight: 600; box-shadow: 0 6px 16px #0003"><span style="width: 30px; height: 30px; border-radius: 50%; background: #8a1030; color: #ffffff; display: inline-flex; align-items: center; justify-content: center; font-size: 15px">✓</span>বাজার ফর্দ</span><span style="display: inline-flex; align-items: center; gap: 10px; margin-right: 16px; padding: 10px 22px; border-radius: 99px; background: #ffffff; color: #8a1030; font-weight: 600; box-shadow: 0 6px 16px #0003"><span style="width: 30px; height: 30px; border-radius: 50%; background: #8a1030; color: #ffffff; display: inline-flex; align-items: center; justify-content: center; font-size: 15px">▤</span>মাসিক বিল</span><span style="display: inline-flex; align-items: center; gap: 10px; margin-right: 16px; padding: 10px 22px; border-radius: 99px; background: #ffffff; color: #8a1030; font-weight: 600; box-shadow: 0 6px 16px #0003"><span style="width: 30px; height: 30px; border-radius: 50%; background: #8a1030; color: #ffffff; display: inline-flex; align-items: center; justify-content: center; font-size: 15px">◎</span>সঞ্চয়</span><span style="display: inline-flex; align-items: center; gap: 10px; margin-right: 16px; padding: 10px 22px; border-radius: 99px; background: #ffffff; color: #8a1030; font-weight: 600; box-shadow: 0 6px 16px #0003"><span style="width: 30px; height: 30px; border-radius: 50%; background: #8a1030; color: #ffffff; display: inline-flex; align-items: center; justify-content: center; font-size: 15px">%</span>কিস্তি</span></span></div></div>
  <div style="position: absolute; left: -5%; width: 110%; top: 74px; transform: rotate(3deg); background: #8a1030; padding: 14px 0; white-space: nowrap; box-shadow: 0 10px 24px #3d051440"><div class="rev" style="display: inline-block"><span style="display: inline-flex; align-items: center; gap: 10px; margin-right: 16px; padding: 10px 22px; border-radius: 99px; background: #fdf0d2; color: #3d0514; font-weight: 600; box-shadow: 0 6px 16px #0003"><span style="width: 30px; height: 30px; border-radius: 50%; background: #3d0514; color: #fdf0d2; display: inline-flex; align-items: center; justify-content: center; font-size: 15px">☪</span>যাকাত</span><span style="display: inline-flex; align-items: center; gap: 10px; margin-right: 16px; padding: 10px 22px; border-radius: 99px; background: #fdf0d2; color: #3d0514; font-weight: 600; box-shadow: 0 6px 16px #0003"><span style="width: 30px; height: 30px; border-radius: 50%; background: #3d0514; color: #fdf0d2; display: inline-flex; align-items: center; justify-content: center; font-size: 15px">▥</span>রিপোর্ট</span><span style="display: inline-flex; align-items: center; gap: 10px; margin-right: 16px; padding: 10px 22px; border-radius: 99px; background: #fdf0d2; color: #3d0514; font-weight: 600; box-shadow: 0 6px 16px #0003"><span style="width: 30px; height: 30px; border-radius: 50%; background: #3d0514; color: #fdf0d2; display: inline-flex; align-items: center; justify-content: center; font-size: 15px">↓</span>PDF</span><span style="display: inline-flex; align-items: center; gap: 10px; margin-right: 16px; padding: 10px 22px; border-radius: 99px; background: #fdf0d2; color: #3d0514; font-weight: 600; box-shadow: 0 6px 16px #0003"><span style="width: 30px; height: 30px; border-radius: 50%; background: #3d0514; color: #fdf0d2; display: inline-flex; align-items: center; justify-content: center; font-size: 15px">▦</span>Excel</span><span style="display: inline-flex; align-items: center; gap: 10px; margin-right: 16px; padding: 10px 22px; border-radius: 99px; background: #fdf0d2; color: #3d0514; font-weight: 600; box-shadow: 0 6px 16px #0003"><span style="width: 30px; height: 30px; border-radius: 50%; background: #3d0514; color: #fdf0d2; display: inline-flex; align-items: center; justify-content: center; font-size: 15px">●</span>PIN লক</span><span style="display: inline-flex; align-items: center; gap: 10px; margin-right: 16px; padding: 10px 22px; border-radius: 99px; background: #fdf0d2; color: #3d0514; font-weight: 600; box-shadow: 0 6px 16px #0003"><span style="width: 30px; height: 30px; border-radius: 50%; background: #3d0514; color: #fdf0d2; display: inline-flex; align-items: center; justify-content: center; font-size: 15px">☁</span>Drive ব্যাকআপ</span><span aria-hidden="true"><span style="display: inline-flex; align-items: center; gap: 10px; margin-right: 16px; padding: 10px 22px; border-radius: 99px; background: #fdf0d2; color: #3d0514; font-weight: 600; box-shadow: 0 6px 16px #0003"><span style="width: 30px; height: 30px; border-radius: 50%; background: #3d0514; color: #fdf0d2; display: inline-flex; align-items: center; justify-content: center; font-size: 15px">☪</span>যাকাত</span><span style="display: inline-flex; align-items: center; gap: 10px; margin-right: 16px; padding: 10px 22px; border-radius: 99px; background: #fdf0d2; color: #3d0514; font-weight: 600; box-shadow: 0 6px 16px #0003"><span style="width: 30px; height: 30px; border-radius: 50%; background: #3d0514; color: #fdf0d2; display: inline-flex; align-items: center; justify-content: center; font-size: 15px">▥</span>রিপোর্ট</span><span style="display: inline-flex; align-items: center; gap: 10px; margin-right: 16px; padding: 10px 22px; border-radius: 99px; background: #fdf0d2; color: #3d0514; font-weight: 600; box-shadow: 0 6px 16px #0003"><span style="width: 30px; height: 30px; border-radius: 50%; background: #3d0514; color: #fdf0d2; display: inline-flex; align-items: center; justify-content: center; font-size: 15px">↓</span>PDF</span><span style="display: inline-flex; align-items: center; gap: 10px; margin-right: 16px; padding: 10px 22px; border-radius: 99px; background: #fdf0d2; color: #3d0514; font-weight: 600; box-shadow: 0 6px 16px #0003"><span style="width: 30px; height: 30px; border-radius: 50%; background: #3d0514; color: #fdf0d2; display: inline-flex; align-items: center; justify-content: center; font-size: 15px">▦</span>Excel</span><span style="display: inline-flex; align-items: center; gap: 10px; margin-right: 16px; padding: 10px 22px; border-radius: 99px; background: #fdf0d2; color: #3d0514; font-weight: 600; box-shadow: 0 6px 16px #0003"><span style="width: 30px; height: 30px; border-radius: 50%; background: #3d0514; color: #fdf0d2; display: inline-flex; align-items: center; justify-content: center; font-size: 15px">●</span>PIN লক</span><span style="display: inline-flex; align-items: center; gap: 10px; margin-right: 16px; padding: 10px 22px; border-radius: 99px; background: #fdf0d2; color: #3d0514; font-weight: 600; box-shadow: 0 6px 16px #0003"><span style="width: 30px; height: 30px; border-radius: 50%; background: #3d0514; color: #fdf0d2; display: inline-flex; align-items: center; justify-content: center; font-size: 15px">☁</span>Drive ব্যাকআপ</span></span></div></div>
</div>

<section style="max-width: 1120px; margin: 0 auto; padding: 80px 20px; text-align: center">
  <h2 class="h" style="margin: 0 0 10px; font-size: clamp(30px, 4vw, 44px); line-height: 1.25">চেনা লাগছে?</h2>
  <p style="margin: 0 0 36px; color: #6f5a60">আয় কম নয়, তবু হিসাব মেলে না।</p>
  <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 18px; text-align: left">
    <div class="reveal" style="background: #fff; border-radius: 22px; padding: 26px; border: 1px solid #f0e0e3"><h3 class="h" style="margin: 0 0 8px; font-size: 24px; color: #c4312f">ছোট খরচ ভুলে যাই</h3><p style="margin: 0">চা-নাস্তা, রিকশা, রিচার্জ। দিনশেষে মনে থাকে না, মাসশেষে পকেট খালি।</p></div>
    <div class="reveal" style="background: #fff; border-radius: 22px; padding: 26px; border: 1px solid #f0e0e3"><h3 class="h" style="margin: 0 0 8px; font-size: 24px; color: #c4312f">ধার-দেনা গুলিয়ে যায়</h3><p style="margin: 0">কে কত পাবে, কাকে কত দিয়েছি। চাইতেও সংকোচ, ভুললে লোকসান।</p></div>
    <div class="reveal" style="background: #fff; border-radius: 22px; padding: 26px; border: 1px solid #f0e0e3"><h3 class="h" style="margin: 0 0 8px; font-size: 24px; color: #c4312f">খাতা হারায় বা ছেঁড়ে</h3><p style="margin: 0">কাগজ, নোটপ্যাড, Excel এক এক জায়গায়। দরকারের সময় খুঁজে পাওয়া যায় না।</p></div>
    <div class="reveal" style="background: #fff; border-radius: 22px; padding: 26px; border: 1px solid #f0e0e3"><h3 class="h" style="margin: 0 0 8px; font-size: 24px; color: #c4312f">সঞ্চয় শুরুই হয় না</h3><p style="margin: 0">টাকা কোথায় যাচ্ছে না জানলে কোথায় কমাবেন, সেটাও জানা যায় না।</p></div>
  </div>
  <p class="h" style="margin: 40px 0 18px; font-size: 28px; font-weight: 700">সমাধান আপনার পকেটের ফোনেই।</p>
  <div style="display: flex; justify-content: center; margin: 0 0 32px"><div class="fl" style="position: relative; flex: none; width: 290px; height: 595px">
          <div style="position: absolute; inset: 0; border-radius: 44px; background: #14060a; box-shadow: 0 40px 80px #0009"></div>
          <div style="position: absolute; left: 10px; top: 10px; width: 270px; height: 575px; border-radius: 36px; overflow: hidden; background: #fbf6f6">
          <img class="sc1" src="/assets/img/home.jpg" alt="হিসাব খাতার হোম স্ক্রিন" style="position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover">
          <img class="sc2" src="/assets/img/receipt.jpg" alt="খরচ লেখার স্ক্রিন" style="position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; opacity: 0">
          <img class="sc3" src="/assets/img/rsum.jpg" alt="রিপোর্ট স্ক্রিন" style="position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; opacity: 0">
        </div>
        </div></div>
  <a class="btn" href="#checkout" style="display: inline-block; padding: 14px 30px; border-radius: 14px; background: #8a1030; color: #fff; text-decoration: none; font-weight: 600">হিসাব গোছানো শুরু করুন</a>
</section>

<section class="soft">
  <div style="max-width: 1120px; margin: 0 auto; padding: 80px 20px; text-align: center">
    <h2 class="h" style="margin: 0 0 36px; font-size: clamp(30px, 4vw, 44px); line-height: 1.25">যাদের জন্য <span style="color: #8a1030">হিসাব খাতা</span></h2>
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 22px"><div class="lift reveal" style="background: #fff; border-radius: 28px; padding: 14px 14px 24px; text-align: center; box-shadow: 0 14px 36px #8a103014"><img src="/assets/img/office.jpg" alt="ফোন হাতে হাসিমুখে একজন চাকরিজীবী" style="display: block; width: 100%; height: auto; aspect-ratio: 1/1; object-fit: cover; border-radius: 20px"><h3 class="h" style="margin: 12px 0 6px; font-size: 26px; color: #8a1030">চাকরিজীবী</h3><p style="margin: 0">বেতন আসে, মাসের মাঝেই টান পড়ে? প্রতিটি খরচ চোখের সামনে রাখুন।</p></div><div class="lift reveal" style="background: #fff; border-radius: 28px; padding: 14px 14px 24px; text-align: center; box-shadow: 0 14px 36px #8a103014"><img src="/assets/img/homemaker.jpg" alt="ফোন হাতে হাসিমুখে একজন গৃহিণী" style="display: block; width: 100%; height: auto; aspect-ratio: 1/1; object-fit: cover; border-radius: 20px"><h3 class="h" style="margin: 12px 0 6px; font-size: 26px; color: #8a1030">গৃহিণী</h3><p style="margin: 0">বাজারের ফর্দ আর সংসার খরচ এক জায়গায়। হিসাব দিতে আর আন্দাজ লাগবে না।</p></div><div class="lift reveal" style="background: #fff; border-radius: 28px; padding: 14px 14px 24px; text-align: center; box-shadow: 0 14px 36px #8a103014"><img src="/assets/img/shopkeeper.jpg" alt="ফোন হাতে হাসিমুখে একজন ব্যবসায়ী" style="display: block; width: 100%; height: auto; aspect-ratio: 1/1; object-fit: cover; border-radius: 20px"><h3 class="h" style="margin: 12px 0 6px; font-size: 26px; color: #8a1030">ব্যবসায়ী</h3><p style="margin: 0">কার কাছে কত পাওনা লিখে রাখুন, আর WhatsApp-এ তাগাদা পাঠান।</p></div></div>
    <p style="margin: 40px 0 0"><a class="btn" href="#checkout" style="display: inline-block; padding: 16px 30px; border-radius: 14px; background: #8a1030; color: #fff; text-decoration: none; font-weight: 600">অ্যাপটি ব্যবহার শুরু করুন</a></p>
  </div>
</section>

<section id="features" style="background: #fff">
  <div style="max-width: 1120px; margin: 0 auto; padding: 80px 20px">
    <h2 class="h" style="margin: 0 0 8px; text-align: center; font-size: clamp(30px, 4vw, 44px); line-height: 1.25">নিজে চেপে দেখুন, অ্যাপটি কী করে</h2>
    <p style="margin: 0 0 36px; text-align: center; color: #6f5a60">একটি বিষয়ে চাপ দিন, ফোনের স্ক্রিন বদলে যাবে।</p>
    <div style="display: flex; flex-wrap: wrap; gap: 40px; align-items: center">
      <div style="flex: 1 1 420px; min-width: 0; display: flex; flex-direction: column; gap: 10px">
        <?php foreach ($features as $i => $f): ?><button type="button" class="feat" data-shot="/assets/img/<?= $f[2] ?>" aria-pressed="<?= $i ? 'false' : 'true' ?>"><span class="h" style="display: block; font-size: 22px; font-weight: 700"><?= $f[0] ?></span><span style="display: block; color: #6f5a60; font-size: 16px"><?= $f[1] ?></span></button><?php endforeach ?>
      </div>
      <div style="flex: 1 1 300px; display: flex; justify-content: center">
        <div style="width: 290px; padding: 10px; border-radius: 44px; background: #14060a; box-shadow: 0 30px 60px #8a103040">
          <img id="shot" src="/assets/img/receipt.jpg" alt="অ্যাপের স্ক্রিন" style="display: block; width: 270px; height: 554px; object-fit: cover; object-position: top; border-radius: 36px">
        </div>
      </div>
    </div>
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 14px; margin-top: 48px">
      <div class="lift" style="padding: 20px; border-radius: 18px; background: #f9e7eb"><strong>বিল ও কিস্তির রিমাইন্ডার</strong><br>তারিখ এলে মনে করিয়ে দেয়।</div>
      <div class="lift" style="padding: 20px; border-radius: 18px; background: #f9e7eb"><strong>যাকাতের হিসাব</strong><br>সম্পদ লিখলেই হিসাব বের হয়।</div>
      <div class="lift" style="padding: 20px; border-radius: 18px; background: #f9e7eb"><strong>রসিদের ছবি</strong><br>খরচের সাথে ছবি রাখুন।</div>
      <div class="lift" style="padding: 20px; border-radius: 18px; background: #f9e7eb"><strong>PIN ও ফিঙ্গারপ্রিন্ট</strong><br>অ্যাপ লক করে রাখুন।</div>
      <div class="lift" style="padding: 20px; border-radius: 18px; background: #f9e7eb"><strong>PDF ও Excel</strong><br>রিপোর্ট নামান বা পাঠান।</div>
      <div class="lift" style="padding: 20px; border-radius: 18px; background: #f9e7eb"><strong>ইন্টারনেট ছাড়াই চলে</strong><br>হিসাব লিখতে নেট লাগে না।</div>
    </div>
    <p style="text-align: center; margin: 40px 0 0"><a class="btn" href="#checkout" style="display: inline-block; padding: 14px 30px; border-radius: 14px; background: #8a1030; color: #fff; text-decoration: none; font-weight: 600">অ্যাপটি ব্যবহার শুরু করুন</a></p>
  </div>
</section>

<section style="background: #3d0514; color: #fff">
  <div style="max-width: 1120px; margin: 0 auto; padding: 80px 20px; text-align: center">
    <h2 class="h" style="margin: 0 0 12px; font-size: clamp(30px, 4vw, 44px); line-height: 1.25">আপনার হিসাব <span style="color: #f9bb3a">আপনারই</span></h2>
    <p style="margin: 0 auto 40px; max-width: 640px; color: #f7dde3">আমাদের কোনো সার্ভারে আপনার হিসাব যায় না। হিসাব থাকে আপনার ফোনে, আর ব্যাকআপ আপনার নিজের Gmail-এর Google Drive-এ।</p>
    <ol style="margin: 0; padding: 0; list-style: none; display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 18px; text-align: left">
      <li class="reveal" style="padding: 24px; border-radius: 20px; background: #ffffff14"><span class="h" style="font-size: 34px; color: #f9bb3a">1</span><br><strong>ফোনে হিসাব লিখুন</strong><br>সাথে সাথে ফোনে সেভ হয়।</li>
      <li class="reveal" style="padding: 24px; border-radius: 20px; background: #ffffff14"><span class="h" style="font-size: 34px; color: #f9bb3a">2</span><br><strong>নিজের Gmail দিন</strong><br>Drive-এ ব্যাকআপ হতে থাকে।</li>
      <li class="reveal" style="padding: 24px; border-radius: 20px; background: #ffffff14"><span class="h" style="font-size: 34px; color: #f9bb3a">3</span><br><strong>ফোন বদলালেও চিন্তা নেই</strong><br>একই Gmail দিলে হিসাব ফিরে আসে।</li>
    </ol>
  </div>
</section>

<section style="max-width: 1120px; margin: 0 auto; padding: 80px 20px">
  <h2 class="h" style="margin: 0 0 28px; text-align: center; font-size: clamp(30px, 4vw, 44px); line-height: 1.25">কেন হিসাব খাতা?</h2>
  <div style="overflow-x: auto">
    <table style="width: 100%; border-collapse: collapse; background: #fff; border-radius: 18px; overflow: hidden; text-align: center">
      <thead><tr style="background: #8a1030; color: #fff"><th style="padding: 16px; text-align: left">বিষয়</th><th style="padding: 16px">খাতা-কলম</th><th style="padding: 16px">হিসাব খাতা</th></tr></thead>
      <tbody>
        <tr style="border-bottom: 1px solid #f0e0e3"><td style="padding: 12px 10px; text-align: left">যোগ-বিয়োগ</td><td>নিজে করতে হয়</td><td style="color: #157a4e; font-weight: 600">নিজে নিজে হয়</td></tr>
        <tr style="border-bottom: 1px solid #f0e0e3"><td style="padding: 12px 10px; text-align: left">পুরনো হিসাব খোঁজা</td><td>পাতা উল্টাতে হয়</td><td style="color: #157a4e; font-weight: 600">নাম লিখলেই পাওয়া যায়</td></tr>
        <tr style="border-bottom: 1px solid #f0e0e3"><td style="padding: 12px 10px; text-align: left">রিপোর্ট</td><td>নেই</td><td style="color: #157a4e; font-weight: 600">চার্টসহ</td></tr>
        <tr><td style="padding: 12px 10px; text-align: left">হারিয়ে গেলে</td><td>সব শেষ</td><td style="color: #157a4e; font-weight: 600">Drive থেকে ফেরত</td></tr>
      </tbody>
    </table>
  </div>
</section>

<section id="guarantee" style="background: #fdf0d2">
  <div style="max-width: 980px; margin: 0 auto; padding: 72px 20px; display: flex; flex-wrap: wrap; gap: 36px; align-items: center; justify-content: center">
    <div style="width: 220px; height: 220px; border-radius: 50%; background: #157a4e; color: #fff; border: 8px solid #fff; outline: 3px dashed #157a4e; outline-offset: 6px; display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; flex: none"><span class="h" style="font-size: 64px; font-weight: 800; line-height: 1.1">৭ দিন</span><span style="font-weight: 600">মানি-ব্যাক<br>গ্যারান্টি</span></div>
    <div style="flex: 1 1 340px; min-width: 0">
      <h2 class="h" style="margin: 0 0 12px; font-size: clamp(30px, 4vw, 44px); line-height: 1.25">ভালো না লাগলে টাকা ফেরত</h2>
      <p style="margin: 0 0 20px"><?= e(setting('guarantee_text')) ?></p>
      <a class="btn" href="#checkout" style="display: inline-block; padding: 16px 30px; border-radius: 14px; background: #157a4e; color: #fff; text-decoration: none; font-weight: 600">নিশ্চিন্তে অর্ডার করুন</a>
    </div>
  </div>
</section>

<section id="checkout" style="background: #8a1030; color: #fff">
  <div style="max-width: 1120px; margin: 0 auto; padding: 72px 20px; display: flex; flex-wrap: wrap; gap: 36px; align-items: flex-start">
    <div style="flex: 1 1 380px; min-width: 0">
      <h2 class="h" style="margin: 0 0 14px; font-size: clamp(32px, 4.5vw, 50px); line-height: 1.22">আজ থেকেই নিজের টাকার হিসাব নিজের হাতে</h2>
      <p style="margin: 0 0 8px; color: #f7dde3">একবার দাম, আজীবন ব্যবহার। কোনো মাসিক ফি নেই।</p>
      <?php if ($pr['title']): ?><p style="display: inline-block; margin: 0 0 6px; padding: 4px 14px; border-radius: 99px; background: #f9bb3a; color: #3d0514; font-weight: 600"><?= e($pr['title']) ?><?= $pr['ends'] ? ' · ' . date('d/m/Y', strtotime($pr['ends'])) . ' পর্যন্ত' : '' ?></p><?php endif ?>
      <p class="h" style="margin: 0 0 20px; font-size: 72px; font-weight: 800; color: #f9bb3a; line-height: 1.2"><?php if ($pr['regular']): ?><s style="font-size: 34px; color: #f7dde3; margin-right: 12px">৳<?= $pr['regular'] ?></s><?php endif ?>৳<?= $pr['price'] ?></p>
      <ul style="margin: 0; padding: 0; list-style: none; display: flex; flex-direction: column; gap: 8px">
        <li>✓ অ্যান্ড্রয়েড অ্যাপ ডাউনলোড</li><li>✓ লাইফটাইম অ্যাক্টিভেশন কি, ইমেইলেও পাবেন</li><li>✓ অ্যাপের ভেতরেই ফ্রি আপডেট</li><li>✓ বিজ্ঞাপন নেই</li><li>✓ WhatsApp সাপোর্ট</li><li>✓ ৭ দিনের মানি-ব্যাক গ্যারান্টি</li>
      </ul>
    </div>
    <form method="post" action="/checkout.php" data-clarity-mask="true" style="flex: 1 1 380px; min-width: 0; background: #fff; color: #2a0f17; border-radius: 26px; padding: 30px; display: flex; flex-direction: column; gap: 14px; box-shadow: 0 30px 60px #0004"><?= csrf_field() ?><?php if (!empty($form['error'])): ?><p role="alert" style="margin: 0; padding: 12px; border-radius: 12px; background: #fde8e8; color: #9b1c1c"><?= e($form['error']) ?></p><?php endif ?>
      <div style="display: flex; align-items: center; gap: 12px"><img src="/assets/img/logo.png" alt="" style="width: 56px; height: 56px; border-radius: 14px"><h3 class="h" style="margin: 0; font-size: 28px">অর্ডার করুন</h3></div>
      <label for="nm">আপনার নাম<input id="nm" name="name" value="<?= e($form['name'] ?? '') ?>" required autocomplete="name" style="box-sizing: border-box; display: block; width: 100%; height: 50px; margin-top: 4px; padding: 0 14px; border: 1px solid #c9b3b9; border-radius: 12px; font: inherit"></label>
      <label for="em">ইমেইল<input id="em" name="email" value="<?= e($form['email'] ?? '') ?>" type="email" required autocomplete="email" style="box-sizing: border-box; display: block; width: 100%; height: 50px; margin-top: 4px; padding: 0 14px; border: 1px solid #c9b3b9; border-radius: 12px; font: inherit"></label>
      <label for="ph">হোয়াটসঅ্যাপ নম্বর<input id="ph" name="phone" value="<?= e($form['phone'] ?? '') ?>" type="tel" required pattern="01[0-9]{9}" placeholder="01XXXXXXXXX" autocomplete="tel" style="box-sizing: border-box; display: block; width: 100%; height: 50px; margin-top: 4px; padding: 0 14px; border: 1px solid #c9b3b9; border-radius: 12px; font: inherit"></label>
      <p style="margin: 0; font-size: 14px; color: #6f5a60">যে নম্বরে WhatsApp আছে সেটি দিন। এই নম্বর বা ইমেইল দিয়েই পরে লগইন করবেন।</p>
      <?php if ($hasCoupons): ?><details<?= empty($form['coupon']) ? '' : ' open' ?>><summary style="cursor: pointer">কুপন কোড আছে?</summary><input name="coupon" aria-label="কুপন কোড" value="<?= e($form['coupon'] ?? '') ?>" style="box-sizing: border-box; width: 100%; height: 48px; margin-top: 8px; padding: 0 14px; border: 1px solid #c9b3b9; border-radius: 12px; font: inherit; text-transform: uppercase"></details><?php endif ?>
      <div style="display: flex; justify-content: space-between; border-top: 1px dashed #c9b3b9; padding-top: 12px; font-weight: 600"><span>মোট</span><span>৳<?= $pr['price'] ?></span></div>
      <button type="submit" class="btn" style="height: 56px; border: 0; border-radius: 14px; background: #157a4e; color: #fff; font: inherit; font-size: 20px; font-weight: 600; cursor: pointer">পেমেন্ট করে ডাউনলোড করুন</button>
      
      <p style="margin: 0; font-size: 14px; color: #6f5a60">শুধু অ্যান্ড্রয়েড ফোনে চলে। আইফোনে চলে না।</p>
    </form>
  </div>
</section>

<section id="faq" style="max-width: 820px; margin: 0 auto; padding: 80px 20px">
  <h2 class="h" style="margin: 0 0 24px; text-align: center; font-size: clamp(30px, 4vw, 44px); line-height: 1.25">প্রশ্নোত্তর</h2>
  <details style="background: #fff; border-radius: 14px; padding: 16px 20px; margin-bottom: 10px"><summary style="cursor: pointer; font-weight: 600">প্রতি মাসে টাকা দিতে হবে?</summary><p>না। একবার কিনলেই আজীবন।</p></details>
  <details style="background: #fff; border-radius: 14px; padding: 16px 20px; margin-bottom: 10px"><summary style="cursor: pointer; font-weight: 600">টাকা ফেরত কিভাবে পাব?</summary><p>কেনার ৭ দিনের মধ্যে অর্ডার নম্বরসহ <a href="https://wa.me/88<?= e(setting('whatsapp')) ?>">WhatsApp</a>-এ জানান।</p></details>
  <details style="background: #fff; border-radius: 14px; padding: 16px 20px; margin-bottom: 10px"><summary style="cursor: pointer; font-weight: 600">ইন্টারনেট লাগে?</summary><p>হিসাব লিখতে লাগে না। Drive ব্যাকআপ আর আপডেটের সময় লাগে।</p></details>
  <details style="background: #fff; border-radius: 14px; padding: 16px 20px; margin-bottom: 10px"><summary style="cursor: pointer; font-weight: 600">কেনার পর অ্যাপ কিভাবে পাব?</summary><p>পেমেন্টের পর ডাউনলোড বোতাম ও অ্যাক্টিভেশন কি পাবেন। ইমেইলেও যাবে।</p></details>
  <details style="background: #fff; border-radius: 14px; padding: 16px 20px; margin-bottom: 10px"><summary style="cursor: pointer; font-weight: 600">ফোন হারালে হিসাব কি হারাবে?</summary><p>Drive ব্যাকআপ চালু থাকলে নতুন ফোনে একই Gmail দিয়ে ফিরে পাবেন।</p></details>
  <details style="background: #fff; border-radius: 14px; padding: 16px 20px"><summary style="cursor: pointer; font-weight: 600">সাহায্য লাগলে?</summary><p><a href="https://wa.me/88<?= e(setting('whatsapp')) ?>">WhatsApp: <?= e(setting('whatsapp')) ?></a></p></details>
</section>

<footer style="background: #2a0f17; color: #e9d5da; text-align: center; padding: 36px 20px">
  <img src="/assets/img/logo.png" alt="হিসাব খাতার লোগো" style="width: 96px; height: 96px; border-radius: 22px; margin-bottom: 10px">
  <p class="h" style="margin: 0; font-size: 22px; color: #fff">হিসাব খাতা · hisabkhata.site</p>
  <p style="margin: 6px 0 0; font-size: 15px">Hatmee IT Academy · <a href="/page.php?p=privacy" style="color: #e9d5da">প্রাইভেসি নীতি</a> · <a href="/page.php?p=terms" style="color: #e9d5da">শর্তাবলি</a> · <a href="/page.php?p=refund" style="color: #e9d5da">রিফান্ড নীতি</a></p>
</footer>

<div class="dock" style="position: sticky; bottom: 0; z-index: 5; gap: 12px; align-items: center; justify-content: space-between; padding: 10px 16px; background: #fff; border-top: 1px solid #f0e0e3">
  <span class="h" style="font-size: 26px; font-weight: 800; color: #8a1030">৳<?= $pr['price'] ?></span>
  <a href="#checkout" style="padding: 12px 26px; border-radius: 12px; background: #8a1030; color: #fff; text-decoration: none; font-weight: 600">অর্ডার করুন</a>
</div>
</div>
<script>
document.querySelectorAll('.feat').forEach(function(b){b.addEventListener('click',function(){
  document.querySelectorAll('.feat').forEach(function(x){x.setAttribute('aria-pressed','false')});
  b.setAttribute('aria-pressed','true');document.getElementById('shot').src=b.dataset.shot;});});
</script>
</body>
</html>
