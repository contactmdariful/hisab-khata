<?php
require dirname(__DIR__) . '/inc/boot.php';

function admin_top(string $title, bool $nav = true): void {
    $p = $_GET['p'] ?? 'home';
    $flash = '';
    if (!empty($_SESSION['flash'])) { [$ok, $m] = $_SESSION['flash']; unset($_SESSION['flash']); $flash = '<p class="' . ($ok ? 'ok' : 'err') . '" role="status">' . e($m) . '</p>'; }
    if (!$nav) {
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>' . e($title) . ' | Hisab Khata</title><link rel="icon" href="/assets/img/logo.png"><link rel="stylesheet" href="/assets/app.css"><link rel="stylesheet" href="/assets/admin.css"></head><body class="plain"><main class="wrap"><div class="narrow"><h1>' . e($title) . '</h1></div>' . $flash;
        return;
    }
    $open = (int)row("SELECT COUNT(*) n FROM orders WHERE status IN ('pending','failed','cancelled')")['n'];
    $ref = (int)row("SELECT COUNT(*) n FROM refund_requests WHERE status = 'open'")['n'];
    panel_top($title, [
        'home' => ['Dashboard', 'Sales', ''], 'orders' => ['Orders', '', $open ? "$open open" : ''], 'customers' => ['Customers', '', ''], 'refunds' => ['Refund requests', '', $ref ? (string)$ref : ''],
        'offers' => ['Price, offer & coupons', 'Product', ''], 'app' => ['App & activation key', '', ''], 'content' => ['Page content', '', ''],
        'payment' => ['Payment gateways', 'Settings', ''], 'email' => ['Email', '', ''], 'tracking' => ['Tracking', '', ''], 'security' => ['Security', '', ''],
    ], $p, '?p=logout', 'admin');
    echo $flash;
}
function admin_end(): void { if (empty($_SESSION['admin'])) echo '</main></body></html>'; else panel_end(); }
function done(string $p, string $msg, bool $ok = true): void { $_SESSION['flash'] = [$ok, $msg]; go('?p=' . $p); }
/** One form row. Secret fields are never sent back to the browser. */
function field(string $k, string $label, string $type = 'text', string $hint = '', array $options = []): void {
    $v = setting($k);
    echo '<label>' . e($label);
    if ($options) {
        echo "<select name=\"$k\">";
        foreach ($options as $ov => $ot) echo '<option value="' . e($ov) . '"' . ((string)$ov === $v ? ' selected' : '') . '>' . e($ot) . '</option>';
        echo '</select>';
    } elseif ($type === 'textarea') echo "<textarea name=\"$k\" rows=\"" . ($k === 'mail_body' ? 16 : 4) . '">' . e($v) . '</textarea>';
    elseif (in_array($k, SECRETS, true) && $k !== 'app_key_code') echo "<input name=\"$k\" type=\"password\" autocomplete=\"new-password\" placeholder=\"" . ($v !== '' ? 'Saved. Type only to replace it' : '') . '">';
    else echo "<input name=\"$k\" type=\"$type\" value=\"" . e($v) . '">';
    if ($hint) echo '<small>' . e($hint) . '</small>';
    echo '</label>';
}
function save_fields(array $keys): void {
    foreach ($keys as $k) {
        if (!isset($_POST[$k])) continue;
        $v = str_replace("\r\n", "\n", trim((string)$_POST[$k]));
        if ($v === '' && in_array($k, SECRETS, true) && $k !== 'app_key_code') continue;
        save_setting($k, $v);
    }
}
function csv_out(string $name, array $head, array $lines): void {
    header('Content-Type: text/csv; charset=utf-8');
    header("Content-Disposition: attachment; filename=\"$name\"");
    $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF"); fputcsv($out, $head, ',', '"', '');
    $safe = fn($v) => preg_match('/^[=+\-@\t\r]/', (string)$v) ? "'" . $v : $v;
    foreach ($lines as $l) fputcsv($out, array_map($safe, $l), ',', '"', '');
    exit;
}

const STATUS = ['paid' => 'Paid', 'pending' => 'Incomplete', 'failed' => 'Failed', 'cancelled' => 'Cancelled', 'refunded' => 'Refunded'];
function tag(string $s): string { return '<span class="tag ' . e($s) . '">' . e(STATUS[$s] ?? $s) . '</span>'; }
function table_orders(array $list): void {
    echo '<div class="scroll cards"><table><tr><th>Order</th><th>Customer</th><th>Amount</th><th>Payment</th><th>Status</th><th>Time</th><th></th></tr>';
    foreach ($list as $o) echo '<tr><td data-l="Order"><a href="?p=orders&id=' . $o['id'] . '">' . e($o['order_no']) . '</a></td><td data-l="Customer"><span>' . e($o['name']) . '<br><small>' . e($o['phone']) . '</small></span></td><td data-l="Amount">৳' . e($o['amount']) . '</td><td data-l="Payment">' . e($o['gateway'] ?: '-') . '</td><td data-l="Status">' . tag($o['status']) . '</td><td data-l="Time">' . e(date('d M, H:i', strtotime($o['created_at']))) . '</td><td><a class="sm" href="?p=orders&id=' . $o['id'] . '">Details</a></td></tr>';
    if (!$list) echo '<tr><td colspan="7">No orders yet.</td></tr>';
    echo '</table></div>';
}

