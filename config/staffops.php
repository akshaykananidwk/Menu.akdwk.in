<?php
/**
 * v1.20 — Staff, Reports & Multi-outlet helpers (features 51–75).
 * Loaded by config.php after growth.php. Every hook is wrapped so a missing
 * table (before the 1.20.0 migration ran) never breaks ordering.
 */

// =============================================================================
// STAFF: profile, permissions, tables, void log
// =============================================================================

/** Permission switches for a staff member (all ON by default = old behaviour). */
function staffPermDefaults(): array {
    return ['cancel_order' => true, 'collect_payment' => true, 'all_tables' => true, 'cancel_reason' => false];
}
function staffPermLabels(): array {
    return ['cancel_order' => 'Can cancel orders', 'collect_payment' => 'Can collect payment / close bills',
            'all_tables' => 'Can see all tables (off = only assigned tables)', 'cancel_reason' => 'Must type a reason to cancel'];
}

function staffProfile(int $tid, int $staffId): array {
    $row = null;
    try { $row = db_one('SELECT * FROM ' . tbl('staff_profiles') . ' WHERE staff_id = :s AND tenant_id = :t', [':s' => $staffId, ':t' => $tid]); }
    catch (Throwable $e) { }
    $row = $row ?: ['staff_id' => $staffId, 'tenant_id' => $tid, 'salary_type' => 'monthly', 'salary_amount' => 0, 'weekly_off' => '', 'perms_json' => null, 'tables_csv' => '', 'joined_on' => null, 'note' => null];
    $p = json_decode((string)$row['perms_json'], true);
    $row['perms'] = array_merge(staffPermDefaults(), is_array($p) ? array_intersect_key($p, staffPermDefaults()) : []);
    $row['tables'] = array_values(array_filter(array_map('intval', explode(',', (string)$row['tables_csv']))));
    return $row;
}

function staffProfileSave(int $tid, int $staffId, array $data): void {
    $exists = db_val('SELECT staff_id FROM ' . tbl('staff_profiles') . ' WHERE staff_id = :s', [':s' => $staffId]);
    if ($exists) { db_update('staff_profiles', $data, ['staff_id' => $staffId]); }
    else { db_insert('staff_profiles', $data + ['staff_id' => $staffId, 'tenant_id' => $tid]); }
}

/** Can the CURRENT session do this? Owners always can. */
function staffCan(string $perm): bool {
    if (isClient()) return true;
    if (!isStaff()) return false;
    try {
        $p = staffProfile((int)$_SESSION['staff_tenant_id'], (int)$_SESSION['staff_id']);
        return !empty($p['perms'][$perm]);
    } catch (Throwable $e) { return true; }
}

/** Who is acting right now (for logs). */
function staffActor(): array {
    if (isClient()) {
        $t = currentTenant();
        return ['type' => !empty($_SESSION['impersonated_by']) ? 'admin' : 'owner', 'id' => null, 'name' => ($t['owner_name'] ?? '') ?: 'Owner'];
    }
    if (isStaff()) {
        return ['type' => (string)($_SESSION['staff_role'] ?? 'staff'), 'id' => (int)$_SESSION['staff_id'], 'name' => (string)($_SESSION['staff_name'] ?? 'Staff')];
    }
    return ['type' => 'system', 'id' => null, 'name' => 'System'];
}

/** Record a cancelled order or a removed line: who, what, why. */
function voidLog(int $tid, array $order, string $kind, ?string $itemName, int $qty, float $amount, string $reason, ?string $prevStatus = null): void {
    try {
        $a = staffActor();
        db_insert('order_voids', ['tenant_id' => $tid, 'order_id' => (int)$order['id'], 'order_no' => $order['order_no'] ?? null, 'kind' => $kind,
            'item_name' => $itemName ? mb_substr($itemName, 0, 190) : null, 'qty' => $qty, 'amount' => round($amount, 2),
            'reason' => trim($reason) !== '' ? mb_substr(trim($reason), 0, 255) : null, 'by_type' => $a['type'], 'by_id' => $a['id'],
            'by_name' => mb_substr($a['name'], 0, 120), 'prev_status' => $prevStatus]);
    } catch (Throwable $e) { error_log('voidLog: ' . $e->getMessage()); }
}

/** Tables a waiter should see (null = all). */
function staffTableFilter(int $tid, int $staffId): ?array {
    try {
        $p = staffProfile($tid, $staffId);
        if (!$p['tables']) return null;
        return $p['tables'];
    } catch (Throwable $e) { return null; }
}

// =============================================================================
// ATTENDANCE
// =============================================================================

function attConfig(int $tid): array {
    $lat = (float)tset($tid, 'att_lat', '0'); $lng = (float)tset($tid, 'att_lng', '0');
    if (!$lat && !$lng) { $lat = (float)tset($tid, 'dl_lat', '0'); $lng = (float)tset($tid, 'dl_lng', '0'); }
    return ['lat' => $lat, 'lng' => $lng, 'radius' => max(30, (int)tset($tid, 'att_radius', '200')),
            'strict' => tset($tid, 'att_strict', '0') === '1', 'selfie' => tset($tid, 'att_selfie', '1') === '1',
            'late_after' => (string)tset($tid, 'att_late', '')];
}

/** Save a camera photo sent as a data URL (re-encoded as JPEG, max ~1.5 MB in). */
function attSavePhoto(string $dataUrl, string $folder = 'staff'): ?string {
    if (!preg_match('#^data:image/(jpeg|jpg|png|webp);base64,(.+)$#s', $dataUrl, $m)) return null;
    $bin = base64_decode($m[2], true);
    if ($bin === false || strlen($bin) > 1600000 || strlen($bin) < 200) return null;
    $img = @imagecreatefromstring($bin);
    if (!$img) return null;
    $w = imagesx($img); $h = imagesy($img); $max = 640;
    if ($w > $max || $h > $max) {
        $r = min($max / $w, $max / $h); $nw = (int)($w * $r); $nh = (int)($h * $r);
        $dst = imagecreatetruecolor($nw, $nh); imagecopyresampled($dst, $img, 0, 0, 0, 0, $nw, $nh, $w, $h); imagedestroy($img); $img = $dst;
    }
    $dir = UPLOAD_PATH . '/' . preg_replace('/[^a-z0-9_]/', '', $folder);
    if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
    $name = bin2hex(random_bytes(16)) . '.jpg';
    $ok = imagejpeg($img, $dir . '/' . $name, 78); imagedestroy($img);
    return $ok ? 'uploads/' . basename($dir) . '/' . $name : null;
}

/** Check in / out for a staff member. Returns [ok, message]. */
function attPunch(int $tid, int $staffId, string $type, ?float $lat, ?float $lng, ?string $photo): array {
    $cfg = attConfig($tid);
    $dist = null;
    if ($lat !== null && $lng !== null && ($lat || $lng) && ($cfg['lat'] || $cfg['lng'])) {
        $dist = (int)round(haversineKm($cfg['lat'], $cfg['lng'], $lat, $lng) * 1000);
    }
    if ($cfg['strict']) {
        if ($dist === null) return [false, 'Please allow location to mark attendance.'];
        if ($dist > $cfg['radius']) return [false, 'You are ' . $dist . ' m away. Please mark attendance at the restaurant.'];
    }
    if ($cfg['selfie'] && !$photo) return [false, 'Please take a selfie.'];
    $today = date('Y-m-d');
    $row = db_one('SELECT * FROM ' . tbl('staff_attendance') . ' WHERE staff_id = :s AND work_date = :d', [':s' => $staffId, ':d' => $today]);
    $now = date('Y-m-d H:i:s');
    if ($type === 'in') {
        if ($row && $row['in_at']) return [false, 'Already checked in at ' . date('h:i A', strtotime($row['in_at'])) . '.'];
        $data = ['in_at' => $now, 'in_photo' => $photo, 'in_lat' => $lat, 'in_lng' => $lng, 'in_dist_m' => $dist, 'status' => 'present', 'marked_by' => 'self'];
        if ($row) db_update('staff_attendance', $data, ['id' => $row['id']]);
        else db_insert('staff_attendance', $data + ['tenant_id' => $tid, 'staff_id' => $staffId, 'work_date' => $today]);
        return [true, 'Checked in at ' . date('h:i A') . ($dist !== null ? ' (' . $dist . ' m from the restaurant)' : '') . '.'];
    }
    if (!$row || !$row['in_at']) return [false, 'Check in first.'];
    if ($row['out_at']) return [false, 'Already checked out at ' . date('h:i A', strtotime($row['out_at'])) . '.'];
    db_update('staff_attendance', ['out_at' => $now, 'out_photo' => $photo, 'out_lat' => $lat, 'out_lng' => $lng, 'out_dist_m' => $dist], ['id' => $row['id']]);
    $hrs = round((time() - strtotime($row['in_at'])) / 3600, 1);
    return [true, 'Checked out at ' . date('h:i A') . '. Worked ' . $hrs . ' hours today.'];
}

