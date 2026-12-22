<?php
/**
 * Day close / cash tally API — restaurant owner, plan feature 'day_close'.
 *   GET  summary[&date=Y-m-d]   sales of the business day (from 4 AM) by payment mode, source, NC, khata
 *   GET  history                last 60 closings
 *   POST close                  save the tally {date, opening_cash, cash_in, cash_out, counted_cash, note}
 */
require_once dirname(__DIR__) . '/config/config.php';
header('Content-Type: application/json; charset=utf-8');
requireClient();
$tid = (int)currentTenantId();
if (!planHasFeature($tid, 'day_close')) { jsonError('Day close is not included in your plan. Please upgrade.', 403); }
$action = $_GET['action'] ?? '';

/** Sales summary of one business day (4 AM to 4 AM). */
function dayCloseSummary(int $tid, string $date): array {
    $from = $date . ' 04:00:00';
    $to   = date('Y-m-d 04:00:00', strtotime($date . ' +1 day'));
    $p = [':t' => $tid, ':f' => $from, ':to' => $to];
    $orders = db_all('SELECT o.id, o.total, o.discount, o.payment_mode, o.payment_status, o.status, COALESCE(m.source, \'qr\') source, COALESCE(m.nc, 0) nc
                      FROM ' . tbl('orders') . ' o LEFT JOIN ' . tbl('order_meta') . ' m ON m.order_id = o.id
                      WHERE o.tenant_id = :t AND o.created_at >= :f AND o.created_at < :to', $p);
    $byMode = []; $bySource = []; $count = 0; $sales = 0.0; $disc = 0.0; $nc = 0; $ncValue = 0.0; $cancelled = 0; $unpaid = 0.0;
    $ids = [];
    foreach ($orders as $o) {
        if ($o['status'] === 'cancelled') { $cancelled++; continue; }
        $count++; $sales += (float)$o['total']; $disc += (float)$o['discount'];
        $bySource[$o['source']] = ($bySource[$o['source']] ?? 0) + (float)$o['total'];
        if ((int)$o['nc'] === 1) { $nc++; $ncValue += (float)$o['discount']; continue; }
        if ($o['payment_status'] !== 'paid' && $o['payment_mode'] !== 'split') { $unpaid += (float)$o['total']; }
        $ids[] = (int)$o['id'];
    }
    // Payments: split rows when present, else the order's single mode.
    $split = [];
    if ($ids) {
        foreach (db_all('SELECT order_id, mode, amount FROM ' . tbl('order_payments') . ' WHERE order_id IN (' . implode(',', $ids) . ')') as $r) {
            $split[(int)$r['order_id']][] = $r;
        }
    }
    foreach ($orders as $o) {
        if ($o['status'] === 'cancelled' || (int)$o['nc'] === 1) continue;
        $oid = (int)$o['id'];
        if (isset($split[$oid])) {
            foreach ($split[$oid] as $r) { $byMode[$r['mode']] = ($byMode[$r['mode']] ?? 0) + (float)$r['amount']; }
        } elseif ($o['payment_status'] === 'paid') {
            $byMode[$o['payment_mode']] = ($byMode[$o['payment_mode']] ?? 0) + (float)$o['total'];
        }
    }
    $khataIn = (float)db_val('SELECT COALESCE(SUM(amount),0) FROM ' . tbl('khata_entries') . " WHERE tenant_id = :t AND type = 'credit' AND mode = 'cash' AND created_at >= :f AND created_at < :to", $p);
    $aggPct = ['zomato' => (float)tset($tid, 'agg_zomato', '0'), 'swiggy' => (float)tset($tid, 'agg_swiggy', '0')];
    $agg = [];
    foreach ($aggPct as $k => $pct) {
        if (!empty($bySource[$k])) { $agg[$k] = ['sales' => round($bySource[$k], 2), 'commission_pct' => $pct, 'commission' => round($bySource[$k] * $pct / 100, 2)]; }
    }
    // v1.19: gift cards & membership packs sold today (money comes in at the counter).
    $prepaid = ['gift_cards' => 0.0, 'memberships' => 0.0, 'cash' => 0.0];
    try {
        foreach (db_all('SELECT amount, pay_mode FROM ' . tbl('gift_cards') . ' WHERE tenant_id = :t AND created_at >= :f AND created_at < :to', $p) as $g) {
            $prepaid['gift_cards'] += (float)$g['amount']; if ($g['pay_mode'] === 'cash') { $prepaid['cash'] += (float)$g['amount']; }
        }
        foreach (db_all('SELECT price, pay_mode FROM ' . tbl('mem_subs') . ' WHERE tenant_id = :t AND created_at >= :f AND created_at < :to', $p) as $g) {
            $prepaid['memberships'] += (float)$g['price']; if ($g['pay_mode'] === 'cash') { $prepaid['cash'] += (float)$g['price']; }
        }
    } catch (Throwable $e) { }
    $round = fn($a) => array_map(fn($v) => round($v, 2), $a);
    return [
        'prepaid' => $round($prepaid), 'prepaid_cash' => round($prepaid['cash'], 2),
        'date' => $date, 'from' => $from, 'to' => $to, 'orders' => $count, 'sales' => round($sales, 2), 'discount' => round($disc, 2),
        'by_mode' => $round($byMode), 'by_source' => $round($bySource), 'nc_orders' => $nc, 'nc_value' => round($ncValue, 2),
        'cancelled' => $cancelled, 'unpaid' => round($unpaid, 2), 'khata_cash_received' => round($khataIn, 2), 'aggregators' => $agg,
        'cash_sales' => round(($byMode['cash'] ?? 0), 2),
    ];
}

try {
    $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['date'] ?? $_POST['date'] ?? '')) ? ($_GET['date'] ?? $_POST['date']) : businessDate();

    if ($action === 'summary') {
        $s = dayCloseSummary($tid, $date);
        $closed = db_one('SELECT * FROM ' . tbl('day_closes') . ' WHERE tenant_id = :t AND business_date = :d', [':t' => $tid, ':d' => $date]);
        $prev = db_one('SELECT counted_cash FROM ' . tbl('day_closes') . ' WHERE tenant_id = :t AND business_date < :d ORDER BY business_date DESC LIMIT 1', [':t' => $tid, ':d' => $date]);
        jsonSuccess('', ['summary' => $s, 'closed' => $closed, 'suggest_opening' => $prev ? (float)$prev['counted_cash'] : 0]);
    }
    if ($action === 'history') {
        jsonSuccess('', ['rows' => db_all('SELECT * FROM ' . tbl('day_closes') . ' WHERE tenant_id = :t ORDER BY business_date DESC LIMIT 60', [':t' => $tid])]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { jsonError('POST required.', 405); }
    csrfCheck();
    if ($action === 'close') {
        $s = dayCloseSummary($tid, $date);
        $n = fn($k) => round((float)($_POST[$k] ?? 0), 2);
        $opening = $n('opening_cash'); $cin = $n('cash_in'); $cout = $n('cash_out'); $counted = $n('counted_cash');
        $expected = round($opening + $s['cash_sales'] + $s['khata_cash_received'] + $s['prepaid_cash'] + $cin - $cout, 2);
        $row = ['tenant_id' => $tid, 'business_date' => $date, 'opening_cash' => $opening, 'cash_sales' => $s['cash_sales'] + $s['khata_cash_received'] + $s['prepaid_cash'],
                'cash_in' => $cin, 'cash_out' => $cout, 'expected_cash' => $expected, 'counted_cash' => $counted,
                'difference' => round($counted - $expected, 2), 'summary_json' => json_encode($s, JSON_UNESCAPED_UNICODE),
                'note' => mb_substr(trim((string)($_POST['note'] ?? '')), 0, 255) ?: null, 'closed_by' => (string)(currentTenant()['owner_name'] ?? '')];
        $id = db_val('SELECT id FROM ' . tbl('day_closes') . ' WHERE tenant_id = :t AND business_date = :d', [':t' => $tid, ':d' => $date]);
        if ($id) { db_update('day_closes', $row, ['id' => $id]); } else { db_insert('day_closes', $row); }
        // Owner summary on WhatsApp (when the plan has WhatsApp).
        if (!empty($_POST['send_whatsapp']) && planHasFeature($tid, 'whatsapp')) {
            $t = currentTenant(); $to = $t['whatsapp_no'] ?: $t['mobile'];
            if ($to) {
                $modes = implode("\n", array_map(fn($k, $v) => '• ' . strtoupper($k) . ': ' . money($v), array_keys($s['by_mode']), $s['by_mode']));
                sendWhatsApp($to, "📒 *Day closed — " . date('d M Y', strtotime($date)) . "*\n\nOrders: {$s['orders']}\nSales: *" . money($s['sales']) . "*\n" . $modes
                    . "\n\nCash expected: " . money($expected) . "\nCash counted: " . money($counted) . "\nDifference: *" . money($counted - $expected) . '*', null, $tid, 'manual');
            }
        }
        jsonSuccess('Day closed.', ['expected' => $expected, 'difference' => round($counted - $expected, 2)]);
    }
    jsonError('Unknown action.', 404);
} catch (Throwable $e) {
    error_log('api/dayclose.php: ' . $e->getMessage());
    jsonError('Something went wrong. Please try again.', 500);
}
