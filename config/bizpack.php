<?php
/**
 * v1.21.0 — Business, Online presence & AI pack (features 76–100).
 * Helpers shared by api/biz.php, api/site.php, api/aitools.php, api/guest.php,
 * the public website / directory / kiosk / print pages and small hooks in the
 * order + POS flows. Everything here is additive: when a feature is off (plan
 * switch or restaurant setting) the old behaviour stays exactly the same.
 */

// -----------------------------------------------------------------------------
// Common
// -----------------------------------------------------------------------------

/** Ask Gemini once (with model fallback). Returns '' when AI is off or fails. */
function bizAi(int $tid, string $prompt, string $source, float $temp = 0.6, array $extraParts = []): string {
    if (!trim((string)getSetting('gemini_api_key', ''))) { return ''; }
    if (function_exists('aiSetContext')) { aiSetContext(['user_id' => $tid, 'source' => $source, 'key_owner' => 'platform']); }
    $parts = array_merge([['text' => $prompt]], $extraParts);
    foreach (geminiModelCandidates() as $model) {
        $r = geminiGenerate($parts, $model, ['temperature' => $temp]);
        if ($r['ok']) { return trim((string)$r['text']); }
        if (geminiIsModelGone($r['http'], $r['apiMsg'])) continue;
        break;
    }
    return '';
}

/** First JSON object/array inside an AI answer. */
function bizAiJson(string $text) {
    if ($text === '') return null;
    if (preg_match('/[\[{].*[\]}]/s', $text, $m)) { $j = json_decode($m[0], true); if (is_array($j)) return $j; }
    return null;
}

/** Owner's WhatsApp number. */
function bizOwnerMobile(int $tid): string {
    $t = db_one('SELECT whatsapp_no, mobile FROM ' . tbl('tenants') . ' WHERE id = :t', [':t' => $tid]);
    return (string)(($t['whatsapp_no'] ?? '') ?: ($t['mobile'] ?? ''));
}

/** Short slug-like code. */
function bizCode(string $s, int $max = 30): string {
    $c = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $s), '-'));
    return substr($c !== '' ? $c : 'brand', 0, $max);
}

// -----------------------------------------------------------------------------
// 76 Cloud-kitchen brands
// -----------------------------------------------------------------------------

function bizBrands(int $tid, bool $activeOnly = false): array {
    try {
        return db_all('SELECT * FROM ' . tbl('brands') . ' WHERE tenant_id = :t' . ($activeOnly ? ' AND active = 1' : '') . ' ORDER BY id', [':t' => $tid]);
    } catch (Throwable $e) { return []; }
}

/** category_id => brand_id */
function bizBrandCatMap(int $tid): array {
    $m = [];
    try { foreach (db_all('SELECT category_id, brand_id FROM ' . tbl('brand_categories') . ' WHERE tenant_id = :t', [':t' => $tid]) as $r) { $m[(int)$r['category_id']] = (int)$r['brand_id']; } } catch (Throwable $e) { }
    return $m;
}

/** Brand opened from the menu link /r/{slug}?brand={code} (null = whole menu). */
function bizBrandForMenu(int $tid, string $code): ?array {
    if ($code === '' || !planHasFeature($tid, 'cloud_brands')) return null;
    try {
        $b = db_one('SELECT * FROM ' . tbl('brands') . ' WHERE tenant_id = :t AND code = :c AND active = 1', [':t' => $tid, ':c' => $code]);
    } catch (Throwable $e) { return null; }
    return $b ?: null;
}

/** Keep only the categories of one brand in a menu array (in place). */
function bizFilterMenuByBrand(int $tid, array &$menuData, int $brandId): void {
    $map = bizBrandCatMap($tid);
    $menuData['categories'] = array_values(array_filter($menuData['categories'] ?? [], fn($c) => ($map[(int)$c['id']] ?? 0) === $brandId));
}

/** Tag a new order with its brand: the brand menu it was placed from, else the brand of most of its dishes. */
function bizTagOrderBrand(int $orderId, int $tid, string $source): void {
    try {
        if (!planHasFeature($tid, 'cloud_brands')) return;
        $brandId = 0;
        if (in_array($source, ['qr', 'kiosk'], true) && !empty($_SESSION['ak_brand'][$tid])) { $brandId = (int)$_SESSION['ak_brand'][$tid]; }
        if (!$brandId) {
            $map = bizBrandCatMap($tid);
            if (!$map) return;
            $votes = [];
            foreach (db_all('SELECT i.category_id, oi.total FROM ' . tbl('order_items') . ' oi JOIN ' . tbl('items') . ' i ON i.id = oi.item_id WHERE oi.order_id = :o', [':o' => $orderId]) as $r) {
                $b = $map[(int)$r['category_id']] ?? 0;
                if ($b) { $votes[$b] = ($votes[$b] ?? 0) + (float)$r['total'] + 0.01; }
            }
            if (!$votes) return;
            arsort($votes); $brandId = (int)array_key_first($votes);
        }
        if (!db_val('SELECT id FROM ' . tbl('brands') . ' WHERE id = :b AND tenant_id = :t', [':b' => $brandId, ':t' => $tid])) return;
        db_query('INSERT IGNORE INTO ' . tbl('order_brands') . ' (order_id, tenant_id, brand_id) VALUES (:o, :t, :b)', [':o' => $orderId, ':t' => $tid, ':b' => $brandId]);
    } catch (Throwable $e) { error_log('bizTagOrderBrand: ' . $e->getMessage()); }
}

/** order_id => brand name for a list of orders (KOT / orders board labels). */
function bizOrderBrandNames(int $tid, array $orderIds): array {
    $orderIds = array_values(array_filter(array_map('intval', $orderIds)));
    if (!$orderIds) return [];
    try {
        $rows = db_all('SELECT ob.order_id, b.name FROM ' . tbl('order_brands') . ' ob JOIN ' . tbl('brands') . ' b ON b.id = ob.brand_id WHERE ob.tenant_id = :t AND ob.order_id IN (' . implode(',', $orderIds) . ')', [':t' => $tid]);
    } catch (Throwable $e) { return []; }
    $o = [];
    foreach ($rows as $r) { $o[(int)$r['order_id']] = $r['name']; }
    return $o;
}

// -----------------------------------------------------------------------------
// 77 Owner approval flow
// -----------------------------------------------------------------------------

function apprConfig(int $tid): array {
    return [
        'on'       => planHasFeature($tid, 'approvals') && tset($tid, 'appr_on', '0') === '1',
        'disc_pct' => max(0, (float)tset($tid, 'appr_disc_pct', '20')),   // discount above this % of the bill
        'amount'   => max(0, (float)tset($tid, 'appr_amount', '500')),     // void / NC / cancel above this ₹
        'pin_ok'   => tset($tid, 'appr_pin_ok', '0') === '1',               // manager PIN may still approve
        'mobile'   => (string)tset($tid, 'appr_mobile', ''),
    ];
}

function apprKinds(): array {
    return ['discount' => 'Big discount', 'line_discount' => 'Item discount', 'void_line' => 'Remove item', 'nc' => 'No-charge bill', 'cancel' => 'Cancel order'];
}

