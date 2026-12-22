<?php
/**
 * Conversion tracking (v1.22, v1.22.1) — marketing site + owner panel.
 *
 * Key events
 *   trial_start     a restaurant creates a free-trial account (value 0, INR) — browser, sign-up "done" screen
 *   purchase        a plan invoice is PAID (online, Razorpay webhook or admin) — value = plan amount before
 *                   GST (INR), GST as `tax`, transaction_id = invoice number
 *   whatsapp_click  a WhatsApp link/button on the marketing site is clicked (browser)
 *   call_click      a tel: link/button on the marketing site is clicked (browser)
 *
 * Cookie consent (v1.22.1): GA4, Google Tag Manager, Google Ads and Meta Pixel scripts are NOT
 * loaded until the visitor clicks "Accept" in the cookie banner (cookie `ak_consent`). Rejecting
 * loads nothing. Browser events raised before a choice wait on the page and are dropped if rejected.
 *
 * Purchase from the server (v1.22.1): when Admin → SEO Manager has a GA4 Measurement ID AND a
 * Measurement Protocol API secret, `purchase` is sent to GA4 by the server as soon as the payment
 * is confirmed — once per invoice number — and never again from the browser. Without the secret,
 * the v1.22 behaviour stays: it fires in the owner's browser on their next panel visit.
 *   consent at sign-up = granted  → sent with the owner's GA client id (joins their original visit)
 *   consent at sign-up = denied   → not sent
 *   no choice recorded            → Admin setting: sent anonymously (random id, ad consent denied) or not sent
 * No name, mobile number or e-mail is ever sent anywhere.
 */

if (!defined('AK_GA4_MP_URL')) { define('AK_GA4_MP_URL', 'https://www.google-analytics.com/mp/collect'); }

/** Configured IDs (empty string = off). */
function trackCfg(): array {
    $g = fn($k) => trim((string)getSetting($k, ''));
    $ga4 = preg_match('/^G-[A-Z0-9]{4,20}$/i', $g('ga4_id')) ? strtoupper($g('ga4_id')) : '';
    return [
        'ga4'        => $ga4,
        'gtm'        => preg_match('/^GTM-[A-Z0-9]{4,12}$/i', $g('gtm_id')) ? strtoupper($g('gtm_id')) : '',
        'ads'        => preg_match('/^AW-\d{6,14}$/i', $g('gads_id')) ? strtoupper($g('gads_id')) : '',
        'ads_trial'  => preg_replace('/[^A-Za-z0-9_\-]/', '', $g('gads_trial_label')),
        'ads_buy'    => preg_replace('/[^A-Za-z0-9_\-]/', '', $g('gads_purchase_label')),
        'meta'       => preg_match('/^\d{8,20}$/', $g('meta_pixel_id')) ? $g('meta_pixel_id') : '',
        // Server-side purchase needs the GA4 ID + its Measurement Protocol API secret (never sent to browsers).
        'mp'         => $ga4 !== '' && $g('ga4_api_secret') !== '',
        'mp_anon'    => $g('ga4_mp_no_consent') !== 'skip',   // default: send anonymously when no choice was recorded
    ];
}

function trackEnabled(): bool {
    $c = trackCfg();
    return $c['ga4'] !== '' || $c['gtm'] !== '' || $c['ads'] !== '' || $c['meta'] !== '';
}

/** Visitor's cookie choice: 'granted', 'denied' or '' (not answered). */
function trackConsent(): string {
    $v = (string)($_COOKIE['ak_consent'] ?? '');
    return in_array($v, ['granted', 'denied'], true) ? $v : '';
}

/**
 * <head> snippet: cookie banner + consent-gated loader for GA4 / GTM / Ads / Meta, the
 * akTrack() helper and WhatsApp / call click events. Prints nothing when no ID is set.
 * Safe to call more than once per page (prints only the first time).
 */