// =============================================================================
// SALARY
// =============================================================================

/** Salary for one month from attendance, advances, bonus, deductions and meals. */
function payrollCompute(int $tid, int $staffId, string $month): array {
    $prof = staffProfile($tid, $staffId);
    $start = $month . '-01';
    $dim = (int)date('t', strtotime($start));
    $end = $month . '-' . str_pad((string)$dim, 2, '0', STR_PAD_LEFT);
    $lastDay = min($end, date('Y-m-d'));
    $att = [];
    foreach (db_all('SELECT work_date, status FROM ' . tbl('staff_attendance') . ' WHERE staff_id = :s AND work_date BETWEEN :a AND :b', [':s' => $staffId, ':a' => $start, ':b' => $end]) as $r) {
        $att[$r['work_date']] = $r['status'];
    }
    $offs = array_filter(array_map('trim', explode(',', (string)$prof['weekly_off'])), 'strlen');
    $present = 0.0; $paidLeave = 0.0; $weeklyOff = 0; $absent = 0;
    for ($d = strtotime($start); $d <= strtotime($lastDay); $d += 86400) {
        $ds = date('Y-m-d', $d); $st = $att[$ds] ?? null;
        if ($st === 'present') $present += 1;
        elseif ($st === 'half') $present += 0.5;
        elseif ($st === 'leave') $paidLeave += 1;
        elseif ($st === 'absent') $absent++;
        elseif (in_array(date('w', $d), $offs, true)) $weeklyOff++;
        else $absent++;
    }
    $amt = (float)$prof['salary_amount'];
    if ($prof['salary_type'] === 'daily') { $gross = $amt * $present; }
    else { $gross = $dim > 0 ? $amt / $dim * ($present + $paidLeave + $weeklyOff) : 0; }
    $money = ['advance' => 0.0, 'bonus' => 0.0, 'deduction' => 0.0];
    foreach (db_all('SELECT kind, SUM(amount) a FROM ' . tbl('staff_money') . ' WHERE staff_id = :s AND on_date BETWEEN :a AND :b GROUP BY kind', [':s' => $staffId, ':a' => $start, ':b' => $end]) as $r) {
        if (isset($money[$r['kind']])) $money[$r['kind']] = (float)$r['a'];
    }
    $meals = (float)db_val('SELECT COALESCE(SUM(amount),0) FROM ' . tbl('staff_meals') . ' WHERE staff_id = :s AND deduct = 1 AND on_date BETWEEN :a AND :b', [':s' => $staffId, ':a' => $start, ':b' => $end]);
    $gross = round($gross, 2);
    $net = round($gross + $money['bonus'] - $money['deduction'] - $money['advance'] - $meals, 2);
    return ['month' => $month, 'days_in_month' => $dim, 'present' => $present, 'paid_leave' => $paidLeave, 'weekly_off' => $weeklyOff, 'absent' => $absent,
            'salary_type' => $prof['salary_type'], 'salary_amount' => $amt, 'gross' => $gross, 'bonus' => $money['bonus'], 'deduction' => $money['deduction'],
            'advance' => $money['advance'], 'meals' => round($meals, 2), 'net' => $net];
}

// =============================================================================
// PERFORMANCE & TIPS
// =============================================================================

