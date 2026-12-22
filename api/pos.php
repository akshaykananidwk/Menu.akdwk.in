<?php
/**
 * POS (counter billing) API — restaurant owner session, plan feature 'pos'.
 *   GET  boot               menu, tables with running orders, settings
 *   GET  order&id=          one order with its lines (for the panel)
 *   GET  bill&id=           everything a printed bill needs (also used by the Orders page)
 *   POST save               new order, or add items to an open order (→ KOT)
 *   POST discount           bill discount (%, flat) — manager PIN when set
 *   POST line_discount      item discount % on one line — manager PIN when set
 *   POST void_line          remove a line — manager PIN when set
 *   POST nc                 complimentary / no-charge — manager PIN when set
 *   POST settle             payments (split, khata) → completed
 *   POST move               move an order to another table
 *   POST merge              merge one open order into another
 *   POST settings_save      bill & POS settings
 */
require_once dirname(__DIR__) . '/config/config.php';
header('Content-Type: application/json; charset=utf-8');

requireClient();
$tid = (int)currentTenantId();
if (!planHasFeature($tid, 'pos')) { jsonError('POS billing is not included in your plan. Please upgrade.', 403); }
$tenant = currentTenant();
$action = $_GET['action'] ?? '';

/** Parse a JSON body (POS posts JSON) or fall back to $_POST. */
function posBody(): array {
    static $b = null;
    if ($b !== null) return $b;
    $raw = file_get_contents('php://input');
    $j = $raw ? json_decode($raw, true) : null;
    return $b = is_array($j) ? $j : $_POST;
}

/** Manager PIN check (only when the restaurant set one). */
function posNeedPin(int $tid): void {
    $hash = (string)tset($tid, 'manager_pin', '');
    if ($hash === '') return;
    // v1.21: an owner approval (from the phone) works in place of the PIN.
    if (function_exists('apprConsume') && apprConsume($tid, (int)(posBody()['approval_id'] ?? 0), (int)(posBody()['order_id'] ?? 0))) return;
    $pin = (string)(posBody()['pin'] ?? '');
    if ($pin === '' || !password_verify($pin, $hash)) { jsonError('Manager PIN is required for this.', 403, ['need_pin' => true]); }
}

/** Open order of this tenant or stop. */
function posOrder(int $tid, int $id, bool $mustBeOpen = true): array {
    $o = db_one('SELECT * FROM ' . tbl('orders') . ' WHERE id = :i AND tenant_id = :t', [':i' => $id, ':t' => $tid]);
    if (!$o) { jsonError('Order not found.', 404); }
    if ($mustBeOpen && in_array($o['status'], ['completed', 'cancelled'], true)) { jsonError('This order is already closed.'); }
    return $o;
}

/**
 * Re-price a list of requested lines from the database (never trust the client).
 * @return array<int,array> rows ready for order_items (without order_id)
 */
function posPriceLines(int $tid, array $items): array {
    $out = [];
    foreach ($items as $ci) {
        $itemId = (int)($ci['id'] ?? 0);
        if ($itemId <= 0) continue;
        $it = db_one('SELECT * FROM ' . tbl('items') . ' WHERE id = :i AND tenant_id = :t AND status = 1', [':i' => $itemId, ':t' => $tid]);
        if (!$it) { jsonError('An item is no longer on the menu.'); }
        $unit = ($it['discount_price'] !== null && (float)$it['discount_price'] > 0) ? (float)$it['discount_price'] : (float)$it['price'];
        $variant = trim((string)($ci['variant'] ?? ''));
        if ($variant !== '') {
            $v = db_one('SELECT label, price FROM ' . tbl('item_variants') . ' WHERE item_id = :i AND label = :l', [':i' => $itemId, ':l' => $variant]);
            if ($v) { $unit = (float)$v['price']; $variant = $v['label']; } else { $variant = ''; }
        }
        $unit = growthLineUnit($tid, $it, $unit);   // v1.19 happy hours
        $addons = [];
        foreach ((array)($ci['addons'] ?? []) as $ad) {
            $n = trim((string)(is_array($ad) ? ($ad['name'] ?? '') : $ad));
            if ($n === '') continue;
            $a = db_one('SELECT name, price FROM ' . tbl('item_addons') . ' WHERE item_id = :i AND name = :n', [':i' => $itemId, ':n' => $n]);
            if ($a) { $unit += (float)$a['price']; $addons[] = ['name' => $a['name'], 'price' => (float)$a['price']]; }
        }
        $qty = max(1, min(999, (int)($ci['qty'] ?? 1)));
        $out[] = [
            'item_id' => $itemId, 'item_name' => $it['name'], 'variant_label' => $variant ?: null,
            'addons_json' => $addons ? json_encode($addons, JSON_UNESCAPED_UNICODE) : null,
            'qty' => $qty, 'price' => round($unit, 2), 'total' => round($unit * $qty, 2),
            'notes' => mb_substr(trim((string)($ci['notes'] ?? '')), 0, 200) ?: null,
        ];
    }
    return $out;
}

/** Bill-discount spec stored on the order meta: ['t'=>'pct'|'flat','v'=>n,'r'=>reason]. */
function posDiscSpec(array $meta): ?array {
    $j = json_decode((string)($meta['discount_note'] ?? ''), true);
    return (is_array($j) && isset($j['t'], $j['v'])) ? $j : null;
}