$p = (string)($_GET['p'] ?? 'home');
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($post && !$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) done('app', 'The file is larger than the hosting upload limit. Use the download link instead or raise the limit.', false);
if ($post) check_csrf();

/* ---------- sign in ---------- */
if (empty($_SESSION['admin'])) {
    $err = '';
    if ($post && isset($_POST['email'])) {
        $email = strtolower(trim((string)$_POST['email']));
        if (throttled('adm:' . ip(), 8, 15)) $err = 'Too many attempts. Try again in 15 minutes.';
        else {
            $a = row('SELECT * FROM admins WHERE email = ?', [$email]);
            if ($a && password_verify((string)$_POST['password'], $a['pass'])) {
                session_regenerate_id(true);
                if (setting('admin_2fa') === '1') {
                    $code = (string)random_int(100000, 999999);
                    $sent = send_mail($email, "Admin login code: $code", "Your admin login code: $code\nIt works for 10 minutes.");
                    if ($sent === '') { $_SESSION['adm2'] = ['id' => $a['id'], 'h' => password_hash($code, PASSWORD_DEFAULT), 'exp' => time() + 600, 'n' => 0]; go('?'); }
                    $err = 'Could not send the code: ' . $sent;
                } else { $_SESSION['admin'] = $a['id']; go('?'); }
            } else $err = 'Wrong email or password.';
        }
    } elseif ($post && isset($_POST['code']) && !empty($_SESSION['adm2'])) {
        $c = &$_SESSION['adm2'];
        if ($c['exp'] > time() && ++$c['n'] <= 5 && password_verify(trim((string)$_POST['code']), $c['h'])) {
            $_SESSION['admin'] = $c['id']; unset($_SESSION['adm2']); session_regenerate_id(true); go('?');
        }
        if ($c['n'] >= 5 || $c['exp'] <= time()) unset($_SESSION['adm2']);
        $err = 'Wrong code.';
    }
    admin_top('Admin login', false);
    echo '<div class="card narrow">' . ($err ? '<p class="err">' . e($err) . '</p>' : '') . '<form method="post">' . csrf_field();
    if (!empty($_SESSION['adm2'])) echo '<label>Code from your email<input name="code" inputmode="numeric" required></label>';
    else echo '<label>Email<input name="email" type="email" required></label><label>Password<input name="password" type="password" required></label>';
    echo '<button class="btn">Log in</button></form></div>';
    admin_end(); exit;
}
if ($p === 'logout' && $post) { $_SESSION = []; session_destroy(); go('?'); }

