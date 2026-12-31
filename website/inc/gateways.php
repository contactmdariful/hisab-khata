<?php
declare(strict_types=1);

/** bKash Tokenized Checkout v1.2.0-beta and PayStation hosted checkout. */
function gateway_base(string $g): string {
    global $CFG;
    if (!empty($CFG['gateway_override'][$g])) return $CFG['gateway_override'][$g]; // local testing only
    if ($g === 'bkash') return 'https://tokenized.' . (setting('bkash_mode') === 'live' ? 'pay' : 'sandbox') . '.bka.sh/v1.2.0-beta/tokenized/checkout';
    return 'https://' . (setting('ps_mode') === 'live' ? 'api' : 'sandbox') . '.paystation.com.bd';
}
function gateways_enabled(): array {
    $g = [];
    if (setting('bkash_on') === '1' && setting('bkash_app_key') !== '') $g['bkash'] = 'বিকাশ';
    if (setting('ps_on') === '1' && setting('ps_merchant') !== '') $g['paystation'] = 'PayStation (বিকাশ, নগদ, রকেট, কার্ড)';
    return $g;
}

function bkash_token(bool $fresh = false): array {
    $cache = json_decode(setting('bkash_token'), true);
    $sig = md5(setting('bkash_mode') . setting('bkash_app_key') . setting('bkash_user'));
    if (!$fresh && $cache && $cache['sig'] === $sig && $cache['exp'] > time()) return ['token' => unseal($cache['t'])];
    $r = http_json(gateway_base('bkash') . '/token/grant', ['username: ' . setting('bkash_user'), 'password: ' . setting('bkash_pass')],
        ['app_key' => setting('bkash_app_key'), 'app_secret' => setting('bkash_app_secret')]);
    if (empty($r['id_token'])) return ['error' => $r['statusMessage'] ?? $r['msg'] ?? $r['_error'] ?? 'token failed'];
    save_setting('bkash_token', json_encode(['sig' => $sig, 'exp' => time() + max(60, (int)($r['expires_in'] ?? 3600) - 300), 't' => seal($r['id_token'])]));
    return ['token' => $r['id_token']];
}
function bkash_call(string $path, array $body): array {
    $t = bkash_token();
    if (isset($t['error'])) return ['_error' => $t['error']];
    return http_json(gateway_base('bkash') . $path, ['Authorization: ' . $t['token'], 'X-APP-Key: ' . setting('bkash_app_key')], $body);
}

/** Starts a payment. Returns ['url' => ...] or ['error' => ...]. */
function start_payment(array $o, string $gateway): array {
    $n = 1 + (int)row('SELECT COUNT(*) n FROM payments WHERE order_id = ?', [$o['id']])['n'];
    $invoice = $o['order_no'] . '-' . $n . bin2hex(random_bytes(2));
    if ($gateway === 'bkash') {
        $r = bkash_call('/create', [
            'mode' => '0011', 'payerReference' => $o['phone'], 'callbackURL' => base_url() . '/callback-bkash.php',
            'amount' => (string)$o['amount'], 'currency' => 'BDT', 'intent' => 'sale', 'merchantInvoiceNumber' => $invoice,
        ]);
        if (empty($r['bkashURL']) || empty($r['paymentID'])) return ['error' => $r['statusMessage'] ?? $r['_error'] ?? 'create failed'];
        q('INSERT INTO payments (order_id, gateway, ref, status, note, created_at) VALUES (?,?,?,?,?,?)', [$o['id'], 'bkash', $r['paymentID'], 'started', $invoice, now()]);
        return ['url' => $r['bkashURL']];
    }
    $r = http_json(gateway_base('paystation') . '/initiate-payment', [], [
        'merchantId' => setting('ps_merchant'), 'password' => setting('ps_pass'), 'invoice_number' => $invoice,
        'currency' => 'BDT', 'payment_amount' => (int)$o['amount'], 'pay_with_charge' => 0,
        'cust_name' => $o['name'], 'cust_phone' => $o['phone'], 'cust_email' => $o['email'],
        'callback_url' => base_url() . '/callback-paystation.php?inv=' . urlencode($invoice),
        'reference' => $o['order_no'], 'checkout_items' => 'Hisab Khata app',
    ], true);
    if (empty($r['payment_url'])) return ['error' => $r['message'] ?? $r['_error'] ?? 'initiate failed'];
    q('INSERT INTO payments (order_id, gateway, ref, status, created_at) VALUES (?,?,?,?,?)', [$o['id'], 'paystation', $invoice, 'started', now()]);
    return ['url' => $r['payment_url']];
}

