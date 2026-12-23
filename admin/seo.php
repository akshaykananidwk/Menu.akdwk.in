<?php
/**
 * Admin › SEO Manager.
 * Tabs: Settings (GSC/Bing/GA4/GTM/IndexNow), City Pages (seed/add/toggle),
 * Keywords, Redirects, 404 Log. Self-POST handlers.
 */
$pageTitle = 'SEO Manager';
$activeNav = 'seo';
require __DIR__ . '/_header.php';
require_once CONFIG_PATH . '/seo.php'; // ensure SEO helpers exist even if a cached config.php didn't load them

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    if (!isSuperAdmin()) { http_response_code(403); die('Forbidden'); }
    $a = $_POST['do'] ?? '';
    try {
        if ($a === 'settings') {
            foreach (['google_site_verification','bing_site_verification','ga4_id','gtm_id','gads_id','gads_trial_label','gads_purchase_label','meta_pixel_id','seo_description','seo_keywords'] as $k) {
                if (array_key_exists($k, $_POST)) { setSetting($k, trim((string)$_POST[$k])); }
            }
            // v1.22.1 GA4 Measurement Protocol: the API secret is write-only (blank = keep the saved one).
            $sec = trim((string)($_POST['ga4_api_secret'] ?? ''));
            if (!empty($_POST['ga4_api_secret_clear'])) { setSetting('ga4_api_secret', ''); }
            elseif ($sec !== '') { setSetting('ga4_api_secret', mb_substr(preg_replace('/\s+/', '', $sec), 0, 120)); }
            if (isset($_POST['ga4_mp_no_consent'])) { setSetting('ga4_mp_no_consent', $_POST['ga4_mp_no_consent'] === 'anon' ? 'anon' : 'skip'); }
            // v1.22.2 Meta Conversions API: access token is write-only too (blank = keep).
            $tok = trim((string)($_POST['meta_capi_token'] ?? ''));
            if (!empty($_POST['meta_capi_token_clear'])) { setSetting('meta_capi_token', ''); }
            elseif ($tok !== '') { setSetting('meta_capi_token', mb_substr(preg_replace('/\s+/', '', $tok), 0, 600)); }
            if (isset($_POST['meta_graph_version'])) { $gv = trim((string)$_POST['meta_graph_version']); setSetting('meta_graph_version', preg_match('/^v\d{2}\.\d$/', $gv) ? $gv : 'v26.0'); }
            // v1.23 Google Search Console: property + service-account JSON key (write-only).
            if (isset($_POST['gsc_property'])) { setSetting('gsc_property', mb_substr(trim((string)$_POST['gsc_property']), 0, 200)); }
            $saj = trim((string)($_POST['gsc_sa_json'] ?? ''));
            if (!empty($_POST['gsc_sa_json_clear'])) { setSetting('gsc_sa_json', ''); }
            elseif ($saj !== '') {
                $jj = json_decode($saj, true);
                if (is_array($jj) && !empty($jj['client_email']) && !empty($jj['private_key'])) { setSetting('gsc_sa_json', json_encode(['client_email' => $jj['client_email'], 'private_key' => $jj['private_key']])); }
                else { $_SESSION['mp_test'] = 'Search Console: that is not a service-account JSON key (needs client_email and private_key). Nothing saved.'; }
            }
            if (isset($_POST['meta_test_event_code'])) { setSetting('meta_test_event_code', mb_substr(preg_replace('/[^A-Za-z0-9]/', '', (string)$_POST['meta_test_event_code']), 0, 40)); }
        } elseif ($a === 'gsc_test') {
            // fresh numbers, not the 6-hour cache
            try { db_query('DELETE FROM ' . tbl('gsc_cache') . " WHERE cache_key LIKE 'q\\_%'"); } catch (Throwable $e) { }
            $r = gscQuery(date('Y-m-d', strtotime('-30 days')), date('Y-m-d', strtotime('-2 days')), 'query', 5);
            $_SESSION['mp_test'] = $r['error'] ?: ('Search Console connected: ' . count($r['rows']) . ' search word(s) found for the last 30 days. See Admin → Full Report.');
        } elseif ($a === 'capi_test') {
            // Sends ONE sample Purchase marked with a Test Event Code: it shows in Events Manager → Test events only.
            $code = preg_replace('/[^A-Za-z0-9]/', '', (string)($_POST['test_code'] ?? '')) ?: trim((string)getSetting('meta_test_event_code', ''));
            if (!trackCfg()['capi']) { $_SESSION['mp_test'] = 'Set the Meta Pixel ID and Conversions API access token first.'; }
            elseif ($code === '') { $_SESSION['mp_test'] = 'Enter the Test Event Code from Meta Events Manager → Test events, so the sample is not counted as a real purchase.'; }
            else {
                [$hc, $body, $err] = trackCapiPost(['data' => [[
                    'event_name' => 'Purchase', 'event_time' => time(), 'event_id' => 'TEST-' . date('His'), 'action_source' => 'other',
                    'user_data' => ['external_id' => [hash('sha256', 'test')]],
                    'custom_data' => ['currency' => 'INR', 'value' => 999.0, 'order_id' => 'TEST-' . date('His')]]]], $code);
                $j = json_decode($body, true) ?: [];
                $_SESSION['mp_test'] = $hc === 200
                    ? 'Meta Conversions API: accepted (events_received ' . (int)($j['events_received'] ?? 0) . '). Check Events Manager → Test events.'
                    : 'Meta Conversions API: HTTP ' . $hc . (!empty($j['error']['message']) ? ' — ' . $j['error']['message'] : '') . ($err ? ' (' . $err . ')' : '');
            }
        } elseif ($a === 'capi_resend') {
            $id = (int)($_POST['id'] ?? 0);
            db_query('UPDATE ' . tbl('conversions') . " SET meta_status = 'pending', meta_attempts = 0 WHERE id = :i AND meta_status = 'failed'", [':i' => $id]);
            $_SESSION['mp_test'] = 'Meta purchase #' . $id . ': ' . trackCapiSend($id);
        } elseif ($a === 'mp_test') {
            // Validation server only: checks the payload, is NOT recorded in GA4 reports.
            $c = trackCfg();
            if (!$c['mp']) { $_SESSION['mp_test'] = 'Set the GA4 Measurement ID and API secret first.'; }
            else {
                [$code, $body, $err] = trackMpPost(['client_id' => '123456789.1700000000', 'non_personalized_ads' => true,
                    'events' => [['name' => 'purchase', 'params' => ['transaction_id' => 'TEST-' . date('His'), 'value' => 999.0, 'tax' => 179.82, 'currency' => 'INR',
                        'items' => [['item_id' => 'plan-test', 'item_name' => 'Test plan', 'price' => 999.0, 'quantity' => 1]], 'engagement_time_msec' => 1]]]], true);
                $msgs = json_decode($body, true)['validationMessages'] ?? null;
                $_SESSION['mp_test'] = $code === 200 && $msgs === []
                    ? 'GA4 validation server: payload OK (HTTP 200, no validation messages). Note: Google does not check the API secret here — confirm real purchases in GA4 → Reports → Realtime / Monetisation.'
                    : 'GA4 validation server: HTTP ' . $code . ($err ? ' (' . $err . ')' : '') . ($msgs ? ' — ' . json_encode($msgs) : '');
            }
        } elseif ($a === 'mp_resend') {
            $id = (int)($_POST['id'] ?? 0);
            db_query('UPDATE ' . tbl('conversions') . " SET server_status = 'pending', server_attempts = 0 WHERE id = :i AND channel = 'server' AND server_status = 'failed'", [':i' => $id]);
            $_SESSION['mp_test'] = 'Purchase #' . $id . ': ' . trackMpSend($id);
        } elseif ($a === 'seed_cities') {
            seedSeoCitiesIfEmpty();
        } elseif ($a === 'city_toggle') {
            db_query('UPDATE ' . tbl('seo_cities') . ' SET is_active = 1 - is_active WHERE id = :id', [':id' => (int)$_POST['id']]);
        } elseif ($a === 'city_add') {
            $name = trim((string)$_POST['city_name']);
            $slug = makeSlug($name);
            if ($name && $slug) {
                db_insert('seo_cities', [
                    'city_name' => $name, 'state' => trim((string)($_POST['state'] ?? '')), 'slug' => $slug,
                    'population_tier' => (int)($_POST['population_tier'] ?? 3),
                    'h1' => "Digital Menu & QR Code Ordering System in $name",
                    'is_active' => 1, 'priority' => (int)($_POST['priority'] ?? 40),
                ]);
            }
        } elseif ($a === 'city_import') {
            // CSV: city_name,state,tier per line
            $csv = trim((string)($_POST['csv'] ?? ''));
            foreach (preg_split('/\r\n|\n|\r/', $csv) as $line) {
                $cols = array_map('trim', explode(',', $line));
                if (($cols[0] ?? '') === '') continue;
                $slug = makeSlug($cols[0]);
                $exists = db_val('SELECT COUNT(*) FROM ' . tbl('seo_cities') . ' WHERE slug = :s', [':s' => $slug]);
                if ($exists) continue;
                db_insert('seo_cities', [
                    'city_name' => $cols[0], 'state' => $cols[1] ?? '', 'slug' => $slug,
                    'population_tier' => (int)($cols[2] ?? 3),
                    'h1' => "Digital Menu & QR Code Ordering System in {$cols[0]}",
                    'is_active' => 1, 'priority' => 40,
                ]);
            }
        } elseif ($a === 'kw_add') {
            $kw = trim((string)$_POST['keyword']);
            if ($kw) { db_insert('seo_keywords', ['keyword' => $kw, 'type' => trim((string)($_POST['type'] ?? 'primary')), 'target_url' => trim((string)($_POST['target_url'] ?? '')) ?: null]); }
        } elseif ($a === 'kw_delete') {
            db_query('DELETE FROM ' . tbl('seo_keywords') . ' WHERE id = :id', [':id' => (int)$_POST['id']]);
        } elseif ($a === 'redir_add') {
            $from = '/' . ltrim(trim((string)$_POST['from_url']), '/');
            $to   = trim((string)$_POST['to_url']);
            if ($from !== '/' && $to) {
                db_query('INSERT INTO ' . tbl('redirects') . ' (from_url,to_url,type) VALUES (:f,:t,:ty)
                          ON DUPLICATE KEY UPDATE to_url=:t2, type=:ty2',
                          [':f' => $from, ':t' => $to, ':ty' => $_POST['type'] ?? '301', ':t2' => $to, ':ty2' => $_POST['type'] ?? '301']);
            }
        } elseif ($a === 'redir_delete') {
            db_query('DELETE FROM ' . tbl('redirects') . ' WHERE id = :id', [':id' => (int)$_POST['id']]);
        } elseif ($a === 'clear_404') {
            db_query('DELETE FROM ' . tbl('error_404_log'));
        } elseif ($a === 'rebuild') {
            seoCacheClear();
            pingSearchEngines(absUrl(''));
        }
        logActivity('super_admin', $_SESSION['admin_id'] ?? null, 'SEO manager: ' . $a);
    } catch (Throwable $e) { error_log('seo admin: ' . $e->getMessage()); }
    redirect(BASE_URL . '/admin/seo.php?saved=1');
}

