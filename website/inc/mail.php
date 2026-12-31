<?php
declare(strict_types=1);
require_once __DIR__ . '/vendor/autoload.php';
use PHPMailer\PHPMailer\PHPMailer;

/** Sends one mail through the SMTP account set in the admin panel. Returns '' or the error. */
function send_mail(string $to, string $subject, string $text): string {
    global $CFG;
    if (!empty($CFG['mail_log'])) { // local testing only
        file_put_contents($CFG['mail_log'], json_encode(compact('to', 'subject', 'text'), JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND);
        return '';
    }
    if (setting('smtp_host') === '') return 'SMTP is not set up';
    try {
        $m = new PHPMailer(true);
        $m->isSMTP();
        $m->Host = setting('smtp_host');
        $m->Port = (int)setting('smtp_port');
        $m->SMTPSecure = setting('smtp_secure') === 'tls' ? 'tls' : 'ssl';
        $m->SMTPAuth = true;
        $m->Username = setting('smtp_user');
        $m->Password = setting('smtp_pass');
        $m->Timeout = 20;
        $m->CharSet = 'UTF-8';
        $m->setFrom(setting('smtp_from') ?: setting('smtp_user'), setting('smtp_name'));
        $m->addAddress($to);
        $m->Subject = $subject;
        $m->isHTML(true);
        $m->Body = mail_html($text);
        $m->AltBody = $text;
        $m->send();
        return '';
    } catch (Throwable $ex) {
        return $ex->getMessage();
    }
}
function mail_html(string $text): string {
    $body = nl2br(preg_replace('~(https?://[^\s<]+)~', '<a href="$1" style="color:#8a1030;font-weight:bold">$1</a>', e($text)));
    return '<div style="background:#fbf6f4;padding:24px 12px;font-family:\'Noto Sans Bengali\',Arial,sans-serif">'
        . '<div style="max-width:560px;margin:0 auto;background:#fff;border-radius:16px;overflow:hidden;border:1px solid #f0e0e3">'
        . '<div style="background:#8a1030;color:#fff;padding:20px 28px;font-size:22px;font-weight:bold">হিসাব <span style="color:#f9bb3a">খাতা</span></div>'
        . '<div style="padding:28px;color:#2a0f17;font-size:16px;line-height:1.7">' . $body . '</div></div></div>';
}
/** Where alerts for the shop owner go: the address set in the panel, otherwise the admin login email. */
function admin_email(): string {
    return setting('notify_email') ?: (string)(row('SELECT email FROM admins ORDER BY id LIMIT 1')['email'] ?? '');
}
function notify_admin(string $subject, array $o, string $extra = ''): void {
    $to = admin_email();
    if ($to === '') return;
    $err = send_mail($to, $subject . ' ' . $o['order_no'] . ' (৳' . $o['amount'] . ')',
        "Order: {$o['order_no']}\nName: {$o['name']}\nPhone: {$o['phone']}\nEmail: {$o['email']}\nAmount: ৳{$o['amount']}" . ($extra !== '' ? "\n$extra" : '')
        . "\n\nOpen the order: " . base_url() . '/admin/?p=orders&id=' . $o['id']);
    if ($err !== '') error_log('hisab admin alert: ' . $err);
}
function order_vars(array $o): array {
    return [
        '{name}' => $o['name'], '{order_no}' => $o['order_no'], '{amount}' => (string)$o['amount'],
        '{download_link}' => base_url() . '/download.php?o=' . $o['token'],
        '{key}' => setting('app_key_code'), '{account_link}' => base_url() . '/login.php',
        '{whatsapp}' => setting('whatsapp'),
    ];
}
/** Order mail with download link and activation key. Records the result on the order. */
function send_order_mail(array $o): string {
    $v = order_vars($o);
    $err = setting('app_key_code') === '' ? 'The activation key is not set in the admin panel'
        : send_mail($o['email'], strtr(setting('mail_subject'), $v), strtr(setting('mail_body'), $v));
    q('UPDATE orders SET emailed_at = ?, mail_error = ? WHERE id = ?', [$err === '' ? now() : null, $err === '' ? null : mb_substr($err, 0, 500), $o['id']]);
    return $err;
}