/** Create a request and send the owner a WhatsApp link to approve. */
function apprCreate(int $tid, string $kind, ?int $orderId, float $amount, string $detail, string $reason, array $payload = []): array {
    $a = function_exists('staffActor') ? staffActor() : ['type' => 'owner', 'id' => null, 'name' => 'Owner'];
    $token = bin2hex(random_bytes(16));
    $id = (int)db_insert('approvals', ['tenant_id' => $tid, 'kind' => $kind, 'order_id' => $orderId ?: null, 'amount' => round($amount, 2),
        'detail' => mb_substr($detail, 0, 255), 'reason' => mb_substr(trim($reason), 0, 255) ?: null, 'payload' => $payload ? json_encode($payload, JSON_UNESCAPED_UNICODE) : null,
        'by_type' => $a['type'], 'by_id' => $a['id'], 'by_name' => mb_substr((string)$a['name'], 0, 120), 'token' => $token, 'created_at' => date('Y-m-d H:i:s')]);
    try {
        $cfg = apprConfig($tid);
        $to = $cfg['mobile'] !== '' ? $cfg['mobile'] : bizOwnerMobile($tid);
        if ($to !== '') {
            $t = db_one('SELECT restaurant_name FROM ' . tbl('tenants') . ' WHERE id = :t', [':t' => $tid]);
            $msg = "🔐 *Approval needed* — " . ($t['restaurant_name'] ?? '') . "\n" . (apprKinds()[$kind] ?? $kind) . ': ' . $detail
                 . ($amount > 0 ? "\nAmount: " . money($amount) : '') . ($reason !== '' ? "\nReason: " . $reason : '')
                 . "\nAsked by: " . $a['name'] . "\n\nApprove or reject: " . BASE_URL . '/r/approve.php?t=' . $token;
            sendWhatsApp($to, $msg, null, $tid, 'approval', true);
        }
    } catch (Throwable $e) { error_log('apprCreate WA: ' . $e->getMessage()); }
    return db_one('SELECT * FROM ' . tbl('approvals') . ' WHERE id = :i', [':i' => $id]);
}

/**
 * True when the request carries an approved, unused approval for this order
 * (given in the last 60 minutes). It is used up on first success; later calls
 * in the same request keep returning true.
 */
function apprConsume(int $tid, int $approvalId, int $orderId): bool {
    static $ok = [];
    if ($approvalId <= 0) return false;
    if (isset($ok[$approvalId])) return true;
    try {
        $r = db_one('SELECT * FROM ' . tbl('approvals') . " WHERE id = :i AND tenant_id = :t AND status = 'approved' AND used_at IS NULL AND decided_at >= :since",
            [':i' => $approvalId, ':t' => $tid, ':since' => date('Y-m-d H:i:s', time() - 3600)]);
        if (!$r || ((int)$r['order_id'] && (int)$r['order_id'] !== $orderId)) return false;
        $n = db_query('UPDATE ' . tbl('approvals') . " SET used_at = :n, status = 'used' WHERE id = :i AND used_at IS NULL", [':i' => $approvalId, ':n' => date('Y-m-d H:i:s')])->rowCount();
        if ($n < 1) return false;
        return $ok[$approvalId] = true;
    } catch (Throwable $e) { return false; }
}

/**
 * Stop a big discount / void / NC until the owner approves it.
 * $pct = share of the bill, $amount = rupees. Ends the request with need_approval.
 */
function apprGate(int $tid, string $kind, int $orderId, float $amount, float $pct, int $approvalId, string $pin = ''): void {
    $cfg = apprConfig($tid);
    if (!$cfg['on']) return;
    $big = ($cfg['amount'] > 0 && $amount > $cfg['amount']) || (in_array($kind, ['discount', 'line_discount'], true) && $cfg['disc_pct'] > 0 && $pct > $cfg['disc_pct']);
    if (!$big) return;
    if (apprConsume($tid, $approvalId, $orderId)) return;
    if ($cfg['pin_ok'] && $pin !== '') {
        $hash = (string)tset($tid, 'manager_pin', '');
        if ($hash !== '' && password_verify($pin, $hash)) return;
    }
    jsonError('This needs the owner\'s approval (' . (apprKinds()[$kind] ?? $kind) . ' of ' . money($amount) . ').', 403,
        ['need_approval' => true, 'kind' => $kind, 'amount' => round($amount, 2), 'pin_ok' => $cfg['pin_ok']]);
}

/** Approve / reject. An approved cancel is carried out right away. */
function apprDecide(array $r, bool $approve, string $via): string {
    if ($r['status'] !== 'pending') { return 'This request was already ' . $r['status'] . '.'; }
    if (strtotime($r['created_at']) < time() - 86400) {
        db_update('approvals', ['status' => 'expired'], ['id' => $r['id']]);
        return 'This request has expired.';
    }
    $n = db_query('UPDATE ' . tbl('approvals') . " SET status = :s, decided_at = :n, decided_via = :v WHERE id = :i AND status = 'pending'",
        [':s' => $approve ? 'approved' : 'rejected', ':v' => $via, ':i' => $r['id'], ':n' => date('Y-m-d H:i:s')])->rowCount();
    if ($n < 1) { return 'This request was already handled.'; }
    if (!$approve) { return 'Rejected.'; }
    if ($r['kind'] === 'cancel' && $r['order_id']) {
        $tid = (int)$r['tenant_id'];
        $o = db_one('SELECT * FROM ' . tbl('orders') . ' WHERE id = :i AND tenant_id = :t', [':i' => $r['order_id'], ':t' => $tid]);
        if ($o && !in_array($o['status'], ['cancelled', 'completed'], true)) {
            $GLOBALS['AK_PREV_STATUS'] = $o['status'];
            $GLOBALS['AK_VOID_REASON'] = trim(($r['reason'] ?? '') . ' (asked by ' . $r['by_name'] . ', approved by owner)');
            db_update('orders', ['status' => 'cancelled', 'updated_at' => date('Y-m-d H:i:s')], ['id' => $o['id']]);
            orderAfterStatus((int)$o['id'], $tid, 'cancelled');
            if ($o['table_id']) { db_update('tables', ['status' => 'free'], ['id' => $o['table_id']]); }
            db_query('UPDATE ' . tbl('approvals') . " SET status = 'used', used_at = :n WHERE id = :i", [':i' => $r['id'], ':n' => date('Y-m-d H:i:s')]);
            return 'Approved. Order ' . $o['order_no'] . ' is cancelled.';
        }
        return 'Approved, but the order is already closed.';
    }
    return 'Approved. The counter can go ahead now.';
}

// -----------------------------------------------------------------------------
// 78 Corporate accounts + 79/80 events — create a real order (counted in sales)
// -----------------------------------------------------------------------------

/**
 * Create a completed order from item lines [{id, qty}] priced from the menu.
 * $discPct is applied on the bill. Payment stays pending (billed monthly).
 */
