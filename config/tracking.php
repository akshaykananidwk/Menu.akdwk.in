<?php
/**
 * Conversion tracking (v1.22) — marketing site + owner panel.
 *
 * Key events
 *   trial_start  a restaurant creates a free-trial account          (value 0, INR)
 *   purchase     a plan invoice is PAID (online, webhook or admin)   (value = plan amount before GST, INR; GST as `tax`)
 *
 * Every event goes to whatever is configured in Admin → SEO → Analytics:
 *   - GA4 (gtag event; `purchase` uses the GA4 ecommerce shape + transaction_id)
 *   - Google Tag Manager (dataLayer.push({event: …}) for your own tags)
 *   - Google Ads conversion (send_to AW-…/label) for each event
 *   - Meta Pixel (StartTrial / Purchase)
 *
 * Events are queued in `conversions` on the server (unique per event + transaction),
 * then fired once in the owner's browser: the signup "done" screen for trial_start,
 * and the next owner-panel page load for purchase (so webhook and admin-approved
 * payments are counted too). No personal data (name, mobile, e-mail) is ever sent.
 */

/** Configured IDs (empty string = off). */
function trackCfg(): array {
    $g = fn($k) => trim((string)getSetting($k, ''));
    return [
        'ga4'        => preg_match('/^G-[A-Z0-9]{4,20}$/i', $g('ga4_id')) ? strtoupper($g('ga4_id')) : '',
        'gtm'        => preg_match('/^GTM-[A-Z0-9]{4,12}$/i', $g('gtm_id')) ? strtoupper($g('gtm_id')) : '',
        'ads'        => preg_match('/^AW-\d{6,14}$/i', $g('gads_id')) ? strtoupper($g('gads_id')) : '',
        'ads_trial'  => preg_replace('/[^A-Za-z0-9_\-]/', '', $g('gads_trial_label')),
        'ads_buy'    => preg_replace('/[^A-Za-z0-9_\-]/', '', $g('gads_purchase_label')),
        'meta'       => preg_match('/^\d{8,20}$/', $g('meta_pixel_id')) ? $g('meta_pixel_id') : '',
    ];
}

function trackEnabled(): bool {
    $c = trackCfg();
    return $c['ga4'] !== '' || $c['gtm'] !== '' || $c['ads'] !== '' || $c['meta'] !== '';
}

/**
 * <head> tags: GA4, GTM, Google Ads and Meta Pixel base code + the akTrack() helper.
 * Safe to call more than once per page (prints only the first time).
 */
function trackHeadTags(bool $pageView = true): string {
    static $done = false;
    if ($done) return '';
    $done = true;
    if (!trackEnabled()) return '';   // nothing configured → page stays exactly as before
    $c = trackCfg();
    $j = fn($v) => json_encode($v, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES);
    $h = '';
    $gtagId = $c['ga4'] ?: $c['ads'];
    if ($gtagId !== '') {
        $h .= '<script async src="https://www.googletagmanager.com/gtag/js?id=' . htmlspecialchars($gtagId, ENT_QUOTES) . '"></script>' . "\n";
        $h .= "<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());";
        if ($c['ga4'] !== '') { $h .= 'gtag(\'config\',' . $j($c['ga4']) . ($pageView ? '' : ',{send_page_view:false}') . ');'; }
        if ($c['ads'] !== '') { $h .= 'gtag(\'config\',' . $j($c['ads']) . ');'; }
        $h .= "</script>\n";
    }
    if ($c['gtm'] !== '') {
        $h .= "<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer'," . $j($c['gtm']) . ");</script>\n";
    }
    if ($c['meta'] !== '') {
        $h .= "<script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');fbq('init'," . $j($c['meta']) . ');' . ($pageView ? "fbq('track','PageView');" : '') . "</script>\n";
    }
    // One helper for every page: akTrack('trial_start'|'purchase', {value, currency, transaction_id, plan}).
    $h .= '<script>window.AK_TRACK=' . $j(['ads' => $c['ads'], 'ads_trial' => $c['ads_trial'], 'ads_buy' => $c['ads_buy']]) . ';'
        . 'window.akTrack=function(ev,p){p=p||{};var cur=p.currency||"INR",val=+p.value||0,T=window.AK_TRACK||{};'
        . 'window.dataLayer=window.dataLayer||[];'
        . 'if(ev==="purchase"){window.dataLayer.push({ecommerce:null});window.dataLayer.push({event:"purchase",ecommerce:{transaction_id:p.transaction_id,value:val,tax:+p.tax||0,currency:cur,items:[{item_id:p.plan_id?("plan-"+p.plan_id):"plan",item_name:p.plan||"Plan",price:val,quantity:1}]}});}'
        . 'else{window.dataLayer.push({event:ev,value:val,currency:cur,method:p.method||"website"});}'
        . 'if(typeof gtag==="function"){'
        .   'if(ev==="purchase"){gtag("event","purchase",{transaction_id:p.transaction_id,value:val,tax:+p.tax||0,currency:cur,items:[{item_id:p.plan_id?("plan-"+p.plan_id):"plan",item_name:p.plan||"Plan",price:val,quantity:1}]});}'
        .   'else{gtag("event",ev,{value:val,currency:cur,method:p.method||"website"});if(ev==="trial_start"){gtag("event","sign_up",{method:"free_trial"});}}'
        .   'var lbl=ev==="purchase"?T.ads_buy:(ev==="trial_start"?T.ads_trial:"");'
        .   'if(T.ads&&lbl){gtag("event","conversion",{send_to:T.ads+"/"+lbl,value:val,currency:cur,transaction_id:p.transaction_id||""});}'
        . '}'
        . 'if(typeof fbq==="function"){if(ev==="purchase"){fbq("track","Purchase",{value:val,currency:cur},{eventID:p.transaction_id||""});}else if(ev==="trial_start"){fbq("track","StartTrial",{value:0,currency:cur,predicted_ltv:0},{eventID:p.transaction_id||""});}}'
        . '};</script>' . "\n";
    return $h;
}

