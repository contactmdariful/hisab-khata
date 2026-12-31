<?php
require __DIR__ . '/inc/boot.php';
$o = order_by_token((string)($_GET['o'] ?? ''));
if (!$o || $o['status'] !== 'paid') { http_response_code(404); page_top('পাওয়া যায়নি'); echo '<p>ডাউনলোড লিংকটি কাজ করছে না। WhatsApp-এ জানান।</p>'; page_end(); exit; }
q('UPDATE orders SET downloads = downloads + 1 WHERE id = ?', [$o['id']]);
$f = setting('app_file');
$path = ROOT . '/storage/apk/' . basename($f);
if ($f !== '' && is_file($path)) {
    session_write_close();
    header('Content-Type: application/vnd.android.package-archive');
    header('Content-Disposition: attachment; filename="hisab-khata.apk"');
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
}
go(setting('app_url'));
