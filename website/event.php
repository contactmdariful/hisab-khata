<?php
// ব্রাউজারের ইভেন্টের সার্ভার-সাইড কপি (Meta Conversions API)। Purchase এখান থেকে কখনো নেওয়া হয় না।
require __DIR__ . '/inc/boot.php';
$name = (string)($_POST['e'] ?? ''); $id = (string)($_POST['id'] ?? '');
$origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !in_array($name, ['PageView', 'ViewContent', 'AddToCart', 'Lead', 'InitiateCheckout', 'AddPaymentInfo', 'Contact'], true)
    || !preg_match('/^[A-Za-z0-9.]{8,60}$/', $id) || ($origin !== '' && parse_url($origin, PHP_URL_HOST) !== parse_url(base_url(), PHP_URL_HOST))) { http_response_code(400); exit; }
http_response_code(204);
if (tid('meta_pixel') === '' || setting('meta_capi_token') === '' || throttled('ev:' . ip(), 60, 10)) exit;
$o = order_by_token((string)($_POST['o'] ?? ''));
$path = preg_replace('~[^A-Za-z0-9/._\-]~', '', (string)($_POST['u'] ?? '/'));
$body = meta_payload($name, $id, $o ? (int)$o['amount'] : pricing()['price'], visitor_meta(), $o, base_url() . '/' . ltrim($path, '/'));
session_write_close();
if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
send_meta($name, $body);
