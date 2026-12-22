<?php
/**
 * Owner "Today" widget feed (v1.20) — read-only, protected by a secret key the owner
 * makes in Reports → Owner Widget. No login needed so phone widget apps
 * (KWGT, Widgy, iOS Shortcuts …) can read it.
 *   GET ?k=KEY                → JSON {sales, orders, open, same_time_yesterday, at}
 *   GET ?k=KEY&view=card      → small auto-refreshing page (add to home screen)
 */
require_once dirname(__DIR__) . '/config/config.php';
$k = (string)($_GET['k'] ?? '');
$ip = clientIp();
if (isLoginLocked('widget:' . $ip)) { http_response_code(429); exit; }
$tid = 0;
if (preg_match('/^[a-f0-9]{32}$/', $k)) {
    $tid = (int)db_val("SELECT tenant_id FROM " . tbl('tenant_settings') . " WHERE k = 'widget_key' AND v = :k", [':k' => $k]);
}
if (!$tid || !planHasFeature($tid, 'owner_widget')) {
    recordFailedLogin('widget:' . $ip);
    http_response_code(404);
    header('Content-Type: application/json'); echo json_encode(['status' => 'error', 'message' => 'Invalid link.']); exit;
}
$t = db_one('SELECT restaurant_name, currency FROM ' . tbl('tenants') . ' WHERE id = :t', [':t' => $tid]);
$d = widgetData($tid);
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
if (($_GET['view'] ?? '') !== 'card') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['status' => 'success', 'restaurant' => $t['restaurant_name']] + $d + ['sales_text' => money($d['sales'])]); exit;
}
$chg = $d['same_time_yesterday'] > 0 ? round(($d['sales'] - $d['same_time_yesterday']) / $d['same_time_yesterday'] * 100) : null;
?><!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<meta http-equiv="refresh" content="120"><meta name="theme-color" content="#0f1729"><meta name="apple-mobile-web-app-capable" content="yes">
<title>Today · <?= e($t['restaurant_name']) ?></title>
<style>body{margin:0;font-family:system-ui;background:#0f1729;color:#fff;display:flex;min-height:100vh;align-items:center;justify-content:center}
.c{padding:22px;width:100%;max-width:420px}.n{opacity:.7;font-size:14px}.s{font-size:44px;font-weight:800;margin:6px 0}
.g{display:flex;gap:10px;margin-top:14px}.b{flex:1;background:rgba(255,255,255,.08);border-radius:14px;padding:12px;text-align:center}.b b{display:block;font-size:22px}
.up{color:#4ade80}.dn{color:#f87171}</style></head><body><div class="c">
<div class="n"><?= e($t['restaurant_name']) ?> · today</div>
<div class="s"><?= e(money($d['sales'])) ?></div>
<?php if ($chg !== null): ?><div class="<?= $chg >= 0 ? 'up' : 'dn' ?>"><?= $chg >= 0 ? '▲' : '▼' ?> <?= abs($chg) ?>% vs yesterday same time</div><?php endif; ?>
<div class="g"><div class="b"><b><?= (int)$d['orders'] ?></b>orders</div><div class="b"><b><?= (int)$d['open'] ?></b>running</div></div>
<div class="n" style="margin-top:14px">Updated <?= e($d['at']) ?> · refreshes every 2 min</div>
</div></body></html>
