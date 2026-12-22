<?php
/**
 * Admin › Homepage Proof (v1.22).
 * The home page hero shows real restaurants (logo / photo + one-line quote) and a
 * link to a live demo menu. Only entries marked "owner gave permission" are shown.
 * The old counters ("Restaurants live", "Menus scanned") are behind a switch, off by default.
 */
require_once dirname(__DIR__) . '/config/config.php';
requireAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    if (!isSuperAdmin()) { http_response_code(403); die('Forbidden'); }
    $a = $_POST['do'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    $s = fn($k, $n) => mb_substr(trim((string)($_POST[$k] ?? '')), 0, $n);
    if ($a === 'settings') {
        setSetting('home_show_counters', !empty($_POST['home_show_counters']) ? '1' : '0');
        $slug = preg_replace('/[^A-Za-z0-9\-]/', '', (string)($_POST['demo_menu_slug'] ?? ''));
        setSetting('demo_menu_slug', $slug !== '' && db_val('SELECT id FROM ' . tbl('tenants') . " WHERE slug = :s AND status = 'active'", [':s' => $slug]) ? $slug : '');
        flash('success', 'Homepage settings saved.');
    } elseif ($a === 'save') {
        $row = [
            'restaurant_name' => $s('restaurant_name', 120), 'city' => $s('city', 80) ?: null,
            'person_name' => $s('person_name', 80) ?: null, 'person_role' => $s('person_role', 60) ?: null,
            'quote' => $s('quote', 160), 'permission_note' => $s('permission_note', 255) ?: null,
            'permission_confirmed' => !empty($_POST['permission_confirmed']) ? 1 : 0,
            'sort_order' => (int)($_POST['sort_order'] ?? 0), 'status' => !empty($_POST['status']) ? 1 : 0,
            'tenant_id' => (int)($_POST['tenant_id'] ?? 0) ?: null,
        ];
        if ($row['tenant_id'] && !db_val('SELECT id FROM ' . tbl('tenants') . ' WHERE id = :i', [':i' => $row['tenant_id']])) { $row['tenant_id'] = null; }
        if ($row['restaurant_name'] === '' || $row['quote'] === '') {
            flash('error', 'Restaurant name and quote are required.');
        } else {
            if (!empty($_FILES['photo']['tmp_name'])) {
                $p = uploadImage($_FILES['photo'], 'proof', 3 * 1024 * 1024);
                if ($p && !str_ends_with($p, '.pdf')) { $row['photo'] = $p; } else { flash('error', 'Photo must be JPG / PNG / WebP under 3 MB.'); }
            }
            if (!empty($_POST['remove_photo'])) { $row['photo'] = null; }
            if ($id) { db_update('home_proofs', $row, ['id' => $id]); } else { db_insert('home_proofs', $row); }
            logActivity('super_admin', $_SESSION['admin_id'] ?? null, 'Homepage proof saved: ' . $row['restaurant_name']);
            flash('success', $row['permission_confirmed'] ? 'Saved.' : 'Saved — it will show on the home page only after you tick "owner gave permission".');
        }
    } elseif ($a === 'delete' && $id) {
        db_query('DELETE FROM ' . tbl('home_proofs') . ' WHERE id = :i', [':i' => $id]);
        flash('success', 'Deleted.');
    }
    redirect(BASE_URL . '/admin/proof.php');
}

$rows = [];
try { $rows = db_all('SELECT p.*, t.restaurant_name AS t_name, t.slug, t.logo FROM ' . tbl('home_proofs') . ' p LEFT JOIN ' . tbl('tenants') . ' t ON t.id = p.tenant_id ORDER BY p.sort_order, p.id'); } catch (Throwable $e) { }
$tenants = db_all('SELECT id, restaurant_name, slug, city FROM ' . tbl('tenants') . " WHERE status = 'active' ORDER BY restaurant_name LIMIT 1000");
$pageTitle = 'Homepage Proof';
$activeNav = 'proof';
require __DIR__ . '/_header.php';
$demo = (string)getSetting('demo_menu_slug', '');
$liveCount = (int)db_val('SELECT COUNT(*) FROM ' . tbl('tenants') . " WHERE status = 'active'");
$scans = 0; try { $scans = (int)db_val('SELECT COALESCE(SUM(views),0) FROM ' . tbl('menu_views')); } catch (Throwable $e) { }
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h5 class="mb-0">Homepage proof</h5>
  <a class="btn btn-sm btn-outline-secondary" href="<?= e(BASE_URL) ?>/" target="_blank"><i class="bi bi-box-arrow-up-right"></i> View home page</a>
