<?php
declare(strict_types=1);

/*
 * ব্রাউজার + সার্ভার ট্র্যাকিং। প্রতিটি ইভেন্টের একটি event_id থাকে, তাই Meta দুটিকে একবারই গোনে।
 * এক পেজের ফানেল: PageView, ViewContent (হোম), AddToCart (অর্ডার বোতাম), InitiateCheckout (ফর্মে প্রথম চাপ),
 * Lead (ফর্ম সফল), AddPaymentInfo (গেটওয়ে বাছা), Contact (WhatsApp) : ব্রাউজার + /event.php
 * Purchase : ধন্যবাদ পেজ + পেমেন্ট নিশ্চিত হলে সার্ভার (mark_paid)
 */
const META_API = 'v25.0';
const EVENT_NAMES = ['PageView' => 'page_view', 'ViewContent' => 'view_item', 'AddToCart' => 'add_to_cart',
    'Lead' => 'generate_lead', 'InitiateCheckout' => 'begin_checkout', 'AddPaymentInfo' => 'add_payment_info', 'Contact' => 'contact', 'AppDownload' => 'app_download', 'Purchase' => 'purchase'];

function tid(string $k): string { return preg_replace('/[^A-Za-z0-9_\-]/', '', setting($k)); }

/** fbclid থেকে _fbc কুকি এবং কোন বিজ্ঞাপন/উৎস থেকে এলো তা মনে রাখে। */
function capture_source(): void {
    if (PHP_SAPI === 'cli' || headers_sent()) return;
    $clean = fn($v) => substr(preg_replace('/[^A-Za-z0-9_\-.]/', '', (string)$v), 0, 200);
    if (!empty($_GET['fbclid']) && is_string($_GET['fbclid'])) {
        $fbc = 'fb.1.' . (int)(microtime(true) * 1000) . '.' . $clean($_GET['fbclid']);
        setcookie('_fbc', $fbc, ['expires' => time() + 90 * 86400, 'path' => '/', 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
        $_COOKIE['_fbc'] = $fbc;
    }
    $src = '';
    if (is_string($_GET['utm_source'] ?? null)) $src = $clean($_GET['utm_source']) . (is_string($_GET['utm_campaign'] ?? null) ? ' / ' . $clean($_GET['utm_campaign']) : '');
    elseif (isset($_GET['gclid']) || isset($_GET['wbraid']) || isset($_GET['gbraid'])) $src = 'Google Ads';
    elseif (isset($_GET['fbclid'])) $src = 'Facebook';
    if ($src !== '') $_SESSION['src'] = substr($src, 0, 80);
}

/** Saved with the order so server-side events can be matched to the visitor. */
function visitor_meta(): array {
    $cid = ''; $sid = '';
    if (preg_match('/GA\d\.\d\.(\d+\.\d+)/', (string)($_COOKIE['_ga'] ?? ''), $m)) $cid = $m[1];
    $gid = str_replace('G-', '', tid('ga4_id'));
    if ($gid !== '' && preg_match('/^GS\d\.\d\.s?(\d+)/', (string)($_COOKIE['_ga_' . $gid] ?? ''), $m)) $sid = $m[1];
    return [
        'ip' => ip(), 'ua' => substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 300),
        'fbp' => substr((string)($_COOKIE['_fbp'] ?? ''), 0, 100), 'fbc' => substr((string)($_COOKIE['_fbc'] ?? ''), 0, 200),
        'ga' => $cid, 'sid' => $sid, 'src' => (string)($_SESSION['src'] ?? ''),
    ];
}

/** $o থাকলে ক্রেতার তথ্য (hash করা) সহ। Returns the Meta request body. */
function meta_payload(string $name, string $id, int $value, array $visitor, ?array $o, string $url): array {
    $h = fn(string $v) => $v === '' ? '' : [hash('sha256', $v)];
    $user = ['client_ip_address' => $visitor['ip'] ?? '', 'client_user_agent' => $visitor['ua'] ?? '', 'fbp' => $visitor['fbp'] ?? '', 'fbc' => $visitor['fbc'] ?? ''];
    if ($o) $user += [
        'em' => $h(strtolower(trim($o['email']))), 'ph' => $h('88' . $o['phone']),
        'fn' => $h(mb_strtolower(trim((string)strtok($o['name'], ' ')))), 'country' => $h('bd'), 'external_id' => $h($o['phone']),
    ];
    $event = ['event_name' => $name, 'event_time' => time(), 'event_id' => $id, 'action_source' => 'website', 'event_source_url' => $url, 'user_data' => array_filter($user)];
    if (!in_array($name, ['PageView', 'Contact'], true)) {
        $event['custom_data'] = ['currency' => 'BDT', 'value' => $value, 'content_ids' => ['hisab-khata'], 'content_type' => 'product', 'content_name' => 'Hisab Khata'];
        if ($name === 'Purchase' && $o) $event['custom_data']['order_id'] = $o['order_no'];
    }
    $body = ['data' => [$event]];
    if (setting('meta_test_code') !== '') $body['test_event_code'] = setting('meta_test_code');
    return $body;
}

/** POST that returns [status code, body]. GA4 answers with an empty body, so http_json is not enough. */
function post_status(string $url, array $body): array {
    global $CFG;
    if (!empty($CFG['track_override'])) $url = $CFG['track_override'] . '?to=' . rawurlencode($url); // local testing only
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode($body)]);
    $res = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    return [$code, $res === false ? $err : (string)$res];
}
function log_event(string $name, string $channel, bool $ok, string $note = ''): void {
    q('INSERT INTO events (name, channel, ok, note, at) VALUES (?,?,?,?,?)', [$name, $channel, $ok ? 1 : 0, mb_substr($note, 0, 300), now()]);
    if (random_int(1, 50) === 1) q('DELETE FROM events WHERE at < ?', [date('Y-m-d H:i:s', time() - 30 * 86400)]);
}
function send_meta(string $name, array $body): array {
    if (tid('meta_pixel') === '' || setting('meta_capi_token') === '') return [false, 'Pixel ID or access token is missing'];
    [$code, $res] = post_status('https://graph.facebook.com/' . META_API . '/' . tid('meta_pixel') . '/events?access_token=' . rawurlencode(setting('meta_capi_token')), $body);
    $j = json_decode($res, true);
    $ok = $code === 200 && !empty($j['events_received']);
    $note = $ok ? '' : ($j['error']['error_user_msg'] ?? $j['error']['message'] ?? "HTTP $code $res");
    log_event($name, 'Meta', $ok, $note);
    return [$ok, $note];
}
/** GA4 Measurement Protocol. With $debug the validation server explains what is wrong. */
function send_ga4(string $name, array $visitor, string $fallbackId, array $params, bool $debug = false): array {
    if (tid('ga4_id') === '' || setting('ga4_secret') === '') return [false, 'Measurement ID or API secret is missing'];
    $params += ['engagement_time_msec' => 1];
    if (($visitor['sid'] ?? '') !== '') $params['session_id'] = $visitor['sid'];
    [$code, $res] = post_status('https://www.google-analytics.com/' . ($debug ? 'debug/' : '') . 'mp/collect?measurement_id=' . tid('ga4_id') . '&api_secret=' . rawurlencode(setting('ga4_secret')),
        ['client_id' => ($visitor['ga'] ?? '') ?: $fallbackId, 'events' => [['name' => $name, 'params' => $params]]]);
    $msg = $debug ? (json_decode($res, true)['validationMessages'][0]['description'] ?? '') : '';
    $ok = $code >= 200 && $code < 300 && $msg === '';
    $note = $ok ? '' : ($msg ?: "HTTP $code");
    if (!$debug) log_event($name, 'GA4', $ok, $note);
    return [$ok, $note];
}
function ga4_order_params(array $o): array {
    return ['transaction_id' => $o['order_no'], 'value' => (int)$o['amount'], 'currency' => 'BDT', 'items' => [['item_id' => 'hisab-khata', 'item_name' => 'Hisab Khata', 'price' => (int)$o['amount'], 'quantity' => 1]]];
}

