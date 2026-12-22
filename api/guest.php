<?php
/**
 * Guest recognition (v1.21, feature 98) — owner OR staff session.
 *   GET  lookup&mobile=   visits, spend, favourite dishes, birthday, VIP, notes
 *   POST save             VIP flag, tags, likes, note (owner, reception or waiter)
 *   GET  today            regular guests with an order today (for the dashboard)
 */
require_once dirname(__DIR__) . '/config/config.php';
header('Content-Type: application/json; charset=utf-8');

try {
    if (!isClient() && !isStaff()) { jsonError('Please log in again.', 401); }
    $tid = (int)currentTenantId();
    if (!planHasFeature($tid, 'guest_recognition')) { jsonError('Guest recognition is not included in your plan.', 403); }
    $action = $_GET['action'] ?? '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') { csrfCheck(); }

    if ($action === 'lookup') {
        $p = guestProfile($tid, (string)($_GET['mobile'] ?? ''));
        if (!$p) { jsonError('Enter a 10-digit mobile number.'); }
        jsonSuccess('', $p);
    }
    if ($action === 'save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (isStaff() && !in_array($_SESSION['staff_role'] ?? '', ['reception', 'waiter'], true)) { jsonError('Not allowed.', 403); }
        $m = substr(preg_replace('/\D/', '', (string)($_POST['mobile'] ?? '')), -10);
        if (!preg_match('/^[6-9]\d{9}$/', $m)) { jsonError('Enter a valid 10-digit mobile number.'); }
        db_query('REPLACE INTO ' . tbl('guest_extra') . ' (tenant_id, mobile, vip, tags, prefs) VALUES (:t, :m, :v, :g, :p)', [':t' => $tid, ':m' => $m,
            ':v' => !empty($_POST['vip']) ? 1 : 0, ':g' => mb_substr(trim((string)($_POST['tags'] ?? '')), 0, 160) ?: null, ':p' => mb_substr(trim((string)($_POST['prefs'] ?? '')), 0, 255) ?: null]);
        if (isset($_POST['note']) && function_exists('custProfileTouch')) { custProfileTouch($tid, $m, null, ['note' => mb_substr(trim((string)$_POST['note']), 0, 255)]); }
        jsonSuccess('Guest saved.', guestProfile($tid, $m));
    }
    if ($action === 'today') {
        $rows = db_all('SELECT DISTINCT RIGHT(customer_mobile, 10) m FROM ' . tbl('orders') . " WHERE tenant_id = :t AND created_at >= :d AND customer_mobile IS NOT NULL AND customer_mobile <> '' AND status <> 'cancelled' LIMIT 50",
            [':t' => $tid, ':d' => businessDayStart()]);
        $out = [];
        foreach ($rows as $r) {
            $p = guestProfile($tid, $r['m']);
            if ($p && !empty($p['known']) && ($p['visits'] >= 3 || $p['vip'] || $p['occasion'])) { $out[] = $p; }
        }
        usort($out, fn($a, $b) => [$b['vip'], $b['visits']] <=> [$a['vip'], $a['visits']]);
        jsonSuccess('', ['rows' => $out]);
    }
    jsonError('Unknown action.', 404);
} catch (Throwable $e) {
    error_log('api/guest.php: ' . $e->getMessage());
    jsonError('Something went wrong. Please try again.', 500);
}