/**
 * Recalculate an order's totals from its lines: GST + service on the line
 * total, then bill discount (POS discount, else the order's existing
 * coupon/loyalty discount), delivery charge and round-off.
 */
function posRecompute(int $tid, int $orderId): array {
    $o = db_one('SELECT * FROM ' . tbl('orders') . ' WHERE id = :i AND tenant_id = :t', [':i' => $orderId, ':t' => $tid]);
    $t = db_one('SELECT cgst, sgst, service_charge FROM ' . tbl('tenants') . ' WHERE id = :t', [':t' => $tid]);
    $m = orderMeta($orderId);
    $sub = round((float)db_val('SELECT COALESCE(SUM(total),0) FROM ' . tbl('order_items') . ' WHERE order_id = :o', [':o' => $orderId]), 2);
    $tax = round($sub * ((float)$t['cgst'] + (float)$t['sgst']) / 100, 2);
    $svc = round($sub * (float)$t['service_charge'] / 100, 2);
    $spec = posDiscSpec($m);
    if ($spec) {
        $disc = $spec['t'] === 'pct' ? round(($sub + $tax + $svc) * min(100, (float)$spec['v']) / 100, 2) : round((float)$spec['v'], 2);
    } else {
        $disc = (float)$o['discount'];
    }
    $gross = $sub + $tax + $svc + (float)($m['delivery_charge'] ?? 0);
    $disc = min($disc, $gross);
    if (!empty($m['nc'])) {
        $total = 0.0; $ro = 0.0; $disc = round($gross, 2);
    } else {
        [$total, $ro] = applyRoundOff($tid, max(0, $gross - $disc));
    }
    db_update('orders', ['subtotal' => $sub, 'tax' => $tax, 'service_charge' => $svc, 'discount' => round($disc, 2), 'total' => $total], ['id' => $orderId]);
    orderMetaSave($orderId, $tid, ['round_off' => $ro]);
    return db_one('SELECT * FROM ' . tbl('orders') . ' WHERE id = :i', [':i' => $orderId]);
}

/** Full order for the POS panel / bill. */
function posOrderFull(int $tid, int $orderId): array {
    $o = db_one('SELECT o.*, t.table_no FROM ' . tbl('orders') . ' o LEFT JOIN ' . tbl('tables') . ' t ON t.id = o.table_id WHERE o.id = :i AND o.tenant_id = :t', [':i' => $orderId, ':t' => $tid]);
    if (!$o) return [];
    $o['items'] = db_all('SELECT id, item_id, item_name, variant_label, addons_json, qty, price, total, notes FROM ' . tbl('order_items') . ' WHERE order_id = :o ORDER BY id', [':o' => $orderId]);
    $o['meta'] = orderMeta($orderId);
    $o['payments'] = db_all('SELECT mode, amount, ref FROM ' . tbl('order_payments') . ' WHERE order_id = :o ORDER BY id', [':o' => $orderId]);
    return $o;
}

