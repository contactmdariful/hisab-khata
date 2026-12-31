<?php
// Server-to-server notice. Its content is not trusted: the status is asked from PayStation again.
require __DIR__ . '/inc/boot.php';
$in = json_decode((string)file_get_contents('php://input'), true) ?: $_POST;
$o = verify_paystation((string)($in['invoice_number'] ?? ''));
http_response_code($o ? 200 : 404);
echo $o ? 'ok' : 'unknown';
