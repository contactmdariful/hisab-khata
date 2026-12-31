<?php
require __DIR__ . '/inc/boot.php';
$o = verify_paystation((string)($_GET['inv'] ?? ''));
if (!$o) go('/#checkout');
go($o['status'] === 'paid' ? '/thankyou.php?o=' . $o['token'] : '/pay.php?failed=1&o=' . $o['token']);
