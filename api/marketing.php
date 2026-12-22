<?php
/**
 * Marketing API (restaurant owner) — v1.19.
 *   GET  overview                    segment counts, limits, links
 *   GET  customers[&segment=&q=]     customer list with segments
 *   GET  campaigns                   last campaigns
 *   GET  auto_get                    automatic message settings + recent log
 *   POST rules_save                  segment thresholds
 *   POST profile_save                {mobile, name, birthday, anniversary, opt_out, note}
 *   POST campaign_preview            {segment, numbers}
 *   POST campaign_create             {name, channel, segment, numbers, message, coupon_type, coupon_value, coupon_days}
 *   POST campaign_cancel             {id}
 *   POST auto_save                   automatic message settings
 *   POST auto_test                   {kind} sample to the owner's WhatsApp
 *   POST auto_run                    run the automatic messages now
 */
require_once dirname(__DIR__) . '/config/config.php';
header('Content-Type: application/json; charset=utf-8');
requireClient();
$tid = (int)currentTenantId();
$tenant = currentTenant();
$action = $_GET['action'] ?? '';

function mkNeed(int $tid, string $f, string $label): void {
    if (!planHasFeature($tid, $f)) { jsonError($label . ' is not included in your plan. Please upgrade.', 403); }
}

/** Recipients for a campaign: a segment or a pasted list of numbers. */
function mkRecipients(int $tid, string $segment, string $numbers): array {
    if ($segment === 'custom') {
        $out = [];
        foreach (preg_split('/[\s,;]+/', $numbers) as $n) {
            $m = growthMobile($n);
            if ($m !== '' && !custOptedOut($tid, $m)) { $out[$m] = ['mobile' => $m, 'name' => '']; }
        }
        $names = [];
        if ($out) {
            foreach (custSegments($tid) as $r) { if (isset($out[$r['mobile']])) { $out[$r['mobile']]['name'] = (string)$r['name']; } }
        }
        return array_values($out);
    }
    if (!isset(custSegmentLabels()[$segment])) { jsonError('Choose who should get this message.'); }
    return array_map(fn($r) => ['mobile' => $r['mobile'], 'name' => (string)$r['name']], custInSegment($tid, $segment));
}

