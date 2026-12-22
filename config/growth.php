<?php
/**
 * Growth pack (v1.19): marketing, rewards and menu boosters.
 *
 *   - Diner "My orders" sessions (WhatsApp OTP), customer profiles, segments
 *   - Campaign queue (WhatsApp / SMS), automatic messages (birthday,
 *     anniversary, win-back, review request) — run by the cron scheduler
 *   - Gift cards, membership packs, stamp card, refer-a-friend
 *   - Happy hours, combos, upsell, dish info, dish ratings, translations
 *   - WhatsApp bot keywords
 *
 * Every public entry point is wrapped so a missing table (update not yet
 * migrated) can never break ordering: features simply stay off.
 */

// -----------------------------------------------------------------------------
// Small utils
// -----------------------------------------------------------------------------

/** Last 10 digits of a phone number ('' if not a valid Indian mobile). */
function growthMobile(string $raw): string {
    $n = substr(preg_replace('/\D/', '', $raw), -10);
    return preg_match('/^[6-9]\d{9}$/', $n) ? $n : '';
}

/** Random code from an unambiguous alphabet. */
function growthRandCode(int $len): string {
    $abc = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $s = '';
    for ($i = 0; $i < $len; $i++) { $s .= $abc[random_int(0, strlen($abc) - 1)]; }
    return $s;
}

/** Replace {name}, {restaurant}, {menu_link}, {coupon} … in a message. */
function growthFill(string $msg, array $vars): string {
    foreach ($vars as $k => $v) { $msg = str_replace('{' . $k . '}', (string)$v, $msg); }
    return trim(preg_replace('/\{[a-z_]+\}/', '', $msg));
}

/** Tenant row (cached per request). */
function growthTenant(int $tid): array {
    static $c = [];
    if (!isset($c[$tid])) { $c[$tid] = db_one('SELECT * FROM ' . tbl('tenants') . ' WHERE id = :t', [':t' => $tid]) ?: []; }
    return $c[$tid];
}

// -----------------------------------------------------------------------------
// Diner identity ("My orders" after WhatsApp OTP)
// -----------------------------------------------------------------------------

function dinerSessionCreate(int $tid, string $mobile): string {
    $tok = bin2hex(random_bytes(24));
    db_insert('diner_sessions', ['token_hash' => hash('sha256', $tok), 'tenant_id' => $tid, 'mobile' => $mobile,
        'expires_at' => date('Y-m-d H:i:s', time() + 90 * 86400)]);
    return $tok;
}

/** Verified mobile for a diner token, or ''. */
function dinerFromToken(int $tid, string $tok): string {
    $tok = preg_replace('/[^a-f0-9]/', '', $tok);
    if (strlen($tok) !== 48) return '';
    try {
        return (string)db_val('SELECT mobile FROM ' . tbl('diner_sessions') . ' WHERE token_hash = :h AND tenant_id = :t AND expires_at > NOW()',
            [':h' => hash('sha256', $tok), ':t' => $tid]);
    } catch (Throwable $e) { return ''; }
}

// -----------------------------------------------------------------------------
// Customer profiles & segments
// -----------------------------------------------------------------------------

/** Create / update a customer's profile. $extra: birthday, anniversary, opt_out, note. */
function custProfileTouch(int $tid, string $mobile, ?string $name = null, array $extra = []): void {
    $mobile = growthMobile($mobile);
    if ($mobile === '') return;
    try {
        $row = db_one('SELECT * FROM ' . tbl('cust_profiles') . ' WHERE tenant_id = :t AND mobile = :m', [':t' => $tid, ':m' => $mobile]);
        $data = [];
        if ($name !== null && trim($name) !== '') { $data['name'] = mb_substr(trim($name), 0, 120); }
        foreach (['birthday', 'anniversary'] as $k) {
            if (array_key_exists($k, $extra)) {
                $d = (string)$extra[$k];
                $data[$k] = preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : null;
            }
        }
        if (array_key_exists('opt_out', $extra)) { $data['opt_out'] = $extra['opt_out'] ? 1 : 0; }
        if (array_key_exists('note', $extra)) { $data['note'] = mb_substr(trim((string)$extra['note']), 0, 255) ?: null; }
        if ($row) {
            if ($data) { $data['updated_at'] = date('Y-m-d H:i:s'); db_update('cust_profiles', $data, ['tenant_id' => $tid, 'mobile' => $mobile]); }
        } else {
            db_insert('cust_profiles', ['tenant_id' => $tid, 'mobile' => $mobile] + $data);
        }
    } catch (Throwable $e) { error_log('custProfileTouch: ' . $e->getMessage()); }
}

function custOptedOut(int $tid, string $mobile): bool {
    try {
        return (int)db_val('SELECT opt_out FROM ' . tbl('cust_profiles') . ' WHERE tenant_id = :t AND mobile = :m', [':t' => $tid, ':m' => growthMobile($mobile)]) === 1;
    } catch (Throwable $e) { return false; }
}

/** Segment thresholds (owner can change them). */
function custSegmentRules(int $tid): array {
    return [
        'vip_spend'      => max(0, (float)tset($tid, 'seg_vip_spend', '5000')),
        'regular_visits' => max(2, (int)tset($tid, 'seg_regular_visits', '3')),
        'lost_days'      => max(7, (int)tset($tid, 'seg_lost_days', '45')),
        'new_days'       => max(1, (int)tset($tid, 'seg_new_days', '30')),
    ];
}

function custSegmentLabels(): array {
    return ['all' => 'All customers', 'vip' => 'VIP (high spend)', 'regular' => 'Regulars', 'new' => 'New (first visit recently)',
            'lost' => 'Lost (not seen for a while)', 'onetime' => 'Came only once', 'birthday_month' => 'Birthday this month',
            'anniv_month' => 'Anniversary this month'];
}

/**
 * Every customer (by mobile) with visits, spend, last visit, profile and segment flags.
 * @return array<int,array>
 */
function custSegments(int $tid): array {
    $rules = custSegmentRules($tid);
    $rows = db_all("SELECT RIGHT(customer_mobile, 10) AS mobile, MAX(customer_name) AS name, COUNT(*) AS visits,
                           SUM(total) AS spend, MIN(created_at) AS first_at, MAX(created_at) AS last_at,
                           DATEDIFF(CURDATE(), DATE(MAX(created_at))) AS days_since, DATEDIFF(CURDATE(), DATE(MIN(created_at))) AS days_first
                    FROM " . tbl('orders') . " WHERE tenant_id = :t AND status <> 'cancelled' AND customer_mobile IS NOT NULL AND customer_mobile <> ''
                    GROUP BY RIGHT(customer_mobile, 10) ORDER BY spend DESC LIMIT 20000", [':t' => $tid]);
    $prof = [];
    try {
        foreach (db_all('SELECT * FROM ' . tbl('cust_profiles') . ' WHERE tenant_id = :t', [':t' => $tid]) as $p) { $prof[$p['mobile']] = $p; }
    } catch (Throwable $e) { }
    $out = []; $seen = [];
    $month = (int)date('n');
    foreach ($rows as $r) {
        if (!preg_match('/^[6-9]\d{9}$/', (string)$r['mobile'])) continue;
        $p = $prof[$r['mobile']] ?? [];
        $r['birthday'] = $p['birthday'] ?? null; $r['anniversary'] = $p['anniversary'] ?? null;
        $r['opt_out'] = (int)($p['opt_out'] ?? 0); $r['name'] = ($p['name'] ?? '') ?: $r['name'];
        $v = (int)$r['visits']; $ds = (int)$r['days_since'];
        $seg = [];
        if ((float)$r['spend'] >= $rules['vip_spend'] && $rules['vip_spend'] > 0) $seg[] = 'vip';
        if ($ds >= $rules['lost_days'] && $v >= 2) $seg[] = 'lost';
        if ((int)$r['days_first'] <= $rules['new_days']) $seg[] = 'new';
        if ($v >= $rules['regular_visits'] && $ds < $rules['lost_days']) $seg[] = 'regular';
        if ($v === 1 && (int)$r['days_first'] > $rules['new_days']) $seg[] = 'onetime';
        if ($r['birthday'] && (int)date('n', strtotime($r['birthday'])) === $month) $seg[] = 'birthday_month';
        if ($r['anniversary'] && (int)date('n', strtotime($r['anniversary'])) === $month) $seg[] = 'anniv_month';
        $r['segments'] = $seg;
        $out[] = $r; $seen[$r['mobile']] = true;
    }
    // Profiles saved by hand (no orders yet).
    foreach ($prof as $m => $p) {
        if (isset($seen[$m])) continue;
        $seg = [];
        if ($p['birthday'] && (int)date('n', strtotime($p['birthday'])) === $month) $seg[] = 'birthday_month';
        if ($p['anniversary'] && (int)date('n', strtotime($p['anniversary'])) === $month) $seg[] = 'anniv_month';
        $out[] = ['mobile' => $m, 'name' => $p['name'], 'visits' => 0, 'spend' => 0, 'first_at' => null, 'last_at' => null,
                  'days_since' => null, 'birthday' => $p['birthday'], 'anniversary' => $p['anniversary'], 'opt_out' => (int)$p['opt_out'], 'segments' => $seg];
    }
    return $out;
}

/** Customers in a segment ('all' = everyone), opted-out removed. */
function custInSegment(int $tid, string $segment): array {
    return array_values(array_filter(custSegments($tid), fn($r) => !$r['opt_out'] && ($segment === 'all' || in_array($segment, $r['segments'], true))));
}

// -----------------------------------------------------------------------------
// Personal coupons (birthday, win-back, referral rewards)
// -----------------------------------------------------------------------------

function growthMakeCoupon(int $tid, string $prefix, string $type, float $value, int $days, float $minOrder = 0, int $limit = 1): string {
    if ($value <= 0) return '';
    $type = $type === 'percent' ? 'percent' : 'flat';
    for ($i = 0; $i < 5; $i++) {
        $code = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $prefix)) . growthRandCode(5);
        try {
            db_insert('coupons', ['tenant_id' => $tid, 'code' => $code, 'type' => $type, 'value' => $value, 'min_order' => $minOrder,
                'max_discount' => 0, 'usage_limit' => $limit, 'used_count' => 0,
                'expiry_date' => date('Y-m-d', strtotime('+' . max(1, $days) . ' days')), 'status' => 1]);
            return $code;
        } catch (Throwable $e) { /* duplicate code → try again */ }
    }
    return '';
}

