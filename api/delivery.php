<?php
/**
 * Delivery & takeaway API.
 *   PUBLIC (slug):  info, quote, send_otp, track
 *   CLIENT:         settings_save, board, assign, set_status
 *   RIDER (staff):  my, rider_status, location
 * Contract: JSON {status,message,data}. Tenant isolation everywhere.
 */
require_once dirname(__DIR__) . '/config/config.php';
header('Content-Type: application/json; charset=utf-8');

$action = $_GET['action'] ?? '';

/** Tenant from ?slug= for the public actions. */
function dlTenantBySlug(): array {
    $slug = trim((string)($_REQUEST['slug'] ?? ''));
    $t = $slug !== '' ? db_one('SELECT * FROM ' . tbl('tenants') . ' WHERE slug = :s', [':s' => $slug]) : null;
    if (!$t) { jsonError('Restaurant not found.', 404); }
    if (!planHasFeature((int)$t['id'], 'delivery')) { jsonError('Delivery is not available for this restaurant.', 403); }
    return $t;
}

/** Rows for the delivery board / rider app. */
function dlOrders(int $tid, string $where, array $params): array {
    $rows = db_all('SELECT o.id, o.order_no, o.customer_name, o.customer_mobile, o.order_type, o.total, o.status,
                           o.payment_status, o.payment_mode, o.created_at, m.address, m.landmark, m.lat, m.lng, m.distance_km,
                           m.delivery_charge, m.rider_id, m.delivery_status, m.scheduled_for, m.cod, m.track_token, m.source, s.name AS rider_name, s.mobile AS rider_mobile
                    FROM ' . tbl('orders') . ' o JOIN ' . tbl('order_meta') . ' m ON m.order_id = o.id
                    LEFT JOIN ' . tbl('staff') . ' s ON s.id = m.rider_id
                    WHERE o.tenant_id = :t AND ' . $where . ' ORDER BY COALESCE(m.scheduled_for, o.created_at) ASC LIMIT 200', [':t' => $tid] + $params);
    $ids = array_map(fn($r) => (int)$r['id'], $rows);
    $items = [];
    if ($ids) {
        foreach (db_all('SELECT order_id, item_name, qty, variant_label FROM ' . tbl('order_items') . ' WHERE order_id IN (' . implode(',', $ids) . ')') as $it) {
            $items[(int)$it['order_id']][] = $it['qty'] . '× ' . $it['item_name'] . ($it['variant_label'] ? ' (' . $it['variant_label'] . ')' : '');
        }
    }
    foreach ($rows as &$r) { $r['items'] = $items[(int)$r['id']] ?? []; $r['map_url'] = ($r['lat'] && $r['lng']) ? 'https://www.google.com/maps/dir/?api=1&destination=' . $r['lat'] . ',' . $r['lng'] : ('https://www.google.com/maps/search/?api=1&query=' . rawurlencode((string)$r['address'])); }
    unset($r);
    return $rows;
}

try {
    // =====================================================================
    // PUBLIC
    // =====================================================================
    if ($action === 'info') {
        $t = dlTenantBySlug(); $tid = (int)$t['id'];
        $c = deliveryConfig($tid);
        jsonSuccess('', [
            'delivery' => $c['enabled'], 'takeaway' => $c['takeaway'], 'cod_otp' => $c['cod_otp'],
            'min_order' => $c['min_order'], 'free_above' => $c['free_above'], 'has_location' => (bool)($c['lat'] && $c['lng']),
            'max_km' => $c['max_km'], 'slots' => ($c['enabled'] || $c['takeaway']) ? deliverySlots($tid) : [],
        ]);
    }

    if ($action === 'quote') {
        $t = dlTenantBySlug();
        $lat = isset($_REQUEST['lat']) && $_REQUEST['lat'] !== '' ? (float)$_REQUEST['lat'] : null;
        $lng = isset($_REQUEST['lng']) && $_REQUEST['lng'] !== '' ? (float)$_REQUEST['lng'] : null;
        $q = deliveryQuote((int)$t['id'], $lat, $lng, (float)($_REQUEST['subtotal'] ?? 0));
        $q['ok'] ? jsonSuccess($q['message'], $q) : jsonError($q['message'], 400, $q);
    }

    if ($action === 'send_otp') {
        $t = dlTenantBySlug();
        $mobile = normalizeMobile((string)($_REQUEST['mobile'] ?? ''));
        if (!preg_match('/^[6-9]\d{9}$/', $mobile)) { jsonError('Please enter a valid 10-digit mobile number.'); }
        $since = otpSecondsSinceLast($mobile, 'cod');
        if ($since !== null && $since < 30) { jsonError('Please wait ' . (30 - $since) . 's before asking for another code.', 429, ['cooldown' => 30 - $since]); }
        $recent = (int)db_val('SELECT COUNT(*) FROM ' . tbl('otp_verifications') . " WHERE mobile = :m AND purpose = 'cod' AND created_at > DATE_SUB(NOW(), INTERVAL 10 MINUTE)", [':m' => $mobile]);
        if ($recent >= 3) { jsonError('Too many codes requested. Please try again in a few minutes.', 429); }
        generateOtp($mobile, 'cod');
        jsonSuccess('A 6-digit code has been sent to your WhatsApp.', ['cooldown' => 30]);
    }

    if ($action === 'track') {
        $tok = preg_replace('/[^a-f0-9]/', '', (string)($_GET['t'] ?? ''));
        // Freshness is computed by the database so DB and PHP time zones never disagree.
        $m = $tok !== '' ? db_one('SELECT *, (rider_seen_at IS NOT NULL AND rider_seen_at > NOW() - INTERVAL 15 MINUTE) AS loc_fresh,
                                   TIMESTAMPDIFF(SECOND, rider_seen_at, NOW()) AS loc_age FROM ' . tbl('order_meta') . ' WHERE track_token = :t', [':t' => $tok]) : null;
        if (!$m) { jsonError('Order not found.', 404); }
        $o = db_one('SELECT order_no, status, order_type, total, payment_status, created_at FROM ' . tbl('orders') . ' WHERE id = :i', [':i' => $m['order_id']]);
        $rider = $m['rider_id'] ? db_one('SELECT name, mobile FROM ' . tbl('staff') . ' WHERE id = :i', [':i' => $m['rider_id']]) : null;
        jsonSuccess('', ['order' => $o, 'delivery_status' => $m['delivery_status'], 'scheduled_for' => $m['scheduled_for'],
            'rider' => $rider, 'rider_location' => ($m['rider_lat'] && (int)$m['loc_fresh'] === 1)
                ? ['lat' => (float)$m['rider_lat'], 'lng' => (float)$m['rider_lng'], 'age_sec' => max(0, (int)$m['loc_age'])] : null]);
    }

    // =====================================================================
    // RIDER (staff role 'rider')
    // =====================================================================
    if (in_array($action, ['my', 'rider_status', 'location'], true)) {
        if (empty($_SESSION['staff_id']) || ($_SESSION['staff_role'] ?? '') !== 'rider') { jsonError('Please log in as a delivery rider.', 401); }
        $tid = (int)$_SESSION['staff_tenant_id']; $rid = (int)$_SESSION['staff_id'];
        if ($action === 'my') {
            jsonSuccess('', ['orders' => dlOrders($tid, "m.rider_id = :r AND o.status <> 'cancelled' AND (m.delivery_status IS NULL OR m.delivery_status <> 'delivered' OR o.updated_at > :since)",
                [':r' => $rid, ':since' => businessDayStart()])]);
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { jsonError('POST required.', 405); }
        csrfCheck();
        if ($action === 'location') {
            $lat = (float)($_POST['lat'] ?? 0); $lng = (float)($_POST['lng'] ?? 0);
            if (!$lat || !$lng) { jsonError('No location.'); }
            db_query('UPDATE ' . tbl('order_meta') . " SET rider_lat = :a, rider_lng = :b, rider_seen_at = NOW()
                      WHERE tenant_id = :t AND rider_id = :r AND delivery_status IN ('assigned','picked')", [':a' => $lat, ':b' => $lng, ':t' => $tid, ':r' => $rid]);
            jsonSuccess('');
        }
        // rider_status: picked | delivered (+ cash collected)
        $oid = (int)($_POST['order_id'] ?? 0); $st = (string)($_POST['status'] ?? '');
        $m = db_one('SELECT * FROM ' . tbl('order_meta') . ' WHERE order_id = :o AND tenant_id = :t AND rider_id = :r', [':o' => $oid, ':t' => $tid, ':r' => $rid]);
        if (!$m) { jsonError('This order is not assigned to you.', 404); }
        if (!in_array($st, ['picked', 'delivered'], true)) { jsonError('Invalid status.'); }
        orderMetaSave($oid, $tid, ['delivery_status' => $st]);
        if ($st === 'delivered') {
            $o = db_one('SELECT * FROM ' . tbl('orders') . ' WHERE id = :i', [':i' => $oid]);
            $upd = ['status' => 'completed'];
            if ($o['payment_status'] !== 'paid' && !empty($_POST['cash_collected'])) { $upd += ['payment_status' => 'paid', 'payment_mode' => 'cash']; }
            db_update('orders', $upd, ['id' => $oid]);
            orderAfterStatus($oid, $tid, 'completed');
        } else {
            orderStatusLog($oid, 'out_for_delivery');
        }
        jsonSuccess($st === 'delivered' ? 'Marked delivered.' : 'Marked picked up.');
    }

    // =====================================================================
    // CLIENT (restaurant owner)
    // =====================================================================
    requireClient();
    $tid = (int)currentTenantId();
    if (!planHasFeature($tid, 'delivery')) { jsonError('Delivery is not included in your plan. Please upgrade.', 403); }

    if ($action === 'board') {
        $orders = dlOrders($tid, "o.order_type IN ('delivery','takeaway') AND (o.status NOT IN ('completed','cancelled') OR o.updated_at >= :since)", [':since' => businessDayStart()]);
        $riders = db_all('SELECT id, name, mobile FROM ' . tbl('staff') . " WHERE tenant_id = :t AND role = 'rider' AND status = 1 ORDER BY name", [':t' => $tid]);
        jsonSuccess('', ['orders' => $orders, 'riders' => $riders]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { jsonError('POST required.', 405); }
    csrfCheck();

    if ($action === 'settings_save') {
        $num = fn($k) => (string)max(0, round((float)($_POST[$k] ?? 0), 2));
        $map = ['dl_base' => 'base_charge', 'dl_free_km' => 'free_km', 'dl_per_km' => 'per_km', 'dl_max_km' => 'max_km',
                'dl_min_order' => 'min_order', 'dl_free_above' => 'free_above', 'dl_cod_limit' => 'cod_limit'];
        foreach ($map as $k => $f) { tsetSave($tid, $k, $num($f)); }
        foreach (['dl_enabled' => 'enabled', 'dl_takeaway' => 'takeaway', 'dl_cod' => 'cod', 'dl_cod_otp' => 'cod_otp'] as $k => $f) {
            tsetSave($tid, $k, !empty($_POST[$f]) ? '1' : '0');
        }
        tsetSave($tid, 'dl_slot_min', (string)max(15, min(120, (int)($_POST['slot_minutes'] ?? 30))));
        tsetSave($tid, 'dl_prep_min', (string)max(0, min(240, (int)($_POST['prep_minutes'] ?? 30))));
        tsetSave($tid, 'dl_days_ahead', (string)max(0, min(30, (int)($_POST['days_ahead'] ?? 1))));
        $lat = (float)($_POST['lat'] ?? 0); $lng = (float)($_POST['lng'] ?? 0);
        if ($lat && $lng) { tsetSave($tid, 'dl_lat', (string)$lat); tsetSave($tid, 'dl_lng', (string)$lng); }
        jsonSuccess('Delivery settings saved.');
    }

    if ($action === 'assign') {
        $oid = (int)($_POST['order_id'] ?? 0); $rid = (int)($_POST['rider_id'] ?? 0);
        $o = db_one('SELECT * FROM ' . tbl('orders') . ' WHERE id = :i AND tenant_id = :t', [':i' => $oid, ':t' => $tid]);
        if (!$o) { jsonError('Order not found.', 404); }
        $rider = $rid ? db_one('SELECT * FROM ' . tbl('staff') . " WHERE id = :i AND tenant_id = :t AND role = 'rider'", [':i' => $rid, ':t' => $tid]) : null;
        if ($rid && !$rider) { jsonError('Rider not found.'); }
        orderMetaSave($oid, $tid, ['rider_id' => $rid ?: null, 'delivery_status' => $rid ? 'assigned' : 'pending']);
        if ($rider && $rider['mobile']) {
            $m = orderMeta($oid);
            sendWhatsApp($rider['mobile'], "🛵 *New delivery* #{$o['order_no']}\n{$o['customer_name']} · " . ($o['customer_mobile'] ?: '') . "\n" . ($m['address'] ?? '') . "\nTotal " . money($o['total']) . ($o['payment_status'] === 'paid' ? ' (PAID)' : ' (collect cash)') . "\nOpen: " . rtrim(BASE_URL, '/') . '/rider/index.php', null, $tid, 'manual');
        }
        jsonSuccess($rid ? 'Rider assigned.' : 'Rider removed.');
    }

    if ($action === 'set_status') {
        $oid = (int)($_POST['order_id'] ?? 0); $st = (string)($_POST['status'] ?? '');
        if (!in_array($st, ['pending', 'assigned', 'picked', 'delivered'], true)) { jsonError('Invalid status.'); }
        $o = db_one('SELECT id FROM ' . tbl('orders') . ' WHERE id = :i AND tenant_id = :t', [':i' => $oid, ':t' => $tid]);
        if (!$o) { jsonError('Order not found.', 404); }
        orderMetaSave($oid, $tid, ['delivery_status' => $st]);
        if ($st === 'picked') { orderStatusLog($oid, 'out_for_delivery'); }
        jsonSuccess('Updated.');
    }

    jsonError('Unknown action.', 404);
} catch (Throwable $e) {
    error_log('api/delivery.php: ' . $e->getMessage());
    jsonError('Something went wrong. Please try again.', 500);
}