/* ---------- actions ---------- */
if ($post) {
    $do = (string)($_POST['do'] ?? '');
    if ($p === 'orders') {
        $o = row('SELECT * FROM orders WHERE id = ?', [(int)($_POST['id'] ?? 0)]);
        if (!$o) done('orders', 'Order not found.', false);
        $back = 'orders&id=' . $o['id'];
        if ($do === 'mail') { $err = send_order_mail($o); done($back, $err === '' ? 'Email sent.' : 'Could not send: ' . $err, $err === ''); }
        if ($do === 'paid') { $ok = mark_paid((int)$o['id'], 'manual', trim((string)($_POST['trx'] ?? ''))); done($back, $ok ? 'Marked as paid. The delivery email was attempted.' : 'This order cannot be changed.', $ok); }
        if ($do === 'verify') {
            foreach (rows('SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC', [$o['id']]) as $pm) $pm['gateway'] === 'bkash' ? verify_bkash($pm['ref'], false) : verify_paystation($pm['ref']);
            $st = row('SELECT status FROM orders WHERE id = ?', [$o['id']])['status'];
            done($back, 'Checked with the gateway. Status: ' . (STATUS[$st] ?? $st));
        }
        if ($do === 'refund') {
            if (q("UPDATE orders SET status = 'refunded' WHERE id = ? AND status = 'paid'", [$o['id']])->rowCount() === 1) { q("UPDATE refund_requests SET status = 'done' WHERE order_id = ?", [$o['id']]); server_refund($o); }
            done($back, 'Marked as refunded. You still have to send the money back from bKash/PayStation.');
        }
        done($back, 'Nothing was changed.', false);
    }
    if ($p === 'refunds' && $do === 'reject') { q("UPDATE refund_requests SET status = 'rejected' WHERE id = ?", [(int)$_POST['id']]); done('refunds', 'Request closed. Tell the customer why.'); }
    if ($p === 'offers') {
        if ($do === 'price') {
            if ((int)($_POST['price'] ?? 0) < 1) done('offers', 'Enter a valid price.', false);
            save_fields(['price', 'regular_price', 'offer_title', 'offer_ends']); done('offers', 'Price and offer saved.');
        }
        if ($do === 'coupon') {
            $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)($_POST['code'] ?? '')));
            $val = (int)($_POST['value'] ?? 0);
            if ($code === '' || $val < 1) done('offers', 'Enter a coupon code and a discount.', false);
            q('DELETE FROM coupons WHERE code = ?', [$code]);
            q('INSERT INTO coupons (code, kind, value, active, expires_at, max_uses) VALUES (?,?,?,1,?,?)',
              [$code, $_POST['kind'] === 'percent' ? 'percent' : 'flat', $val, ($_POST['expires'] ?? '') ?: null, max(0, (int)($_POST['max'] ?? 0))]);
            done('offers', 'Coupon saved.');
        }
        if ($do === 'delcoupon') { q('DELETE FROM coupons WHERE code = ?', [(string)$_POST['code']]); done('offers', 'Coupon deleted.'); }
    }
    if ($p === 'content') { save_fields(['hero_title', 'hero_mark', 'hero_text', 'guarantee_text', 'whatsapp']); done('content', 'Saved.'); }
    if ($p === 'app') {
        $f = $_FILES['apk'] ?? null;
        if ($do === 'remove') { @unlink(ROOT . '/storage/apk/' . basename(setting('app_file'))); save_setting('app_file', ''); done('app', 'Uploaded file removed. Downloads now use the link.'); }
        if (($_POST['app_url'] ?? '') !== '' && !preg_match('~^https://~', trim($_POST['app_url']))) done('app', 'The link must start with https://', false);
        save_fields(['app_url', 'app_version', 'app_key_code']);
        if ($f && $f['error'] !== UPLOAD_ERR_NO_FILE) {
            if ($f['error'] !== UPLOAD_ERR_OK) done('app', 'Upload failed. The file may be over the hosting limit.', false);
            if (!str_ends_with(strtolower($f['name']), '.apk') || file_get_contents($f['tmp_name'], false, null, 0, 2) !== 'PK') done('app', 'Only APK files are accepted.', false);
            $name = bin2hex(random_bytes(12)) . '.apk';
            if (!move_uploaded_file($f['tmp_name'], ROOT . '/storage/apk/' . $name)) done('app', 'Could not store the file.', false);
            $old = setting('app_file'); if ($old !== '') @unlink(ROOT . '/storage/apk/' . basename($old));
            save_setting('app_file', $name);
        }
        done('app', 'Saved.');
    }
    if ($p === 'email') {
        save_fields(['smtp_host', 'smtp_port', 'smtp_secure', 'smtp_user', 'smtp_pass', 'smtp_from', 'smtp_name', 'notify_email', 'mail_subject', 'mail_body']);
        if ($do === 'test') {
            $to = trim((string)($_POST['test_to'] ?? ''));
            if (!filter_var($to, FILTER_VALIDATE_EMAIL)) done('email', 'Enter a valid email for the test.', false);
            $v = order_vars(['name' => 'টেস্ট ক্রেতা', 'order_no' => 'HK-TEST', 'amount' => pricing()['price'], 'token' => str_repeat('0', 32)]);
            $err = send_mail($to, strtr(setting('mail_subject'), $v), strtr(setting('mail_body'), $v));
            done('email', $err === '' ? "Test email sent to $to." : 'Could not send: ' . $err, $err === '');
        }
        done('email', 'Saved.');
    }
    if ($p === 'payment') {
        save_fields(['bkash_on', 'bkash_mode', 'bkash_user', 'bkash_pass', 'bkash_app_key', 'bkash_app_secret', 'ps_on', 'ps_mode', 'ps_merchant', 'ps_pass']);
        if ($do === 'testbkash') { $t = bkash_token(true); done('payment', isset($t['error']) ? 'bKash connection failed: ' . $t['error'] : 'bKash connection works.', !isset($t['error'])); }
        done('payment', 'Saved.');
    }
    if ($p === 'tracking') {
        save_fields(['meta_pixel', 'meta_capi_token', 'meta_test_code', 'ga4_id', 'ga4_secret', 'gads_id', 'gads_label', 'clarity_id']);
        if ($do === 'testmeta') {
            [$ok, $note] = send_meta('PageView', meta_payload('PageView', 'test.' . bin2hex(random_bytes(6)), 0, visitor_meta(), null, base_url() . '/'));
            done('tracking', $ok ? 'Meta accepted the server event.' . (setting('meta_test_code') !== '' ? ' Check the Test Events tab in Events Manager.' : '') : 'Meta rejected it: ' . $note, $ok);
        }
        if ($do === 'testga4') {
            [$ok, $note] = send_ga4('purchase', visitor_meta(), 'test.1', ga4_order_params(['order_no' => 'HK-TEST', 'amount' => pricing()['price']]), true);
            done('tracking', $ok ? 'The GA4 event is well formed (validation only, not counted in reports). GA4 does not report a wrong API secret, so confirm a real order in Realtime.' : 'GA4 problem: ' . $note, $ok);
        }
        done('tracking', 'Saved.');
    }
    if ($p === 'security') {
        $a = row('SELECT * FROM admins WHERE id = ?', [$_SESSION['admin']]);
        if ($do === 'pass') {
            if (!password_verify((string)$_POST['old'], $a['pass'])) done('security', 'Current password is wrong.', false);
            if (strlen((string)$_POST['new']) < 10) done('security', 'The new password needs at least 10 characters.', false);
            q('UPDATE admins SET pass = ? WHERE id = ?', [password_hash((string)$_POST['new'], PASSWORD_DEFAULT), $a['id']]);
            done('security', 'Password changed.');
        }
        if ($do === '2fa') {
            if ($_POST['admin_2fa'] === '1') {
                $err = send_mail($a['email'], 'Email login code is being turned on', 'If you received this, the email code for admin login will work.');
                if ($err !== '') done('security', 'Fix SMTP first, otherwise you would be locked out: ' . $err, false);
            }
            save_fields(['admin_2fa']); done('security', 'Saved.');
        }
    }
}

