<?php
/**
 * Admin › Custom domains (v1.21, feature 82).
 * Restaurants add their own domain and DNS records; when the DNS check passes the
 * domain shows "verified". Add it to the web server (vhost / alias + SSL), then Activate.
 */
require_once dirname(__DIR__) . '/config/config.php';
requireAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    if (!isSuperAdmin()) { http_response_code(403); die('Forbidden'); }
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    $d = $id ? db_one('SELECT * FROM ' . tbl('custom_domains') . ' WHERE id = :i', [':i' => $id]) : null;
    if ($action === 'ip') {
        $ips = array_filter(array_map('trim', explode(',', (string)($_POST['ip'] ?? ''))), fn($x) => filter_var($x, FILTER_VALIDATE_IP));
        setSetting('custom_domain_ip', implode(',', $ips));
        $mh = strtolower(trim((string)($_POST['main_host'] ?? '')));
        if ($mh === '' || preg_match('/^[a-z0-9.-]+$/', $mh)) { setSetting('main_host', $mh); }
    } elseif ($d && $action === 'check') {
        $r = siteCheckDomain($d);
        $st = $d['status'] === 'active' ? 'active' : ($r['ok'] ? 'verified' : 'pending');
        db_update('custom_domains', ['status' => $st, 'checked_at' => date('Y-m-d H:i:s'), 'check_note' => mb_substr($r['note'], 0, 255)], ['id' => $d['id']]);
    } elseif ($d && $action === 'activate') {
        db_update('custom_domains', ['status' => 'active', 'check_note' => 'Activated by admin'], ['id' => $d['id']]);
        logActivity('super_admin', $_SESSION['admin_id'] ?? null, 'Custom domain activated: ' . $d['domain']);
        try {
            $mob = bizOwnerMobile((int)$d['tenant_id']);
            if ($mob !== '') { sendWhatsApp($mob, "🌐 Your website is now live on https://" . $d['domain'] . "\nShare it with your customers!", null, (int)$d['tenant_id'], 'domain_live', true); }
        } catch (Throwable $e) { }
    } elseif ($d && $action === 'suspend') {
        db_update('custom_domains', ['status' => 'failed', 'check_note' => mb_substr('Stopped by admin: ' . trim((string)($_POST['note'] ?? '')), 0, 255)], ['id' => $d['id']]);
        logActivity('super_admin', $_SESSION['admin_id'] ?? null, 'Custom domain stopped: ' . $d['domain']);
    } elseif ($d && $action === 'delete') {
        db_query('DELETE FROM ' . tbl('custom_domains') . ' WHERE id = :i', [':i' => $d['id']]);
        logActivity('super_admin', $_SESSION['admin_id'] ?? null, 'Custom domain removed: ' . $d['domain']);
    }
    redirect(BASE_URL . '/admin/domains.php');
}

$rows = db_all('SELECT d.*, t.restaurant_name, t.slug FROM ' . tbl('custom_domains') . ' d JOIN ' . tbl('tenants') . ' t ON t.id = d.tenant_id ORDER BY FIELD(d.status, \'verified\', \'pending\', \'active\', \'failed\'), d.id DESC');
$pageTitle = 'Custom Domains';
$activeNav = 'domains';
require __DIR__ . '/_header.php';
$host = siteMainHost();
?>
<div class="d-flex justify-content-between align-items-center mb-3"><h5 class="mb-0">Restaurant custom domains</h5></div>
<div class="alert alert-light border small">
  <b>How it works:</b> the restaurant adds its domain and DNS records (TXT <code>_akmenu.&lt;domain&gt;</code> + CNAME to <code><?= e($host) ?></code> or an A record to this server's IP).
  When the check passes it shows <span class="badge bg-info text-dark">verified</span>. Then add the domain to the web server (cPanel: <i>Aliases / Parked domain</i> pointing to this site's folder, or an Apache/Nginx vhost alias) and issue SSL (AutoSSL / Let's Encrypt). Finally press <b>Activate</b> — visitors to that domain then see the restaurant's website.
</div>
<form method="post" class="card border-0 shadow-sm mb-3"><div class="card-body d-flex flex-wrap gap-2 align-items-end">
  <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="ip">
  <div><label class="form-label small mb-0">Main host (where domains CNAME to)</label><input name="main_host" class="form-control form-control-sm" value="<?= e((string)getSetting('main_host', '')) ?>" placeholder="<?= e($host) ?>"></div>
  <div><label class="form-label small mb-0">Server IP(s) for A records (comma separated)</label><input name="ip" class="form-control form-control-sm" value="<?= e((string)getSetting('custom_domain_ip', '')) ?>" placeholder="e.g. 203.0.113.10"></div>
  <button class="btn btn-sm btn-primary">Save</button>
</div></form>
<div class="card border-0 shadow-sm"><div class="card-body">
  <div class="table-responsive"><table class="table align-middle mb-0">
    <thead class="table-light"><tr><th>Domain</th><th>Restaurant</th><th>Status</th><th>Last check</th><th class="text-end">Actions</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r):
      $badge = ['pending' => 'warning text-dark', 'verified' => 'info text-dark', 'active' => 'success', 'failed' => 'danger'][$r['status']] ?? 'secondary'; ?>
      <tr>
        <td class="fw-semibold"><?= e($r['domain']) ?><div class="small text-muted">TXT _akmenu.<?= e($r['domain']) ?> = akmenu=<?= e($r['verify_token']) ?></div></td>
        <td><?= e($r['restaurant_name']) ?><div class="small"><a href="<?= e(BASE_URL . '/site/' . $r['slug']) ?>" target="_blank" rel="noopener">/site/<?= e($r['slug']) ?></a></div></td>
        <td><span class="badge bg-<?= $badge ?>"><?= e($r['status']) ?></span></td>
        <td class="small text-muted"><?= $r['checked_at'] ? e(date('d-m-Y H:i', strtotime($r['checked_at']))) : '—' ?><div><?= e((string)$r['check_note']) ?></div></td>
        <td class="text-end text-nowrap">
          <?php foreach ([['check', 'Check DNS', 'outline-secondary'], ['activate', 'Activate', 'success'], ['suspend', 'Stop', 'outline-warning'], ['delete', 'Delete', 'outline-danger']] as $b):
            if ($b[0] === 'activate' && $r['status'] === 'active') continue; if ($b[0] === 'suspend' && $r['status'] !== 'active') continue; ?>
            <form method="post" class="d-inline" <?= $b[0] === 'delete' ? 'onsubmit="return confirm(\'Delete this domain?\')"' : '' ?>><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="<?= $b[0] ?>"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-<?= $b[2] ?>"><?= $b[1] ?></button></form>
          <?php endforeach; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="5" class="text-muted small">No restaurant has added a domain yet.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div></div>
<?php require __DIR__ . '/_footer.php';
