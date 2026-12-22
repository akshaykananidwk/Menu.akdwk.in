<?php
/**
 * Owner approval page (v1.21, feature 77) — opened from the WhatsApp link.
 * /r/approve.php?t={token}  →  Approve / Reject. The 32-character token is the key
 * (only the owner's phone receives it); the request expires after 24 hours.
 */
require_once dirname(__DIR__) . '/config/config.php';
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');

$token = (string)($_POST['t'] ?? $_GET['t'] ?? '');
$r = preg_match('/^[a-f0-9]{32}$/', $token) ? db_one('SELECT a.*, o.order_no, o.total order_total, t.restaurant_name FROM ' . tbl('approvals') . ' a
        LEFT JOIN ' . tbl('orders') . ' o ON o.id = a.order_id JOIN ' . tbl('tenants') . ' t ON t.id = a.tenant_id WHERE a.token = :k', [':k' => $token]) : null;
$msg = ''; $ok = null;
if ($r && $_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['do'] ?? '', ['approve', 'reject'], true)) {
    $approve = $_POST['do'] === 'approve';
    $msg = apprDecide($r, $approve, 'whatsapp');
    $ok = $approve && str_starts_with($msg, 'Approved');
    $r = db_one('SELECT a.*, o.order_no, o.total order_total, t.restaurant_name FROM ' . tbl('approvals') . ' a LEFT JOIN ' . tbl('orders') . ' o ON o.id = a.order_id JOIN ' . tbl('tenants') . ' t ON t.id = a.tenant_id WHERE a.id = :i', [':i' => $r['id']]);
    try { logActivity('client', (int)$r['tenant_id'], 'Approval #' . $r['id'] . ' ' . ($approve ? 'approved' : 'rejected') . ' from WhatsApp link'); } catch (Throwable $e) { }
}
$expired = $r && $r['status'] === 'pending' && strtotime($r['created_at']) < time() - 86400;
?>
<!doctype html><html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title>Approval request</title>
<style>
body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:#f3f4f6;color:#111827}
.box{max-width:440px;margin:30px auto;background:#fff;border-radius:18px;box-shadow:0 8px 30px rgba(0,0,0,.08);padding:24px}
h1{font-size:1.25rem;margin:0 0 4px}.muted{color:#6b7280;font-size:.9rem}
.row{display:flex;justify-content:space-between;padding:9px 0;border-bottom:1px solid #f0f0f0}.row b{text-align:right}
.big{font-size:1.8rem;font-weight:800;margin:12px 0}
.btns{display:flex;gap:10px;margin-top:20px}.btns button{flex:1;border:0;border-radius:12px;padding:15px;font-size:1.05rem;font-weight:700;cursor:pointer}
.ap{background:#16a34a;color:#fff}.rj{background:#fee2e2;color:#b91c1c}
.note{border-radius:12px;padding:12px 14px;margin-top:14px;font-weight:600}.g{background:#dcfce7;color:#166534}.r{background:#fee2e2;color:#991b1b}.y{background:#fef3c7;color:#92400e}
</style></head><body>
<div class="box">
<?php if (!$r): ?>
  <h1>Link not valid</h1><p class="muted">This approval link is wrong or was removed.</p>
<?php else: ?>
  <div class="muted"><?= e($r['restaurant_name']) ?></div>
  <h1>🔐 <?= e(apprKinds()[$r['kind']] ?? $r['kind']) ?></h1>
  <div class="big"><?= e(money((float)$r['amount'])) ?></div>
  <div class="row"><span>Asked by</span><b><?= e($r['by_name'] ?: 'Staff') ?></b></div>
  <?php if ($r['order_no']): ?><div class="row"><span>Order</span><b>#<?= e($r['order_no']) ?> · <?= e(money((float)$r['order_total'])) ?></b></div><?php endif; ?>
  <?php if ($r['detail']): ?><div class="row"><span>Details</span><b><?= e($r['detail']) ?></b></div><?php endif; ?>
  <?php if ($r['reason']): ?><div class="row"><span>Reason</span><b><?= e($r['reason']) ?></b></div><?php endif; ?>
  <div class="row"><span>Time</span><b><?= e(date('d M, h:i A', strtotime($r['created_at']))) ?></b></div>
  <?php if ($msg !== ''): ?><div class="note <?= $ok ? 'g' : ($r['status'] === 'rejected' ? 'r' : 'y') ?>"><?= e($msg) ?></div><?php endif; ?>
  <?php if ($r['status'] === 'pending' && !$expired): ?>
    <form method="post" class="btns" onsubmit="this.querySelectorAll('button').forEach(b=>b.disabled=true)">
      <input type="hidden" name="t" value="<?= e($token) ?>">
      <button class="rj" name="do" value="reject">✕ Reject</button>
      <button class="ap" name="do" value="approve">✓ Approve</button>
    </form>
  <?php elseif ($msg === ''): ?>
    <div class="note <?= in_array($r['status'], ['approved', 'used'], true) ? 'g' : ($r['status'] === 'rejected' ? 'r' : 'y') ?>">
      <?= $expired || $r['status'] === 'expired' ? 'This request has expired (24 hours).' : 'Already ' . e($r['status']) . ($r['decided_at'] ? ' · ' . e(date('d M, h:i A', strtotime($r['decided_at']))) : '') . '.' ?></div>
  <?php endif; ?>
<?php endif; ?>
</div>
</body></html>