/** Marks an order paid exactly once, then mails the buyer and reports the sale. */
function mark_paid(int $orderId, string $gateway, string $trx): bool {
    $n = q("UPDATE orders SET status = 'paid', gateway = ?, trx_id = ?, paid_at = ? WHERE id = ? AND status NOT IN ('paid','refunded')", [$gateway, $trx, now(), $orderId])->rowCount();
    if ($n !== 1) return false;
    $o = row('SELECT * FROM orders WHERE id = ?', [$orderId]);
    send_order_mail($o);
    server_purchase($o);
    if (setting('notify_email') !== '') send_mail(setting('notify_email'), 'নতুন অর্ডার ' . $o['order_no'] . ' (৳' . $o['amount'] . ')', "{$o['name']}\n{$o['phone']}\n{$o['email']}\n$gateway: $trx");
    return true;
}
function payment_status(int $id, string $status, string $trx = '', string $note = ''): void {
    q('UPDATE payments SET status = ?, trx_id = ?, note = ? WHERE id = ?', [$status, $trx, mb_substr($note, 0, 300), $id]);
}
function order_status_if_open(int $orderId, string $status): void {
    q("UPDATE orders SET status = ? WHERE id = ? AND status NOT IN ('paid','refunded')", [$status, $orderId]);
}

/** Confirms a bKash payment with bKash itself; the browser's word is never trusted. */
function verify_bkash(string $paymentID, bool $execute): ?array {
    $p = row("SELECT * FROM payments WHERE ref = ? AND gateway = 'bkash'", [$paymentID]);
    if (!$p) return null;
    $o = row('SELECT * FROM orders WHERE id = ?', [$p['order_id']]);
    if ($o['status'] === 'paid') return $o;
    $r = $execute ? bkash_call('/execute', ['paymentID' => $paymentID]) : [];
    if (($r['transactionStatus'] ?? '') !== 'Completed') $r = bkash_call('/payment/status', ['paymentID' => $paymentID]);
    if (($r['transactionStatus'] ?? '') === 'Completed' && !empty($r['trxID'])
        && (float)($r['amount'] ?? 0) >= (float)$o['amount'] && ($r['merchantInvoiceNumber'] ?? $p['note']) === $p['note']) {
        payment_status((int)$p['id'], 'success', $r['trxID'], $p['note']);
        mark_paid((int)$o['id'], 'bkash', $r['trxID']);
    } else {
        payment_status((int)$p['id'], 'failed', '', $p['note']);
        order_status_if_open((int)$o['id'], 'failed');
    }
    return row('SELECT * FROM orders WHERE id = ?', [$o['id']]);
}
function verify_paystation(string $invoice): ?array {
    $p = row("SELECT * FROM payments WHERE ref = ? AND gateway = 'paystation'", [$invoice]);
    if (!$p) return null;
    $o = row('SELECT * FROM orders WHERE id = ?', [$p['order_id']]);
    if ($o['status'] === 'paid') return $o;
    $r = http_json(gateway_base('paystation') . '/transaction-status', ['merchantId: ' . setting('ps_merchant')], ['invoice_number' => $invoice], true);
    $d = $r['data'] ?? [];
    $st = strtolower((string)($d['trx_status'] ?? ''));
    if ($st === 'success' && ($d['invoice_number'] ?? '') === $invoice && (float)($d['payment_amount'] ?? 0) >= (float)$o['amount']) {
        payment_status((int)$p['id'], 'success', (string)($d['trx_id'] ?? ''));
        mark_paid((int)$o['id'], 'paystation', (string)($d['trx_id'] ?? ''));
    } elseif ($st !== 'processing') {
        payment_status((int)$p['id'], 'failed', '', $st ?: (string)($r['message'] ?? $r['_error'] ?? ''));
        order_status_if_open((int)$o['id'], 'failed');
    }
    return row('SELECT * FROM orders WHERE id = ?', [$o['id']]);
}