</div>

<form method="post" class="card border-0 shadow-sm mb-3"><div class="card-body">
  <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="do" value="settings">
  <div class="row g-3 align-items-end">
    <div class="col-md-5"><label class="form-label">Live demo menu (link in the hero)</label>
      <select name="demo_menu_slug" class="form-select"><option value="">— no demo link —</option>
        <?php foreach ($tenants as $t): ?><option value="<?= e($t['slug']) ?>" <?= $demo === $t['slug'] ? 'selected' : '' ?>><?= e($t['restaurant_name'] . ($t['city'] ? ' · ' . $t['city'] : '')) ?></option><?php endforeach; ?>
      </select>
      <div class="form-text">Pick a real, complete menu (photos, prices). Visitors open it without signing up.</div></div>
    <div class="col-md-5"><div class="form-check form-switch">
      <input class="form-check-input" type="checkbox" name="home_show_counters" id="hc" value="1" <?= getSetting('home_show_counters', '0') === '1' ? 'checked' : '' ?>>
      <label class="form-check-label" for="hc">Show counters in the hero ("Restaurants live", "Menus scanned")</label></div>
      <div class="form-text">Off by default. When on, the real numbers are shown (now: <?= $liveCount ?> restaurants, <?= number_format($scans) ?> menu opens) — no rounding up.</div></div>
    <div class="col-md-2"><button class="btn btn-primary w-100">Save</button></div>
  </div>
</div></form>

<div class="alert alert-light border small"><i class="bi bi-shield-check"></i> Add only <b>real</b> restaurants and quotes, and only after the owner agreed to be shown on the website.
The home page shows up to <b>3</b> entries that are <b>Active</b> and have <b>owner gave permission</b> ticked. Keep the quote to one line (max 160 characters).</div>

