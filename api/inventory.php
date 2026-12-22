<?php
/**
 * Inventory API — restaurant owner, plan feature 'inventory'.
 *   GET  materials                 raw materials with stock / min / cost
 *   GET  recipe&item_id=           one dish's recipe
 *   GET  costing                   food cost & margin per dish
 *   GET  suppliers                 suppliers with balance
 *   GET  purchases                 last 200 purchase bills
 *   GET  history[&material_id=]    stock movements
 *   GET  items                     menu items (for the recipe picker)
 *   POST material_save / material_delete
 *   POST recipe_save {item_id, lines:[{material_id, qty}]}
 *   POST supplier_save / supplier_pay
 *   POST purchase {supplier_id, bill_no, bill_date, paid, note, lines:[{material_id, qty, rate}], image(file)}
 *   POST waste {material_id, qty, note}
 *   POST adjust {material_id, stock, note}     (physical count)
 *   POST settings {auto_soldout}
 */
require_once dirname(__DIR__) . '/config/config.php';
header('Content-Type: application/json; charset=utf-8');
requireClient();
$tid = (int)currentTenantId();
if (!planHasFeature($tid, 'inventory')) { jsonError('Inventory is not included in your plan. Please upgrade.', 403); }
$action = $_GET['action'] ?? '';
$units = ['kg', 'g', 'l', 'ml', 'pcs', 'pkt', 'dozen', 'box', 'bottle'];

function invMat(int $tid, int $id): array {
    $m = db_one('SELECT * FROM ' . tbl('inv_materials') . ' WHERE id = :i AND tenant_id = :t', [':i' => $id, ':t' => $tid]);
    if (!$m) { jsonError('Material not found.', 404); }
    return $m;
}
function invQty($v): float { return round(max(0, (float)$v), 3); }