function bizCreateOrder(int $tid, array $items, string $custName, string $mobile, float $discPct, string $note, string $source): int {
    $t = db_one('SELECT cgst, sgst, service_charge FROM ' . tbl('tenants') . ' WHERE id = :t', [':t' => $tid]);
    $lines = []; $sub = 0.0;
    foreach ($items as $ci) {
        $id = (int)($ci['id'] ?? 0); $qty = max(1, min(9999, (int)($ci['qty'] ?? 1)));
        $it = db_one('SELECT * FROM ' . tbl('items') . ' WHERE id = :i AND tenant_id = :t AND status = 1', [':i' => $id, ':t' => $tid]);
        if (!$it) continue;
        $unit = ($it['discount_price'] !== null && (float)$it['discount_price'] > 0) ? (float)$it['discount_price'] : (float)$it['price'];
        $lines[] = ['item_id' => $id, 'item_name' => $it['name'], 'qty' => $qty, 'price' => round($unit, 2), 'total' => round($unit * $qty, 2)];
        $sub += $unit * $qty;
    }
    if (!$lines) { jsonError('Add at least one dish.'); }
    $sub = round($sub, 2);
    $tax = round($sub * ((float)$t['cgst'] + (float)$t['sgst']) / 100, 2);
    $svc = round($sub * (float)$t['service_charge'] / 100, 2);
    $disc = round(($sub + $tax + $svc) * min(100, max(0, $discPct)) / 100, 2);
    [$total, $ro] = applyRoundOff($tid, max(0, $sub + $tax + $svc - $disc));
    $orderId = (int)db_insert('orders', ['tenant_id' => $tid, 'order_no' => nextOrderNo($tid), 'customer_name' => mb_substr($custName, 0, 120) ?: 'Corporate',
        'customer_mobile' => preg_replace('/\D/', '', $mobile) ?: null, 'order_type' => 'takeaway', 'subtotal' => $sub, 'tax' => $tax, 'service_charge' => $svc,
        'discount' => $disc, 'total' => $total, 'payment_mode' => 'credit', 'payment_status' => 'pending', 'status' => 'completed', 'notes' => mb_substr($note, 0, 255) ?: null]);
    foreach ($lines as $ln) { $ln['order_id'] = $orderId; db_insert('order_items', $ln); }
    orderAfterCreate($orderId, $tid, $source, ['round_off' => $ro] + ($disc > 0 ? ['discount_note' => json_encode(['t' => 'pct', 'v' => $discPct, 'r' => 'Corporate'])] : []));
    orderStatusLog($orderId, 'completed');
    return $orderId;
}

/** Unpaid company orders of a month + totals. */
function corpMonth(int $tid, int $corpId, string $month): array {
    $from = $month . '-01 00:00:00'; $to = date('Y-m-t 23:59:59', strtotime($month . '-01'));
    $rows = db_all('SELECT o.id, o.order_no, o.created_at, o.subtotal, o.tax, o.service_charge, o.discount, o.total, o.payment_status, co.emp_name, co.invoice_id
                    FROM ' . tbl('corporate_orders') . ' co JOIN ' . tbl('orders') . " o ON o.id = co.order_id
                    WHERE co.tenant_id = :t AND co.corporate_id = :c AND o.status <> 'cancelled' AND o.created_at BETWEEN :a AND :b ORDER BY o.created_at",
        [':t' => $tid, ':c' => $corpId, ':a' => $from, ':b' => $to]);
    $sum = ['orders' => 0, 'subtotal' => 0, 'tax' => 0, 'discount' => 0, 'total' => 0, 'paid_at_counter' => 0];
    foreach ($rows as $r) {
        if ($r['payment_status'] === 'paid' && !$r['invoice_id']) { $sum['paid_at_counter'] += (float)$r['total']; continue; }
        $sum['orders']++; $sum['subtotal'] += (float)$r['subtotal'] + (float)$r['service_charge']; $sum['tax'] += (float)$r['tax'];
        $sum['discount'] += (float)$r['discount']; $sum['total'] += (float)$r['total'];
    }
    foreach ($sum as $k => $v) { $sum[$k] = is_float($v) ? round($v, 2) : $v; }
    return ['rows' => $rows, 'sum' => $sum];
}

