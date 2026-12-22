<?php
/**
 * Staff Hub API (v1.20) — for ANY logged-in staff member (waiter, kitchen, reception, rider).
 *   GET  me                       today's attendance, shift, checklist, month summary, tips, advances
 *   POST punch {type in|out, lat, lng, photo(dataURL)}
 *   POST check {task_id, photo?, note?}
 */
require_once dirname(__DIR__) . '/config/config.php';
header('Content-Type: application/json; charset=utf-8');
if (!isStaff()) { jsonError('Please log in again.', 401, ['relogin' => true]); }
$tid = (int)$_SESSION['staff_tenant_id'];
$sid = (int)$_SESSION['staff_id'];
$role = (string)($_SESSION['staff_role'] ?? '');
$staff = db_one('SELECT id, name, role, status FROM ' . tbl('staff') . ' WHERE id = :i AND tenant_id = :t', [':i' => $sid, ':t' => $tid]);
if (!$staff || (int)$staff['status'] !== 1) { session_unset(); jsonError('Your staff account is not active.', 401, ['relogin' => true]); }
$action = $_GET['action'] ?? '';

try {
    if ($action === 'me') {
        $today = date('Y-m-d');
        $out = ['name' => $staff['name'], 'role' => $staff['role'], 'today' => $today, 'features' => [
            'attendance' => planHasFeature($tid, 'staff_attendance'), 'checklist' => planHasFeature($tid, 'checklist'),
            'shifts' => planHasFeature($tid, 'shifts'), 'tips' => planHasFeature($tid, 'tips'), 'payroll' => planHasFeature($tid, 'payroll')]];
        $cfg = attConfig($tid);
        $out['att_cfg'] = ['selfie' => $cfg['selfie'], 'strict' => $cfg['strict'], 'radius' => $cfg['radius'], 'has_location' => (bool)($cfg['lat'] || $cfg['lng'])];
        $out['att'] = db_one('SELECT in_at, out_at, in_dist_m, out_dist_m, status FROM ' . tbl('staff_attendance') . ' WHERE staff_id = :s AND work_date = :d', [':s' => $sid, ':d' => $today]);
        $out['shifts'] = $out['features']['shifts'] ? db_all('SELECT shift_date, start_time, end_time, label FROM ' . tbl('staff_shifts') . ' WHERE staff_id = :s AND shift_date >= :d ORDER BY shift_date LIMIT 7', [':s' => $sid, ':d' => $today]) : [];
        $out['tasks'] = [];
        if ($out['features']['checklist']) {
            $out['tasks'] = db_all("SELECT t.id, t.title, t.due_time, t.need_photo, d.done_at, d.photo, s.name done_by
                                    FROM " . tbl('checklist_tasks') . " t
                                    LEFT JOIN " . tbl('checklist_done') . " d ON d.task_id = t.id AND d.work_date = :d
                                    LEFT JOIN " . tbl('staff') . " s ON s.id = d.staff_id
                                    WHERE t.tenant_id = :t AND t.status = 1 AND (t.role = 'all' OR t.role = :r)
                                    ORDER BY t.due_time IS NULL, t.due_time, t.sort_order, t.id", [':d' => $today, ':t' => $tid, ':r' => $staff['role']]);
        }
        $m0 = date('Y-m-01');
        $out['month'] = db_one("SELECT SUM(status = 'present') present, SUM(status = 'half') half, SUM(status = 'leave') leave_days, SUM(status = 'absent') absent
                                FROM " . tbl('staff_attendance') . " WHERE staff_id = :s AND work_date >= :m", [':s' => $sid, ':m' => $m0]);
        $out['tips'] = $out['features']['tips'] ? round((float)db_val('SELECT COALESCE(SUM(amount),0) FROM ' . tbl('order_tips') . ' WHERE staff_id = :s AND created_at >= :m', [':s' => $sid, ':m' => $m0 . ' 00:00:00']), 2) : null;
        $out['advance'] = $out['features']['payroll'] ? round((float)db_val("SELECT COALESCE(SUM(amount),0) FROM " . tbl('staff_money') . " WHERE staff_id = :s AND kind = 'advance' AND on_date >= :m", [':s' => $sid, ':m' => $m0]), 2) : null;
        $out['home'] = ['waiter' => '/waiter/index.php', 'kitchen' => '/kitchen/index.php', 'reception' => '/reception/index.php', 'rider' => '/rider/index.php'][$role] ?? '/app/';
        jsonSuccess('', $out);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { jsonError('Method not allowed.', 405); }
    csrfCheck();

    if ($action === 'punch') {
        if (!planHasFeature($tid, 'staff_attendance')) { jsonError('Attendance is not included in the plan.', 403); }
        $type = ($_POST['type'] ?? '') === 'out' ? 'out' : 'in';
        $lat = is_numeric($_POST['lat'] ?? null) ? (float)$_POST['lat'] : null;
        $lng = is_numeric($_POST['lng'] ?? null) ? (float)$_POST['lng'] : null;
        if ($lat !== null && (abs($lat) > 90 || abs($lng ?? 0) > 180)) { $lat = $lng = null; }
        $photo = null;
        if (!empty($_POST['photo'])) {
            $photo = attSavePhoto((string)$_POST['photo'], 'staff');
            if (!$photo) { jsonError('The selfie could not be saved. Please take it again.'); }
        }
        [$ok, $msg] = attPunch($tid, $sid, $type, $lat, $lng, $photo);
        if (!$ok) { if ($photo) { @unlink(ROOT_PATH . '/' . $photo); } jsonError($msg); }
        jsonSuccess($msg);
    }

    if ($action === 'check') {
        if (!planHasFeature($tid, 'checklist')) { jsonError('Checklist is not included in the plan.', 403); }
        $task = db_one("SELECT * FROM " . tbl('checklist_tasks') . " WHERE id = :i AND tenant_id = :t AND status = 1 AND (role = 'all' OR role = :r)",
            [':i' => (int)($_POST['task_id'] ?? 0), ':t' => $tid, ':r' => $staff['role']]);
        if (!$task) { jsonError('Task not found.', 404); }
        $today = date('Y-m-d');
        if (db_val('SELECT id FROM ' . tbl('checklist_done') . ' WHERE task_id = :i AND work_date = :d', [':i' => $task['id'], ':d' => $today])) { jsonError('Already done today.'); }
        $photo = null;
        if (!empty($_POST['photo'])) { $photo = attSavePhoto((string)$_POST['photo'], 'checklist'); }
        if ((int)$task['need_photo'] === 1 && !$photo) { jsonError('Please take a photo for this task.'); }
        db_insert('checklist_done', ['tenant_id' => $tid, 'task_id' => $task['id'], 'work_date' => $today, 'staff_id' => $sid, 'photo' => $photo,
            'note' => mb_substr(trim((string)($_POST['note'] ?? '')), 0, 255) ?: null]);
        jsonSuccess('Done ✔');
    }

    jsonError('Unknown action.', 404);
} catch (Throwable $e) {
    error_log('api/staffhub.php: ' . $e->getMessage());
    jsonError('Server error. Please try again.', 500);
}