function trackHeadTags(bool $pageView = true): string {
    static $done = false;
    if ($done) return '';
    $done = true;
    if (!trackEnabled()) return '';   // nothing configured → page stays exactly as before
    $c = trackCfg();
    $cfg = [
        'ga4' => $c['ga4'], 'gtm' => $c['gtm'], 'ads' => $c['ads'], 'ads_trial' => $c['ads_trial'], 'ads_buy' => $c['ads_buy'],
        'meta' => $c['meta'], 'pv' => $pageView, 'privacy' => absUrl('privacy'),
        'color' => (string)getSetting('primary_color', '#e63946'),
        'text' => 'We use cookies for analytics and ad measurement (Google Analytics, Google Ads, Meta) only if you accept. Essential cookies that keep you logged in are always on.',
    ];
    $json = json_encode($cfg, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    return '<script>window.AK_TRACK=' . $json . ';' . trackLoaderJs() . "</script>\n";
}

/** The consent banner + loader (plain ES5, no dependencies). */
function trackLoaderJs(): string {
    return <<<'JS'
(function(w,d){var C=w.AK_TRACK;if(!C)return;var loaded=false,pend=[];w.dataLayer=w.dataLayer||[];
function getC(){var m=d.cookie.match(/(?:^|; )ak_consent=(granted|denied)/);return m?m[1]:'';}
function setC(v){d.cookie='ak_consent='+v+'; path=/; max-age=31536000; SameSite=Lax'+(location.protocol==='https:'?'; Secure':'');}
function inject(src){var s=d.createElement('script');s.async=true;s.src=src;(d.head||d.documentElement).appendChild(s);}
function load(){if(loaded)return;loaded=true;
 if(C.ga4||C.ads){w.gtag=function(){w.dataLayer.push(arguments);};w.gtag('js',new Date());inject('https://www.googletagmanager.com/gtag/js?id='+encodeURIComponent(C.ga4||C.ads));
  if(C.ga4){w.gtag('config',C.ga4,C.pv?{}:{send_page_view:false});}if(C.ads){w.gtag('config',C.ads);}}
 if(C.gtm){w.dataLayer.push({'gtm.start':new Date().getTime(),event:'gtm.js'});inject('https://www.googletagmanager.com/gtm.js?id='+encodeURIComponent(C.gtm));}
 if(C.meta){!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(w,d,'script','https://connect.facebook.net/en_US/fbevents.js');w.fbq('init',C.meta);if(C.pv){w.fbq('track','PageView');}}
 var q=pend;pend=[];for(var i=0;i<q.length;i++){send(q[i][0],q[i][1]);}}
function send(ev,p){p=p||{};var cur=p.currency||'INR',val=+p.value||0,g=typeof w.gtag==='function',f=typeof w.fbq==='function';
 if(ev==='purchase'||ev==='trial_start'){
  var it=[{item_id:p.plan_id?('plan-'+p.plan_id):'plan',item_name:p.plan||'Plan',price:val,quantity:1}];
  if(ev==='purchase'){w.dataLayer.push({ecommerce:null});w.dataLayer.push({event:'purchase',ecommerce:{transaction_id:p.transaction_id,value:val,tax:+p.tax||0,currency:cur,items:it}});if(g){w.gtag('event','purchase',{transaction_id:p.transaction_id,value:val,tax:+p.tax||0,currency:cur,items:it});}}
  else{w.dataLayer.push({event:ev,value:val,currency:cur,method:p.method||'website'});if(g){w.gtag('event',ev,{value:val,currency:cur,method:p.method||'website'});w.gtag('event','sign_up',{method:'free_trial'});}}
  var lbl=ev==='purchase'?C.ads_buy:C.ads_trial;if(g&&C.ads&&lbl){w.gtag('event','conversion',{send_to:C.ads+'/'+lbl,value:val,currency:cur,transaction_id:p.transaction_id||''});}
  if(f){if(ev==='purchase'){w.fbq('track','Purchase',{value:val,currency:cur},{eventID:p.transaction_id||''});}else{w.fbq('track','StartTrial',{value:0,currency:cur,predicted_ltv:0},{eventID:p.transaction_id||''});}}
 }else{var o={event:ev};for(var k in p){o[k]=p[k];}w.dataLayer.push(o);if(g){w.gtag('event',ev,p);}if(f){w.fbq('track','Contact',{content_name:ev});}}}
w.akTrack=function(ev,p){if(loaded){send(ev,p);}else if(getC()!=='denied'){pend.push([ev,p]);}};
function hide(){var b=d.getElementById('akCookie');if(b){b.style.display='none';}}
function banner(){var b=d.getElementById('akCookie');if(!b){b=d.createElement('div');b.id='akCookie';b.setAttribute('role','dialog');b.setAttribute('aria-label','Cookie consent');
 b.style.cssText='position:fixed;left:12px;right:12px;bottom:12px;max-width:560px;margin:0 auto;z-index:2147483000;background:#0f172a;color:#fff;border-radius:14px;padding:14px 16px;font:14px/1.45 system-ui,-apple-system,Segoe UI,sans-serif;box-shadow:0 12px 32px rgba(0,0,0,.35)';
 var t=d.createElement('div');t.textContent=C.text+' ';var a=d.createElement('a');a.href=C.privacy;a.textContent='Privacy policy';a.style.color='#fff';a.style.textDecoration='underline';t.appendChild(a);b.appendChild(t);
 var r=d.createElement('div');r.style.cssText='display:flex;gap:8px;margin-top:10px;flex-wrap:wrap';
 function btn(txt,id,solid){var x=d.createElement('button');x.type='button';x.id=id;x.textContent=txt;x.style.cssText='flex:1;min-width:120px;border-radius:10px;padding:9px 14px;font-weight:600;cursor:pointer;font-size:14px;border:1px solid '+(solid?C.color:'rgba(255,255,255,.55)')+';background:'+(solid?C.color:'transparent')+';color:#fff';r.appendChild(x);return x;}
 btn('Accept','akCookieYes',true).onclick=function(){setC('granted');hide();load();};
 btn('Reject','akCookieNo',false).onclick=function(){var was=getC();setC('denied');pend=[];hide();if(was==='granted'||loaded){location.reload();}};
 b.appendChild(r);(d.body||d.documentElement).appendChild(b);}b.style.display='block';}
w.akConsentOpen=banner;
d.addEventListener('click',function(e){var t=e.target;if(!t||!t.closest)return;
 if(t.closest('[data-ak-consent]')){e.preventDefault();banner();return;}
 var a=t.closest('a[href]');if(!a)return;var h=a.getAttribute('href')||'';
 var ev=/^(https?:\/\/(wa\.me|api\.whatsapp\.com|web\.whatsapp\.com)\/|whatsapp:)/i.test(h)?'whatsapp_click':(/^tel:/i.test(h)?'call_click':'');
 if(!ev||!loaded)return;var z=a.getAttribute('data-track')||((a.closest('[data-track-zone]')||{getAttribute:function(){return '';}}).getAttribute('data-track-zone'))||'page';
 send(ev,{link_location:z,page_path:location.pathname});},true);
var cur=getC();if(cur==='granted'){load();}else if(cur===''){if(d.readyState==='loading'){d.addEventListener('DOMContentLoaded',banner);}else{banner();}}
})(window,document);
JS;
}

/** Kept for older templates: the GTM <noscript> iframe would load without consent, so it is no longer printed. */
function trackBodyTag(): string { return ''; }

/** Footer link that reopens the cookie banner ('' when no tag is configured). */
function trackConsentLink(string $class = ''): string {
    if (!trackEnabled()) return '';
    return '<a href="#" data-ak-consent' . ($class !== '' ? ' class="' . htmlspecialchars($class, ENT_QUOTES) . '"' : '') . '>Cookie settings</a>';
}

/**
 * Queue a conversion once (unique per event + transaction id). Never throws.
 * $firedNow = true when the caller fires it in the browser right away.
 */
function trackQueue(int $tenantId, string $event, string $txnId, float $value = 0.0, array $params = [], bool $firedNow = false): bool {
    if (!in_array($event, ['trial_start', 'purchase'], true) || $txnId === '') return false;
    try {
        $n = db_query('INSERT IGNORE INTO ' . tbl('conversions') . ' (tenant_id, event, txn_id, value, currency, params, created_at, fired_at)
                       VALUES (:t, :e, :x, :v, :c, :p, :n, :f)', [
            ':t' => $tenantId, ':e' => $event, ':x' => mb_substr($txnId, 0, 80), ':v' => round($value, 2), ':c' => 'INR',
            ':p' => json_encode($params, JSON_UNESCAPED_UNICODE), ':n' => date('Y-m-d H:i:s'), ':f' => $firedNow ? date('Y-m-d H:i:s') : null,
        ])->rowCount();
        return $n > 0;
    } catch (Throwable $e) { error_log('trackQueue: ' . $e->getMessage()); return false; }
}