if ($p === 'export') csv_out('orders.csv', ['order', 'date', 'name', 'phone', 'email', 'amount', 'coupon', 'status', 'gateway', 'trx'],
    array_map(fn($o) => [$o['order_no'], $o['created_at'], $o['name'], $o['phone'], $o['email'], $o['amount'], $o['coupon'], $o['status'], $o['gateway'], $o['trx_id']], rows('SELECT * FROM orders ORDER BY id DESC')));
if ($p === 'export_customers') csv_out('customers.csv', ['name', 'phone', 'email', 'orders', 'total'],
    array_map(fn($c) => [$c['name'], $c['phone'], $c['email'], $c['n'], $c['t']], rows("SELECT MAX(name) name, MAX(phone) phone, email, COUNT(*) n, SUM(amount) t FROM orders WHERE status = 'paid' GROUP BY email ORDER BY t DESC")));

/* ---------- pages ---------- */
if ($p === 'orders' && isset($_GET['id'])) {
    $o = row('SELECT * FROM orders WHERE id = ?', [(int)$_GET['id']]);
    if (!$o) done('orders', 'Order not found.', false);
    admin_top('Order ' . $o['order_no']);
    $m = json_decode((string)$o['meta'], true) ?: [];
    echo '<p><a href="?p=orders">← All orders</a></p><div class="split"><div class="card"><h3>' . e($o['order_no']) . ' · ৳' . e($o['amount']) . ' ' . tag($o['status']) . '</h3><dl>';
    foreach (['Name' => $o['name'], 'Phone' => $o['phone'], 'Email' => $o['email'], 'Coupon' => $o['coupon'] ?: '-', 'Gateway' => $o['gateway'] ?: '-', 'Transaction ID' => $o['trx_id'] ?: '-', 'Came from' => ($m['src'] ?? '') ?: 'Direct'] as $k => $v) echo '<dt>' . $k . '</dt><dd>' . e($v) . '</dd>';
    echo '</dl><p><a class="sm" href="https://wa.me/88' . e($o['phone']) . '?text=' . rawurlencode('আসসালামু আলাইকুম ' . $o['name'] . ', হিসাব খাতার অর্ডার ' . $o['order_no'] . ' নিয়ে জানাচ্ছি।') . '" rel="noreferrer" target="_blank">Message on WhatsApp</a></p></div>';
    echo '<div class="card"><h3>Order timeline</h3><ul class="timeline">';
    foreach ([['Order placed', $o['created_at'], true], ['Payment', $o['paid_at'] ?: 'Not paid', (bool)$o['paid_at']], ['Delivery email', $o['emailed_at'] ?: ($o['mail_error'] ?: 'Not sent'), (bool)$o['emailed_at']], ['App downloaded', $o['downloads'] . ' time(s)', $o['downloads'] > 0]] as [$t, $d, $ok]) echo '<li class="' . ($ok ? 'yes' : '') . '"><b>' . $t . '</b><small>' . e($d) . '</small></li>';
    echo '</ul></div></div>';
    foreach (rows("SELECT * FROM refund_requests WHERE order_id = ? AND status = 'open'", [$o['id']]) as $rr) echo '<p class="err">Refund requested: ' . e($rr['reason']) . '</p>';
    echo '<div class="card"><h3>Actions</h3><div class="actions">';
    $act = function (string $do, string $label, string $cls = '', string $extra = '') use ($o) {
        echo '<form method="post" action="?p=orders">' . csrf_field() . '<input type="hidden" name="id" value="' . $o['id'] . '"><input type="hidden" name="do" value="' . $do . '">' . $extra . '<button class="btn ' . $cls . '">' . $label . '</button></form>';
    };
    if ($o['status'] === 'paid') { $act('mail', 'Resend email'); $act('refund', 'Mark as refunded', 'line', '<label class="check"><input type="checkbox" required> I have sent the money back</label>'); }
    elseif ($o['status'] !== 'refunded') {
        $act('verify', 'Check with gateway', 'green');
        $act('paid', 'Mark paid manually', 'line', '<label>Transaction ID or note<input name="trx" required></label>');
    } else echo '<p>This order is refunded.</p>';
    echo '</div></div><h3>Payment attempts</h3><div class="scroll"><table><tr><th>Gateway</th><th>Reference</th><th>Result</th><th>TrxID</th></tr>';
    $tries = rows('SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC', [$o['id']]);
    foreach ($tries as $pm) echo '<tr><td>' . e($pm['gateway']) . '</td><td>' . e($pm['ref']) . '</td><td>' . e($pm['status']) . '</td><td>' . e($pm['trx_id']) . '</td></tr>';
    if (!$tries) echo '<tr><td colspan="4">No payment attempt yet.</td></tr>';
    echo '</table></div>';
} elseif ($p === 'orders') {
    admin_top('Orders');
    $st = (string)($_GET['s'] ?? ''); $find = trim((string)($_GET['q'] ?? ''));
    $filters = ['paid' => "status = 'paid'", 'open' => "status = 'pending'", 'failed' => "status IN ('failed','cancelled')", 'refunded' => "status = 'refunded'"];
    $w = []; $a = [];
    if (isset($filters[$st])) $w[] = $filters[$st];
    if ($find !== '') { $w[] = '(order_no LIKE ? OR name LIKE ? OR phone LIKE ? OR email LIKE ? OR trx_id LIKE ?)'; array_push($a, ...array_fill(0, 5, "%$find%")); }
    echo '<div class="pills">';
    foreach (['' => 'All', 'paid' => 'Paid', 'open' => 'Incomplete', 'failed' => 'Failed', 'refunded' => 'Refunded'] as $k => $t) echo '<a class="' . ($st === $k ? 'on' : '') . '" href="?p=orders&s=' . $k . '">' . $t . ' (' . (int)row('SELECT COUNT(*) n FROM orders' . ($k ? ' WHERE ' . $filters[$k] : ''))['n'] . ')</a>';
    echo '<a class="right" href="?p=export">Download CSV</a></div>';
    if ($find !== '') echo '<p>Results for “' . e($find) . '” · <a href="?p=orders">clear</a></p>';
    table_orders(rows('SELECT * FROM orders' . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY id DESC LIMIT 200', $a));
} elseif ($p === 'customers') {
    admin_top('Customers');
    $find = trim((string)($_GET['q'] ?? ''));
    echo '<form class="filter"><input type="hidden" name="p" value="customers"><input name="q" aria-label="Search customers" value="' . e($find) . '" placeholder="Name, phone or email"><button class="btn">Search</button><a href="?p=export_customers">Download CSV</a></form>';
    $list = rows("SELECT MAX(name) name, MAX(phone) phone, email, COUNT(*) n, SUM(amount) t, MAX(paid_at) latest FROM orders WHERE status = 'paid'" . ($find !== '' ? ' AND (name LIKE ? OR phone LIKE ? OR email LIKE ?)' : '') . ' GROUP BY email ORDER BY latest DESC LIMIT 300', $find !== '' ? array_fill(0, 3, "%$find%") : []);
    echo '<div class="scroll cards"><table><tr><th>Customer</th><th>Email</th><th>Orders</th><th>Total</th><th></th></tr>';
    foreach ($list as $c) echo '<tr><td data-l="Customer"><span>' . e($c['name']) . '<br><small>' . e($c['phone']) . '</small></span></td><td data-l="Email">' . e($c['email']) . '</td><td data-l="Orders">' . e($c['n']) . '</td><td data-l="Total">৳' . e($c['t']) . '</td><td><a class="sm" href="?p=orders&q=' . rawurlencode($c['email']) . '">Orders</a> <a class="sm" href="https://wa.me/88' . e($c['phone']) . '" target="_blank" rel="noreferrer">WhatsApp</a></td></tr>';
    if (!$list) echo '<tr><td colspan="5">No customers yet.</td></tr>';
    echo '</table></div>';
} elseif ($p === 'refunds') {
    admin_top('Refund requests');
    $list = rows('SELECT r.*, o.order_no, o.name, o.phone, o.amount, o.gateway, o.trx_id FROM refund_requests r JOIN orders o ON o.id = r.order_id ORDER BY r.id DESC LIMIT 200');
    if (!$list) echo '<div class="card">No refund requests.</div>';
    $rn = ['open' => 'Waiting', 'done' => 'Refunded', 'rejected' => 'Closed'];
    echo '<div class="grid">';
    foreach ($list as $r) {
        echo '<div class="card"><b>' . e($r['order_no']) . ' · ৳' . e($r['amount']) . '</b> <span class="tag">' . e($rn[$r['status']] ?? $r['status']) . '</span><p>' . e($r['name']) . ' · ' . e($r['phone']) . '<br>' . e($r['gateway']) . ' ' . e($r['trx_id']) . '</p><p>' . nl2br(e($r['reason'])) . '</p><a class="sm" href="?p=orders&id=' . e($r['order_id']) . '">Open order</a>';
        if ($r['status'] === 'open') echo ' <form method="post" action="?p=refunds" class="inline">' . csrf_field() . '<input type="hidden" name="do" value="reject"><input type="hidden" name="id" value="' . e($r['id']) . '"><button class="sm">Close request</button></form>';
        echo '</div>';
    }
    echo '</div>';
} elseif ($p === 'offers') {
    admin_top('Price, offer & coupons');
    echo '<div class="grid"><div class="card"><h3>Price and offer</h3><form method="post" action="?p=offers">' . csrf_field() . '<input type="hidden" name="do" value="price">';
    field('price', 'Selling price (৳)', 'number');
    field('regular_price', 'Regular price (৳)', 'number', 'Shown struck through when higher than the selling price. Leave empty to hide.');
    field('offer_title', 'Offer name', 'text', 'Shown on the page, so write it in Bangla.');
    field('offer_ends', 'Offer ends on', 'date', 'After this day the price returns to the regular price.');
    echo '<button class="btn">Save price</button></form></div><div class="card"><h3>Coupons</h3><form method="post" action="?p=offers">' . csrf_field() . '<input type="hidden" name="do" value="coupon">
      <label>Code<input name="code" required></label><label>Discount type<select name="kind"><option value="flat">Taka</option><option value="percent">Percent</option></select></label>
      <label>Discount<input name="value" type="number" min="1" required></label><label>Expires<input name="expires" type="date"></label><label>Maximum uses (0 = no limit)<input name="max" type="number" value="0" min="0"></label><button class="btn">Add coupon</button></form>';
    foreach (rows('SELECT * FROM coupons ORDER BY code') as $c) echo '<form class="row" method="post" action="?p=offers">' . csrf_field() . '<input type="hidden" name="do" value="delcoupon"><input type="hidden" name="code" value="' . e($c['code']) . '"><span><b>' . e($c['code']) . '</b> · ' . ($c['kind'] === 'percent' ? e($c['value']) . '%' : '৳' . e($c['value'])) . ($c['expires_at'] ? ' · until ' . e($c['expires_at']) : '') . '</span><button class="sm">Delete</button></form>';
    echo '</div></div>';
} elseif ($p === 'content') {
    admin_top('Page content');
    echo '<form method="post" action="?p=content">' . csrf_field() . '<div class="grid"><div class="card"><h3>Hero section</h3>';
    field('hero_title', 'Headline (white part)'); field('hero_mark', 'Headline (gold part)'); field('hero_text', 'Description', 'textarea');
    echo '</div><div class="card"><h3>Guarantee and contact</h3>';
    field('guarantee_text', 'Guarantee text', 'textarea'); field('whatsapp', 'WhatsApp number');
    echo '</div></div><button class="btn save">Save</button></form>';
} elseif ($p === 'app') {
    admin_top('App & activation key');
    echo '<form method="post" action="?p=app" enctype="multipart/form-data">' . csrf_field() . '<div class="grid"><div class="card"><h3>Activation key and link</h3>';
    field('app_key_code', 'Activation key', 'text', 'The buyer sees this after payment and receives it by email.');
    field('app_url', 'App download link', 'url', 'With the GitHub link, new versions are picked up automatically.');
    field('app_version', 'Version (your own note)');
    echo '</div><div class="card"><h3>Upload APK (optional)</h3><label>APK file<input type="file" name="apk" accept=".apk"><small>An uploaded file is served instead of the link. Limit ' . e(ini_get('upload_max_filesize')) . '.</small></label></div></div><button class="btn save">Save</button></form>';
    if (setting('app_file') !== '') echo '<form method="post" action="?p=app">' . csrf_field() . '<input type="hidden" name="do" value="remove"><p class="ok">Downloads are served from your uploaded APK.</p><button class="btn line save">Remove uploaded file</button></form>';
} elseif ($p === 'email') {
    admin_top('Email');
    echo '<form method="post" action="?p=email">' . csrf_field() . '<div class="grid"><div class="card"><h3>SMTP</h3>';
    field('smtp_host', 'SMTP host', 'text', 'For example mail.hisabkhata.site'); field('smtp_port', 'Port', 'number'); field('smtp_secure', 'Security', 'text', '', ['ssl' => 'SSL (465)', 'tls' => 'TLS (587)']);
    field('smtp_user', 'Username (email)'); field('smtp_pass', 'Password'); field('smtp_from', 'From email', 'email'); field('smtp_name', 'From name'); field('notify_email', 'Send order alerts to', 'email', 'Each new order, payment and refund request is emailed here. Empty = your admin login email (' . (row('SELECT email FROM admins ORDER BY id LIMIT 1')['email'] ?? '') . ').');
    echo '<label>Send a test email to<input name="test_to" type="email"></label><button class="btn line" name="do" value="test">Save and send test</button></div><div class="card"><h3>Order delivery email</h3>';
    field('mail_subject', 'Subject'); field('mail_body', 'Message', 'textarea', 'Placeholders: {name} {order_no} {amount} {download_link} {key} {account_link} {whatsapp}');
    echo '</div></div><button class="btn save" name="do" value="save">Save</button></form>';
} elseif ($p === 'payment') {
    admin_top('Payment gateways');
    $mode = ['sandbox' => 'Test (Sandbox)', 'live' => 'Live']; $onoff = ['0' => 'Off', '1' => 'On'];
    echo '<form method="post" action="?p=payment">' . csrf_field() . '<div class="grid"><div class="card"><h3>bKash (Tokenized Checkout)</h3>';
    field('bkash_on', 'Status', 'text', '', $onoff); field('bkash_mode', 'Mode', 'text', '', $mode);
    field('bkash_user', 'Username'); field('bkash_pass', 'Password'); field('bkash_app_key', 'App Key'); field('bkash_app_secret', 'App Secret');
    echo '<button class="btn line" name="do" value="testbkash">Save and test connection</button></div><div class="card"><h3>PayStation</h3>';
    field('ps_on', 'Status', 'text', '', $onoff); field('ps_mode', 'Mode', 'text', '', $mode); field('ps_merchant', 'Merchant ID'); field('ps_pass', 'Password');
    echo '<small>IPN URL: ' . e(base_url()) . '/ipn-paystation.php</small></div></div><button class="btn save" name="do" value="save">Save</button></form>';
} elseif ($p === 'tracking') {
    admin_top('Tracking');
    echo '<form method="post" action="?p=tracking">' . csrf_field() . '<div class="grid"><div class="card"><h3>Meta (Facebook)</h3>';
    field('meta_pixel', 'Pixel ID'); field('meta_capi_token', 'Conversions API access token'); field('meta_test_code', 'Test event code', 'text', 'Clear this after testing.');
    echo '<button class="btn line" name="do" value="testmeta">Save and test Meta</button></div><div class="card"><h3>Google</h3>';
    field('ga4_id', 'GA4 Measurement ID', 'text', 'G-XXXXXXX'); field('ga4_secret', 'GA4 Measurement Protocol API secret'); field('gads_id', 'Google Ads conversion ID', 'text', 'AW-XXXXXXX'); field('gads_label', 'Google Ads conversion label');
    echo '<button class="btn line" name="do" value="testga4">Save and test GA4</button></div><div class="card"><h3>Microsoft Clarity</h3>';
    field('clarity_id', 'Project ID');
    echo '</div></div><button class="btn save" name="do" value="save">Save</button></form>';
    echo '<h3>Which event fires when</h3><div class="scroll"><table><tr><th>When</th><th>Meta</th><th>GA4</th></tr>';
    foreach (['Page opens' => ['PageView', 'page_view'], 'Home page product view' => ['ViewContent', 'view_item'], 'Order button tapped' => ['AddToCart', 'add_to_cart'], 'Order form first touched' => ['InitiateCheckout', 'begin_checkout'], 'Form submitted, payment page opens' => ['Lead', 'generate_lead'], 'Gateway chosen' => ['AddPaymentInfo', 'add_payment_info'], 'Payment succeeds' => ['Purchase', 'purchase + Ads conversion'], 'WhatsApp tapped' => ['Contact', 'contact'], 'App download tapped' => ['AppDownload', 'app_download'], 'Order marked refunded' => ['-', 'refund']] as $k => $v) echo '<tr><td>' . $k . '</td><td>' . $v[0] . '</td><td>' . $v[1] . '</td></tr>';
    echo '</table></div><p><small>Meta receives events from both the browser and the server (AppDownload is browser only). GA4 receives purchase and refund from the server.</small></p>';
    echo '<h3>Last 30 server events</h3><div class="scroll"><table><tr><th>Time</th><th>Event</th><th>Sent to</th><th>Result</th></tr>';
    $log = rows('SELECT * FROM events ORDER BY id DESC LIMIT 30');
    foreach ($log as $l) echo '<tr><td>' . e(date('d M, H:i:s', strtotime($l['at']))) . '</td><td>' . e($l['name']) . '</td><td>' . e($l['channel']) . '</td><td><span class="tag ' . ($l['ok'] ? 'paid">Delivered' : 'failed">' . e($l['note'])) . '</span></td></tr>';
    if (!$log) echo '<tr><td colspan="4">Events appear here once a token or API secret is saved.</td></tr>';
    echo '</table></div>';
} elseif ($p === 'security') {
    admin_top('Security');
    echo '<div class="grid"><div class="card"><h3>Change password</h3><form method="post" action="?p=security">' . csrf_field() . '<input type="hidden" name="do" value="pass"><label>Current password<input name="old" type="password" required></label><label>New password<input name="new" type="password" minlength="10" required></label><button class="btn">Change password</button></form></div>';
    echo '<div class="card"><h3>Email code at login</h3><form method="post" action="?p=security">' . csrf_field() . '<input type="hidden" name="do" value="2fa">';
    field('admin_2fa', 'Status', 'text', 'Turning it on needs working SMTP.', ['0' => 'Off', '1' => 'On']);
    echo '<button class="btn">Save</button></form></div></div>';
} else {
    admin_top('Dashboard');
    $sum = fn(string $from) => row("SELECT COUNT(*) n, COALESCE(SUM(amount),0) t FROM orders WHERE status = 'paid' AND paid_at >= ?", [$from]);
    $today = $sum(date('Y-m-d 00:00:00')); $month = $sum(date('Y-m-01 00:00:00')); $all = $sum('2000-01-01');
    $open = row("SELECT COUNT(*) n FROM orders WHERE status IN ('pending','failed','cancelled')")['n'];
    $buyers = row("SELECT COUNT(DISTINCT email) n FROM orders WHERE status = 'paid'")['n'];
    echo '<div class="stats">';
    foreach (["Today's sales" => ['৳' . $today['t'], $today['n'] . ' order(s)'], 'This month' => ['৳' . $month['t'], $month['n'] . ' order(s)'], 'Incomplete orders' => [$open, 'Follow up'], 'Customers' => [$buyers, 'All time ৳' . $all['t']]] as $k => $v) echo '<div class="card"><small>' . $k . '</small><strong>' . e($v[0]) . '</strong><small>' . e($v[1]) . '</small></div>';
    echo '</div>';
    $days = [];
    for ($i = 6; $i >= 0; $i--) $days[date('Y-m-d', strtotime("-$i day"))] = 0;
    foreach (rows("SELECT paid_at, amount FROM orders WHERE status = 'paid' AND paid_at >= ?", [array_key_first($days) . ' 00:00:00']) as $r) $days[substr($r['paid_at'], 0, 10)] = ($days[substr($r['paid_at'], 0, 10)] ?? 0) + (int)$r['amount'];
    $max = max(1, max($days));
    echo '<div class="split"><div class="card"><h3>Sales, last 7 days</h3><div class="chart">';
    foreach ($days as $d => $t) echo '<div><span>৳' . $t . '</span><i style="height:' . round($t / $max * 130) . 'px"></i><span>' . date('D', strtotime($d)) . '</span></div>';
    echo '</div></div><div class="card todo"><h3>To do today</h3>';
    $todo = [];
    if (setting('app_key_code') === '') $todo[] = ['app', 'Add the activation key', 'bad'];
    if (setting('smtp_host') === '') $todo[] = ['email', 'Set up SMTP email', 'bad'];
    if (!gateways_enabled()) $todo[] = ['payment', 'Turn on a payment gateway', 'bad'];
    if (setting('meta_pixel') === '' && setting('ga4_id') === '') $todo[] = ['tracking', 'Add tracking before running ads', ''];
    $nomail = row("SELECT COUNT(*) n FROM orders WHERE status = 'paid' AND emailed_at IS NULL")['n'];
    if ($nomail) $todo[] = ['orders&s=paid', "$nomail paid order(s) without email", 'bad'];
    $rq = row("SELECT COUNT(*) n FROM refund_requests WHERE status = 'open'")['n'];
    if ($rq) $todo[] = ['refunds', "$rq refund request(s) waiting", 'bad'];
    if ($open) $todo[] = ['orders&s=open', "Follow up on $open incomplete order(s)", ''];
    foreach ($todo as [$k, $t, $c]) echo '<a class="' . $c . '" href="?p=' . $k . '">' . e($t) . '</a>';
    if (!$todo) echo '<p>All good.</p>';
    echo '</div></div><h3>Recent orders</h3>';
    table_orders(rows('SELECT * FROM orders ORDER BY id DESC LIMIT 8'));
}
admin_end();
