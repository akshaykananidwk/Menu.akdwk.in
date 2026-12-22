<?php
/**
 * Accounts & Reports API (v1.20) — restaurant owner.
 * P&L, GST (GSTR-1 ready), expenses, Tally export, menu engineering, table turnover,
 * reconciliation, year-on-year / festival compare, daily WhatsApp picture, owner widget.
 */
require_once dirname(__DIR__) . '/config/config.php';
requireClient();
$tid = (int)currentTenantId();
$action = $_GET['action'] ?? '';
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($isPost) { csrfCheck(); }
$download = in_array($_GET['format'] ?? '', ['csv', 'xml', 'png'], true);
if (!$download) { header('Content-Type: application/json; charset=utf-8'); }

function aNeed(int $tid, string $f): void {
    if (!planHasFeature($tid, $f)) { header('Content-Type: application/json; charset=utf-8'); jsonError(planFeatureRegistry()[$f]['label'] . ' is not included in your plan. Please upgrade.', 403); }
}
function aDate(?string $d, string $def): string { return preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$d) && strtotime($d) ? $d : $def; }
function aRange(int $maxDays = 400): array {
    $to = aDate($_GET['to'] ?? $_POST['to'] ?? null, date('Y-m-d'));
    $from = aDate($_GET['from'] ?? $_POST['from'] ?? null, date('Y-m-01', strtotime($to)));
    if ($from > $to) { [$from, $to] = [$to, $from]; }
    if ((strtotime($to) - strtotime($from)) / 86400 > $maxDays) { $from = date('Y-m-d', strtotime($to . " -$maxDays days")); }
    return [$from, $to];
}
function expenseCats(int $tid): array {
    $def = ['Rent', 'Electricity', 'Gas / LPG', 'Water', 'Groceries (not in stock)', 'Repairs', 'Marketing', 'Internet & Phone', 'Packaging', 'Transport', 'Cleaning', 'Licence & Fees', 'Other'];
    $extra = db_all('SELECT DISTINCT category FROM ' . tbl('expenses') . ' WHERE tenant_id = :t', [':t' => $tid]);
    return array_values(array_unique(array_merge($def, array_column($extra, 'category'))));
}