/**
 * A paid plan invoice → `purchase` (paid, total > 0 only).
 * With the GA4 API secret set, the server claims it (so the browser never sends it) and
 * sends it to GA4 right after the response; otherwise it waits for the owner's browser.
 */
function trackInvoicePaid(int $invoiceId): void {
    try {
        $inv = db_one('SELECT i.id, i.tenant_id, i.invoice_no, i.amount, i.tax, i.total, i.status, i.plan_id, p.name plan_name, p.validity_days FROM ' . tbl('invoices') . ' i
                       LEFT JOIN ' . tbl('plans') . ' p ON p.id = i.plan_id WHERE i.id = :i', [':i' => $invoiceId]);
        if (!$inv || $inv['status'] !== 'paid' || (float)$inv['total'] <= 0) return;
        // Revenue = amount before GST (what GA4 / Ads expect); GST goes in `tax`.
        $net = (float)$inv['amount'] > 0 ? (float)$inv['amount'] : (float)$inv['total'] - (float)$inv['tax'];
        trackQueue((int)$inv['tenant_id'], 'purchase', (string)$inv['invoice_no'], round($net, 2),
            ['plan' => (string)$inv['plan_name'], 'plan_id' => (int)$inv['plan_id'], 'days' => (int)$inv['validity_days'], 'tax' => round((float)$inv['tax'], 2)]);
        if (!trackCfg()['mp']) return;   // no API secret → browser fallback (v1.22)
        $row = db_one('SELECT id FROM ' . tbl('conversions') . " WHERE event = 'purchase' AND txn_id = :x", [':x' => mb_substr((string)$inv['invoice_no'], 0, 80)]);
        if (!$row) return;
        // Claim for the server: only if no browser has sent it yet. fired_at set ⇒ the browser will never send it.
        $claimed = db_query('UPDATE ' . tbl('conversions') . " SET fired_at = :f, channel = 'server', server_status = 'pending'
                             WHERE id = :i AND fired_at IS NULL", [':f' => date('Y-m-d H:i:s'), ':i' => $row['id']])->rowCount();
        if ($claimed) { trackAfterResponse(fn() => trackMpSend((int)$row['id'])); }
    } catch (Throwable $e) { error_log('trackInvoicePaid: ' . $e->getMessage()); }
}

/** Run a job after the response has gone to the user (webhook / admin stay fast). Never throws. */
function trackAfterResponse(callable $fn): void {
    static $jobs = [], $registered = false;
    $jobs[] = $fn;
    if ($registered) return;
    $registered = true;
    register_shutdown_function(function () use (&$jobs) {
        try {
            if (function_exists('fastcgi_finish_request') && PHP_SAPI !== 'cli') {
                if (session_status() === PHP_SESSION_ACTIVE) { @session_write_close(); }
                @fastcgi_finish_request();
            }
        } catch (Throwable $e) { /* ignore */ }
        foreach ($jobs as $job) { try { $job(); } catch (Throwable $e) { error_log('track job: ' . $e->getMessage()); } }
    });
}

/** GA4 Measurement Protocol body for one queued purchase (null = must not be sent). */
function trackMpPayload(array $conv): ?array {
    $t = db_one('SELECT ga_client_id, analytics_consent FROM ' . tbl('tenants') . ' WHERE id = :i', [':i' => $conv['tenant_id']]) ?: [];
    $consent = (string)($t['analytics_consent'] ?? '');
    if ($consent === 'denied') return null;
    if ($consent !== 'granted' && !trackCfg()['mp_anon']) return null;
    $cid = ($consent === 'granted' && preg_match('/^\d{5,12}\.\d{9,11}$/', (string)($t['ga_client_id'] ?? ''))) ? (string)$t['ga_client_id'] : '';
    $anon = $cid === '';
    if ($anon) { $cid = random_int(100000000, 2147483647) . '.' . time(); }   // one-off id: not linked to any person
    $p = json_decode((string)$conv['params'], true) ?: [];
    $val = (float)$conv['value'];
    $ts = strtotime((string)$conv['created_at']) ?: time();
    if ($ts < time() - 70 * 3600) { $ts = time(); }   // GA4 accepts events up to 72 h old
    return [
        'client_id' => $cid,
        'timestamp_micros' => $ts * 1000000,
        'non_personalized_ads' => true,
        'consent' => ['ad_user_data' => $anon ? 'DENIED' : 'GRANTED', 'ad_personalization' => 'DENIED'],
        'events' => [[
            'name' => 'purchase',
            'params' => [
                'transaction_id' => (string)$conv['txn_id'], 'value' => $val, 'tax' => (float)($p['tax'] ?? 0), 'currency' => (string)$conv['currency'],
                'items' => [['item_id' => !empty($p['plan_id']) ? 'plan-' . (int)$p['plan_id'] : 'plan', 'item_name' => (string)($p['plan'] ?? 'Plan'), 'price' => $val, 'quantity' => 1]],
                'engagement_time_msec' => 1,
                'source_of_event' => 'server',
            ],
        ]],
    ];
}

/** POST JSON to the Measurement Protocol. Returns [http_code, body, error]. */
function trackMpPost(array $payload, bool $debug = false): array {
    $c = trackCfg();
    $url = ($debug ? str_replace('/mp/collect', '/debug/mp/collect', AK_GA4_MP_URL) : AK_GA4_MP_URL)
         . '?measurement_id=' . rawurlencode($c['ga4']) . '&api_secret=' . rawurlencode((string)getSetting('ga4_api_secret', ''));
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 8]);
    $body = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);
    return [$code, $body, $err];
}

