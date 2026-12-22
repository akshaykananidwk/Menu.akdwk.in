<?php
/**
 * Kitchen tools API — restaurant owner, plan feature 'kitchen_tools'.
 *   GET  stations                 stations + category mapping
 *   POST station_save {id?, name} / station_delete {id}
 *   POST map {category_id, station_id}          (0 = no station → all screens)
 *   GET  prep_report[&days=7]     avg minutes new→ready, per dish and slowest orders
 *   GET  prep_list[&date=Y-m-d]   expected dishes & raw materials for a day (same weekday, last 4 weeks)
 * Staff (kitchen) may read `stations` so the KOT screen can offer the filter.
 */
require_once dirname(__DIR__) . '/config/config.php';
header('Content-Type: application/json; charset=utf-8');
$action = $_GET['action'] ?? '';

try {
    if ($action === 'stations' && isStaff() && !isClient()) {
        $tid = (int)$_SESSION['staff_tenant_id'];
        jsonSuccess('', ['stations' => db_all('SELECT id, name FROM ' . tbl('kitchen_stations') . ' WHERE tenant_id = :t ORDER BY name', [':t' => $tid])]);
    }

    requireClient();
    $tid = (int)currentTenantId();
    if (!planHasFeature($tid, 'kitchen_tools')) { jsonError('Kitchen tools are not included in your plan. Please upgrade.', 403); }

    if ($action === 'stations') {
        jsonSuccess('', [
            'stations' => db_all('SELECT s.id, s.name, (SELECT COUNT(*) FROM ' . tbl('category_stations') . ' cs WHERE cs.station_id = s.id) AS cats
                                  FROM ' . tbl('kitchen_stations') . ' s WHERE s.tenant_id = :t ORDER BY s.name', [':t' => $tid]),
            'categories' => db_all('SELECT c.id, c.name, COALESCE(cs.station_id, 0) AS station_id FROM ' . tbl('categories') . ' c
                                    LEFT JOIN ' . tbl('category_stations') . ' cs ON cs.category_id = c.id WHERE c.tenant_id = :t ORDER BY c.sort_order, c.id', [':t' => $tid]),
        ]);
    }

    if ($action === 'prep_report') {
        $days = max(1, min(90, (int)($_GET['days'] ?? 7)));
        $since = date('Y-m-d H:i:s', strtotime("-$days days"));
        // First 'new' and first 'ready' per order.
        $rows = db_all('SELECT o.id, o.order_no, o.created_at, t.table_no,
                               MIN(CASE WHEN l.status = \'new\' THEN l.created_at END) AS t_new,
                               MIN(CASE WHEN l.status = \'ready\' THEN l.created_at END) AS t_ready
                        FROM ' . tbl('orders') . ' o JOIN ' . tbl('order_status_log') . ' l ON l.order_id = o.id
                        LEFT JOIN ' . tbl('tables') . ' t ON t.id = o.table_id
                        WHERE o.tenant_id = :t AND o.created_at >= :s GROUP BY o.id HAVING t_ready IS NOT NULL', [':t' => $tid, ':s' => $since]);
        $orderMins = []; $slow = [];
        foreach ($rows as $r) {
            $m = max(0, (strtotime($r['t_ready']) - strtotime($r['t_new'] ?: $r['created_at'])) / 60);
            $orderMins[(int)$r['id']] = $m;
            $slow[] = ['order_no' => $r['order_no'], 'table_no' => $r['table_no'], 'minutes' => round($m, 1), 'at' => $r['created_at']];
        }
        usort($slow, fn($a, $b) => $b['minutes'] <=> $a['minutes']);
        $perItem = [];
        if ($orderMins) {
            $set = db_all('SELECT oi.order_id, oi.item_id, oi.item_name, i.prep_time FROM ' . tbl('order_items') . ' oi LEFT JOIN ' . tbl('items') . ' i ON i.id = oi.item_id
                           WHERE oi.order_id IN (' . implode(',', array_keys($orderMins)) . ')');
            foreach ($set as $s) {
                $k = (int)$s['item_id'] ?: $s['item_name'];
                $perItem[$k] ??= ['name' => $s['item_name'], 'target' => $s['prep_time'] !== null ? (int)$s['prep_time'] : null, 'sum' => 0, 'n' => 0];
                $perItem[$k]['sum'] += $orderMins[(int)$s['order_id']]; $perItem[$k]['n']++;
            }
        }
        $items = array_values(array_map(fn($p) => ['name' => $p['name'], 'orders' => $p['n'], 'avg_minutes' => round($p['sum'] / max(1, $p['n']), 1), 'target' => $p['target']], $perItem));
        usort($items, fn($a, $b) => $b['avg_minutes'] <=> $a['avg_minutes']);
        $avg = $orderMins ? round(array_sum($orderMins) / count($orderMins), 1) : null;
        jsonSuccess('', ['days' => $days, 'orders' => count($orderMins), 'avg_minutes' => $avg, 'items' => $items, 'slowest' => array_slice($slow, 0, 15)]);
    }

    if ($action === 'prep_list') {
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['date'] ?? '')) ? $_GET['date'] : date('Y-m-d', strtotime('+1 day'));
        // Same weekday in the last 4 weeks (business day 4 AM → 4 AM).
        $sum = []; $weeksWithData = 0;
        for ($w = 1; $w <= 4; $w++) {
            $d = date('Y-m-d', strtotime("$date -$w week"));
            $rows = db_all('SELECT oi.item_id, oi.item_name, SUM(oi.qty) q FROM ' . tbl('order_items') . ' oi JOIN ' . tbl('orders') . ' o ON o.id = oi.order_id
                            WHERE o.tenant_id = :t AND o.status <> \'cancelled\' AND o.created_at >= :f AND o.created_at < :to GROUP BY oi.item_id, oi.item_name',
                [':t' => $tid, ':f' => "$d 04:00:00", ':to' => date('Y-m-d 04:00:00', strtotime("$d +1 day"))]);
            if ($rows) { $weeksWithData++; }
            foreach ($rows as $r) {
                $k = (int)$r['item_id'];
                $sum[$k] ??= ['item_id' => $k, 'name' => $r['item_name'], 'qty' => 0];
                $sum[$k]['qty'] += (int)$r['q'];
            }
        }
        // Fall back to the last 7 days' daily average when that weekday has no history yet.
        $basis = 'same weekday, last 4 weeks';
        if (!$weeksWithData) {
            $basis = 'daily average, last 7 days';
            $rows = db_all('SELECT oi.item_id, oi.item_name, SUM(oi.qty) q FROM ' . tbl('order_items') . ' oi JOIN ' . tbl('orders') . ' o ON o.id = oi.order_id
                            WHERE o.tenant_id = :t AND o.status <> \'cancelled\' AND o.created_at >= :f GROUP BY oi.item_id, oi.item_name',
                [':t' => $tid, ':f' => date('Y-m-d 04:00:00', strtotime('-7 days'))]);
            foreach ($rows as $r) { $sum[(int)$r['item_id']] = ['item_id' => (int)$r['item_id'], 'name' => $r['item_name'], 'qty' => (int)$r['q']]; }
            $div = 7;
        } else { $div = $weeksWithData; }
        $dishes = [];
        foreach ($sum as $s) { $q = (int)ceil($s['qty'] / $div); if ($q > 0) { $dishes[] = ['item_id' => $s['item_id'], 'name' => $s['name'], 'qty' => $q]; } }
        usort($dishes, fn($a, $b) => $b['qty'] <=> $a['qty']);
        // Raw materials needed (needs recipes from Inventory).
        $mat = [];
        if ($dishes && planHasFeature($tid, 'inventory')) {
            foreach ($dishes as $d) {
                foreach (db_all('SELECT r.material_id, r.qty, m.name, m.unit, m.stock FROM ' . tbl('inv_recipes') . ' r JOIN ' . tbl('inv_materials') . ' m ON m.id = r.material_id
                                 WHERE r.item_id = :i AND r.tenant_id = :t', [':i' => $d['item_id'], ':t' => $tid]) as $r) {
                    $k = (int)$r['material_id'];
                    $mat[$k] ??= ['name' => $r['name'], 'unit' => $r['unit'], 'stock' => (float)$r['stock'], 'need' => 0];
                    $mat[$k]['need'] += (float)$r['qty'] * $d['qty'];
                }
            }
        }
        $mat = array_values(array_map(fn($m) => $m + ['short' => round(max(0, $m['need'] - $m['stock']), 3), 'need' => round($m['need'], 3)], $mat));
        jsonSuccess('', ['date' => $date, 'basis' => $basis, 'dishes' => $dishes, 'materials' => $mat]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { jsonError('POST required.', 405); }
    csrfCheck();

    if ($action === 'station_save') {
        $id = (int)($_POST['id'] ?? 0);
        $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 60);
        if ($name === '') { jsonError('Enter the station name (e.g. Tandoor, Chinese, Bar).'); }
        if ($id) {
            if (!db_val('SELECT id FROM ' . tbl('kitchen_stations') . ' WHERE id = :i AND tenant_id = :t', [':i' => $id, ':t' => $tid])) { jsonError('Station not found.', 404); }
            db_update('kitchen_stations', ['name' => $name], ['id' => $id]);
        } else {
            if ((int)db_val('SELECT COUNT(*) FROM ' . tbl('kitchen_stations') . ' WHERE tenant_id = :t', [':t' => $tid]) >= 12) { jsonError('Up to 12 stations allowed.'); }
            $id = (int)db_insert('kitchen_stations', ['tenant_id' => $tid, 'name' => $name]);
        }
        jsonSuccess('Saved.', ['id' => $id]);
    }
    if ($action === 'station_delete') {
        $id = (int)($_POST['id'] ?? 0);
        db_query('DELETE FROM ' . tbl('category_stations') . ' WHERE station_id = :i AND tenant_id = :t', [':i' => $id, ':t' => $tid]);
        db_query('DELETE FROM ' . tbl('kitchen_stations') . ' WHERE id = :i AND tenant_id = :t', [':i' => $id, ':t' => $tid]);
        jsonSuccess('Removed.');
    }
    if ($action === 'map') {
        $cid = (int)($_POST['category_id'] ?? 0); $sid = (int)($_POST['station_id'] ?? 0);
        if (!db_val('SELECT id FROM ' . tbl('categories') . ' WHERE id = :i AND tenant_id = :t', [':i' => $cid, ':t' => $tid])) { jsonError('Category not found.', 404); }
        if ($sid && !db_val('SELECT id FROM ' . tbl('kitchen_stations') . ' WHERE id = :i AND tenant_id = :t', [':i' => $sid, ':t' => $tid])) { jsonError('Station not found.', 404); }
        db_query('DELETE FROM ' . tbl('category_stations') . ' WHERE category_id = :c', [':c' => $cid]);
        if ($sid) { db_insert('category_stations', ['category_id' => $cid, 'tenant_id' => $tid, 'station_id' => $sid]); }
        jsonSuccess('Saved.');
    }
    jsonError('Unknown action.', 404);
} catch (Throwable $e) {
    error_log('api/kitchen_tools.php: ' . $e->getMessage());
    jsonError('Something went wrong. Please try again.', 500);
}
