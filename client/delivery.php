<?php
/**
 * Client — Delivery & takeaway: own delivery ordering from the QR/online menu
 * (address, distance-wise charge, minimum order, delivery area), takeaway
 * pre-order slots, cash-on-delivery OTP, rider assignment and order tracking.
 */
$pageTitle = 'Delivery & Takeaway';
$activeNav = 'delivery';
require __DIR__ . '/_header.php';
$tid = (int)currentTenantId();
if (!planHasFeature($tid, 'delivery')) { echo clientUpgradeCard('delivery'); require __DIR__ . '/_footer.php'; exit; }
$c = deliveryConfig($tid);
$riders = (int)db_val('SELECT COUNT(*) FROM ' . tbl('staff') . " WHERE tenant_id = :t AND role = 'rider' AND status = 1", [':t' => $tid]);
$onlinePay = tenantPaymentConfig($tid)['razorpay_enabled'];
$num = fn($v) => rtrim(rtrim(number_format((float)$v, 2, '.', ''), '0'), '.');
$tpl = db_val('SELECT tp.folder FROM ' . tbl('tenants') . ' t LEFT JOIN ' . tbl('templates') . ' tp ON tp.id = t.template_id WHERE t.id = :t', [':t' => $tid]);
?>
<ul class="nav nav-tabs mb-3">
  <li class="nav-item"><a class="nav-link active" data-bs-toggle="tab" href="#tBoard"><i class="bi bi-scooter"></i> Live orders</a></li>
  <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tSet"><i class="bi bi-sliders"></i> Settings</a></li>
