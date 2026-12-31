<?php
require __DIR__ . '/inc/boot.php';
$id = (string)($_GET['paymentID'] ?? '');
$status = (string)($_GET['status'] ?? '');
$p = row("SELECT * FROM payments WHERE ref = ? AND gateway = 'bkash'", [$id]);
if (!$p) go('/#checkout');
if ($status === 'success') {
    $o = verify_bkash($id, true);
} else {
    $o = row('SELECT * FROM orders WHERE id = ?', [$p['order_id']]);
    if ($o['status'] !== 'paid') {
        payment_status((int)$p['id'], $status === 'cancel' ? 'cancelled' : 'failed', '', $p['note']);
        order_status_if_open((int)$o['id'], $status === 'cancel' ? 'cancelled' : 'failed');
    }
}
go($o['status'] === 'paid' ? '/thankyou.php?o=' . $o['token'] : '/pay.php?failed=1&o=' . $o['token']);