<div class="row g-3">
  <div class="col-lg-5">
    <form method="post" enctype="multipart/form-data" class="card border-0 shadow-sm" id="pf"><div class="card-body">
      <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="do" value="save"><input type="hidden" name="id" id="pId" value="0">
      <h6 id="pTitle">Add a restaurant</h6>
      <div class="mb-2"><label class="form-label small mb-0">Link to a restaurant on the platform (optional — uses its logo and live menu)</label>
        <select name="tenant_id" id="pT" class="form-select form-select-sm"><option value="0">— not linked —</option>
          <?php foreach ($tenants as $t): ?><option value="<?= (int)$t['id'] ?>" data-name="<?= e($t['restaurant_name']) ?>" data-city="<?= e((string)$t['city']) ?>"><?= e($t['restaurant_name'] . ($t['city'] ? ' · ' . $t['city'] : '')) ?></option><?php endforeach; ?>
        </select></div>
      <div class="row g-2">
        <div class="col-7"><label class="form-label small mb-0">Restaurant name *</label><input name="restaurant_name" id="pN" class="form-control form-control-sm" maxlength="120" required></div>
        <div class="col-5"><label class="form-label small mb-0">City</label><input name="city" id="pC" class="form-control form-control-sm" maxlength="80"></div>
        <div class="col-7"><label class="form-label small mb-0">Person</label><input name="person_name" id="pP" class="form-control form-control-sm" maxlength="80" placeholder="e.g. Rameshbhai"></div>
        <div class="col-5"><label class="form-label small mb-0">Role</label><input name="person_role" id="pR" class="form-control form-control-sm" maxlength="60" placeholder="Owner"></div>
        <div class="col-12"><label class="form-label small mb-0">One-line quote * <span class="text-muted" id="qLen"></span></label><textarea name="quote" id="pQ" class="form-control form-control-sm" rows="2" maxlength="160" required placeholder="Their words, e.g. “Guests order from the table now — no more waiting for a waiter.”"></textarea></div>
        <div class="col-12"><label class="form-label small mb-0">Logo / photo (optional; square looks best)</label><input type="file" name="photo" accept="image/*" class="form-control form-control-sm">
          <div class="form-check small mt-1 d-none" id="rmWrap"><input class="form-check-input" type="checkbox" name="remove_photo" value="1" id="rmP"><label class="form-check-label" for="rmP">Remove current photo</label></div></div>
        <div class="col-12"><label class="form-label small mb-0">Permission note (how / when the owner agreed)</label><input name="permission_note" id="pPn" class="form-control form-control-sm" maxlength="255" placeholder="e.g. WhatsApp OK from owner on 20-12-2026"></div>
        <div class="col-6"><label class="form-label small mb-0">Order</label><input type="number" name="sort_order" id="pS" class="form-control form-control-sm" value="0"></div>
        <div class="col-6 d-flex align-items-end"><div class="form-check"><input class="form-check-input" type="checkbox" name="status" value="1" id="pA" checked><label class="form-check-label small" for="pA">Active</label></div></div>
        <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="permission_confirmed" value="1" id="pOk"><label class="form-check-label small fw-semibold" for="pOk">The owner gave permission to show their name, logo and quote on the website</label></div></div>
      </div>
      <div class="d-flex gap-2 mt-3"><button class="btn btn-primary btn-sm">Save</button><button type="button" class="btn btn-light btn-sm" onclick="location.reload()">New</button></div>
    </div></form>
  </div>
  <div class="col-lg-7">
    <div class="card border-0 shadow-sm"><div class="card-body">
      <?php if (!$rows): ?><div class="text-muted small">No entries yet. Until you add one, the hero shows only the demo menu link (if chosen).</div><?php endif; ?>
      <?php foreach ($rows as $r): $img = $r['photo'] ?: ($r['logo'] ?? ''); $shown = (int)$r['status'] && (int)$r['permission_confirmed']; ?>
      <div class="d-flex gap-3 align-items-start border-bottom py-2">
        <?php if ($img): ?><img src="<?= e(mediaUrl($img)) ?>" alt="" style="width:46px;height:46px;border-radius:50%;object-fit:cover"><?php else: ?><div style="width:46px;height:46px;border-radius:50%;background:#eef1f6;display:grid;place-items:center">🍽️</div><?php endif; ?>
        <div class="flex-grow-1">
          <div class="fw-semibold"><?= e($r['restaurant_name']) ?> <span class="text-muted small"><?= e((string)$r['city']) ?></span>
            <?= $shown ? '<span class="badge bg-success">on home page</span>' : '<span class="badge bg-secondary">' . ((int)$r['permission_confirmed'] ? 'inactive' : 'needs permission') . '</span>' ?></div>
          <div class="small">“<?= e($r['quote']) ?>”</div>
          <div class="small text-muted"><?= e(trim(($r['person_name'] ?? '') . ($r['person_role'] ? ', ' . $r['person_role'] : ''), ', ')) ?><?= $r['permission_note'] ? ' · ' . e($r['permission_note']) : '' ?></div>
        </div>
        <div class="text-nowrap">
          <button class="btn btn-sm btn-outline-primary" onclick='editP(<?= json_encode($r, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'><i class="bi bi-pencil"></i></button>
          <form method="post" class="d-inline" onsubmit="return confirm('Delete this entry?')"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form>
        </div>
      </div>
      <?php endforeach; ?>
    </div></div>
  </div>
</div>
<script>
(function(){
  var $=function(i){return document.getElementById(i);};
  $('pT').addEventListener('change',function(){ var o=this.selectedOptions[0]; if(+this.value&&!$('pN').value){ $('pN').value=o.dataset.name||''; $('pC').value=o.dataset.city||''; } });
  var q=$('pQ'); var upd=function(){ $('qLen').textContent=q.value.length+'/160'; }; q.addEventListener('input',upd); upd();
  window.editP=function(r){ $('pTitle').textContent='Edit '+r.restaurant_name; $('pId').value=r.id; $('pT').value=r.tenant_id||0; $('pN').value=r.restaurant_name; $('pC').value=r.city||'';
    $('pP').value=r.person_name||''; $('pR').value=r.person_role||''; q.value=r.quote; $('pPn').value=r.permission_note||''; $('pS').value=r.sort_order; $('pA').checked=+r.status===1;
    $('pOk').checked=+r.permission_confirmed===1; $('rmWrap').classList.toggle('d-none',!r.photo); upd(); window.scrollTo({top:0,behavior:'smooth'}); };
})();
</script>
<?php require __DIR__ . '/_footer.php';