// -----------------------------------------------------------------------------
// SMS gateway (admin → Settings → Marketing). Indian SMS needs DLT templates.
// -----------------------------------------------------------------------------

function smsEnabled(): bool {
    return getSetting('sms_enabled', '0') === '1' && trim((string)getSetting('sms_api_url', '')) !== '';
}

/** @return array{0:bool,1:string} */
function sendSms(string $mobile, string $message): array {
    if (!smsEnabled()) return [false, 'SMS gateway not set up'];
    $m = growthMobile($mobile);
    if ($m === '') return [false, 'Invalid number'];
    $vars = ['{mobile}' => $m, '{mobile91}' => '91' . $m, '{sender}' => (string)getSetting('sms_sender', ''), '{message}' => $message];
    $url = (string)getSetting('sms_api_url', '');
    $method = getSetting('sms_method', 'GET') === 'POST' ? 'POST' : 'GET';
    $enc = []; foreach ($vars as $k => $v) { $enc[$k] = rawurlencode($v); }
    $ch = curl_init(strtr($url, $enc));
    $opts = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15];
    if ($method === 'POST') {
        $body = (string)getSetting('sms_body', '');
        $json = $body !== '' && ($body[0] === '{' || $body[0] === '[');
        $jv = []; foreach ($vars as $k => $v) { $jv[$k] = trim(json_encode($v, JSON_UNESCAPED_UNICODE), '"'); }
        $opts[CURLOPT_POST] = true;
        $opts[CURLOPT_POSTFIELDS] = strtr($body, $json ? $jv : $enc);
        $opts[CURLOPT_HTTPHEADER] = [$json ? 'Content-Type: application/json' : 'Content-Type: application/x-www-form-urlencoded'];
        $hdr = trim((string)getSetting('sms_header', ''));
        if ($hdr !== '') { $opts[CURLOPT_HTTPHEADER][] = $hdr; }
    }
    curl_setopt_array($ch, $opts);
    $resp = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch);
    curl_close($ch);
    $ok = $resp !== false && $code >= 200 && $code < 300;
    return [$ok, $ok ? '' : mb_substr($err ?: ('HTTP ' . $code . ' ' . (string)$resp), 0, 250)];
}

// -----------------------------------------------------------------------------
// Campaign queue + automatic messages (cron)
// -----------------------------------------------------------------------------

function mktMonthLimit(int $tid): int {
    $own = tset($tid, 'mkt_limit_override', '');
    return $own !== '' && $own !== null ? max(0, (int)$own) : max(0, (int)getSetting('mkt_month_limit', '1000'));
}

function mktMonthUsed(int $tid): int {
    try {
        return (int)db_val("SELECT COUNT(*) FROM " . tbl('mkt_queue') . " WHERE tenant_id = :t AND status <> 'cancelled'
                            AND campaign_id IN (SELECT id FROM " . tbl('mkt_campaigns') . " WHERE tenant_id = :t2 AND created_at >= :m)",
            [':t' => $tid, ':t2' => $tid, ':m' => date('Y-m-01 00:00:00')]);
    } catch (Throwable $e) { return 0; }
}

/** Cron (every minute): hand queued campaign messages to WhatsApp / SMS, a few at a time. */
function cron_job_marketing_queue(): array {
    $rows = db_all('SELECT * FROM ' . tbl('mkt_queue') . " WHERE status = 'pending' ORDER BY id LIMIT 25");
    $sent = 0; $failed = 0; $camps = [];
    foreach ($rows as $r) {
        $ok = false; $err = '';
        if (!planHasFeature((int)$r['tenant_id'], 'campaigns')) { $err = 'Not in plan'; }
        elseif (custOptedOut((int)$r['tenant_id'], $r['mobile'])) { $err = 'Opted out'; }
        elseif ($r['channel'] === 'sms') { [$ok, $err] = sendSms($r['mobile'], $r['message']); }
        else {
            $id = sendWhatsApp($r['mobile'], $r['message'], null, (int)$r['tenant_id'], 'campaign');
            $ok = $id > 0; $err = $ok ? '' : 'WhatsApp is switched off';
        }
        db_update('mkt_queue', ['status' => $ok ? 'sent' : 'failed', 'error' => $ok ? null : $err, 'sent_at' => date('Y-m-d H:i:s')], ['id' => $r['id']]);
        $ok ? $sent++ : $failed++;
        $camps[(int)$r['campaign_id']] = true;
    }
    foreach (array_keys($camps) as $cid) {
        $c = db_one("SELECT SUM(status='sent') s, SUM(status='failed') f, SUM(status='pending') p FROM " . tbl('mkt_queue') . ' WHERE campaign_id = :c', [':c' => $cid]);
        $upd = ['sent' => (int)$c['s'], 'failed' => (int)$c['f']];
        if ((int)$c['p'] === 0) { $upd['status'] = 'done'; $upd['finished_at'] = date('Y-m-d H:i:s'); } else { $upd['status'] = 'sending'; }
        db_update('mkt_campaigns', $upd, ['id' => $cid]);
    }
    return ['ok' => true, 'message' => "Campaign messages: {$sent} sent, {$failed} failed."];
}

/** Defaults for the automatic messages. */
function autoMsgConfig(int $tid): array {
    $f = fn($k, $d) => (string)tset($tid, $k, $d);
    return [
        'bday_on'     => $f('am_bday_on', '0') === '1',
        'bday_msg'    => $f('am_bday_msg', "🎂 Happy Birthday {name}! 🎉\nA treat from {restaurant}: use code *{coupon}* for {offer} on your next order (valid {days} days).\n{menu_link}"),
        'anniv_on'    => $f('am_anniv_on', '0') === '1',
        'anniv_msg'   => $f('am_anniv_msg', "💐 Happy Anniversary {name}!\nCelebrate with us at {restaurant} — code *{coupon}* gives you {offer} (valid {days} days).\n{menu_link}"),
        'gift_type'   => $f('am_gift_type', 'percent'),
        'gift_value'  => (float)$f('am_gift_value', '10'),
        'gift_days'   => max(1, (int)$f('am_gift_days', '7')),
        'wb_on'       => $f('am_wb_on', '0') === '1',
        'wb_days'     => max(7, (int)$f('am_wb_days', '30')),
        'wb_msg'      => $f('am_wb_msg', "Hi {name}, we miss you at {restaurant}! 😊\nCome back this week and get {offer} with code *{coupon}* (valid {days} days).\n{menu_link}"),
        'wb_type'     => $f('am_wb_type', 'percent'),
        'wb_value'    => (float)$f('am_wb_value', '10'),
        'rv_on'       => $f('am_rv_on', '0') === '1',
        'rv_delay'    => max(10, (int)$f('am_rv_delay', '60')),
        'rv_msg'      => $f('am_rv_msg', "Thank you for ordering from {restaurant}, {name}! 🙏\nHow was your food? Tap to rate (10 seconds): {review_link}"),
        'low_alert'   => $f('am_low_alert', '1') === '1',
    ];
}