/** Money still due from a company (all unpaid tagged orders). */
function corpDue(int $tid, int $corpId): float {
    return round((float)db_val('SELECT COALESCE(SUM(o.total),0) FROM ' . tbl('corporate_orders') . ' co JOIN ' . tbl('orders') . " o ON o.id = co.order_id
        WHERE co.tenant_id = :t AND co.corporate_id = :c AND o.status <> 'cancelled' AND o.payment_status = 'pending'", [':t' => $tid, ':c' => $corpId]), 2);
}

/** Recalculate an event booking total from its parts. */
function eventTotals(array $e): array {
    $extras = json_decode((string)($e['extras_json'] ?? ''), true) ?: [];
    $exTotal = 0.0;
    foreach ($extras as $x) { $exTotal += (float)($x['amount'] ?? 0); }
    $food = (float)$e['per_plate'] * (int)$e['guests'];
    $base = $food + (float)$e['hall_rent'] + $exTotal - (float)$e['discount'];
    $tax = round(max(0, $base) * (float)$e['tax_pct'] / 100, 2);
    return ['food' => round($food, 2), 'extras' => round($exTotal, 2), 'tax' => $tax, 'total' => round(max(0, $base) + $tax, 2)];
}

/** Another booking of the same hall on the same date + slot? */
function eventHallClash(int $tid, int $hallId, string $date, string $slot, int $exceptId = 0): ?array {
    if (!$hallId) return null;
    $slots = $slot === 'full' ? ['lunch', 'dinner', 'full', 'custom'] : [$slot, 'full'];
    $ph = []; $params = [':t' => $tid, ':h' => $hallId, ':d' => $date, ':x' => $exceptId];
    foreach (array_values($slots) as $i => $s) { $ph[] = ':s' . $i; $params[':s' . $i] = $s; }
    return db_one('SELECT id, title, customer_name, slot FROM ' . tbl('events') . " WHERE tenant_id = :t AND hall_id = :h AND event_date = :d AND id <> :x
                   AND status IN ('enquiry','confirmed') AND slot IN (" . implode(',', $ph) . ") LIMIT 1", $params) ?: null;
}

// -----------------------------------------------------------------------------
// 81–90 Online presence
// -----------------------------------------------------------------------------

/** Website + social settings of a restaurant. */
function siteConfig(int $tid): array {
    $k = ['site_on' => '1', 'site_about' => '', 'site_tagline' => '', 'site_hours' => '', 'site_cuisine' => '', 'site_price' => '',
          'site_lat' => '', 'site_lng' => '', 'site_email' => '', 'site_theme' => '', 'wifi_name' => '', 'wifi_pass' => '', 'wifi_on' => '0',
          'youtube_url' => '', 'social_on' => '1', 'dir_hide' => '0', 'site_hero' => ''];
    $o = [];
    foreach ($k as $key => $def) { $o[$key] = (string)tset($tid, $key, $def); }
    $hours = json_decode($o['site_hours'], true);
    $o['hours'] = is_array($hours) ? $hours : [];
    return $o;
}

/** Days of the week for opening hours. */
function siteDays(): array { return ['mon' => 'Monday', 'tue' => 'Tuesday', 'wed' => 'Wednesday', 'thu' => 'Thursday', 'fri' => 'Friday', 'sat' => 'Saturday', 'sun' => 'Sunday']; }

/** Opening hours per day: [{day, open, close, closed}] — falls back to the tenant's opening/closing time. */
function siteHours(array $tenant, array $cfg): array {
    $out = [];
    foreach (siteDays() as $d => $label) {
        $h = $cfg['hours'][$d] ?? null;
        if (is_array($h)) {
            $out[] = ['day' => $d, 'label' => $label, 'open' => (string)($h['open'] ?? ''), 'close' => (string)($h['close'] ?? ''), 'closed' => !empty($h['closed'])];
        } else {
            $out[] = ['day' => $d, 'label' => $label, 'open' => substr((string)($tenant['opening_time'] ?? ''), 0, 5), 'close' => substr((string)($tenant['closing_time'] ?? ''), 0, 5), 'closed' => false];
        }
    }
    return $out;
}

/** schema.org Restaurant JSON-LD (Google reads it for the business profile / rich results). */
function siteJsonLd(array $tenant, array $menuData = []): string {
    $tid = (int)$tenant['id'];
    $cfg = siteConfig($tid);
    $map = ['mon' => 'Mo', 'tue' => 'Tu', 'wed' => 'We', 'thu' => 'Th', 'fri' => 'Fr', 'sat' => 'Sa', 'sun' => 'Su'];
    $spec = [];
    foreach (siteHours($tenant, $cfg) as $h) {
        if ($h['closed'] || $h['open'] === '' || $h['close'] === '') continue;
        $spec[] = ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => 'https://schema.org/' . siteDays()[$h['day']], 'opens' => $h['open'], 'closes' => $h['close']];
    }
    $ld = ['@context' => 'https://schema.org', '@type' => 'Restaurant', 'name' => $tenant['restaurant_name'],
        'url' => siteUrl($tenant), 'hasMenu' => publicMenuUrl($tenant['slug'])];
    if (!empty($tenant['logo'])) { $ld['image'] = mediaUrl($tenant['logo']); }
    if (!empty($tenant['address']) || !empty($tenant['city'])) {
        $ld['address'] = ['@type' => 'PostalAddress', 'streetAddress' => (string)$tenant['address'], 'addressLocality' => (string)$tenant['city'], 'addressCountry' => 'IN'];
    }
    if ($cfg['site_lat'] !== '' && $cfg['site_lng'] !== '') { $ld['geo'] = ['@type' => 'GeoCoordinates', 'latitude' => (float)$cfg['site_lat'], 'longitude' => (float)$cfg['site_lng']]; }
    $phone = (string)($tenant['whatsapp_no'] ?: $tenant['mobile']);
    if ($phone !== '') { $ld['telephone'] = '+91' . substr(preg_replace('/\D/', '', $phone), -10); }
    if ($cfg['site_cuisine'] !== '') { $ld['servesCuisine'] = array_values(array_filter(array_map('trim', explode(',', $cfg['site_cuisine'])))); }
    if ($cfg['site_price'] !== '') { $ld['priceRange'] = $cfg['site_price']; }
    if ($spec) { $ld['openingHoursSpecification'] = $spec; }
    $same = array_values(array_filter([$tenant['instagram_url'] ?? '', $tenant['facebook_url'] ?? '', $cfg['youtube_url']]));
    if ($same) { $ld['sameAs'] = $same; }
    if (!empty($menuData['categories'])) {
        $secs = [];
        foreach (array_slice($menuData['categories'], 0, 20) as $c) {
            $items = [];
            foreach (array_slice($c['items'] ?? [], 0, 30) as $it) {
                $items[] = ['@type' => 'MenuItem', 'name' => $it['name'], 'offers' => ['@type' => 'Offer', 'price' => number_format((float)$it['price'], 2, '.', ''), 'priceCurrency' => 'INR']]
                         + (!empty($it['description']) ? ['description' => mb_substr(strip_tags($it['description']), 0, 200)] : []);
            }
            $secs[] = ['@type' => 'MenuSection', 'name' => $c['name'], 'hasMenuItem' => $items];
        }
        $ld['hasMenu'] = ['@type' => 'Menu', 'url' => publicMenuUrl($tenant['slug']), 'hasMenuSection' => $secs];
    }
    return '<script type="application/ld+json">' . json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . '</script>';
}

/** Public website address (custom domain when live). */
function siteUrl(array $tenant): string {
    $d = siteDomain((int)$tenant['id']);
    if ($d && $d['status'] === 'active') { return 'https://' . $d['domain'] . '/'; }
    return BASE_URL . '/site/' . rawurlencode($tenant['slug']);
}

function siteDomain(int $tid): ?array {
    try { return db_one('SELECT * FROM ' . tbl('custom_domains') . ' WHERE tenant_id = :t', [':t' => $tid]) ?: null; } catch (Throwable $e) { return null; }
}

/** Clean a domain the owner typed: "https://www.Foo.com/menu" → "www.foo.com". */
function siteCleanDomain(string $raw): string {
    $d = strtolower(trim($raw));
    $d = preg_replace('#^[a-z]+://#', '', $d);
    $d = preg_replace('#[/?\#].*$#', '', $d);
    $d = rtrim($d, '.');
    if (!preg_match('/^(?=.{4,190}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,24}$/', $d)) return '';
    return $d;
}

/** This server's own host name (domains must point here). */
function siteMainHost(): string {
    $h = strtolower(trim((string)getSetting('main_host', '')));
    return $h !== '' ? $h : strtolower((string)parse_url(BASE_URL, PHP_URL_HOST));
}

/**
 * Check DNS: the domain must point to this server (CNAME to our host, or the same
 * A record), and carry the TXT token so nobody can claim someone else's domain.
 */
function siteCheckDomain(array $d): array {
    $host = siteMainHost(); $dom = $d['domain'];
    $txtOk = false; $pointOk = false; $notes = [];
    $txt = @dns_get_record('_akmenu.' . $dom, DNS_TXT) ?: [];
    foreach ($txt as $r) { if (trim((string)($r['txt'] ?? '')) === 'akmenu=' . $d['verify_token']) { $txtOk = true; } }
    if (!$txtOk) { $notes[] = 'TXT record _akmenu.' . $dom . ' not found yet'; }
    $cname = @dns_get_record($dom, DNS_CNAME) ?: [];
    foreach ($cname as $r) { if (rtrim(strtolower((string)($r['target'] ?? '')), '.') === $host) { $pointOk = true; } }
    if (!$pointOk) {
        $ours = array_column(@dns_get_record($host, DNS_A) ?: [], 'ip');
        $theirs = array_column(@dns_get_record($dom, DNS_A) ?: [], 'ip');
        $manual = array_filter(array_map('trim', explode(',', (string)getSetting('custom_domain_ip', ''))));
        $ours = array_merge($ours, $manual);
        if ($theirs && array_intersect($theirs, $ours)) { $pointOk = true; }
        else { $notes[] = 'Domain does not point to ' . $host . ' yet'; }
    }
    return ['ok' => $txtOk && $pointOk, 'txt' => $txtOk, 'points' => $pointOk, 'note' => $notes ? implode('; ', $notes) : 'All good'];
}

/** Tenant for a request on a custom domain (null when it is our own host or unknown). */
function siteTenantByHost(string $host): ?array {
    $host = strtolower(preg_replace('/:\d+$/', '', trim($host)));
    if ($host === '' || $host === '127.0.0.1' || $host === 'localhost') return null;
    try {
        $d = db_one('SELECT tenant_id FROM ' . tbl('custom_domains') . " WHERE domain = :d AND status = 'active'", [':d' => $host]);
        if (!$d && str_starts_with($host, 'www.')) { $d = db_one('SELECT tenant_id FROM ' . tbl('custom_domains') . " WHERE domain = :d AND status = 'active'", [':d' => substr($host, 4)]); }
        if (!$d) return null;
        $t = db_one('SELECT * FROM ' . tbl('tenants') . ' WHERE id = :i', [':i' => $d['tenant_id']]);
        return ($t && planHasFeature((int)$t['id'], 'custom_domain')) ? $t : null;
    } catch (Throwable $e) { return null; }
}

/** Upcoming announcements (live music, events) to show now. */
function siteEventsNow(int $tid, int $limit = 3): array {
    try {
        if (!planHasFeature($tid, 'announcements')) return [];
        $today = date('Y-m-d');
        $rows = db_all('SELECT * FROM ' . tbl('site_events') . ' WHERE tenant_id = :t AND active = 1 AND COALESCE(end_date, event_date) >= :d ORDER BY event_date, start_time LIMIT 20', [':t' => $tid, ':d' => $today]);
    } catch (Throwable $e) { return []; }
    $out = [];
    foreach ($rows as $r) {
        $days = (strtotime($r['event_date']) - strtotime($today)) / 86400;
        if ($days > (int)$r['show_days']) continue;
        $out[] = $r;
        if (count($out) >= $limit) break;
    }
    return $out;
}

/** "Today 8:00 PM" / "Sat 21 Dec, 8:00 PM" */
function siteEventWhen(array $r): string {
    $d = $r['event_date']; $today = date('Y-m-d');
    $day = $d === $today ? 'Today' : ($d === date('Y-m-d', strtotime('+1 day')) ? 'Tomorrow' : date('D j M', strtotime($d)));
    if (!empty($r['end_date']) && $r['end_date'] !== $d) { $day .= ' – ' . date('D j M', strtotime($r['end_date'])); }
    return $day . (!empty($r['start_time']) ? ', ' . date('g:i A', strtotime($r['start_time'])) : '');
}

/**
 * Small bar added to every menu design: announcements (88), Wi-Fi + social
 * links (90) and voice ordering (91). Returns '' when nothing is switched on.
 */
function bizMenuBar(array $tenant, string $orderingMode, ?string $tableToken): string {
    $tid = (int)$tenant['id'];
    $cfg = siteConfig($tid);
    $events = siteEventsNow($tid);
    $social = [];
    if (planHasFeature($tid, 'social_wifi') && $cfg['social_on'] === '1') {
        if (!empty($tenant['instagram_url'])) $social[] = ['bi-instagram', 'Instagram', $tenant['instagram_url']];
        if (!empty($tenant['facebook_url'])) $social[] = ['bi-facebook', 'Facebook', $tenant['facebook_url']];
        if ($cfg['youtube_url'] !== '') $social[] = ['bi-youtube', 'YouTube', $cfg['youtube_url']];
        if (!empty($tenant['google_review_url'])) $social[] = ['bi-google', 'Review us', $tenant['google_review_url']];
    }
    $wifi = planHasFeature($tid, 'social_wifi') && $cfg['wifi_on'] === '1' && $cfg['wifi_name'] !== '';
    $voice = planHasFeature($tid, 'voice_order') && tset($tid, 'voice_on', '1') === '1' && $orderingMode === 'direct';
    if (!$events && !$social && !$wifi && !$voice) return '';
    ob_start(); ?>
<style>
.akb-ev{margin:10px 12px;border-radius:14px;padding:10px 12px;background:linear-gradient(135deg,#2b1055,#7597de);color:#fff;font-family:system-ui,sans-serif;box-shadow:0 4px 14px rgba(0,0,0,.12)}
.akb-ev b{font-size:.95rem}.akb-ev small{display:block;opacity:.9;font-size:.78rem}.akb-ev img{width:54px;height:54px;object-fit:cover;border-radius:10px;float:left;margin-right:10px}
.akb-row{display:flex;flex-wrap:wrap;gap:6px;justify-content:center;margin:10px 12px;font-family:system-ui,sans-serif}
.akb-row a,.akb-row button{border:1px solid #e3e6ee;background:#fff;color:#333;border-radius:20px;padding:5px 12px;font-size:.8rem;text-decoration:none;cursor:pointer}
.akb-mic{position:fixed;left:14px;bottom:84px;z-index:1040;width:54px;height:54px;border-radius:50%;border:0;background:#e63946;color:#fff;font-size:1.4rem;box-shadow:0 6px 18px rgba(0,0,0,.25)}
.akb-mic.on{animation:akbp 1s infinite}@keyframes akbp{50%{transform:scale(1.1);background:#b51d2a}}
.akb-sheet{position:fixed;inset:auto 0 0 0;z-index:1060;background:#fff;border-radius:18px 18px 0 0;padding:16px;box-shadow:0 -8px 30px rgba(0,0,0,.2);font-family:system-ui,sans-serif;max-height:70vh;overflow:auto}
.akb-sheet .ln{display:flex;justify-content:space-between;align-items:center;padding:6px 0;border-bottom:1px dashed #eee}
.akb-sheet button.p{background:#e63946;color:#fff;border:0;border-radius:10px;padding:10px 14px;font-weight:600}
.akb-sheet button.s{background:#f1f3f7;border:0;border-radius:10px;padding:10px 14px}
</style>
<div id="akBizBar" style="display:none">
  <?php foreach ($events as $ev): ?>
  <div class="akb-ev"><?php if ($ev['image']): ?><img src="<?= e(mediaUrl($ev['image'])) ?>" alt=""><?php endif; ?>
    <b>🎉 <?= e($ev['title']) ?></b><small><?= e(siteEventWhen($ev)) ?><?= $ev['details'] ? ' · ' . e($ev['details']) : '' ?></small><div style="clear:both"></div></div>
  <?php endforeach; ?>
  <?php if ($social || $wifi): ?>
  <div class="akb-row">
    <?php if ($wifi): ?><button type="button" id="akbWifi"><i class="bi bi-wifi"></i> Wi-Fi</button><?php endif; ?>
    <?php foreach ($social as $s): ?><a href="<?= e($s[2]) ?>" target="_blank" rel="noopener"><i class="bi <?= $s[0] ?>"></i> <?= e($s[1]) ?></a><?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>
<?php if ($voice): ?><button type="button" class="akb-mic" id="akbMic" title="Order by voice" aria-label="Order by voice"><i class="bi bi-mic-fill"></i></button><?php endif; ?>
<script>
(function(){
  var bar=document.getElementById('akBizBar'); if(!bar) return;
  // Put the bar at the top of the menu content (after the header) when we can find it.
  var anchor=document.querySelector('.gx-hh')||document.querySelector('header')||document.querySelector('.hero')||document.querySelector('nav');
  if(anchor&&anchor.parentNode){ anchor.parentNode.insertBefore(bar, anchor.nextSibling); } else { document.body.insertBefore(bar, document.body.firstChild); }
  bar.style.display='';
  var W=document.getElementById('akbWifi');
  if(W){ W.onclick=function(){ var t='Wi-Fi: <?= e(addslashes($cfg['wifi_name'])) ?>\nPassword: <?= e(addslashes($cfg['wifi_pass'])) ?>';
    if(navigator.clipboard){ navigator.clipboard.writeText(<?= json_encode($cfg['wifi_pass'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>).catch(function(){}); }
    alert(t+'\n\n(Password copied)'); }; }
<?php if ($voice): ?>
  var mic=document.getElementById('akbMic'), SR=window.SpeechRecognition||window.webkitSpeechRecognition;
  var API=<?= json_encode(BASE_URL . '/api/voice.php', JSON_HEX_TAG | JSON_UNESCAPED_SLASHES) ?>, SLUG=<?= json_encode($tenant['slug'], JSON_HEX_TAG) ?>;
  var LANG=(document.documentElement.lang||'en').slice(0,2), LOC={gu:'gu-IN',hi:'hi-IN',mr:'mr-IN',ta:'ta-IN',te:'te-IN',kn:'kn-IN',ml:'ml-IN',bn:'bn-IN',pa:'pa-IN'}[LANG]||'en-IN';
  function esc(s){ return String(s==null?'':s).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];}); }
  function sheet(html){ var d=document.getElementById('akbSheet'); if(!d){ d=document.createElement('div'); d.id='akbSheet'; d.className='akb-sheet'; document.body.appendChild(d); } d.innerHTML=html; d.style.display='block'; return d; }
  function close(){ var d=document.getElementById('akbSheet'); if(d) d.style.display='none'; }
  function ask(text){
    sheet('<b>“'+esc(text)+'”</b><p style="margin:8px 0;color:#667">Finding the dishes…</p>');
    fetch(API+'?slug='+encodeURIComponent(SLUG),{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({text:text})}).then(function(r){return r.json();}).then(function(res){
      if(!res||res.status!=='success'||!res.data.items.length){ sheet('<b>“'+esc(text)+'”</b><p style="margin:8px 0">'+esc((res&&res.message)||'Sorry, no dish matched. Please try again.')+'</p><button class="s" id="akbX">Close</button>'); document.getElementById('akbX').onclick=close; return; }
      var it=res.data.items, h='<b>Add these to your cart?</b><div style="margin:8px 0">';
      it.forEach(function(x){ h+='<div class="ln"><span>'+x.qty+' × '+esc(x.name)+'</span><span>'+esc(x.price_text)+'</span></div>'; });
      h+='</div><div style="display:flex;gap:8px"><button class="p" id="akbAdd">Add to cart</button><button class="s" id="akbX">Cancel</button></div>';
      sheet(h); document.getElementById('akbX').onclick=close;
      document.getElementById('akbAdd').onclick=function(){
        try{ it.forEach(function(x){ cart.push({id:x.id,name:x.name,variant:null,addons:[],qty:x.qty,price:x.price,notes:''}); }); renderCart(); close(); }
        catch(e){ alert('Please add the dishes from the menu.'); close(); }
      };
    }).catch(function(){ sheet('<p>Network error.</p><button class="s" id="akbX">Close</button>'); document.getElementById('akbX').onclick=close; });
  }
  mic.onclick=function(){
    if(!SR){ var t=prompt('Type your order (e.g. 2 paneer tikka, 1 cold coffee):'); if(t) ask(t); return; }
    var r=new SR(); r.lang=LOC; r.interimResults=false; r.maxAlternatives=1; mic.classList.add('on');
    sheet('<b>🎤 Listening…</b><p style="margin:8px 0;color:#667">Say your order, e.g. “two paneer pizza and one cold coffee”.</p>');
    r.onresult=function(e){ mic.classList.remove('on'); ask(e.results[0][0].transcript); };
    r.onerror=function(){ mic.classList.remove('on'); var t=prompt('Could not hear you. Type your order:'); if(t) ask(t); else close(); };
    r.onend=function(){ mic.classList.remove('on'); };
    r.start();
  };
<?php endif; ?>
})();
</script>
    <?php
    return (string)ob_get_clean();
}

// -----------------------------------------------------------------------------
// 91 Voice ordering — map spoken words to dishes
// -----------------------------------------------------------------------------

/** Number words (English, Hindi, Gujarati) → int. */
function voiceNumber(string $w): int {
    static $map = ['one' => 1, 'a' => 1, 'an' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6, 'seven' => 7, 'eight' => 8, 'nine' => 9, 'ten' => 10,
        'ek' => 1, 'do' => 2, 'teen' => 3, 'char' => 4, 'chaar' => 4, 'paanch' => 5, 'panch' => 5, 'be' => 2, 'tran' => 3,
        'एक' => 1, 'दो' => 2, 'तीन' => 3, 'चार' => 4, 'पांच' => 5, 'पाँच' => 5, 'એક' => 1, 'બે' => 2, 'ત્રણ' => 3, 'ચાર' => 4, 'પાંચ' => 5];
    if (preg_match('/^\d+$/', $w)) return (int)$w;
    return $map[mb_strtolower($w)] ?? 0;
}

/** Local matcher: split by "and" / commas, find a number and the closest dish name. */
function voiceMatchLocal(string $text, array $items): array {
    $t = mb_strtolower($text);
    $t = str_replace(['और', 'અને', ' aur ', ' ane ', ' plus '], ',', $t);
    $parts = preg_split('/\s*(?:,|\band\b|&|\.)\s*/u', $t) ?: [];
    $out = [];
    foreach ($parts as $p) {
        $p = trim($p); if ($p === '') continue;
        $qty = 1; $words = preg_split('/\s+/u', $p) ?: [];
        foreach ($words as $i => $w) { $n = voiceNumber($w); if ($n > 0) { $qty = $n; unset($words[$i]); break; } }
        $phrase = trim(preg_replace('/\b(plate|plates|glass|glasses|piece|pieces|please|want|give|me|i|need)\b/u', ' ', implode(' ', $words)));
        if ($phrase === '') continue;
        $best = null; $bestScore = 0;
        foreach ($items as $it) {
            $name = mb_strtolower($it['name']); $alt = mb_strtolower((string)($it['name_gu'] ?? ''));
            $score = 0;
            if ($name === $phrase || ($alt !== '' && $alt === $phrase)) { $score = 100; }
            elseif (str_contains($phrase, $name) || ($alt !== '' && str_contains($phrase, $alt))) { $score = 90; }
            elseif (str_contains($name, $phrase)) { $score = 70 + min(10, mb_strlen($phrase)); }
            elseif (($nw = array_filter(preg_split('/\s+/u', $name) ?: [], fn($w) => mb_strlen($w) > 1))
                    && count(array_intersect($nw, preg_split('/\s+/u', $phrase) ?: [])) === count($nw)) { $score = 85; }   // same words, any order
            else {
                similar_text($phrase, $name, $pc);
                $lev = levenshtein(substr($phrase, 0, 255), substr($name, 0, 255));
                $score = max($pc, 100 - $lev * 100 / max(1, max(strlen($phrase), strlen($name))));
            }
            if ($score > $bestScore) { $bestScore = $score; $best = $it; }
        }
        if ($best && $bestScore >= 60) { $out[(int)$best['id']] = ($out[(int)$best['id']] ?? 0) + $qty; }
    }
    return $out;
}

// -----------------------------------------------------------------------------
// 92 / 93 Forecast + price suggestions
// -----------------------------------------------------------------------------

/**
 * Expected dishes per day for the next $days days, from the same weekday of the
 * last 8 weeks (recent weeks count more) and festival days. Material needs via recipes.
 */
function aiForecast(int $tid, int $days = 7): array {
    $since = date('Y-m-d 00:00:00', strtotime('-56 days'));
    $rows = db_all('SELECT DATE(o.created_at) d, oi.item_id, oi.item_name, SUM(oi.qty) q FROM ' . tbl('order_items') . ' oi JOIN ' . tbl('orders') . " o ON o.id = oi.order_id
                    WHERE o.tenant_id = :t AND o.status <> 'cancelled' AND o.created_at >= :s GROUP BY DATE(o.created_at), oi.item_id, oi.item_name", [':t' => $tid, ':s' => $since]);
    $orders = db_all('SELECT DATE(created_at) d, COUNT(*) n, SUM(total) s FROM ' . tbl('orders') . " WHERE tenant_id = :t AND status <> 'cancelled' AND created_at >= :s GROUP BY DATE(created_at)", [':t' => $tid, ':s' => $since]);
    $dayData = []; $names = [];
    foreach ($rows as $r) { $dayData[$r['d']][(int)$r['item_id']] = (float)$r['q']; $names[(int)$r['item_id']] = $r['item_name']; }
    $dayOrders = [];
    foreach ($orders as $r) { $dayOrders[$r['d']] = ['n' => (int)$r['n'], 's' => (float)$r['s']]; }
    $festivals = [];
    foreach (function_exists('festivalPresets') ? festivalPresets() : [] as $fname => $years) {
        foreach ((array)$years as $fd) { $festivals[$fd] = $fname; }
    }
    $out = []; $histDays = count($dayOrders);
    for ($i = 1; $i <= $days; $i++) {
        $date = date('Y-m-d', strtotime("+$i day"));
        $dow = date('N', strtotime($date));
        $wSum = 0; $items = []; $ord = 0; $sales = 0;
        for ($w = 1; $w <= 8; $w++) {
            $past = date('Y-m-d', strtotime($date . " -$w week"));
            if (!isset($dayOrders[$past])) continue;
            $weight = 9 - $w; $wSum += $weight;
            $ord += $dayOrders[$past]['n'] * $weight; $sales += $dayOrders[$past]['s'] * $weight;
            foreach ($dayData[$past] ?? [] as $iid => $q) { $items[$iid] = ($items[$iid] ?? 0) + $q * $weight; }
        }
        $mult = isset($festivals[$date]) ? 1.3 : 1.0;
        $fc = [];
        if ($wSum > 0) {
            foreach ($items as $iid => $q) { $v = round($q / $wSum * $mult, 1); if ($v >= 0.5) $fc[] = ['item_id' => $iid, 'name' => $names[$iid] ?? '', 'qty' => $v]; }
            usort($fc, fn($a, $b) => $b['qty'] <=> $a['qty']);
        }
        $out[] = ['date' => $date, 'dow' => date('D', strtotime($date)), 'festival' => $festivals[$date] ?? '', 'orders' => $wSum ? round($ord / $wSum * $mult, 1) : 0,
                  'sales' => $wSum ? round($sales / $wSum * $mult) : 0, 'weeks' => (int)round($wSum ? $wSum : 0), 'items' => array_slice($fc, 0, 15), 'all_items' => $fc];
    }
    // Weekly trend (last 4 weeks vs 4 before).
    $recent = 0; $older = 0;
    foreach ($dayOrders as $d => $v) { if ($d >= date('Y-m-d', strtotime('-28 days'))) $recent += $v['s']; else $older += $v['s']; }
    // Materials needed for the whole period.
    $need = [];
    try {
        $rec = [];
        foreach (db_all('SELECT r.item_id, r.material_id, r.qty, m.name, m.unit, m.stock FROM ' . tbl('inv_recipes') . ' r JOIN ' . tbl('inv_materials') . ' m ON m.id = r.material_id WHERE r.tenant_id = :t', [':t' => $tid]) as $r) { $rec[(int)$r['item_id']][] = $r; }
        foreach ($out as $d) {
            foreach ($d['all_items'] as $fi) {
                foreach ($rec[$fi['item_id']] ?? [] as $r) {
                    $mid = (int)$r['material_id'];
                    $need[$mid] = $need[$mid] ?? ['name' => $r['name'], 'unit' => $r['unit'], 'stock' => (float)$r['stock'], 'need' => 0];
                    $need[$mid]['need'] += (float)$r['qty'] * $fi['qty'];
                }
            }
        }
        foreach ($need as $k => $v) { $need[$k]['need'] = round($v['need'], 2); $need[$k]['short'] = round(max(0, $v['need'] - $v['stock']), 2); }
    } catch (Throwable $e) { }
    foreach ($out as $k => $d) { unset($out[$k]['all_items']); }
    usort($need, fn($a, $b) => $b['short'] <=> $a['short']);
    return ['days' => $out, 'history_days' => $histDays, 'trend_pct' => $older > 0 ? round(($recent - $older) / $older * 100, 1) : null, 'materials' => array_values($need)];
}

/** Rule-based price ideas from menu engineering + slow hours. */
function aiPriceTips(int $tid): array {
    $from = date('Y-m-d', strtotime('-30 days')); $to = date('Y-m-d');
    $tips = [];
    $me = function_exists('menuEngineering') ? menuEngineering($tid, $from, $to) : ['rows' => []];
    foreach ($me['rows'] ?? [] as $r) {
        $p = (float)$r['avg_price'];
        switch ($r['class']) {
            case 'star':
                if ($r['qty'] >= 20) $tips[] = ['item' => $r['name'], 'type' => 'raise', 'title' => 'Raise price a little', 'detail' => 'Best seller with good profit. Try ' . money(ceil($p * 1.05 / 5) * 5) . ' (+5%). People will still buy it.', 'price' => ceil($p * 1.05 / 5) * 5, 'item_id' => $r['item_id']];
                break;
            case 'plowhorse':
                $tips[] = ['item' => $r['name'], 'type' => 'combo', 'title' => 'Put in a combo / raise slightly', 'detail' => 'Sells a lot but earns little. Pair it with a high-profit dish in a combo, or add ' . money(max(5, round($p * 0.05))) . '.', 'item_id' => $r['item_id']];
                break;
            case 'puzzle':
                $tips[] = ['item' => $r['name'], 'type' => 'offer', 'title' => 'Give a small offer', 'detail' => 'Good profit but few orders. A 10% happy-hour price (' . money(floor($p * 0.9)) . ') or a "Chef\'s special" tag can lift sales.', 'price' => floor($p * 0.9), 'item_id' => $r['item_id']];
                break;
            case 'dog':
                $tips[] = ['item' => $r['name'], 'type' => 'remove', 'title' => 'Rework or remove', 'detail' => 'Low sales and low profit. Change the recipe/price or take it off the menu.', 'item_id' => $r['item_id']];
                break;
        }
    }
    // Slow hours → happy hour idea.
    $hours = db_all('SELECT HOUR(created_at) h, COUNT(*) n FROM ' . tbl('orders') . " WHERE tenant_id = :t AND status <> 'cancelled' AND created_at >= :s GROUP BY HOUR(created_at)", [':t' => $tid, ':s' => $from . ' 00:00:00']);
    if (count($hours) >= 4) {
        $byH = array_column($hours, 'n', 'h'); $avg = array_sum($byH) / max(1, count($byH));
        $slow = [];
        foreach ($byH as $h => $n) { if ($n < $avg * 0.4) $slow[] = (int)$h; }
        sort($slow);
        if ($slow) {
            $tips[] = ['item' => 'Slow hours', 'type' => 'happy_hour', 'title' => 'Happy hour in slow time', 'detail' => 'Few orders at ' . implode(', ', array_map(fn($h) => date('g A', mktime($h, 0, 0)), array_slice($slow, 0, 4))) . '. A 10–15% happy-hour price can bring people in.'];
        }
    }
    return ['tips' => $tips, 'from' => $from, 'to' => $to];
}

// -----------------------------------------------------------------------------
// 96 Photo enhancer (GD) — brighter, sharper, square
// -----------------------------------------------------------------------------

/** Load any image (jpg/png/webp/gif) from a path relative to the site root. */
function photoLoad(string $rel) {
    $abs = ROOT_PATH . '/' . ltrim($rel, '/');
    if (!is_file($abs) || !str_starts_with(realpath($abs), realpath(UPLOAD_PATH))) return null;
    $d = @file_get_contents($abs);
    return $d !== false ? @imagecreatefromstring($d) : null;
}

/**
 * Auto-enhance: stretch levels (per channel, 1% clip), small saturation boost,
 * warmth, gentle sharpen, optional square crop. Returns a GD image.
 */
function photoEnhance($src, array $o = []) {
    $w = imagesx($src); $h = imagesy($src);
    // Work on at most 1200px.
    $scale = min(1, 1200 / max($w, $h));
    $nw = (int)round($w * $scale); $nh = (int)round($h * $scale);
    if (!empty($o['square'])) { $side = min($w, $h); $sx = (int)(($w - $side) / 2); $sy = (int)(($h - $side) / 2); $nw = $nh = (int)min(1200, $side); }
    else { $sx = 0; $sy = 0; }
    $im = imagecreatetruecolor($nw, $nh);
    imagecopyresampled($im, $src, 0, 0, $sx, $sy, $nw, $nh, !empty($o['square']) ? min($w, $h) : $w, !empty($o['square']) ? min($w, $h) : $h);
    // Histogram (sampled) for levels.
    $hist = [[], [], []]; $n = 0; $step = max(1, (int)(($nw * $nh) / 40000));
    for ($i = 0; $i < $nw * $nh; $i += $step) {
        $c = imagecolorat($im, $i % $nw, intdiv($i, $nw));
        $hist[0][] = ($c >> 16) & 255; $hist[1][] = ($c >> 8) & 255; $hist[2][] = $c & 255; $n++;
    }
    $lo = []; $hi = [];
    for ($k = 0; $k < 3; $k++) { sort($hist[$k]); $lo[$k] = $hist[$k][(int)($n * 0.01)]; $hi[$k] = $hist[$k][(int)($n * 0.99) - 1]; }
    $strength = max(0, min(1, (float)($o['strength'] ?? 0.8)));
    $sat = 1 + 0.25 * $strength; $warm = (int)round(6 * $strength);
    $lut = [];
    for ($k = 0; $k < 3; $k++) {
        $range = max(40, $hi[$k] - $lo[$k]);
        for ($v = 0; $v < 256; $v++) {
            $s = ($v - $lo[$k]) * 255 / $range;
            $s = $v + ($s - $v) * $strength;                 // blend with original
            $s = 255 * pow(max(0, min(255, $s)) / 255, 0.95); // a touch brighter
            $lut[$k][$v] = (int)max(0, min(255, round($s)));
        }
    }
    for ($y = 0; $y < $nh; $y++) {
        for ($x = 0; $x < $nw; $x++) {
            $c = imagecolorat($im, $x, $y);
            $r = $lut[0][($c >> 16) & 255]; $g = $lut[1][($c >> 8) & 255]; $b = $lut[2][$c & 255];
            $l = 0.299 * $r + 0.587 * $g + 0.114 * $b;
            $r = $l + ($r - $l) * $sat + $warm; $g = $l + ($g - $l) * $sat + $warm * 0.4; $b = $l + ($b - $l) * $sat - $warm * 0.5;
            imagesetpixel($im, $x, $y, (max(0, min(255, (int)$r)) << 16) | (max(0, min(255, (int)$g)) << 8) | max(0, min(255, (int)$b)));
        }
    }
    if ($strength > 0) {
        $k = 0.45 * $strength;   // gentle unsharp: centre 1+4k, sides -k
        imageconvolution($im, [[0, -$k, 0], [-$k, 1 + 4 * $k, -$k], [0, -$k, 0]], 1, 0);
    }
    return $im;
}

// -----------------------------------------------------------------------------
// 98 Guest recognition (by phone number)
// -----------------------------------------------------------------------------

function guestProfile(int $tid, string $mobile): ?array {
    $m = substr(preg_replace('/\D/', '', $mobile), -10);
    if (strlen($m) !== 10) return null;
    $like = '%' . $m;
    $s = db_one('SELECT COUNT(*) visits, COALESCE(SUM(total),0) spent, MAX(created_at) last_at, MIN(created_at) first_at, MAX(customer_name) name
                 FROM ' . tbl('orders') . " WHERE tenant_id = :t AND customer_mobile LIKE :m AND status <> 'cancelled'", [':t' => $tid, ':m' => $like]);
    $fav = db_all('SELECT oi.item_name, SUM(oi.qty) q FROM ' . tbl('order_items') . ' oi JOIN ' . tbl('orders') . " o ON o.id = oi.order_id
                   WHERE o.tenant_id = :t AND o.customer_mobile LIKE :m AND o.status <> 'cancelled' GROUP BY oi.item_name ORDER BY q DESC LIMIT 4", [':t' => $tid, ':m' => $like]);
    $p = null; $x = null;
    try { $p = db_one('SELECT * FROM ' . tbl('cust_profiles') . ' WHERE tenant_id = :t AND mobile LIKE :m LIMIT 1', [':t' => $tid, ':m' => $like]); } catch (Throwable $e) { }
    try { $x = db_one('SELECT * FROM ' . tbl('guest_extra') . ' WHERE tenant_id = :t AND mobile = :m', [':t' => $tid, ':m' => $m]); } catch (Throwable $e) { }
    $visits = (int)($s['visits'] ?? 0);
    if (!$visits && !$p && !$x) return ['mobile' => $m, 'known' => false];
    $bday = $p['birthday'] ?? null; $soon = '';
    foreach (['birthday' => $p['birthday'] ?? null, 'anniversary' => $p['anniversary'] ?? null] as $k => $d) {
        if (!$d) continue;
        $this1 = date('Y') . substr($d, 4);
        $diff = (strtotime($this1) - strtotime(date('Y-m-d'))) / 86400;
        if ($diff >= -1 && $diff <= 7) { $soon = $k === 'birthday' ? ($diff == 0 ? '🎂 Birthday today!' : '🎂 Birthday on ' . date('j M', strtotime($this1))) : ($diff == 0 ? '💍 Anniversary today!' : '💍 Anniversary on ' . date('j M', strtotime($this1))); }
    }
    $loyal = null;
    try { if (function_exists('loyaltyBalance')) { $loyal = loyaltyBalance($tid, $m); } } catch (Throwable $e) { }
    $tag = $visits >= 10 ? 'Regular' : ($visits >= 3 ? 'Returning' : ($visits ? 'New' : ''));
    return ['mobile' => $m, 'known' => true, 'name' => ($p['name'] ?? '') ?: ($s['name'] ?? ''), 'visits' => $visits, 'spent' => round((float)($s['spent'] ?? 0), 2),
        'avg' => $visits ? round((float)$s['spent'] / $visits) : 0, 'last_at' => $s['last_at'] ?? null, 'first_at' => $s['first_at'] ?? null,
        'favourites' => array_map(fn($f) => $f['item_name'], $fav), 'note' => $p['note'] ?? '', 'vip' => (int)($x['vip'] ?? 0), 'tags' => $x['tags'] ?? '', 'prefs' => $x['prefs'] ?? '',
        'occasion' => $soon, 'points' => $loyal, 'level' => !empty($x['vip']) ? 'VIP' : $tag, 'birthday' => $bday];
}

// -----------------------------------------------------------------------------
// 99 Kiosk
// -----------------------------------------------------------------------------

/** Kiosk key (32 hex) for a restaurant; created on first use. */
function kioskKey(int $tid, bool $reset = false): string {
    $k = (string)tset($tid, 'kiosk_key', '');
    if ($k === '' || $reset) { $k = bin2hex(random_bytes(16)); tsetSave($tid, 'kiosk_key', $k); }
    return $k;
}

/** Tenant for a kiosk key (only when the kiosk feature is on). */
function kioskTenant(string $key): ?array {
    if (!preg_match('/^[a-f0-9]{32}$/', $key)) return null;
    try {
        $r = db_one('SELECT tenant_id FROM ' . tbl('tenant_settings') . " WHERE k = 'kiosk_key' AND v = :v", [':v' => $key]);
        if (!$r) return null;
        $t = db_one('SELECT * FROM ' . tbl('tenants') . ' WHERE id = :i', [':i' => $r['tenant_id']]);
        if (!$t || $t['status'] !== 'active' || !planHasFeature((int)$t['id'], 'kiosk') || tset((int)$t['id'], 'kiosk_on', '0') !== '1') return null;
        return $t;
    } catch (Throwable $e) { return null; }
}

// -----------------------------------------------------------------------------
// 95 Languages for AI translation
// -----------------------------------------------------------------------------

function menuLangAiNames(): array {
    return ['hi' => 'Hindi (Devanagari script)', 'mr' => 'Marathi (Devanagari script)', 'ta' => 'Tamil (Tamil script)', 'te' => 'Telugu (Telugu script)',
        'kn' => 'Kannada (Kannada script)', 'ml' => 'Malayalam (Malayalam script)', 'bn' => 'Bengali (Bengali script)', 'pa' => 'Punjabi (Gurmukhi script)',
        'or' => 'Odia (Odia script)', 'fr' => 'French'];
}
