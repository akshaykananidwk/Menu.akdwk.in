<?php
/**
 * Business API (v1.21, features 76–80) — restaurant owner session unless noted.
 *   Brands (76):      brands, brand_save, brand_delete, brand_cats, brand_report
 *   Approvals (77):   appr_settings, appr_list, appr_decide,
 *                     appr_request + appr_status (owner OR staff session)
 *   Corporate (78):   corp_list, corp_save, corp_delete, corp_order, corp_tag, corp_untag,
 *                     corp_month, corp_invoice, corp_pay, corp_print, corp_send
 *   Events (79/80):   halls, hall_save, hall_delete, pkg_save, pkg_delete,
 *                     ev_list, ev_get, ev_save, ev_status, ev_pay, ev_pay_delete, ev_print, ev_send
 */
require_once dirname(__DIR__) . '/config/config.php';

$action = $_GET['action'] ?? '';
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$staffOk = in_array($action, ['appr_request', 'appr_status'], true);
$printing = in_array($action, ['corp_print', 'ev_print'], true);
if (!$printing) { header('Content-Type: application/json; charset=utf-8'); }

if ($staffOk) {
    if (!isClient() && !isStaff()) { jsonError('Please log in again.', 401); }
} else {
    requireClient();
}
if ($isPost) { csrfCheck(); }
$tid = (int)currentTenantId();

/** Plan feature or stop. */
function bzNeed(int $tid, string $f): void {
    if (!planHasFeature($tid, $f)) { jsonError((planFeatureRegistry()[$f]['label'] ?? 'This feature') . ' is not included in your plan. Please upgrade.', 403); }
}
function bzMonth(string $m): string { return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m) ? $m : date('Y-m'); }
function bzDate(string $d, string $def = ''): string { return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) ? $d : $def; }
function bzStr(string $k, int $max): string { return mb_substr(trim((string)($_POST[$k] ?? '')), 0, $max); }