function growthOfferText(string $type, float $value): string {
    return $type === 'percent' ? rtrim(rtrim(number_format($value, 2), '0'), '.') . '% off' : '₹' . rtrim(rtrim(number_format($value, 2), '0'), '.') . ' off';
}

/** Log an automatic message once; false if it was already sent. */
function autoMsgOnce(int $tid, string $kind, string $mobile, string $ref, ?string $coupon = null): bool {
    try {
        db_insert('mkt_auto_log', ['tenant_id' => $tid, 'kind' => $kind, 'mobile' => $mobile, 'ref' => $ref, 'coupon_code' => $coupon]);
        return true;
    } catch (Throwable $e) { return false; }
}

/** Cron (hourly): birthday / anniversary (from 10 AM), win-back, review requests. */
function cron_job_auto_messages(): array {
    $done = 0;
    $tenants = db_all("SELECT t.id FROM " . tbl('tenants') . " t WHERE t.status = 'active' AND (t.expiry_date IS NULL OR t.expiry_date >= CURDATE())
                       AND EXISTS (SELECT 1 FROM " . tbl('tenant_settings') . " s WHERE s.tenant_id = t.id AND s.k IN ('am_bday_on','am_anniv_on','am_wb_on','am_rv_on') AND s.v = '1')");
    foreach ($tenants as $tr) {
        $tid = (int)$tr['id'];
        if (!planHasFeature($tid, 'auto_messages')) continue;
        try { $done += autoMessagesForTenant($tid); } catch (Throwable $e) { error_log('auto msgs ' . $tid . ': ' . $e->getMessage()); }
    }
    return ['ok' => true, 'message' => "Automatic messages sent: {$done}."];
}

function autoMessagesForTenant(int $tid, int $cap = 200): int {
    $c = autoMsgConfig($tid); $t = growthTenant($tid);
    $base = ['restaurant' => $t['restaurant_name'] ?? '', 'menu_link' => publicMenuUrl($t['slug'] ?? ''), 'days' => $c['gift_days']];
    $n = 0;
    // Birthday & anniversary — once a year, from 10 AM.
    if ((int)date('G') >= 10) {
        foreach ([['bday', 'birthday', $c['bday_on'], $c['bday_msg'], 'BDAY'], ['anniv', 'anniversary', $c['anniv_on'], $c['anniv_msg'], 'ANNI']] as [$kind, $col, $on, $msg, $pfx]) {
            if (!$on) continue;
            $rows = db_all("SELECT mobile, name FROM " . tbl('cust_profiles') . " WHERE tenant_id = :t AND opt_out = 0 AND $col IS NOT NULL
                            AND MONTH($col) = MONTH(CURDATE()) AND DAY($col) = DAY(CURDATE())", [':t' => $tid]);
            foreach ($rows as $r) {
                if ($n >= $cap) break 2;
                if (!autoMsgOnce($tid, $kind, $r['mobile'], date('Y'))) continue;
                $code = growthMakeCoupon($tid, $pfx, $c['gift_type'], $c['gift_value'], $c['gift_days']);
                db_query('UPDATE ' . tbl('mkt_auto_log') . ' SET coupon_code = :c WHERE tenant_id = :t AND kind = :k AND mobile = :m AND ref = :r',
                    [':c' => $code, ':t' => $tid, ':k' => $kind, ':m' => $r['mobile'], ':r' => date('Y')]);
                sendWhatsApp($r['mobile'], growthFill($msg, $base + ['name' => $r['name'] ?: 'friend', 'coupon' => $code,
                    'offer' => growthOfferText($c['gift_type'], $c['gift_value'])]), null, $tid, 'auto_msg');
                $n++;
            }
        }
    }
    // Win-back: last visit exactly N..N+6 days ago, at most once in 60 days.
    if ($c['wb_on'] && (int)date('G') >= 11) {
        $rows = db_all("SELECT RIGHT(customer_mobile,10) mobile, MAX(customer_name) name, MAX(created_at) last_at FROM " . tbl('orders') . "
                        WHERE tenant_id = :t AND status <> 'cancelled' AND customer_mobile IS NOT NULL AND customer_mobile <> ''
                        GROUP BY RIGHT(customer_mobile,10)
                        HAVING DATEDIFF(CURDATE(), DATE(MAX(created_at))) BETWEEN :d1 AND :d2", [':t' => $tid, ':d1' => $c['wb_days'], ':d2' => $c['wb_days'] + 6]);
        foreach ($rows as $r) {
            if ($n >= $cap) break;
            if (growthMobile($r['mobile']) === '' || custOptedOut($tid, $r['mobile'])) continue;
            $recent = (int)db_val("SELECT COUNT(*) FROM " . tbl('mkt_auto_log') . " WHERE tenant_id = :t AND kind = 'winback' AND mobile = :m AND created_at > NOW() - INTERVAL 60 DAY",
                [':t' => $tid, ':m' => $r['mobile']]);
            if ($recent) continue;
            $code = growthMakeCoupon($tid, 'MISS', $c['wb_type'], $c['wb_value'], $c['gift_days']);
            if (!autoMsgOnce($tid, 'winback', $r['mobile'], date('Y-m-d'), $code)) continue;
            sendWhatsApp($r['mobile'], growthFill($c['wb_msg'], $base + ['name' => $r['name'] ?: 'friend', 'coupon' => $code,
                'offer' => growthOfferText($c['wb_type'], $c['wb_value'])]), null, $tid, 'auto_msg');
            $n++;
        }
    }
    // Review request: completed orders older than the delay, from the last day.
    if ($c['rv_on'] && planHasFeature($tid, 'review_booster')) {
        $rows = db_all("SELECT o.id, o.customer_name, o.customer_mobile FROM " . tbl('orders') . " o
                        WHERE o.tenant_id = :t AND o.status = 'completed' AND o.customer_mobile IS NOT NULL AND o.customer_mobile <> ''
                          AND COALESCE(o.updated_at, o.created_at) <= NOW() - INTERVAL :d MINUTE
                          AND COALESCE(o.updated_at, o.created_at) >= NOW() - INTERVAL 1 DAY
                          AND NOT EXISTS (SELECT 1 FROM " . tbl('feedback') . " f WHERE f.order_id = o.id)
                        ORDER BY o.id LIMIT 100", [':t' => $tid, ':d' => $c['rv_delay']]);
        foreach ($rows as $r) {
            if ($n >= $cap) break;
            $m = growthMobile((string)$r['customer_mobile']);
            if ($m === '' || custOptedOut($tid, $m)) continue;
            // one request per customer per day
            if ((int)db_val("SELECT COUNT(*) FROM " . tbl('mkt_auto_log') . " WHERE tenant_id = :t AND kind = 'review' AND mobile = :m AND created_at > NOW() - INTERVAL 1 DAY", [':t' => $tid, ':m' => $m])) continue;
            if (!autoMsgOnce($tid, 'review', $m, (string)$r['id'])) continue;
            sendWhatsApp($m, growthFill($c['rv_msg'], $base + ['name' => $r['customer_name'] ?: 'friend',
                'review_link' => reviewUrl((int)$r['id'], $tid)]), null, $tid, 'auto_msg');
            $n++;
        }
    }
    return $n;
}

/** Public "rate your order" page for an order. */
function reviewUrl(int $orderId, int $tid): string {
    return rtrim(BASE_URL, '/') . '/r/review.php?t=' . orderTrackToken($orderId, $tid);
}

/** Owner alert for a low rating. */
function growthLowRatingAlert(int $tid, array $order, int $rating, string $comment): void {
    try {
        if ($rating > 2 || !autoMsgConfig($tid)['low_alert']) return;
        $t = growthTenant($tid);
        $to = $t['whatsapp_no'] ?: $t['mobile'];
        if (!$to) return;
        $msg = "⚠️ Low rating {$rating}★ on order " . ($order['order_no'] ?? '') . "\nCustomer: " . ($order['customer_name'] ?? '')
             . ' ' . ($order['customer_mobile'] ?? '') . ($comment !== '' ? "\nComment: " . mb_substr($comment, 0, 300) : '')
             . "\nCall them back today to fix it.";
        sendWhatsApp($to, $msg, null, $tid, 'low_rating');
    } catch (Throwable $e) { error_log('low rating alert: ' . $e->getMessage()); }
}

// -----------------------------------------------------------------------------
// Gift cards
// -----------------------------------------------------------------------------

function giftCardByCode(int $tid, string $code): ?array {
    $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));
    if ($code === '') return null;
    try {
        $g = db_one('SELECT * FROM ' . tbl('gift_cards') . ' WHERE tenant_id = :t AND code = :c AND status = 1', [':t' => $tid, ':c' => $code]);
    } catch (Throwable $e) { return null; }
    if (!$g) return null;
    if ($g['expires_on'] && $g['expires_on'] < date('Y-m-d')) return null;
    return $g;
}

/** Take up to $amount from a card (atomic). Returns what was taken. */
function giftCardRedeem(int $tid, array $card, float $amount, ?int $orderId, string $note): float {
    $amount = round(min($amount, (float)$card['balance']), 2);
    if ($amount <= 0) return 0.0;
    $st = db_query('UPDATE ' . tbl('gift_cards') . ' SET balance = balance - :a WHERE id = :i AND tenant_id = :t AND balance >= :a2',
        [':a' => $amount, ':a2' => $amount, ':i' => $card['id'], ':t' => $tid]);
    if (!$st || $st->rowCount() < 1) return 0.0;
    db_insert('gift_card_txns', ['tenant_id' => $tid, 'card_id' => $card['id'], 'order_id' => $orderId, 'amount' => -$amount, 'note' => $note]);
    return $amount;
}

function giftCardNewCode(): string {
    for ($i = 0; $i < 8; $i++) {
        $c = 'GC' . growthRandCode(10);
        if (!db_val('SELECT id FROM ' . tbl('gift_cards') . ' WHERE code = :c', [':c' => $c])) return $c;
    }
    return 'GC' . strtoupper(bin2hex(random_bytes(6)));
}

// -----------------------------------------------------------------------------
// Membership packs
// -----------------------------------------------------------------------------

/** Active packs of a customer, with today's usage. */
function memActiveSubs(int $tid, string $mobile): array {
    $mobile = growthMobile($mobile);
    if ($mobile === '') return [];
    try {
        return db_all('SELECT s.*, p.name AS plan_name, p.item_id, p.per_day, i.name AS item_name,
                              (SELECT COALESCE(SUM(u.units),0) FROM ' . tbl('mem_usage') . ' u WHERE u.sub_id = s.id AND u.created_at >= CURDATE()) AS used_today
                       FROM ' . tbl('mem_subs') . ' s JOIN ' . tbl('mem_plans') . ' p ON p.id = s.plan_id
                       LEFT JOIN ' . tbl('items') . ' i ON i.id = p.item_id
                       WHERE s.tenant_id = :t AND s.mobile = :m AND s.status = 1 AND s.units_left > 0 AND s.expires_on >= CURDATE()
                       ORDER BY s.expires_on', [':t' => $tid, ':m' => $mobile]);
    } catch (Throwable $e) { return []; }
}

/** Units this pack can still give today. */
function memUsableToday(array $s): int {
    $left = (int)$s['units_left'];
    if ((int)$s['per_day'] > 0) { $left = min($left, max(0, (int)$s['per_day'] - (int)$s['used_today'])); }
    return max(0, $left);
}

function memUse(int $tid, int $subId, int $units, ?int $orderId, float $value, string $note): bool {
    if ($units <= 0) return false;
    $st = db_query('UPDATE ' . tbl('mem_subs') . ' SET units_left = units_left - :u WHERE id = :i AND tenant_id = :t AND units_left >= :u2',
        [':u' => $units, ':u2' => $units, ':i' => $subId, ':t' => $tid]);
    if (!$st || $st->rowCount() < 1) return false;
    db_insert('mem_usage', ['tenant_id' => $tid, 'sub_id' => $subId, 'order_id' => $orderId, 'units' => $units, 'value' => $value, 'note' => $note]);
    return true;
}

// -----------------------------------------------------------------------------
// Stamp card
// -----------------------------------------------------------------------------

function stampConfig(int $tid): array {
    $f = fn($k, $d) => (string)tset($tid, $k, $d);
    $c = [
        'enabled'     => $f('st_enabled', '0') === '1' && planHasFeature($tid, 'stamp_card'),
        'target'      => max(2, (int)$f('st_target', '9')),
        'min_order'   => max(0, (float)$f('st_min_order', '0')),
        'reward_type' => $f('st_reward_type', 'amount') === 'item' ? 'item' : 'amount',
        'reward_value'=> max(0, (float)$f('st_reward_value', '100')),
        'reward_item' => (int)$f('st_reward_item', '0'),
        'title'       => $f('st_title', ''),
    ];
    $itemName = $c['reward_item'] ? (string)db_val('SELECT name FROM ' . tbl('items') . ' WHERE id = :i AND tenant_id = :t', [':i' => $c['reward_item'], ':t' => $tid]) : '';
    $c['reward_text'] = $c['reward_type'] === 'item' && $itemName !== '' ? 'a free ' . $itemName : '₹' . rtrim(rtrim(number_format($c['reward_value'], 2), '0'), '.') . ' off';
    if ($c['title'] === '') { $c['title'] = 'Collect ' . $c['target'] . ' stamps, get ' . $c['reward_text']; }
    return $c;
}

function stampBalance(int $tid, string $mobile): int {
    $mobile = growthMobile($mobile);
    if ($mobile === '') return 0;
    try { return (int)db_val('SELECT COALESCE(SUM(stamps),0) FROM ' . tbl('stamp_ledger') . ' WHERE tenant_id = :t AND mobile = :m', [':t' => $tid, ':m' => $mobile]); }
    catch (Throwable $e) { return 0; }
}

// -----------------------------------------------------------------------------
// Refer a friend (diners)
// -----------------------------------------------------------------------------

function referralConfig(int $tid): array {
    $f = fn($k, $d) => (string)tset($tid, $k, $d);
    $c = [
        'enabled'      => $f('rf_enabled', '0') === '1' && planHasFeature($tid, 'diner_referral'),
        'friend_type'  => $f('rf_friend_type', 'flat') === 'percent' ? 'percent' : 'flat',
        'friend_value' => max(0, (float)$f('rf_friend_value', '50')),
        'min_order'    => max(0, (float)$f('rf_min_order', '200')),
        'reward_type'  => $f('rf_reward_type', 'coupon') === 'points' ? 'points' : 'coupon',
        'reward_value' => max(0, (float)$f('rf_reward_value', '50')),
    ];
    $c['friend_text'] = growthOfferText($c['friend_type'], $c['friend_value']) . ' on the first order'
        . ($c['min_order'] > 0 ? ' above ₹' . rtrim(rtrim(number_format($c['min_order'], 2), '0'), '.') : '');
    $c['reward_text'] = $c['reward_type'] === 'points' ? (int)$c['reward_value'] . ' loyalty points'
        : 'a ₹' . rtrim(rtrim(number_format($c['reward_value'], 2), '0'), '.') . ' coupon';
    return $c;
}

function referralCodeFor(int $tid, string $mobile): string {
    $mobile = growthMobile($mobile);
    if ($mobile === '') return '';
    $c = db_val('SELECT code FROM ' . tbl('diner_ref_codes') . ' WHERE tenant_id = :t AND mobile = :m', [':t' => $tid, ':m' => $mobile]);
    if ($c) return (string)$c;
    for ($i = 0; $i < 6; $i++) {
        $code = growthRandCode(6);
        try { db_insert('diner_ref_codes', ['tenant_id' => $tid, 'mobile' => $mobile, 'code' => $code]); return $code; }
        catch (Throwable $e) { }
    }
    return '';
}

function referralByCode(int $tid, string $code): string {
    $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));
    if ($code === '') return '';
    try { return (string)db_val('SELECT mobile FROM ' . tbl('diner_ref_codes') . ' WHERE tenant_id = :t AND code = :c', [':t' => $tid, ':c' => $code]); }
    catch (Throwable $e) { return ''; }
}

/** A mobile that never ordered here before (friend must be new). */
function growthIsNewCustomer(int $tid, string $mobile): bool {
    return (int)db_val("SELECT COUNT(*) FROM " . tbl('orders') . " WHERE tenant_id = :t AND RIGHT(customer_mobile,10) = :m AND status <> 'cancelled'",
        [':t' => $tid, ':m' => $mobile]) === 0;
}

// -----------------------------------------------------------------------------
// Happy hours
// -----------------------------------------------------------------------------

/** Rules running right now. */
function happyHoursActive(int $tid): array {
    static $cache = [];
    if (isset($cache[$tid])) return $cache[$tid];
    $cache[$tid] = [];
    if (!planHasFeature($tid, 'happy_hours')) return [];
    try {
        $rows = db_all('SELECT * FROM ' . tbl('happy_hours') . ' WHERE tenant_id = :t AND status = 1', [':t' => $tid]);
    } catch (Throwable $e) { return []; }
    $now = date('H:i:s'); $dow = (string)date('w'); $yday = (string)date('w', strtotime('-1 day'));
    foreach ($rows as $r) {
        $days = array_map('trim', explode(',', (string)$r['days']));
        $s = $r['start_time']; $e = $r['end_time'];
        $on = $e > $s ? (in_array($dow, $days, true) && $now >= $s && $now < $e)
                      : ((in_array($dow, $days, true) && $now >= $s) || (in_array($yday, $days, true) && $now < $e)); // past midnight
        if ($on) {
            $r['ids'] = array_values(array_filter(array_map('intval', explode(',', (string)$r['ref_ids']))));
            $cache[$tid][] = $r;
        }
    }
    return $cache[$tid];
}

/** Happy-hour price for one unit (variant/base price, before add-ons). */
function happyHourUnit(int $tid, array $item, float $unit): float {
    $best = $unit;
    foreach (happyHoursActive($tid) as $r) {
        if ($r['scope'] === 'items' && !in_array((int)$item['id'], $r['ids'], true)) continue;
        if ($r['scope'] === 'cats' && !in_array((int)$item['category_id'], $r['ids'], true)) continue;
        $p = $r['type'] === 'flat' ? max(0, $unit - (float)$r['value']) : $unit * (1 - min(100, (float)$r['value']) / 100);
        $best = min($best, round($p, 2));
    }
    return $best;
}

/** Text for the menu banner, e.g. "Happy Hours: 20% off till 6:00 PM". */
function happyHourBanner(int $tid): string {
    $r = happyHoursActive($tid)[0] ?? null;
    if (!$r) return '';
    return $r['name'] . ': ' . growthOfferText($r['type'], (float)$r['value']) . ' till ' . date('g:i A', strtotime($r['end_time']));
}

// -----------------------------------------------------------------------------
// Languages
// -----------------------------------------------------------------------------

/** Extra menu languages (besides English and Gujarati). */
function menuExtraLangs(): array {
    // v1.21: more languages (dish names via AI translation; screen words fall back to English).
    return ['hi' => 'हिन्दी', 'mr' => 'मराठी', 'ta' => 'தமிழ்', 'te' => 'తెలుగు', 'kn' => 'ಕನ್ನಡ', 'ml' => 'മലയാളം',
            'bn' => 'বাংলা', 'pa' => 'ਪੰਜਾਬੀ', 'or' => 'ଓଡ଼ିଆ', 'fr' => 'Français'];
}

/** Languages the restaurant shows: en, gu + chosen extras. */
function tenantMenuLangs(int $tid): array {
    $out = ['en' => 'English', 'gu' => 'ગુજરાતી'];
    $sel = array_filter(array_map('trim', explode(',', (string)tset($tid, 'menu_langs', ''))));
    foreach (menuExtraLangs() as $k => $v) { if (in_array($k, $sel, true)) $out[$k] = $v; }
    return $out;
}

// -----------------------------------------------------------------------------
// Menu extras for the public menu (r/index.php → template)
// -----------------------------------------------------------------------------

/**
 * Apply happy-hour prices + translations to the menu array (in place) and
 * return everything the Modern template needs for combos, upsell, dish info,
 * ratings, rewards and languages.
 */
function growthMenuExtras(int $tid, array &$menu, string $lang): array {
    $x = ['f' => [], 'combos' => [], 'upsell' => [], 'info' => [], 'ratings' => [], 'hh' => [], 'hh_banner' => '',
          'langs' => ['en' => 'English', 'gu' => 'ગુજરાતી'], 'stamp' => null, 'referral' => null, 'items' => []];
    $feat = fn($k) => planHasFeature($tid, $k);
    foreach (['combos', 'upsell', 'dish_info', 'item_reviews', 'my_orders', 'gift_cards', 'memberships', 'smart_search', 'happy_hours'] as $k) { $x['f'][$k] = $feat($k); }
    try {
        // Translations (Hindi / Marathi / Tamil …) overlay the English fields.
        if (isset(menuExtraLangs()[$lang])) {
            $tr = [];
            foreach (db_all('SELECT kind, ref_id, name, description FROM ' . tbl('menu_translations') . ' WHERE tenant_id = :t AND lang = :l', [':t' => $tid, ':l' => $lang]) as $r) {
                $tr[$r['kind'] . $r['ref_id']] = $r;
            }
            foreach ($menu['categories'] as &$c) {
                if (!empty($tr['cat' . $c['id']]['name'])) { $c['name'] = $tr['cat' . $c['id']]['name']; }
                foreach ($c['items'] as &$it) {
                    $it['name_orig'] = $it['name'];
                    $t = $tr['item' . $it['id']] ?? null;
                    if ($t && $t['name'] !== null && $t['name'] !== '') { $it['name'] = $t['name']; }
                    if ($t && $t['description'] !== null && $t['description'] !== '') { $it['description'] = $t['description']; }
                }
                unset($it);
            }
            unset($c);
        }
        $x['langs'] = tenantMenuLangs($tid);
    } catch (Throwable $e) { error_log('menu translations: ' . $e->getMessage()); }

    // Happy hours: show the reduced price (server charges the same).
    try {
        if (happyHoursActive($tid)) {
            foreach ($menu['categories'] as &$c) {
                foreach ($c['items'] as &$it) {
                    $base = ((float)$it['discount_price'] > 0) ? (float)$it['discount_price'] : (float)$it['price'];
                    $hp = happyHourUnit($tid, $it, $base);
                    if ($hp < $base) { $it['discount_price'] = $hp; $x['hh'][(int)$it['id']] = 1; }
                    foreach ($it['variants'] as &$v) { $v['price'] = happyHourUnit($tid, $it, (float)$v['price']); }
                    unset($v);
                }
                unset($it);
            }
            unset($c);
            $x['hh_banner'] = happyHourBanner($tid);
        }
    } catch (Throwable $e) { error_log('happy hours menu: ' . $e->getMessage()); }

    // Item index (id → name/price) for combos, upsell and the "My orders" sheet.
    foreach ($menu['categories'] as $c) {
        foreach ($c['items'] as $it) {
            $x['items'][(int)$it['id']] = ['id' => (int)$it['id'], 'name' => $it['name'], 'veg' => (int)$it['is_veg'], 'avail' => (int)$it['is_available'],
                'price' => (float)(((float)$it['discount_price'] > 0) ? $it['discount_price'] : $it['price']),
                'img' => !empty($it['image']) ? mediaUrl($it['image']) : '', 'hasopt' => (!empty($it['variants']) || !empty($it['addons'])) ? 1 : 0];
        }
    }

    try {
        if ($x['f']['combos']) {
            $combos = db_all('SELECT * FROM ' . tbl('combos') . ' WHERE tenant_id = :t AND status = 1 ORDER BY sort_order, id', [':t' => $tid]);
            foreach ($combos as $cb) {
                $slots = [];
                foreach (db_all('SELECT * FROM ' . tbl('combo_slots') . ' WHERE combo_id = :c ORDER BY sort_order, id', [':c' => $cb['id']]) as $s) {
                    $opts = [];
                    foreach (array_filter(array_map('intval', explode(',', (string)$s['item_ids']))) as $iid) {
                        if (isset($x['items'][$iid]) && $x['items'][$iid]['avail']) { $opts[] = ['id' => $iid, 'name' => $x['items'][$iid]['name'], 'veg' => $x['items'][$iid]['veg']]; }
                    }
                    if (!$opts) { $slots = null; break; }       // a slot with nothing available hides the combo
                    $slots[] = ['title' => $s['title'], 'items' => $opts];
                }
                if (!$slots) continue;
                $worth = 0.0;
                foreach ($slots as $s) { $worth += max(array_map(fn($o) => $x['items'][$o['id']]['price'], $s['items'])); }
                $x['combos'][] = ['id' => (int)$cb['id'], 'name' => $cb['name'], 'description' => (string)$cb['description'],
                    'image' => $cb['image'] ? mediaUrl($cb['image']) : '', 'price' => (float)$cb['price'], 'worth' => round($worth, 2), 'slots' => $slots];
            }
        }
    } catch (Throwable $e) { error_log('combos menu: ' . $e->getMessage()); }

    try {
        if ($x['f']['upsell']) {
            foreach (db_all('SELECT item_id, suggest_id FROM ' . tbl('item_upsells') . ' WHERE tenant_id = :t', [':t' => $tid]) as $u) {
                if (isset($x['items'][(int)$u['suggest_id']])) { $x['upsell'][(int)$u['item_id']][] = (int)$u['suggest_id']; }
            }
            if (tset($tid, 'upsell_auto', '1') === '1') {
                // "Often ordered together" from the last 90 days for items without a manual pick.
                $pairs = db_all("SELECT a.item_id a, b.item_id b, COUNT(*) n FROM " . tbl('order_items') . " a
                                 JOIN " . tbl('order_items') . " b ON b.order_id = a.order_id AND b.item_id <> a.item_id
                                 JOIN " . tbl('orders') . " o ON o.id = a.order_id
                                 WHERE o.tenant_id = :t AND o.created_at >= NOW() - INTERVAL 90 DAY AND o.status <> 'cancelled'
                                 GROUP BY a.item_id, b.item_id HAVING n >= 2 ORDER BY n DESC LIMIT 600", [':t' => $tid]);
                $auto = [];
                foreach ($pairs as $p) {
                    $a = (int)$p['a']; $b = (int)$p['b'];
                    if (isset($x['upsell'][$a]) || !isset($x['items'][$b]) || !$x['items'][$b]['avail']) continue;
                    if (count($auto[$a] ?? []) < 3) { $auto[$a][] = $b; }
                }
                $x['upsell'] += $auto;
            }
        }
    } catch (Throwable $e) { error_log('upsell menu: ' . $e->getMessage()); }

    try {
        if ($x['f']['dish_info']) {
            foreach (db_all('SELECT * FROM ' . tbl('item_extras') . ' WHERE tenant_id = :t', [':t' => $tid]) as $r) {
                $x['info'][(int)$r['item_id']] = ['cal' => $r['calories'] !== null ? (int)$r['calories'] : null,
                    'allergens' => array_values(array_filter(array_map('trim', explode(',', (string)$r['allergens'])))),
                    'video' => (string)$r['video_url'], 'spice' => (int)$r['spice_choice'], 'serves' => (string)$r['serves']];
            }
        }
    } catch (Throwable $e) { error_log('dish info menu: ' . $e->getMessage()); }

    try {
        if ($x['f']['item_reviews']) {
            $min = max(1, (int)tset($tid, 'rv_min_count', '1'));
            foreach (db_all('SELECT item_id, ROUND(AVG(rating),1) avg, COUNT(*) n FROM ' . tbl('item_reviews') . ' WHERE tenant_id = :t AND is_visible = 1 GROUP BY item_id', [':t' => $tid]) as $r) {
                if ((int)$r['n'] >= $min) { $x['ratings'][(int)$r['item_id']] = [(float)$r['avg'], (int)$r['n']]; }
            }
        }
    } catch (Throwable $e) { error_log('ratings menu: ' . $e->getMessage()); }

    try {
        $st = stampConfig($tid);
        if ($st['enabled']) { $x['stamp'] = ['target' => $st['target'], 'title' => $st['title']]; }
        $rf = referralConfig($tid);
        if ($rf['enabled']) { $x['referral'] = ['friend_text' => $rf['friend_text']]; }
    } catch (Throwable $e) { }
    return $x;
}

// -----------------------------------------------------------------------------
// Ordering hooks (api/order.php, api/pos.php)
// -----------------------------------------------------------------------------

/** Unit price for an order line after happy hours (base or variant price). */
function growthLineUnit(int $tid, array $item, float $unit): float {
    try { return happyHourUnit($tid, $item, $unit); } catch (Throwable $e) { return $unit; }
}

/** "Spice: Medium" note when the dish offers a spice choice. */
function growthSpiceNote(int $tid, int $itemId, string $spice): string {
    $ok = ['Mild', 'Medium', 'Spicy', 'Extra spicy'];
    if (!in_array($spice, $ok, true) || !planHasFeature($tid, 'dish_info')) return '';
    try {
        return (int)db_val('SELECT spice_choice FROM ' . tbl('item_extras') . ' WHERE item_id = :i AND tenant_id = :t', [':i' => $itemId, ':t' => $tid]) === 1
            ? 'Spice: ' . $spice : '';
    } catch (Throwable $e) { return ''; }
}

/**
 * Turn a combo cart line {combo_id, picks:[item ids], qty} into an order line.
 * The first pick is the line's item; the others ride in addons_json (price 0)
 * so the kitchen sees them and stock is taken for every pick.
 */
function growthComboLine(int $tid, array $ci): array {
    if (!planHasFeature($tid, 'combos')) { jsonError('Combos are not available right now.'); }
    $cb = db_one('SELECT * FROM ' . tbl('combos') . ' WHERE id = :i AND tenant_id = :t AND status = 1', [':i' => (int)$ci['combo_id'], ':t' => $tid]);
    if (!$cb) { jsonError('That combo is no longer available.'); }
    $slots = db_all('SELECT * FROM ' . tbl('combo_slots') . ' WHERE combo_id = :c ORDER BY sort_order, id', [':c' => $cb['id']]);
    $picks = array_values(array_map('intval', (array)($ci['picks'] ?? [])));
    if (count($picks) !== count($slots)) { jsonError('Please choose every part of the combo "' . $cb['name'] . '".'); }
    $names = []; $extra = [];
    foreach ($slots as $k => $s) {
        $allowed = array_map('intval', explode(',', (string)$s['item_ids']));
        if (!in_array($picks[$k], $allowed, true)) { jsonError('Please choose again for "' . $s['title'] . '".'); }
        $it = db_one('SELECT id, name, is_available FROM ' . tbl('items') . ' WHERE id = :i AND tenant_id = :t AND status = 1', [':i' => $picks[$k], ':t' => $tid]);
        if (!$it || !(int)$it['is_available']) { jsonError('A dish in "' . $cb['name'] . '" is sold out. Please choose another.'); }
        $names[] = $it['name'];
        if ($k > 0) { $extra[] = ['name' => $it['name'], 'price' => 0, 'combo_pick' => (int)$it['id']]; }
    }
    $qty = max(1, min(99, (int)($ci['qty'] ?? 1)));
    $unit = round((float)$cb['price'], 2);
    $note = mb_substr(trim((string)($ci['notes'] ?? '')), 0, 200);
    return ['item_id' => $picks[0], 'item_name' => '🍱 ' . $cb['name'], 'variant_label' => mb_substr(implode(' + ', $names), 0, 100),
            'addons_json' => $extra ? json_encode($extra, JSON_UNESCAPED_UNICODE) : null,
            'qty' => $qty, 'price' => $unit, 'total' => round($unit * $qty, 2), 'notes' => $note !== '' ? $note : null];
}

/**
 * Rewards at checkout: referral discount, membership units, stamp reward.
 * Returns the discount plus what to record once the order exists.
 */
function growthCheckout(int $tid, array $body, array $lines, float $subtotal, string $custMobile): array {
    $res = ['discount' => 0.0, 'mem' => [], 'stamp' => 0, 'stamp_value' => 0.0, 'ref' => null, 'notes' => []];
    $mobile = growthMobile($custMobile);
    try {
        $verified = $mobile !== '' && dinerFromToken($tid, (string)($body['diner_token'] ?? '')) === $mobile;
        // Membership: use pack units for matching dishes in the cart.
        if ($verified && !empty($body['use_membership']) && planHasFeature($tid, 'memberships')) {
            foreach (memActiveSubs($tid, $mobile) as $s) {
                $can = memUsableToday($s);
                if ($can <= 0 || !$s['item_id']) continue;
                foreach ($lines as $ln) {
                    if ((int)$ln['item_id'] !== (int)$s['item_id'] || $can <= 0 || strpos((string)$ln['item_name'], '🍱') === 0) continue;
                    $u = min($can, (int)$ln['qty']);
                    $val = round((float)$ln['price'] * $u, 2);
                    $res['mem'][] = ['sub' => (int)$s['id'], 'units' => $u, 'value' => $val];
                    $res['discount'] += $val; $can -= $u;
                    $res['notes'][] = $s['plan_name'] . ': ' . $u . ' used';
                }
            }
        }
        // Stamp card reward.
        if ($verified && !empty($body['use_stamp'])) {
            $st = stampConfig($tid);
            if ($st['enabled'] && stampBalance($tid, $mobile) >= $st['target']) {
                $val = 0.0;
                if ($st['reward_type'] === 'item') {
                    foreach ($lines as $ln) { if ((int)$ln['item_id'] === $st['reward_item'] && strpos((string)$ln['item_name'], '🍱') !== 0) { $val = (float)$ln['price']; break; } }
                } else { $val = $st['reward_value']; }
                $val = round(min($val, max(0, $subtotal - $res['discount'])), 2);
                if ($val > 0) { $res['stamp'] = $st['target']; $res['stamp_value'] = $val; $res['discount'] += $val; $res['notes'][] = 'Stamp card reward'; }
            }
        }
        // Friend's referral code (new customers only).
        $code = trim((string)($body['ref_code'] ?? ''));
        if ($code !== '' && $mobile !== '') {
            $rf = referralConfig($tid);
            $refMobile = referralByCode($tid, $code);
            if ($rf['enabled'] && $refMobile !== '' && $refMobile !== $mobile && $subtotal >= $rf['min_order'] && growthIsNewCustomer($tid, $mobile)
                && !db_val('SELECT id FROM ' . tbl('diner_referrals') . ' WHERE tenant_id = :t AND friend_mobile = :m', [':t' => $tid, ':m' => $mobile])) {
                $val = $rf['friend_type'] === 'percent' ? round($subtotal * min(100, $rf['friend_value']) / 100, 2) : $rf['friend_value'];
                $val = round(min($val, max(0, $subtotal - $res['discount'])), 2);
                if ($val > 0) { $res['ref'] = ['referrer' => $refMobile, 'value' => $val]; $res['discount'] += $val; $res['notes'][] = 'Friend referral'; }
            }
        }
    } catch (Throwable $e) { error_log('growthCheckout: ' . $e->getMessage()); $res = ['discount' => 0.0, 'mem' => [], 'stamp' => 0, 'stamp_value' => 0.0, 'ref' => null, 'notes' => []]; }
    $res['discount'] = round($res['discount'], 2);
    return $res;
}

/**
 * After the order row exists: record rewards, gift-card payment, profile.
 * Returns ['gift_used' => x, 'due' => amount still to pay].
 */
function growthAfterPlace(int $orderId, int $tid, array $gr, float $total, string $custMobile, string $custName, array $body, string $orderNo): array {
    $out = ['gift_used' => 0.0, 'due' => $total];
    $mobile = growthMobile($custMobile);
    try {
        foreach ($gr['mem'] as $m) { memUse($tid, $m['sub'], $m['units'], $orderId, $m['value'], 'Order ' . $orderNo); }
        if ($gr['stamp'] > 0 && $mobile !== '') {
            db_insert('stamp_ledger', ['tenant_id' => $tid, 'mobile' => $mobile, 'stamps' => -$gr['stamp'], 'kind' => 'redeem', 'order_id' => $orderId, 'note' => 'Reward on ' . $orderNo]);
        }
        if ($gr['ref'] && $mobile !== '') {
            db_insert('diner_referrals', ['tenant_id' => $tid, 'referrer_mobile' => $gr['ref']['referrer'], 'friend_mobile' => $mobile,
                'friend_name' => mb_substr($custName, 0, 120), 'order_id' => $orderId, 'friend_discount' => $gr['ref']['value'], 'status' => 'pending']);
        }
        if ($gr['notes']) {
            $old = (string)db_val('SELECT notes FROM ' . tbl('orders') . ' WHERE id = :i', [':i' => $orderId]);
            db_update('orders', ['notes' => mb_substr(trim($old . ($old !== '' ? ' · ' : '') . implode(', ', $gr['notes'])), 0, 255)], ['id' => $orderId]);
        }
    } catch (Throwable $e) { error_log('growthAfterPlace rewards: ' . $e->getMessage()); }

    // Gift card pays (part of) the bill.
    try {
        $code = trim((string)($body['gift_code'] ?? ''));
        if ($code !== '' && $total > 0 && planHasFeature($tid, 'gift_cards')) {
            $card = giftCardByCode($tid, $code);
            if ($card) {
                $used = giftCardRedeem($tid, $card, $total, $orderId, 'Order ' . $orderNo);
                if ($used > 0) {
                    db_insert('order_payments', ['order_id' => $orderId, 'tenant_id' => $tid, 'mode' => 'giftcard', 'amount' => $used, 'ref' => $card['code']]);
                    $out['gift_used'] = $used; $out['due'] = round($total - $used, 2);
                    if ($out['due'] <= 0.009) { db_update('orders', ['payment_status' => 'paid', 'payment_mode' => 'giftcard'], ['id' => $orderId]); }
                }
            }
        }
    } catch (Throwable $e) { error_log('growthAfterPlace gift: ' . $e->getMessage()); }

    // Birthday / anniversary typed at checkout.
    try {
        if ($mobile !== '') {
            $extra = [];
            foreach (['birthday', 'anniversary'] as $k) { if (!empty($body[$k]) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$body[$k])) { $extra[$k] = $body[$k]; } }
            custProfileTouch($tid, $mobile, $custName, $extra);
        }
    } catch (Throwable $e) { }
    return $out;
}

/** Stamps, referral rewards and reversals when an order finishes or is cancelled. */
function growthAfterStatus(int $orderId, int $tid, string $status): void {
    if (!in_array($status, ['completed', 'cancelled'], true)) return;
    try {
        $o = db_one('SELECT * FROM ' . tbl('orders') . ' WHERE id = :i AND tenant_id = :t', [':i' => $orderId, ':t' => $tid]);
        if (!$o) return;
        $mobile = growthMobile((string)$o['customer_mobile']);
        if ($status === 'completed') {
            $st = stampConfig($tid);
            if ($st['enabled'] && $mobile !== '' && (float)$o['subtotal'] >= $st['min_order']
                && !db_val("SELECT id FROM " . tbl('stamp_ledger') . " WHERE order_id = :o AND kind = 'earn'", [':o' => $orderId])) {
                db_insert('stamp_ledger', ['tenant_id' => $tid, 'mobile' => $mobile, 'stamps' => 1, 'kind' => 'earn', 'order_id' => $orderId, 'note' => 'Order ' . $o['order_no']]);
                $bal = stampBalance($tid, $mobile);
                if ($bal === $st['target'] && tset($tid, 'st_notify', '1') === '1') {
                    $t = growthTenant($tid);
                    sendWhatsApp($mobile, "🎉 You've collected {$bal} stamps at " . ($t['restaurant_name'] ?? '') . "! Your reward: " . $st['reward_text']
                        . ".\nUse it on your next order: " . publicMenuUrl($t['slug'] ?? ''), null, $tid, 'auto_msg');
                }
            }
            $ref = db_one("SELECT * FROM " . tbl('diner_referrals') . " WHERE order_id = :o AND status = 'pending'", [':o' => $orderId]);
            if ($ref) {
                $rf = referralConfig($tid); $note = '';
                if ($rf['reward_type'] === 'points' && loyaltyConfig($tid)['enabled']) {
                    loyaltyAdd($tid, $ref['referrer_mobile'], (int)$rf['reward_value'], 'earn', $orderId, 'Referral reward');
                    $note = (int)$rf['reward_value'] . ' points';
                } else {
                    $code = growthMakeCoupon($tid, 'REF', 'flat', $rf['reward_value'], 30);
                    $note = 'Coupon ' . $code;
                    $t = growthTenant($tid);
                    if ($code !== '') {
                        sendWhatsApp($ref['referrer_mobile'], "🎁 Thank you! Your friend " . ($ref['friend_name'] ?: '') . " just ordered at " . ($t['restaurant_name'] ?? '')
                            . ".\nHere is your reward coupon: *{$code}* (₹" . rtrim(rtrim(number_format($rf['reward_value'], 2), '0'), '.') . " off, valid 30 days)\n" . publicMenuUrl($t['slug'] ?? ''), null, $tid, 'auto_msg');
                    }
                }
                db_update('diner_referrals', ['status' => 'rewarded', 'reward_note' => $note], ['id' => $ref['id']]);
            }
        } else { // cancelled → give back what the order used
            foreach (db_all('SELECT * FROM ' . tbl('gift_card_txns') . ' WHERE order_id = :o AND tenant_id = :t AND amount < 0', [':o' => $orderId, ':t' => $tid]) as $g) {
                db_query('UPDATE ' . tbl('gift_cards') . ' SET balance = balance + :a WHERE id = :i', [':a' => -(float)$g['amount'], ':i' => $g['card_id']]);
                db_insert('gift_card_txns', ['tenant_id' => $tid, 'card_id' => $g['card_id'], 'order_id' => $orderId, 'amount' => -(float)$g['amount'], 'note' => 'Refund: order cancelled']);
            }
            db_query("DELETE FROM " . tbl('order_payments') . " WHERE order_id = :o AND mode = 'giftcard'", [':o' => $orderId]);
            foreach (db_all('SELECT * FROM ' . tbl('mem_usage') . ' WHERE order_id = :o AND tenant_id = :t AND units > 0', [':o' => $orderId, ':t' => $tid]) as $u) {
                db_query('UPDATE ' . tbl('mem_subs') . ' SET units_left = units_left + :u WHERE id = :i', [':u' => (int)$u['units'], ':i' => $u['sub_id']]);
                db_insert('mem_usage', ['tenant_id' => $tid, 'sub_id' => $u['sub_id'], 'order_id' => $orderId, 'units' => -(int)$u['units'], 'value' => -(float)$u['value'], 'note' => 'Returned: order cancelled']);
            }
            $sum = (int)db_val('SELECT COALESCE(SUM(stamps),0) FROM ' . tbl('stamp_ledger') . ' WHERE order_id = :o AND tenant_id = :t', [':o' => $orderId, ':t' => $tid]);
            if ($sum !== 0 && $mobile !== '') {
                db_insert('stamp_ledger', ['tenant_id' => $tid, 'mobile' => $mobile, 'stamps' => -$sum, 'kind' => 'adjust', 'order_id' => $orderId, 'note' => 'Order cancelled']);
            }
            db_query("UPDATE " . tbl('diner_referrals') . " SET status = 'cancelled' WHERE order_id = :o AND status = 'pending'", [':o' => $orderId]);
        }
    } catch (Throwable $e) { error_log('growthAfterStatus: ' . $e->getMessage()); }
}

// -----------------------------------------------------------------------------
// WhatsApp bot (inbound keywords on the platform number)
// -----------------------------------------------------------------------------

/**
 * Extra bot keywords. Returns true when the message was answered.
 *   MENU <code> / ORDER <code>  → menu + ordering link of that restaurant
 *   OFFERS [code], TIMING [code], LOCATION [code], TRACK
 *   STOP / START                → opt out of / back into offers
 * <code> is the restaurant's menu link name (slug); without it the last
 * restaurant this number ordered from is used.
 */
function growthBotReply(string $formatted, string $message): bool {
    $msg = trim(preg_replace('/\s+/', ' ', $message));
    if ($msg === '' || mb_strlen($msg) > 120) return false;
    $parts = explode(' ', $msg, 2);
    $cmd = strtoupper($parts[0]); $arg = strtolower(trim($parts[1] ?? ''));
    $map = ['MENU' => 'menu', 'ORDER' => 'menu', 'મેનુ' => 'menu', 'मेनू' => 'menu', 'OFFERS' => 'offers', 'OFFER' => 'offers',
            'TIMING' => 'timing', 'TIME' => 'timing', 'HOURS' => 'timing', 'LOCATION' => 'location', 'ADDRESS' => 'location',
            'TRACK' => 'track', 'STOP' => 'stop', 'START' => 'start'];
    $what = $map[$cmd] ?? null;
    if (!$what) return false;
    if ($what === 'menu' && $arg === '' && $cmd === 'MENU') return false;     // plain MENU keeps the old reply
    $last10 = substr(preg_replace('/\D/', '', $formatted), -10);
    $t = null;
    if ($arg !== '') { $t = db_one('SELECT * FROM ' . tbl('tenants') . ' WHERE slug = :s', [':s' => preg_replace('/[^a-z0-9-]/', '', $arg)]); }
    if (!$t) {
        $tidLast = db_val('SELECT tenant_id FROM ' . tbl('orders') . ' WHERE RIGHT(customer_mobile,10) = :m ORDER BY id DESC LIMIT 1', [':m' => $last10]);
        if ($tidLast) { $t = db_one('SELECT * FROM ' . tbl('tenants') . ' WHERE id = :i', [':i' => $tidLast]); }
    }
    if ($what === 'stop' || $what === 'start') {
        try {
            $tids = array_column(db_all('SELECT DISTINCT tenant_id FROM ' . tbl('orders') . ' WHERE RIGHT(customer_mobile,10) = :m', [':m' => $last10]), 'tenant_id');
            foreach ($tids as $tid) { custProfileTouch((int)$tid, $last10, null, ['opt_out' => $what === 'stop']); }
        } catch (Throwable $e) { }
        sendWhatsApp($formatted, $what === 'stop' ? "You will not get offers from these restaurants any more. Reply START to receive them again."
            : "Welcome back! You will receive offers again. Reply STOP any time to stop.", null, null, 'inbound_reply', true);
        return true;
    }
    if (!$t || $t['status'] !== 'active' || !planHasFeature((int)$t['id'], 'whatsapp_bot')) {
        sendWhatsApp($formatted, "Please send the restaurant's code, for example: MENU restaurant-name (it is written on the table QR / standee).", null, null, 'inbound_reply', true);
        return true;
    }
    $tid = (int)$t['id']; $url = publicMenuUrl($t['slug']);
    switch ($what) {
        case 'menu':
            $txt = "📖 *" . $t['restaurant_name'] . "*\nSee the menu and order here 👉 " . $url
                 . ($t['ordering_mode'] === 'direct' ? "\n\nTap ADD on the dishes you like, then Place Order. You will get a live tracking link." : '');
            break;
        case 'offers':
            $rows = db_all("SELECT code, type, value, min_order FROM " . tbl('coupons') . " WHERE tenant_id = :t AND status = 1 AND (expiry_date IS NULL OR expiry_date >= CURDATE())
                            AND (usage_limit = 0 OR used_count < usage_limit) AND usage_limit <> 1 ORDER BY id DESC LIMIT 5", [':t' => $tid]);
            $txt = $rows ? "🎁 *Offers at " . $t['restaurant_name'] . "*\n" . implode("\n", array_map(fn($c) => '• *' . $c['code'] . '* — ' . growthOfferText($c['type'], (float)$c['value'])
                    . ((float)$c['min_order'] > 0 ? ' on orders above ₹' . (float)$c['min_order'] : ''), $rows)) . "\n\nOrder: " . $url
                 : "No running offers at " . $t['restaurant_name'] . " right now. Menu: " . $url;
            break;
        case 'timing':
            $txt = "🕐 " . $t['restaurant_name'] . " is open " . ($t['opening_time'] ? date('g:i A', strtotime($t['opening_time'])) . ' – ' . date('g:i A', strtotime($t['closing_time'])) : 'every day')
                 . "\nMenu: " . $url;
            break;
        case 'location':
            $txt = "📍 " . $t['restaurant_name'] . "\n" . trim(($t['address'] ?? '') . ' ' . ($t['city'] ?? '')) . ($t['maps_url'] ? "\nMap: " . $t['maps_url'] : '');
            break;
        default: // track
            $o = db_one('SELECT id, order_no, status FROM ' . tbl('orders') . ' WHERE tenant_id = :t AND RIGHT(customer_mobile,10) = :m ORDER BY id DESC LIMIT 1', [':t' => $tid, ':m' => $last10]);
            $txt = $o ? "Order " . $o['order_no'] . ": " . strtoupper($o['status']) . "\nTrack live: " . orderTrackUrl((int)$o['id'], $tid) : "No recent order found for your number.";
    }
    sendWhatsApp($formatted, waWithFooter($txt, 'customer', $tid), null, $tid, 'inbound_reply', true);
    return true;
}

/** wa.me link customers tap to get the menu from the bot ('' when the admin has not set the bot number). */
function waBotLink(string $slug, string $word = 'MENU'): string {
    $n = trim((string)getSetting('wa_bot_number', ''));
    return $n !== '' ? waMeUrl($n, $word . ' ' . $slug) : '';
}
