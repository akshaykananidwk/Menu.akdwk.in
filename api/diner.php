<?php
/**
 * Diner API (PUBLIC, tenant by ?slug=) — v1.19 growth pack.
 *   POST otp_send    {slug, mobile}               WhatsApp code for "My orders"
 *   POST otp_verify  {slug, mobile, otp}          → token (90 days on this phone)
 *   GET  me          {slug, token}                orders, favourites, stamps, packs, referral, profile
 *   POST profile     {slug, token, name, birthday, anniversary, opt_out}
 *   POST logout      {slug, token}
 *   GET  gift_check  {slug, code}                 gift card balance
 *   GET  ref_check   {slug, code}                 friend's referral code
 *   GET  reviews     {slug, item_id}              latest dish reviews
 *   GET  order_items {t}                          dishes of an order (rating page)
 *   POST review      {t, rating?, comment?, dishes:[{item_id, rating, comment}]}
 * Contract: JSON {status,message,data}.
 */
require_once dirname(__DIR__) . '/config/config.php';
header('Content-Type: application/json; charset=utf-8');

$action = $_GET['action'] ?? '';

/** JSON body merged over $_POST/$_GET. */
function dnBody(): array {
    $raw = file_get_contents('php://input');
    $j = ($raw !== '' && $raw !== false) ? json_decode($raw, true) : null;
    return array_merge($_GET, $_POST, is_array($j) ? $j : []);
}
function dnTenant(array $b): array {
    $slug = trim((string)($b['slug'] ?? ''));
    $t = $slug !== '' ? db_one('SELECT * FROM ' . tbl('tenants') . ' WHERE slug = :s', [':s' => $slug]) : null;
    if (!$t || $t['status'] !== 'active') { jsonError('Restaurant not found.', 404); }
    return $t;
}
/** Order + tenant from a tracking token (rating page). */
function dnOrderByToken(string $tok): array {
    $tok = preg_replace('/[^a-f0-9]/', '', $tok);
    $m = $tok !== '' ? db_one('SELECT order_id, tenant_id FROM ' . tbl('order_meta') . ' WHERE track_token = :t', [':t' => $tok]) : null;
    if (!$m) { jsonError('Order not found.', 404); }
    $o = db_one('SELECT * FROM ' . tbl('orders') . ' WHERE id = :i AND tenant_id = :t', [':i' => $m['order_id'], ':t' => $m['tenant_id']]);
    if (!$o) { jsonError('Order not found.', 404); }
    return $o;
}

