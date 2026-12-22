<?php
/**
 * v1.22 conversion tracking — the owner's browser confirms that queued events
 * (purchase) were handed to the analytics tags, so they are not sent again.
 * POST ids=1,2&csrf_token=… (sent with navigator.sendBeacon). Owner session only.
 */
require_once dirname(__DIR__) . '/config/config.php';
header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isClient() || !empty($_SESSION['impersonated_by'])) { jsonError('Not allowed.', 403); }
csrfCheck();
$ids = array_slice(array_filter(array_map('intval', explode(',', (string)($_POST['ids'] ?? '')))), 0, 10);
$n = 0;
foreach ($ids as $id) {
    $n += db_query('UPDATE ' . tbl('conversions') . ' SET fired_at = :f WHERE id = :i AND tenant_id = :t AND fired_at IS NULL',
        [':f' => date('Y-m-d H:i:s'), ':i' => $id, ':t' => (int)$_SESSION['tenant_id']])->rowCount();
}
jsonSuccess('ok', ['marked' => $n]);