/** GTM <noscript> iframe (right after <body>). */
function trackBodyTag(): string {
    $c = trackCfg();
    if ($c['gtm'] === '') return '';
    return '<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=' . htmlspecialchars($c['gtm'], ENT_QUOTES) . '" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>' . "\n";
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

/** A paid plan invoice → `purchase` (paid, total > 0 only). */
function trackInvoicePaid(int $invoiceId): void {
    try {
        $inv = db_one('SELECT i.id, i.tenant_id, i.invoice_no, i.amount, i.tax, i.total, i.status, i.plan_id, p.name plan_name, p.validity_days FROM ' . tbl('invoices') . ' i
                       LEFT JOIN ' . tbl('plans') . ' p ON p.id = i.plan_id WHERE i.id = :i', [':i' => $invoiceId]);
        if (!$inv || $inv['status'] !== 'paid' || (float)$inv['total'] <= 0) return;
        // Revenue = amount before GST (what GA4 / Ads expect); GST goes in `tax`.
        $net = (float)$inv['amount'] > 0 ? (float)$inv['amount'] : (float)$inv['total'] - (float)$inv['tax'];
        trackQueue((int)$inv['tenant_id'], 'purchase', (string)$inv['invoice_no'], round($net, 2),
            ['plan' => (string)$inv['plan_name'], 'plan_id' => (int)$inv['plan_id'], 'days' => (int)$inv['validity_days'], 'tax' => round((float)$inv['tax'], 2)]);
    } catch (Throwable $e) { error_log('trackInvoicePaid: ' . $e->getMessage()); }
}

/**
 * Owner panel: fire this tenant's queued conversions once, in the owner's own
 * browser (skipped while an admin is impersonating the restaurant).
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
    // Marked as sent only when the browser confirms (a page fetched without running
    // scripts does not count). A repeat is harmless: GA4, Ads and Meta de-duplicate
    // on the transaction / event ID.
    $ack = 'try{var fd=new FormData();fd.append("ids",' . json_encode(implode(',', $ids)) . ');fd.append("csrf_token",' . json_encode(csrfToken(), JSON_HEX_TAG) . ');'
         . 'navigator.sendBeacon?navigator.sendBeacon(' . json_encode(BASE_URL . '/api/track.php') . ',fd):fetch(' . json_encode(BASE_URL . '/api/track.php') . ',{method:"POST",body:fd,credentials:"same-origin"});}catch(e){}';
    // Panel pages are private: load the tags without counting a page view.
    // Confirm after a short delay so the tag libraries have loaded and sent the hits.
    return trackHeadTags(false) . '<script>(function(){try{' . $calls . '}catch(e){}setTimeout(function(){' . $ack . '},2500);})();</script>' . "\n";
}