try {
    // =====================================================================
    // 76 Brands
    // =====================================================================
    if ($action === 'brands') {
        bzNeed($tid, 'cloud_brands');
        $t = currentTenant();
        $brands = bizBrands($tid);
        foreach ($brands as &$b) { $b['logo_url'] = $b['logo'] ? mediaUrl($b['logo']) : ''; $b['menu_url'] = publicMenuUrl($t['slug']) . '?brand=' . rawurlencode($b['code']); }
        unset($b);
        $map = bizBrandCatMap($tid);
        $cats = db_all('SELECT id, name, (SELECT COUNT(*) FROM ' . tbl('items') . ' i WHERE i.category_id = c.id AND i.status = 1) dishes FROM ' . tbl('categories') . ' c WHERE c.tenant_id = :t AND c.status = 1 ORDER BY sort_order, id', [':t' => $tid]);
        foreach ($cats as &$c) { $c['brand_id'] = $map[(int)$c['id']] ?? 0; }
        unset($c);
        jsonSuccess('', ['brands' => $brands, 'categories' => $cats]);
    }
    if ($action === 'brand_save' && $isPost) {
        bzNeed($tid, 'cloud_brands');
        $id = (int)($_POST['id'] ?? 0);
        $name = bzStr('name', 120);
        if ($name === '') { jsonError('Enter the brand name.'); }
        $code = bizCode((string)($_POST['code'] ?? '') ?: $name);
        $dup = db_val('SELECT id FROM ' . tbl('brands') . ' WHERE tenant_id = :t AND code = :c AND id <> :i', [':t' => $tid, ':c' => $code, ':i' => $id]);
        if ($dup) { jsonError('Another brand already uses the link name "' . $code . '".'); }
        $color = preg_match('/^#[0-9a-f]{6}$/i', (string)($_POST['color'] ?? '')) ? $_POST['color'] : null;
        $row = ['name' => $name, 'code' => $code, 'tagline' => bzStr('tagline', 160) ?: null, 'color' => $color, 'active' => !empty($_POST['active']) ? 1 : 0];
        if (!empty($_FILES['logo']['tmp_name'])) {
            $p = uploadImage($_FILES['logo'], 'brands', 2 * 1024 * 1024);
            if (!$p || str_ends_with($p, '.pdf')) { jsonError('Logo must be a JPG / PNG / WebP image under 2 MB.'); }
            $row['logo'] = $p;
        }
        if ($id) {
            if (!db_val('SELECT id FROM ' . tbl('brands') . ' WHERE id = :i AND tenant_id = :t', [':i' => $id, ':t' => $tid])) { jsonError('Brand not found.', 404); }
            db_update('brands', $row, ['id' => $id]);
        } else {
            $id = (int)db_insert('brands', $row + ['tenant_id' => $tid]);
        }
        jsonSuccess('Brand saved.', ['id' => $id]);
    }
    if ($action === 'brand_delete' && $isPost) {
        bzNeed($tid, 'cloud_brands');
        $id = (int)($_POST['id'] ?? 0);
        if (!db_val('SELECT id FROM ' . tbl('brands') . ' WHERE id = :i AND tenant_id = :t', [':i' => $id, ':t' => $tid])) { jsonError('Brand not found.', 404); }
        db_query('DELETE FROM ' . tbl('brand_categories') . ' WHERE brand_id = :b AND tenant_id = :t', [':b' => $id, ':t' => $tid]);
        if (db_val('SELECT order_id FROM ' . tbl('order_brands') . ' WHERE brand_id = :b LIMIT 1', [':b' => $id])) {
            db_update('brands', ['active' => 0], ['id' => $id]);   // keep it for old reports
            jsonSuccess('Brand switched off (kept for old sales reports).');
        }
        db_query('DELETE FROM ' . tbl('brands') . ' WHERE id = :i AND tenant_id = :t', [':i' => $id, ':t' => $tid]);
        jsonSuccess('Brand deleted.');
    }
    if ($action === 'brand_cats' && $isPost) {
        bzNeed($tid, 'cloud_brands');
        $map = json_decode((string)($_POST['map'] ?? '{}'), true);
        if (!is_array($map)) { jsonError('Nothing to save.'); }
        $brands = array_column(bizBrands($tid), 'id');
        $n = 0;
        foreach ($map as $cid => $bid) {
            $cid = (int)$cid; $bid = (int)$bid;
            if (!db_val('SELECT id FROM ' . tbl('categories') . ' WHERE id = :c AND tenant_id = :t', [':c' => $cid, ':t' => $tid])) continue;
            if ($bid && !in_array($bid, array_map('intval', $brands), true)) continue;
            if ($bid) { db_query('REPLACE INTO ' . tbl('brand_categories') . ' (category_id, tenant_id, brand_id) VALUES (:c, :t, :b)', [':c' => $cid, ':t' => $tid, ':b' => $bid]); }
            else { db_query('DELETE FROM ' . tbl('brand_categories') . ' WHERE category_id = :c AND tenant_id = :t', [':c' => $cid, ':t' => $tid]); }
            $n++;
        }
        jsonSuccess('Saved ' . $n . ' categories.');
    }
    if ($action === 'brand_report') {
        bzNeed($tid, 'cloud_brands');
        $from = bzDate((string)($_GET['from'] ?? ''), date('Y-m-01')); $to = bzDate((string)($_GET['to'] ?? ''), date('Y-m-d'));
        $rows = db_all('SELECT COALESCE(b.name, \'No brand\') name, ob.brand_id, COUNT(o.id) orders, COALESCE(SUM(o.total),0) sales, COALESCE(AVG(o.total),0) avg_bill
                        FROM ' . tbl('orders') . ' o LEFT JOIN ' . tbl('order_brands') . ' ob ON ob.order_id = o.id LEFT JOIN ' . tbl('brands') . " b ON b.id = ob.brand_id
                        WHERE o.tenant_id = :t AND o.status <> 'cancelled' AND o.created_at BETWEEN :a AND :b GROUP BY ob.brand_id, b.name ORDER BY sales DESC",
            [':t' => $tid, ':a' => $from . ' 00:00:00', ':b' => $to . ' 23:59:59']);
        $top = db_all('SELECT ob.brand_id, oi.item_name, SUM(oi.qty) q FROM ' . tbl('order_brands') . ' ob JOIN ' . tbl('orders') . ' o ON o.id = ob.order_id JOIN ' . tbl('order_items') . " oi ON oi.order_id = o.id
                       WHERE ob.tenant_id = :t AND o.status <> 'cancelled' AND o.created_at BETWEEN :a AND :b GROUP BY ob.brand_id, oi.item_name ORDER BY q DESC",
            [':t' => $tid, ':a' => $from . ' 00:00:00', ':b' => $to . ' 23:59:59']);
        $tops = [];
        foreach ($top as $r) { if (count($tops[(int)$r['brand_id']] ?? []) < 3) $tops[(int)$r['brand_id']][] = $r['item_name'] . ' (' . (int)$r['q'] . ')'; }
        foreach ($rows as &$r) { $r['sales'] = round((float)$r['sales'], 2); $r['avg_bill'] = round((float)$r['avg_bill'], 2); $r['top'] = $tops[(int)$r['brand_id']] ?? []; }
        unset($r);
        jsonSuccess('', ['rows' => $rows, 'from' => $from, 'to' => $to]);
    }

    // =====================================================================
    // 77 Approvals
    // =====================================================================
    if ($action === 'appr_settings') {
        bzNeed($tid, 'approvals');
        if ($isPost) {
            tsetSave($tid, 'appr_on', !empty($_POST['on']) ? '1' : '0');
            tsetSave($tid, 'appr_disc_pct', (string)max(0, min(100, (float)($_POST['disc_pct'] ?? 20))));
            tsetSave($tid, 'appr_amount', (string)max(0, (float)($_POST['amount'] ?? 500)));
            tsetSave($tid, 'appr_pin_ok', !empty($_POST['pin_ok']) ? '1' : '0');
            $mob = preg_replace('/\D/', '', (string)($_POST['mobile'] ?? ''));
            if ($mob !== '' && !preg_match('/^[6-9]\d{9}$/', substr($mob, -10))) { jsonError('Enter a valid 10-digit mobile number.'); }
            tsetSave($tid, 'appr_mobile', $mob !== '' ? substr($mob, -10) : '');
            jsonSuccess('Approval rules saved.');
        }
        jsonSuccess('', apprConfig($tid) + ['owner_mobile' => bizOwnerMobile($tid)]);
    }
    if ($action === 'appr_list') {
        bzNeed($tid, 'approvals');
        db_query('UPDATE ' . tbl('approvals') . " SET status = 'expired' WHERE tenant_id = :t AND status = 'pending' AND created_at < :c", [':t' => $tid, ':c' => date('Y-m-d H:i:s', time() - 86400)]);
        $rows = db_all('SELECT a.id, a.kind, a.order_id, a.amount, a.detail, a.reason, a.by_type, a.by_name, a.status, a.decided_at, a.decided_via, a.used_at, a.created_at, o.order_no
                        FROM ' . tbl('approvals') . ' a LEFT JOIN ' . tbl('orders') . ' o ON o.id = a.order_id WHERE a.tenant_id = :t ORDER BY a.id DESC LIMIT 100', [':t' => $tid]);
        jsonSuccess('', ['rows' => $rows, 'kinds' => apprKinds(), 'pending' => count(array_filter($rows, fn($r) => $r['status'] === 'pending'))]);
    }
    if ($action === 'appr_decide' && $isPost) {
        bzNeed($tid, 'approvals');
        $r = db_one('SELECT * FROM ' . tbl('approvals') . ' WHERE id = :i AND tenant_id = :t', [':i' => (int)($_POST['id'] ?? 0), ':t' => $tid]);
        if (!$r) { jsonError('Request not found.', 404); }
        $msg = apprDecide($r, !empty($_POST['approve']), 'panel');
        jsonSuccess($msg);
    }
    if ($action === 'appr_request' && $isPost) {
        if (!function_exists('apprConfig') || !apprConfig($tid)['on']) { jsonError('Owner approval is not switched on.'); }
        $kind = (string)($_POST['kind'] ?? '');
        if (!isset(apprKinds()[$kind]) || $kind === 'cancel') { jsonError('Unknown request.'); }
        $orderId = (int)($_POST['order_id'] ?? 0);
        $o = db_one('SELECT id, order_no FROM ' . tbl('orders') . ' WHERE id = :i AND tenant_id = :t', [':i' => $orderId, ':t' => $tid]);
        if (!$o) { jsonError('Order not found.', 404); }
        $amount = max(0, round((float)($_POST['amount'] ?? 0), 2));
        $detail = mb_substr(trim((string)($_POST['detail'] ?? '')), 0, 200) ?: (apprKinds()[$kind] . ' on ' . $o['order_no']);
        $ap = apprCreate($tid, $kind, (int)$o['id'], $amount, $detail . ' (' . $o['order_no'] . ')', (string)($_POST['reason'] ?? ''));
        jsonSuccess('Sent to the owner on WhatsApp. Waiting for approval…', ['approval_id' => (int)$ap['id']]);
    }
    if ($action === 'appr_status') {
        $r = db_one('SELECT id, status, kind, order_id, decided_at FROM ' . tbl('approvals') . ' WHERE id = :i AND tenant_id = :t', [':i' => (int)($_GET['id'] ?? 0), ':t' => $tid]);
        if (!$r) { jsonError('Request not found.', 404); }
        jsonSuccess('', $r);
    }

    // =====================================================================
    // 78 Corporate accounts
    // =====================================================================
    if ($action === 'corp_list') {
        bzNeed($tid, 'corporate');
        $rows = db_all('SELECT * FROM ' . tbl('corporates') . ' WHERE tenant_id = :t ORDER BY active DESC, name', [':t' => $tid]);
        foreach ($rows as &$r) {
            $r['due'] = corpDue($tid, (int)$r['id']);
            $r['this_month'] = (float)db_val('SELECT COALESCE(SUM(o.total),0) FROM ' . tbl('corporate_orders') . ' co JOIN ' . tbl('orders') . " o ON o.id = co.order_id WHERE co.corporate_id = :c AND o.status <> 'cancelled' AND o.created_at >= :m", [':c' => $r['id'], ':m' => date('Y-m-01 00:00:00')]);
        }
        unset($r);
        $items = db_all('SELECT id, name, price, discount_price FROM ' . tbl('items') . ' WHERE tenant_id = :t AND status = 1 ORDER BY name', [':t' => $tid]);
        jsonSuccess('', ['rows' => $rows, 'items' => $items]);
    }
    if ($action === 'corp_save' && $isPost) {
        bzNeed($tid, 'corporate');
        $id = (int)($_POST['id'] ?? 0);
        $name = bzStr('name', 160);
        if ($name === '') { jsonError('Enter the company name.'); }
        $gst = strtoupper(preg_replace('/\s/', '', bzStr('gstin', 20)));
        if ($gst !== '' && !preg_match('/^\d{2}[A-Z]{5}\d{4}[A-Z][A-Z0-9]Z[A-Z0-9]$/', $gst)) { jsonError('GSTIN looks wrong (15 characters, e.g. 24ABCDE1234F1Z5).'); }
        $mob = preg_replace('/\D/', '', bzStr('mobile', 15));
        if ($mob !== '' && !preg_match('/^[6-9]\d{9}$/', substr($mob, -10))) { jsonError('Enter a valid 10-digit mobile number.'); }
        $email = bzStr('email', 160);
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) { jsonError('E-mail looks wrong.'); }
        $row = ['name' => $name, 'gstin' => $gst ?: null, 'contact_name' => bzStr('contact_name', 120) ?: null, 'mobile' => $mob !== '' ? substr($mob, -10) : null,
                'email' => $email ?: null, 'address' => bzStr('address', 255) ?: null, 'discount_pct' => max(0, min(50, (float)($_POST['discount_pct'] ?? 0))),
                'credit_limit' => max(0, (float)($_POST['credit_limit'] ?? 0)), 'active' => isset($_POST['active']) ? (!empty($_POST['active']) ? 1 : 0) : 1];
        if ($id) {
            if (!db_val('SELECT id FROM ' . tbl('corporates') . ' WHERE id = :i AND tenant_id = :t', [':i' => $id, ':t' => $tid])) { jsonError('Company not found.', 404); }
            db_update('corporates', $row, ['id' => $id]);
        } else { $id = (int)db_insert('corporates', $row + ['tenant_id' => $tid]); }
        jsonSuccess('Company saved.', ['id' => $id]);
    }
    if ($action === 'corp_delete' && $isPost) {
        bzNeed($tid, 'corporate');
        $id = (int)($_POST['id'] ?? 0);
        if (!db_val('SELECT id FROM ' . tbl('corporates') . ' WHERE id = :i AND tenant_id = :t', [':i' => $id, ':t' => $tid])) { jsonError('Company not found.', 404); }
        if (corpDue($tid, $id) > 0) { jsonError('This company still has an unpaid bill. Mark it paid first.'); }
        db_update('corporates', ['active' => 0], ['id' => $id]);
        jsonSuccess('Company switched off.');
    }
    // Helper: company of this restaurant.
    $corp = null;
    if (in_array($action, ['corp_order', 'corp_tag', 'corp_month', 'corp_invoice', 'corp_print', 'corp_send'], true)) {
        bzNeed($tid, 'corporate');
        $corp = db_one('SELECT * FROM ' . tbl('corporates') . ' WHERE id = :i AND tenant_id = :t', [':i' => (int)($_POST['corporate_id'] ?? $_GET['corporate_id'] ?? 0), ':t' => $tid]);
        if (!$corp) { jsonError('Company not found.', 404); }
    }
    if ($action === 'corp_order' && $isPost) {
        if (!(int)$corp['active']) { jsonError('This company is switched off.'); }
        $items = json_decode((string)($_POST['items'] ?? '[]'), true);
        if (!is_array($items) || !$items) { jsonError('Add at least one dish.'); }
        $emp = bzStr('emp_name', 120);
        // Credit limit check (estimate before creating).
        $orderId = bizCreateOrder($tid, $items, $corp['name'] . ($emp !== '' ? ' — ' . $emp : ''), (string)$corp['mobile'], (float)$corp['discount_pct'], 'Company bill: ' . $corp['name'] . (bzStr('note', 120) !== '' ? ' · ' . bzStr('note', 120) : ''), 'corporate');
        $total = (float)db_val('SELECT total FROM ' . tbl('orders') . ' WHERE id = :i', [':i' => $orderId]);
        db_insert('corporate_orders', ['order_id' => $orderId, 'tenant_id' => $tid, 'corporate_id' => $corp['id'], 'emp_name' => $emp ?: null]);
        $due = corpDue($tid, (int)$corp['id']);
        $warn = ((float)$corp['credit_limit'] > 0 && $due > (float)$corp['credit_limit']) ? ' Credit limit crossed: due ' . money($due) . ' / limit ' . money($corp['credit_limit']) . '.' : '';
        $no = db_val('SELECT order_no FROM ' . tbl('orders') . ' WHERE id = :i', [':i' => $orderId]);
        jsonSuccess('Order ' . $no . ' of ' . money($total) . ' added to ' . $corp['name'] . '\'s monthly bill.' . $warn, ['order_id' => $orderId, 'due' => $due]);
    }
    if ($action === 'corp_tag' && $isPost) {
        $no = bzStr('order_no', 40);
        $o = db_one('SELECT id, order_no, status, payment_status, total FROM ' . tbl('orders') . ' WHERE tenant_id = :t AND order_no = :n ORDER BY id DESC LIMIT 1', [':t' => $tid, ':n' => $no]);
        if (!$o) { jsonError('No bill with number ' . $no . '.'); }
        if ($o['status'] === 'cancelled') { jsonError('That bill is cancelled.'); }
        if (db_val('SELECT order_id FROM ' . tbl('corporate_orders') . ' WHERE order_id = :o', [':o' => $o['id']])) { jsonError('That bill is already on a company account.'); }
        if ($o['payment_status'] === 'paid') { jsonError('That bill is already paid at the counter, so it cannot go on the monthly bill.'); }
        db_insert('corporate_orders', ['order_id' => $o['id'], 'tenant_id' => $tid, 'corporate_id' => $corp['id'], 'emp_name' => bzStr('emp_name', 120) ?: null]);
        jsonSuccess('Bill ' . $o['order_no'] . ' (' . money($o['total']) . ') added to ' . $corp['name'] . '.');
    }
    if ($action === 'corp_untag' && $isPost) {
        bzNeed($tid, 'corporate');
        $oid = (int)($_POST['order_id'] ?? 0);
        $r = db_one('SELECT co.*, o.payment_status FROM ' . tbl('corporate_orders') . ' co JOIN ' . tbl('orders') . ' o ON o.id = co.order_id WHERE co.order_id = :o AND co.tenant_id = :t', [':o' => $oid, ':t' => $tid]);
        if (!$r) { jsonError('Not on a company account.', 404); }
        if ($r['invoice_id'] && $r['payment_status'] === 'paid') { jsonError('This bill is already paid by the company.'); }
        db_query('DELETE FROM ' . tbl('corporate_orders') . ' WHERE order_id = :o AND tenant_id = :t', [':o' => $oid, ':t' => $tid]);
        jsonSuccess('Removed from the company account. Collect it at the counter.');
    }
    if ($action === 'corp_month') {
        $month = bzMonth((string)($_GET['month'] ?? ''));
        $data = corpMonth($tid, (int)$corp['id'], $month);
        $inv = db_one('SELECT * FROM ' . tbl('corporate_invoices') . ' WHERE corporate_id = :c AND month = :m', [':c' => $corp['id'], ':m' => $month]);
        jsonSuccess('', $data + ['invoice' => $inv, 'month' => $month, 'corp' => $corp]);
    }
    if ($action === 'corp_invoice' && $isPost) {
        $month = bzMonth((string)($_POST['month'] ?? ''));
        $data = corpMonth($tid, (int)$corp['id'], $month);
        $inv = db_one('SELECT * FROM ' . tbl('corporate_invoices') . ' WHERE corporate_id = :c AND month = :m', [':c' => $corp['id'], ':m' => $month]);
        if ($inv && $inv['status'] === 'paid') { jsonError('This month is already paid.'); }
        if (!$data['sum']['orders']) { jsonError('No unpaid company orders in this month.'); }
        $vals = ['orders' => $data['sum']['orders'], 'subtotal' => $data['sum']['subtotal'], 'tax' => $data['sum']['tax'], 'discount' => $data['sum']['discount'], 'total' => $data['sum']['total']];
        if ($inv) { db_update('corporate_invoices', $vals, ['id' => $inv['id']]); $invId = (int)$inv['id']; }
        else {
            $no = 'CB-' . str_replace('-', '', $month) . '-' . str_pad((string)((int)db_val('SELECT COUNT(*) FROM ' . tbl('corporate_invoices') . ' WHERE tenant_id = :t AND month = :m', [':t' => $tid, ':m' => $month]) + 1), 3, '0', STR_PAD_LEFT);
            $invId = (int)db_insert('corporate_invoices', $vals + ['tenant_id' => $tid, 'corporate_id' => $corp['id'], 'month' => $month, 'inv_no' => $no]);
        }
        foreach ($data['rows'] as $r) { if ($r['payment_status'] !== 'paid') db_update('corporate_orders', ['invoice_id' => $invId], ['order_id' => $r['id']]); }
        jsonSuccess('Monthly bill ready: ' . money($vals['total']) . ' for ' . $vals['orders'] . ' orders.', ['invoice_id' => $invId]);
    }
    if ($action === 'corp_pay' && $isPost) {
        bzNeed($tid, 'corporate');
        $inv = db_one('SELECT * FROM ' . tbl('corporate_invoices') . ' WHERE id = :i AND tenant_id = :t', [':i' => (int)($_POST['invoice_id'] ?? 0), ':t' => $tid]);
        if (!$inv) { jsonError('Bill not found.', 404); }
        if ($inv['status'] === 'paid') { jsonError('Already paid.'); }
        $mode = in_array($_POST['mode'] ?? '', ['bank', 'upi', 'cash', 'card', 'cheque'], true) ? $_POST['mode'] : 'bank';
        $ref = bzStr('ref', 120);
        $paidOn = bzDate((string)($_POST['paid_on'] ?? ''), date('Y-m-d'));
        $orders = db_all('SELECT o.id, o.total FROM ' . tbl('corporate_orders') . ' co JOIN ' . tbl('orders') . " o ON o.id = co.order_id WHERE co.invoice_id = :i AND co.tenant_id = :t AND o.payment_status = 'pending' AND o.status <> 'cancelled'", [':i' => $inv['id'], ':t' => $tid]);
        foreach ($orders as $o) {
            db_update('orders', ['payment_status' => 'paid', 'payment_mode' => $mode === 'cheque' ? 'bank' : $mode, 'payment_ref' => mb_substr($inv['inv_no'] . ($ref !== '' ? ' / ' . $ref : ''), 0, 120)], ['id' => $o['id']]);
            db_insert('order_payments', ['order_id' => $o['id'], 'tenant_id' => $tid, 'mode' => $mode === 'cheque' ? 'bank' : $mode, 'amount' => $o['total'], 'ref' => mb_substr($inv['inv_no'], 0, 120)]);
        }
        db_update('corporate_invoices', ['status' => 'paid', 'paid_on' => $paidOn, 'pay_mode' => $mode, 'pay_ref' => $ref ?: null], ['id' => $inv['id']]);
        jsonSuccess('Payment saved. ' . count($orders) . ' orders marked paid.');
    }
    if ($action === 'corp_send' && $isPost) {
        $month = bzMonth((string)($_POST['month'] ?? ''));
        $inv = db_one('SELECT * FROM ' . tbl('corporate_invoices') . ' WHERE corporate_id = :c AND month = :m', [':c' => $corp['id'], ':m' => $month]);
        if (!$inv) { jsonError('Make the monthly bill first.'); }
        if (!$corp['mobile']) { jsonError('Add the company\'s mobile number first.'); }
        $t = currentTenant();
        $msg = "🧾 *Monthly bill — " . date('F Y', strtotime($month . '-01')) . "*\n" . $t['restaurant_name'] . "\n\nTo: " . $corp['name'] . "\nBill no: " . $inv['inv_no']
             . "\nOrders: " . $inv['orders'] . "\nAmount: *" . money($inv['total']) . "*" . ($inv['status'] === 'paid' ? "\nStatus: Paid ✅" : "\n\nPlease pay at your convenience. Thank you!");
        $id = sendWhatsApp($corp['mobile'], $msg, null, $tid, 'corporate_bill', true);
        $id ? jsonSuccess('Bill sent on WhatsApp.') : jsonError('WhatsApp is not set up / not in your plan.');
    }
    if ($action === 'corp_print') {
        $month = bzMonth((string)($_GET['month'] ?? ''));
        $data = corpMonth($tid, (int)$corp['id'], $month);
        $inv = db_one('SELECT * FROM ' . tbl('corporate_invoices') . ' WHERE corporate_id = :c AND month = :m', [':c' => $corp['id'], ':m' => $month]);
        $t = currentTenant();
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html><head><meta charset="utf-8"><title>Bill ' . e($inv['inv_no'] ?? $month) . '</title><style>body{font-family:system-ui,Arial,sans-serif;max-width:820px;margin:20px auto;color:#222;font-size:14px}table{width:100%;border-collapse:collapse}td,th{border-bottom:1px solid #ddd;padding:6px;text-align:left}.r{text-align:right}h2{margin:0}.muted{color:#666}@media print{button{display:none}}</style></head><body>';
        echo '<button onclick="print()" style="float:right;padding:8px 14px">Print / Save PDF</button><h2>' . e($t['restaurant_name']) . '</h2><div class="muted">' . e($t['address'] ?? '') . ' ' . e($t['city'] ?? '') . ($t['gst_no'] ? '<br>GSTIN: ' . e($t['gst_no']) : '') . '</div><hr>';
        echo '<table style="border:0"><tr><td style="border:0"><b>Bill to:</b><br>' . e($corp['name']) . '<br>' . e((string)$corp['address']) . ($corp['gstin'] ? '<br>GSTIN: ' . e($corp['gstin']) : '') . '</td><td style="border:0" class="r"><b>Monthly bill</b><br>' . e($inv['inv_no'] ?? 'Draft') . '<br>' . date('F Y', strtotime($month . '-01')) . ($inv && $inv['status'] === 'paid' ? '<br><b>PAID</b> ' . e($inv['paid_on']) : '') . '</td></tr></table>';
        echo '<table><tr><th>Date</th><th>Bill no</th><th>Person</th><th class="r">Amount</th><th class="r">GST</th><th class="r">Total</th></tr>';
        foreach ($data['rows'] as $r) {
            if ($r['payment_status'] === 'paid' && !$r['invoice_id']) continue;
            echo '<tr><td>' . date('d-m-Y', strtotime($r['created_at'])) . '</td><td>' . e($r['order_no']) . '</td><td>' . e((string)$r['emp_name']) . '</td><td class="r">' . number_format((float)$r['subtotal'] + (float)$r['service_charge'] - (float)$r['discount'], 2) . '</td><td class="r">' . number_format((float)$r['tax'], 2) . '</td><td class="r">' . number_format((float)$r['total'], 2) . '</td></tr>';
        }
        $s = $data['sum'];
        echo '<tr><th colspan="3">Total (' . $s['orders'] . ' orders)' . ($s['discount'] > 0 ? ' · discounts ' . money($s['discount']) : '') . '</th><th class="r">' . number_format($s['subtotal'] - $s['discount'], 2) . '</th><th class="r">' . number_format($s['tax'], 2) . '</th><th class="r">' . money($s['total']) . '</th></tr></table>';
        echo '<p class="muted">GST split: CGST ' . number_format($s['tax'] / 2, 2) . ' + SGST ' . number_format($s['tax'] / 2, 2) . '. Thank you for your business.</p></body></html>';
        exit;
    }

    // =====================================================================
    // 79 / 80 Catering, party & banquet bookings
    // =====================================================================
    $evOn = planHasFeature($tid, 'catering') || planHasFeature($tid, 'banquet');
    if (in_array($action, ['halls', 'hall_save', 'hall_delete', 'pkg_save', 'pkg_delete', 'ev_list', 'ev_get', 'ev_save', 'ev_status', 'ev_pay', 'ev_pay_delete', 'ev_print', 'ev_send'], true) && !$evOn) {
        jsonError('Catering & banquet booking is not included in your plan. Please upgrade.', 403);
    }
    if ($action === 'halls') {
        jsonSuccess('', ['halls' => db_all('SELECT * FROM ' . tbl('halls') . ' WHERE tenant_id = :t ORDER BY active DESC, name', [':t' => $tid]),
            'packages' => db_all('SELECT * FROM ' . tbl('event_packages') . ' WHERE tenant_id = :t ORDER BY active DESC, per_plate', [':t' => $tid]),
            'banquet' => planHasFeature($tid, 'banquet'), 'catering' => planHasFeature($tid, 'catering'), 'tax_pct' => (float)tset($tid, 'ev_tax_pct', '5')]);
    }
    if ($action === 'hall_save' && $isPost) {
        bzNeed($tid, 'banquet');
        $id = (int)($_POST['id'] ?? 0); $name = bzStr('name', 120);
        if ($name === '') { jsonError('Enter the hall name.'); }
        $row = ['name' => $name, 'capacity' => max(0, (int)($_POST['capacity'] ?? 0)), 'rent' => max(0, (float)($_POST['rent'] ?? 0)), 'note' => bzStr('note', 255) ?: null, 'active' => isset($_POST['active']) ? (!empty($_POST['active']) ? 1 : 0) : 1];
        if ($id) { if (!db_val('SELECT id FROM ' . tbl('halls') . ' WHERE id = :i AND tenant_id = :t', [':i' => $id, ':t' => $tid])) { jsonError('Hall not found.', 404); } db_update('halls', $row, ['id' => $id]); }
        else { $id = (int)db_insert('halls', $row + ['tenant_id' => $tid]); }
        jsonSuccess('Hall saved.', ['id' => $id]);
    }
    if ($action === 'hall_delete' && $isPost) {
        $id = (int)($_POST['id'] ?? 0);
        if (db_val('SELECT id FROM ' . tbl('events') . " WHERE hall_id = :h AND tenant_id = :t AND status IN ('enquiry','confirmed') AND event_date >= CURDATE() LIMIT 1", [':h' => $id, ':t' => $tid])) { jsonError('This hall has upcoming bookings. Switch it off instead.'); }
        db_query('UPDATE ' . tbl('halls') . ' SET active = 0 WHERE id = :i AND tenant_id = :t', [':i' => $id, ':t' => $tid]);
        jsonSuccess('Hall switched off.');
    }
    if ($action === 'pkg_save' && $isPost) {
        $id = (int)($_POST['id'] ?? 0); $name = bzStr('name', 120);
        if ($name === '') { jsonError('Enter the package name.'); }
        $row = ['name' => $name, 'per_plate' => max(0, (float)($_POST['per_plate'] ?? 0)), 'min_guests' => max(0, (int)($_POST['min_guests'] ?? 0)), 'menu_text' => bzStr('menu_text', 3000) ?: null, 'active' => isset($_POST['active']) ? (!empty($_POST['active']) ? 1 : 0) : 1];
        if ($id) { if (!db_val('SELECT id FROM ' . tbl('event_packages') . ' WHERE id = :i AND tenant_id = :t', [':i' => $id, ':t' => $tid])) { jsonError('Package not found.', 404); } db_update('event_packages', $row, ['id' => $id]); }
        else { $id = (int)db_insert('event_packages', $row + ['tenant_id' => $tid]); }
        if (isset($_POST['tax_pct'])) { tsetSave($tid, 'ev_tax_pct', (string)max(0, min(28, (float)$_POST['tax_pct']))); }
        jsonSuccess('Package saved.', ['id' => $id]);
    }
    if ($action === 'pkg_delete' && $isPost) {
        db_query('UPDATE ' . tbl('event_packages') . ' SET active = 0 WHERE id = :i AND tenant_id = :t', [':i' => (int)($_POST['id'] ?? 0), ':t' => $tid]);
        jsonSuccess('Package switched off.');
    }
    if ($action === 'ev_list') {
        $month = bzMonth((string)($_GET['month'] ?? ''));
        $rows = db_all('SELECT e.*, h.name hall_name, (SELECT COALESCE(SUM(amount),0) FROM ' . tbl('event_payments') . ' p WHERE p.event_id = e.id) paid
                        FROM ' . tbl('events') . ' e LEFT JOIN ' . tbl('halls') . ' h ON h.id = e.hall_id WHERE e.tenant_id = :t AND e.event_date BETWEEN :a AND :b ORDER BY e.event_date, e.start_time',
            [':t' => $tid, ':a' => $month . '-01', ':b' => date('Y-m-t', strtotime($month . '-01'))]);
        $upcoming = db_all('SELECT e.id, e.title, e.event_date, e.slot, e.guests, e.status, h.name hall_name FROM ' . tbl('events') . ' e LEFT JOIN ' . tbl('halls') . " h ON h.id = e.hall_id
                            WHERE e.tenant_id = :t AND e.event_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 14 DAY) AND e.status IN ('enquiry','confirmed') ORDER BY e.event_date LIMIT 20", [':t' => $tid]);
        $sum = ['count' => 0, 'value' => 0, 'paid' => 0, 'guests' => 0];
        foreach ($rows as &$r) {
            $r['paid'] = round((float)$r['paid'], 2); $r['due'] = round(max(0, (float)$r['total'] - $r['paid']), 2);
            if ($r['status'] !== 'cancelled') { $sum['count']++; $sum['value'] += (float)$r['total']; $sum['paid'] += $r['paid']; $sum['guests'] += (int)$r['guests']; }
        }
        unset($r);
        jsonSuccess('', ['rows' => $rows, 'month' => $month, 'sum' => $sum, 'upcoming' => $upcoming]);
    }
    if ($action === 'ev_get') {
        $e = db_one('SELECT * FROM ' . tbl('events') . ' WHERE id = :i AND tenant_id = :t', [':i' => (int)($_GET['id'] ?? 0), ':t' => $tid]);
        if (!$e) { jsonError('Booking not found.', 404); }
        $e['extras'] = json_decode((string)$e['extras_json'], true) ?: [];
        $e['payments'] = db_all('SELECT * FROM ' . tbl('event_payments') . ' WHERE event_id = :e ORDER BY paid_on, id', [':e' => $e['id']]);
        $e['paid'] = round(array_sum(array_map(fn($p) => (float)$p['amount'], $e['payments'])), 2);
        $e['calc'] = eventTotals($e);
        jsonSuccess('', $e);
    }
    if ($action === 'ev_save' && $isPost) {
        $id = (int)($_POST['id'] ?? 0);
        $kind = in_array($_POST['kind'] ?? '', ['party', 'catering', 'banquet'], true) ? $_POST['kind'] : 'party';
        if ($kind === 'banquet') bzNeed($tid, 'banquet'); else bzNeed($tid, 'catering');
        $name = bzStr('customer_name', 120); $date = bzDate((string)($_POST['event_date'] ?? ''));
        if ($name === '') { jsonError('Enter the customer name.'); }
        if ($date === '') { jsonError('Choose the event date.'); }
        $mob = preg_replace('/\D/', '', bzStr('mobile', 15));
        if ($mob !== '' && !preg_match('/^[6-9]\d{9}$/', substr($mob, -10))) { jsonError('Enter a valid 10-digit mobile number.'); }
        $slot = in_array($_POST['slot'] ?? '', ['breakfast', 'lunch', 'dinner', 'full', 'custom'], true) ? $_POST['slot'] : 'dinner';
        $hallId = (int)($_POST['hall_id'] ?? 0) ?: null;
        if ($hallId && !db_val('SELECT id FROM ' . tbl('halls') . ' WHERE id = :h AND tenant_id = :t', [':h' => $hallId, ':t' => $tid])) { $hallId = null; }
        $status = in_array($_POST['status'] ?? '', ['enquiry', 'confirmed', 'completed', 'cancelled'], true) ? $_POST['status'] : 'enquiry';
        if ($hallId && in_array($status, ['enquiry', 'confirmed'], true) && ($c = eventHallClash($tid, $hallId, $date, $slot, $id))) {
            jsonError('The hall is already booked on this date (' . $c['slot'] . '): ' . $c['title'] . ' — ' . $c['customer_name'] . '.');
        }
        $pkgId = (int)($_POST['package_id'] ?? 0) ?: null;
        if ($pkgId && !db_val('SELECT id FROM ' . tbl('event_packages') . ' WHERE id = :p AND tenant_id = :t', [':p' => $pkgId, ':t' => $tid])) { $pkgId = null; }
        $extras = [];
        foreach ((array)json_decode((string)($_POST['extras'] ?? '[]'), true) as $x) {
            $lbl = mb_substr(trim((string)($x['label'] ?? '')), 0, 80); $amt = round((float)($x['amount'] ?? 0), 2);
            if ($lbl !== '' && $amt != 0) $extras[] = ['label' => $lbl, 'amount' => $amt];
        }
        $st = trim((string)($_POST['start_time'] ?? '')); $et = trim((string)($_POST['end_time'] ?? ''));
        $row = ['kind' => $kind, 'title' => bzStr('title', 160) ?: (ucfirst($kind) . ' — ' . $name), 'customer_name' => $name, 'mobile' => $mob !== '' ? substr($mob, -10) : null,
            'event_date' => $date, 'slot' => $slot, 'start_time' => preg_match('/^\d{2}:\d{2}$/', $st) ? $st . ':00' : null, 'end_time' => preg_match('/^\d{2}:\d{2}$/', $et) ? $et . ':00' : null,
            'hall_id' => $hallId, 'venue' => bzStr('venue', 255) ?: null, 'guests' => max(0, min(100000, (int)($_POST['guests'] ?? 0))), 'package_id' => $pkgId,
            'per_plate' => max(0, (float)($_POST['per_plate'] ?? 0)), 'hall_rent' => max(0, (float)($_POST['hall_rent'] ?? 0)), 'extras_json' => $extras ? json_encode($extras, JSON_UNESCAPED_UNICODE) : null,
            'discount' => max(0, (float)($_POST['discount'] ?? 0)), 'tax_pct' => max(0, min(28, (float)($_POST['tax_pct'] ?? 0))), 'menu_text' => bzStr('menu_text', 3000) ?: null,
            'note' => bzStr('note', 500) ?: null, 'status' => $status];
        $row['total'] = eventTotals($row)['total'];
        if ($id) {
            if (!db_val('SELECT id FROM ' . tbl('events') . ' WHERE id = :i AND tenant_id = :t', [':i' => $id, ':t' => $tid])) { jsonError('Booking not found.', 404); }
            db_update('events', $row, ['id' => $id]);
        } else { $id = (int)db_insert('events', $row + ['tenant_id' => $tid]); }
        jsonSuccess('Booking saved. Total ' . money($row['total']) . '.', ['id' => $id, 'total' => $row['total']]);
    }
    if ($action === 'ev_status' && $isPost) {
        $e = db_one('SELECT * FROM ' . tbl('events') . ' WHERE id = :i AND tenant_id = :t', [':i' => (int)($_POST['id'] ?? 0), ':t' => $tid]);
        if (!$e) { jsonError('Booking not found.', 404); }
        $st = in_array($_POST['status'] ?? '', ['enquiry', 'confirmed', 'completed', 'cancelled'], true) ? $_POST['status'] : '';
        if ($st === '') { jsonError('Invalid status.'); }
        if (in_array($st, ['enquiry', 'confirmed'], true) && $e['hall_id'] && ($c = eventHallClash($tid, (int)$e['hall_id'], $e['event_date'], $e['slot'], (int)$e['id']))) { jsonError('The hall is already booked then: ' . $c['title'] . '.'); }
        db_update('events', ['status' => $st], ['id' => $e['id']]);
        jsonSuccess('Marked ' . $st . '.');
    }
    if ($action === 'ev_pay' && $isPost) {
        $e = db_one('SELECT * FROM ' . tbl('events') . ' WHERE id = :i AND tenant_id = :t', [':i' => (int)($_POST['event_id'] ?? 0), ':t' => $tid]);
        if (!$e) { jsonError('Booking not found.', 404); }
        $amt = round((float)($_POST['amount'] ?? 0), 2);
        if ($amt <= 0 || $amt > 10000000) { jsonError('Enter a valid amount.'); }
        $mode = in_array($_POST['mode'] ?? '', ['cash', 'upi', 'card', 'bank', 'cheque'], true) ? $_POST['mode'] : 'cash';
        db_insert('event_payments', ['tenant_id' => $tid, 'event_id' => $e['id'], 'amount' => $amt, 'mode' => $mode, 'ref' => bzStr('ref', 120) ?: null, 'paid_on' => bzDate((string)($_POST['paid_on'] ?? ''), date('Y-m-d'))]);
        if ($e['status'] === 'enquiry') { db_update('events', ['status' => 'confirmed'], ['id' => $e['id']]); }
        $paid = (float)db_val('SELECT COALESCE(SUM(amount),0) FROM ' . tbl('event_payments') . ' WHERE event_id = :e', [':e' => $e['id']]);
        jsonSuccess('Payment of ' . money($amt) . ' saved. Balance ' . money(max(0, (float)$e['total'] - $paid)) . '.');
    }
    if ($action === 'ev_pay_delete' && $isPost) {
        $n = db_query('DELETE FROM ' . tbl('event_payments') . ' WHERE id = :i AND tenant_id = :t', [':i' => (int)($_POST['id'] ?? 0), ':t' => $tid])->rowCount();
        $n ? jsonSuccess('Payment removed.') : jsonError('Payment not found.', 404);
    }
    if ($action === 'ev_send' && $isPost) {
        $e = db_one('SELECT * FROM ' . tbl('events') . ' WHERE id = :i AND tenant_id = :t', [':i' => (int)($_POST['id'] ?? 0), ':t' => $tid]);
        if (!$e) { jsonError('Booking not found.', 404); }
        if (!$e['mobile']) { jsonError('Add the customer\'s mobile number first.'); }
        $t = currentTenant(); $c = eventTotals($e);
        $paid = (float)db_val('SELECT COALESCE(SUM(amount),0) FROM ' . tbl('event_payments') . ' WHERE event_id = :e', [':e' => $e['id']]);
        $hall = $e['hall_id'] ? db_val('SELECT name FROM ' . tbl('halls') . ' WHERE id = :h', [':h' => $e['hall_id']]) : '';
        $msg = ($e['status'] === 'confirmed' ? "✅ *Booking confirmed*" : "📝 *Quotation*") . " — " . $t['restaurant_name'] . "\n\n" . $e['title'] . "\nDate: " . date('D, j M Y', strtotime($e['event_date'])) . ' (' . $e['slot'] . ')'
             . ($hall ? "\nHall: " . $hall : '') . ($e['venue'] ? "\nVenue: " . $e['venue'] : '') . "\nGuests: " . $e['guests']
             . ((float)$e['per_plate'] > 0 ? "\nPer plate: " . money($e['per_plate']) . ' × ' . $e['guests'] . ' = ' . money($c['food']) : '')
             . ((float)$e['hall_rent'] > 0 ? "\nHall rent: " . money($e['hall_rent']) : '') . ($c['extras'] != 0 ? "\nExtras: " . money($c['extras']) : '')
             . ((float)$e['discount'] > 0 ? "\nDiscount: -" . money($e['discount']) : '') . ($c['tax'] > 0 ? "\nGST: " . money($c['tax']) : '')
             . "\n*Total: " . money($c['total']) . "*" . ($paid > 0 ? "\nAdvance received: " . money($paid) . "\nBalance: " . money(max(0, $c['total'] - $paid)) : '')
             . ($e['menu_text'] ? "\n\nMenu:\n" . mb_substr($e['menu_text'], 0, 800) : '') . "\n\nThank you!";
        $id = sendWhatsApp($e['mobile'], $msg, null, $tid, 'event_quote', true);
        $id ? jsonSuccess('Sent on WhatsApp.') : jsonError('WhatsApp is not set up / not in your plan.');
    }
    if ($action === 'ev_print') {
        $e = db_one('SELECT e.*, h.name hall_name FROM ' . tbl('events') . ' e LEFT JOIN ' . tbl('halls') . ' h ON h.id = e.hall_id WHERE e.id = :i AND e.tenant_id = :t', [':i' => (int)($_GET['id'] ?? 0), ':t' => $tid]);
        if (!$e) { http_response_code(404); echo 'Booking not found.'; exit; }
        $t = currentTenant(); $c = eventTotals($e); $kitchen = ($_GET['view'] ?? '') === 'kitchen';
        $pays = db_all('SELECT * FROM ' . tbl('event_payments') . ' WHERE event_id = :e ORDER BY paid_on', [':e' => $e['id']]);
        $paid = array_sum(array_map(fn($p) => (float)$p['amount'], $pays));
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html><head><meta charset="utf-8"><title>' . e($e['title']) . '</title><style>body{font-family:system-ui,Arial,sans-serif;max-width:760px;margin:20px auto;color:#222;font-size:14px}table{width:100%;border-collapse:collapse}td,th{border-bottom:1px solid #ddd;padding:6px;text-align:left}.r{text-align:right}.muted{color:#666}pre{white-space:pre-wrap;font-family:inherit;background:#f7f7f7;padding:10px;border-radius:8px}@media print{button{display:none}}</style></head><body>';
        echo '<button onclick="print()" style="float:right;padding:8px 14px">Print / Save PDF</button><h2 style="margin:0">' . e($t['restaurant_name']) . '</h2><div class="muted">' . e((string)$t['address']) . ' ' . e((string)$t['city']) . ($t['gst_no'] ? ' · GSTIN ' . e($t['gst_no']) : '') . '</div><hr>';
        echo '<h3>' . ($kitchen ? 'Kitchen prep sheet' : ($e['status'] === 'confirmed' || $e['status'] === 'completed' ? 'Booking confirmation' : 'Quotation')) . ' — ' . e($e['title']) . '</h3>';
        echo '<table><tr><td><b>Customer</b><br>' . e($e['customer_name']) . ' ' . e((string)$e['mobile']) . '</td><td><b>Date</b><br>' . date('D, j M Y', strtotime($e['event_date'])) . ' · ' . e($e['slot']) . ($e['start_time'] ? ' ' . date('g:i A', strtotime($e['start_time'])) : '') . '</td><td><b>Guests</b><br>' . (int)$e['guests'] . '</td><td><b>' . ($e['hall_name'] ? 'Hall' : 'Venue') . '</b><br>' . e((string)($e['hall_name'] ?: $e['venue'])) . '</td></tr></table>';
        if ($e['menu_text']) { echo '<h4>Menu' . ($kitchen ? ' (for ' . (int)$e['guests'] . ' guests)' : '') . '</h4><pre>' . e($e['menu_text']) . '</pre>'; }
        if (!$kitchen) {
            echo '<table>';
            if ((float)$e['per_plate'] > 0) echo '<tr><td>Food: ' . money($e['per_plate']) . ' × ' . (int)$e['guests'] . ' plates</td><td class="r">' . money($c['food']) . '</td></tr>';
            if ((float)$e['hall_rent'] > 0) echo '<tr><td>Hall rent</td><td class="r">' . money($e['hall_rent']) . '</td></tr>';
            foreach (json_decode((string)$e['extras_json'], true) ?: [] as $x) echo '<tr><td>' . e($x['label']) . '</td><td class="r">' . money($x['amount']) . '</td></tr>';
            if ((float)$e['discount'] > 0) echo '<tr><td>Discount</td><td class="r">-' . money($e['discount']) . '</td></tr>';
            if ($c['tax'] > 0) echo '<tr><td>GST ' . (float)$e['tax_pct'] . '%</td><td class="r">' . money($c['tax']) . '</td></tr>';
            echo '<tr><th>Total</th><th class="r">' . money($c['total']) . '</th></tr>';
            foreach ($pays as $p) echo '<tr><td class="muted">Received ' . date('d-m-Y', strtotime($p['paid_on'])) . ' (' . e($p['mode']) . ')</td><td class="r muted">-' . money($p['amount']) . '</td></tr>';
            echo '<tr><th>Balance</th><th class="r">' . money(max(0, $c['total'] - $paid)) . '</th></tr></table>';
        } else {
            echo '<p><b>Plates to prepare:</b> ' . (int)$e['guests'] . ' (+5% extra = ' . (int)ceil($e['guests'] * 1.05) . ')</p>';
        }
        if ($e['note']) echo '<p class="muted">Note: ' . e($e['note']) . '</p>';
        echo '</body></html>';
        exit;
    }

    jsonError('Unknown action.', 404);
} catch (Throwable $e) {
    error_log('api/biz.php: ' . $e->getMessage());
    if ($printing) { http_response_code(500); echo 'Something went wrong.'; exit; }
    jsonError('Something went wrong. Please try again.', 500);
}