try {
    $b = dnBody();

    if ($action === 'otp_send') {
        $t = dnTenant($b); $tid = (int)$t['id'];
        if (!planHasFeature($tid, 'my_orders')) { jsonError('Not available.', 403); }
        $mobile = growthMobile((string)($b['mobile'] ?? ''));
        if ($mobile === '') { jsonError('Please enter a valid 10-digit mobile number.'); }
        $since = otpSecondsSinceLast($mobile, 'diner');
        if ($since !== null && $since < 30) { jsonError('Please wait ' . (30 - $since) . 's before asking for another code.', 429); }
        $recent = (int)db_val("SELECT COUNT(*) FROM " . tbl('otp_verifications') . " WHERE mobile = :m AND purpose = 'diner' AND created_at > NOW() - INTERVAL 10 MINUTE", [':m' => $mobile]);
        if ($recent >= 3) { jsonError('Too many codes requested. Please try again in a few minutes.', 429); }
        generateOtp($mobile, 'diner');
        jsonSuccess('A 6-digit code has been sent to your WhatsApp.');
    }

    if ($action === 'otp_verify') {
        $t = dnTenant($b); $tid = (int)$t['id'];
        if (!planHasFeature($tid, 'my_orders')) { jsonError('Not available.', 403); }
        $mobile = growthMobile((string)($b['mobile'] ?? ''));
        if ($mobile === '' || !verifyOtp($mobile, trim((string)($b['otp'] ?? '')), 'diner')) { jsonError('Wrong or expired code. Please try again.'); }
        jsonSuccess('Verified.', ['token' => dinerSessionCreate($tid, $mobile), 'mobile' => $mobile]);
    }

    if ($action === 'me' || $action === 'profile' || $action === 'logout') {
        $t = dnTenant($b); $tid = (int)$t['id'];
        $mobile = dinerFromToken($tid, (string)($b['token'] ?? ''));
        if ($mobile === '') { jsonError('Please verify your mobile number again.', 401, ['relogin' => true]); }

        if ($action === 'logout') {
            db_query('DELETE FROM ' . tbl('diner_sessions') . ' WHERE token_hash = :h', [':h' => hash('sha256', preg_replace('/[^a-f0-9]/', '', (string)$b['token']))]);
            jsonSuccess('Logged out.');
        }
        if ($action === 'profile') {
            $extra = ['opt_out' => !empty($b['opt_out'])];
            foreach (['birthday', 'anniversary'] as $k) { if (array_key_exists($k, $b)) { $extra[$k] = (string)$b[$k]; } }
            custProfileTouch($tid, $mobile, isset($b['name']) ? (string)$b['name'] : null, $extra);
            jsonSuccess('Saved. Thank you!');
        }

        $orders = db_all("SELECT id, order_no, created_at, total, status FROM " . tbl('orders') . " WHERE tenant_id = :t AND RIGHT(customer_mobile,10) = :m
                          ORDER BY id DESC LIMIT 8", [':t' => $tid, ':m' => $mobile]);
        $ids = array_map(fn($o) => (int)$o['id'], $orders);
        $byOrder = [];
        if ($ids) {
            foreach (db_all('SELECT order_id, item_id, item_name, variant_label, addons_json, qty, notes FROM ' . tbl('order_items') . ' WHERE order_id IN (' . implode(',', $ids) . ') ORDER BY id') as $it) {
                $byOrder[(int)$it['order_id']][] = $it;
            }
        }
        foreach ($orders as &$o) { $o['items'] = $byOrder[(int)$o['id']] ?? []; }
        unset($o);
        $fav = db_all("SELECT oi.item_id, SUM(oi.qty) q FROM " . tbl('order_items') . " oi JOIN " . tbl('orders') . " o ON o.id = oi.order_id
                       WHERE o.tenant_id = :t AND RIGHT(o.customer_mobile,10) = :m AND o.status <> 'cancelled' AND oi.item_name NOT LIKE :c
                       GROUP BY oi.item_id ORDER BY q DESC LIMIT 6", [':t' => $tid, ':m' => $mobile, ':c' => '🍱%']);
        $st = stampConfig($tid);
        $rf = referralConfig($tid);
        $prof = db_one('SELECT name, birthday, anniversary, opt_out FROM ' . tbl('cust_profiles') . ' WHERE tenant_id = :t AND mobile = :m', [':t' => $tid, ':m' => $mobile]) ?: [];
        $packs = array_map(fn($s) => ['id' => (int)$s['id'], 'plan' => $s['plan_name'], 'item_id' => (int)$s['item_id'], 'item' => $s['item_name'],
            'left' => (int)$s['units_left'], 'today' => memUsableToday($s), 'expires_on' => $s['expires_on']], planHasFeature($tid, 'memberships') ? memActiveSubs($tid, $mobile) : []);
        $gifts = planHasFeature($tid, 'gift_cards') ? db_all('SELECT code, balance, expires_on FROM ' . tbl('gift_cards') . ' WHERE tenant_id = :t AND to_mobile = :m AND status = 1 AND balance > 0 AND (expires_on IS NULL OR expires_on >= CURDATE())', [':t' => $tid, ':m' => $mobile]) : [];
        $loy = loyaltyConfig($tid);
        jsonSuccess('', [
            'mobile' => $mobile, 'orders' => $orders, 'favourites' => array_map(fn($f) => (int)$f['item_id'], $fav),
            'stamps' => $st['enabled'] ? ['balance' => stampBalance($tid, $mobile), 'target' => $st['target'], 'title' => $st['title'], 'reward' => $st['reward_text']] : null,
            'packs' => $packs, 'gifts' => $gifts,
            'points' => $loy['enabled'] ? loyaltyBalance($tid, $mobile) : null,
            'referral' => $rf['enabled'] ? ['code' => referralCodeFor($tid, $mobile), 'link' => publicMenuUrl($t['slug']) . '?ref=' . referralCodeFor($tid, $mobile),
                                            'friend_text' => $rf['friend_text'], 'reward_text' => $rf['reward_text']] : null,
            'profile' => ['name' => $prof['name'] ?? '', 'birthday' => $prof['birthday'] ?? '', 'anniversary' => $prof['anniversary'] ?? '', 'opt_out' => (int)($prof['opt_out'] ?? 0)],
        ]);
    }

    if ($action === 'gift_check') {
        $t = dnTenant($b); $tid = (int)$t['id'];
        if (!planHasFeature($tid, 'gift_cards')) { jsonError('Gift cards are not available here.', 403); }
        $g = giftCardByCode($tid, (string)($b['code'] ?? ''));
        if (!$g || (float)$g['balance'] <= 0) { jsonError('Gift card not found, used up or expired.'); }
        jsonSuccess('Gift card balance: ' . money($g['balance']), ['code' => $g['code'], 'balance' => (float)$g['balance'], 'expires_on' => $g['expires_on']]);
    }

    if ($action === 'ref_check') {
        $t = dnTenant($b); $tid = (int)$t['id'];
        $rf = referralConfig($tid);
        if (!$rf['enabled'] || referralByCode($tid, (string)($b['code'] ?? '')) === '') { jsonError('This invite code is not valid.'); }
        jsonSuccess('Invite applied: ' . $rf['friend_text'] . '.', ['friend_text' => $rf['friend_text'], 'min_order' => $rf['min_order']]);
    }

    if ($action === 'reviews') {
        $t = dnTenant($b); $tid = (int)$t['id'];
        if (!planHasFeature($tid, 'item_reviews')) { jsonSuccess('', ['reviews' => []]); }
        $rows = db_all('SELECT name, rating, comment, created_at FROM ' . tbl('item_reviews') . ' WHERE tenant_id = :t AND item_id = :i AND is_visible = 1 ORDER BY id DESC LIMIT 20',
            [':t' => $tid, ':i' => (int)($b['item_id'] ?? 0)]);
        foreach ($rows as &$r) { $r['name'] = trim(explode(' ', trim((string)$r['name']))[0] ?? '') ?: 'Guest'; $r['created_at'] = substr($r['created_at'], 0, 10); }
        unset($r);
        jsonSuccess('', ['reviews' => $rows]);
    }

    if ($action === 'order_items') {
        $o = dnOrderByToken((string)($b['t'] ?? ''));
        $items = db_all("SELECT item_id, MAX(item_name) item_name FROM " . tbl('order_items') . " WHERE order_id = :o AND item_id IS NOT NULL GROUP BY item_id", [':o' => $o['id']]);
        $done = array_map('intval', array_column(db_all('SELECT item_id FROM ' . tbl('item_reviews') . ' WHERE order_id = :o', [':o' => $o['id']]), 'item_id'));
        jsonSuccess('', ['order_no' => $o['order_no'], 'items' => $items, 'rated' => $done,
            'feedback_done' => (bool)db_val('SELECT id FROM ' . tbl('feedback') . ' WHERE order_id = :o', [':o' => $o['id']])]);
    }

    if ($action === 'review') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { jsonError('POST required.', 405); }
        $o = dnOrderByToken((string)($b['t'] ?? ''));
        $tid = (int)$o['tenant_id']; $t = growthTenant($tid);
        if ($o['status'] === 'cancelled') { jsonError('This order was cancelled.'); }
        $saved = 0;
        if (planHasFeature($tid, 'item_reviews')) {
            $inOrder = array_map('intval', array_column(db_all('SELECT DISTINCT item_id FROM ' . tbl('order_items') . ' WHERE order_id = :o', [':o' => $o['id']]), 'item_id'));
            foreach ((array)($b['dishes'] ?? []) as $d) {
                $iid = (int)($d['item_id'] ?? 0); $rt = (int)($d['rating'] ?? 0);
                if (!in_array($iid, $inOrder, true) || $rt < 1 || $rt > 5) continue;
                try {
                    db_insert('item_reviews', ['tenant_id' => $tid, 'item_id' => $iid, 'order_id' => $o['id'], 'name' => mb_substr((string)$o['customer_name'], 0, 120),
                        'rating' => $rt, 'comment' => mb_substr(trim((string)($d['comment'] ?? '')), 0, 500) ?: null,
                        'is_visible' => tset($tid, 'rv_auto_show', '1') === '1' ? 1 : 0]);
                    $saved++;
                } catch (Throwable $e) { /* already rated */ }
            }
        }
        $rating = (int)($b['rating'] ?? 0); $google = '';
        if ($rating >= 1 && $rating <= 5 && !db_val('SELECT id FROM ' . tbl('feedback') . ' WHERE order_id = :o', [':o' => $o['id']])) {
            $comment = mb_substr(trim((string)($b['comment'] ?? '')), 0, 1000);
            if (planHasFeature($tid, 'feedback')) {
                db_insert('feedback', ['tenant_id' => $tid, 'order_id' => $o['id'], 'customer_name' => $o['customer_name'], 'mobile' => $o['customer_mobile'],
                    'rating' => $rating, 'comment' => $comment ?: null]);
            }
            growthLowRatingAlert($tid, $o, $rating, $comment);
            $min = max(1, (int)tset($tid, 'rv_google_min', '4'));
            if ($rating >= $min && !empty($t['google_review_url'])) { $google = $t['google_review_url']; }
        }
        jsonSuccess('Thank you for your rating!', ['saved' => $saved, 'google_review_url' => $google]);
    }

    jsonError('Unknown action.', 404);
} catch (Throwable $e) {
    error_log('api/diner.php: ' . $e->getMessage());
    jsonError('Something went wrong. Please try again.', 500);
}