try {
    if ($action === 'overview') {
        $all = custSegments($tid);
        $counts = array_fill_keys(array_keys(custSegmentLabels()), 0);
        foreach ($all as $r) {
            if ($r['opt_out']) continue;
            $counts['all']++;
            foreach ($r['segments'] as $s) { if (isset($counts[$s])) $counts[$s]++; }
        }
        $menuUrl = publicMenuUrl($tenant['slug']);
        jsonSuccess('', [
            'counts' => $counts, 'labels' => custSegmentLabels(), 'rules' => custSegmentRules($tid),
            'opted_out' => count(array_filter($all, fn($r) => $r['opt_out'])),
            'month_used' => mktMonthUsed($tid), 'month_limit' => mktMonthLimit($tid),
            'sms' => smsEnabled(), 'whatsapp' => getWaSetting('enabled', '1') === '1',
            'features' => ['campaigns' => planHasFeature($tid, 'campaigns'), 'auto_messages' => planHasFeature($tid, 'auto_messages'),
                           'review_booster' => planHasFeature($tid, 'review_booster'), 'whatsapp_bot' => planHasFeature($tid, 'whatsapp_bot')],
            'links' => ['menu' => $menuUrl, 'order' => $menuUrl, 'review' => (string)$tenant['google_review_url'],
                        'bot' => waBotLink($tenant['slug']), 'bot_offers' => waBotLink($tenant['slug'], 'OFFERS'),
                        'own_wa' => $tenant['whatsapp_no'] ? waMeUrl($tenant['whatsapp_no'], 'Hi, please send the menu') : '',
                        'reserve' => $menuUrl . '#book'],
            'slug' => $tenant['slug'], 'ordering' => $tenant['ordering_mode'],
        ]);
    }

    if ($action === 'customers') {
        $seg = (string)($_GET['segment'] ?? 'all'); $q = mb_strtolower(trim((string)($_GET['q'] ?? '')));
        $rows = custSegments($tid);
        if ($seg !== 'all' && $seg !== '') { $rows = array_values(array_filter($rows, fn($r) => in_array($seg, $r['segments'], true))); }
        if ($q !== '') { $rows = array_values(array_filter($rows, fn($r) => str_contains(mb_strtolower((string)$r['name']), $q) || str_contains($r['mobile'], $q))); }
        jsonSuccess('', ['customers' => array_slice($rows, 0, 500), 'total' => count($rows)]);
    }

    if ($action === 'campaigns') {
        jsonSuccess('', ['campaigns' => db_all('SELECT * FROM ' . tbl('mkt_campaigns') . ' WHERE tenant_id = :t ORDER BY id DESC LIMIT 50', [':t' => $tid])]);
    }

    if ($action === 'auto_get') {
        $log = db_all('SELECT kind, mobile, coupon_code, created_at FROM ' . tbl('mkt_auto_log') . ' WHERE tenant_id = :t ORDER BY id DESC LIMIT 60', [':t' => $tid]);
        jsonSuccess('', ['config' => autoMsgConfig($tid), 'log' => $log,
            'google_review_url' => (string)$tenant['google_review_url'], 'google_min' => (int)tset($tid, 'rv_google_min', '4')]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { jsonError('POST required.', 405); }
    csrfCheck();

    if ($action === 'rules_save') {
        foreach (['seg_vip_spend' => 'vip_spend', 'seg_regular_visits' => 'regular_visits', 'seg_lost_days' => 'lost_days', 'seg_new_days' => 'new_days'] as $k => $f) {
            if (isset($_POST[$f])) { tsetSave($tid, $k, (string)max(0, (float)$_POST[$f])); }
        }
        jsonSuccess('Saved.');
    }

    if ($action === 'profile_save') {
        $m = growthMobile((string)($_POST['mobile'] ?? ''));
        if ($m === '') { jsonError('Enter a valid 10-digit mobile number.'); }
        custProfileTouch($tid, $m, (string)($_POST['name'] ?? ''), ['birthday' => (string)($_POST['birthday'] ?? ''), 'anniversary' => (string)($_POST['anniversary'] ?? ''),
            'opt_out' => !empty($_POST['opt_out']), 'note' => (string)($_POST['note'] ?? '')]);
        jsonSuccess('Customer saved.');
    }

    if ($action === 'campaign_preview') {
        mkNeed($tid, 'campaigns', 'Campaigns');
        $r = mkRecipients($tid, (string)($_POST['segment'] ?? 'all'), (string)($_POST['numbers'] ?? ''));
        jsonSuccess('', ['count' => count($r), 'left' => max(0, mktMonthLimit($tid) - mktMonthUsed($tid))]);
    }

    if ($action === 'campaign_create') {
        mkNeed($tid, 'campaigns', 'Campaigns');
        $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 120) ?: 'Campaign ' . date('d M');
        $channel = ($_POST['channel'] ?? 'whatsapp') === 'sms' ? 'sms' : 'whatsapp';
        if ($channel === 'sms' && !smsEnabled()) { jsonError('SMS is not set up on this server yet. Please use WhatsApp.'); }
        if ($channel === 'whatsapp' && getWaSetting('enabled', '1') !== '1') { jsonError('WhatsApp sending is switched off by the admin right now.'); }
        $msg = trim((string)($_POST['message'] ?? ''));
        if (mb_strlen($msg) < 5) { jsonError('Please write the message.'); }
        if (mb_strlen($msg) > ($channel === 'sms' ? 480 : 2000)) { jsonError('The message is too long.'); }
        $segment = (string)($_POST['segment'] ?? 'all');
        $to = mkRecipients($tid, $segment, (string)($_POST['numbers'] ?? ''));
        if (!$to) { jsonError('No customers to send to in this group.'); }
        $left = mktMonthLimit($tid) - mktMonthUsed($tid);
        if (count($to) > $left) { jsonError('Your monthly limit allows ' . max(0, $left) . ' more messages. This group has ' . count($to) . ' customers.'); }
        $coupon = '';
        $cv = (float)($_POST['coupon_value'] ?? 0);
        if ($cv > 0) {
            $coupon = growthMakeCoupon($tid, 'OFFER', ($_POST['coupon_type'] ?? 'percent') === 'flat' ? 'flat' : 'percent', $cv,
                max(1, (int)($_POST['coupon_days'] ?? 7)), max(0, (float)($_POST['coupon_min'] ?? 0)), 0);
        }
        $cid = (int)db_insert('mkt_campaigns', ['tenant_id' => $tid, 'name' => $name, 'channel' => $channel, 'segment' => $segment,
            'message' => $msg, 'coupon_code' => $coupon ?: null, 'status' => 'queued', 'total' => count($to)]);
        $base = ['restaurant' => $tenant['restaurant_name'], 'menu_link' => publicMenuUrl($tenant['slug']), 'coupon' => $coupon,
                 'offer' => $cv > 0 ? growthOfferText(($_POST['coupon_type'] ?? 'percent') === 'flat' ? 'flat' : 'percent', $cv) : ''];
        foreach ($to as $r) {
            $body = growthFill($msg, $base + ['name' => $r['name'] !== '' ? $r['name'] : 'friend']);
            if ($channel === 'whatsapp' && tset($tid, 'mkt_stop_line', '1') === '1') { $body .= "\n\nReply STOP to stop offers."; }
            db_insert('mkt_queue', ['campaign_id' => $cid, 'tenant_id' => $tid, 'channel' => $channel, 'mobile' => $r['mobile'], 'message' => $body]);
        }
        logActivity('client', $tid, 'Campaign queued: ' . $name . ' (' . count($to) . ')');
        jsonSuccess(count($to) . ' messages queued. They go out a few every minute.', ['id' => $cid, 'coupon' => $coupon]);
    }

    if ($action === 'campaign_cancel') {
        $id = (int)($_POST['id'] ?? 0);
        $c = db_one('SELECT id FROM ' . tbl('mkt_campaigns') . ' WHERE id = :i AND tenant_id = :t', [':i' => $id, ':t' => $tid]);
        if (!$c) { jsonError('Campaign not found.', 404); }
        db_query("UPDATE " . tbl('mkt_queue') . " SET status = 'cancelled' WHERE campaign_id = :c AND status = 'pending'", [':c' => $id]);
        db_update('mkt_campaigns', ['status' => 'cancelled', 'finished_at' => date('Y-m-d H:i:s')], ['id' => $id]);
        jsonSuccess('Stopped. Messages not yet sent were cancelled.');
    }

    if ($action === 'auto_save') {
        mkNeed($tid, 'auto_messages', 'Automatic messages');
        $on = ['am_bday_on', 'am_anniv_on', 'am_wb_on', 'am_rv_on', 'am_low_alert'];
        foreach ($on as $k) { tsetSave($tid, $k, !empty($_POST[$k]) ? '1' : '0'); }
        foreach (['am_bday_msg', 'am_anniv_msg', 'am_wb_msg', 'am_rv_msg'] as $k) {
            if (isset($_POST[$k]) && trim((string)$_POST[$k]) !== '') { tsetSave($tid, $k, mb_substr(trim((string)$_POST[$k]), 0, 1000)); }
        }
        foreach (['am_gift_type', 'am_wb_type'] as $k) { if (isset($_POST[$k])) tsetSave($tid, $k, $_POST[$k] === 'flat' ? 'flat' : 'percent'); }
        foreach (['am_gift_value', 'am_wb_value'] as $k) { if (isset($_POST[$k])) tsetSave($tid, $k, (string)max(0, (float)$_POST[$k])); }
        foreach (['am_gift_days' => [1, 90], 'am_wb_days' => [7, 365], 'am_rv_delay' => [10, 1440], 'rv_google_min' => [1, 5]] as $k => [$lo, $hi]) {
            if (isset($_POST[$k])) tsetSave($tid, $k, (string)max($lo, min($hi, (int)$_POST[$k])));
        }
        if (!empty($_POST['am_rv_on']) && !planHasFeature($tid, 'review_booster')) { tsetSave($tid, 'am_rv_on', '0'); }
        jsonSuccess('Saved. Messages are checked every hour.');
    }

    if ($action === 'auto_test') {
        $to = $tenant['whatsapp_no'] ?: $tenant['mobile'];
        if (!$to) { jsonError('Add your WhatsApp number in Settings first.'); }
        $c = autoMsgConfig($tid);
        $kind = (string)($_POST['kind'] ?? 'bday');
        $tpl = ['bday' => $c['bday_msg'], 'anniv' => $c['anniv_msg'], 'winback' => $c['wb_msg'], 'review' => $c['rv_msg']][$kind] ?? $c['bday_msg'];
        $offer = $kind === 'winback' ? growthOfferText($c['wb_type'], $c['wb_value']) : growthOfferText($c['gift_type'], $c['gift_value']);
        $txt = "[TEST]\n" . growthFill($tpl, ['name' => 'Ramesh', 'restaurant' => $tenant['restaurant_name'], 'menu_link' => publicMenuUrl($tenant['slug']),
            'coupon' => 'SAMPLE10', 'offer' => $offer, 'days' => $c['gift_days'], 'review_link' => BASE_URL . '/r/review.php?t=sample']);
        sendWhatsApp($to, $txt, null, $tid, 'manual');
        jsonSuccess('Test message sent to ' . $to . '.');
    }

    if ($action === 'auto_run') {
        mkNeed($tid, 'auto_messages', 'Automatic messages');
        $n = autoMessagesForTenant($tid, 100);
        jsonSuccess($n . ' message(s) sent now.', ['sent' => $n]);
    }

    jsonError('Unknown action.', 404);
} catch (Throwable $e) {
    error_log('api/marketing.php: ' . $e->getMessage());
    jsonError('Something went wrong. Please try again.', 500);
}