$v = fn($k, $d = '') => e(getSetting($k, $d));
$get = function (string $sql) { try { return db_all($sql); } catch (Throwable $e) { return []; } };
$cities   = $get('SELECT * FROM ' . tbl('seo_cities') . ' ORDER BY priority DESC, city_name LIMIT 400');
$keywords = $get('SELECT * FROM ' . tbl('seo_keywords') . ' ORDER BY id DESC');
$redirs   = $get('SELECT * FROM ' . tbl('redirects') . ' ORDER BY id DESC');
$notfound = $get('SELECT * FROM ' . tbl('error_404_log') . ' ORDER BY hits DESC, last_seen DESC LIMIT 100');
$cityCount = count($cities);
?>
<?php if (isset($_GET['saved'])): ?><div class="alert alert-success py-2 small">Saved.</div><?php endif; ?>
<?php if (!empty($_SESSION['mp_test'])): ?><div class="alert alert-info py-2 small"><?= e($_SESSION['mp_test']) ?></div><?php unset($_SESSION['mp_test']); endif; ?>

<ul class="nav nav-tabs mb-3">
  <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#t-set" type="button">Settings</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#t-city" type="button">City Pages <span class="badge bg-secondary"><?= $cityCount ?></span></button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#t-kw" type="button">Keywords</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#t-redir" type="button">Redirects</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#t-404" type="button">404 Log</button></li>