try {
    // ------------------------------------------------------------------ GET
    if ($action === 'materials') {
        $rows = db_all('SELECT m.*, (SELECT COUNT(*) FROM ' . tbl('inv_recipes') . ' r WHERE r.material_id = m.id) AS used_in
                        FROM ' . tbl('inv_materials') . ' m WHERE m.tenant_id = :t AND m.status = 1 ORDER BY m.name', [':t' => $tid]);
        $value = 0; $low = 0;
        foreach ($rows as $r) { $value += max(0, (float)$r['stock']) * (float)$r['cost_per_unit']; if ((float)$r['min_stock'] > 0 && (float)$r['stock'] <= (float)$r['min_stock']) $low++; }
        jsonSuccess('', ['materials' => $rows, 'stock_value' => round($value, 2), 'low_count' => $low, 'units' => $units,
                         'auto_soldout' => tset($tid, 'inv_auto_soldout', '1') === '1']);
    }
    if ($action === 'items') {
        jsonSuccess('', ['items' => db_all('SELECT i.id, i.name, i.price, c.name AS category, (SELECT COUNT(*) FROM ' . tbl('inv_recipes') . ' r WHERE r.item_id = i.id) AS recipe_lines
                                            FROM ' . tbl('items') . ' i LEFT JOIN ' . tbl('categories') . ' c ON c.id = i.category_id
                                            WHERE i.tenant_id = :t AND i.status = 1 ORDER BY c.sort_order, i.sort_order, i.id', [':t' => $tid])]);
    }
    if ($action === 'recipe') {
        $iid = (int)($_GET['item_id'] ?? 0);
        $it = db_one('SELECT id, name, price FROM ' . tbl('items') . ' WHERE id = :i AND tenant_id = :t', [':i' => $iid, ':t' => $tid]);
        if (!$it) { jsonError('Dish not found.', 404); }
        jsonSuccess('', ['item' => $it, 'lines' => db_all('SELECT r.material_id, r.qty, m.name, m.unit, m.cost_per_unit FROM ' . tbl('inv_recipes') . ' r
                         JOIN ' . tbl('inv_materials') . ' m ON m.id = r.material_id WHERE r.item_id = :i AND r.tenant_id = :t ORDER BY m.name', [':i' => $iid, ':t' => $tid])]);
    }
    if ($action === 'costing') {
        $costs = invItemCosts($tid);
        $rows = [];
        foreach (db_all('SELECT id, name, price, discount_price FROM ' . tbl('items') . ' WHERE tenant_id = :t AND status = 1 ORDER BY name', [':t' => $tid]) as $i) {
            if (!isset($costs[(int)$i['id']])) continue;
            $price = (float)(($i['discount_price'] ?? 0) > 0 ? $i['discount_price'] : $i['price']);
            $c = $costs[(int)$i['id']];
            $rows[] = ['item_id' => (int)$i['id'], 'name' => $i['name'], 'price' => $price, 'cost' => $c,
                       'profit' => round($price - $c, 2), 'food_cost_pct' => $price > 0 ? round($c / $price * 100, 1) : null];
        }
        usort($rows, fn($a, $b) => ($b['food_cost_pct'] ?? 0) <=> ($a['food_cost_pct'] ?? 0));
        jsonSuccess('', ['rows' => $rows, 'without_recipe' => (int)db_val('SELECT COUNT(*) FROM ' . tbl('items') . ' WHERE tenant_id = :t AND status = 1', [':t' => $tid]) - count($rows)]);
    }
    if ($action === 'suppliers') {
        jsonSuccess('', ['suppliers' => db_all('SELECT * FROM ' . tbl('inv_suppliers') . ' WHERE tenant_id = :t ORDER BY name', [':t' => $tid])]);
    }
    if ($action === 'purchases') {
        jsonSuccess('', ['purchases' => db_all('SELECT p.*, s.name AS supplier FROM ' . tbl('inv_purchases') . ' p LEFT JOIN ' . tbl('inv_suppliers') . ' s ON s.id = p.supplier_id
                                                WHERE p.tenant_id = :t ORDER BY p.id DESC LIMIT 200', [':t' => $tid])]);
    }
    if ($action === 'history') {
        $p = [':t' => $tid]; $w = '';
        if ((int)($_GET['material_id'] ?? 0) > 0) { $w = ' AND x.material_id = :m'; $p[':m'] = (int)$_GET['material_id']; }
        jsonSuccess('', ['rows' => db_all('SELECT x.*, m.name, m.unit FROM ' . tbl('inv_transactions') . ' x JOIN ' . tbl('inv_materials') . ' m ON m.id = x.material_id
                                           WHERE x.tenant_id = :t' . $w . ' ORDER BY x.id DESC LIMIT 300', $p)]);
    }

    // ------------------------------------------------------------------ POST
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { jsonError('POST required.', 405); }
    csrfCheck();

    if ($action === 'material_save') {
        $id = (int)($_POST['id'] ?? 0);
        $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 120);
        if ($name === '') { jsonError('Enter the material name.'); }
        $unit = in_array($_POST['unit'] ?? '', $units, true) ? $_POST['unit'] : 'kg';
        $data = ['name' => $name, 'unit' => $unit, 'min_stock' => invQty($_POST['min_stock'] ?? 0), 'cost_per_unit' => round(max(0, (float)($_POST['cost_per_unit'] ?? 0)), 2)];
        if ($id) { invMat($tid, $id); db_update('inv_materials', $data, ['id' => $id, 'tenant_id' => $tid]); }
        else {
            $id = (int)db_insert('inv_materials', $data + ['tenant_id' => $tid, 'stock' => 0]);
            $open = invQty($_POST['stock'] ?? 0);
            if ($open > 0) {
                db_update('inv_materials', ['stock' => $open], ['id' => $id]);
                db_insert('inv_transactions', ['tenant_id' => $tid, 'material_id' => $id, 'type' => 'adjust', 'qty' => $open, 'note' => 'Opening stock']);
            }
        }
        invAfterStockChange($tid, [$id]);
        jsonSuccess('Saved.', ['id' => $id]);
    }
    if ($action === 'material_delete') {
        $m = invMat($tid, (int)($_POST['id'] ?? 0));
        db_query('DELETE FROM ' . tbl('inv_recipes') . ' WHERE material_id = :m AND tenant_id = :t', [':m' => $m['id'], ':t' => $tid]);
        db_update('inv_materials', ['status' => 0], ['id' => $m['id']]);
        jsonSuccess('Removed.');
    }
    if ($action === 'recipe_save') {
        $iid = (int)($_POST['item_id'] ?? 0);
        if (!db_val('SELECT id FROM ' . tbl('items') . ' WHERE id = :i AND tenant_id = :t', [':i' => $iid, ':t' => $tid])) { jsonError('Dish not found.', 404); }
        $lines = json_decode((string)($_POST['lines'] ?? '[]'), true) ?: [];
        db_query('DELETE FROM ' . tbl('inv_recipes') . ' WHERE item_id = :i AND tenant_id = :t', [':i' => $iid, ':t' => $tid]);
        $mats = [];
        foreach ($lines as $l) {
            $mid = (int)($l['material_id'] ?? 0); $q = invQty($l['qty'] ?? 0);
            if ($mid <= 0 || $q <= 0 || isset($mats[$mid])) continue;
            invMat($tid, $mid);
            db_insert('inv_recipes', ['tenant_id' => $tid, 'item_id' => $iid, 'material_id' => $mid, 'qty' => $q]);
            $mats[$mid] = true;
        }
        if ($mats) { invAfterStockChange($tid, array_keys($mats)); }
        jsonSuccess('Recipe saved.', ['cost' => invItemCosts($tid)[$iid] ?? 0]);
    }
    if ($action === 'supplier_save') {
        $id = (int)($_POST['id'] ?? 0);
        $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 120);
        if ($name === '') { jsonError('Enter the supplier name.'); }
        $data = ['name' => $name, 'mobile' => preg_replace('/\D/', '', (string)($_POST['mobile'] ?? '')) ?: null,
                 'gst_no' => mb_substr(trim((string)($_POST['gst_no'] ?? '')), 0, 30) ?: null, 'address' => mb_substr(trim((string)($_POST['address'] ?? '')), 0, 255) ?: null];
        if ($id) {
            if (!db_val('SELECT id FROM ' . tbl('inv_suppliers') . ' WHERE id = :i AND tenant_id = :t', [':i' => $id, ':t' => $tid])) { jsonError('Supplier not found.', 404); }
            db_update('inv_suppliers', $data, ['id' => $id]);
        } else { $id = (int)db_insert('inv_suppliers', $data + ['tenant_id' => $tid]); }
        jsonSuccess('Saved.', ['id' => $id]);
    }
    if ($action === 'supplier_pay') {
        $id = (int)($_POST['id'] ?? 0); $amt = round((float)($_POST['amount'] ?? 0), 2);
        if ($amt <= 0) { jsonError('Enter the amount.'); }
        if (!db_val('SELECT id FROM ' . tbl('inv_suppliers') . ' WHERE id = :i AND tenant_id = :t', [':i' => $id, ':t' => $tid])) { jsonError('Supplier not found.', 404); }
        db_query('UPDATE ' . tbl('inv_suppliers') . ' SET balance = balance - :a WHERE id = :i', [':a' => $amt, ':i' => $id]);
        logActivity('client', $tid, 'Paid supplier #' . $id . ' ' . money($amt));
        jsonSuccess('Payment recorded.');
    }
    if ($action === 'purchase') {
        $lines = json_decode((string)($_POST['lines'] ?? '[]'), true) ?: [];
        $sid = (int)($_POST['supplier_id'] ?? 0) ?: null;
        if ($sid && !db_val('SELECT id FROM ' . tbl('inv_suppliers') . ' WHERE id = :i AND tenant_id = :t', [':i' => $sid, ':t' => $tid])) { jsonError('Supplier not found.'); }
        $valid = [];
        foreach ($lines as $l) {
            $mid = (int)($l['material_id'] ?? 0); $q = invQty($l['qty'] ?? 0); $rate = round(max(0, (float)($l['rate'] ?? 0)), 2);
            if ($mid <= 0 || $q <= 0) continue;
            invMat($tid, $mid);
            $valid[] = ['material_id' => $mid, 'qty' => $q, 'rate' => $rate];
        }
        if (!$valid) { jsonError('Add at least one material with quantity.'); }
        $total = round(array_sum(array_map(fn($l) => $l['qty'] * $l['rate'], $valid)), 2);
        $paid = min($total, round(max(0, (float)($_POST['paid'] ?? 0)), 2));
        $img = null;
        if (!empty($_FILES['image']['name'])) { $img = uploadImage($_FILES['image'], 'bills'); }
        $bd = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_POST['bill_date'] ?? '')) ? $_POST['bill_date'] : date('Y-m-d');
        $pid = (int)db_insert('inv_purchases', ['tenant_id' => $tid, 'supplier_id' => $sid, 'bill_no' => mb_substr(trim((string)($_POST['bill_no'] ?? '')), 0, 60) ?: null,
            'bill_date' => $bd, 'total' => $total, 'paid' => $paid, 'image' => $img, 'note' => mb_substr(trim((string)($_POST['note'] ?? '')), 0, 255) ?: null]);
        $mids = [];
        foreach ($valid as $l) {
            db_query('UPDATE ' . tbl('inv_materials') . ' SET stock = stock + :q' . ($l['rate'] > 0 ? ', cost_per_unit = :r' : '') . ' WHERE id = :m AND tenant_id = :t',
                $l['rate'] > 0 ? [':q' => $l['qty'], ':r' => $l['rate'], ':m' => $l['material_id'], ':t' => $tid] : [':q' => $l['qty'], ':m' => $l['material_id'], ':t' => $tid]);
            db_insert('inv_transactions', ['tenant_id' => $tid, 'material_id' => $l['material_id'], 'type' => 'purchase', 'qty' => $l['qty'],
                'cost' => round($l['qty'] * $l['rate'], 2), 'ref_type' => 'purchase', 'ref_id' => $pid]);
            db_update('inv_materials', ['alerted_at' => null], ['id' => $l['material_id']]);
            $mids[] = $l['material_id'];
        }
        if ($sid && $total - $paid > 0) { db_query('UPDATE ' . tbl('inv_suppliers') . ' SET balance = balance + :a WHERE id = :i', [':a' => $total - $paid, ':i' => $sid]); }
        invAfterStockChange($tid, $mids);
        jsonSuccess('Purchase saved. Stock updated.', ['id' => $pid, 'total' => $total]);
    }
    if ($action === 'waste' || $action === 'adjust') {
        $m = invMat($tid, (int)($_POST['material_id'] ?? 0));
        $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 255) ?: null;
        if ($action === 'waste') {
            $q = invQty($_POST['qty'] ?? 0);
            if ($q <= 0) { jsonError('Enter the quantity wasted.'); }
            db_query('UPDATE ' . tbl('inv_materials') . ' SET stock = stock - :q WHERE id = :m', [':q' => $q, ':m' => $m['id']]);
            db_insert('inv_transactions', ['tenant_id' => $tid, 'material_id' => $m['id'], 'type' => 'waste', 'qty' => -$q,
                'cost' => round($q * (float)$m['cost_per_unit'], 2), 'note' => $note]);
        } else {
            $new = invQty($_POST['stock'] ?? 0);
            $diff = round($new - (float)$m['stock'], 3);
            db_update('inv_materials', ['stock' => $new], ['id' => $m['id']]);
            db_insert('inv_transactions', ['tenant_id' => $tid, 'material_id' => $m['id'], 'type' => 'adjust', 'qty' => $diff, 'note' => $note ?: 'Physical count']);
        }
        invAfterStockChange($tid, [(int)$m['id']]);
        jsonSuccess('Saved.');
    }
    if ($action === 'settings') {
        tsetSave($tid, 'inv_auto_soldout', !empty($_POST['auto_soldout']) ? '1' : '0');
        jsonSuccess('Saved.');
    }
    jsonError('Unknown action.', 404);
} catch (Throwable $e) {
    error_log('api/inventory.php: ' . $e->getMessage());
    jsonError('Something went wrong. Please try again.', 500);
}