/** Server-side Purchase. GA4 removes the duplicate of the browser one by transaction_id. */
function server_purchase(array $o): void {
    $m = json_decode((string)$o['meta'], true) ?: [];
    if (tid('meta_pixel') !== '' && setting('meta_capi_token') !== '') send_meta('Purchase', meta_payload('Purchase', $o['order_no'], (int)$o['amount'], $m, $o, base_url() . '/'));
    if (tid('ga4_id') !== '' && setting('ga4_secret') !== '') send_ga4('purchase', $m, 'order.' . $o['id'], ga4_order_params($o));
}
function server_refund(array $o): void {
    if (tid('ga4_id') !== '' && setting('ga4_secret') !== '') send_ga4('refund', json_decode((string)$o['meta'], true) ?: [], 'order.' . $o['id'], ga4_order_params($o));
}

/**
 * Browser tags. $purchase = paid order shown for the first time, $order = order being paid, $landing = home page.
 */
function tracking_head(?array $purchase = null, ?array $order = null, bool $landing = false): string {
    $px = tid('meta_pixel'); $ga = tid('ga4_id'); $ads = tid('gads_id'); $lab = tid('gads_label'); $cl = tid('clarity_id');
    $o = $purchase ?: $order;
    $j = fn($v) => json_encode($v, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
    $value = $o ? (int)$o['amount'] : pricing()['price'];
    $out = '';
    if ($px !== '') {
        $match = $o ? ',' . $j(['em' => strtolower(trim($o['email'])), 'ph' => '88' . $o['phone']]) : '';
        $out .= "<script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');fbq('init','$px'$match);</script>";
    }
    if ($ga !== '' || $ads !== '') {
        $first = $ga !== '' ? $ga : $ads;
        $out .= "<script async src=\"https://www.googletagmanager.com/gtag/js?id=$first\"></script><script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}gtag('js',new Date());";
        if ($ga !== '') $out .= "gtag('config','$ga');";
        if ($ads !== '') $out .= "gtag('config','$ads',{allow_enhanced_conversions:true});";
        if ($o) $out .= "gtag('set','user_data'," . $j(['email' => strtolower(trim($o['email'])), 'phone_number' => '+88' . $o['phone']]) . ');';
        $out .= '</script>';
    }
    if ($cl !== '') {
        $out .= "<script>(function(c,l,a,r,i,t,y){c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};t=l.createElement(r);t.async=1;t.src='https://www.clarity.ms/tag/'+i;y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y)})(window,document,'clarity','script','$cl');</script>";
    }
    if ($px === '' && $ga === '' && $ads === '' && $cl === '') return '';
    $cfg = ['v' => $value, 'o' => $o['token'] ?? '', 'ga' => $ga, 'names' => EVENT_NAMES];
    // hk(name): pixel, gtag, clarity এবং সার্ভারে একই event_id দিয়ে পাঠায়
    $js = 'var HK=' . $j($cfg) . ";function hk(n,extra,eid,local){var id=eid||n+'.'+Date.now().toString(36)+Math.random().toString(36).slice(2,8),g=HK.names[n],p=(n=='PageView'||n=='Contact')?{}:{value:HK.v,currency:'BDT',content_ids:['hisab-khata'],content_type:'product',content_name:'Hisab Khata'};"
        . "window.fbq&&fbq(n=='AppDownload'?'trackCustom':'track',n,p,{eventID:id});"
        . "if(window.gtag&&HK.ga&&n!='PageView'){var d={send_to:HK.ga};if(n!='Contact'){d.value=HK.v;d.currency='BDT';d.items=[{item_id:'hisab-khata',item_name:'Hisab Khata',price:HK.v,quantity:1}]}for(var k in extra||{})d[k]=extra[k];gtag('event',g,d)}"
        . "window.clarity&&clarity('event',g);"
        . "if(!local&&n!='AppDownload'&&navigator.sendBeacon){navigator.sendBeacon('/event.php',new URLSearchParams({e:n,id:id,o:HK.o,u:location.pathname}))}}"
        . "document.addEventListener('click',function(ev){var a=ev.target.closest&&ev.target.closest('a');if(!a)return;var h=a.getAttribute('href')||'';"
        . "if(h.indexOf('wa.me')>-1)hk('Contact');else if(h.indexOf('download.php')>-1)hk('AppDownload');"
        . ($landing ? "else if(h=='#checkout'&&!HK.cart){HK.cart=1;hk('AddToCart')}" : '') . '},true);';
    // এক পেজের চেকআউট: ফর্মে প্রথমবার হাত দিলেই InitiateCheckout
    if ($landing) $js .= "var ic=function(ev){if(!HK.ic&&ev.target.closest&&ev.target.closest('#checkout form')){HK.ic=1;hk('InitiateCheckout')}};document.addEventListener('focusin',ic);document.addEventListener('submit',ic,true);"
        // ফর্ম জমা: Lead ও AddPaymentInfo ব্রাউজার থেকে; একই আইডিতে সার্ভার কপি যায় checkout.php থেকে
        . "document.addEventListener('submit',function(ev){var f=ev.target;if(!f.eid_lead||!f.querySelector('[name=gateway]:checked'))return;var r=function(n){return n+'.'+Date.now().toString(36)+Math.random().toString(36).slice(2,8)},l=r('Lead'),p=r('AddPaymentInfo');f.eid_lead.value=l;f.eid_pay.value=p;hk('Lead',null,l,1);hk('AddPaymentInfo',null,p,1)},true);";
    if ($purchase) {
        // Purchase: server side is sent by mark_paid with the same id (order number)
        $no = preg_replace('/[^A-Z0-9\-]/', '', $purchase['order_no']);
        $js .= "window.fbq&&(fbq('track','PageView'),fbq('track','Purchase',{value:HK.v,currency:'BDT',content_ids:['hisab-khata'],content_type:'product'},{eventID:'$no'}));";
        if ($ga !== '') $js .= "window.gtag&&gtag('event','purchase'," . $j(['send_to' => $ga] + ga4_order_params($purchase)) . ');';
        if ($ads !== '' && $lab !== '') $js .= "window.gtag&&gtag('event','conversion',{send_to:'$ads/$lab',value:HK.v,currency:'BDT',transaction_id:'$no'});";
        $js .= "window.clarity&&clarity('event','purchase');";
    } else {
        $js .= "hk('PageView');";
        if ($landing) $js .= "hk('ViewContent');";
        if ($order) {
            if (empty($order['lead_done'])) $js .= "try{if(!sessionStorage['lead'+HK.o]){sessionStorage['lead'+HK.o]=1;hk('Lead')}}catch(e){hk('Lead')}";
            $js .= "document.addEventListener('submit',function(){hk('AddPaymentInfo')},true);";
        }
    }
    return $out . "<script>$js</script>";
}
