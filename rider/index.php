<?php
/**
 * Delivery rider app (staff role 'rider'): assigned orders, call customer,
 * Google Maps directions, "Picked up" and "Delivered" (+ cash collected),
 * and live location sharing for the customer's tracking page.
 */
require_once dirname(__DIR__) . '/config/config.php';
requireStaff('rider');
$tid = (int)($_SESSION['staff_tenant_id'] ?? 0);
if (!planHasFeature($tid, 'delivery')) { staffFeatureLockedPage('delivery'); }
$tenant = db_one('SELECT restaurant_name, currency FROM ' . tbl('tenants') . ' WHERE id = :i', [':i' => $tid]) ?: [];
$name = (string)db_val('SELECT name FROM ' . tbl('staff') . ' WHERE id = :i', [':i' => (int)$_SESSION['staff_id']]);
?>
<!doctype html><html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><meta name="robots" content="noindex,nofollow">
<meta name="theme-color" content="#0f1729">
<meta name="csrf-token" content="<?= e(csrfToken()) ?>">
<link rel="manifest" href="<?= e(BASE_URL) ?>/app/manifest.php">
<title>Deliveries · <?= e($tenant['restaurant_name'] ?? '') ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<style>
body{background:#f2f4f7;font-family:system-ui,-apple-system,'Segoe UI',sans-serif;padding-bottom:30px}
.top{background:#0f1729;color:#fff;padding:12px 16px;position:sticky;top:0;z-index:5;display:flex;justify-content:space-between;align-items:center}
.card-o{background:#fff;border-radius:16px;box-shadow:0 1px 4px rgba(0,0,0,.06);padding:14px;margin:12px}
.card-o.done{opacity:.6}
.big-btn{min-height:50px;font-weight:700;border-radius:12px}
.loc{font-size:.8rem}
</style></head><body>
<div class="top">
  <div><i class="bi bi-scooter"></i> <b><?= e($name ?: 'Rider') ?></b><div class="small opacity-75"><?= e($tenant['restaurant_name'] ?? '') ?></div></div>
  <div class="text-end"><label class="form-check form-switch mb-0 small"><input class="form-check-input" type="checkbox" id="shareLoc"> Live location</label>
    <a href="<?= e(BASE_URL) ?>/staffhub/index.php" class="small text-white-50 me-2"><i class="bi bi-fingerprint"></i> Attendance</a>
    <a href="<?= e(BASE_URL) ?>/rider/logout.php" class="small text-white-50">Logout</a></div>
</div>
<div id="locMsg" class="loc text-center text-muted mt-2"></div>
<div id="list"><div class="text-center text-muted py-5">Loading…</div></div>

<script>
const B=<?= json_encode(BASE_URL) ?>, CSRF=document.querySelector('meta[name="csrf-token"]').content, CUR=<?= json_encode(($tenant['currency'] ?? '') ?: '₹', JSON_UNESCAPED_UNICODE) ?>;
const esc=s=>(s==null?'':String(s)).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const money=n=>CUR+Number(n||0).toFixed(2);
let known=new Set(), first=true;
function post(action,data){ data.csrf_token=CSRF; return fetch(B+'/api/delivery.php?action='+action,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded','X-CSRF-Token':CSRF},body:new URLSearchParams(data)}).then(r=>r.json()); }
function load(){
  fetch(B+'/api/delivery.php?action=my',{headers:{'X-Requested-With':'XMLHttpRequest'}}).then(r=>r.json()).then(res=>{
    if(!res||res.status!=='success'){ if(res&&res.message) document.getElementById('list').innerHTML='<div class="text-center text-danger py-5">'+esc(res.message)+'</div>'; return; }
    const os=res.data.orders;
    os.forEach(o=>{ if(!known.has(o.id)){ known.add(o.id); if(!first&&navigator.vibrate) navigator.vibrate([300,100,300]); } }); first=false;
    document.getElementById('list').innerHTML=os.length?os.map(o=>{
      const done=o.delivery_status==='delivered', paid=o.payment_status==='paid';
      return `<div class="card-o ${done?'done':''}">
        <div class="d-flex justify-content-between"><b>#${esc(o.order_no)}</b><span class="badge ${done?'bg-success':(o.delivery_status==='picked'?'bg-warning text-dark':'bg-info')}">${done?'Delivered':(o.delivery_status==='picked'?'On the way':'Ready to pick')}</span></div>
        ${o.scheduled_for?`<div class="small text-warning-emphasis"><i class="bi bi-alarm"></i> Deliver at ${esc(o.scheduled_for.slice(5,16))}</div>`:''}
        <div class="mt-1 fw-semibold">${esc(o.customer_name)}</div>
        <div class="small">${esc(o.address||'')}${o.landmark?', '+esc(o.landmark):''} ${o.distance_km?'<span class="text-muted">(~'+o.distance_km+' km)</span>':''}</div>
        <div class="small text-muted mt-1">${o.items.map(esc).join(' · ')}</div>
        <div class="fs-5 fw-bold mt-1">${money(o.total)} <span class="badge ${paid?'bg-success':'bg-danger'}">${paid?'PAID':'COLLECT CASH'}</span></div>
        ${done?'':`<div class="row g-2 mt-1">
          <div class="col-6"><a class="btn btn-outline-primary w-100 big-btn" href="tel:${esc(o.customer_mobile||'')}"><i class="bi bi-telephone"></i> Call</a></div>
          <div class="col-6"><a class="btn btn-outline-dark w-100 big-btn" target="_blank" href="${esc(o.map_url)}"><i class="bi bi-sign-turn-right"></i> Map</a></div>
          ${o.delivery_status!=='picked'?`<div class="col-12"><button class="btn btn-warning w-100 big-btn" onclick="setSt(${o.id},'picked')"><i class="bi bi-box-seam"></i> Picked up</button></div>`:''}
          <div class="col-12"><button class="btn btn-success w-100 big-btn" onclick="delivered(${o.id},${paid?1:0},${Number(o.total)})"><i class="bi bi-check2-circle"></i> Delivered</button></div></div>`}
      </div>`;
    }).join(''):'<div class="text-center text-muted py-5"><i class="bi bi-emoji-smile" style="font-size:2.5rem"></i><p>No deliveries assigned right now.</p></div>';
  }).catch(()=>{});
}
function setSt(id,st,cash){ post('rider_status',{order_id:id,status:st,cash_collected:cash?1:''}).then(r=>{ if(r.status!=='success') alert(r.message||'Failed'); load(); }); }
function delivered(id,paid,total){
  if(paid){ if(confirm('Mark as delivered?')) setSt(id,'delivered',0); return; }
  if(confirm('Collected '+money(total)+' cash from the customer?')) setSt(id,'delivered',1);
}
// ---- live location (only while the switch is on and orders are on the way) ----
let watchId=null, lastSent=0;
function startLoc(){
  if(!navigator.geolocation){ document.getElementById('locMsg').textContent='Location not supported'; return; }
  watchId=navigator.geolocation.watchPosition(p=>{
    document.getElementById('locMsg').textContent='Sharing location · ±'+Math.round(p.coords.accuracy)+' m';
    if(Date.now()-lastSent<20000) return; lastSent=Date.now();
    post('location',{lat:p.coords.latitude,lng:p.coords.longitude});
  },()=>{ document.getElementById('locMsg').textContent='Allow location permission to share live location'; },{enableHighAccuracy:true,maximumAge:10000});
}
const sw=document.getElementById('shareLoc');
sw.checked=localStorage.getItem('akRiderLoc')==='1';
sw.addEventListener('change',()=>{ localStorage.setItem('akRiderLoc',sw.checked?'1':'0'); if(sw.checked) startLoc(); else { if(watchId!=null) navigator.geolocation.clearWatch(watchId); watchId=null; document.getElementById('locMsg').textContent=''; } });
if(sw.checked) startLoc();
load(); setInterval(()=>{ if(!document.hidden) load(); },15000);
</script>
</body></html>