function staffPerformance(int $tid, string $from, string $to): array {
    $p = [':t' => $tid, ':f' => $from . ' 00:00:00', ':to' => $to . ' 23:59:59'];
    $rows = db_all("SELECT o.staff_id, s.name, s.role, COUNT(*) orders, SUM(CASE WHEN o.status <> 'cancelled' THEN o.total ELSE 0 END) sales,
                           SUM(o.status = 'cancelled') cancelled,
                           AVG(CASE WHEN o.status = 'completed' THEN TIMESTAMPDIFF(MINUTE, o.created_at, o.updated_at) END) avg_min
                    FROM " . tbl('orders') . " o JOIN " . tbl('staff') . " s ON s.id = o.staff_id
                    WHERE o.tenant_id = :t AND o.created_at BETWEEN :f AND :to AND o.staff_id IS NOT NULL
                    GROUP BY o.staff_id, s.name, s.role ORDER BY sales DESC", $p);
    $items = [];
    foreach (db_all("SELECT o.staff_id, SUM(oi.qty) q FROM " . tbl('order_items') . " oi JOIN " . tbl('orders') . " o ON o.id = oi.order_id
                     WHERE o.tenant_id = :t AND o.created_at BETWEEN :f AND :to AND o.staff_id IS NOT NULL AND o.status <> 'cancelled' GROUP BY o.staff_id", $p) as $r) { $items[(int)$r['staff_id']] = (int)$r['q']; }
    $tips = []; $voids = []; $days = [];
    try {
        foreach (db_all('SELECT staff_id, SUM(amount) a FROM ' . tbl('order_tips') . ' WHERE tenant_id = :t AND created_at BETWEEN :f AND :to AND staff_id IS NOT NULL GROUP BY staff_id', $p) as $r) { $tips[(int)$r['staff_id']] = (float)$r['a']; }
        foreach (db_all("SELECT by_id, COUNT(*) n FROM " . tbl('order_voids') . " WHERE tenant_id = :t AND created_at BETWEEN :f AND :to AND by_id IS NOT NULL GROUP BY by_id", $p) as $r) { $voids[(int)$r['by_id']] = (int)$r['n']; }
        foreach (db_all("SELECT staff_id, SUM(CASE status WHEN 'present' THEN 1 WHEN 'half' THEN 0.5 ELSE 0 END) d FROM " . tbl('staff_attendance') . " WHERE tenant_id = :t AND work_date BETWEEN :a AND :b GROUP BY staff_id",
            [':t' => $tid, ':a' => $from, ':b' => $to]) as $r) { $days[(int)$r['staff_id']] = (float)$r['d']; }
    } catch (Throwable $e) { }
    foreach ($rows as &$r) {
        $sid = (int)$r['staff_id']; $ok = (int)$r['orders'] - (int)$r['cancelled'];
        $r['sales'] = round((float)$r['sales'], 2); $r['avg_bill'] = $ok > 0 ? round($r['sales'] / $ok, 2) : 0;
        $r['items'] = $items[$sid] ?? 0; $r['tips'] = round($tips[$sid] ?? 0, 2); $r['voids'] = $voids[$sid] ?? 0;
        $r['days'] = $days[$sid] ?? 0; $r['avg_min'] = $r['avg_min'] !== null ? (int)round((float)$r['avg_min']) : null;
        $r['per_day'] = $r['days'] > 0 ? round($r['sales'] / $r['days'], 2) : null;
    }
    unset($r);
    return $rows;
}

/** Split tips of a period. method: equal (among staff who worked), days (by days worked), own (each keeps own). */
function tipsSplit(int $tid, string $from, string $to, string $method): array {
    $p = [':t' => $tid, ':f' => $from . ' 00:00:00', ':to' => $to . ' 23:59:59'];
    $tips = db_all('SELECT * FROM ' . tbl('order_tips') . ' WHERE tenant_id = :t AND created_at BETWEEN :f AND :to AND payout_id IS NULL', $p);
    $total = round(array_sum(array_map(fn($x) => (float)$x['amount'], $tips)), 2);
    $staff = db_all('SELECT id, name FROM ' . tbl('staff') . ' WHERE tenant_id = :t AND status = 1 ORDER BY name', [':t' => $tid]);
    $names = array_column($staff, 'name', 'id');
    $days = [];
    foreach (db_all("SELECT staff_id, SUM(CASE status WHEN 'present' THEN 1 WHEN 'half' THEN 0.5 ELSE 0 END) d FROM " . tbl('staff_attendance') . " WHERE tenant_id = :t AND work_date BETWEEN :a AND :b GROUP BY staff_id",
        [':t' => $tid, ':a' => $from, ':b' => $to]) as $r) { if ((float)$r['d'] > 0 && isset($names[(int)$r['staff_id']])) $days[(int)$r['staff_id']] = (float)$r['d']; }
    $split = [];
    if ($method === 'own') {
        foreach ($tips as $x) { $k = (int)$x['staff_id']; $split[$k] = ($split[$k] ?? 0) + (float)$x['amount']; }
    } else {
        $base = $days ?: array_fill_keys(array_keys($names), 1.0);
        if ($method === 'equal') { $base = array_map(fn() => 1.0, $base); }
        $sum = array_sum($base);
        foreach ($base as $sid => $w) { $split[$sid] = $sum > 0 ? $total * $w / $sum : 0; }
    }
    $out = [];
    foreach ($split as $sid => $a) { $out[] = ['staff_id' => (int)$sid, 'name' => $sid ? ($names[$sid] ?? 'Staff #' . $sid) : 'Not assigned', 'days' => $days[$sid] ?? 0, 'amount' => round($a, 2)]; }
    return ['total' => $total, 'count' => count($tips), 'split' => $out, 'ids' => array_map(fn($x) => (int)$x['id'], $tips)];
}

// =============================================================================
// REPORTS: sales base, P&L, GST, Tally, menu engineering, tables, recon, compare
// =============================================================================

/** Non-cancelled orders of a date range with payments split by mode. */
function finOrders(int $tid, string $from, string $to): array {
    $rows = db_all("SELECT o.id, o.order_no, o.created_at, o.subtotal, o.tax, o.service_charge, o.discount, o.total, o.payment_mode, o.payment_status,
                           o.customer_name, o.customer_mobile, o.order_type, o.table_id, o.updated_at, o.status, COALESCE(m.source,'qr') source, COALESCE(m.nc,0) nc
                    FROM " . tbl('orders') . " o LEFT JOIN " . tbl('order_meta') . " m ON m.order_id = o.id
                    WHERE o.tenant_id = :t AND o.created_at BETWEEN :f AND :to AND o.status <> 'cancelled' ORDER BY o.id",
        [':t' => $tid, ':f' => $from . ' 00:00:00', ':to' => $to . ' 23:59:59']);
    $ids = array_map(fn($r) => (int)$r['id'], $rows);
    $pays = [];
    if ($ids) {
        foreach (array_chunk($ids, 800) as $ch) {
            foreach (db_all('SELECT order_id, mode, amount FROM ' . tbl('order_payments') . ' WHERE order_id IN (' . implode(',', $ch) . ')') as $p) { $pays[(int)$p['order_id']][] = $p; }
        }
    }
    foreach ($rows as &$r) {
        $oid = (int)$r['id']; $modes = [];
        if ((int)$r['nc'] === 1) { $modes['nc'] = (float)$r['total']; }
        elseif (isset($pays[$oid])) { foreach ($pays[$oid] as $p) { $modes[$p['mode']] = ($modes[$p['mode']] ?? 0) + (float)$p['amount']; } }
        elseif ($r['payment_status'] === 'paid') { $modes[$r['payment_mode'] ?: 'cash'] = (float)$r['total']; }
        else { $modes['unpaid'] = (float)$r['total']; }
        $paid = array_sum($modes);
        if ($paid + 0.009 < (float)$r['total'] && !isset($modes['unpaid'])) { $modes['unpaid'] = round((float)$r['total'] - $paid, 2); }
        $r['modes'] = $modes;
    }
    unset($r);
    return $rows;
}

function finPnl(int $tid, string $from, string $to): array {
    $orders = finOrders($tid, $from, $to);
    $gross = 0.0; $tax = 0.0; $disc = 0.0; $ncv = 0.0; $bySrc = [];
    foreach ($orders as $o) {
        if ((int)$o['nc'] === 1) { $ncv += (float)$o['subtotal']; continue; }
        $gross += (float)$o['total']; $tax += (float)$o['tax']; $disc += (float)$o['discount'];
        $bySrc[$o['source']] = ($bySrc[$o['source']] ?? 0) + (float)$o['total'] - (float)$o['tax'];
    }
    $net = $gross - $tax;
    $p = [':t' => $tid, ':f' => $from . ' 00:00:00', ':to' => $to . ' 23:59:59'];
    $food = 0.0; $waste = 0.0; $purch = 0.0; $foodBasis = 'none';
    try {
        $cons = db_one("SELECT COALESCE(SUM(CASE WHEN type='consume' THEN ABS(qty)*m.cost_per_unit WHEN type='return' THEN -ABS(qty)*m.cost_per_unit ELSE 0 END),0) c,
                               COALESCE(SUM(CASE WHEN type='waste' THEN ABS(qty)*m.cost_per_unit ELSE 0 END),0) w
                        FROM " . tbl('inv_transactions') . " x JOIN " . tbl('inv_materials') . " m ON m.id = x.material_id
                        WHERE x.tenant_id = :t AND x.created_at BETWEEN :f AND :to", $p);
        $food = (float)$cons['c']; $waste = (float)$cons['w'];
        $purch = (float)db_val('SELECT COALESCE(SUM(total),0) FROM ' . tbl('inv_purchases') . ' WHERE tenant_id = :t AND created_at BETWEEN :f AND :to', $p);
        $foodBasis = $food > 0 ? 'recipes' : ($purch > 0 ? 'purchases' : 'none');
        if ($food <= 0) { $food = $purch; }
    } catch (Throwable $e) { }
    // Salaries, per staff and month: saved salary slip → else attendance-based pay → else an estimate
    // from the salary set (only when attendance is not used, and never before the first order).
    $salary = 0.0; $salaryBasis = 'none';
    try {
        $profiles = db_all('SELECT p.staff_id, p.salary_type, p.salary_amount FROM ' . tbl('staff_profiles') . ' p JOIN ' . tbl('staff') . ' s ON s.id = p.staff_id WHERE p.tenant_id = :t AND p.salary_amount > 0', [':t' => $tid]);
        if ($profiles) {
            $usesAtt = (bool)db_val('SELECT id FROM ' . tbl('staff_attendance') . ' WHERE tenant_id = :t LIMIT 1', [':t' => $tid]);
            $firstOrder = (string)db_val('SELECT MIN(DATE(created_at)) FROM ' . tbl('orders') . ' WHERE tenant_id = :t', [':t' => $tid]);
            $bases = [];
            for ($m = strtotime(substr($from, 0, 7) . '-01'); $m <= strtotime($to); $m = strtotime('+1 month', $m)) {
                $mk = date('Y-m', $m); $ms = date('Y-m-01', $m); $me = date('Y-m-t', $m); $dim = (int)date('t', $m);
                $os = max($from, $ms); $oe = min($to, $me);
                $overlap = (strtotime($oe) - strtotime($os)) / 86400 + 1;
                if ($overlap <= 0) continue;
                $share = $overlap / $dim;
                foreach ($profiles as $sp) {
                    $sid = (int)$sp['staff_id'];
                    $slip = db_one('SELECT gross, bonus FROM ' . tbl('staff_payroll') . ' WHERE staff_id = :s AND month = :m', [':s' => $sid, ':m' => $mk]);
                    if ($slip) { $salary += ((float)$slip['gross'] + (float)$slip['bonus']) * $share; $bases['slips'] = 1; continue; }
                    if ($usesAtt) {
                        if (db_val('SELECT id FROM ' . tbl('staff_attendance') . ' WHERE staff_id = :s AND work_date BETWEEN :a AND :b LIMIT 1', [':s' => $sid, ':a' => $ms, ':b' => $me])) {
                            $c = payrollCompute($tid, $sid, $mk); $salary += $c['gross'] * $share; $bases['attendance'] = 1;
                        }
                        continue;
                    }
                    if ($firstOrder === '' || $oe < $firstOrder) continue;
                    $days = (strtotime($oe) - strtotime(max($os, $firstOrder))) / 86400 + 1;
                    $salary += $sp['salary_type'] === 'daily' ? (float)$sp['salary_amount'] * $days * 26 / 30 : (float)$sp['salary_amount'] * $days / $dim;
                    $bases['estimate'] = 1;
                }
            }
            $salaryBasis = $bases ? implode(' + ', array_keys($bases)) : 'none';
        }
    } catch (Throwable $e) { error_log('finPnl salary: ' . $e->getMessage()); }
    $exp = [];
    try {
        foreach (db_all('SELECT category, SUM(amount) a FROM ' . tbl('expenses') . ' WHERE tenant_id = :t AND on_date BETWEEN :a AND :b GROUP BY category ORDER BY a DESC', [':t' => $tid, ':a' => $from, ':b' => $to]) as $r) { $exp[$r['category']] = round((float)$r['a'], 2); }
        $meals = (float)db_val('SELECT COALESCE(SUM(amount),0) FROM ' . tbl('staff_meals') . ' WHERE tenant_id = :t AND deduct = 0 AND on_date BETWEEN :a AND :b', [':t' => $tid, ':a' => $from, ':b' => $to]);
        if ($meals > 0 && $foodBasis !== 'recipes') { $exp['Staff meals'] = round($meals, 2); }
    } catch (Throwable $e) { }
    $comm = 0.0;
    foreach (['zomato', 'swiggy'] as $k) { if (!empty($bySrc[$k])) { $comm += $bySrc[$k] * (float)tset($tid, 'agg_' . $k, '0') / 100; } }
    $expTotal = array_sum($exp);
    $profit = $net - $food - $waste - $salary - $expTotal - $comm;
    $r2 = fn($v) => round($v, 2);
    return ['from' => $from, 'to' => $to, 'orders' => count($orders), 'gross_sales' => $r2($gross), 'tax' => $r2($tax), 'discount' => $r2($disc), 'nc_value' => $r2($ncv),
            'net_sales' => $r2($net), 'food_cost' => $r2($food), 'food_basis' => $foodBasis, 'wastage' => $r2($waste), 'salary' => $r2($salary), 'salary_basis' => $salaryBasis,
            'expenses' => $exp, 'expenses_total' => $r2($expTotal), 'commission' => $r2($comm), 'profit' => $r2($profit),
            'margin' => $net > 0 ? round($profit / $net * 100, 1) : 0, 'food_pct' => $net > 0 ? round($food / $net * 100, 1) : 0];
}

/** Safe literal for an IN list of month strings (already validated Y-m). */
function db_quote(string $s): string { return "'" . preg_replace('/[^0-9\-]/', '', $s) . "'"; }

/** GST split of an order's tax by the restaurant's CGST / SGST rates. */
function finGstRates(int $tid): array {
    $t = db_one('SELECT cgst, sgst, gst_no FROM ' . tbl('tenants') . ' WHERE id = :t', [':t' => $tid]) ?: [];
    return ['cgst' => (float)($t['cgst'] ?? 0), 'sgst' => (float)($t['sgst'] ?? 0), 'gstin' => (string)($t['gst_no'] ?? '')];
}
function finGst(int $tid, string $from, string $to): array {
    $r = finGstRates($tid); $rate = $r['cgst'] + $r['sgst'];
    $rows = []; $days = []; $tot = ['taxable' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0, 'total' => 0.0, 'count' => 0];
    foreach (finOrders($tid, $from, $to) as $o) {
        if ((int)$o['nc'] === 1) continue;
        $tax = (float)$o['tax']; $cg = $rate > 0 ? round($tax * $r['cgst'] / $rate, 2) : 0; $sg = round($tax - $cg, 2);
        $taxable = round((float)$o['total'] - $tax, 2);
        $rows[] = ['date' => substr($o['created_at'], 0, 10), 'invoice' => $o['order_no'], 'customer' => $o['customer_name'], 'taxable' => $taxable, 'rate' => $rate, 'cgst' => $cg, 'sgst' => $sg, 'total' => (float)$o['total']];
        $d = substr($o['created_at'], 0, 10);
        $days[$d] = $days[$d] ?? ['date' => $d, 'count' => 0, 'taxable' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0, 'total' => 0.0];
        $days[$d]['count']++; $days[$d]['taxable'] += $taxable; $days[$d]['cgst'] += $cg; $days[$d]['sgst'] += $sg; $days[$d]['total'] += (float)$o['total'];
        $tot['taxable'] += $taxable; $tot['cgst'] += $cg; $tot['sgst'] += $sg; $tot['total'] += (float)$o['total']; $tot['count']++;
    }
    $tot = array_map(fn($v) => is_float($v) ? round($v, 2) : $v, $tot);
    $first = $rows[0]['invoice'] ?? ''; $last = $rows ? $rows[count($rows) - 1]['invoice'] : '';
    $cancelled = (int)db_val("SELECT COUNT(*) FROM " . tbl('orders') . " WHERE tenant_id = :t AND status = 'cancelled' AND created_at BETWEEN :f AND :to", [':t' => $tid, ':f' => $from . ' 00:00:00', ':to' => $to . ' 23:59:59']);
    return ['rates' => $r, 'rate' => $rate, 'rows' => $rows, 'days' => array_values(array_map(fn($d) => array_map(fn($v) => is_float($v) ? round($v, 2) : $v, $d), $days)),
            'total' => $tot, 'doc' => ['from' => $first, 'to' => $last, 'issued' => count($rows) + $cancelled, 'cancelled' => $cancelled],
            'pos' => (string)tset($tid, 'gst_state', '24-Gujarat')];
}

/** Write rows as CSV (Excel opens it) and stop. */
function csvDownload(string $filename, array $head, array $rows): void {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9_.\-]/', '_', $filename) . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $head);
    foreach ($rows as $r) {
        // Never let a cell start a spreadsheet formula.
        fputcsv($out, array_map(fn($v) => is_string($v) && $v !== '' && strpos('=+-@', $v[0]) !== false && !is_numeric($v) ? "'" . $v : $v, array_values($r)));
    }
    fclose($out);
    exit;
}

/** Ledger names used for the Tally export (editable). */
function tallyLedgers(int $tid): array {
    $d = ['sales' => 'Sales - Restaurant', 'cgst' => 'Output CGST', 'sgst' => 'Output SGST', 'cash' => 'Cash', 'bank' => 'Bank Account',
          'debtors' => 'Sundry Debtors - Credit Sales', 'giftcard' => 'Gift Card Advance', 'roundoff' => 'Round Off', 'expense_prefix' => ''];
    foreach ($d as $k => $v) { $d[$k] = (string)tset($tid, 'tally_' . $k, $v); }
    return $d;
}

/** Tally Prime / ERP 9 import XML: one sales voucher per day (+ expense payment vouchers). */
function tallyXml(int $tid, string $from, string $to, bool $withExpenses): string {
    $L = tallyLedgers($tid); $r = finGstRates($tid); $rate = $r['cgst'] + $r['sgst'];
    $company = (string)tset($tid, 'tally_company', '');
    $x = fn($s) => htmlspecialchars((string)$s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $modeLedger = function (string $m) use ($L) {
        if ($m === 'cash') return $L['cash'];
        if ($m === 'giftcard') return $L['giftcard'];
        if (in_array($m, ['khata', 'unpaid', 'due'], true)) return $L['debtors'];
        return $L['bank'];
    };
    $days = [];
    foreach (finOrders($tid, $from, $to) as $o) {
        if ((int)$o['nc'] === 1) continue;
        $d = substr($o['created_at'], 0, 10);
        $days[$d] = $days[$d] ?? ['dr' => [], 'total' => 0.0, 'tax' => 0.0, 'n' => 0];
        foreach ($o['modes'] as $m => $a) { $lg = $modeLedger($m); $days[$d]['dr'][$lg] = ($days[$d]['dr'][$lg] ?? 0) + $a; }
        $days[$d]['total'] += (float)$o['total']; $days[$d]['tax'] += (float)$o['tax']; $days[$d]['n']++;
    }
    $entry = function (string $ledger, float $amt, bool $debit) use ($x) {
        // Tally: debit = negative amount with ISDEEMEDPOSITIVE Yes.
        $a = round($debit ? -abs($amt) : abs($amt), 2);
        return "<ALLLEDGERENTRIES.LIST><LEDGERNAME>" . $x($ledger) . "</LEDGERNAME><ISDEEMEDPOSITIVE>" . ($debit ? 'Yes' : 'No') . "</ISDEEMEDPOSITIVE><AMOUNT>" . number_format($a, 2, '.', '') . "</AMOUNT></ALLLEDGERENTRIES.LIST>";
    };
    $v = '';
    foreach ($days as $d => $s) {
        $dr = array_map(fn($a) => round($a, 2), $s['dr']);
        $drTotal = round(array_sum($dr), 2);
        $tax = round($s['tax'], 2); $cg = $rate > 0 ? round($tax * $r['cgst'] / $rate, 2) : 0; $sg = round($tax - $cg, 2);
        $sales = round($drTotal - $cg - $sg, 2);
        $v .= '<TALLYMESSAGE xmlns:UDF="TallyUDF"><VOUCHER VCHTYPE="Sales" ACTION="Create"><DATE>' . str_replace('-', '', $d) . '</DATE>'
            . '<VOUCHERTYPENAME>Sales</VOUCHERTYPENAME><VOUCHERNUMBER>DS-' . str_replace('-', '', $d) . '</VOUCHERNUMBER>'
            . '<NARRATION>' . $x('Restaurant sales ' . date('d-m-Y', strtotime($d)) . ' (' . $s['n'] . ' bills)') . '</NARRATION><PERSISTEDVIEW>Accounting Voucher View</PERSISTEDVIEW>';
        foreach ($dr as $lg => $a) { if ($a != 0) $v .= $entry($lg, $a, true); }
        $v .= $entry($L['sales'], $sales, false);
        if ($cg != 0) $v .= $entry($L['cgst'], $cg, false);
        if ($sg != 0) $v .= $entry($L['sgst'], $sg, false);
        $v .= '</VOUCHER></TALLYMESSAGE>';
    }
    if ($withExpenses) {
        try {
            foreach (db_all('SELECT * FROM ' . tbl('expenses') . ' WHERE tenant_id = :t AND on_date BETWEEN :a AND :b ORDER BY on_date, id', [':t' => $tid, ':a' => $from, ':b' => $to]) as $e) {
                $v .= '<TALLYMESSAGE xmlns:UDF="TallyUDF"><VOUCHER VCHTYPE="Payment" ACTION="Create"><DATE>' . str_replace('-', '', $e['on_date']) . '</DATE>'
                    . '<VOUCHERTYPENAME>Payment</VOUCHERTYPENAME><VOUCHERNUMBER>EX-' . (int)$e['id'] . '</VOUCHERNUMBER>'
                    . '<NARRATION>' . $x(trim($e['category'] . ' ' . ($e['paid_to'] ?? '') . ' ' . ($e['note'] ?? ''))) . '</NARRATION><PERSISTEDVIEW>Accounting Voucher View</PERSISTEDVIEW>'
                    . $entry($L['expense_prefix'] . $e['category'], (float)$e['amount'], true)
                    . $entry($e['mode'] === 'cash' ? $L['cash'] : $L['bank'], (float)$e['amount'], false)
                    . '</VOUCHER></TALLYMESSAGE>';
            }
        } catch (Throwable $e) { }
    }
    return '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<ENVELOPE><HEADER><TALLYREQUEST>Import Data</TALLYREQUEST></HEADER><BODY><IMPORTDATA>'
        . '<REQUESTDESC><REPORTNAME>Vouchers</REPORTNAME>' . ($company !== '' ? '<STATICVARIABLES><SVCURRENTCOMPANY>' . $x($company) . '</SVCURRENTCOMPANY></STATICVARIABLES>' : '') . '</REQUESTDESC>'
        . '<REQUESTDATA>' . $v . '</REQUESTDATA></IMPORTDATA></BODY></ENVELOPE>';
}

/** Menu engineering: popularity × profit per dish. */
function menuEngineering(int $tid, string $from, string $to): array {
    $p = [':t' => $tid, ':f' => $from . ' 00:00:00', ':to' => $to . ' 23:59:59'];
    $rows = db_all("SELECT oi.item_id, MAX(oi.item_name) name, SUM(oi.qty) qty, SUM(oi.total) revenue
                    FROM " . tbl('order_items') . " oi JOIN " . tbl('orders') . " o ON o.id = oi.order_id
                    WHERE o.tenant_id = :t AND o.created_at BETWEEN :f AND :to AND o.status <> 'cancelled' AND oi.item_name NOT LIKE :c
                    GROUP BY oi.item_id", $p + [':c' => '🍱%']);
    $costs = [];
    try { $costs = invItemCosts($tid); } catch (Throwable $e) { }
    $pct = max(0, min(90, (float)tset($tid, 'me_cost_pct', '35')));
    $all = db_all('SELECT id, name, price FROM ' . tbl('items') . ' WHERE tenant_id = :t AND status = 1', [':t' => $tid]);
    $seen = [];
    foreach ($rows as &$r) {
        $iid = (int)$r['item_id']; $seen[$iid] = 1;
        $r['qty'] = (int)$r['qty']; $r['revenue'] = round((float)$r['revenue'], 2);
        $avg = $r['qty'] > 0 ? $r['revenue'] / $r['qty'] : 0;
        $c = $costs[$iid] ?? null;
        $r['cost_basis'] = $c !== null && $c > 0 ? 'recipe' : 'estimate';
        $unitCost = $r['cost_basis'] === 'recipe' ? (float)$c : $avg * $pct / 100;
        $r['avg_price'] = round($avg, 2); $r['unit_cost'] = round($unitCost, 2); $r['margin'] = round($avg - $unitCost, 2);
        $r['profit'] = round(($avg - $unitCost) * $r['qty'], 2);
    }
    unset($r);
    foreach ($all as $it) { if (!isset($seen[(int)$it['id']])) { $rows[] = ['item_id' => (int)$it['id'], 'name' => $it['name'], 'qty' => 0, 'revenue' => 0, 'avg_price' => (float)$it['price'], 'unit_cost' => 0, 'margin' => 0, 'profit' => 0, 'cost_basis' => 'none']; } }
    $n = count($rows);
    $totalQty = array_sum(array_column($rows, 'qty'));
    $popLine = $n > 0 ? $totalQty / $n * 0.7 : 0;                      // classic 70% rule
    $sold = array_filter($rows, fn($r) => $r['qty'] > 0);
    $avgMargin = $sold ? array_sum(array_map(fn($r) => $r['margin'] * $r['qty'], $sold)) / max(1, array_sum(array_column($sold, 'qty'))) : 0;
    foreach ($rows as &$r) {
        $pop = $r['qty'] >= $popLine && $r['qty'] > 0; $prof = $r['margin'] >= $avgMargin && $r['qty'] > 0;
        $r['class'] = $pop && $prof ? 'star' : ($pop ? 'plowhorse' : ($prof ? 'puzzle' : 'dog'));
        $r['mix_pct'] = $totalQty > 0 ? round($r['qty'] / $totalQty * 100, 1) : 0;
    }
    unset($r);
    usort($rows, fn($a, $b) => $b['profit'] <=> $a['profit']);
    return ['rows' => $rows, 'pop_line' => round($popLine, 1), 'avg_margin' => round($avgMargin, 2), 'cost_pct' => $pct];
}

/** Table turnover: how often each table fills and how long guests sit. */
function tableTurnover(int $tid, string $from, string $to): array {
    $days = max(1, (int)((strtotime(min($to, date('Y-m-d'))) - strtotime($from)) / 86400) + 1);
    $rows = db_all("SELECT t.id, t.table_no, t.section, COUNT(o.id) orders, COALESCE(SUM(o.total),0) sales,
                           AVG(CASE WHEN o.status = 'completed' AND o.updated_at > o.created_at THEN TIMESTAMPDIFF(MINUTE, o.created_at, o.updated_at) END) avg_min
                    FROM " . tbl('tables') . " t LEFT JOIN " . tbl('orders') . " o ON o.table_id = t.id AND o.status <> 'cancelled' AND o.created_at BETWEEN :f AND :to
                    WHERE t.tenant_id = :t GROUP BY t.id, t.table_no, t.section ORDER BY t.table_no",
        [':t' => $tid, ':f' => $from . ' 00:00:00', ':to' => $to . ' 23:59:59']);
    $hours = array_fill(0, 24, 0);
    foreach (db_all("SELECT HOUR(created_at) h, COUNT(*) n FROM " . tbl('orders') . " WHERE tenant_id = :t AND table_id IS NOT NULL AND status <> 'cancelled' AND created_at BETWEEN :f AND :to GROUP BY HOUR(created_at)",
        [':t' => $tid, ':f' => $from . ' 00:00:00', ':to' => $to . ' 23:59:59']) as $h) { $hours[(int)$h['h']] = (int)$h['n']; }
    foreach ($rows as &$r) {
        $r['orders'] = (int)$r['orders']; $r['sales'] = round((float)$r['sales'], 2);
        $r['turns_per_day'] = round($r['orders'] / $days, 2); $r['avg_min'] = $r['avg_min'] !== null ? (int)round((float)$r['avg_min']) : null;
        $r['per_day_sales'] = round($r['sales'] / $days, 2);
    }
    unset($r);
    $tot = array_sum(array_column($rows, 'orders'));
    $mins = array_filter(array_column($rows, 'avg_min'), fn($v) => $v !== null);
    return ['days' => $days, 'rows' => $rows, 'hours' => $hours,
            'summary' => ['tables' => count($rows), 'orders' => $tot, 'turns_per_table_day' => count($rows) ? round($tot / count($rows) / $days, 2) : 0,
                          'avg_min' => $mins ? (int)round(array_sum($mins) / count($mins)) : null]];
}

/** Reconciliation: what the system recorded per mode per day vs what the bank / UPI app shows. */
function reconData(int $tid, string $from, string $to): array {
    $sys = [];
    foreach (finOrders($tid, $from, $to) as $o) {
        $d = substr($o['created_at'], 0, 10);
        foreach ($o['modes'] as $m => $a) {
            if (in_array($m, ['nc', 'unpaid', 'khata', 'giftcard'], true)) continue;
            $mm = in_array($m, ['online', 'razorpay'], true) ? 'online' : $m;
            $sys[$d][$mm] = ($sys[$d][$mm] ?? 0) + $a;
        }
    }
    $bank = [];
    foreach (db_all('SELECT * FROM ' . tbl('bank_recon') . ' WHERE tenant_id = :t AND on_date BETWEEN :a AND :b', [':t' => $tid, ':a' => $from, ':b' => $to]) as $b) { $bank[$b['on_date']][$b['mode']] = $b; }
    $rows = [];
    for ($d = strtotime($to); $d >= strtotime($from); $d -= 86400) {
        $ds = date('Y-m-d', $d);
        foreach (['cash', 'upi', 'card', 'online', 'bank'] as $m) {
            $s = round($sys[$ds][$m] ?? 0, 2); $b = $bank[$ds][$m] ?? null;
            if ($s == 0 && !$b) continue;
            $ba = $b ? (float)$b['bank_amount'] : null; $ch = $b ? (float)$b['charges'] : 0;
            $rows[] = ['date' => $ds, 'mode' => $m, 'system' => $s, 'bank' => $ba, 'charges' => $ch,
                       'diff' => $ba === null ? null : round($ba + $ch - $s, 2), 'note' => $b['note'] ?? ''];
        }
    }
    return $rows;
}

/** Sales numbers of one date range (for comparisons). */
function periodStats(int $tid, string $from, string $to): array {
    $p = [':t' => $tid, ':f' => $from . ' 00:00:00', ':to' => $to . ' 23:59:59'];
    $s = db_one("SELECT COUNT(*) n, COALESCE(SUM(total),0) sales, COALESCE(SUM(discount),0) disc FROM " . tbl('orders') . " WHERE tenant_id = :t AND status <> 'cancelled' AND created_at BETWEEN :f AND :to", $p);
    $top = db_all("SELECT oi.item_name, SUM(oi.qty) q FROM " . tbl('order_items') . " oi JOIN " . tbl('orders') . " o ON o.id = oi.order_id WHERE o.tenant_id = :t AND o.status <> 'cancelled' AND o.created_at BETWEEN :f AND :to GROUP BY oi.item_name ORDER BY q DESC LIMIT 5", $p);
    $daily = [];
    foreach (db_all("SELECT DATE(created_at) d, SUM(total) s FROM " . tbl('orders') . " WHERE tenant_id = :t AND status <> 'cancelled' AND created_at BETWEEN :f AND :to GROUP BY DATE(created_at)", $p) as $r) { $daily[$r['d']] = round((float)$r['s'], 2); }
    $guests = (int)db_val("SELECT COUNT(DISTINCT RIGHT(customer_mobile,10)) FROM " . tbl('orders') . " WHERE tenant_id = :t AND status <> 'cancelled' AND created_at BETWEEN :f AND :to AND customer_mobile <> ''", $p);
    $n = (int)$s['n'];
    return ['from' => $from, 'to' => $to, 'orders' => $n, 'sales' => round((float)$s['sales'], 2), 'discount' => round((float)$s['disc'], 2),
            'avg_bill' => $n ? round((float)$s['sales'] / $n, 2) : 0, 'customers' => $guests, 'top' => $top, 'daily' => $daily];
}

/** Festival presets (dates change every year; owner can edit them). */
function festivalPresets(): array {
    return [
        'Diwali' => ['2024' => '2024-10-31', '2025' => '2025-10-20', '2026' => '2026-11-08', '2027' => '2027-10-29'],
        'Navratri (start)' => ['2024' => '2024-10-03', '2025' => '2025-09-22', '2026' => '2026-10-11', '2027' => '2027-09-30'],
        'Holi' => ['2024' => '2024-03-25', '2025' => '2025-03-14', '2026' => '2026-03-04', '2027' => '2027-03-22'],
        'Uttarayan' => ['2024' => '2024-01-14', '2025' => '2025-01-14', '2026' => '2026-01-14', '2027' => '2027-01-14'],
        'Janmashtami' => ['2024' => '2024-08-26', '2025' => '2025-08-16', '2026' => '2026-09-04', '2027' => '2027-08-25'],
        'Christmas' => ['2024' => '2024-12-25', '2025' => '2025-12-25', '2026' => '2026-12-25', '2027' => '2027-12-25'],
        'New Year Eve' => ['2024' => '2024-12-31', '2025' => '2025-12-31', '2026' => '2026-12-31', '2027' => '2027-12-31'],
    ];
}

// =============================================================================
// DAILY SALES CHART (WhatsApp) + OWNER WIDGET
// =============================================================================

/** Draw a sales picture for a day: last 7 days bars + today's hourly line. Returns relative path or null. */
function salesChartPng(int $tid, string $date): ?string {
    if (!function_exists('imagecreatetruecolor')) return null;
    $t = db_one('SELECT restaurant_name, currency FROM ' . tbl('tenants') . ' WHERE id = :t', [':t' => $tid]);
    $cur = 'Rs ';
    $days = [];
    for ($i = 6; $i >= 0; $i--) { $days[date('Y-m-d', strtotime("$date -$i days"))] = 0.0; }
    foreach (db_all("SELECT DATE(created_at) d, SUM(total) s FROM " . tbl('orders') . " WHERE tenant_id = :t AND status <> 'cancelled' AND created_at BETWEEN :f AND :to GROUP BY DATE(created_at)",
        [':t' => $tid, ':f' => array_key_first($days) . ' 00:00:00', ':to' => $date . ' 23:59:59']) as $r) { $days[$r['d']] = (float)$r['s']; }
    $hours = array_fill(0, 24, 0.0);
    foreach (db_all("SELECT HOUR(created_at) h, SUM(total) s FROM " . tbl('orders') . " WHERE tenant_id = :t AND status <> 'cancelled' AND created_at BETWEEN :f AND :to GROUP BY HOUR(created_at)",
        [':t' => $tid, ':f' => $date . ' 00:00:00', ':to' => $date . ' 23:59:59']) as $r) { $hours[(int)$r['h']] = (float)$r['s']; }
    $st = periodStats($tid, $date, $date);

    $W = 900; $H = 620; $im = imagecreatetruecolor($W, $H);
    imageantialias($im, true);
    $white = imagecolorallocate($im, 255, 255, 255); $ink = imagecolorallocate($im, 26, 29, 41); $muted = imagecolorallocate($im, 120, 126, 140);
    $grid = imagecolorallocate($im, 230, 233, 240); $bar = imagecolorallocate($im, 180, 196, 230); $barToday = imagecolorallocate($im, 37, 99, 235);
    $line = imagecolorallocate($im, 230, 57, 70); $green = imagecolorallocate($im, 26, 127, 55);
    imagefilledrectangle($im, 0, 0, $W, $H, $white);
    $font = null;
    foreach (['/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf', '/usr/share/fonts/dejavu/DejaVuSans.ttf', ROOT_PATH . '/assets/fonts/DejaVuSans.ttf'] as $f) { if (is_file($f)) { $font = $f; break; } }
    $txt = function ($x, $y, $s, $size, $col, $bold = false) use ($im, $font) {
        if ($font && function_exists('imagettftext')) { imagettftext($im, $size, 0, (int)$x, (int)$y, $col, $font, $s); if ($bold) imagettftext($im, $size, 0, (int)$x + 1, (int)$y, $col, $font, $s); }
        else { imagestring($im, $size >= 14 ? 5 : ($size >= 11 ? 4 : 2), (int)$x, (int)$y - 12, $s, $col); }
    };
    $fmt = fn($v) => $cur . number_format($v, 0);
    $txt(30, 44, preg_replace('/[^\x20-\x7E]/', '', (string)($t['restaurant_name'] ?? '')) ?: 'Restaurant', 20, $ink, true);
    $txt(30, 72, 'Sales report - ' . date('D, d M Y', strtotime($date)), 13, $muted);
    $kp = [['Sales', $fmt($st['sales'])], ['Orders', (string)$st['orders']], ['Avg bill', $fmt($st['avg_bill'])], ['Customers', (string)$st['customers']]];
    foreach ($kp as $i => $k) { $x = 30 + $i * 215; $txt($x, 112, $k[0], 11, $muted); $txt($x, 142, $k[1], 18, $i === 0 ? $green : $ink, true); }
    // Last 7 days bars.
    $txt(30, 190, 'Last 7 days', 12, $ink, true);
    $x0 = 40; $y0 = 360; $bh = 140; $max = max(1, max($days)); $bw = 90; $gap = 28;
    imageline($im, $x0, $y0, $x0 + 7 * ($bw + $gap), $y0, $grid);
    $i = 0;
    foreach ($days as $d => $v) {
        $h = (int)round($v / $max * $bh); $x = $x0 + $i * ($bw + $gap);
        imagefilledrectangle($im, $x, $y0 - $h, $x + $bw, $y0, $d === $date ? $barToday : $bar);
        $txt($x + 4, $y0 - $h - 8, $v > 0 ? number_format($v, 0) : '0', 10, $ink);
        $txt($x + 14, $y0 + 22, date('D d', strtotime($d)), 10, $muted);
        $i++;
    }
    // Today by hour.
    $txt(30, 420, 'Today by hour', 12, $ink, true);
    $x0 = 40; $y0 = 580; $ch = 120; $cw = 820; $mh = max(1, max($hours));
    imageline($im, $x0, $y0, $x0 + $cw, $y0, $grid);
    $prev = null;
    for ($h = 0; $h < 24; $h++) {
        $x = $x0 + (int)round($h / 23 * $cw); $y = $y0 - (int)round($hours[$h] / $mh * $ch);
        if ($prev) { imagesetthickness($im, 3); imageline($im, $prev[0], $prev[1], $x, $y, $line); }
        if ($h % 3 === 0) { $txt($x - 8, $y0 + 20, ($h % 12 === 0 ? 12 : $h % 12) . ($h < 12 ? 'a' : 'p'), 9, $muted); }
        $prev = [$x, $y];
    }
    imagesetthickness($im, 1);
    $dir = UPLOAD_PATH . '/reports';
    if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
    $name = 't' . $tid . '_' . str_replace('-', '', $date) . '_' . bin2hex(random_bytes(6)) . '.png';
    $ok = imagepng($im, $dir . '/' . $name); imagedestroy($im);
    return $ok ? 'uploads/reports/' . $name : null;
}

/** Nightly picture report to owners who switched it on (Reports → Daily WhatsApp). */
function cron_job_sales_chart(): array {
    $sent = 0;
    $h = (int)date('G');
    foreach (db_all("SELECT t.id, t.mobile, t.whatsapp_no, t.restaurant_name FROM " . tbl('tenants') . " t JOIN " . tbl('tenant_settings') . " s ON s.tenant_id = t.id AND s.k = 'dr_on' AND s.v = '1' WHERE t.status = 'active'") as $t) {
        $tid = (int)$t['id'];
        if (!planHasFeature($tid, 'daily_chart')) continue;
        $at = (int)tset($tid, 'dr_hour', '23');
        $date = $at < 4 ? date('Y-m-d', strtotime('-1 day')) : date('Y-m-d');
        if ($h < $at || tset($tid, 'dr_last', '') === $date) continue;
        tsetSave($tid, 'dr_last', $date);
        if (dailyChartSend($tid, $date) > 0) $sent++;
        // Old pictures are not needed after a week.
        foreach (glob(UPLOAD_PATH . '/reports/t' . $tid . '_*.png') ?: [] as $f) { if (filemtime($f) < time() - 8 * 86400) @unlink($f); }
    }
    return ['ok' => true, 'message' => "Sales pictures sent: {$sent}."];
}

/** Build + send the picture report. Returns WhatsApp log id (0 when not sent). */
function dailyChartSend(int $tid, string $date, ?string $to = null): int {
    $t = db_one('SELECT mobile, whatsapp_no, restaurant_name FROM ' . tbl('tenants') . ' WHERE id = :t', [':t' => $tid]);
    $to = $to ?: (string)(tset($tid, 'dr_mobile', '') ?: ($t['mobile'] ?: $t['whatsapp_no']));
    if ($to === '') return 0;
    $st = periodStats($tid, $date, $date);
    $prev = periodStats($tid, date('Y-m-d', strtotime("$date -7 days")), date('Y-m-d', strtotime("$date -7 days")));
    $chg = $prev['sales'] > 0 ? round(($st['sales'] - $prev['sales']) / $prev['sales'] * 100) : null;
    $png = salesChartPng($tid, $date);
    $msg = "📊 *" . $t['restaurant_name'] . "* — " . date('D d M', strtotime($date)) . "\n"
         . "Sales: *" . money($st['sales']) . "*" . ($chg !== null ? ' (' . ($chg >= 0 ? '▲ ' : '▼ ') . abs($chg) . '% vs last ' . date('D', strtotime($date)) . ')' : '') . "\n"
         . "Orders: " . $st['orders'] . " · Avg bill: " . money($st['avg_bill']) . "\n"
         . ($st['top'] ? "Top: " . implode(', ', array_map(fn($x) => $x['item_name'] . ' ×' . (int)$x['q'], array_slice($st['top'], 0, 3))) : '');
    return (int)sendWhatsApp($to, $msg, $png ? mediaUrl($png) : null, $tid, 'daily_summary');
}

/** Secret key for the owner's phone widget / Today page. */
function widgetKey(int $tid, bool $reset = false): string {
    $k = (string)tset($tid, 'widget_key', '');
    if ($k === '' || $reset) { $k = bin2hex(random_bytes(16)); tsetSave($tid, 'widget_key', $k); }
    return $k;
}
function widgetData(int $tid): array {
    $from = substr(businessDayStart(), 0, 19);
    $p = [':t' => $tid, ':f' => $from];
    $s = db_one("SELECT COUNT(*) n, COALESCE(SUM(total),0) s FROM " . tbl('orders') . " WHERE tenant_id = :t AND status <> 'cancelled' AND created_at >= :f", $p);
    $open = (int)db_val("SELECT COUNT(*) FROM " . tbl('orders') . " WHERE tenant_id = :t AND status IN ('new','accepted','preparing','ready','served') AND created_at >= :f", $p);
    $y = db_one("SELECT COALESCE(SUM(total),0) s FROM " . tbl('orders') . " WHERE tenant_id = :t AND status <> 'cancelled' AND created_at >= :a AND created_at < :b",
        [':t' => $tid, ':a' => date('Y-m-d H:i:s', strtotime($from . ' -1 day')), ':b' => date('Y-m-d H:i:s', strtotime('-1 day'))]);
    return ['sales' => round((float)$s['s'], 2), 'orders' => (int)$s['n'], 'open' => $open, 'same_time_yesterday' => round((float)$y['s'], 2), 'at' => date('h:i A')];
}

// =============================================================================
// MULTI-OUTLET
// =============================================================================

/** HQ id of an outlet (itself when it is the HQ or standalone). */
function outletHq(int $tid): int {
    try { $p = db_val('SELECT parent_id FROM ' . tbl('outlet_links') . ' WHERE child_id = :c', [':c' => $tid]); return $p ? (int)$p : $tid; }
    catch (Throwable $e) { return $tid; }
}
function outletIsBranch(int $tid): bool { return outletHq($tid) !== $tid; }

/** All restaurants of the group: HQ first, then branches. */
function outletGroup(int $hq): array {
    $rows = db_all('SELECT t.id, t.restaurant_name, t.slug, t.city, t.status, t.expiry_date, l.label, l.royalty_pct, l.royalty_on, l.own_prices
                    FROM ' . tbl('tenants') . ' t LEFT JOIN ' . tbl('outlet_links') . ' l ON l.child_id = t.id
                    WHERE t.id = :h OR l.parent_id = :h2 ORDER BY (t.id = :h3) DESC, t.restaurant_name', [':h' => $hq, ':h2' => $hq, ':h3' => $hq]);
    return $rows;
}

/** Max restaurants allowed (HQ + branches) from the HQ plan. */
function outletLimit(int $hq): int {
    $plan = tenantPlan($hq);
    return max(1, (int)($plan['max_outlets'] ?? 1));
}

/** Branches use the HQ plan and expiry (they are billed with the HQ). */
function outletSyncPlan(int $hq): void {
    try {
        $h = db_one('SELECT plan_id, start_date, expiry_date, status FROM ' . tbl('tenants') . ' WHERE id = :h', [':h' => $hq]);
        if (!$h) return;
        foreach (db_all('SELECT child_id FROM ' . tbl('outlet_links') . ' WHERE parent_id = :p', [':p' => $hq]) as $c) {
            db_query('UPDATE ' . tbl('tenants') . ' SET plan_id = :pl, expiry_date = :e WHERE id = :c AND (plan_id <> :pl2 OR plan_id IS NULL OR expiry_date <> :e2 OR expiry_date IS NULL)',
                [':pl' => $h['plan_id'], ':e' => $h['expiry_date'], ':c' => $c['child_id'], ':pl2' => $h['plan_id'], ':e2' => $h['expiry_date']]);
        }
    } catch (Throwable $e) { error_log('outletSyncPlan: ' . $e->getMessage()); }
}

/**
 * Copy the HQ menu to a branch. Matches categories and dishes by name.
 * $prices: 'keep' = branch keeps its own prices for dishes it already has, 'copy' = HQ prices everywhere.
 */
function outletMenuPush(int $fromTid, int $toTid, string $prices, bool $addNew, bool $hideMissing): array {
    $stat = ['cats' => 0, 'added' => 0, 'updated' => 0, 'hidden' => 0];
    $tCats = [];
    foreach (db_all('SELECT * FROM ' . tbl('categories') . ' WHERE tenant_id = :t', [':t' => $toTid]) as $c) { $tCats[mb_strtolower(trim($c['name']))] = $c; }
    $tItems = [];
    foreach (db_all('SELECT * FROM ' . tbl('items') . ' WHERE tenant_id = :t', [':t' => $toTid]) as $i) { $tItems[mb_strtolower(trim($i['name']))] = $i; }
    $keepCols = function (array $row, array $drop) { foreach ($drop as $d) unset($row[$d]); return $row; };
    $seen = [];
    foreach (db_all('SELECT * FROM ' . tbl('categories') . ' WHERE tenant_id = :t AND status = 1 ORDER BY sort_order, id', [':t' => $fromTid]) as $c) {
        $k = mb_strtolower(trim($c['name']));
        $data = $keepCols($c, ['id', 'tenant_id', 'created_at']);
        if (isset($tCats[$k])) { db_update('categories', $data, ['id' => $tCats[$k]['id']]); $catId = (int)$tCats[$k]['id']; }
        elseif ($addNew) { $catId = (int)db_insert('categories', $data + ['tenant_id' => $toTid]); $stat['cats']++; }
        else continue;
        foreach (db_all('SELECT * FROM ' . tbl('items') . ' WHERE tenant_id = :t AND category_id = :c AND status = 1', [':t' => $fromTid, ':c' => $c['id']]) as $it) {
            $ik = mb_strtolower(trim($it['name'])); $seen[$ik] = 1;
            $data = $keepCols($it, ['id', 'tenant_id', 'created_at', 'category_id']);
            $data['category_id'] = $catId;
            $vars = db_all('SELECT label, price FROM ' . tbl('item_variants') . ' WHERE item_id = :i ORDER BY id', [':i' => $it['id']]);
            $adds = db_all('SELECT name, price FROM ' . tbl('item_addons') . ' WHERE item_id = :i ORDER BY id', [':i' => $it['id']]);
            if (isset($tItems[$ik])) {
                $tid2 = (int)$tItems[$ik]['id'];
                if ($prices === 'keep') { unset($data['price'], $data['discount_price']); }
                unset($data['is_available']);                       // branch decides what is sold out
                db_update('items', $data, ['id' => $tid2]);
                if ($prices !== 'keep') {
                    db_query('DELETE FROM ' . tbl('item_variants') . ' WHERE item_id = :i', [':i' => $tid2]);
                    foreach ($vars as $v) db_insert('item_variants', ['item_id' => $tid2, 'label' => $v['label'], 'price' => $v['price']]);
                    db_query('DELETE FROM ' . tbl('item_addons') . ' WHERE item_id = :i', [':i' => $tid2]);
                    foreach ($adds as $a) db_insert('item_addons', ['item_id' => $tid2, 'name' => $a['name'], 'price' => $a['price']]);
                } else {
                    // Keep branch prices but add any new size / add-on names.
                    $hv = array_flip(array_map('mb_strtolower', array_column(db_all('SELECT label FROM ' . tbl('item_variants') . ' WHERE item_id = :i', [':i' => $tid2]), 'label')));
                    foreach ($vars as $v) if (!isset($hv[mb_strtolower($v['label'])])) db_insert('item_variants', ['item_id' => $tid2, 'label' => $v['label'], 'price' => $v['price']]);
                    $ha = array_flip(array_map('mb_strtolower', array_column(db_all('SELECT name FROM ' . tbl('item_addons') . ' WHERE item_id = :i', [':i' => $tid2]), 'name')));
                    foreach ($adds as $a) if (!isset($ha[mb_strtolower($a['name'])])) db_insert('item_addons', ['item_id' => $tid2, 'name' => $a['name'], 'price' => $a['price']]);
                }
                $stat['updated']++;
            } elseif ($addNew) {
                $nid = (int)db_insert('items', $data + ['tenant_id' => $toTid]);
                foreach ($vars as $v) db_insert('item_variants', ['item_id' => $nid, 'label' => $v['label'], 'price' => $v['price']]);
                foreach ($adds as $a) db_insert('item_addons', ['item_id' => $nid, 'name' => $a['name'], 'price' => $a['price']]);
                $stat['added']++;
            }
        }
    }
    if ($hideMissing) {
        foreach ($tItems as $k => $i) {
            if (!isset($seen[$k]) && (int)$i['status'] === 1) { db_update('items', ['status' => 0], ['id' => $i['id']]); $stat['hidden']++; }
        }
    }
    return $stat;
}

/** Sales of each outlet in a range (for the group dashboard and royalty). */
function outletSales(array $ids, string $from, string $to): array {
    if (!$ids) return [];
    $ids = array_map('intval', $ids);
    $out = [];
    foreach (db_all("SELECT tenant_id, COUNT(*) n, COALESCE(SUM(total),0) s, COALESCE(SUM(tax),0) tx FROM " . tbl('orders') . "
                     WHERE tenant_id IN (" . implode(',', $ids) . ") AND status <> 'cancelled' AND created_at BETWEEN :f AND :to GROUP BY tenant_id",
        [':f' => $from . ' 00:00:00', ':to' => $to . ' 23:59:59']) as $r) {
        $out[(int)$r['tenant_id']] = ['orders' => (int)$r['n'], 'sales' => round((float)$r['s'], 2), 'net' => round((float)$r['s'] - (float)$r['tx'], 2)];
    }
    return $out;
}

// =============================================================================
// CRON (every 15 min): sales picture, shift reminders, branch plan sync
// =============================================================================

/** Evening reminder of tomorrow's shift to each staff member (owners who switched it on). */
function cron_job_shift_reminders(): int {
    $sent = 0;
    $hour = (int)date('G');
    if ($hour < 19) return 0;
    $tomorrow = date('Y-m-d', strtotime('+1 day'));
    foreach (db_all("SELECT t.id, t.restaurant_name FROM " . tbl('tenants') . " t JOIN " . tbl('tenant_settings') . " s ON s.tenant_id = t.id AND s.k = 'shift_remind' AND s.v = '1' WHERE t.status = 'active'") as $t) {
        $tid = (int)$t['id'];
        if (!planHasFeature($tid, 'shifts')) continue;
        foreach (db_all('SELECT h.id, h.start_time, h.end_time, h.label, s.name, s.mobile FROM ' . tbl('staff_shifts') . ' h JOIN ' . tbl('staff') . ' s ON s.id = h.staff_id
                         WHERE h.tenant_id = :t AND h.shift_date = :d AND h.notified < 2 AND s.status = 1', [':t' => $tid, ':d' => $tomorrow]) as $h) {
            db_query('UPDATE ' . tbl('staff_shifts') . ' SET notified = 2 WHERE id = :i', [':i' => $h['id']]);
            if (!$h['mobile']) continue;
            $msg = "⏰ Reminder — " . $t['restaurant_name'] . "\nHi " . $h['name'] . ", your shift tomorrow (" . date('D d M', strtotime($tomorrow)) . "): *"
                 . date('h:i A', strtotime($h['start_time'])) . ' – ' . date('h:i A', strtotime($h['end_time'])) . '*' . ($h['label'] ? ' (' . $h['label'] . ')' : '');
            if ((int)sendWhatsApp($h['mobile'], $msg, null, $tid, 'shift') > 0) $sent++;
        }
    }
    return $sent;
}

function cron_job_staff_reports(): array {
    $msg = [];
    try { $r = cron_job_sales_chart(); $msg[] = $r['message']; } catch (Throwable $e) { $msg[] = 'Sales picture error: ' . $e->getMessage(); }
    try { $msg[] = 'Shift reminders: ' . cron_job_shift_reminders() . '.'; } catch (Throwable $e) { $msg[] = 'Shift error: ' . $e->getMessage(); }
    try {
        $n = 0;
        foreach (db_all('SELECT DISTINCT parent_id FROM ' . tbl('outlet_links')) as $p) { outletSyncPlan((int)$p['parent_id']); $n++; }
        $msg[] = 'Outlet groups synced: ' . $n . '.';
    } catch (Throwable $e) { $msg[] = 'Outlet sync error: ' . $e->getMessage(); }
    return ['ok' => true, 'message' => implode(' ', $msg)];
}