</ul>
<div class="tab-content">

  <!-- SETTINGS -->
  <div class="tab-pane fade show active" id="t-set">
    <form method="post" class="card"><div class="card-body">
      <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="do" value="settings">
      <div class="row g-3">
        <div class="col-md-6"><label class="form-label">Google Search Console verification</label>
          <input name="google_site_verification" class="form-control" value="<?= $v('google_site_verification') ?>" placeholder="content of google-site-verification meta"></div>
        <div class="col-md-6"><label class="form-label">Bing Webmaster verification</label>
          <input name="bing_site_verification" class="form-control" value="<?= $v('bing_site_verification') ?>" placeholder="msvalidate.01 content"></div>
        <div class="col-md-6"><label class="form-label">Google Analytics 4 ID</label>
          <input name="ga4_id" class="form-control" value="<?= $v('ga4_id') ?>" placeholder="G-XXXXXXXXXX"></div>
        <div class="col-md-6"><label class="form-label">Google Tag Manager ID</label>
          <input name="gtm_id" class="form-control" value="<?= $v('gtm_id') ?>" placeholder="GTM-XXXXXX"></div>
        <div class="col-12"><div class="border rounded-3 p-3 bg-light">
          <div class="fw-semibold mb-1"><i class="bi bi-bullseye"></i> Conversion tracking — key events</div>
          <div class="small text-muted mb-2"><b>trial_start</b> fires when a restaurant creates a free-trial account; <b>purchase</b> fires when a plan invoice is paid (online, webhook or approved here), with the plan amount before GST in INR (GST sent as tax) and the invoice number as transaction ID. In GA4 mark <code>trial_start</code> and <code>purchase</code> as key events (Admin → Events). With GTM, use the dataLayer events of the same names. Clicks on WhatsApp and call buttons send <code>whatsapp_click</code> / <code>call_click</code> (mark them as key events too if you want leads counted). All tags load only after the visitor clicks <b>Accept</b> in the cookie banner. Nothing is sent to GA4 / Google Ads with a name, mobile or e-mail; the Meta Conversions API gets the owner's mobile and e-mail only as SHA-256 hashes.</div>
          <div class="row g-2">
            <div class="col-md-3"><label class="form-label small mb-0">Google Ads ID</label><input name="gads_id" class="form-control form-control-sm" value="<?= $v('gads_id') ?>" placeholder="AW-123456789"></div>
            <div class="col-md-3"><label class="form-label small mb-0">Ads label · trial start</label><input name="gads_trial_label" class="form-control form-control-sm" value="<?= $v('gads_trial_label') ?>" placeholder="AbC-D_efG"></div>
            <div class="col-md-3"><label class="form-label small mb-0">Ads label · purchase <span class="badge bg-secondary">not used</span></label><input name="gads_purchase_label" class="form-control form-control-sm" value="<?= $v('gads_purchase_label') ?>" placeholder="not used" disabled>
              <div class="form-text">Purchases reach Google Ads only through the <b>imported GA4 purchase</b> (Google Ads → Goals → Conversions → Import → Google Analytics 4), so they are never counted twice.</div></div>
            <div class="col-md-3"><label class="form-label small mb-0">Meta Pixel ID</label><input name="meta_pixel_id" class="form-control form-control-sm" value="<?= $v('meta_pixel_id') ?>" placeholder="123456789012345"></div>
            <div class="col-md-6"><label class="form-label small mb-0">GA4 Measurement Protocol API secret <span class="text-muted">(server-side purchases)</span></label>
              <?php $hasSecret = trim((string)getSetting('ga4_api_secret', '')) !== ''; ?>
              <input type="password" name="ga4_api_secret" class="form-control form-control-sm" autocomplete="new-password" value="" placeholder="<?= $hasSecret ? 'Saved — leave blank to keep it' : 'GA4 → Admin → Data streams → Web → Measurement Protocol API secrets' ?>">
              <?php if ($hasSecret): ?><div class="form-check small mt-1"><input class="form-check-input" type="checkbox" name="ga4_api_secret_clear" value="1" id="mpClr"><label class="form-check-label" for="mpClr">Remove the saved secret (purchases go back to the owner's browser)</label></div><?php endif; ?>
              <div class="form-text">Kept on the server only; never shown again or sent to browsers. With it, every paid plan is sent to GA4 by the server right after payment — once per invoice — and not from the browser.</div></div>
            <div class="col-md-6"><label class="form-label small mb-0">Server purchase when the owner made no cookie choice</label>
              <select name="ga4_mp_no_consent" class="form-select form-select-sm">
                <option value="skip" <?= getSetting('ga4_mp_no_consent', 'skip') !== 'anon' ? 'selected' : '' ?>>Do not send (default)</option>
                <option value="anon" <?= getSetting('ga4_mp_no_consent', 'skip') === 'anon' ? 'selected' : '' ?>>Send to GA4 anonymously (random ID, ad consent denied)</option>
              </select>
              <div class="form-text">Accepted cookies (at sign-up or later in the panel) → sent with their GA visitor ID. Rejected → never sent. Meta is never sent without Accept.</div></div>
            <div class="col-md-6"><label class="form-label small mb-0">Meta Conversions API access token <span class="text-muted">(server-side purchases)</span></label>
              <?php $hasTok = trim((string)getSetting('meta_capi_token', '')) !== ''; ?>
              <input type="password" name="meta_capi_token" class="form-control form-control-sm" autocomplete="new-password" value="" placeholder="<?= $hasTok ? 'Saved — leave blank to keep it' : 'Events Manager → your Pixel → Settings → Conversions API → Generate access token' ?>">
              <?php if ($hasTok): ?><div class="form-check small mt-1"><input class="form-check-input" type="checkbox" name="meta_capi_token_clear" value="1" id="capiClr"><label class="form-check-label" for="capiClr">Remove the saved token (Meta purchases go back to the owner's browser Pixel)</label></div><?php endif; ?>
              <div class="form-text">Kept on the server only. With it, each paid plan is sent to Meta once (event ID = invoice number, value before GST in INR) — only if the owner accepted cookies; mobile and e-mail are SHA-256 hashed.</div></div>
            <div class="col-md-3"><label class="form-label small mb-0">Graph API version</label><input name="meta_graph_version" class="form-control form-control-sm" value="<?= e(getSetting('meta_graph_version', 'v26.0')) ?>" placeholder="v26.0"></div>
            <div class="col-md-3"><label class="form-label small mb-0">Test Event Code <span class="text-muted">(testing only)</span></label><input name="meta_test_event_code" class="form-control form-control-sm" value="<?= $v('meta_test_event_code') ?>" placeholder="TEST12345">
              <div class="form-text text-danger">Clear it after testing — while set, real purchases go to Test events only.</div></div>
          </div>
          <?php $convRows = []; try { $convRows = db_all('SELECT c.*, t.restaurant_name FROM ' . tbl('conversions') . ' c LEFT JOIN ' . tbl('tenants') . ' t ON t.id = c.tenant_id ORDER BY c.id DESC LIMIT 15'); } catch (Throwable $e) {} ?>
          <div class="mt-2"><button type="submit" form="mpTestForm" class="btn btn-outline-secondary btn-sm"><i class="bi bi-check2-circle"></i> Test GA4 server connection</button>
            <span class="small text-muted ms-1">Sends a sample purchase to Google's validation server (not counted in reports).</span>
            <div class="input-group input-group-sm mt-2" style="max-width:520px"><input name="test_code" form="capiTestForm" class="form-control" placeholder="Meta Test Event Code (Events Manager → Test events)" value="<?= $v('meta_test_event_code') ?>">
              <button type="submit" form="capiTestForm" class="btn btn-outline-secondary"><i class="bi bi-check2-circle"></i> Test Meta Conversions API</button></div></div>
          <?php if ($convRows): ?>
          <div class="table-responsive mt-3"><table class="table table-sm small mb-0 bg-white">
            <thead><tr><th>When</th><th>Event</th><th>Restaurant</th><th>Transaction</th><th class="text-end">Value</th><th>GA4</th><th>Meta</th></tr></thead>
            <tbody><?php foreach ($convRows as $cr): $st = (string)($cr['server_status'] ?? ''); ?><tr>
              <td><?= e(date('d-m-Y H:i', strtotime($cr['created_at']))) ?></td><td><code><?= e($cr['event']) ?></code></td><td><?= e((string)$cr['restaurant_name']) ?></td>
              <td><?= e($cr['txn_id']) ?></td><td class="text-end">₹<?= e(number_format((float)$cr['value'], 2)) ?></td>
              <td><?php if (($cr['channel'] ?? '') === 'server'): ?>
                  <?= ['sent' => '<span class="badge bg-success">server · sent</span>', 'pending' => '<span class="badge bg-secondary">server · queued</span>', 'sending' => '<span class="badge bg-secondary">server · sending</span>',
                       'failed' => '<span class="badge bg-danger">server · failed</span>', 'skipped' => '<span class="badge bg-light text-dark border">server · not sent (no consent)</span>'][$st] ?? e($st) ?>
                  <?php if ($st === 'sent' && $cr['server_sent_at']): ?><span class="text-muted"><?= e(date('d-m H:i', strtotime($cr['server_sent_at']))) ?></span><?php endif; ?>
                  <?php if ($st === 'failed'): ?><span class="text-muted" title="<?= e((string)$cr['server_error']) ?>"><?= (int)$cr['server_attempts'] ?> tries</span>
                    <button type="submit" form="mpResendForm" name="id" value="<?= (int)$cr['id'] ?>" class="btn btn-link btn-sm p-0 ms-1">retry</button><?php endif; ?>
                <?php else: ?>
                  <?= $cr['fired_at'] ? '<span class="badge bg-success">browser · ' . e(date('d-m H:i', strtotime($cr['fired_at']))) . '</span>' : '<span class="badge bg-warning text-dark">browser · waiting for owner login</span>' ?>
                <?php endif; ?></td>
              <td><?php $ms = (string)($cr['meta_status'] ?? ''); if ($cr['event'] !== 'purchase'): ?><span class="text-muted">browser</span>
                <?php elseif ($ms !== ''): ?>
                  <?= ['sent' => '<span class="badge bg-success">server · sent</span>', 'pending' => '<span class="badge bg-secondary">server · queued</span>', 'sending' => '<span class="badge bg-secondary">server · sending</span>',
                       'failed' => '<span class="badge bg-danger">server · failed</span>', 'skipped' => '<span class="badge bg-light text-dark border">not sent (no cookie consent)</span>'][$ms] ?? e($ms) ?>
                  <?php if ($ms === 'failed'): ?><span class="text-muted" title="<?= e((string)$cr['meta_error']) ?>"><?= (int)$cr['meta_attempts'] ?> tries</span>
                    <button type="submit" form="capiResendForm" name="id" value="<?= (int)$cr['id'] ?>" class="btn btn-link btn-sm p-0 ms-1">retry</button><?php endif; ?>
                <?php else: ?><span class="text-muted">browser Pixel</span><?php endif; ?></td>
            </tr><?php endforeach; ?></tbody></table></div>
          <?php endif; ?>
        </div></div>
        <div class="col-12" id="gsc"><div class="border rounded-3 p-3 bg-light">
          <div class="fw-semibold mb-1"><i class="bi bi-google"></i> Google Search Console — real search words in the Full Report</div>
          <div class="small text-muted mb-2">1) Google Cloud Console → create a project → enable <b>Google Search Console API</b> → IAM → Service accounts → create one → Keys → Add key → JSON. 2) Search Console → Settings → Users and permissions → Add user → paste the service account e-mail (permission: Restricted). 3) Paste the property and the JSON file below.</div>
          <div class="row g-2">
            <div class="col-md-5"><label class="form-label small mb-0">Property</label><input name="gsc_property" class="form-control form-control-sm" value="<?= $v('gsc_property') ?>" placeholder="sc-domain:menu.akdwk.in  or  https://menu.akdwk.in/"></div>
            <div class="col-md-7"><label class="form-label small mb-0">Service-account JSON key</label>
              <?php $hasGsc = trim((string)getSetting('gsc_sa_json', '')) !== ''; $gscMail = $hasGsc ? (string)(json_decode((string)getSetting('gsc_sa_json', ''), true)['client_email'] ?? '') : ''; ?>
              <textarea name="gsc_sa_json" class="form-control form-control-sm font-monospace" rows="2" autocomplete="off" placeholder="<?= $hasGsc ? 'Saved (' . e($gscMail) . ') — leave blank to keep it' : 'Paste the whole JSON file here' ?>"></textarea>
              <?php if ($hasGsc): ?><div class="form-check small mt-1"><input class="form-check-input" type="checkbox" name="gsc_sa_json_clear" value="1" id="gscClr"><label class="form-check-label" for="gscClr">Remove the saved key</label></div><?php endif; ?>
              <div class="form-text">Only the e-mail and private key are kept, on the server; never shown again. Read-only access.</div></div>
          </div>
          <button type="submit" form="gscTestForm" class="btn btn-outline-secondary btn-sm mt-2"><i class="bi bi-plug"></i> Test Search Console connection</button>
        </div></div>
        <div class="col-12"><label class="form-label">Default site meta description</label>
          <input name="seo_description" class="form-control" maxlength="160" value="<?= $v('seo_description') ?>"></div>
        <div class="col-12"><label class="form-label">Default keywords</label>
          <input name="seo_keywords" class="form-control" value="<?= $v('seo_keywords') ?>"></div>
      </div>
      <button class="btn btn-primary mt-3">Save Settings</button>
    </div></form>
    <form method="post" id="mpTestForm" class="d-none"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="do" value="mp_test"></form>
    <form method="post" id="mpResendForm" class="d-none"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="do" value="mp_resend"></form>
    <form method="post" id="gscTestForm" class="d-none"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="do" value="gsc_test"></form>
    <form method="post" id="capiTestForm" class="d-none"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="do" value="capi_test"></form>
    <form method="post" id="capiResendForm" class="d-none"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="do" value="capi_resend"></form>
    <div class="card mt-3"><div class="card-body d-flex flex-wrap gap-2 align-items-center">
      <div class="me-auto small text-muted">IndexNow key: <code><?= e(indexNowKey()) ?></code> · sitemap: <a href="<?= e(absUrl('sitemap.xml')) ?>" target="_blank">/sitemap.xml</a> · robots: <a href="<?= e(absUrl('robots.txt')) ?>" target="_blank">/robots.txt</a></div>
      <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="do" value="rebuild">
        <button class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-repeat"></i> Rebuild sitemaps &amp; ping Google</button></form>
    </div></div>
  </div>

  <!-- CITY PAGES -->
  <div class="tab-pane fade" id="t-city">
    <div class="d-flex flex-wrap gap-2 mb-3">
      <?php if ($cityCount === 0): ?>
      <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="do" value="seed_cities">
        <button class="btn btn-primary btn-sm"><i class="bi bi-magic"></i> Seed default cities</button></form>
      <?php endif; ?>
      <button class="btn btn-outline-secondary btn-sm" data-bs-toggle="collapse" data-bs-target="#addCity">+ Add city</button>
      <button class="btn btn-outline-secondary btn-sm" data-bs-toggle="collapse" data-bs-target="#importCity"><i class="bi bi-upload"></i> Bulk import (CSV)</button>
    </div>
    <div class="collapse mb-3" id="addCity"><form method="post" class="card card-body"><div class="row g-2 align-items-end">
      <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="do" value="city_add">
      <div class="col-md-4"><label class="form-label small">City name</label><input name="city_name" class="form-control form-control-sm" required></div>
      <div class="col-md-3"><label class="form-label small">State</label><input name="state" class="form-control form-control-sm"></div>
      <div class="col-md-2"><label class="form-label small">Tier</label><input name="population_tier" type="number" min="1" max="3" value="2" class="form-control form-control-sm"></div>
      <div class="col-md-3"><button class="btn btn-primary btn-sm w-100">Add city</button></div>
    </div></form></div>
    <div class="collapse mb-3" id="importCity"><form method="post" class="card card-body">
      <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="do" value="city_import">
      <label class="form-label small">One per line: <code>City,State,Tier</code></label>
      <textarea name="csv" class="form-control form-control-sm" rows="5" placeholder="Rajkot,Gujarat,2&#10;Surat,Gujarat,1"></textarea>
      <button class="btn btn-primary btn-sm mt-2">Import</button>
    </form></div>
    <div class="card"><div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0">
      <thead class="table-light"><tr><th>City</th><th>State</th><th>URL</th><th>Priority</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($cities as $c): ?>
        <tr>
          <td class="fw-semibold"><?= e($c['city_name']) ?></td>
          <td class="small"><?= e($c['state']) ?></td>
          <td class="small"><a href="<?= e(absUrl('digital-menu/' . $c['slug'])) ?>" target="_blank">/digital-menu/<?= e($c['slug']) ?></a></td>
          <td><?= (int)$c['priority'] ?></td>
          <td><?= $c['is_active'] ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Off</span>' ?></td>
          <td><form method="post" class="d-inline"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="do" value="city_toggle"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="btn btn-sm btn-outline-secondary"><?= $c['is_active'] ? 'Disable' : 'Enable' ?></button></form></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$cities): ?><tr><td colspan="6" class="text-center text-muted py-3">No cities yet — click “Seed default cities”.</td></tr><?php endif; ?>
      </tbody>
    </table></div></div>
  </div>

  <!-- KEYWORDS -->
  <div class="tab-pane fade" id="t-kw">
    <form method="post" class="card card-body mb-3"><div class="row g-2 align-items-end">
      <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="do" value="kw_add">
      <div class="col-md-5"><label class="form-label small">Keyword</label><input name="keyword" class="form-control form-control-sm" required></div>
      <div class="col-md-3"><label class="form-label small">Type</label>
        <select name="type" class="form-select form-select-sm"><option>primary</option><option>commercial</option><option>long-tail</option><option>local</option><option>gujarati</option></select></div>
      <div class="col-md-3"><label class="form-label small">Target URL</label><input name="target_url" class="form-control form-control-sm"></div>
      <div class="col-md-1"><button class="btn btn-primary btn-sm w-100">Add</button></div>
    </div></form>
    <div class="card"><div class="table-responsive"><table class="table table-sm table-hover mb-0">
      <thead class="table-light"><tr><th>Keyword</th><th>Type</th><th>Target</th><th></th></tr></thead><tbody>
      <?php foreach ($keywords as $k): ?>
        <tr><td><?= e($k['keyword']) ?></td><td><span class="badge bg-light text-dark border"><?= e($k['type']) ?></span></td>
          <td class="small"><?= e($k['target_url']) ?></td>
          <td><form method="post" class="d-inline"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="do" value="kw_delete"><input type="hidden" name="id" value="<?= (int)$k['id'] ?>"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form></td></tr>
      <?php endforeach; ?>
      <?php if (!$keywords): ?><tr><td colspan="4" class="text-center text-muted py-3">No keywords tracked yet.</td></tr><?php endif; ?>
      </tbody></table></div></div>
  </div>

  <!-- REDIRECTS -->
  <div class="tab-pane fade" id="t-redir">
    <form method="post" class="card card-body mb-3"><div class="row g-2 align-items-end">
      <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="do" value="redir_add">
      <div class="col-md-4"><label class="form-label small">From (path)</label><input name="from_url" class="form-control form-control-sm" placeholder="/old-page" required></div>
      <div class="col-md-4"><label class="form-label small">To (URL or path)</label><input name="to_url" class="form-control form-control-sm" placeholder="/new-page" required></div>
      <div class="col-md-2"><label class="form-label small">Type</label><select name="type" class="form-select form-select-sm"><option>301</option><option>302</option></select></div>
      <div class="col-md-2"><button class="btn btn-primary btn-sm w-100">Add</button></div>
    </div></form>
    <div class="card"><div class="table-responsive"><table class="table table-sm table-hover mb-0">
      <thead class="table-light"><tr><th>From</th><th>To</th><th>Type</th><th>Hits</th><th></th></tr></thead><tbody>
      <?php foreach ($redirs as $r): ?>
        <tr><td class="small"><?= e($r['from_url']) ?></td><td class="small"><?= e($r['to_url']) ?></td><td><?= e($r['type']) ?></td><td><?= (int)$r['hits'] ?></td>
          <td><form method="post" class="d-inline"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="do" value="redir_delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form></td></tr>
      <?php endforeach; ?>
      <?php if (!$redirs): ?><tr><td colspan="5" class="text-center text-muted py-3">No redirects.</td></tr><?php endif; ?>
      </tbody></table></div></div>
  </div>

  <!-- 404 LOG -->
  <div class="tab-pane fade" id="t-404">
    <div class="d-flex justify-content-between align-items-center mb-2">
      <span class="text-muted small">Broken URLs people hit — add a redirect to fix the top ones.</span>
      <?php if ($notfound): ?><form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="do" value="clear_404"><button class="btn btn-sm btn-outline-secondary">Clear log</button></form><?php endif; ?>
    </div>
    <div class="card"><div class="table-responsive"><table class="table table-sm table-hover mb-0">
      <thead class="table-light"><tr><th>URL</th><th>Hits</th><th>Last seen</th></tr></thead><tbody>
      <?php foreach ($notfound as $n): ?>
        <tr><td class="small"><?= e($n['url']) ?></td><td><?= (int)$n['hits'] ?></td><td class="small text-muted"><?= e(date('d M, H:i', strtotime($n['last_seen']))) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$notfound): ?><tr><td colspan="3" class="text-center text-muted py-3">No 404s logged. 🎉</td></tr><?php endif; ?>
      </tbody></table></div></div>
  </div>
</div>
<?php require __DIR__ . '/_footer.php'; ?>