/** Send one claimed purchase to GA4 (once). Returns 'sent' | 'failed' | 'skipped' | 'busy'. */
function trackMpSend(int $convId): string {
    try {
        if (!trackCfg()['mp']) return 'skipped';
        // Atomic claim so two workers (response hook + cron) can never both send it.
        $n = db_query('UPDATE ' . tbl('conversions') . " SET server_status = 'sending', server_attempts = server_attempts + 1
                       WHERE id = :i AND channel = 'server' AND (server_status IN ('pending','failed')
                             OR (server_status = 'sending' AND created_at < :old))", [':i' => $convId, ':old' => date('Y-m-d H:i:s', time() - 900)])->rowCount();
        if (!$n) return 'busy';
        $conv = db_one('SELECT * FROM ' . tbl('conversions') . ' WHERE id = :i', [':i' => $convId]);
        $payload = $conv ? trackMpPayload($conv) : null;
        if (!$payload) {
            db_update('conversions', ['server_status' => 'skipped', 'server_error' => 'No analytics consent for this account'], ['id' => $convId]);
            return 'skipped';
        }
        [$code, , $err] = trackMpPost($payload);
        if ($code >= 200 && $code < 300) {
            db_update('conversions', ['server_status' => 'sent', 'server_sent_at' => date('Y-m-d H:i:s'), 'server_error' => null], ['id' => $convId]);
            return 'sent';
        }
        db_update('conversions', ['server_status' => 'failed', 'server_error' => mb_substr('HTTP ' . $code . ($err ? ' ' . $err : ''), 0, 255)], ['id' => $convId]);
        return 'failed';
    } catch (Throwable $e) {
        error_log('trackMpSend: ' . $e->getMessage());
        try { db_update('conversions', ['server_status' => 'failed', 'server_error' => mb_substr($e->getMessage(), 0, 255)], ['id' => $convId]); } catch (Throwable $e2) { }
        return 'failed';
    }
}

/** Cron: retry server purchases that failed or never left (up to 5 tries, within GA4's 72 h window). */
function cron_job_ga4_purchase_retry(): array {
    if (!trackCfg()['mp']) return ['ok' => true, 'message' => 'GA4 API secret not set — nothing to do.'];
    $rows = db_all('SELECT id FROM ' . tbl('conversions') . " WHERE channel = 'server' AND server_attempts < 5 AND created_at >= :d
                    AND (server_status IN ('pending','failed') OR (server_status = 'sending' AND created_at < :old)) ORDER BY id LIMIT 50",
        [':d' => date('Y-m-d H:i:s', time() - 70 * 3600), ':old' => date('Y-m-d H:i:s', time() - 900)]);
    $out = ['sent' => 0, 'failed' => 0, 'skipped' => 0, 'busy' => 0];
    foreach ($rows as $r) { $out[trackMpSend((int)$r['id'])]++; }
    return ['ok' => $out['failed'] === 0, 'message' => "sent {$out['sent']}, failed {$out['failed']}, skipped {$out['skipped']}"];
}

/**
 * Owner panel: fire this tenant's queued browser conversions once, in the owner's own
 * browser (skipped while an admin is impersonating the restaurant). Purchases the server
 * already claimed have fired_at set and are never sent from here.
 */
function trackPendingHtml(int $tenantId): string {
    if (!$tenantId || !empty($_SESSION['impersonated_by']) || !trackEnabled()) return '';
    try {
        $rows = db_all('SELECT id, event, txn_id, value, currency, params FROM ' . tbl('conversions') . ' WHERE tenant_id = :t AND fired_at IS NULL AND created_at >= :d ORDER BY id LIMIT 5',
            [':t' => $tenantId, ':d' => date('Y-m-d H:i:s', time() - 30 * 86400)]);
    } catch (Throwable $e) { return ''; }
    if (!$rows) return '';
    $calls = ''; $ids = [];
    foreach ($rows as $r) {
        $p = json_decode((string)$r['params'], true) ?: [];
        $calls .= 'akTrack(' . json_encode($r['event']) . ',' . json_encode(['value' => (float)$r['value'], 'currency' => $r['currency'], 'transaction_id' => $r['txn_id'],
            'plan' => $p['plan'] ?? '', 'plan_id' => $p['plan_id'] ?? 0, 'tax' => $p['tax'] ?? 0], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) . ');';
        $ids[] = (int)$r['id'];
    }
    // Only confirmed once the owner accepted cookies and the tags had time to send.
    // A repeat is harmless: GA4, Ads and Meta de-duplicate on the transaction / event ID.
    $ack = 'try{var fd=new FormData();fd.append("ids",' . json_encode(implode(',', $ids)) . ');fd.append("csrf_token",' . json_encode(csrfToken(), JSON_HEX_TAG) . ');'
         . 'navigator.sendBeacon?navigator.sendBeacon(' . json_encode(BASE_URL . '/api/track.php') . ',fd):fetch(' . json_encode(BASE_URL . '/api/track.php') . ',{method:"POST",body:fd,credentials:"same-origin"});}catch(e){}';
    // Panel pages are private: load the tags without counting a page view.
    return trackHeadTags(false) . '<script>(function(){try{' . $calls . '}catch(e){}'
         . 'var t=setInterval(function(){if(/(?:^|; )ak_consent=granted/.test(document.cookie)){clearInterval(t);setTimeout(function(){' . $ack . '},2500);}},1000);})();</script>' . "\n";
}

// =============================================================================
// Campaign attribution (v1.22.1): utm_source / utm_medium / utm_campaign / gclid / fbclid
// Kept in a first-party cookie (ak_attr, 90 days, last campaign click wins), saved on the
// restaurant at sign-up and on each plan invoice. Never sent to any third party.
// =============================================================================

function attrKeys(): array { return ['utm_source' => 100, 'utm_medium' => 100, 'utm_campaign' => 150, 'gclid' => 255, 'fbclid' => 255]; }

function attrClean($v, int $max): ?string {
    $v = trim(preg_replace('/[\x00-\x1F\x7F<>"\'`\\\\]/u', '', (string)$v));
    return $v === '' ? null : mb_substr($v, 0, $max);
}

/** Marketing pages: remember campaign parameters from the URL. Call before any output. */
function attrCapture(): void {
    $got = [];
    foreach (attrKeys() as $k => $max) { if (isset($_GET[$k]) && ($v = attrClean($_GET[$k], $max)) !== null) { $got[$k] = $v; } }
    if (!$got || headers_sent()) return;
    $val = rtrim(strtr(base64_encode(json_encode($got, JSON_UNESCAPED_UNICODE)), '+/', '-_'), '=');
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    setcookie('ak_attr', $val, ['expires' => time() + 90 * 86400, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
    $_COOKIE['ak_attr'] = $val;
}

/** Campaign values from this browser's cookie (all keys, null when unknown). */
function attrFromCookie(): array {
    $out = array_fill_keys(array_keys(attrKeys()), null);
    $raw = (string)($_COOKIE['ak_attr'] ?? '');
    if ($raw === '' || strlen($raw) > 2000) return $out;
    $d = json_decode((string)base64_decode(strtr($raw, '-_', '+/')), true);
    if (!is_array($d)) return $out;
    foreach (attrKeys() as $k => $max) { $out[$k] = isset($d[$k]) ? attrClean($d[$k], $max) : null; }
    return $out;
}

/** GA client id from the _ga cookie ("GA1.1.123.456" → "123.456"), only with analytics consent. */
function attrGaClientId(): ?string {
    if (trackConsent() !== 'granted') return null;
    return preg_match('/^GA\d\.\d\.(\d{5,12}\.\d{9,11})$/', (string)($_COOKIE['_ga'] ?? ''), $m) ? $m[1] : null;
}

/** Sign-up: store campaign, consent and GA client id on the new restaurant. Never throws. */
function attrSaveTenant(int $tenantId): void {
    try {
        $row = attrFromCookie();
        $row['analytics_consent'] = trackConsent() ?: null;
        $row['ga_client_id'] = attrGaClientId();
        db_update('tenants', $row, ['id' => $tenantId]);
    } catch (Throwable $e) { error_log('attrSaveTenant: ' . $e->getMessage()); }
}

/**
 * New plan invoice: the owner's own browser campaign (when the owner is paying in this
 * request), else the restaurant's sign-up campaign. Admin / webhook requests never use
 * the admin's cookie. Never throws.
 */
function attrSaveInvoice(int $invoiceId, int $tenantId): void {
    try {
        $row = array_fill_keys(array_keys(attrKeys()), null);
        $own = !empty($_SESSION['tenant_id']) && (int)$_SESSION['tenant_id'] === $tenantId && empty($_SESSION['impersonated_by']);
        if ($own) { $row = attrFromCookie(); }
        if (!array_filter($row)) {
            $t = db_one('SELECT utm_source, utm_medium, utm_campaign, gclid, fbclid FROM ' . tbl('tenants') . ' WHERE id = :i', [':i' => $tenantId]);
            if ($t) { $row = $t; }
        }
        if (array_filter($row)) { db_update('invoices', $row, ['id' => $invoiceId]); }
    } catch (Throwable $e) { error_log('attrSaveInvoice: ' . $e->getMessage()); }
}

/** Short label for admin lists, e.g. "google / cpc · diwali" + Ads / Meta click badges. HTML. */
function attrBadge(array $r): string {
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $parts = array_filter([trim(($r['utm_source'] ?? '') . ((($r['utm_medium'] ?? '') !== '') ? ' / ' . $r['utm_medium'] : '')), $r['utm_campaign'] ?? '']);
    $h = $parts ? '<span class="text-muted">' . $e(implode(' · ', $parts)) . '</span>' : '';
    if (!empty($r['gclid']))  { $h .= ' <span class="badge bg-primary-subtle text-primary-emphasis" title="gclid: ' . $e($r['gclid']) . '">Google Ads click</span>'; }
    if (!empty($r['fbclid'])) { $h .= ' <span class="badge bg-info-subtle text-info-emphasis" title="fbclid: ' . $e($r['fbclid']) . '">Meta click</span>'; }
    return $h !== '' ? $h : '<span class="text-muted">—</span>';
}