</ul>
<div class="tab-content">
  <div class="tab-pane fade show active" id="tBoard">
    <?php if (!$c['enabled'] && !$c['takeaway']): ?>
      <div class="alert alert-warning small"><i class="bi bi-info-circle"></i> Delivery and takeaway pre-orders are <b>off</b>. Turn them on in <b>Settings</b> — customers will then see <b>Takeaway / Delivery</b> in the cart of your online menu link.</div>
    <?php endif; ?>
    <?php if ($tpl && $tpl !== 'modern'): ?>
      <div class="alert alert-info small"><i class="bi bi-palette"></i> Online ordering (cart) works with the <b>Modern</b> menu design. Change it in Design &amp; Branding to take delivery orders from your menu link.</div>
    <?php endif; ?>
    <?php if (!$riders): ?>
      <div class="alert alert-light border small"><i class="bi bi-person-plus"></i> Add your delivery boys in <a href="<?= e(BASE_URL) ?>/client/staff.php">Staff</a> with role <b>Delivery rider</b>. They log in from the Staff App → <b>Delivery</b>, see their orders, open Google Maps, share live location and press <b>Delivered</b>.</div>
    <?php endif; ?>
    <div class="d-flex gap-2 mb-2"><span class="text-muted small">Today's takeaway &amp; delivery orders · refreshes every 15s</span>
      <a class="btn btn-sm btn-outline-secondary ms-auto" href="<?= e(publicMenuUrl($tenant['slug'])) ?>" target="_blank"><i class="bi bi-box-arrow-up-right"></i> Order link</a></div>
    <div class="card border-0 shadow-sm"><div class="table-responsive"><table class="table align-middle mb-0">
      <thead class="table-light"><tr><th>Order</th><th>Customer / address</th><th>Items</th><th class="text-end">Total</th><th>Status</th><th>Rider</th><th></th></tr></thead>
      <tbody id="dRows"><tr><td colspan="7" class="text-center text-muted py-4">Loading…</td></tr></tbody></table></div></div>
  </div>

  <div class="tab-pane fade" id="tSet">
    <form id="dlForm" class="row g-3">
      <div class="col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-body">
        <h6><i class="bi bi-scooter"></i> Home delivery</h6>
        <label class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" name="enabled" value="1" <?= $c['enabled'] ? 'checked' : '' ?>> Accept delivery orders from my menu link</label>
        <div class="mb-2"><label class="form-label small mb-0">Restaurant location (for distance)</label>
          <div class="input-group input-group-sm"><input name="lat" id="fLat" class="form-control" placeholder="Latitude" value="<?= $c['lat'] ? e((string)$c['lat']) : '' ?>"><input name="lng" id="fLng" class="form-control" placeholder="Longitude" value="<?= $c['lng'] ? e((string)$c['lng']) : '' ?>">
            <button type="button" class="btn btn-outline-primary" onclick="DL.here()"><i class="bi bi-crosshair"></i> Use my location</button></div>
          <div class="form-text">Open this page at the restaurant and press "Use my location". Distance = straight line × 1.3 (road estimate).</div></div>
        <div class="row g-2">
          <div class="col-6"><label class="form-label small mb-0">Base delivery charge ₹</label><input name="base_charge" type="number" step="0.01" class="form-control form-control-sm" value="<?= e($num($c['base_charge'])) ?>"></div>
          <div class="col-6"><label class="form-label small mb-0">Free km (included)</label><input name="free_km" type="number" step="0.1" class="form-control form-control-sm" value="<?= e($num($c['free_km'])) ?>"></div>
          <div class="col-6"><label class="form-label small mb-0">₹ per extra km</label><input name="per_km" type="number" step="0.01" class="form-control form-control-sm" value="<?= e($num($c['per_km'])) ?>"></div>
          <div class="col-6"><label class="form-label small mb-0">Max delivery distance km (0 = any)</label><input name="max_km" type="number" step="0.1" class="form-control form-control-sm" value="<?= e($num($c['max_km'])) ?>"></div>
          <div class="col-6"><label class="form-label small mb-0">Minimum order ₹</label><input name="min_order" type="number" step="0.01" class="form-control form-control-sm" value="<?= e($num($c['min_order'])) ?>"></div>
          <div class="col-6"><label class="form-label small mb-0">Free delivery above ₹ (0 = never)</label><input name="free_above" type="number" step="0.01" class="form-control form-control-sm" value="<?= e($num($c['free_above'])) ?>"></div>
        </div>
        <div class="alert alert-light border small mt-2 mb-0" id="dlExample"></div>
      </div></div></div>
      <div class="col-lg-6"><div class="card border-0 shadow-sm mb-3"><div class="card-body">
        <h6><i class="bi bi-cash"></i> Cash on delivery</h6>
        <label class="form-check form-switch mb-1"><input class="form-check-input" type="checkbox" name="cod" value="1" <?= $c['cod'] ? 'checked' : '' ?>> Allow cash on delivery</label>
        <label class="form-check form-switch mb-1"><input class="form-check-input" type="checkbox" name="cod_otp" value="1" <?= $c['cod_otp'] ? 'checked' : '' ?>> Ask a WhatsApp OTP before COD orders (stops fake orders)</label>
        <div class="row g-2"><div class="col-6"><label class="form-label small mb-0">COD allowed up to ₹ (0 = no limit)</label><input name="cod_limit" type="number" step="0.01" class="form-control form-control-sm" value="<?= e($num($c['cod_limit'])) ?>"></div></div>
        <div class="form-text"><?= $onlinePay ? 'Online payment is ON — customers can also pay online.' : 'Online payment is OFF — set it up in Online Payment to accept prepaid orders.' ?></div>
      </div></div>
      <div class="card border-0 shadow-sm"><div class="card-body">
        <h6><i class="bi bi-alarm"></i> Takeaway &amp; pre-order time slots</h6>
        <label class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" name="takeaway" value="1" <?= $c['takeaway'] ? 'checked' : '' ?>> Accept takeaway (pickup) orders from my menu link</label>
        <div class="row g-2">
          <div class="col-4"><label class="form-label small mb-0">Slot every (min)</label><input name="slot_minutes" type="number" class="form-control form-control-sm" value="<?= (int)$c['slot_minutes'] ?>"></div>
          <div class="col-4"><label class="form-label small mb-0">Prep time (min)</label><input name="prep_minutes" type="number" class="form-control form-control-sm" value="<?= (int)$c['prep_minutes'] ?>"></div>
          <div class="col-4"><label class="form-label small mb-0">Days ahead</label><input name="days_ahead" type="number" min="0" max="30" class="form-control form-control-sm" value="<?= (int)$c['days_ahead'] ?>"></div>
        </div>
        <div class="form-text">Customers can choose "As soon as possible" or a later slot within your opening hours (Settings → timings).</div>
      </div></div></div>
      <div class="col-12"><button class="btn btn-primary"><i class="bi bi-check2"></i> Save delivery settings</button></div>
    </form>
  </div>
