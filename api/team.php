<?php
/**
 * Team API (v1.20) — restaurant owner. Staff attendance, salary, performance, tips,
 * permissions & tables, cancel/void report, shifts, checklist and staff meals.
 * Every action checks its own plan feature.
 */
require_once dirname(__DIR__) . '/config/config.php';
header('Content-Type: application/json; charset=utf-8');
requireClient();
$tid = (int)currentTenantId();
$action = $_GET['action'] ?? '';
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($isPost) { csrfCheck(); }

function tNeed(int $tid, string $f): void {
    if (!planHasFeature($tid, $f)) { jsonError(planFeatureRegistry()[$f]['label'] . ' is not included in your plan. Please upgrade.', 403); }
}
function tStaff(int $tid, int $id): array {
    $s = db_one('SELECT id, name, mobile, role, status FROM ' . tbl('staff') . ' WHERE id = :i AND tenant_id = :t', [':i' => $id, ':t' => $tid]);
    if (!$s) { jsonError('Staff member not found.', 404); }
    return $s;
}
function tDate(?string $d, string $def): string { return preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$d) && strtotime($d) ? $d : $def; }
function tMonth(?string $m): string { return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string)$m) ? $m : date('Y-m'); }
function tTime(?string $t): ?string { return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string)$t) ? $t . ':00' : null; }
function tRange(): array {
    $to = tDate($_GET['to'] ?? $_POST['to'] ?? null, date('Y-m-d'));
    $from = tDate($_GET['from'] ?? $_POST['from'] ?? null, date('Y-m-01', strtotime($to)));
    if ($from > $to) { [$from, $to] = [$to, $from]; }
    if ((strtotime($to) - strtotime($from)) / 86400 > 400) { $from = date('Y-m-d', strtotime($to . ' -400 days')); }
    return [$from, $to];
}

