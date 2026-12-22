<?php
/**
 * Rewards API (restaurant owner) — v1.19: gift cards, membership packs,
 * stamp card, refer-a-friend, counter lookup.
 *   GET  boot                 items, settings, feature switches
 *   GET  gifts[&q=]           gift cards        GET gift_txns&id=
 *   GET  plans                membership packs  GET subs[&q=]
 *   GET  stamps               top stamp holders GET referrals
 *   GET  lookup&mobile=       everything a customer has
 *   POST gift_sell, gift_send, gift_status, gift_adjust
 *   POST plan_save, plan_delete, sub_sell, sub_use, sub_cancel
 *   POST stamp_save, stamp_adjust, stamp_redeem, ref_save
 */
require_once dirname(__DIR__) . '/config/config.php';
header('Content-Type: application/json; charset=utf-8');
requireClient();
$tid = (int)currentTenantId();
$tenant = currentTenant();
$action = $_GET['action'] ?? '';

function rwNeed(int $tid, string $f, string $label): void {
    if (!planHasFeature($tid, $f)) { jsonError($label . ' is not included in your plan. Please upgrade.', 403); }
}
function rwMoney($v): float { return round(max(0, (float)$v), 2); }

try {
    if ($action === 'boot') {
        jsonSuccess('', [
            'items' => db_all('SELECT id, name, price FROM ' . tbl('items') . ' WHERE tenant_id = :t AND status = 1 ORDER BY name', [':t' => $tid]),
            'stamp' => stampConfig($tid) + ['notify' => tset($tid, 'st_notify', '1') === '1', 'on' => tset($tid, 'st_enabled', '0') === '1'],
            'referral' => referralConfig($tid) + ['on' => tset($tid, 'rf_enabled', '0') === '1'],
            'loyalty_on' => loyaltyConfig($tid)['enabled'],
            'features' => ['gift_cards' => planHasFeature($tid, 'gift_cards'), 'memberships' => planHasFeature($tid, 'memberships'),
                           'stamp_card' => planHasFeature($tid, 'stamp_card'), 'diner_referral' => planHasFeature($tid, 'diner_referral')],
        ]);
    }

    if ($action === 'gifts') {
        $q = trim((string)($_GET['q'] ?? '')); $p = [':t' => $tid]; $w = '';
        if ($q !== '') { $w = ' AND (code LIKE :q OR to_mobile LIKE :q2 OR buyer_mobile LIKE :q3 OR to_name LIKE :q4)'; $p += [':q' => "%$q%", ':q2' => "%$q%", ':q3' => "%$q%", ':q4' => "%$q%"]; }
        $rows = db_all('SELECT * FROM ' . tbl('gift_cards') . ' WHERE tenant_id = :t' . $w . ' ORDER BY id DESC LIMIT 300', $p);
        $sum = db_one('SELECT COALESCE(SUM(amount),0) sold, COALESCE(SUM(CASE WHEN status = 1 AND (expires_on IS NULL OR expires_on >= CURDATE()) THEN balance ELSE 0 END),0) open_bal
                       FROM ' . tbl('gift_cards') . ' WHERE tenant_id = :t', [':t' => $tid]);
        jsonSuccess('', ['cards' => $rows, 'sold' => (float)$sum['sold'], 'outstanding' => (float)$sum['open_bal']]);
    }
    if ($action === 'gift_txns') {
        $g = db_one('SELECT * FROM ' . tbl('gift_cards') . ' WHERE id = :i AND tenant_id = :t', [':i' => (int)($_GET['id'] ?? 0), ':t' => $tid]);
        if (!$g) { jsonError('Not found.', 404); }
        jsonSuccess('', ['card' => $g, 'txns' => db_all('SELECT x.*, o.order_no FROM ' . tbl('gift_card_txns') . ' x LEFT JOIN ' . tbl('orders') . ' o ON o.id = x.order_id WHERE x.card_id = :c ORDER BY x.id DESC', [':c' => $g['id']])]);
    }
    if ($action === 'plans') {
        jsonSuccess('', ['plans' => db_all('SELECT p.*, i.name item_name, (SELECT COUNT(*) FROM ' . tbl('mem_subs') . ' s WHERE s.plan_id = p.id AND s.status = 1 AND s.expires_on >= CURDATE() AND s.units_left > 0) active
                                            FROM ' . tbl('mem_plans') . ' p LEFT JOIN ' . tbl('items') . ' i ON i.id = p.item_id WHERE p.tenant_id = :t ORDER BY p.status DESC, p.id DESC', [':t' => $tid])]);
    }
    if ($action === 'subs') {
        $q = trim((string)($_GET['q'] ?? '')); $p = [':t' => $tid]; $w = '';
        if ($q !== '') { $w = ' AND (s.mobile LIKE :q OR s.name LIKE :q2)'; $p += [':q' => "%$q%", ':q2' => "%$q%"]; }
        jsonSuccess('', ['subs' => db_all('SELECT s.*, p.name plan_name, i.name item_name FROM ' . tbl('mem_subs') . ' s JOIN ' . tbl('mem_plans') . ' p ON p.id = s.plan_id
                                           LEFT JOIN ' . tbl('items') . ' i ON i.id = p.item_id WHERE s.tenant_id = :t' . $w . ' ORDER BY s.id DESC LIMIT 300', $p)]);
    }
    if ($action === 'stamps') {
        jsonSuccess('', ['holders' => db_all('SELECT l.mobile, SUM(l.stamps) bal, MAX(l.created_at) last_at, (SELECT name FROM ' . tbl('cust_profiles') . ' c WHERE c.tenant_id = l.tenant_id AND c.mobile = l.mobile) name
                                              FROM ' . tbl('stamp_ledger') . ' l WHERE l.tenant_id = :t GROUP BY l.mobile HAVING bal > 0 ORDER BY bal DESC LIMIT 200', [':t' => $tid])]);
    }
    if ($action === 'referrals') {
        jsonSuccess('', ['referrals' => db_all('SELECT r.*, o.order_no FROM ' . tbl('diner_referrals') . ' r LEFT JOIN ' . tbl('orders') . ' o ON o.id = r.order_id WHERE r.tenant_id = :t ORDER BY r.id DESC LIMIT 200', [':t' => $tid])]);
    }
    if ($action === 'lookup') {
        $m = growthMobile((string)($_GET['mobile'] ?? ''));
        if ($m === '') { jsonError('Enter a 10-digit mobile number.'); }
        $st = stampConfig($tid);
        jsonSuccess('', [
            'mobile' => $m,
            'name' => (string)(db_val('SELECT name FROM ' . tbl('cust_profiles') . ' WHERE tenant_id = :t AND mobile = :m', [':t' => $tid, ':m' => $m])
                     ?: db_val('SELECT customer_name FROM ' . tbl('orders') . ' WHERE tenant_id = :t AND RIGHT(customer_mobile,10) = :m ORDER BY id DESC LIMIT 1', [':t' => $tid, ':m' => $m])),
            'stamps' => ['balance' => stampBalance($tid, $m), 'target' => $st['target'], 'reward' => $st['reward_text'], 'enabled' => $st['enabled']],
            'packs' => array_map(fn($s) => $s + ['usable_today' => memUsableToday($s)], memActiveSubs($tid, $m)),
            'gifts' => db_all('SELECT id, code, balance, expires_on FROM ' . tbl('gift_cards') . ' WHERE tenant_id = :t AND (to_mobile = :m OR buyer_mobile = :m2) AND status = 1 AND balance > 0', [':t' => $tid, ':m' => $m, ':m2' => $m]),
            'points' => loyaltyConfig($tid)['enabled'] ? loyaltyBalance($tid, $m) : null,
            'visits' => (int)db_val("SELECT COUNT(*) FROM " . tbl('orders') . " WHERE tenant_id = :t AND RIGHT(customer_mobile,10) = :m AND status <> 'cancelled'", [':t' => $tid, ':m' => $m]),
        ]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { jsonError('POST required.', 405); }
    csrfCheck();

    // ------------------------------------------------------------ gift cards
    if ($action === 'gift_sell') {
        rwNeed($tid, 'gift_cards', 'Gift cards');
        $amt = rwMoney($_POST['amount'] ?? 0);
        if ($amt < 1 || $amt > 100000) { jsonError('Enter the gift card amount.'); }
        $days = max(0, min(1095, (int)($_POST['valid_days'] ?? 365)));
        $toMobile = growthMobile((string)($_POST['to_mobile'] ?? ''));
        $code = giftCardNewCode();
        $id = (int)db_insert('gift_cards', ['tenant_id' => $tid, 'code' => $code, 'amount' => $amt, 'balance' => $amt,
            'buyer_name' => mb_substr(trim((string)($_POST['buyer_name'] ?? '')), 0, 120) ?: null, 'buyer_mobile' => growthMobile((string)($_POST['buyer_mobile'] ?? '')) ?: null,
            'to_name' => mb_substr(trim((string)($_POST['to_name'] ?? '')), 0, 120) ?: null, 'to_mobile' => $toMobile ?: null,
            'message' => mb_substr(trim((string)($_POST['message'] ?? '')), 0, 255) ?: null,
            'pay_mode' => in_array($_POST['pay_mode'] ?? 'cash', ['cash', 'upi', 'card', 'bank', 'free'], true) ? $_POST['pay_mode'] : 'cash',
            'expires_on' => $days > 0 ? date('Y-m-d', strtotime("+$days days")) : null, 'status' => 1]);
        db_insert('gift_card_txns', ['tenant_id' => $tid, 'card_id' => $id, 'amount' => $amt, 'note' => 'Sold']);
        $sent = false;
        if ($toMobile !== '' && !empty($_POST['send_wa'])) { $sent = (bool)giftSendWa($tid, $tenant, $id); }
        jsonSuccess('Gift card ' . $code . ' created' . ($sent ? ' and sent on WhatsApp.' : '.'), ['code' => $code, 'id' => $id]);
    }
    if ($action === 'gift_send') {
        rwNeed($tid, 'gift_cards', 'Gift cards');
        $r = giftSendWa($tid, $tenant, (int)($_POST['id'] ?? 0));
        if ($r === null) { jsonError('Add the receiver\'s mobile number first.'); }
        $r ? jsonSuccess('Sent on WhatsApp.') : jsonError('WhatsApp is not connected right now. Please share the code yourself.');
    }
    if ($action === 'gift_status') {
        db_query('UPDATE ' . tbl('gift_cards') . ' SET status = :s WHERE id = :i AND tenant_id = :t', [':s' => !empty($_POST['status']) ? 1 : 0, ':i' => (int)($_POST['id'] ?? 0), ':t' => $tid]);
        jsonSuccess('Saved.');
    }
    if ($action === 'gift_adjust') {
        $g = db_one('SELECT * FROM ' . tbl('gift_cards') . ' WHERE id = :i AND tenant_id = :t', [':i' => (int)($_POST['id'] ?? 0), ':t' => $tid]);
        if (!$g) { jsonError('Not found.', 404); }
        $a = round((float)($_POST['amount'] ?? 0), 2);
        if ($a == 0.0 || (float)$g['balance'] + $a < 0) { jsonError('Enter an amount (use minus to reduce).'); }
        db_query('UPDATE ' . tbl('gift_cards') . ' SET balance = balance + :a WHERE id = :i', [':a' => $a, ':i' => $g['id']]);
        db_insert('gift_card_txns', ['tenant_id' => $tid, 'card_id' => $g['id'], 'amount' => $a, 'note' => mb_substr(trim((string)($_POST['note'] ?? 'Adjusted')), 0, 160) ?: 'Adjusted']);
        jsonSuccess('Balance updated.');
    }

    // ------------------------------------------------------------ memberships
    if ($action === 'plan_save') {
        rwNeed($tid, 'memberships', 'Membership packs');
        $id = (int)($_POST['id'] ?? 0);
        $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 120);
        if ($name === '') { jsonError('Give the pack a name, e.g. "30 Tea Pack".'); }
        $itemId = (int)($_POST['item_id'] ?? 0);
        if (!$itemId || !db_val('SELECT id FROM ' . tbl('items') . ' WHERE id = :i AND tenant_id = :t', [':i' => $itemId, ':t' => $tid])) { jsonError('Choose the dish this pack covers.'); }
        $row = ['name' => $name, 'item_id' => $itemId, 'price' => rwMoney($_POST['price'] ?? 0), 'units' => max(1, min(1000, (int)($_POST['units'] ?? 1))),
                'valid_days' => max(1, min(730, (int)($_POST['valid_days'] ?? 30))), 'per_day' => max(0, min(50, (int)($_POST['per_day'] ?? 0))),
                'description' => mb_substr(trim((string)($_POST['description'] ?? '')), 0, 255) ?: null, 'status' => !empty($_POST['status']) ? 1 : 0];
        if ($id) {
            if (!db_val('SELECT id FROM ' . tbl('mem_plans') . ' WHERE id = :i AND tenant_id = :t', [':i' => $id, ':t' => $tid])) { jsonError('Not found.', 404); }
            db_update('mem_plans', $row, ['id' => $id]);
        } else { db_insert('mem_plans', $row + ['tenant_id' => $tid]); }
        jsonSuccess('Pack saved.');
    }
    if ($action === 'plan_delete') {
        $id = (int)($_POST['id'] ?? 0);
        if (db_val('SELECT COUNT(*) FROM ' . tbl('mem_subs') . ' WHERE plan_id = :p', [':p' => $id])) {
            db_query('UPDATE ' . tbl('mem_plans') . ' SET status = 0 WHERE id = :i AND tenant_id = :t', [':i' => $id, ':t' => $tid]);
            jsonSuccess('Pack switched off (customers who bought it keep their units).');
        }
        db_query('DELETE FROM ' . tbl('mem_plans') . ' WHERE id = :i AND tenant_id = :t', [':i' => $id, ':t' => $tid]);
        jsonSuccess('Deleted.');
    }
    if ($action === 'sub_sell') {
        rwNeed($tid, 'memberships', 'Membership packs');
        $p = db_one('SELECT * FROM ' . tbl('mem_plans') . ' WHERE id = :i AND tenant_id = :t AND status = 1', [':i' => (int)($_POST['plan_id'] ?? 0), ':t' => $tid]);
        if (!$p) { jsonError('Choose a pack.'); }
        $m = growthMobile((string)($_POST['mobile'] ?? ''));
        if ($m === '') { jsonError('Enter the customer\'s 10-digit mobile number.'); }
        $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 120);
        db_insert('mem_subs', ['tenant_id' => $tid, 'plan_id' => $p['id'], 'mobile' => $m, 'name' => $name ?: null, 'units_total' => $p['units'], 'units_left' => $p['units'],
            'price' => $p['price'], 'pay_mode' => in_array($_POST['pay_mode'] ?? 'cash', ['cash', 'upi', 'card', 'bank', 'free'], true) ? $_POST['pay_mode'] : 'cash',
            'starts_on' => date('Y-m-d'), 'expires_on' => date('Y-m-d', strtotime('+' . ((int)$p['valid_days'] - 1) . ' days')), 'status' => 1]);
        custProfileTouch($tid, $m, $name);
        if (!empty($_POST['send_wa'])) {
            sendWhatsApp($m, "✅ " . $tenant['restaurant_name'] . ": your *" . $p['name'] . "* is active.\n" . $p['units'] . " units, valid till "
                . date('d M Y', strtotime('+' . ((int)$p['valid_days'] - 1) . ' days')) . ($p['per_day'] ? " (max " . $p['per_day'] . " a day)" : '')
                . ".\nUse it at the counter, or online after verifying your number: " . publicMenuUrl($tenant['slug']), null, $tid, 'auto_msg');
        }
        jsonSuccess('Pack sold to ' . $m . '.');
    }
    if ($action === 'sub_use') {
        $s = db_one('SELECT s.*, p.per_day, p.name plan_name, i.price item_price,
                            (SELECT COALESCE(SUM(u.units),0) FROM ' . tbl('mem_usage') . ' u WHERE u.sub_id = s.id AND u.created_at >= CURDATE()) used_today
                     FROM ' . tbl('mem_subs') . ' s JOIN ' . tbl('mem_plans') . ' p ON p.id = s.plan_id LEFT JOIN ' . tbl('items') . ' i ON i.id = p.item_id
                     WHERE s.id = :i AND s.tenant_id = :t', [':i' => (int)($_POST['id'] ?? 0), ':t' => $tid]);
        if (!$s || !(int)$s['status']) { jsonError('Pack not found.', 404); }
        if ($s['expires_on'] < date('Y-m-d')) { jsonError('This pack expired on ' . $s['expires_on'] . '.'); }
        $u = max(1, (int)($_POST['units'] ?? 1));
        if ($u > memUsableToday($s)) { jsonError('Only ' . memUsableToday($s) . ' unit(s) can be used today.'); }
        if (!memUse($tid, (int)$s['id'], $u, null, round((float)$s['item_price'] * $u, 2), 'At counter')) { jsonError('Not enough units left.'); }
        jsonSuccess($u . ' used. ' . ((int)$s['units_left'] - $u) . ' left.');
    }
    if ($action === 'sub_cancel') {
        db_query('UPDATE ' . tbl('mem_subs') . ' SET status = 0 WHERE id = :i AND tenant_id = :t', [':i' => (int)($_POST['id'] ?? 0), ':t' => $tid]);
        jsonSuccess('Pack stopped.');
    }

    // ------------------------------------------------------------ stamp card
    if ($action === 'stamp_save') {
        rwNeed($tid, 'stamp_card', 'Stamp card');
        tsetSave($tid, 'st_enabled', !empty($_POST['enabled']) ? '1' : '0');
        tsetSave($tid, 'st_notify', !empty($_POST['notify']) ? '1' : '0');
        tsetSave($tid, 'st_target', (string)max(2, min(50, (int)($_POST['target'] ?? 9))));
        tsetSave($tid, 'st_min_order', (string)rwMoney($_POST['min_order'] ?? 0));
        tsetSave($tid, 'st_reward_type', ($_POST['reward_type'] ?? 'amount') === 'item' ? 'item' : 'amount');
        tsetSave($tid, 'st_reward_value', (string)rwMoney($_POST['reward_value'] ?? 0));
        tsetSave($tid, 'st_reward_item', (string)(int)($_POST['reward_item'] ?? 0));
        tsetSave($tid, 'st_title', mb_substr(trim((string)($_POST['title'] ?? '')), 0, 120));
        jsonSuccess('Stamp card saved.');
    }
    if ($action === 'stamp_adjust' || $action === 'stamp_redeem') {
        $m = growthMobile((string)($_POST['mobile'] ?? ''));
        if ($m === '') { jsonError('Enter a 10-digit mobile number.'); }
        $st = stampConfig($tid);
        if ($action === 'stamp_redeem') {
            if (stampBalance($tid, $m) < $st['target']) { jsonError('Not enough stamps yet.'); }
            db_insert('stamp_ledger', ['tenant_id' => $tid, 'mobile' => $m, 'stamps' => -$st['target'], 'kind' => 'redeem', 'note' => 'Reward given at counter']);
            jsonSuccess('Reward given: ' . $st['reward_text'] . '.');
        }
        $n = (int)($_POST['stamps'] ?? 0);
        if ($n === 0 || stampBalance($tid, $m) + $n < 0) { jsonError('Enter how many stamps to add (minus to remove).'); }
        db_insert('stamp_ledger', ['tenant_id' => $tid, 'mobile' => $m, 'stamps' => $n, 'kind' => 'adjust', 'note' => mb_substr(trim((string)($_POST['note'] ?? 'At counter')), 0, 160) ?: 'At counter']);
        jsonSuccess('Stamps updated: ' . stampBalance($tid, $m) . ' now.');
    }

    // ------------------------------------------------------------ referral
    if ($action === 'ref_save') {
        rwNeed($tid, 'diner_referral', 'Refer-a-friend');
        tsetSave($tid, 'rf_enabled', !empty($_POST['enabled']) ? '1' : '0');
        tsetSave($tid, 'rf_friend_type', ($_POST['friend_type'] ?? 'flat') === 'percent' ? 'percent' : 'flat');
        tsetSave($tid, 'rf_friend_value', (string)rwMoney($_POST['friend_value'] ?? 0));
        tsetSave($tid, 'rf_min_order', (string)rwMoney($_POST['min_order'] ?? 0));
        tsetSave($tid, 'rf_reward_type', ($_POST['reward_type'] ?? 'coupon') === 'points' ? 'points' : 'coupon');
        tsetSave($tid, 'rf_reward_value', (string)rwMoney($_POST['reward_value'] ?? 0));
        jsonSuccess('Refer-a-friend saved.');
    }

    jsonError('Unknown action.', 404);
} catch (Throwable $e) {
    error_log('api/rewards.php: ' . $e->getMessage());
    jsonError('Something went wrong. Please try again.', 500);
}

/** WhatsApp the gift card to its receiver: null = no number, false = WhatsApp off, true = sent / queued. */
function giftSendWa(int $tid, array $tenant, int $id): ?bool {
    $g = db_one('SELECT * FROM ' . tbl('gift_cards') . ' WHERE id = :i AND tenant_id = :t', [':i' => $id, ':t' => $tid]);
    if (!$g || !$g['to_mobile']) return null;
    $msg = "🎁 *Gift card for you" . ($g['to_name'] ? ', ' . $g['to_name'] : '') . "!*\n"
         . ($g['buyer_name'] ? $g['buyer_name'] . ' sent you ' : 'You got ') . '*' . money($g['amount']) . '* to spend at ' . $tenant['restaurant_name'] . ".\n"
         . ($g['message'] ? '"' . $g['message'] . "\"\n" : '')
         . "Code: *" . $g['code'] . "*" . ($g['expires_on'] ? ' (valid till ' . date('d M Y', strtotime($g['expires_on'])) . ')' : '')
         . "\nUse it while ordering here: " . publicMenuUrl($tenant['slug']) . " or show it at the counter.";
    return (int)sendWhatsApp($g['to_mobile'], $msg, null, $tid, 'auto_msg') > 0;
}
