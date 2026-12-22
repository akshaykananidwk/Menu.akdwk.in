<?php
/**
 * Orders API — MIXED auth.
 *   place    : PUBLIC (customer ordering, no login/csrf) — server re-prices from DB.
 *   feedback : PUBLIC (customer rating) — tenant resolved by slug.
 *   list     : client OR staff session — live orders for current tenant.
 *   status   : client OR staff session (csrf) — advance order status.
 * Contract: JSON {status,message,data}. Multi-tenant isolation everywhere.
 */
require_once dirname(__DIR__) . '/config/config.php';
require_once __DIR__ . '/_coupon_lib.php';   // shared coupon evaluation
header('Content-Type: application/json; charset=utf-8');

$action = $_GET['action'] ?? '';

/** Decode a JSON request body into an array (fallback to $_POST). */
function jsonBody(): array {
    $raw = file_get_contents('php://input');
    if ($raw !== '' && $raw !== false) {
        $data = json_decode($raw, true);
        if (is_array($data)) return $data;
    }
    return $_POST;
}

/** Resolve the current tenant id for a client OR staff session; 0 if neither. */
function orderTenantId(): int {
    if (isClient() || isStaff()) { return (int)currentTenantId(); }
    return 0;
}

try {
    switch ($action) {

        // =================================================================
        // PLACE (PUBLIC) — no login, no csrf, but strictly validated.
        // =================================================================
        case 'place': {
            $body = jsonBody();
            $slug        = trim((string)($body['slug'] ?? ''));
            $tableToken  = trim((string)($body['table_token'] ?? ''));
            $staffId     = (int)($body['staff_id'] ?? 0);
            $custName    = trim((string)($body['customer_name'] ?? ''));
            $custMobile  = preg_replace('/[^0-9]/', '', (string)($body['customer_mobile'] ?? ''));
            $orderType   = in_array($body['order_type'] ?? '', ['dinein', 'takeaway', 'delivery'], true)
                           ? $body['order_type'] : 'dinein';
            $couponCode  = strtoupper(trim((string)($body['coupon_code'] ?? '')));
            $items       = $body['items'] ?? [];

            if (!is_array($items) || count($items) === 0) { jsonError('Your cart is empty.'); }
            if ($custName === '') { jsonError('Please enter your name.'); }

            // --- Resolve tenant server-side: prefer table token, else slug. ---
            $tenant = null; $table = null;
            if ($tableToken !== '') {
                $table = db_one('SELECT * FROM ' . tbl('tables') . ' WHERE qr_token = :q', [':q' => $tableToken]);
                if ($table) { $tenant = db_one('SELECT * FROM ' . tbl('tenants') . ' WHERE id = :i', [':i' => $table['tenant_id']]); }
            }
            if (!$tenant && $slug !== '') {
                $tenant = db_one('SELECT * FROM ' . tbl('tenants') . ' WHERE slug = :s', [':s' => $slug]);
            }
            if (!$tenant) { jsonError('Restaurant not found.', 404); }
            // A table token from another tenant must never be honoured.
            if ($table && (int)$table['tenant_id'] !== (int)$tenant['id']) { $table = null; }

            if ($tenant['status'] !== 'active') { jsonError('Ordering is currently unavailable.'); }
            // v1.21: self-order kiosk (valid kiosk key of this restaurant) works even when QR ordering is off.
            $kioskT = (function_exists('kioskTenant') && !empty($body['kiosk_key'])) ? kioskTenant((string)$body['kiosk_key']) : null;
            $isKiosk = $kioskT && (int)$kioskT['id'] === (int)$tenant['id'];
            if (!$isKiosk && ($tenant['ordering_mode'] ?? 'view_only') === 'view_only') { jsonError('Online ordering is disabled.'); }

            $tid = (int)$tenant['id'];

            // --- Plan features: staff orders need waiter_ordering, guest orders direct_ordering. ---
            $byStaff = isStaff() && (int)currentTenantId() === $tid;
            if ($byStaff && !planHasFeature($tid, 'waiter_ordering')) {
                jsonError('Waiter ordering is not included in this restaurant\'s plan.', 403);
            }
            if (!$byStaff && !isClient() && !$isKiosk && !planHasFeature($tid, 'direct_ordering')) {
                jsonError('Online ordering is not available for this restaurant right now. Please order at the counter.', 403);
            }

            // --- Validate staff (optional; waiter of this tenant only). ---
            $validStaffId = null;
            if ($staffId > 0) {
                $st = db_one('SELECT id FROM ' . tbl('staff') . ' WHERE id = :i AND tenant_id = :t',
                    [':i' => $staffId, ':t' => $tid]);
                if ($st) { $validStaffId = (int)$st['id']; }
            }

            // --- Re-price every line from the DB (never trust client prices). ---
            $subtotal = 0.0;
            $lines = [];
            foreach ($items as $ci) {
                // v1.19 combo / meal (priced from the combos table).
                if (is_array($ci) && !empty($ci['combo_id'])) {
                    $cl = growthComboLine($tid, $ci);
                    $subtotal += $cl['total']; $lines[] = $cl;
                    continue;
                }
                $itemId = (int)($ci['id'] ?? 0);
                if ($itemId <= 0) continue;
                $dbItem = db_one('SELECT * FROM ' . tbl('items') . '
                                  WHERE id = :i AND tenant_id = :t AND status = 1',
                    [':i' => $itemId, ':t' => $tid]);
                if (!$dbItem) { jsonError('One or more items are no longer available.'); }
                $planIds = planAllowedItemIds($tid);
                if ($planIds !== null && !in_array($itemId, $planIds, true)) {
                    jsonError('"' . $dbItem['name'] . '" is not available right now.');
                }
                if ((int)$dbItem['is_available'] === 0) { jsonError('"' . $dbItem['name'] . '" is sold out.'); }

                // Base unit price = discount price when set, else regular price.
                $unit = ($dbItem['discount_price'] !== null && (float)$dbItem['discount_price'] > 0)
                        ? (float)$dbItem['discount_price'] : (float)$dbItem['price'];

                // Variant: replace base price with the DB variant price if matched.
                $variantLabel = trim((string)($ci['variant'] ?? ''));
                if ($variantLabel !== '') {
                    $v = db_one('SELECT label, price FROM ' . tbl('item_variants') . '
                                 WHERE item_id = :i AND label = :l', [':i' => $itemId, ':l' => $variantLabel]);
                    if ($v) { $unit = (float)$v['price']; $variantLabel = $v['label']; }
                    else { $variantLabel = ''; }
                }
                // v1.19 happy hours (same price the menu shows right now).
                $unit = growthLineUnit($tid, $dbItem, $unit);

                // Add-ons: re-read each chosen add-on price from the DB.
                $chosenAddons = [];
                if (!empty($ci['addons']) && is_array($ci['addons'])) {
                    foreach ($ci['addons'] as $ad) {
                        $adName = trim((string)($ad['name'] ?? ''));
                        if ($adName === '') continue;
                        $dbAd = db_one('SELECT name, price FROM ' . tbl('item_addons') . '
                                        WHERE item_id = :i AND name = :n', [':i' => $itemId, ':n' => $adName]);
                        if ($dbAd) {
                            $unit += (float)$dbAd['price'];
                            $chosenAddons[] = ['name' => $dbAd['name'], 'price' => (float)$dbAd['price']];
                        }
                    }
                }

                $qty = max(1, (int)($ci['qty'] ?? 1));
                $lineTotal = round($unit * $qty, 2);
                $subtotal += $lineTotal;

                $lines[] = [
                    'item_id'       => $itemId,
                    'item_name'     => $dbItem['name'],
                    'variant_label' => $variantLabel !== '' ? $variantLabel : null,
                    'addons_json'   => $chosenAddons ? json_encode($chosenAddons, JSON_UNESCAPED_UNICODE) : null,
                    'qty'           => $qty,
                    'price'         => round($unit, 2),
                    'total'         => $lineTotal,
                    'notes'         => trim(implode(' · ', array_filter([growthSpiceNote($tid, $itemId, trim((string)($ci['spice'] ?? ''))), trim((string)($ci['notes'] ?? ''))]))) ?: null,
                ];
            }
            if (!$lines) { jsonError('No valid items in your order.'); }

            // --- Taxes & charges from tenant settings. ---
            $subtotal = round($subtotal, 2);
            $tax     = round($subtotal * ((float)$tenant['cgst'] + (float)$tenant['sgst']) / 100, 2);
            $service = round($subtotal * (float)$tenant['service_charge'] / 100, 2);

            // --- Coupon: ALWAYS re-validate + recompute server-side (never trust client). ---
            $discount    = 0.0;
            $appliedCode = null;
            $usedCoupon  = null;
            if ($couponCode !== '' && !planHasFeature($tid, 'coupons')) { $couponCode = ''; } // plan feature
            if ($couponCode !== '') {
                $cRes = couponEvaluate($tid, $couponCode, $subtotal, $tenant['currency'] ?: '₹');
                if ($cRes['valid']) {
                    $discount    = (float)$cRes['discount'];
                    $appliedCode = $cRes['code'];
                    $usedCoupon  = $cRes['coupon'];
                }
                // Invalid coupon at checkout is ignored silently (order still goes through un-discounted).
            }

            // --- Loyalty redemption (server-authoritative; safe/optional). ---
            $lcfg = loyaltyConfig($tid);
            $loyaltyDiscount = 0.0; $pointsUsed = 0;
            try {
                if ($lcfg['enabled'] && $custMobile !== '' && !empty($body['redeem_points'])) {
                    $bal = loyaltyBalance($tid, $custMobile);
                    if ($bal >= $lcfg['min_redeem']) {
                        $dueBefore = (int)floor($subtotal + $tax + $service - $discount);
                        $maxByPct  = (int)floor($subtotal * $lcfg['max_redeem_pct'] / 100);
                        $redeem    = (int)min($bal, $maxByPct, max(0, $dueBefore)); // 1 point = 1 unit
                        if ($redeem > 0) { $pointsUsed = $redeem; $loyaltyDiscount = (float)$redeem; }
                    }
                }
            } catch (Throwable $e) { error_log('loyalty redeem: ' . $e->getMessage()); $loyaltyDiscount = 0.0; $pointsUsed = 0; }

            // --- v1.19 rewards: membership units, stamp reward, friend referral. ---
            $growth = growthCheckout($tid, $body, $lines, $subtotal, $custMobile);
            $loyaltyDiscount = round($loyaltyDiscount + $growth['discount'], 2);

            $total = round($subtotal + $tax + $service - $discount - $loyaltyDiscount, 2);
            if ($total < 0) { $total = 0.0; }

            // --- Delivery / pre-order (v1.18): charge, area check, time slot, COD OTP. ---
            $metaExtra = [];
            $scheduleIn = trim((string)($body['schedule'] ?? ''));
            // Only when the restaurant switched on Delivery (v1.18); otherwise the old flow is unchanged.
            $dcfg = deliveryConfig($tid);
            if ($orderType === 'delivery' && !$table && $dcfg['enabled'] && planHasFeature($tid, 'delivery')) {
                $dl = is_array($body['delivery'] ?? null) ? $body['delivery'] : [];
                $addr = mb_substr(trim((string)($dl['address'] ?? '')), 0, 255);
                if (mb_strlen($addr) < 8) { jsonError('Please enter your full delivery address.'); }
                if (!preg_match('/^[6-9]\d{9}$/', substr($custMobile, -10))) { jsonError('Please enter a valid 10-digit mobile number for delivery.'); }
                $dlat = isset($dl['lat']) && $dl['lat'] !== '' ? (float)$dl['lat'] : null;
                $dlng = isset($dl['lng']) && $dl['lng'] !== '' ? (float)$dl['lng'] : null;
                $quote = deliveryQuote($tid, $dlat, $dlng, $subtotal);
                if (!$quote['ok']) { jsonError($quote['message']); }
                $total = round($total + $quote['charge'], 2);
                // Cash on delivery: optional OTP on the customer's WhatsApp, optional limit.
                $payCapD = tenantPaymentConfig($tid);
                $onlineOk = $payCapD['razorpay_enabled'];
                if (!$dcfg['cod'] && !$onlineOk) { jsonError('Delivery orders need online payment, which is not set up yet. Please choose takeaway.'); }
                $isCod = $dcfg['cod'] && !($dcfg['cod_limit'] > 0 && $total > $dcfg['cod_limit']);
                if (!$isCod && !$onlineOk) { jsonError('Cash on delivery is allowed only up to ' . money($dcfg['cod_limit']) . '. Please reduce the order or choose takeaway.'); }
                if ($isCod && $dcfg['cod_otp'] && !verifyOtp(substr($custMobile, -10), trim((string)($body['otp'] ?? '')), 'cod')) {
                    jsonError('Please enter the 6-digit code sent to your WhatsApp to confirm this order.', 400, ['need_otp' => true]);
                }
                $metaExtra = ['address' => $addr, 'landmark' => mb_substr(trim((string)($dl['landmark'] ?? '')), 0, 160) ?: null,
                              'lat' => $dlat, 'lng' => $dlng, 'distance_km' => $quote['km'], 'delivery_charge' => $quote['charge'],
                              'delivery_status' => 'pending', 'cod' => $isCod ? 1 : 0];
            }
            if ($scheduleIn !== '' && in_array($orderType, ['delivery', 'takeaway'], true) && !$table && ($dcfg['enabled'] || $dcfg['takeaway'])) {
                $okSlots = array_column(deliverySlots($tid), 'value');
                if (!in_array($scheduleIn, $okSlots, true)) { jsonError('That time slot is no longer available. Please choose another time.'); }
                $metaExtra['scheduled_for'] = $scheduleIn . ':00';
            }
            [$total, $roundOff] = applyRoundOff($tid, $total);
            if ($roundOff != 0) { $metaExtra['round_off'] = $roundOff; }
            // Store coupon + loyalty together in the orders.discount column.
            $discount = round($discount + $loyaltyDiscount, 2);

            // --- Persist order + items. ---
            $orderNo = nextOrderNo($tid);
            $orderId = db_insert('orders', [
                'tenant_id'       => $tid,
                'order_no'        => $orderNo,
                'table_id'        => $table['id'] ?? null,
                'staff_id'        => $validStaffId,
                'customer_name'   => $custName,
                'customer_mobile' => $custMobile ?: null,
                'order_type'      => $orderType,
                'subtotal'        => $subtotal,
                'tax'             => $tax,
                'service_charge'  => $service,
                'discount'        => $discount,
                'total'           => $total,
                'coupon_code'     => $appliedCode,
                'payment_mode'    => 'counter',
                'payment_status'  => 'pending',
                'status'          => 'new',
            ]);
            foreach ($lines as $ln) {
                $ln['order_id'] = $orderId;
                db_insert('order_items', $ln);
            }
            // v1.18: meta (source, delivery, schedule), status log, stock consumption.
            orderAfterCreate((int)$orderId, $tid, $byStaff ? 'waiter' : ($isKiosk ? 'kiosk' : 'qr'), $metaExtra);
            if ($metaExtra && !empty($metaExtra['delivery_status']) && !empty($metaExtra['delivery_charge'])) {
                // keep the delivery charge visible on the bill
                db_update('orders', ['notes' => 'Delivery charge ' . money($metaExtra['delivery_charge'])], ['id' => $orderId]);
            }
            // v1.19: record rewards, gift-card payment, birthday.
            $gAfter = growthAfterPlace((int)$orderId, $tid, $growth, (float)$total, $custMobile, $custName, $body, $orderNo);
            // Consume one coupon use atomically (only when actually applied).
            if ($usedCoupon) {
                db_query('UPDATE ' . tbl('coupons') . ' SET used_count = used_count + 1 WHERE id = :id AND tenant_id = :t',
                    [':id' => $usedCoupon['id'], ':t' => $tid]);
            }
            // Mark the table occupied for dine-in orders.
            if ($table && $orderType === 'dinein') {
                db_update('tables', ['status' => 'occupied'], ['id' => $table['id']]);
            }

            // --- Notify owner via WhatsApp (non-blocking, must not break the order). ---
            try {
                $notify = $tenant['whatsapp_no'] ?: $tenant['mobile'];
                if ($notify) {
                    $summary = implode(', ', array_map(fn($l) => $l['qty'] . '× ' . $l['item_name'], $lines));
                    sendWaTemplate('new_order', $notify, [
                        'order_no' => $orderNo,
                        'table_no' => $table['table_no'] ?? '-',
                        'items'    => $summary,
                        'total'    => money($total, $tenant['currency'] ?? null),
                    ], null, $tid);
                }
            } catch (Throwable $e) {
                error_log('new_order WA failed: ' . $e->getMessage());
            }

            // --- Loyalty: redeem + earn (fire-and-forget; never breaks the order). ---
            $pointsEarned = 0; $pointsBalance = null;
            try {
                if ($lcfg['enabled'] && $custMobile !== '') {
                    if ($pointsUsed > 0) {
                        loyaltyAdd($tid, $custMobile, -$pointsUsed, 'redeem', $orderId, 'Redeemed on ' . $orderNo);
                    }
                    $pointsEarned = (int)floor($subtotal * $lcfg['earn_percent'] / 100);
                    if ($pointsEarned > 0) {
                        loyaltyAdd($tid, $custMobile, $pointsEarned, 'earn', $orderId, 'Earned on ' . $orderNo);
                    }
                    $pointsBalance = loyaltyBalance($tid, $custMobile);
                }
            } catch (Throwable $e) { error_log('loyalty award: ' . $e->getMessage()); }

            $payCap = tenantPaymentConfig($tid);
            jsonSuccess('Order placed successfully.', [
                'order_id'       => $orderId,
                'order_no'       => $orderNo,
                'total'          => $total,
                'pay_online'     => ($payCap['razorpay_enabled'] && $total > 0 && $gAfter['gift_used'] <= 0),
                'gift_used'      => $gAfter['gift_used'],
                'due'            => $gAfter['due'],
                'saved'          => $growth['discount'],
                'token'          => orderTrackToken((int)$orderId, $tid),
                'points_earned'  => $pointsEarned,
                'points_used'    => $pointsUsed,
                'points_balance' => $pointsBalance,
                'track_url'      => orderTrackUrl((int)$orderId, $tid),
                'scheduled_for'  => $metaExtra['scheduled_for'] ?? null,
            ]);
            break;
        }

        // =================================================================
        // FEEDBACK (PUBLIC) — {order_id, slug, rating, comment?}
        // =================================================================
        case 'feedback': {
            $body   = jsonBody();
            $orderId = (int)($body['order_id'] ?? 0);
            $slug    = trim((string)($body['slug'] ?? ''));
            $rating  = (int)($body['rating'] ?? 0);
            $comment = trim((string)($body['comment'] ?? ''));

            if ($rating < 1 || $rating > 5) { jsonError('Please provide a rating between 1 and 5.'); }
            $tenant = db_one('SELECT * FROM ' . tbl('tenants') . ' WHERE slug = :s', [':s' => $slug]);
            if (!$tenant) { jsonError('Restaurant not found.', 404); }
            $tid = (int)$tenant['id'];
            if (!planHasFeature($tid, 'feedback')) { jsonSuccess('Thank you!'); } // plan feature: not stored

            // Verify the order belongs to this tenant before storing feedback.
            $order = db_one('SELECT * FROM ' . tbl('orders') . ' WHERE id = :i AND tenant_id = :t',
                [':i' => $orderId, ':t' => $tid]);
            if (!$order) { jsonError('Order not found.', 404); }

            db_insert('feedback', [
                'tenant_id'     => $tid,
                'order_id'      => $orderId,
                'customer_name' => $order['customer_name'],
                'mobile'        => $order['customer_mobile'],
                'rating'        => $rating,
                'comment'       => $comment ?: null,
            ]);
            growthLowRatingAlert($tid, $order, $rating, $comment);   // v1.19: owner alert for 1–2★
            jsonSuccess('Thank you for your feedback!');
            break;
        }

        // =================================================================
        // LIST (client OR staff) — live orders for the current tenant.
        // =================================================================
        case 'list': {
            $tid = orderTenantId();
            if (!$tid) { jsonError('Unauthorized.', 401); }

            // Optional status filter; supports comma list (e.g. new,accepted,preparing).
            $statusFilter = trim((string)($_GET['status'] ?? ''));
            $scope  = (string)($_GET['scope'] ?? '');
            $params = [':t' => $tid];
            $where  = 'o.tenant_id = :t';
            $limit  = 300;
            if ($statusFilter !== '') {
                $allowed = ['new', 'accepted', 'preparing', 'ready', 'served', 'completed', 'cancelled'];
                $wanted  = array_values(array_intersect(array_map('trim', explode(',', $statusFilter)), $allowed));
                if ($wanted) {
                    $in = [];
                    foreach ($wanted as $k => $s) { $in[] = ":s$k"; $params[":s$k"] = $s; }
                    $where .= ' AND o.status IN (' . implode(',', $in) . ')';
                }
            }

            if ($scope === 'board') {
                // Live board: every open order (whatever its age) + orders finished
                // in the current business day (from 4 AM, so late-night service stays together).
                $cut = date('H') >= 4 ? date('Y-m-d 04:00:00') : date('Y-m-d 04:00:00', strtotime('-1 day'));
                $where .= " AND (o.status NOT IN ('completed','cancelled') OR COALESCE(o.updated_at, o.created_at) >= :cut)";
                $params[':cut'] = $cut;
                $limit = 500;
            } elseif ($scope === 'history') {
                // History table: a date range (default last 30 days), newest first.
                $isDate = fn($d) => (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$d);
                $from = $isDate($_GET['from'] ?? '') ? $_GET['from'] : date('Y-m-d', strtotime('-30 days'));
                $to   = $isDate($_GET['to'] ?? '')   ? $_GET['to']   : date('Y-m-d');
                $where .= ' AND o.created_at >= :f AND o.created_at < DATE_ADD(:to, INTERVAL 1 DAY)';
                $params[':f'] = $from . ' 00:00:00'; $params[':to'] = $to;
                $limit = 2000;
            }

            $orders = db_all('SELECT o.*, t.table_no, s.name AS staff_name
                              FROM ' . tbl('orders') . ' o
                              LEFT JOIN ' . tbl('tables') . ' t ON t.id = o.table_id
                              LEFT JOIN ' . tbl('staff') . ' s ON s.id = o.staff_id
                              WHERE ' . $where . '
                              ORDER BY o.id DESC LIMIT ' . (int)$limit, $params);

            // All items in ONE query (was one query per order on every 5-second poll).
            $byOrder = []; $ids = [];
            if ($orders) {
                $ids = array_map(fn($o) => (int)$o['id'], $orders);
                foreach (db_all('SELECT order_id, item_id, item_name, variant_label, addons_json, qty, price, total, notes
                                 FROM ' . tbl('order_items') . ' WHERE order_id IN (' . implode(',', $ids) . ') ORDER BY id') as $it) {
                    $oid = (int)$it['order_id']; unset($it['order_id']);
                    $byOrder[$oid][] = $it;
                }
            }
            foreach ($orders as &$o) { $o['items'] = $byOrder[(int)$o['id']] ?? []; }
            unset($o);
            // v1.18: kitchen station per line + delivery / pre-order details.
            $stMap = stationMapForItems($tid);
            $metaBy = [];
            if ($ids) {
                try {
                    foreach (db_all('SELECT order_id, source, scheduled_for, address, landmark, delivery_status, delivery_charge, round_off, nc, track_token FROM ' . tbl('order_meta') . ' WHERE order_id IN (' . implode(',', $ids) . ')') as $mr) { $metaBy[(int)$mr['order_id']] = $mr; }
                } catch (Throwable $e) {}
            }
            foreach ($orders as &$o) {
                foreach ($o['items'] as &$it) {
                    $it['station_id'] = $stMap[(int)$it['item_id']] ?? 0;
                    // POS item-discount tag is for the bill only, not the kitchen.
                    if (!empty($it['notes'])) { $it['notes'] = trim(preg_replace('/\s*\[-[\d.]+%\]$/', '', (string)$it['notes'])) ?: null; }
                }
                unset($it);
                $o['meta'] = $metaBy[(int)$o['id']] ?? null;
            }
            unset($o);
            // v1.21: cloud-kitchen brand label per order.
            if ($ids && function_exists('bizOrderBrandNames') && planHasFeature($tid, 'cloud_brands')) {
                $bn = bizOrderBrandNames($tid, $ids);
                foreach ($orders as &$o) { $o['brand'] = $bn[(int)$o['id']] ?? null; }
                unset($o);
            }
            jsonSuccess('', ['orders' => $orders]);
            break;
        }

        // =================================================================
        // STATUS (client OR staff, csrf) — {order_id, status}
        // =================================================================
        case 'status': {
            if ($_SERVER['REQUEST_METHOD'] === 'POST') { csrfCheck(); }
            $tid = orderTenantId();
            if (!$tid) { jsonError('Unauthorized.', 401); }

            $orderId = (int)($_POST['order_id'] ?? 0);
            $newStatus = trim((string)($_POST['status'] ?? ''));
            $allowed = ['new', 'accepted', 'preparing', 'ready', 'served', 'completed', 'cancelled'];
            if (!in_array($newStatus, $allowed, true)) { jsonError('Invalid status.'); }

            // Tenant isolation: the order must belong to the current tenant.
            $order = db_one('SELECT * FROM ' . tbl('orders') . ' WHERE id = :i AND tenant_id = :t',
                [':i' => $orderId, ':t' => $tid]);
            if (!$order) { jsonError('Order not found.', 404); }

            // v1.20: staff permissions (owners are never limited; defaults keep the old behaviour).
            if ($newStatus === 'cancelled' && $order['status'] !== 'cancelled' && !isClient() && function_exists('staffCan')) {
                // v1.21: owner approval flow — staff can ask the owner instead of being stopped.
                $apprOn = function_exists('apprConfig') && apprConfig($tid)['on'];
                $askOwner = $apprOn && !empty($_POST['ask_owner']);
                if (!staffCan('cancel_order') && !$askOwner) { jsonError('You are not allowed to cancel orders. Please ask the manager.', 403, $apprOn ? ['need_approval' => true, 'kind' => 'cancel'] : []); }
                if (staffCan('cancel_reason') && trim((string)($_POST['reason'] ?? '')) === '') { jsonError('Please type the reason for cancelling.', 422, ['need_reason' => true]); }
                $apprAmt = $apprOn ? apprConfig($tid)['amount'] : 0;
                if ($apprOn && ($askOwner || ($apprAmt > 0 && (float)$order['total'] > $apprAmt))) {
                    if (!$askOwner) { jsonError('Cancelling a bill above ' . money($apprAmt) . ' needs the owner\'s approval.', 403, ['need_approval' => true, 'kind' => 'cancel']); }
                    $pend = db_val('SELECT id FROM ' . tbl('approvals') . " WHERE tenant_id = :t AND kind = 'cancel' AND order_id = :o AND status = 'pending'", [':t' => $tid, ':o' => $orderId]);
                    if ($pend) { jsonSuccess('Already waiting for the owner.', ['approval_id' => (int)$pend, 'pending' => true]); }
                    $ap = apprCreate($tid, 'cancel', $orderId, (float)$order['total'], 'Cancel order ' . $order['order_no'], trim((string)($_POST['reason'] ?? '')));
                    jsonSuccess('Sent to the owner for approval. The order will be cancelled when the owner approves.', ['approval_id' => (int)$ap['id'], 'pending' => true]);
                }
            }
            $GLOBALS['AK_PREV_STATUS'] = $order['status'];

            db_update('orders', ['status' => $newStatus, 'updated_at' => date('Y-m-d H:i:s')], ['id' => $orderId]);
            if ($newStatus !== $order['status']) { orderAfterStatus($orderId, $tid, $newStatus); }

            // Free the table once the order is fully done.
            if (in_array($newStatus, ['completed', 'cancelled'], true) && $order['table_id']) {
                db_update('tables', ['status' => 'free'], ['id' => $order['table_id']]);
            }

            // Customer WhatsApp notifications on key transitions (non-blocking).
            if (in_array($newStatus, ['ready', 'completed'], true) && !empty($order['customer_mobile'])) {
                try {
                    $tpl = $newStatus === 'ready' ? 'order_ready' : 'order_completed';
                    $billUrl = orderBillUrl($order);
                    sendWaTemplate($tpl, $order['customer_mobile'], [
                        'order_no'    => $order['order_no'],
                        'total'       => money($order['total']),
                        'invoice_url' => $billUrl,
                        'bill_url'    => $billUrl,
                    ], null, $tid);
                } catch (Throwable $e) {
                    error_log('status WA failed: ' . $e->getMessage());
                }
            }
            jsonSuccess('Order updated.', ['order_id' => $orderId, 'status' => $newStatus]);
            break;
        }

        // =================================================================
        // COLLECT (client OR staff, csrf) — POS payment collection.
        // {order_id, payment_mode, payment_status?, amount_received?}
        // Marks the order completed + records how payment was collected.
        // =================================================================
        case 'collect': {
            if ($_SERVER['REQUEST_METHOD'] === 'POST') { csrfCheck(); }
            $tid = orderTenantId();
            if (!$tid) { jsonError('Unauthorized.', 401); }

            $orderId = (int)($_POST['order_id'] ?? 0);
            $mode    = strtolower(trim((string)($_POST['payment_mode'] ?? '')));
            $allowedModes = ['cash', 'upi', 'card', 'bank', 'online', 'due'];
            if (!in_array($mode, $allowedModes, true)) { jsonError('Invalid payment mode.'); }

            // Tenant isolation: the order must belong to the current tenant.
            $order = db_one('SELECT * FROM ' . tbl('orders') . ' WHERE id = :i AND tenant_id = :t',
                [':i' => $orderId, ':t' => $tid]);
            if (!$order) { jsonError('Order not found.', 404); }
            if (!isClient() && function_exists('staffCan') && !staffCan('collect_payment')) {
                jsonError('You are not allowed to collect payment. Please ask the cashier.', 403);
            }

            // "Due" means collected later -> keep it pending; everything else is paid.
            $payStatus = ($mode === 'due') ? 'pending'
                       : (in_array($_POST['payment_status'] ?? '', ['pending', 'paid'], true) ? $_POST['payment_status'] : 'paid');
            // Store 'due' as an unpaid cash-style record so the mode column stays meaningful.
            $storeMode = ($mode === 'due') ? 'cash' : $mode;

            // Advance a still-open order to completed; leave already-final states as-is.
            $newStatus = in_array($order['status'], ['completed', 'cancelled'], true) ? $order['status'] : 'completed';

            db_update('orders', [
                'payment_mode'   => $storeMode,
                'payment_status' => $payStatus,
                'status'         => $newStatus,
                'updated_at'     => date('Y-m-d H:i:s'),
            ], ['id' => $orderId]);
            if ($newStatus !== $order['status']) { orderAfterStatus($orderId, $tid, $newStatus); }

            // Free the table once the order is completed.
            if ($newStatus === 'completed' && $order['table_id']) {
                db_update('tables', ['status' => 'free'], ['id' => $order['table_id']]);
            }

            // Fire order_completed only on the first transition into completed.
            if ($newStatus === 'completed' && $order['status'] !== 'completed' && !empty($order['customer_mobile'])) {
                try {
                    $billUrl = orderBillUrl($order);
                    sendWaTemplate('order_completed', $order['customer_mobile'], [
                        'order_no'    => $order['order_no'],
                        'total'       => money($order['total']),
                        'invoice_url' => $billUrl,
                        'bill_url'    => $billUrl,
                    ], null, $tid);
                } catch (Throwable $e) {
                    error_log('collect WA failed: ' . $e->getMessage());
                }
            }

            // v1.20: optional tip collected with the bill.
            $tip = round((float)($_POST['tip'] ?? 0), 2);
            if ($tip > 0 && $tip <= 100000) {
                try {
                    db_insert('order_tips', ['tenant_id' => $tid, 'order_id' => $orderId,
                        'staff_id' => (int)($_POST['tip_staff_id'] ?? 0) ?: ($order['staff_id'] ?: (isStaff() ? (int)$_SESSION['staff_id'] : null)),
                        'amount' => $tip, 'mode' => $storeMode === 'cash' ? 'cash' : $storeMode]);
                } catch (Throwable $e) { }
            }

            jsonSuccess('Payment recorded.', [
                'order_id' => $orderId, 'payment_mode' => $storeMode,
                'payment_status' => $payStatus, 'status' => $newStatus,
            ]);
            break;
        }

        default:
            jsonError('Unknown action.', 404);
    }
} catch (Throwable $e) {
    error_log('api/order.php error: ' . $e->getMessage());
    jsonError('Server error. Please try again.', 500);
}