try {
    // ---------------------------------------------------------------- GET
    if ($action === 'boot') {
        $cats = db_all('SELECT id, name FROM ' . tbl('categories') . ' WHERE tenant_id = :t AND status = 1 ORDER BY sort_order, id', [':t' => $tid]);
        $items = db_all('SELECT id, category_id, name, price, discount_price, is_veg, is_available FROM ' . tbl('items') . ' WHERE tenant_id = :t AND status = 1 ORDER BY sort_order, id', [':t' => $tid]);
        $allowed = planAllowedItemIds($tid);
        if ($allowed !== null) { $keep = array_flip($allowed); $items = array_values(array_filter($items, fn($i) => isset($keep[(int)$i['id']]))); }
        $ids = array_map(fn($i) => (int)$i['id'], $items);
        $var = []; $add = [];
        if ($ids) {
            $in = implode(',', $ids);
            foreach (db_all('SELECT item_id, label, price FROM ' . tbl('item_variants') . " WHERE item_id IN ($in)") as $v) { $var[(int)$v['item_id']][] = ['label' => $v['label'], 'price' => (float)$v['price']]; }
            foreach (db_all('SELECT item_id, name, price FROM ' . tbl('item_addons') . " WHERE item_id IN ($in)") as $a) { $add[(int)$a['item_id']][] = ['name' => $a['name'], 'price' => (float)$a['price']]; }
        }
        foreach ($items as &$i) {
            $i['price'] = growthLineUnit($tid, $i, (float)(($i['discount_price'] !== null && (float)$i['discount_price'] > 0) ? $i['discount_price'] : $i['price']));
            $i['variants'] = array_map(fn($v) => ['label' => $v['label'], 'price' => growthLineUnit($tid, $i, $v['price'])], $var[(int)$i['id']] ?? []);
            $i['addons'] = $add[(int)$i['id']] ?? [];
            unset($i['discount_price']);
        }
        unset($i);
        $tables = db_all('SELECT id, table_no, section FROM ' . tbl('tables') . ' WHERE tenant_id = :t ORDER BY LENGTH(table_no), table_no', [':t' => $tid]);
        $open = db_all('SELECT id, table_id, order_no, total, order_type, customer_name, created_at FROM ' . tbl('orders') . " WHERE tenant_id = :t AND status NOT IN ('completed','cancelled') ORDER BY id", [':t' => $tid]);
        jsonSuccess('', [
            'categories' => $cats, 'items' => $items, 'tables' => $tables, 'open' => $open,
            'settings' => [
                'round_off' => tset($tid, 'round_off', '0') === '1', 'upi_id' => (string)tset($tid, 'upi_id', ''),
                'fssai' => (string)tset($tid, 'fssai', ''), 'bill_footer' => (string)tset($tid, 'bill_footer', ''),
                'has_pin' => (string)tset($tid, 'manager_pin', '') !== '', 'width' => (string)tset($tid, 'bill_width', '80'),
                'agg_zomato' => (float)tset($tid, 'agg_zomato', '0'), 'agg_swiggy' => (float)tset($tid, 'agg_swiggy', '0'),
            ],
            'features' => ['khata' => planHasFeature($tid, 'khata'), 'aggregators' => planHasFeature($tid, 'aggregators'),
                           'offline' => planHasFeature($tid, 'offline_pos'), 'approvals' => function_exists('apprConfig') && apprConfig($tid)['on'],
                           'guest' => planHasFeature($tid, 'guest_recognition'),
                           'delivery' => planHasFeature($tid, 'delivery'), 'gift_cards' => planHasFeature($tid, 'gift_cards'), 'tips' => planHasFeature($tid, 'tips')],
            'staff' => db_all("SELECT id, name FROM " . tbl('staff') . " WHERE tenant_id = :t AND status = 1 ORDER BY name", [':t' => $tid]),   // v1.20 tips
            'tax' => ['cgst' => (float)$tenant['cgst'], 'sgst' => (float)$tenant['sgst'], 'svc' => (float)$tenant['service_charge']],
        ]);
    }

    if ($action === 'order') {
        $o = posOrderFull($tid, (int)($_GET['id'] ?? 0));
        $o ? jsonSuccess('', ['order' => $o]) : jsonError('Order not found.', 404);
    }

    if ($action === 'bill') {
        $o = posOrderFull($tid, (int)($_GET['id'] ?? 0));
        if (!$o) { jsonError('Order not found.', 404); }
        $upiId = (string)tset($tid, 'upi_id', '');
        $upi = ($upiId !== '' && $o['payment_status'] !== 'paid' && (float)$o['total'] > 0)
            // pa is kept as-is (a@bank): some UPI apps do not decode %40.
            ? 'upi://pay?pa=' . preg_replace('/[^A-Za-z0-9.@_-]/', '', $upiId) . '&pn=' . rawurlencode($tenant['restaurant_name'])
              . '&am=' . number_format((float)$o['total'], 2, '.', '') . '&cu=INR&tn=' . rawurlencode('Bill ' . $o['order_no'])
            : '';
        jsonSuccess('', ['order' => $o, 'upi' => $upi, 'upi_qr' => $upi !== '' ? qrDataUri($upi) : '', 'restaurant' => [
            'name' => $tenant['restaurant_name'], 'address' => $tenant['address'], 'mobile' => $tenant['mobile'],
            'gst_no' => $tenant['gst_no'], 'fssai' => (string)tset($tid, 'fssai', ''), 'footer' => (string)tset($tid, 'bill_footer', ''),
            'cgst' => (float)$tenant['cgst'], 'sgst' => (float)$tenant['sgst'], 'svc' => (float)$tenant['service_charge'],
            'currency' => $tenant['currency'] ?: '₹', 'width' => (string)tset($tid, 'bill_width', '80'),
        ], 'bill_url' => orderBillUrl($o)]);
    }

    // ---------------------------------------------------------------- POST
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { jsonError('POST required.', 405); }
    csrfCheck();
    $b = posBody();

    if ($action === 'save') {
        $lines = posPriceLines($tid, (array)($b['items'] ?? []));
        if (!$lines) { jsonError('Add at least one item.'); }
        $orderId = (int)($b['order_id'] ?? 0);
        $isNew = $orderId <= 0;
        if (!$isNew) {
            posOrder($tid, $orderId);
        } else {
            $type = in_array($b['order_type'] ?? '', ['dinein', 'takeaway', 'delivery'], true) ? $b['order_type'] : 'dinein';
            $source = in_array($b['source'] ?? '', ['pos', 'zomato', 'swiggy', 'phone'], true) ? $b['source'] : 'pos';
            if (in_array($source, ['zomato', 'swiggy'], true) && !planHasFeature($tid, 'aggregators')) { jsonError('Zomato / Swiggy entry is not included in your plan.', 403); }
            $tableId = (int)($b['table_id'] ?? 0) ?: null;
            if ($tableId && !db_val('SELECT id FROM ' . tbl('tables') . ' WHERE id = :i AND tenant_id = :t', [':i' => $tableId, ':t' => $tid])) { $tableId = null; }
            if ($type !== 'dinein') { $tableId = null; }
            $extRef = mb_substr(trim((string)($b['ext_ref'] ?? '')), 0, 120);
            $orderId = (int)db_insert('orders', [
                'tenant_id' => $tid, 'order_no' => nextOrderNo($tid), 'table_id' => $tableId,
                'customer_name' => mb_substr(trim((string)($b['customer_name'] ?? '')), 0, 120) ?: ($source !== 'pos' ? ucfirst($source) : 'Walk-in'),
                'customer_mobile' => preg_replace('/\D/', '', (string)($b['customer_mobile'] ?? '')) ?: null,
                'order_type' => $type, 'payment_mode' => 'cash', 'payment_status' => 'pending', 'status' => 'new',
                'payment_ref' => $extRef !== '' ? $extRef : null,
                'notes' => mb_substr(trim((string)($b['note'] ?? '')), 0, 255) ?: null,
            ]);
            if ($tableId) { db_update('tables', ['status' => 'occupied'], ['id' => $tableId]); }
        }
        $newIds = [];
        foreach ($lines as $ln) { $ln['order_id'] = $orderId; $newIds[] = (int)db_insert('order_items', $ln); }

        if ($isNew) {
            // Lines are in: meta, status log and stock for the whole order.
            orderAfterCreate($orderId, $tid, $source);
        } else {
            // Running order: take stock only for the lines just added.
            $touched = [];
            foreach ($lines as $ln) {
                foreach (db_all('SELECT material_id, qty FROM ' . tbl('inv_recipes') . ' WHERE item_id = :i AND tenant_id = :t', [':i' => $ln['item_id'], ':t' => $tid]) as $r) {
                    $q = round((float)$r['qty'] * $ln['qty'], 3);
                    if ($q <= 0) continue;
                    db_query('UPDATE ' . tbl('inv_materials') . ' SET stock = stock - :q WHERE id = :m AND tenant_id = :t', [':q' => $q, ':m' => $r['material_id'], ':t' => $tid]);
                    db_insert('inv_transactions', ['tenant_id' => $tid, 'material_id' => $r['material_id'], 'type' => 'consume', 'qty' => -$q, 'ref_type' => 'order', 'ref_id' => $orderId, 'note' => $ln['item_name']]);
                    $touched[(int)$r['material_id']] = true;
                }
            }
            orderMetaSave($orderId, $tid, ['inv_done' => 1]);
            if ($touched) { invAfterStockChange($tid, array_keys($touched)); }
            // Items added to a running order go back to the kitchen.
            db_update('orders', ['status' => 'new'], ['id' => $orderId]);
            orderStatusLog($orderId, 'new');
        }
        posRecompute($tid, $orderId);
        $o = posOrderFull($tid, $orderId);
        $o['kot_items'] = array_values(array_filter($o['items'], fn($i) => in_array((int)$i['id'], $newIds, true)));
        jsonSuccess('Saved & sent to kitchen.', ['order' => $o]);
    }

    if ($action === 'discount') {
        $o = posOrder($tid, (int)($b['order_id'] ?? 0));
        $type = ($b['type'] ?? 'pct') === 'flat' ? 'flat' : 'pct';
        $val = max(0, (float)($b['value'] ?? 0));
        if ($type === 'pct' && $val > 100) { jsonError('Discount cannot be more than 100%.'); }
        if ($val > 0 && function_exists('apprGate')) {   // v1.21 owner approval for a big discount
            $gross = (float)$o['subtotal'] + (float)$o['tax'] + (float)$o['service_charge'];
            $dAmt = $type === 'pct' ? $gross * $val / 100 : $val;
            apprGate($tid, 'discount', (int)$o['id'], round($dAmt, 2), $gross > 0 ? $dAmt / $gross * 100 : 100, (int)($b['approval_id'] ?? 0), (string)($b['pin'] ?? ''));
        }
        if ($val > 0) { posNeedPin($tid); }
        orderMetaSave((int)$o['id'], $tid, ['discount_note' => $val > 0 ? json_encode(['t' => $type, 'v' => $val, 'r' => mb_substr(trim((string)($b['reason'] ?? '')), 0, 80)]) : null]);
        if ($val <= 0) { db_update('orders', ['discount' => 0], ['id' => $o['id']]); }
        posRecompute($tid, (int)$o['id']);
        jsonSuccess($val > 0 ? 'Discount applied.' : 'Discount removed.', ['order' => posOrderFull($tid, (int)$o['id'])]);
    }

    if ($action === 'line_discount') {
        $o = posOrder($tid, (int)($b['order_id'] ?? 0));
        $line = db_one('SELECT * FROM ' . tbl('order_items') . ' WHERE id = :l AND order_id = :o', [':l' => (int)($b['line_id'] ?? 0), ':o' => $o['id']]);
        if (!$line) { jsonError('Line not found.'); }
        $pct = max(0, min(100, (float)($b['pct'] ?? 0)));
        if ($pct > 0 && function_exists('apprGate')) { apprGate($tid, 'line_discount', (int)$o['id'], round((float)$line['price'] * (int)$line['qty'] * $pct / 100, 2), $pct, (int)($b['approval_id'] ?? 0), (string)($b['pin'] ?? '')); }
        if ($pct > 0) { posNeedPin($tid); }
        $net = round((float)$line['price'] * (int)$line['qty'] * (100 - $pct) / 100, 2);
        $note = trim(preg_replace('/\s*\[-[\d.]+%\]$/', '', (string)$line['notes']));
        db_update('order_items', ['total' => $net, 'notes' => ($pct > 0 ? trim($note . ' [-' . rtrim(rtrim(number_format($pct, 2), '0'), '.') . '%]') : $note) ?: null], ['id' => $line['id']]);
        posRecompute($tid, (int)$o['id']);
        jsonSuccess('Updated.', ['order' => posOrderFull($tid, (int)$o['id'])]);
    }

    if ($action === 'void_line') {
        $o = posOrder($tid, (int)($b['order_id'] ?? 0));
        $line = db_one('SELECT * FROM ' . tbl('order_items') . ' WHERE id = :l AND order_id = :o', [':l' => (int)($b['line_id'] ?? 0), ':o' => $o['id']]);
        if (!$line) { jsonError('Line not found.'); }
        if (function_exists('apprGate')) { apprGate($tid, 'void_line', (int)$o['id'], (float)$line['total'], 0, (int)($b['approval_id'] ?? 0), (string)($b['pin'] ?? '')); }   // v1.21
        posNeedPin($tid);
        if ((int)db_val('SELECT COUNT(*) FROM ' . tbl('order_items') . ' WHERE order_id = :o', [':o' => $o['id']]) <= 1) { jsonError('This is the last item — cancel the order instead.'); }
        db_query('DELETE FROM ' . tbl('order_items') . ' WHERE id = :l', [':l' => $line['id']]);
        if ($line['item_id']) {   // give the stock back for this line
            foreach (db_all('SELECT material_id, qty FROM ' . tbl('inv_recipes') . ' WHERE item_id = :i AND tenant_id = :t', [':i' => $line['item_id'], ':t' => $tid]) as $r) {
                $q = round((float)$r['qty'] * (int)$line['qty'], 3);
                db_query('UPDATE ' . tbl('inv_materials') . ' SET stock = stock + :q WHERE id = :m AND tenant_id = :t', [':q' => $q, ':m' => $r['material_id'], ':t' => $tid]);
                db_insert('inv_transactions', ['tenant_id' => $tid, 'material_id' => $r['material_id'], 'type' => 'return', 'qty' => $q, 'ref_type' => 'order', 'ref_id' => $o['id'], 'note' => 'Void: ' . $line['item_name']]);
                invAfterStockChange($tid, [(int)$r['material_id']]);
            }
        }
        voidLog($tid, $o, 'item', $line['item_name'] . ($line['variant_label'] ? ' (' . $line['variant_label'] . ')' : ''), (int)$line['qty'], (float)$line['total'], (string)($b['reason'] ?? ''), $o['status']);   // v1.20
        logActivity('client', $tid, 'Voided ' . $line['qty'] . '× ' . $line['item_name'] . ' on ' . $o['order_no'] . ' (' . mb_substr(trim((string)($b['reason'] ?? '')), 0, 80) . ')');
        posRecompute($tid, (int)$o['id']);
        jsonSuccess('Item removed.', ['order' => posOrderFull($tid, (int)$o['id'])]);
    }

    if ($action === 'nc') {
        $o = posOrder($tid, (int)($b['order_id'] ?? 0));
        $reason = mb_substr(trim((string)($b['reason'] ?? '')), 0, 160);
        if ($reason === '') { jsonError('Please write a reason (guest, staff meal, complaint …).'); }
        if (function_exists('apprGate')) { apprGate($tid, 'nc', (int)$o['id'], (float)$o['subtotal'] + (float)$o['tax'] + (float)$o['service_charge'], 100, (int)($b['approval_id'] ?? 0), (string)($b['pin'] ?? '')); }   // v1.21
        posNeedPin($tid);
        orderMetaSave((int)$o['id'], $tid, ['nc' => 1, 'nc_reason' => $reason]);
        posRecompute($tid, (int)$o['id']);
        db_update('orders', ['status' => 'completed', 'payment_status' => 'paid', 'payment_mode' => 'nc'], ['id' => $o['id']]);
        orderAfterStatus((int)$o['id'], $tid, 'completed');
        if ($o['table_id']) { db_update('tables', ['status' => 'free'], ['id' => $o['table_id']]); }
        logActivity('client', $tid, 'No-charge order ' . $o['order_no'] . ': ' . $reason);
        jsonSuccess('Marked as complimentary (no charge).', ['order' => posOrderFull($tid, (int)$o['id'])]);
    }

    if ($action === 'settle') {
        $o = posOrder($tid, (int)($b['order_id'] ?? 0));
        $o = posRecompute($tid, (int)$o['id']);
        $total = (float)$o['total'];
        $allowedModes = ['cash', 'upi', 'card', 'bank', 'online', 'khata'];
        if (planHasFeature($tid, 'gift_cards')) { $allowedModes[] = 'giftcard'; }   // v1.19
        // A gift card used while ordering from the menu has already paid part of the bill.
        $prePaid = round((float)db_val("SELECT COALESCE(SUM(amount),0) FROM " . tbl('order_payments') . " WHERE order_id = :o AND mode = 'giftcard'", [':o' => $o['id']]), 2);
        $total = max(0, round($total - $prePaid, 2));
        $pays = [];
        foreach ((array)($b['payments'] ?? []) as $p) {
            $mode = (string)($p['mode'] ?? ''); $amt = round((float)($p['amount'] ?? 0), 2);
            if (!in_array($mode, $allowedModes, true) || $amt <= 0) continue;
            if ($mode === 'khata' && !planHasFeature($tid, 'khata')) { jsonError('Khata is not included in your plan.', 403); }
            if ($mode === 'giftcard') {
                $gc = giftCardByCode($tid, (string)($p['ref'] ?? ''));
                if (!$gc) { jsonError('Gift card code not found or expired.'); }
                if ((float)$gc['balance'] + 0.009 < $amt) { jsonError('Gift card ' . $gc['code'] . ' has only ' . money($gc['balance']) . ' left.'); }
                $p['ref'] = $gc['code'];
            }
            $pays[] = ['mode' => $mode, 'amount' => $amt, 'ref' => mb_substr(trim((string)($p['ref'] ?? '')), 0, 120) ?: null];
        }
        if (!$pays && $total > 0) { jsonError('Enter how the bill was paid.'); }
        $paid = round(array_sum(array_column($pays, 'amount')), 2);
        if ($paid + 0.009 < $total) { jsonError('Paid ' . money($paid) . ' is less than the bill ' . money($total) . '. Add the rest or put it on khata.'); }
        // Cash given more than due → change; store only what settles the bill.
        $change = round($paid - $total, 2);
        if ($change > 0) {
            for ($i = count($pays) - 1; $i >= 0 && $change > 0; $i--) {
                if ($pays[$i]['mode'] !== 'cash') continue;
                $cut = min($change, $pays[$i]['amount']); $pays[$i]['amount'] = round($pays[$i]['amount'] - $cut, 2); $change = round($change - $cut, 2);
            }
            if ($change > 0) { jsonError('Only cash can be more than the bill (to give change).'); }
            $pays = array_values(array_filter($pays, fn($p) => $p['amount'] > 0));
        }
        $khataAmt = round(array_sum(array_map(fn($p) => $p['mode'] === 'khata' ? $p['amount'] : 0, $pays)), 2);
        $khataId = null;
        if ($khataAmt > 0) {
            $kName = trim((string)($b['khata_name'] ?? $o['customer_name'] ?? '')); $kMob = preg_replace('/\D/', '', (string)($b['khata_mobile'] ?? $o['customer_mobile'] ?? ''));
            if ((int)($b['khata_id'] ?? 0) > 0) {
                $khataId = (int)db_val('SELECT id FROM ' . tbl('khata_accounts') . ' WHERE id = :i AND tenant_id = :t', [':i' => (int)$b['khata_id'], ':t' => $tid]) ?: null;
            }
            if (!$khataId) {
                if ($kName === '' && $kMob === '') { jsonError('Choose or enter the customer for khata.'); }
                $khataId = khataAccount($tid, $kName, $kMob);
            }
            khataEntry($tid, $khataId, 'debit', $khataAmt, (int)$o['id'], 'khata', 'Bill ' . $o['order_no']);
        }
        db_query("DELETE FROM " . tbl('order_payments') . " WHERE order_id = :o AND mode <> 'giftcard'", [':o' => $o['id']]);
        foreach ($pays as $p) {
            if ($p['mode'] === 'giftcard') {
                $gc = giftCardByCode($tid, (string)$p['ref']);
                if (!$gc || giftCardRedeem($tid, $gc, $p['amount'], (int)$o['id'], 'Bill ' . $o['order_no']) + 0.009 < $p['amount']) { jsonError('Could not use the gift card. Please check its balance.'); }
            }
            db_insert('order_payments', ['order_id' => $o['id'], 'tenant_id' => $tid] + $p);
        }
        if ($prePaid > 0) { $pays[] = ['mode' => 'giftcard', 'amount' => $prePaid, 'ref' => null]; }
        $modes = array_values(array_unique(array_column($pays, 'mode')));
        $mode = count($modes) === 1 ? $modes[0] : ($modes ? 'split' : 'cash');
        $fullyOnCredit = $khataAmt > 0 && $khataAmt + 0.009 >= $total;
        db_update('orders', ['status' => 'completed', 'payment_mode' => $mode,
            'payment_status' => ($khataAmt > 0 && $fullyOnCredit) ? 'pending' : 'paid'], ['id' => $o['id']]);
        if ($khataId) { orderMetaSave((int)$o['id'], $tid, ['khata_id' => $khataId]); }
        if ($o['status'] !== 'completed') { orderAfterStatus((int)$o['id'], $tid, 'completed'); }
        if ($o['table_id']) { db_update('tables', ['status' => 'free'], ['id' => $o['table_id']]); }
        // v1.20: tip given with the bill (kept outside the bill total).
        $tip = round((float)($b['tip'] ?? 0), 2);
        if ($tip > 0 && $tip <= 100000 && planHasFeature($tid, 'tips')) {
            $tipStaff = (int)($b['tip_staff_id'] ?? 0);
            if ($tipStaff && !db_val('SELECT id FROM ' . tbl('staff') . ' WHERE id = :s AND tenant_id = :t', [':s' => $tipStaff, ':t' => $tid])) { $tipStaff = 0; }
            db_query('DELETE FROM ' . tbl('order_tips') . ' WHERE order_id = :o AND tenant_id = :t', [':o' => $o['id'], ':t' => $tid]);
            db_insert('order_tips', ['tenant_id' => $tid, 'order_id' => $o['id'], 'staff_id' => $tipStaff ?: ($o['staff_id'] ?: null),
                'amount' => $tip, 'mode' => in_array($b['tip_mode'] ?? '', ['cash', 'upi', 'card'], true) ? $b['tip_mode'] : 'cash']);
        }
        jsonSuccess('Bill settled.', ['order' => posOrderFull($tid, (int)$o['id']), 'change' => round($paid - $total, 2)]);
    }

    if ($action === 'move') {
        $o = posOrder($tid, (int)($b['order_id'] ?? 0));
        $to = (int)($b['table_id'] ?? 0);
        $t = db_one('SELECT * FROM ' . tbl('tables') . ' WHERE id = :i AND tenant_id = :t', [':i' => $to, ':t' => $tid]);
        if (!$t) { jsonError('Table not found.'); }
        db_update('orders', ['table_id' => $to, 'order_type' => 'dinein'], ['id' => $o['id']]);
        db_update('tables', ['status' => 'occupied'], ['id' => $to]);
        if ($o['table_id'] && !db_val('SELECT id FROM ' . tbl('orders') . " WHERE table_id = :tb AND tenant_id = :t AND status NOT IN ('completed','cancelled') LIMIT 1", [':tb' => $o['table_id'], ':t' => $tid])) {
            db_update('tables', ['status' => 'free'], ['id' => $o['table_id']]);
        }
        jsonSuccess('Moved to table ' . $t['table_no'] . '.', ['order' => posOrderFull($tid, (int)$o['id'])]);
    }

    if ($action === 'merge') {
        $from = posOrder($tid, (int)($b['from_id'] ?? 0));
        $into = posOrder($tid, (int)($b['into_id'] ?? 0));
        if ((int)$from['id'] === (int)$into['id']) { jsonError('Choose two different orders.'); }
        db_query('UPDATE ' . tbl('order_items') . ' SET order_id = :i WHERE order_id = :f', [':i' => $into['id'], ':f' => $from['id']]);
        // Stock already taken under the old order: move the records with it.
        db_query('UPDATE ' . tbl('inv_transactions') . " SET ref_id = :i WHERE ref_type = 'order' AND ref_id = :f AND tenant_id = :t", [':i' => $into['id'], ':f' => $from['id'], ':t' => $tid]);
        orderMetaSave((int)$from['id'], $tid, ['inv_done' => 0]);
        db_update('orders', ['status' => 'cancelled', 'subtotal' => 0, 'tax' => 0, 'service_charge' => 0, 'discount' => 0, 'total' => 0,
            'notes' => 'Merged into ' . $into['order_no']], ['id' => $from['id']]);
        orderStatusLog((int)$from['id'], 'merged');
        if ($from['table_id'] && (int)$from['table_id'] !== (int)$into['table_id']
            && !db_val('SELECT id FROM ' . tbl('orders') . " WHERE table_id = :tb AND tenant_id = :t AND status NOT IN ('completed','cancelled') LIMIT 1", [':tb' => $from['table_id'], ':t' => $tid])) {
            db_update('tables', ['status' => 'free'], ['id' => $from['table_id']]);
        }
        posRecompute($tid, (int)$into['id']);
        jsonSuccess('Orders merged.', ['order' => posOrderFull($tid, (int)$into['id'])]);
    }

    // v1.21: bills made while the internet was down, sent once it is back.
    if ($action === 'offline_sync') {
        if (!planHasFeature($tid, 'offline_pos')) { jsonError('Offline billing is not included in your plan.', 403); }
        $done = [];
        foreach (array_slice((array)($b['bills'] ?? []), 0, 100) as $bill) {
            $lid = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($bill['local_id'] ?? ''));
            if ($lid === '' || strlen($lid) > 40) continue;
            $have = db_one('SELECT o.id, o.order_no FROM ' . tbl('offline_bills') . ' ob JOIN ' . tbl('orders') . ' o ON o.id = ob.order_id WHERE ob.tenant_id = :t AND ob.local_id = :l', [':t' => $tid, ':l' => $lid]);
            if ($have) { $done[] = ['local_id' => $lid, 'order_id' => (int)$have['id'], 'order_no' => $have['order_no'], 'dup' => true]; continue; }
            // Only dishes still on the menu (posPriceLines would stop the whole sync on a missing one).
            $okItems = array_values(array_filter((array)($bill['items'] ?? []), fn($ci) => is_array($ci) && (int)($ci['id'] ?? 0) > 0
                && db_val('SELECT id FROM ' . tbl('items') . ' WHERE id = :i AND tenant_id = :t AND status = 1', [':i' => (int)$ci['id'], ':t' => $tid])));
            $lines = $okItems ? posPriceLines($tid, $okItems) : [];
            if (!$lines) { $done[] = ['local_id' => $lid, 'error' => 'No valid items']; continue; }
            $type = in_array($bill['order_type'] ?? '', ['dinein', 'takeaway', 'delivery'], true) ? $bill['order_type'] : 'takeaway';
            $tableId = (int)($bill['table_id'] ?? 0) ?: null;
            if ($tableId && !db_val('SELECT id FROM ' . tbl('tables') . ' WHERE id = :i AND tenant_id = :t', [':i' => $tableId, ':t' => $tid])) { $tableId = null; }
            $ts = strtotime((string)($bill['created_at'] ?? '')) ?: time();
            if ($ts > time() + 300 || $ts < time() - 7 * 86400) { $ts = time(); }
            $offTotal = round((float)($bill['total'] ?? 0), 2);
            $orderId = (int)db_insert('orders', [
                'tenant_id' => $tid, 'order_no' => nextOrderNo($tid), 'table_id' => $type === 'dinein' ? $tableId : null,
                'customer_name' => mb_substr(trim((string)($bill['customer_name'] ?? '')), 0, 120) ?: 'Walk-in',
                'customer_mobile' => preg_replace('/\D/', '', (string)($bill['customer_mobile'] ?? '')) ?: null,
                'order_type' => $type, 'payment_mode' => 'cash', 'payment_status' => 'paid', 'status' => 'completed',
                'notes' => mb_substr('Offline bill ' . $lid . ($offTotal > 0 ? ' (' . money($offTotal) . ')' : ''), 0, 255),
                'created_at' => date('Y-m-d H:i:s', $ts),
            ]);
            foreach ($lines as $ln) { $ln['order_id'] = $orderId; db_insert('order_items', $ln); }
            orderAfterCreate($orderId, $tid, 'pos');
            $o = posRecompute($tid, $orderId);
            $pays = [];
            foreach ((array)($bill['payments'] ?? []) as $p) {
                $mode = in_array($p['mode'] ?? '', ['cash', 'upi', 'card'], true) ? $p['mode'] : 'cash';
                $amt = round((float)($p['amount'] ?? 0), 2);
                if ($amt > 0) $pays[] = ['mode' => $mode, 'amount' => $amt];
            }
            if (!$pays) { $pays[] = ['mode' => 'cash', 'amount' => (float)$o['total']]; }
            // Payments were taken on the offline total; keep the server total as the bill, note the gap if prices changed.
            $paid = round(array_sum(array_column($pays, 'amount')), 2);
            if (abs($paid - (float)$o['total']) > 0.009) {
                $last = count($pays) - 1; $pays[$last]['amount'] = round(max(0, $pays[$last]['amount'] + (float)$o['total'] - $paid), 2);
                db_update('orders', ['notes' => mb_substr('Offline bill ' . $lid . ': collected ' . money($paid) . ', menu price now ' . money($o['total']), 0, 255)], ['id' => $orderId]);
            }
            foreach ($pays as $p) { if ($p['amount'] > 0) db_insert('order_payments', ['order_id' => $orderId, 'tenant_id' => $tid, 'mode' => $p['mode'], 'amount' => $p['amount'], 'ref' => 'offline']); }
            $modes = array_values(array_unique(array_column($pays, 'mode')));
            db_update('orders', ['payment_mode' => count($modes) === 1 ? $modes[0] : 'split', 'created_at' => date('Y-m-d H:i:s', $ts)], ['id' => $orderId]);
            orderAfterStatus($orderId, $tid, 'completed');
            db_insert('offline_bills', ['tenant_id' => $tid, 'local_id' => $lid, 'order_id' => $orderId]);
            $done[] = ['local_id' => $lid, 'order_id' => $orderId, 'order_no' => $o['order_no'], 'total' => (float)$o['total']];
        }
        $ok = count(array_filter($done, fn($d) => empty($d['error'])));
        jsonSuccess($ok . ' offline bill(s) saved.', ['results' => $done]);
    }

    if ($action === 'settings_save') {
        tsetSave($tid, 'round_off', !empty($b['round_off']) ? '1' : '0');
        tsetSave($tid, 'upi_id', mb_substr(preg_replace('/\s+/', '', (string)($b['upi_id'] ?? '')), 0, 80));
        tsetSave($tid, 'fssai', mb_substr(preg_replace('/\D/', '', (string)($b['fssai'] ?? '')), 0, 14));
        tsetSave($tid, 'bill_footer', mb_substr(trim((string)($b['bill_footer'] ?? '')), 0, 200));
        tsetSave($tid, 'bill_width', ($b['width'] ?? '80') === '58' ? '58' : '80');
        tsetSave($tid, 'agg_zomato', (string)max(0, min(60, (float)($b['agg_zomato'] ?? 0))));
        tsetSave($tid, 'agg_swiggy', (string)max(0, min(60, (float)($b['agg_swiggy'] ?? 0))));
        $pin = (string)($b['new_pin'] ?? '');
        if ($pin !== '') {
            if (!preg_match('/^\d{4,6}$/', $pin)) { jsonError('Manager PIN must be 4–6 digits.'); }
            tsetSave($tid, 'manager_pin', password_hash($pin, PASSWORD_DEFAULT));
        }
        if (!empty($b['clear_pin'])) { tsetSave($tid, 'manager_pin', ''); }
        jsonSuccess('POS settings saved.');
    }

    jsonError('Unknown action.', 404);
} catch (Throwable $e) {
    error_log('api/pos.php: ' . $e->getMessage());
    jsonError('Something went wrong. Please try again.', 500);
}