try {
    switch ($action) {

    // ---------------------------------------------------------------- P&L
    case 'pnl': {
        aNeed($tid, 'pnl');
        [$f, $t] = aRange();
        $cur = finPnl($tid, $f, $t);
        $days = (int)((strtotime($t) - strtotime($f)) / 86400);
        $pf = date('Y-m-d', strtotime($f . ' -' . ($days + 1) . ' days')); $pt = date('Y-m-d', strtotime($f . ' -1 day'));
        $prev = finPnl($tid, $pf, $pt);
        $monthly = [];
        for ($i = 5; $i >= 0; $i--) {
            $ms = date('Y-m-01', strtotime("first day of -$i month")); $me = $i === 0 ? date('Y-m-d') : date('Y-m-t', strtotime($ms));
            $p = finPnl($tid, $ms, $me); $monthly[] = ['month' => date('M Y', strtotime($ms)), 'net_sales' => $p['net_sales'], 'profit' => $p['profit']];
        }
        if (($_GET['format'] ?? '') === 'csv') {
            $rows = [['Gross sales (with tax)', $cur['gross_sales']], ['GST collected', -$cur['tax']], ['Net sales', $cur['net_sales']], ['Food / material cost (' . $cur['food_basis'] . ')', -$cur['food_cost']],
                     ['Wastage', -$cur['wastage']], ['Salaries (' . $cur['salary_basis'] . ')', -$cur['salary']], ['Aggregator commission', -$cur['commission']]];
            foreach ($cur['expenses'] as $k => $v) { $rows[] = ['Expense: ' . $k, -$v]; }
            $rows[] = ['NET PROFIT', $cur['profit']];
            csvDownload('profit-loss-' . $f . '-to-' . $t . '.csv', ['Head', 'Amount'], $rows);
        }
        jsonSuccess('', ['cur' => $cur, 'prev' => $prev, 'monthly' => $monthly]);
    }

    // ---------------------------------------------------------------- GST
    case 'gst': {
        aNeed($tid, 'gst_report');
        [$f, $t] = aRange(366);
        $g = finGst($tid, $f, $t);
        $fmt = $_GET['format'] ?? ''; $part = $_GET['part'] ?? 'invoices';
        if ($fmt === 'csv') {
            if ($part === 'b2cs') {
                csvDownload('GSTR1-B2CS-' . $f . '-to-' . $t . '.csv', ['Type', 'Place Of Supply', 'Rate', 'Applicable % of Tax Rate', 'Taxable Value', 'Cess Amount', 'E-Commerce GSTIN'],
                    [['OE', $g['pos'], $g['rate'], '', $g['total']['taxable'], 0, '']]);
            }
            if ($part === 'hsn') {
                csvDownload('GSTR1-HSN-' . $f . '-to-' . $t . '.csv', ['HSN', 'Description', 'UQC', 'Total Quantity', 'Total Value', 'Rate', 'Taxable Value', 'Integrated Tax Amount', 'Central Tax Amount', 'State/UT Tax Amount', 'Cess Amount'],
                    [['996331', 'Restaurant services', 'NA', $g['total']['count'], $g['total']['total'], $g['rate'], $g['total']['taxable'], 0, $g['total']['cgst'], $g['total']['sgst'], 0]]);
            }
            if ($part === 'docs') {
                csvDownload('GSTR1-DOCS-' . $f . '-to-' . $t . '.csv', ['Nature of Document', 'Sr. No. From', 'Sr. No. To', 'Total Number', 'Cancelled'],
                    [['Invoices for outward supply', $g['doc']['from'], $g['doc']['to'], $g['doc']['issued'], $g['doc']['cancelled']]]);
            }
            if ($part === 'daily') {
                csvDownload('GST-daywise-' . $f . '-to-' . $t . '.csv', ['Date', 'Bills', 'Taxable value', 'CGST', 'SGST', 'Total'], array_map(fn($d) => [$d['date'], $d['count'], $d['taxable'], $d['cgst'], $d['sgst'], $d['total']], $g['days']));
            }
            csvDownload('GST-invoices-' . $f . '-to-' . $t . '.csv', ['Date', 'Invoice no', 'Customer', 'Taxable value', 'GST rate %', 'CGST', 'SGST', 'Invoice total'],
                array_map(fn($r) => [$r['date'], $r['invoice'], $r['customer'], $r['taxable'], $r['rate'], $r['cgst'], $r['sgst'], $r['total']], $g['rows']));
        }
        $g['rows'] = array_slice($g['rows'], -300);
        jsonSuccess('', $g);
    }
    case 'gst_settings': {
        if (!$isPost) jsonError('POST only.', 405);
        aNeed($tid, 'gst_report');
        $pos = mb_substr(trim((string)($_POST['pos'] ?? '')), 0, 40);
        if ($pos !== '') tsetSave($tid, 'gst_state', $pos);
        jsonSuccess('Saved.');
    }

    // ---------------------------------------------------------------- EXPENSES
    case 'expenses': {
        aNeed($tid, 'expenses');
        [$f, $t] = aRange();
        $p = [':t' => $tid, ':a' => $f, ':b' => $t];
        $rows = db_all('SELECT * FROM ' . tbl('expenses') . ' WHERE tenant_id = :t AND on_date BETWEEN :a AND :b ORDER BY on_date DESC, id DESC LIMIT 1000', $p);
        foreach ($rows as &$r) { $r['photo'] = $r['photo'] ? mediaUrl($r['photo']) : null; } unset($r);
        $by = db_all('SELECT category, SUM(amount) amt, COUNT(*) n FROM ' . tbl('expenses') . ' WHERE tenant_id = :t AND on_date BETWEEN :a AND :b GROUP BY category ORDER BY amt DESC', $p);
        if (($_GET['format'] ?? '') === 'csv') {
            csvDownload('expenses-' . $f . '-to-' . $t . '.csv', ['Date', 'Category', 'Paid to', 'Mode', 'Amount', 'Note'], array_map(fn($r) => [$r['on_date'], $r['category'], $r['paid_to'], $r['mode'], $r['amount'], $r['note']], $rows));
        }
        jsonSuccess('', ['rows' => $rows, 'by' => $by, 'total' => round(array_sum(array_column($by, 'amt')), 2), 'cats' => expenseCats($tid)]);
    }
    case 'expense_save': {
        if (!$isPost) jsonError('POST only.', 405);
        aNeed($tid, 'expenses');
        $amt = round((float)($_POST['amount'] ?? 0), 2);
        if ($amt <= 0 || $amt > 100000000) jsonError('Enter a valid amount.');
        $cat = mb_substr(trim((string)($_POST['category'] ?? '')), 0, 60) ?: 'Other';
        $data = ['on_date' => aDate($_POST['date'] ?? null, date('Y-m-d')), 'category' => $cat, 'amount' => $amt,
            'mode' => in_array($_POST['mode'] ?? '', ['cash', 'upi', 'card', 'bank'], true) ? $_POST['mode'] : 'cash',
            'paid_to' => mb_substr(trim((string)($_POST['paid_to'] ?? '')), 0, 120) ?: null, 'note' => mb_substr(trim((string)($_POST['note'] ?? '')), 0, 255) ?: null];
        if (!empty($_FILES['photo']['tmp_name'])) {
            $ph = uploadImage($_FILES['photo'], 'expenses', 5 * 1024 * 1024);
            if (!$ph) jsonError('Bill photo must be JPG/PNG/WebP/PDF under 5 MB.');
            $data['photo'] = $ph;
        }
        $id = (int)($_POST['id'] ?? 0);
        if ($id) {
            if (!db_val('SELECT id FROM ' . tbl('expenses') . ' WHERE id = :i AND tenant_id = :t', [':i' => $id, ':t' => $tid])) jsonError('Expense not found.', 404);
            db_update('expenses', $data, ['id' => $id]);
        } else { db_insert('expenses', $data + ['tenant_id' => $tid]); }
        jsonSuccess('Expense saved.');
    }
    case 'expense_delete': {
        if (!$isPost) jsonError('POST only.', 405);
        aNeed($tid, 'expenses');
        db_query('DELETE FROM ' . tbl('expenses') . ' WHERE id = :i AND tenant_id = :t', [':i' => (int)($_POST['id'] ?? 0), ':t' => $tid]);
        jsonSuccess('Deleted.');
    }

    // ---------------------------------------------------------------- TALLY
    case 'tally_settings': {
        aNeed($tid, 'tally_export');
        if ($isPost) {
            foreach (array_keys(tallyLedgers($tid)) as $k) { if (isset($_POST[$k])) tsetSave($tid, 'tally_' . $k, mb_substr(trim((string)$_POST[$k]), 0, 80)); }
            tsetSave($tid, 'tally_company', mb_substr(trim((string)($_POST['company'] ?? '')), 0, 120));
            jsonSuccess('Tally ledger names saved.');
        }
        jsonSuccess('', ['ledgers' => tallyLedgers($tid), 'company' => (string)tset($tid, 'tally_company', '')]);
    }
    case 'tally': {
        aNeed($tid, 'tally_export');
        [$f, $t] = aRange(366);
        $xml = tallyXml($tid, $f, $t, !empty($_GET['expenses']));
        header('Content-Type: application/xml; charset=utf-8');
        header('Content-Disposition: attachment; filename="tally-' . $f . '-to-' . $t . '.xml"');
        echo $xml; exit;
    }

    // ---------------------------------------------------------------- MENU ENGINEERING
    case 'menu_eng': {
        aNeed($tid, 'menu_engineering');
        [$f, $t] = aRange();
        if ($isPost && isset($_POST['cost_pct'])) { tsetSave($tid, 'me_cost_pct', (string)max(5, min(90, (float)$_POST['cost_pct']))); }
        $me = menuEngineering($tid, $f, $t);
        if (($_GET['format'] ?? '') === 'csv') {
            csvDownload('menu-engineering-' . $f . '-to-' . $t . '.csv', ['Dish', 'Class', 'Sold', 'Mix %', 'Avg price', 'Unit cost', 'Cost basis', 'Margin', 'Profit'],
                array_map(fn($r) => [$r['name'], $r['class'], $r['qty'], $r['mix_pct'], $r['avg_price'], $r['unit_cost'], $r['cost_basis'], $r['margin'], $r['profit']], $me['rows']));
        }
        jsonSuccess('', $me);
    }

    // ---------------------------------------------------------------- TABLE TURNOVER
    case 'turnover': {
        aNeed($tid, 'table_turnover');
        [$f, $t] = aRange(180);
        jsonSuccess('', tableTurnover($tid, $f, $t));
    }

    // ---------------------------------------------------------------- RECONCILIATION
    case 'recon': {
        aNeed($tid, 'reconciliation');
        [$f, $t] = aRange(92);
        $rows = reconData($tid, $f, $t);
        if (($_GET['format'] ?? '') === 'csv') {
            csvDownload('reconciliation-' . $f . '-to-' . $t . '.csv', ['Date', 'Mode', 'As per system', 'As per bank/app', 'Charges', 'Difference', 'Note'],
                array_map(fn($r) => [$r['date'], $r['mode'], $r['system'], $r['bank'], $r['charges'], $r['diff'], $r['note']], $rows));
        }
        $sum = ['system' => 0.0, 'bank' => 0.0, 'pending' => 0, 'mismatch' => 0];
        foreach ($rows as $r) { $sum['system'] += $r['system']; if ($r['bank'] === null) { if ($r['mode'] !== 'cash') $sum['pending']++; } else { $sum['bank'] += $r['bank']; if (abs($r['diff']) >= 1) $sum['mismatch']++; } }
        jsonSuccess('', ['rows' => $rows, 'sum' => array_map(fn($v) => is_float($v) ? round($v, 2) : $v, $sum)]);
    }
    case 'recon_save': {
        if (!$isPost) jsonError('POST only.', 405);
        aNeed($tid, 'reconciliation');
        $d = aDate($_POST['date'] ?? null, '');
        $mode = (string)($_POST['mode'] ?? '');
        if (!$d || !in_array($mode, ['cash', 'upi', 'card', 'online', 'bank'], true)) jsonError('Invalid date / mode.');
        if (($_POST['bank_amount'] ?? '') === '') { db_query('DELETE FROM ' . tbl('bank_recon') . ' WHERE tenant_id = :t AND on_date = :d AND mode = :m', [':t' => $tid, ':d' => $d, ':m' => $mode]); jsonSuccess('Cleared.'); }
        db_query('INSERT INTO ' . tbl('bank_recon') . ' (tenant_id, on_date, mode, bank_amount, charges, note) VALUES (:t, :d, :m, :a, :c, :n)
                  ON DUPLICATE KEY UPDATE bank_amount = VALUES(bank_amount), charges = VALUES(charges), note = VALUES(note)',
            [':t' => $tid, ':d' => $d, ':m' => $mode, ':a' => round((float)$_POST['bank_amount'], 2), ':c' => max(0, round((float)($_POST['charges'] ?? 0), 2)), ':n' => mb_substr(trim((string)($_POST['note'] ?? '')), 0, 255) ?: null]);
        jsonSuccess('Saved.');
    }

    // ---------------------------------------------------------------- COMPARE
    case 'compare': {
        aNeed($tid, 'compare');
        $af = aDate($_GET['a_from'] ?? null, date('Y-m-01')); $at = aDate($_GET['a_to'] ?? null, date('Y-m-d'));
        $bf = aDate($_GET['b_from'] ?? null, date('Y-m-d', strtotime($af . ' -1 year'))); $bt = aDate($_GET['b_to'] ?? null, date('Y-m-d', strtotime($at . ' -1 year')));
        if ($af > $at) { [$af, $at] = [$at, $af]; }
        if ($bf > $bt) { [$bf, $bt] = [$bt, $bf]; }
        if ((strtotime($at) - strtotime($af)) / 86400 > 400 || (strtotime($bt) - strtotime($bf)) / 86400 > 400) jsonError('Each period can be at most 400 days.');
        jsonSuccess('', ['a' => periodStats($tid, $af, $at), 'b' => periodStats($tid, $bf, $bt), 'festivals' => festivalPresets()]);
    }

    // ---------------------------------------------------------------- DAILY PICTURE ON WHATSAPP
    case 'daily_chart': {
        aNeed($tid, 'daily_chart');
        if (($_GET['format'] ?? '') === 'png') {
            $d = aDate($_GET['date'] ?? null, date('Y-m-d'));
            $path = salesChartPng($tid, $d);
            if (!$path) { http_response_code(500); exit; }
            header('Content-Type: image/png'); header('Cache-Control: no-store');
            readfile(ROOT_PATH . '/' . $path); @unlink(ROOT_PATH . '/' . $path); exit;
        }
        if ($isPost) {
            tsetSave($tid, 'dr_on', !empty($_POST['on']) ? '1' : '0');
            tsetSave($tid, 'dr_hour', (string)max(0, min(23, (int)($_POST['hour'] ?? 23))));
            $mob = preg_replace('/\D/', '', (string)($_POST['mobile'] ?? ''));
            tsetSave($tid, 'dr_mobile', $mob);
            if (!empty($_POST['test'])) {
                $id = dailyChartSend($tid, date('Y-m-d'));
                if ($id <= 0) jsonError('Saved, but WhatsApp is not set up / turned off, so the test was not sent.');
                jsonSuccess('Saved. Test report sent on WhatsApp.');
            }
            jsonSuccess('Saved.');
        }
        $t = currentTenant();
        jsonSuccess('', ['on' => tset($tid, 'dr_on', '0') === '1', 'hour' => (int)tset($tid, 'dr_hour', '23'), 'mobile' => (string)tset($tid, 'dr_mobile', ''),
            'default_mobile' => (string)($t['mobile'] ?: $t['whatsapp_no']), 'last' => (string)tset($tid, 'dr_last', '')]);
    }

    // ---------------------------------------------------------------- OWNER WIDGET
    case 'widget': {
        aNeed($tid, 'owner_widget');
        $key = widgetKey($tid, $isPost && !empty($_POST['reset']));
        jsonSuccess($isPost ? 'New link made. The old link stops working.' : '', ['key' => $key, 'json_url' => BASE_URL . '/api/widget.php?k=' . $key, 'page_url' => BASE_URL . '/api/widget.php?k=' . $key . '&view=card', 'data' => widgetData($tid)]);
    }

    default: jsonError('Unknown action.', 404);
    }
} catch (Throwable $e) {
    error_log('api/accounts.php: ' . $e->getMessage());
    if ($download) { header('Content-Type: application/json; charset=utf-8'); }
    jsonError('Server error. Please try again.', 500);
}