</div>
<?php
$pageScript = <<<'JS'
<script>
(function(){
const B=AK.base, esc=s=>(s==null?'':String(s)).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const money=n=>'₹'+Number(n||0).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});
const DS={pending:['secondary','Waiting'],assigned:['info','Rider assigned'],picked:['warning','Out for delivery'],delivered:['success','Delivered']};
let RIDERS=[];
function load(){
  AK.get(B+'/api/delivery.php?action=board').then(res=>{
    if(!res||res.status!=='success'){ return; }
    RIDERS=res.data.riders;
    const rows=res.data.orders;
    document.getElementById('dRows').innerHTML=rows.length?rows.map(o=>{
      const ds=DS[o.delivery_status]||null;
      const agg=['zomato','swiggy'].includes(o.source);
      const riderSel=agg?`<span class="badge bg-danger">${esc(o.source.toUpperCase())}</span>`:o.order_type==='delivery'?`<select class="form-select form-select-sm" style="min-width:130px" onchange="DL.assign(${o.id},this.value)"><option value="0">— assign —</option>${RIDERS.map(r=>`<option value="${r.id}" ${r.id==o.rider_id?'selected':''}>${esc(r.name)}</option>`).join('')}</select>`:'<span class="text-muted small">pickup</span>';
      return `<tr><td><b>#${esc(o.order_no)}</b><div class="small"><span class="badge bg-${o.order_type==='delivery'?'primary':'dark'}">${o.order_type==='delivery'?'Delivery':'Takeaway'}</span> ${o.scheduled_for?'<span class="badge bg-warning text-dark"><i class="bi bi-alarm"></i> '+esc(o.scheduled_for.slice(5,16))+'</span>':''}</div><div class="small text-muted">${esc(o.created_at.slice(11,16))}</div></td>
        <td>${esc(o.customer_name)} <a href="tel:${esc(o.customer_mobile||'')}" class="small">${esc(o.customer_mobile||'')}</a>${o.address?`<div class="small">${esc(o.address)}${o.landmark?', '+esc(o.landmark):''} ${o.distance_km?'<span class="text-muted">('+o.distance_km+' km)</span>':''} <a href="${esc(o.map_url)}" target="_blank"><i class="bi bi-geo-alt"></i> map</a></div>`:''}</td>
        <td class="small">${o.items.map(esc).join('<br>')}</td>
        <td class="text-end"><b>${money(o.total)}</b><div class="small ${o.payment_status==='paid'?'text-success':'text-danger'}">${o.payment_status==='paid'?'PAID':(+o.cod?'COD':'unpaid')}</div></td>
        <td><span class="badge bg-light text-dark border">${esc(o.status)}</span>${ds?`<div><span class="badge bg-${ds[0]}">${ds[1]}</span></div>`:''}</td>
        <td>${riderSel}</td>
        <td class="text-nowrap">${o.track_token?`<button class="btn btn-sm btn-outline-secondary" title="Copy tracking link" onclick="DL.copy('${esc(o.track_token)}')"><i class="bi bi-link-45deg"></i></button>`:''}
          ${o.order_type==='delivery'&&!agg&&o.delivery_status!=='delivered'?`<button class="btn btn-sm btn-outline-success" title="Mark delivered" onclick="DL.st(${o.id},'delivered')"><i class="bi bi-check2-all"></i></button>`:''}</td></tr>`;
    }).join(''):'<tr><td colspan="7" class="text-center text-muted py-4">No takeaway / delivery orders today</td></tr>';
  });
}
function example(){
  const f=document.getElementById('dlForm'), g=n=>+f.elements[n].value||0;
  const km=5, ch=g('base_charge')+(g('per_km')>0&&km>g('free_km')?Math.ceil(km-g('free_km'))*g('per_km'):0);
  document.getElementById('dlExample').innerHTML=`Example: a customer <b>${km} km</b> away pays <b>${money(ch)}</b> delivery`+(g('free_above')>0?`, free on orders above ${money(g('free_above'))}`:'')+(g('max_km')>0?`. Orders beyond ${g('max_km')} km are refused.`:'.');
}
window.DL={
  here(){
    if(!navigator.geolocation){ AK.toast('error','Location not supported in this browser'); return; }
    navigator.geolocation.getCurrentPosition(p=>{ fLat.value=p.coords.latitude.toFixed(6); fLng.value=p.coords.longitude.toFixed(6); AK.toast('success','Location captured — press Save'); },()=>AK.toast('error','Allow location permission and try again'),{enableHighAccuracy:true,timeout:15000});
  },
  assign(id,rid){ AK.post(B+'/api/delivery.php?action=assign',{order_id:id,rider_id:rid}).then(res=>AK.handle(res,load)); },
  st(id,s){ AK.post(B+'/api/delivery.php?action=set_status',{order_id:id,status:s}).then(res=>AK.handle(res,()=>{ if(s==='delivered') AK.post(B+'/api/order.php?action=status',{order_id:id,status:'completed'}).then(load); else load(); })); },
  copy(tok){ const u=B+'/r/track.php?t='+tok; (navigator.clipboard?navigator.clipboard.writeText(u):Promise.reject()).then(()=>AK.toast('success','Tracking link copied')).catch(()=>prompt('Tracking link',u)); }
};
document.getElementById('dlForm').addEventListener('submit',function(e){
  e.preventDefault(); const fd=new FormData(this);
  AK.post(B+'/api/delivery.php?action=settings_save',fd).then(res=>AK.handle(res,()=>setTimeout(()=>location.reload(),600)));
});
document.getElementById('dlForm').addEventListener('input',example); example();
load(); setInterval(()=>{ if(!document.hidden) load(); },15000);
})();
</script>
JS;
require __DIR__ . '/_footer.php';
