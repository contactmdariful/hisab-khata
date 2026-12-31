<?php
declare(strict_types=1);

function tid(string $k): string { return preg_replace('/[^A-Za-z0-9_\-]/', '', setting($k)); }

/** Browser tags. $events: list of [name, data] fired once on this page. */
function tracking_head(?array $purchase = null, bool $checkout = false): string {
    $px = tid('meta_pixel'); $ga = tid('ga4_id'); $ads = tid('gads_id'); $lab = tid('gads_label'); $cl = tid('clarity_id');
    $out = '';
    if ($px !== '') {
        $out .= "<script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');fbq('init','$px');fbq('track','PageView');</script>";
    }
    if ($ga !== '' || $ads !== '') {
        $first = $ga !== '' ? $ga : $ads;
        $out .= "<script async src=\"https://www.googletagmanager.com/gtag/js?id=$first\"></script><script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}gtag('js',new Date());";
        if ($ga !== '') $out .= "gtag('config','$ga');";
        if ($ads !== '') $out .= "gtag('config','$ads');";
        $out .= '</script>';
    }
    if ($cl !== '') {
        $out .= "<script>(function(c,l,a,r,i,t,y){c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};t=l.createElement(r);t.async=1;t.src='https://www.clarity.ms/tag/'+i;y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y)})(window,document,'clarity','script','$cl');</script>";
    }
    $js = '';
    if ($checkout) {
        $js .= "window.fbq&&fbq('track','InitiateCheckout');window.gtag&&gtag('event','begin_checkout');";
    }
    if ($purchase) {
        $v = (int)$purchase['amount']; $no = preg_replace('/[^A-Z0-9\-]/', '', $purchase['order_no']);
        $js .= "window.fbq&&fbq('track','Purchase',{value:$v,currency:'BDT'},{eventID:'$no'});";
        if ($ga !== '' && setting('ga4_secret') === '') $js .= "window.gtag&&gtag('event','purchase',{send_to:'$ga',transaction_id:'$no',value:$v,currency:'BDT'});";
        if ($ads !== '' && $lab !== '') $js .= "window.gtag&&gtag('event','conversion',{send_to:'$ads/$lab',value:$v,currency:'BDT',transaction_id:'$no'});";
    }
    return $out . ($js !== '' ? "<script>$js</script>" : '');
}

/** Saved with the order so the server-side purchase event can be matched to the visitor. */
function visitor_meta(): array {
    $cid = '';
    if (preg_match('/GA\d\.\d\.(\d+\.\d+)/', (string)($_COOKIE['_ga'] ?? ''), $m)) $cid = $m[1];
    return [
        'ip' => ip(), 'ua' => substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 300),
        'fbp' => substr((string)($_COOKIE['_fbp'] ?? ''), 0, 100), 'fbc' => substr((string)($_COOKIE['_fbc'] ?? ''), 0, 200),
        'ga' => $cid,
    ];
}

/** Server-side Purchase: Meta Conversions API and GA4 Measurement Protocol. */
function server_purchase(array $o): void {
    $m = json_decode((string)$o['meta'], true) ?: [];
    if (tid('meta_pixel') !== '' && setting('meta_capi_token') !== '') {
        $body = ['data' => [[
            'event_name' => 'Purchase', 'event_time' => time(), 'event_id' => $o['order_no'], 'action_source' => 'website',
            'event_source_url' => base_url() . '/',
            'user_data' => array_filter([
                'em' => [hash('sha256', strtolower(trim($o['email'])))], 'ph' => [hash('sha256', '88' . $o['phone'])],
                'client_ip_address' => $m['ip'] ?? '', 'client_user_agent' => $m['ua'] ?? '', 'fbp' => $m['fbp'] ?? '', 'fbc' => $m['fbc'] ?? '',
            ]),
            'custom_data' => ['currency' => 'BDT', 'value' => (int)$o['amount']],
        ]]];
        if (setting('meta_test_code') !== '') $body['test_event_code'] = setting('meta_test_code');
        http_json('https://graph.facebook.com/v21.0/' . tid('meta_pixel') . '/events?access_token=' . rawurlencode(setting('meta_capi_token')), [], $body);
    }
    if (tid('ga4_id') !== '' && setting('ga4_secret') !== '') {
        http_json('https://www.google-analytics.com/mp/collect?measurement_id=' . tid('ga4_id') . '&api_secret=' . rawurlencode(setting('ga4_secret')), [], [
            'client_id' => ($m['ga'] ?? '') ?: (string)$o['id'],
            'events' => [['name' => 'purchase', 'params' => ['transaction_id' => $o['order_no'], 'value' => (int)$o['amount'], 'currency' => 'BDT']]],
        ]);
    }
}
