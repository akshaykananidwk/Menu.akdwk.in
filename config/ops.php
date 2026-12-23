<?php
/**
 * Restaurant operations helpers (v1.18): per-restaurant settings, order meta,
 * status log, round-off, khata, inventory consumption / auto sold-out /
 * low-stock alerts, kitchen stations, delivery quote and tracking.
 *
 * Everything here is defensive: before the 1.18.0 migration has run, the
 * helpers return safe defaults and never break an order.
 */

// -----------------------------------------------------------------------------
// Per-restaurant settings (tenant_settings table)
// -----------------------------------------------------------------------------

$__tset_cache = [];

function tset(int $tid, string $key, $default = null) {
    global $__tset_cache;
    if (!isset($__tset_cache[$tid])) {
        $__tset_cache[$tid] = [];
        try {
            foreach (db_all('SELECT k, v FROM ' . tbl('tenant_settings') . ' WHERE tenant_id = :t', [':t' => $tid]) as $r) {
                $__tset_cache[$tid][$r['k']] = $r['v'];
            }
        } catch (Throwable $e) { /* not migrated yet */ }
    }
    return array_key_exists($key, $__tset_cache[$tid]) ? $__tset_cache[$tid][$key] : $default;
}

function tsetSave(int $tid, string $key, $value): void {
    global $__tset_cache;
    db_query('INSERT INTO ' . tbl('tenant_settings') . ' (tenant_id, k, v) VALUES (:t, :k, :v)
              ON DUPLICATE KEY UPDATE v = :v2', [':t' => $tid, ':k' => $key, ':v' => (string)$value, ':v2' => (string)$value]);
    unset($__tset_cache[$tid]);
}

// -----------------------------------------------------------------------------
// v1.22.3: Veg / Non-Veg on the guest menu (Settings → Ordering → Veg / Non-Veg on menu)
// -----------------------------------------------------------------------------

/**
 * Guest-menu food settings: which items guests see (all / veg / nonveg) and whether the
 * Veg and Non-Veg filter buttons are shown (each separately). Defaults keep the old menu.
 */
function menuFoodCfg(int $tid): array {
    $type = (string)tset($tid, 'menu_food_type', 'all');
    if (!in_array($type, ['all', 'veg', 'nonveg'], true)) { $type = 'all'; }
    return [
        'type'        => $type,
        // A filter button is useless when the menu already shows only one kind.
        'chip_veg'    => $type === 'all' && (string)tset($tid, 'menu_chip_veg', '1') !== '0',
        'chip_nonveg' => $type === 'all' && (string)tset($tid, 'menu_chip_nonveg', '1') !== '0',
    ];
}

/** Drop the items guests must not see (Veg only / Non-Veg only), and categories left empty. */
function menuApplyFoodType(int $tid, array &$menu): void {
    $type = menuFoodCfg($tid)['type'];
    if ($type === 'all' || empty($menu['categories'])) return;
    $want = $type === 'veg' ? 1 : 0;
    foreach ($menu['categories'] as $k => &$cat) {
        $cat['items'] = array_values(array_filter($cat['items'] ?? [], fn($it) => (int)($it['is_veg'] ?? 1) === $want));
        if (!$cat['items']) { unset($menu['categories'][$k]); }
    }
    unset($cat);
    $menu['categories'] = array_values($menu['categories']);
}

/** Business day starts at 4 AM so late-night service stays in the same day. */
function businessDayStart(?string $date = null): string {
    if ($date) return $date . ' 04:00:00';
    return (int)date('H') >= 4 ? date('Y-m-d 04:00:00') : date('Y-m-d 04:00:00', strtotime('-1 day'));
}
function businessDate(): string { return substr(businessDayStart(), 0, 10); }

// -----------------------------------------------------------------------------
// Order meta + status log
// -----------------------------------------------------------------------------

function orderMeta(int $orderId): array {
    try { return db_one('SELECT * FROM ' . tbl('order_meta') . ' WHERE order_id = :o', [':o' => $orderId]) ?: []; }
    catch (Throwable $e) { return []; }
}

/** Insert or update order meta fields. */
function orderMetaSave(int $orderId, int $tid, array $fields): void {
    try {
        $exists = db_val('SELECT order_id FROM ' . tbl('order_meta') . ' WHERE order_id = :o', [':o' => $orderId]);
        if ($exists) { if ($fields) db_update('order_meta', $fields, ['order_id' => $orderId]); }
        else { db_insert('order_meta', ['order_id' => $orderId, 'tenant_id' => $tid] + $fields); }
    } catch (Throwable $e) { error_log('orderMetaSave: ' . $e->getMessage()); }
}

function orderStatusLog(int $orderId, string $status): void {
    try { db_insert('order_status_log', ['order_id' => $orderId, 'status' => $status]); }
    catch (Throwable $e) { /* not migrated yet */ }
}

/** Public tracking token for an order (created once). */
function orderTrackToken(int $orderId, int $tid): string {
    $m = orderMeta($orderId);
    if (!empty($m['track_token'])) return $m['track_token'];
    $tok = bin2hex(random_bytes(10));
    orderMetaSave($orderId, $tid, ['track_token' => $tok]);
    return $tok;
}
function orderTrackUrl(int $orderId, int $tid): string {
    return rtrim(BASE_URL, '/') . '/r/track.php?t=' . orderTrackToken($orderId, $tid);
}

/** Round-off setting: 0 = off, 1 = nearest rupee. Returns [rounded total, round-off]. */
function applyRoundOff(int $tid, float $total): array {
    if ((string)tset($tid, 'round_off', '0') !== '1') return [round($total, 2), 0.0];
    $r = round($total);
    return [(float)$r, round($r - $total, 2)];
}

/** Every order event that matters for stock, logs and tracking, in one place. */
function orderAfterCreate(int $orderId, int $tid, string $source, array $meta = []): void {
    orderMetaSave($orderId, $tid, ['source' => $source] + $meta);
    orderStatusLog($orderId, 'new');
    invConsumeOrder($orderId, $tid);
    if (function_exists('bizTagOrderBrand')) { bizTagOrderBrand($orderId, $tid, $source); }   // v1.21 cloud-kitchen brand
}

/** Called on every status change. */
function orderAfterStatus(int $orderId, int $tid, string $status): void {
    orderStatusLog($orderId, $status);
    if ($status === 'cancelled') { invRestoreOrder($orderId, $tid); }
    if (in_array($status, ['ready', 'completed', 'cancelled'], true)) {
        $m = orderMeta($orderId);
        if ($m && $status === 'completed' && ($m['delivery_status'] ?? '') !== '' && $m['delivery_status'] !== 'delivered') {
            orderMetaSave($orderId, $tid, ['delivery_status' => 'delivered']);
        }
    }    if (function_exists('growthAfterStatus')) { growthAfterStatus($orderId, $tid, $status); }   // v1.19 stamps, referral, reversals
    if ($status === 'cancelled' && function_exists('voidLog')) {                                     // v1.20 who cancelled & why
        try {
            $o = db_one('SELECT id, order_no, total FROM ' . tbl('orders') . ' WHERE id = :i', [':i' => $orderId]);
            $qty = (int)db_val('SELECT COALESCE(SUM(qty),0) FROM ' . tbl('order_items') . ' WHERE order_id = :i', [':i' => $orderId]);
            $reason = (string)($GLOBALS['AK_VOID_REASON'] ?? ($_POST['reason'] ?? ''));
            if ($o) { voidLog($tid, $o, 'order', null, $qty, (float)$o['total'], $reason, $GLOBALS['AK_PREV_STATUS'] ?? null); }
        } catch (Throwable $e) { }
    }
}

// -----------------------------------------------------------------------------
// Khata (credit)
// -----------------------------------------------------------------------------

/** Find or create a khata account by mobile (or name when no mobile). */
function khataAccount(int $tid, string $name, string $mobile): int {
    $mobile = preg_replace('/\D/', '', $mobile);
    if ($mobile !== '') {
        $id = db_val('SELECT id FROM ' . tbl('khata_accounts') . ' WHERE tenant_id = :t AND mobile = :m', [':t' => $tid, ':m' => $mobile]);
        if ($id) return (int)$id;
    }
    return (int)db_insert('khata_accounts', ['tenant_id' => $tid, 'name' => $name !== '' ? $name : $mobile, 'mobile' => $mobile ?: null]);
}

/** Add a khata entry and update the balance (debit = customer owes more). */
function khataEntry(int $tid, int $accountId, string $type, float $amount, ?int $orderId = null, ?string $mode = null, ?string $note = null): void {
    $amount = round(abs($amount), 2);
    if ($amount <= 0) return;
    db_insert('khata_entries', ['tenant_id' => $tid, 'account_id' => $accountId, 'order_id' => $orderId,
        'type' => $type, 'amount' => $amount, 'mode' => $mode, 'note' => $note]);
    db_query('UPDATE ' . tbl('khata_accounts') . ' SET balance = balance ' . ($type === 'debit' ? '+' : '-') . ' :a WHERE id = :i AND tenant_id = :t',
        [':a' => $amount, ':i' => $accountId, ':t' => $tid]);
}

// -----------------------------------------------------------------------------
// Inventory
// -----------------------------------------------------------------------------

/** Deduct recipe materials for every item of an order (once). */
function invConsumeOrder(int $orderId, int $tid): void {
    try {
        $m = orderMeta($orderId);
        if (!empty($m['inv_done'])) return;
        $lines = db_all('SELECT oi.item_id, oi.qty, oi.item_name, oi.addons_json FROM ' . tbl('order_items') . ' oi WHERE oi.order_id = :o AND oi.item_id IS NOT NULL', [':o' => $orderId]);
        // v1.19 combos: the other dishes of a combo ride in addons_json as combo_pick.
        foreach ($lines as $l) {
            foreach ((array)json_decode((string)($l['addons_json'] ?? ''), true) as $ad) {
                if (is_array($ad) && !empty($ad['combo_pick'])) { $lines[] = ['item_id' => (int)$ad['combo_pick'], 'qty' => $l['qty'], 'item_name' => (string)($ad['name'] ?? '')]; }
            }
        }
        $touched = [];
        foreach ($lines as $l) {
            foreach (db_all('SELECT material_id, qty FROM ' . tbl('inv_recipes') . ' WHERE item_id = :i AND tenant_id = :t', [':i' => $l['item_id'], ':t' => $tid]) as $r) {
                $q = round((float)$r['qty'] * (int)$l['qty'], 3);
                if ($q <= 0) continue;
                db_query('UPDATE ' . tbl('inv_materials') . ' SET stock = stock - :q WHERE id = :m AND tenant_id = :t', [':q' => $q, ':m' => $r['material_id'], ':t' => $tid]);
                db_insert('inv_transactions', ['tenant_id' => $tid, 'material_id' => $r['material_id'], 'type' => 'consume',
                    'qty' => -$q, 'ref_type' => 'order', 'ref_id' => $orderId, 'note' => $l['item_name']]);
                $touched[(int)$r['material_id']] = true;
            }
        }
        orderMetaSave($orderId, $tid, ['inv_done' => 1]);
        if ($touched) { invAfterStockChange($tid, array_keys($touched)); }
    } catch (Throwable $e) { error_log('invConsumeOrder: ' . $e->getMessage()); }
}

/** Put the materials of a cancelled order back (only if they were taken). */
function invRestoreOrder(int $orderId, int $tid): void {
    try {
        $m = orderMeta($orderId);
        if (empty($m['inv_done'])) return;
        $rows = db_all('SELECT material_id, SUM(qty) q FROM ' . tbl('inv_transactions') . " WHERE tenant_id = :t AND ref_type = 'order' AND ref_id = :o AND type IN ('consume','return') GROUP BY material_id", [':t' => $tid, ':o' => $orderId]);
        $touched = [];
        foreach ($rows as $r) {
            $q = -(float)$r['q'];             // consumed is negative
            if ($q <= 0) continue;
            db_query('UPDATE ' . tbl('inv_materials') . ' SET stock = stock + :q WHERE id = :m AND tenant_id = :t', [':q' => $q, ':m' => $r['material_id'], ':t' => $tid]);
            db_insert('inv_transactions', ['tenant_id' => $tid, 'material_id' => $r['material_id'], 'type' => 'return',
                'qty' => $q, 'ref_type' => 'order', 'ref_id' => $orderId, 'note' => 'Order cancelled']);
            $touched[(int)$r['material_id']] = true;
        }
        orderMetaSave($orderId, $tid, ['inv_done' => 0]);
        if ($touched) { invAfterStockChange($tid, array_keys($touched)); }
    } catch (Throwable $e) { error_log('invRestoreOrder: ' . $e->getMessage()); }
}

/**
 * After stock moved: auto sold-out items whose material ran out, bring back
 * auto-sold-out items whose materials are in stock again, and alert the owner
 * once a day per material that fell below its minimum.
 */
function invAfterStockChange(int $tid, array $materialIds): void {
    if (!$materialIds) return;
    $in = implode(',', array_map('intval', $materialIds));
    try {
        $autoOff = tset($tid, 'inv_auto_soldout', '1') === '1';
        // Items using these materials.
        $items = db_all('SELECT DISTINCT r.item_id FROM ' . tbl('inv_recipes') . " r WHERE r.tenant_id = :t AND r.material_id IN ($in)", [':t' => $tid]);
        foreach ($items as $it) {
            $iid = (int)$it['item_id'];
            $short = (int)db_val('SELECT COUNT(*) FROM ' . tbl('inv_recipes') . ' r JOIN ' . tbl('inv_materials') . ' m ON m.id = r.material_id
                                  WHERE r.item_id = :i AND m.status = 1 AND m.stock < r.qty', [':i' => $iid]);
            $isAuto = (bool)db_val('SELECT item_id FROM ' . tbl('inv_auto_soldout') . ' WHERE item_id = :i', [':i' => $iid]);
            if ($short > 0 && $autoOff && !$isAuto) {
                $avail = (int)db_val('SELECT is_available FROM ' . tbl('items') . ' WHERE id = :i AND tenant_id = :t', [':i' => $iid, ':t' => $tid]);
                if ($avail === 1) {
                    db_update('items', ['is_available' => 0], ['id' => $iid, 'tenant_id' => $tid]);
                    db_insert('inv_auto_soldout', ['item_id' => $iid, 'tenant_id' => $tid]);
                }
            } elseif ($short === 0 && $isAuto) {
                db_update('items', ['is_available' => 1], ['id' => $iid, 'tenant_id' => $tid]);
                db_query('DELETE FROM ' . tbl('inv_auto_soldout') . ' WHERE item_id = :i', [':i' => $iid]);
            }
        }
        // Low-stock alert (max once per material per day).
        $low = db_all('SELECT * FROM ' . tbl('inv_materials') . " WHERE tenant_id = :t AND id IN ($in) AND status = 1 AND min_stock > 0 AND stock <= min_stock
                       AND (alerted_at IS NULL OR alerted_at < CURDATE())", [':t' => $tid]);
        if ($low) {
            $t = db_one('SELECT whatsapp_no, mobile FROM ' . tbl('tenants') . ' WHERE id = :t', [':t' => $tid]);
            $to = $t ? ($t['whatsapp_no'] ?: $t['mobile']) : '';
            $lines = array_map(fn($m) => '• ' . $m['name'] . ': ' . rtrim(rtrim(number_format((float)$m['stock'], 3), '0'), '.') . ' ' . $m['unit'] . ' (min ' . rtrim(rtrim(number_format((float)$m['min_stock'], 3), '0'), '.') . ')', $low);
            if ($to) {
                sendWhatsApp($to, "⚠️ *Low stock alert*\n\n" . implode("\n", $lines) . "\n\nPlease reorder. Inventory: " . rtrim(BASE_URL, '/') . '/client/inventory.php', null, $tid, 'low_stock');
            }
            db_query('UPDATE ' . tbl('inv_materials') . ' SET alerted_at = NOW() WHERE id IN (' . implode(',', array_map(fn($m) => (int)$m['id'], $low)) . ')');
        }
    } catch (Throwable $e) { error_log('invAfterStockChange: ' . $e->getMessage()); }
}

/** Food cost of one portion of each item: item_id => cost. */
function invItemCosts(int $tid): array {
    $out = [];
    try {
        foreach (db_all('SELECT r.item_id, SUM(r.qty * m.cost_per_unit) c FROM ' . tbl('inv_recipes') . ' r JOIN ' . tbl('inv_materials') . ' m ON m.id = r.material_id
                         WHERE r.tenant_id = :t GROUP BY r.item_id', [':t' => $tid]) as $r) {
            $out[(int)$r['item_id']] = round((float)$r['c'], 2);
        }
    } catch (Throwable $e) {}
    return $out;
}

// -----------------------------------------------------------------------------
// Kitchen stations
// -----------------------------------------------------------------------------

/** item_id => station_id for a restaurant (via the item's category). */
function stationMapForItems(int $tid): array {
    $out = [];
    try {
        foreach (db_all('SELECT i.id, cs.station_id FROM ' . tbl('items') . ' i JOIN ' . tbl('category_stations') . ' cs ON cs.category_id = i.category_id WHERE i.tenant_id = :t', [':t' => $tid]) as $r) {
            $out[(int)$r['id']] = (int)$r['station_id'];
        }
    } catch (Throwable $e) {}
    return $out;
}

// -----------------------------------------------------------------------------
// Delivery
// -----------------------------------------------------------------------------

function deliveryConfig(int $tid): array {
    $f = fn($k, $d) => tset($tid, $k, $d);
    return [
        'enabled'      => $f('dl_enabled', '0') === '1',
        'takeaway'     => $f('dl_takeaway', '0') === '1',
        'lat'          => (float)$f('dl_lat', '0'),
        'lng'          => (float)$f('dl_lng', '0'),
        'base_charge'  => (float)$f('dl_base', '0'),
        'free_km'      => (float)$f('dl_free_km', '0'),
        'per_km'       => (float)$f('dl_per_km', '0'),
        'max_km'       => (float)$f('dl_max_km', '0'),
        'min_order'    => (float)$f('dl_min_order', '0'),
        'free_above'   => (float)$f('dl_free_above', '0'),
        'cod'          => $f('dl_cod', '1') === '1',
        'cod_otp'      => $f('dl_cod_otp', '0') === '1',
        'cod_limit'    => (float)$f('dl_cod_limit', '0'),
        'slot_minutes' => max(15, (int)$f('dl_slot_min', '30')),
        'prep_minutes' => max(0, (int)$f('dl_prep_min', '30')),
        'days_ahead'   => max(0, min(30, (int)$f('dl_days_ahead', '1'))),   // v1.19: party / advance orders up to 30 days
    ];
}

function haversineKm(float $lat1, float $lng1, float $lat2, float $lng2): float {
    $r = 6371.0;
    $dLat = deg2rad($lat2 - $lat1); $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
    return $r * 2 * atan2(sqrt($a), sqrt(1 - $a));
}

/**
 * Delivery charge for a location and order value.
 * Road distance is ~1.3× the straight line, so the km shown is an estimate.
 * @return array{ok:bool,message:string,km:?float,charge:float}
 */
function deliveryQuote(int $tid, ?float $lat, ?float $lng, float $subtotal): array {
    $c = deliveryConfig($tid);
    if (!$c['enabled']) return ['ok' => false, 'message' => 'Delivery is not available right now.', 'km' => null, 'charge' => 0.0];
    if ($c['min_order'] > 0 && $subtotal < $c['min_order']) {
        return ['ok' => false, 'message' => 'Minimum order for delivery is ' . money($c['min_order']) . '.', 'km' => null, 'charge' => 0.0];
    }
    $km = null;
    if ($lat && $lng && $c['lat'] && $c['lng']) {
        $km = round(haversineKm($c['lat'], $c['lng'], $lat, $lng) * 1.3, 1);
        if ($c['max_km'] > 0 && $km > $c['max_km']) {
            return ['ok' => false, 'message' => 'Sorry, we deliver only within ' . rtrim(rtrim(number_format($c['max_km'], 1), '0'), '.') . ' km. You are about ' . $km . ' km away.', 'km' => $km, 'charge' => 0.0];
        }
    }
    $charge = $c['base_charge'];
    if ($km !== null && $c['per_km'] > 0 && $km > $c['free_km']) { $charge += ceil($km - $c['free_km']) * $c['per_km']; }
    if ($c['free_above'] > 0 && $subtotal >= $c['free_above']) { $charge = 0.0; }
    return ['ok' => true, 'message' => $charge > 0 ? 'Delivery charge ' . money($charge) : 'Free delivery', 'km' => $km, 'charge' => round($charge, 2)];
}

/** Time slots for pre-orders: list of ['value' => 'Y-m-d H:i', 'label' => 'Today 7:30 PM']. */
function deliverySlots(int $tid): array {
    $c = deliveryConfig($tid);
    $t = db_one('SELECT opening_time, closing_time FROM ' . tbl('tenants') . ' WHERE id = :t', [':t' => $tid]) ?: [];
    $open = $t['opening_time'] ?: '09:00:00'; $close = $t['closing_time'] ?: '23:00:00';
    $step = $c['slot_minutes'] * 60;
    $earliest = time() + $c['prep_minutes'] * 60;
    $out = [];
    for ($d = 0; $d <= $c['days_ahead']; $d++) {
        $day = date('Y-m-d', strtotime("+$d day"));
        $start = strtotime("$day $open"); $end = strtotime("$day $close");
        if ($end <= $start) { $end += 86400; }   // closes after midnight
        for ($ts = $start; $ts <= $end - $step; $ts += $step) {
            if ($ts < $earliest) continue;
            $label = ($d === 0 ? 'Today' : ($d === 1 ? 'Tomorrow' : date('D d M', $ts))) . ' ' . date('g:i A', $ts);
            $out[] = ['value' => date('Y-m-d H:i', $ts), 'label' => $label];
            if (count($out) >= 1000) break 2;
        }
    }
    return $out;
}

/** QR code as a PNG data URI (for printed bills; the temp file is removed). */
function qrDataUri(string $data, int $size = 4): string {
    $lib = LIB_PATH . '/phpqrcode/qrlib.php';
    if (!file_exists($lib)) return '';
    require_once $lib;
    $tmp = tempnam(sys_get_temp_dir(), 'akqr');
    if ($tmp === false) return '';
    try {
        $ok = QRcode::png($data, $tmp, 'M', $size, 1);
        $png = $ok ? (string)@file_get_contents($tmp) : '';
    } catch (Throwable $e) { $png = ''; }
    @unlink($tmp);
    return $png !== '' ? 'data:image/png;base64,' . base64_encode($png) : '';
}