try {
    $staffAll = db_all('SELECT id, name, mobile, role, status FROM ' . tbl('staff') . ' WHERE tenant_id = :t ORDER BY status DESC, name', [':t' => $tid]);

    switch ($action) {

    // ------------------------------------------------------------------ STAFF LIST + PROFILE
    case 'staff': {
        $tables = db_all('SELECT id, table_no FROM ' . tbl('tables') . ' WHERE tenant_id = :t ORDER BY table_no', [':t' => $tid]);
        $out = [];
        foreach ($staffAll as $s) { $p = staffProfile($tid, (int)$s['id']); $out[] = $s + ['salary_type' => $p['salary_type'], 'salary_amount' => (float)$p['salary_amount'],
            'weekly_off' => (string)$p['weekly_off'], 'perms' => $p['perms'], 'tables' => $p['tables'], 'joined_on' => $p['joined_on']]; }
        $cfg = attConfig($tid);
        jsonSuccess('', ['staff' => $out, 'tables' => $tables, 'perm_labels' => staffPermLabels(),
            'att' => ['lat' => $cfg['lat'], 'lng' => $cfg['lng'], 'radius' => $cfg['radius'], 'strict' => $cfg['strict'], 'selfie' => $cfg['selfie']],
            'features' => array_map(fn($f) => planHasFeature($tid, $f), ['staff_attendance' => 'staff_attendance', 'payroll' => 'payroll', 'staff_reports' => 'staff_reports', 'tips' => 'tips',
                'staff_perms' => 'staff_perms', 'shifts' => 'shifts', 'checklist' => 'checklist', 'staff_meals' => 'staff_meals'])]);
    }
    case 'profile_save': {
        if (!$isPost) jsonError('POST only.', 405);
        $s = tStaff($tid, (int)($_POST['staff_id'] ?? 0));
        $data = [];
        if (isset($_POST['salary_amount'])) {
            tNeed($tid, 'payroll');
            $data['salary_type'] = ($_POST['salary_type'] ?? '') === 'daily' ? 'daily' : 'monthly';
            $data['salary_amount'] = max(0, min(10000000, round((float)$_POST['salary_amount'], 2)));
            $offs = array_values(array_intersect(array_map('trim', explode(',', (string)($_POST['weekly_off'] ?? ''))), ['0', '1', '2', '3', '4', '5', '6']));
            $data['weekly_off'] = implode(',', $offs) ?: null;
            $data['joined_on'] = tDate($_POST['joined_on'] ?? null, '') ?: null;
        }
        if (isset($_POST['perms'])) {
            tNeed($tid, 'staff_perms');
            $in = json_decode((string)$_POST['perms'], true) ?: [];
            $perms = [];
            foreach (staffPermDefaults() as $k => $d) { $perms[$k] = !empty($in[$k]); }
            $data['perms_json'] = json_encode($perms);
            $valid = array_map('intval', array_column(db_all('SELECT id FROM ' . tbl('tables') . ' WHERE tenant_id = :t', [':t' => $tid]), 'id'));
            $tbls = array_values(array_intersect(array_map('intval', (array)json_decode((string)($_POST['tables'] ?? '[]'), true)), $valid));
            $data['tables_csv'] = implode(',', $tbls) ?: null;
        }
        if (!$data) jsonError('Nothing to save.');
        staffProfileSave($tid, (int)$s['id'], $data);
        jsonSuccess('Saved for ' . $s['name'] . '.');
    }

    // ------------------------------------------------------------------ ATTENDANCE
    case 'att_settings': {
        if (!$isPost) jsonError('POST only.', 405);
        tNeed($tid, 'staff_attendance');
        $lat = (float)($_POST['lat'] ?? 0); $lng = (float)($_POST['lng'] ?? 0);
        if (abs($lat) > 90 || abs($lng) > 180) jsonError('Invalid location.');
        tsetSave($tid, 'att_lat', (string)$lat); tsetSave($tid, 'att_lng', (string)$lng);
        tsetSave($tid, 'att_radius', (string)max(30, min(5000, (int)($_POST['radius'] ?? 200))));
        tsetSave($tid, 'att_strict', !empty($_POST['strict']) ? '1' : '0');
        tsetSave($tid, 'att_selfie', !empty($_POST['selfie']) ? '1' : '0');
        jsonSuccess('Attendance settings saved.');
    }
    case 'att_day': {
        tNeed($tid, 'staff_attendance');
        $d = tDate($_GET['date'] ?? null, date('Y-m-d'));
        $rows = [];
        $att = [];
        foreach (db_all('SELECT * FROM ' . tbl('staff_attendance') . ' WHERE tenant_id = :t AND work_date = :d', [':t' => $tid, ':d' => $d]) as $a) { $att[(int)$a['staff_id']] = $a; }
        $shifts = [];
        try { foreach (db_all('SELECT staff_id, start_time, end_time FROM ' . tbl('staff_shifts') . ' WHERE tenant_id = :t AND shift_date = :d', [':t' => $tid, ':d' => $d]) as $s) { $shifts[(int)$s['staff_id']] = $s; } } catch (Throwable $e) { }
        foreach ($staffAll as $s) {
            if ((int)$s['status'] !== 1 && empty($att[(int)$s['id']])) continue;
            $a = $att[(int)$s['id']] ?? null; $sh = $shifts[(int)$s['id']] ?? null;
            $late = null;
            if ($a && $a['in_at'] && $sh) { $mins = (int)round((strtotime($a['in_at']) - strtotime($d . ' ' . $sh['start_time'])) / 60); $late = $mins > 5 ? $mins : 0; }
            $rows[] = ['staff_id' => (int)$s['id'], 'name' => $s['name'], 'role' => $s['role'], 'att' => $a ? [
                'status' => $a['status'], 'in_at' => $a['in_at'], 'out_at' => $a['out_at'], 'in_photo' => $a['in_photo'] ? mediaUrl($a['in_photo']) : null,
                'out_photo' => $a['out_photo'] ? mediaUrl($a['out_photo']) : null, 'in_dist_m' => $a['in_dist_m'], 'out_dist_m' => $a['out_dist_m'],
                'in_map' => $a['in_lat'] !== null ? 'https://maps.google.com/?q=' . $a['in_lat'] . ',' . $a['in_lng'] : null, 'note' => $a['note'], 'marked_by' => $a['marked_by']] : null,
                'shift' => $sh, 'late_min' => $late];
        }
        jsonSuccess('', ['date' => $d, 'rows' => $rows]);
    }
    case 'att_mark': {
        if (!$isPost) jsonError('POST only.', 405);
        tNeed($tid, 'staff_attendance');
        $s = tStaff($tid, (int)($_POST['staff_id'] ?? 0));
        $d = tDate($_POST['date'] ?? null, date('Y-m-d'));
        if ($d > date('Y-m-d')) jsonError('Cannot mark a future date.');
        $st = (string)($_POST['status'] ?? '');
        $ex = db_one('SELECT * FROM ' . tbl('staff_attendance') . ' WHERE staff_id = :s AND work_date = :d', [':s' => $s['id'], ':d' => $d]);
        if ($st === 'clear') { if ($ex) db_query('DELETE FROM ' . tbl('staff_attendance') . ' WHERE id = :i', [':i' => $ex['id']]); jsonSuccess('Cleared.'); }
        if (!in_array($st, ['present', 'half', 'absent', 'leave'], true)) jsonError('Invalid status.');
        $data = ['status' => $st, 'note' => mb_substr(trim((string)($_POST['note'] ?? '')), 0, 255) ?: ($ex['note'] ?? null), 'marked_by' => $ex && $ex['in_at'] ? 'self' : 'owner'];
        $in = tTime($_POST['in'] ?? null); $out = tTime($_POST['out'] ?? null);
        if ($in) $data['in_at'] = $d . ' ' . $in;
        if ($out) $data['out_at'] = $d . ' ' . $out;
        if ($ex) db_update('staff_attendance', $data, ['id' => $ex['id']]);
        else db_insert('staff_attendance', $data + ['tenant_id' => $tid, 'staff_id' => $s['id'], 'work_date' => $d]);
        jsonSuccess('Saved: ' . $s['name'] . ' — ' . $st . '.');
    }
    case 'att_month': {
        tNeed($tid, 'staff_attendance');
        $m = tMonth($_GET['month'] ?? null);
        $grid = [];
        foreach (db_all('SELECT staff_id, DAY(work_date) d, status, in_at FROM ' . tbl('staff_attendance') . ' WHERE tenant_id = :t AND work_date BETWEEN :a AND :b',
            [':t' => $tid, ':a' => $m . '-01', ':b' => date('Y-m-t', strtotime($m . '-01'))]) as $r) { $grid[(int)$r['staff_id']][(int)$r['d']] = $r['status']; }
        $rows = [];
        foreach ($staffAll as $s) { if ((int)$s['status'] !== 1 && empty($grid[(int)$s['id']])) continue; $rows[] = ['staff_id' => (int)$s['id'], 'name' => $s['name'], 'days' => $grid[(int)$s['id']] ?? new stdClass()]; }
        jsonSuccess('', ['month' => $m, 'days' => (int)date('t', strtotime($m . '-01')), 'rows' => $rows]);
    }

    // ------------------------------------------------------------------ SALARY & ADVANCES
    case 'money_list': {
        tNeed($tid, 'payroll');
        $m = tMonth($_GET['month'] ?? null);
        $rows = db_all('SELECT x.*, s.name FROM ' . tbl('staff_money') . ' x JOIN ' . tbl('staff') . ' s ON s.id = x.staff_id WHERE x.tenant_id = :t AND x.on_date BETWEEN :a AND :b ORDER BY x.on_date DESC, x.id DESC',
            [':t' => $tid, ':a' => $m . '-01', ':b' => date('Y-m-t', strtotime($m . '-01'))]);
        jsonSuccess('', ['rows' => $rows]);
    }
    case 'money_save': {
        if (!$isPost) jsonError('POST only.', 405);
        tNeed($tid, 'payroll');
        $s = tStaff($tid, (int)($_POST['staff_id'] ?? 0));
        $kind = in_array($_POST['kind'] ?? '', ['advance', 'bonus', 'deduction'], true) ? $_POST['kind'] : 'advance';
        $amt = round((float)($_POST['amount'] ?? 0), 2);
        if ($amt <= 0 || $amt > 10000000) jsonError('Enter a valid amount.');
        $d = tDate($_POST['date'] ?? null, date('Y-m-d'));
        db_insert('staff_money', ['tenant_id' => $tid, 'staff_id' => $s['id'], 'kind' => $kind, 'amount' => $amt, 'on_date' => $d,
            'mode' => in_array($_POST['mode'] ?? '', ['cash', 'upi', 'bank'], true) ? $_POST['mode'] : 'cash', 'note' => mb_substr(trim((string)($_POST['note'] ?? '')), 0, 255) ?: null]);
        jsonSuccess(ucfirst($kind) . ' of ' . money($amt) . ' saved for ' . $s['name'] . '.');
    }
    case 'money_delete': {
        if (!$isPost) jsonError('POST only.', 405);
        tNeed($tid, 'payroll');
        $r = db_one('SELECT * FROM ' . tbl('staff_money') . ' WHERE id = :i AND tenant_id = :t', [':i' => (int)($_POST['id'] ?? 0), ':t' => $tid]);
        if (!$r) jsonError('Entry not found.', 404);
        if (db_val('SELECT paid_on FROM ' . tbl('staff_payroll') . ' WHERE staff_id = :s AND month = :m', [':s' => $r['staff_id'], ':m' => substr($r['on_date'], 0, 7)])) jsonError('Salary for that month is already paid.');
        db_query('DELETE FROM ' . tbl('staff_money') . ' WHERE id = :i', [':i' => $r['id']]);
        jsonSuccess('Deleted.');
    }
    case 'payroll': {
        tNeed($tid, 'payroll');
        $m = tMonth($_GET['month'] ?? null);
        $saved = [];
        foreach (db_all('SELECT * FROM ' . tbl('staff_payroll') . ' WHERE tenant_id = :t AND month = :m', [':t' => $tid, ':m' => $m]) as $p) { $saved[(int)$p['staff_id']] = $p; }
        $rows = [];
        foreach ($staffAll as $s) {
            $sid = (int)$s['id'];
            if (isset($saved[$sid]) && $saved[$sid]['paid_on']) { $p = $saved[$sid]; $rows[] = ['staff_id' => $sid, 'name' => $s['name'], 'mobile' => $s['mobile'], 'paid' => true] + array_map(fn($v) => is_numeric($v) ? (float)$v : $v, $p); continue; }
            if ((int)$s['status'] !== 1) continue;
            $c = payrollCompute($tid, $sid, $m);
            $rows[] = ['staff_id' => $sid, 'name' => $s['name'], 'mobile' => $s['mobile'], 'paid' => false] + $c;
        }
        jsonSuccess('', ['month' => $m, 'rows' => $rows]);
    }
    case 'payroll_pay': {
        if (!$isPost) jsonError('POST only.', 405);
        tNeed($tid, 'payroll');
        $s = tStaff($tid, (int)($_POST['staff_id'] ?? 0));
        $m = tMonth($_POST['month'] ?? null);
        if ($m > date('Y-m')) jsonError('Cannot pay a future month.');
        if (db_val('SELECT paid_on FROM ' . tbl('staff_payroll') . ' WHERE staff_id = :s AND month = :m', [':s' => $s['id'], ':m' => $m])) jsonError('Already paid for this month.');
        $c = payrollCompute($tid, (int)$s['id'], $m);
        $net = isset($_POST['net']) && $_POST['net'] !== '' ? round((float)$_POST['net'], 2) : $c['net'];
        $row = ['tenant_id' => $tid, 'staff_id' => $s['id'], 'month' => $m, 'days_in_month' => $c['days_in_month'], 'present' => $c['present'], 'paid_leave' => $c['paid_leave'],
            'gross' => $c['gross'], 'bonus' => $c['bonus'], 'deduction' => $c['deduction'], 'advance' => $c['advance'], 'meals' => $c['meals'], 'net' => $net,
            'paid_on' => date('Y-m-d'), 'mode' => in_array($_POST['mode'] ?? '', ['cash', 'upi', 'bank'], true) ? $_POST['mode'] : 'cash',
            'note' => mb_substr(trim((string)($_POST['note'] ?? '')), 0, 255) ?: null];
        $ex = db_val('SELECT id FROM ' . tbl('staff_payroll') . ' WHERE staff_id = :s AND month = :m', [':s' => $s['id'], ':m' => $m]);
        if ($ex) db_update('staff_payroll', $row, ['id' => $ex]); else $ex = db_insert('staff_payroll', $row);
        $sent = null;
        if (!empty($_POST['send_wa']) && $s['mobile']) {
            $t = currentTenant();
            $msg = "🧾 *Salary slip — " . date('F Y', strtotime($m . '-01')) . "*\n" . $t['restaurant_name'] . "\n\nName: " . $s['name']
                 . "\nDays present: " . $c['present'] . ($c['paid_leave'] ? " · Paid leave: " . $c['paid_leave'] : '') . ($c['weekly_off'] ? " · Weekly off: " . $c['weekly_off'] : '')
                 . "\nSalary: " . money($c['gross']) . ($c['bonus'] ? "\nBonus: +" . money($c['bonus']) : '') . ($c['deduction'] ? "\nDeduction: -" . money($c['deduction']) : '')
                 . ($c['advance'] ? "\nAdvance: -" . money($c['advance']) : '') . ($c['meals'] ? "\nMeals: -" . money($c['meals']) : '')
                 . "\n\n*Paid: " . money($net) . "* (" . strtoupper($row['mode']) . ", " . date('d M Y') . ")";
            $sent = (int)sendWhatsApp($s['mobile'], $msg, null, $tid, 'payslip') > 0;
        }
        jsonSuccess('Salary of ' . money($net) . ' marked paid' . ($sent === true ? ' and slip sent on WhatsApp.' : ($sent === false ? '. WhatsApp is off, so the slip was not sent.' : '.')), ['id' => (int)$ex]);
    }
    case 'payroll_undo': {
        if (!$isPost) jsonError('POST only.', 405);
        tNeed($tid, 'payroll');
        db_query('DELETE FROM ' . tbl('staff_payroll') . ' WHERE tenant_id = :t AND staff_id = :s AND month = :m', [':t' => $tid, ':s' => (int)($_POST['staff_id'] ?? 0), ':m' => tMonth($_POST['month'] ?? null)]);
        jsonSuccess('Payment removed. You can pay again.');
    }

    // ------------------------------------------------------------------ PERFORMANCE & VOIDS
    case 'performance': {
        tNeed($tid, 'staff_reports');
        [$f, $t] = tRange();
        jsonSuccess('', ['from' => $f, 'to' => $t, 'rows' => staffPerformance($tid, $f, $t)]);
    }
    case 'voids': {
        tNeed($tid, 'staff_reports');
        [$f, $t] = tRange();
        $p = [':t' => $tid, ':f' => $f . ' 00:00:00', ':to' => $t . ' 23:59:59'];
        $rows = db_all('SELECT * FROM ' . tbl('order_voids') . ' WHERE tenant_id = :t AND created_at BETWEEN :f AND :to ORDER BY id DESC LIMIT 500', $p);
        $by = db_all('SELECT by_name, by_type, COUNT(*) n, SUM(amount) amt FROM ' . tbl('order_voids') . ' WHERE tenant_id = :t AND created_at BETWEEN :f AND :to GROUP BY by_name, by_type ORDER BY amt DESC', $p);
        $tot = db_one("SELECT SUM(kind = 'order') orders, SUM(kind = 'item') items, COALESCE(SUM(amount),0) amt FROM " . tbl('order_voids') . ' WHERE tenant_id = :t AND created_at BETWEEN :f AND :to', $p);
        if (($_GET['format'] ?? '') === 'csv') {
            csvDownload('void-report-' . $f . '-to-' . $t . '.csv', ['Date', 'Order', 'Type', 'Item', 'Qty', 'Amount', 'Reason', 'By', 'Role', 'Status before'],
                array_map(fn($r) => [$r['created_at'], $r['order_no'], $r['kind'], $r['item_name'], $r['qty'], $r['amount'], $r['reason'], $r['by_name'], $r['by_type'], $r['prev_status']], $rows));
        }
        jsonSuccess('', ['rows' => $rows, 'by' => $by, 'total' => $tot]);
    }

    // ------------------------------------------------------------------ TIPS
    case 'tips': {
        tNeed($tid, 'tips');
        [$f, $t] = tRange();
        $p = [':t' => $tid, ':f' => $f . ' 00:00:00', ':to' => $t . ' 23:59:59'];
        $rows = db_all('SELECT x.*, s.name, o.order_no FROM ' . tbl('order_tips') . ' x LEFT JOIN ' . tbl('staff') . ' s ON s.id = x.staff_id LEFT JOIN ' . tbl('orders') . ' o ON o.id = x.order_id
                        WHERE x.tenant_id = :t AND x.created_at BETWEEN :f AND :to ORDER BY x.id DESC LIMIT 500', $p);
        $method = in_array($_GET['method'] ?? '', ['equal', 'days', 'own'], true) ? $_GET['method'] : (string)tset($tid, 'tip_method', 'days');
        $payouts = db_all('SELECT * FROM ' . tbl('tip_payouts') . ' WHERE tenant_id = :t ORDER BY id DESC LIMIT 20', [':t' => $tid]);
        foreach ($payouts as &$po) { $po['split'] = json_decode((string)$po['split_json'], true) ?: []; unset($po['split_json']); } unset($po);
        jsonSuccess('', ['rows' => $rows, 'method' => $method, 'preview' => tipsSplit($tid, $f, $t, $method), 'payouts' => $payouts]);
    }
    case 'tip_add': {
        if (!$isPost) jsonError('POST only.', 405);
        tNeed($tid, 'tips');
        $amt = round((float)($_POST['amount'] ?? 0), 2);
        if ($amt <= 0 || $amt > 100000) jsonError('Enter a valid amount.');
        $sid = (int)($_POST['staff_id'] ?? 0); if ($sid) tStaff($tid, $sid);
        db_insert('order_tips', ['tenant_id' => $tid, 'staff_id' => $sid ?: null, 'amount' => $amt, 'mode' => in_array($_POST['mode'] ?? '', ['cash', 'upi', 'card'], true) ? $_POST['mode'] : 'cash',
            'note' => mb_substr(trim((string)($_POST['note'] ?? '')), 0, 160) ?: 'Tip box']);
        jsonSuccess('Tip added.');
    }
    case 'tip_delete': {
        if (!$isPost) jsonError('POST only.', 405);
        tNeed($tid, 'tips');
        $n = db_query('DELETE FROM ' . tbl('order_tips') . ' WHERE id = :i AND tenant_id = :t AND payout_id IS NULL', [':i' => (int)($_POST['id'] ?? 0), ':t' => $tid])->rowCount();
        $n ? jsonSuccess('Deleted.') : jsonError('Tip not found or already paid out.');
    }
    case 'tip_payout': {
        if (!$isPost) jsonError('POST only.', 405);
        tNeed($tid, 'tips');
        [$f, $t] = tRange();
        $method = in_array($_POST['method'] ?? '', ['equal', 'days', 'own'], true) ? $_POST['method'] : 'days';
        tsetSave($tid, 'tip_method', $method);
        $sp = tipsSplit($tid, $f, $t, $method);
        if ($sp['count'] === 0) jsonError('No unpaid tips in this period.');
        $pid = db_insert('tip_payouts', ['tenant_id' => $tid, 'date_from' => $f, 'date_to' => $t, 'total' => $sp['total'], 'method' => $method, 'split_json' => json_encode($sp['split'])]);
        foreach (array_chunk($sp['ids'], 500) as $ch) { db_query('UPDATE ' . tbl('order_tips') . ' SET payout_id = :p WHERE tenant_id = :t AND id IN (' . implode(',', $ch) . ')', [':p' => $pid, ':t' => $tid]); }
        jsonSuccess('Tips of ' . money($sp['total']) . ' shared among ' . count($sp['split']) . ' staff.', ['split' => $sp['split']]);
    }

    // ------------------------------------------------------------------ SHIFTS
    case 'shifts': {
        tNeed($tid, 'shifts');
        $from = tDate($_GET['from'] ?? null, date('Y-m-d', strtotime('monday this week')));
        $to = date('Y-m-d', strtotime($from . ' +6 days'));
        $rows = db_all('SELECT id, staff_id, shift_date, TIME_FORMAT(start_time, \'%H:%i\') start_time, TIME_FORMAT(end_time, \'%H:%i\') end_time, label, notified FROM ' . tbl('staff_shifts') . ' WHERE tenant_id = :t AND shift_date BETWEEN :a AND :b',
            [':t' => $tid, ':a' => $from, ':b' => $to]);
        jsonSuccess('', ['from' => $from, 'to' => $to, 'rows' => $rows, 'staff' => array_values(array_filter($staffAll, fn($s) => (int)$s['status'] === 1)),
            'remind' => tset($tid, 'shift_remind', '0') === '1']);
    }
    case 'shift_save': {
        if (!$isPost) jsonError('POST only.', 405);
        tNeed($tid, 'shifts');
        $s = tStaff($tid, (int)($_POST['staff_id'] ?? 0));
        $dates = array_values(array_filter(array_map(fn($d) => tDate($d, ''), (array)json_decode((string)($_POST['dates'] ?? '[]'), true))));
        if (!$dates) jsonError('Choose at least one day.');
        if (count($dates) > 62) jsonError('Too many days at once.');
        if (!empty($_POST['off'])) {
            foreach ($dates as $d) db_query('DELETE FROM ' . tbl('staff_shifts') . ' WHERE staff_id = :s AND shift_date = :d', [':s' => $s['id'], ':d' => $d]);
            jsonSuccess('Shift removed.');
        }
        $st = tTime($_POST['start'] ?? null); $en = tTime($_POST['end'] ?? null);
        if (!$st || !$en) jsonError('Enter start and end time.');
        $label = mb_substr(trim((string)($_POST['label'] ?? '')), 0, 60) ?: null;
        foreach ($dates as $d) {
            db_query('INSERT INTO ' . tbl('staff_shifts') . ' (tenant_id, staff_id, shift_date, start_time, end_time, label, notified) VALUES (:t, :s, :d, :a, :b, :l, 0)
                      ON DUPLICATE KEY UPDATE start_time = VALUES(start_time), end_time = VALUES(end_time), label = VALUES(label), notified = 0',
                [':t' => $tid, ':s' => $s['id'], ':d' => $d, ':a' => $st, ':b' => $en, ':l' => $label]);
        }
        jsonSuccess('Shift saved for ' . count($dates) . ' day(s).');
    }
    case 'shift_copy': {
        if (!$isPost) jsonError('POST only.', 405);
        tNeed($tid, 'shifts');
        $from = tDate($_POST['from'] ?? null, date('Y-m-d', strtotime('monday this week')));
        $n = 0;
        foreach (db_all('SELECT * FROM ' . tbl('staff_shifts') . ' WHERE tenant_id = :t AND shift_date BETWEEN :a AND :b', [':t' => $tid, ':a' => date('Y-m-d', strtotime($from . ' -7 days')), ':b' => date('Y-m-d', strtotime($from . ' -1 day'))]) as $r) {
            db_query('INSERT IGNORE INTO ' . tbl('staff_shifts') . ' (tenant_id, staff_id, shift_date, start_time, end_time, label) VALUES (:t, :s, :d, :a, :b, :l)',
                [':t' => $tid, ':s' => $r['staff_id'], ':d' => date('Y-m-d', strtotime($r['shift_date'] . ' +7 days')), ':a' => $r['start_time'], ':b' => $r['end_time'], ':l' => $r['label']]);
            $n++;
        }
        jsonSuccess($n ? 'Copied ' . $n . ' shift(s) from last week.' : 'Last week has no shifts.');
    }
    case 'shift_notify': {
        if (!$isPost) jsonError('POST only.', 405);
        tNeed($tid, 'shifts');
        if (isset($_POST['remind'])) { tsetSave($tid, 'shift_remind', !empty($_POST['remind']) ? '1' : '0'); }
        if (empty($_POST['send'])) jsonSuccess('Saved.');
        $from = tDate($_POST['from'] ?? null, date('Y-m-d', strtotime('monday this week')));
        $sent = 0; $skipped = 0; $waOff = false;
        $t = currentTenant();
        foreach (array_filter($staffAll, fn($s) => (int)$s['status'] === 1) as $s) {
            $sh = db_all('SELECT shift_date, start_time, end_time, label FROM ' . tbl('staff_shifts') . ' WHERE staff_id = :s AND shift_date BETWEEN :a AND :b ORDER BY shift_date',
                [':s' => $s['id'], ':a' => $from, ':b' => date('Y-m-d', strtotime($from . ' +6 days'))]);
            if (!$sh || !$s['mobile']) { $skipped++; continue; }
            $msg = "🗓 *Your shifts — " . $t['restaurant_name'] . "*\nHi " . $s['name'] . ",\n";
            foreach ($sh as $x) { $msg .= "\n" . date('D d M', strtotime($x['shift_date'])) . ': ' . date('h:i A', strtotime($x['start_time'])) . ' – ' . date('h:i A', strtotime($x['end_time'])) . ($x['label'] ? ' (' . $x['label'] . ')' : ''); }
            $id = (int)sendWhatsApp($s['mobile'], $msg, null, $tid, 'shift');
            if ($id > 0) { $sent++; db_query('UPDATE ' . tbl('staff_shifts') . ' SET notified = 1 WHERE staff_id = :s AND shift_date BETWEEN :a AND :b', [':s' => $s['id'], ':a' => $from, ':b' => date('Y-m-d', strtotime($from . ' +6 days'))]); }
            else { $waOff = true; $skipped++; }
        }
        if ($waOff && !$sent) jsonError('WhatsApp is not set up / turned off, so nothing was sent.');
        jsonSuccess('Shift schedule sent to ' . $sent . ' staff' . ($skipped ? ' (' . $skipped . ' skipped: no shift or no mobile)' : '') . '.');
    }

    // ------------------------------------------------------------------ CHECKLIST
    case 'tasks': {
        tNeed($tid, 'checklist');
        $d = tDate($_GET['date'] ?? null, date('Y-m-d'));
        $rows = db_all('SELECT t.*, TIME_FORMAT(t.due_time, \'%H:%i\') due, d.done_at, d.photo, d.note done_note, s.name done_by FROM ' . tbl('checklist_tasks') . ' t
                        LEFT JOIN ' . tbl('checklist_done') . ' d ON d.task_id = t.id AND d.work_date = :d LEFT JOIN ' . tbl('staff') . ' s ON s.id = d.staff_id
                        WHERE t.tenant_id = :t ORDER BY t.status DESC, t.due_time IS NULL, t.due_time, t.sort_order, t.id', [':d' => $d, ':t' => $tid]);
        foreach ($rows as &$r) { $r['photo'] = $r['photo'] ? mediaUrl($r['photo']) : null; $r['late'] = !$r['done_at'] && $r['due'] && $d === date('Y-m-d') && date('H:i') > $r['due']; } unset($r);
        $hist = db_all('SELECT work_date, COUNT(*) n FROM ' . tbl('checklist_done') . ' WHERE tenant_id = :t AND work_date >= :a GROUP BY work_date ORDER BY work_date DESC', [':t' => $tid, ':a' => date('Y-m-d', strtotime('-13 days'))]);
        jsonSuccess('', ['date' => $d, 'rows' => $rows, 'history' => $hist, 'active' => (int)db_val('SELECT COUNT(*) FROM ' . tbl('checklist_tasks') . ' WHERE tenant_id = :t AND status = 1', [':t' => $tid])]);
    }
    case 'task_save': {
        if (!$isPost) jsonError('POST only.', 405);
        tNeed($tid, 'checklist');
        $title = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 190);
        if ($title === '') jsonError('Write the task.');
        $data = ['title' => $title, 'due_time' => tTime($_POST['due'] ?? null), 'role' => in_array($_POST['role'] ?? '', ['all', 'waiter', 'kitchen', 'reception', 'rider'], true) ? $_POST['role'] : 'all',
            'need_photo' => !empty($_POST['need_photo']) ? 1 : 0, 'status' => isset($_POST['status']) ? (int)!empty($_POST['status']) : 1];
        $id = (int)($_POST['id'] ?? 0);
        if ($id) { if (!db_val('SELECT id FROM ' . tbl('checklist_tasks') . ' WHERE id = :i AND tenant_id = :t', [':i' => $id, ':t' => $tid])) jsonError('Task not found.', 404); db_update('checklist_tasks', $data, ['id' => $id]); }
        else { if ((int)db_val('SELECT COUNT(*) FROM ' . tbl('checklist_tasks') . ' WHERE tenant_id = :t', [':t' => $tid]) >= 100) jsonError('Maximum 100 tasks.'); db_insert('checklist_tasks', $data + ['tenant_id' => $tid]); }
        jsonSuccess('Task saved.');
    }
    case 'task_delete': {
        if (!$isPost) jsonError('POST only.', 405);
        tNeed($tid, 'checklist');
        $id = (int)($_POST['id'] ?? 0);
        db_query('DELETE FROM ' . tbl('checklist_tasks') . ' WHERE id = :i AND tenant_id = :t', [':i' => $id, ':t' => $tid]);
        db_query('DELETE FROM ' . tbl('checklist_done') . ' WHERE task_id = :i AND tenant_id = :t', [':i' => $id, ':t' => $tid]);
        jsonSuccess('Task deleted.');
    }
    case 'task_tick': {   // owner can tick on behalf of staff
        if (!$isPost) jsonError('POST only.', 405);
        tNeed($tid, 'checklist');
        $id = (int)($_POST['id'] ?? 0); $d = date('Y-m-d');
        if (!db_val('SELECT id FROM ' . tbl('checklist_tasks') . ' WHERE id = :i AND tenant_id = :t', [':i' => $id, ':t' => $tid])) jsonError('Task not found.', 404);
        if (!empty($_POST['undo'])) { db_query('DELETE FROM ' . tbl('checklist_done') . ' WHERE task_id = :i AND work_date = :d', [':i' => $id, ':d' => $d]); jsonSuccess('Un-ticked.'); }
        db_query('INSERT IGNORE INTO ' . tbl('checklist_done') . ' (tenant_id, task_id, work_date, note) VALUES (:t, :i, :d, :n)', [':t' => $tid, ':i' => $id, ':d' => $d, ':n' => 'Ticked by owner']);
        jsonSuccess('Ticked.');
    }

    // ------------------------------------------------------------------ STAFF MEALS
    case 'meals': {
        tNeed($tid, 'staff_meals');
        $m = tMonth($_GET['month'] ?? null);
        $a = $m . '-01'; $b = date('Y-m-t', strtotime($a));
        $rows = db_all('SELECT x.*, s.name FROM ' . tbl('staff_meals') . ' x LEFT JOIN ' . tbl('staff') . ' s ON s.id = x.staff_id WHERE x.tenant_id = :t AND x.on_date BETWEEN :a AND :b ORDER BY x.on_date DESC, x.id DESC', [':t' => $tid, ':a' => $a, ':b' => $b]);
        $by = db_all('SELECT COALESCE(s.name, \'All staff\') name, COUNT(*) n, SUM(x.amount) amt, SUM(CASE WHEN x.deduct = 1 THEN x.amount ELSE 0 END) ded FROM ' . tbl('staff_meals') . ' x LEFT JOIN ' . tbl('staff') . ' s ON s.id = x.staff_id
                      WHERE x.tenant_id = :t AND x.on_date BETWEEN :a AND :b GROUP BY x.staff_id, s.name ORDER BY amt DESC', [':t' => $tid, ':a' => $a, ':b' => $b]);
        jsonSuccess('', ['rows' => $rows, 'by' => $by, 'total' => round(array_sum(array_column($by, 'amt')), 2)]);
    }
    case 'meal_save': {
        if (!$isPost) jsonError('POST only.', 405);
        tNeed($tid, 'staff_meals');
        $sid = (int)($_POST['staff_id'] ?? 0); if ($sid) tStaff($tid, $sid);
        $amt = round((float)($_POST['amount'] ?? 0), 2);
        if ($amt <= 0 || $amt > 100000) jsonError('Enter the meal cost.');
        db_insert('staff_meals', ['tenant_id' => $tid, 'staff_id' => $sid ?: null, 'on_date' => tDate($_POST['date'] ?? null, date('Y-m-d')), 'items' => mb_substr(trim((string)($_POST['items'] ?? '')), 0, 255) ?: null,
            'amount' => $amt, 'deduct' => !empty($_POST['deduct']) && $sid ? 1 : 0, 'note' => mb_substr(trim((string)($_POST['note'] ?? '')), 0, 160) ?: null]);
        jsonSuccess('Staff meal saved.');
    }
    case 'meal_delete': {
        if (!$isPost) jsonError('POST only.', 405);
        tNeed($tid, 'staff_meals');
        db_query('DELETE FROM ' . tbl('staff_meals') . ' WHERE id = :i AND tenant_id = :t', [':i' => (int)($_POST['id'] ?? 0), ':t' => $tid]);
        jsonSuccess('Deleted.');
    }

    default: jsonError('Unknown action.', 404);
    }
} catch (Throwable $e) {
    error_log('api/team.php: ' . $e->getMessage());
    jsonError('Server error. Please try again.', 500);
}
