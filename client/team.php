<?php
/**
 * Client — Team (v1.20): attendance, salary & advances, performance, tips,
 * permissions & tables, cancel/void report, shifts, daily checklist, staff meals.
 */
$pageTitle = 'Team';
$activeNav = 'team';
require __DIR__ . '/_header.php';
$tidp = (int)currentTenantId();
$tabs = ['att' => ['staff_attendance', 'bi-calendar-check', 'Attendance'], 'pay' => ['payroll', 'bi-wallet2', 'Salary & Advance'], 'perf' => ['staff_reports', 'bi-trophy', 'Performance'],
         'tips' => ['tips', 'bi-heart', 'Tips'], 'perm' => ['staff_perms', 'bi-shield-lock', 'Permissions & Tables'], 'void' => ['staff_reports', 'bi-x-octagon', 'Cancel / Void'],
         'shift' => ['shifts', 'bi-clock-history', 'Shifts'], 'check' => ['checklist', 'bi-list-check', 'Checklist'], 'meal' => ['staff_meals', 'bi-egg-fried', 'Staff Meals']];
$on = array_filter($tabs, fn($t) => planHasFeature($tidp, $t[0]));
if (!$on) { echo clientUpgradeCard('staff_attendance'); require __DIR__ . '/_footer.php'; exit; }
$first = array_key_first($on);
$hubUrl = BASE_URL . '/staffhub/index.php';
?>
<style>.tm-photo{width:44px;height:44px;object-fit:cover;border-radius:8px;cursor:pointer}.att-grid td,.att-grid th{padding:2px 4px;font-size:.75rem;text-align:center}
.att-grid .P{background:#d1f2dc}.att-grid .H{background:#fff3c4}.att-grid .A{background:#fadbd8}.att-grid .L{background:#dbe7fb}.sh-cell{min-width:92px;cursor:pointer;font-size:.78rem}.sh-cell:hover{background:#f3f6ff}
.cls-star{background:#d1f2dc}.cls-plowhorse{background:#fff3c4}.cls-puzzle{background:#dbe7fb}.cls-dog{background:#fadbd8}</style>
<div class="alert alert-light border small d-flex flex-wrap align-items-center gap-2">
  <i class="bi bi-phone"></i> Staff open <b><?= e($hubUrl) ?></b> (or the 👆 button in their app) to check in with selfie + location, tick the checklist and see their shifts.
  <button class="btn btn-sm btn-outline-secondary ms-auto" onclick="navigator.clipboard.writeText('<?= e($hubUrl) ?>');AK.toast('success','Link copied')"><i class="bi bi-clipboard"></i> Copy link</button>
</div>
<ul class="nav nav-pills flex-wrap gap-1 mb-3" id="tmTabs">
  <?php foreach ($on as $k => $t): ?><li class="nav-item"><a class="nav-link <?= $k === $first ? 'active' : '' ?>" href="#" data-tab="<?= $k ?>"><i class="bi <?= $t[1] ?>"></i> <?= e($t[2]) ?></a></li><?php endforeach; ?>
</ul>

<!-- ATTENDANCE -->
<div class="tm-pane" id="p-att">
  <div class="card border-0 shadow-sm mb-3"><div class="card-body">
    <div class="d-flex flex-wrap gap-2 align-items-center mb-2"><input type="date" id="attDate" class="form-control form-control-sm" style="max-width:170px">
      <button class="btn btn-sm btn-outline-secondary" onclick="TM.attSettings()"><i class="bi bi-geo-alt"></i> Location & rules</button>
      <span class="ms-auto small text-muted" id="attSum"></span></div>
    <div class="table-responsive"><table class="table align-middle mb-0"><thead class="table-light"><tr><th>Staff</th><th>Shift</th><th>In</th><th>Out</th><th>Status</th><th class="text-end">Mark</th></tr></thead><tbody id="attRows"></tbody></table></div>
  </div></div>
  <div class="card border-0 shadow-sm"><div class="card-body">
    <div class="d-flex gap-2 align-items-center mb-2"><h6 class="mb-0">Month view</h6><input type="month" id="attMonth" class="form-control form-control-sm" style="max-width:160px"><span class="small text-muted">P present · H half · L leave · A absent</span></div>
    <div class="table-responsive"><table class="table table-bordered att-grid mb-0" id="attGrid"></table></div>
  </div></div>
</div>

<!-- SALARY -->
<div class="tm-pane d-none" id="p-pay">
  <div class="d-flex flex-wrap gap-2 align-items-center mb-2"><input type="month" id="payMonth" class="form-control form-control-sm" style="max-width:160px">
    <button class="btn btn-sm btn-primary" onclick="TM.money()"><i class="bi bi-plus-lg"></i> Advance / Bonus / Deduction</button>
    <span class="small text-muted ms-auto">Set each person's salary in <b>Permissions &amp; Tables → Edit</b>.</span></div>
  <div class="card border-0 shadow-sm mb-3"><div class="table-responsive"><table class="table align-middle mb-0"><thead class="table-light"><tr><th>Staff</th><th>Salary</th><th class="text-center">Days</th><th class="text-end">Earned</th><th class="text-end">+Bonus</th><th class="text-end">−Adv/Ded/Meals</th><th class="text-end">Net pay</th><th class="text-end"></th></tr></thead><tbody id="payRows"></tbody></table></div></div>
  <div class="card border-0 shadow-sm"><div class="card-body"><h6>Advances, bonus &amp; deductions this month</h6><div class="table-responsive"><table class="table table-sm mb-0"><tbody id="moneyRows"></tbody></table></div></div></div>
</div>

<!-- PERFORMANCE -->
<div class="tm-pane d-none" id="p-perf">
  <div class="d-flex flex-wrap gap-2 mb-2"><input type="date" id="pfFrom" class="form-control form-control-sm" style="max-width:160px"><input type="date" id="pfTo" class="form-control form-control-sm" style="max-width:160px"><button class="btn btn-sm btn-outline-primary" onclick="TM.perf()">Show</button></div>
  <div class="card border-0 shadow-sm"><div class="table-responsive"><table class="table align-middle mb-0"><thead class="table-light"><tr><th>#</th><th>Staff</th><th class="text-end">Orders</th><th class="text-end">Sales</th><th class="text-end">Avg bill</th><th class="text-end">Items</th><th class="text-end">Sales / day</th><th class="text-end">Avg table time</th><th class="text-end">Cancelled</th><th class="text-end">Voids</th><th class="text-end">Tips</th></tr></thead><tbody id="perfRows"></tbody></table></div></div>
  <p class="small text-muted mt-2">Counts orders taken from the Waiter app (staff linked to the order). Days come from attendance.</p>
</div>

<!-- TIPS -->
<div class="tm-pane d-none" id="p-tips">
  <div class="d-flex flex-wrap gap-2 mb-2 align-items-center"><input type="date" id="tpFrom" class="form-control form-control-sm" style="max-width:160px"><input type="date" id="tpTo" class="form-control form-control-sm" style="max-width:160px">
    <select id="tpMethod" class="form-select form-select-sm" style="max-width:240px"><option value="days">Share by days worked</option><option value="equal">Share equally</option><option value="own">Each keeps own tips</option></select>
    <button class="btn btn-sm btn-outline-primary" onclick="TM.tips()">Show</button><button class="btn btn-sm btn-light" onclick="TM.tipAdd()"><i class="bi bi-plus"></i> Tip box entry</button></div>
  <div class="row g-3"><div class="col-lg-5"><div class="card border-0 shadow-sm"><div class="card-body"><h6>Unpaid tips: <span id="tpTotal"></span></h6><table class="table table-sm"><tbody id="tpSplit"></tbody></table>
    <button class="btn btn-success btn-sm" onclick="TM.tipPayout()"><i class="bi bi-cash"></i> Pay out &amp; close</button></div></div>
    <div class="card border-0 shadow-sm mt-3"><div class="card-body"><h6>Past payouts</h6><div id="tpPayouts" class="small"></div></div></div></div>
    <div class="col-lg-7"><div class="card border-0 shadow-sm"><div class="card-body"><h6>Tips received</h6><div class="table-responsive" style="max-height:480px"><table class="table table-sm"><tbody id="tpRows"></tbody></table></div></div></div></div></div>
  <p class="small text-muted mt-2">Tips are entered in <b>POS → Pay</b> (tip field) or by the waiter when collecting payment. They are not added to the bill or sales.</p>
</div>

<!-- PERMISSIONS -->
<div class="tm-pane d-none" id="p-perm">
  <div class="card border-0 shadow-sm"><div class="table-responsive"><table class="table align-middle mb-0"><thead class="table-light"><tr><th>Staff</th><th>Role</th><th>Salary</th><th>Permissions</th><th>Tables</th><th class="text-end"></th></tr></thead><tbody id="permRows"></tbody></table></div></div>
  <p class="small text-muted mt-2">Owner (this panel) and POS always have full rights. Discounts, item void and no-charge in POS are protected by the Manager PIN (POS settings).</p>
</div>

<!-- VOIDS -->
<div class="tm-pane d-none" id="p-void">
  <div class="d-flex flex-wrap gap-2 mb-2"><input type="date" id="vdFrom" class="form-control form-control-sm" style="max-width:160px"><input type="date" id="vdTo" class="form-control form-control-sm" style="max-width:160px"><button class="btn btn-sm btn-outline-primary" onclick="TM.voids()">Show</button><a class="btn btn-sm btn-light" id="vdCsv" href="#"><i class="bi bi-download"></i> Excel (CSV)</a></div>
  <div class="row g-3 mb-3" id="vdCards"></div>
  <div class="card border-0 shadow-sm"><div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead class="table-light"><tr><th>When</th><th>Order</th><th>What</th><th class="text-end">Amount</th><th>Reason</th><th>By</th></tr></thead><tbody id="vdRows"></tbody></table></div></div>
</div>

<!-- SHIFTS -->
<div class="tm-pane d-none" id="p-shift">
  <div class="d-flex flex-wrap gap-2 mb-2 align-items-center"><button class="btn btn-sm btn-light" onclick="TM.week(-7)"><i class="bi bi-chevron-left"></i></button><b id="shWeek"></b><button class="btn btn-sm btn-light" onclick="TM.week(7)"><i class="bi bi-chevron-right"></i></button>
    <button class="btn btn-sm btn-outline-secondary" onclick="TM.shCopy()"><i class="bi bi-files"></i> Copy last week</button>
    <button class="btn btn-sm btn-success" onclick="TM.shNotify()"><i class="bi bi-whatsapp"></i> Send week on WhatsApp</button>
    <label class="form-check form-switch small ms-auto mb-0"><input type="checkbox" class="form-check-input" id="shRemind" onchange="TM.shRemind()"> Remind each staff the evening before</label></div>
  <div class="card border-0 shadow-sm"><div class="table-responsive"><table class="table table-bordered mb-0"><thead class="table-light" id="shHead"></thead><tbody id="shBody"></tbody></table></div></div>
  <p class="small text-muted mt-2">Click a box to set or remove a shift. ✓ = sent on WhatsApp.</p>
</div>

<!-- CHECKLIST -->
<div class="tm-pane d-none" id="p-check">
  <div class="d-flex flex-wrap gap-2 mb-2"><input type="date" id="ckDate" class="form-control form-control-sm" style="max-width:170px"><button class="btn btn-sm btn-primary" onclick="TM.task()"><i class="bi bi-plus-lg"></i> Add task</button><span class="ms-auto small text-muted" id="ckSum"></span></div>
  <div class="card border-0 shadow-sm"><div class="table-responsive"><table class="table align-middle mb-0"><thead class="table-light"><tr><th>Task</th><th>By time</th><th>Who</th><th>Done</th><th>Photo</th><th class="text-end"></th></tr></thead><tbody id="ckRows"></tbody></table></div></div>
  <p class="small text-muted mt-2">Examples: "9 AM fridge temperature (photo)", "Clean washroom", "Check gas cylinder", "Count cash drawer".</p>
</div>

<!-- MEALS -->
<div class="tm-pane d-none" id="p-meal">
  <div class="d-flex flex-wrap gap-2 mb-2"><input type="month" id="mlMonth" class="form-control form-control-sm" style="max-width:160px"><button class="btn btn-sm btn-primary" onclick="TM.meal()"><i class="bi bi-plus-lg"></i> Add staff meal</button><span class="ms-auto fw-semibold" id="mlTotal"></span></div>
  <div class="row g-3"><div class="col-lg-4"><div class="card border-0 shadow-sm"><div class="card-body"><h6>By person</h6><table class="table table-sm mb-0"><tbody id="mlBy"></tbody></table></div></div></div>
    <div class="col-lg-8"><div class="card border-0 shadow-sm"><div class="table-responsive"><table class="table table-sm align-middle mb-0"><tbody id="mlRows"></tbody></table></div></div></div></div>
  <p class="small text-muted mt-2">Staff meal cost is shown separately in Profit &amp; Loss. Tick "cut from salary" to deduct it in that month's pay.</p>
</div>

<?php
$pageScript = <<<'JS'
<script>
(function(){
const B=AK.base, API=B+'/api/team.php?action=';
const esc=s=>(s==null?'':String(s)).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const money=n=>'₹'+Number(n||0).toLocaleString('en-IN',{maximumFractionDigits:2});
const today=new Date(Date.now()-new Date().getTimezoneOffset()*60000).toISOString().slice(0,10);
const tm=s=>s?new Date(s.replace(' ','T')).toLocaleTimeString([], {hour:'2-digit',minute:'2-digit'}):'';
const $=id=>document.getElementById(id);
const ok=r=>{ if(r&&r.status==='success') return true; AK.toast('error',(r&&r.message)||'Error'); return false; };
let S={staff:[],tables:[],perm_labels:{},att:{}}, weekFrom=null;
const ROLES={waiter:'Waiter',kitchen:'Kitchen',reception:'Reception',rider:'Rider'};
const DOW=['Sun','Mon','Tue','Wed','Thu','Fri','Sat'];
function iso(d){ return new Date(d.getTime()-d.getTimezoneOffset()*60000).toISOString().slice(0,10); }
function monday(d){ const x=new Date(d); const k=(x.getDay()+6)%7; x.setDate(x.getDate()-k); return iso(x); }
function fill(){ $('attDate')&&($('attDate').value=today); const m=today.slice(0,7); ['attMonth','payMonth','mlMonth'].forEach(i=>$(i)&&($(i).value=m));
  [['pfFrom','pfTo'],['tpFrom','tpTo'],['vdFrom','vdTo']].forEach(([a,b])=>{ if($(a)){ $(a).value=m+'-01'; $(b).value=today; } }); $('ckDate')&&($('ckDate').value=today); weekFrom=monday(new Date()); }
function staffOpts(all){ return (all?'<option value="0">— All / not one person —</option>':'')+S.staff.filter(s=>+s.status===1).map(s=>'<option value="'+s.id+'">'+esc(s.name)+' ('+esc(ROLES[s.role]||s.role)+')</option>').join(''); }
function boot(){ return AK.get(API+'staff').then(r=>{ if(!ok(r)) return; S=r.data; }); }

const TM=window.TM={
  // ---------- attendance
  att(){ AK.get(API+'att_day&date='+$('attDate').value).then(r=>{ if(!ok(r)) return; let p=0,n=0;
    $('attRows').innerHTML=r.data.rows.map(x=>{ const a=x.att; n++; if(a&&(a.status==='present'||a.status==='half')) p++;
      const ph=(u,t)=>u?'<img src="'+esc(u)+'" class="tm-photo me-1" onclick="window.open(this.src)" title="'+t+'">':'';
      const inC=a&&a.in_at?ph(a.in_photo,'in')+'<b>'+tm(a.in_at)+'</b>'+(x.late_min?' <span class="badge bg-warning text-dark">'+x.late_min+'m late</span>':'')+(a.in_dist_m!=null?'<div class="small text-muted">'+(a.in_map?'<a href="'+esc(a.in_map)+'" target="_blank" rel="noopener">'+a.in_dist_m+' m away</a>':a.in_dist_m+' m')+'</div>':''):'—';
      const outC=a&&a.out_at?ph(a.out_photo,'out')+'<b>'+tm(a.out_at)+'</b>'+(a.out_dist_m!=null?'<div class="small text-muted">'+a.out_dist_m+' m</div>':''):'—';
      const st=a?({present:'success',half:'warning',absent:'danger',leave:'info'}[a.status]||'secondary'):'secondary';
      const btn=(s,l,c)=>'<button class="btn btn-sm btn-outline-'+c+' py-0" onclick="TM.mark('+x.staff_id+',\''+s+'\')">'+l+'</button>';
      return '<tr><td><b>'+esc(x.name)+'</b><div class="small text-muted">'+esc(ROLES[x.role]||x.role)+'</div></td><td class="small">'+(x.shift?x.shift.start_time.slice(0,5)+'–'+x.shift.end_time.slice(0,5):'—')+'</td><td>'+inC+'</td><td>'+outC+'</td><td><span class="badge bg-'+st+'">'+(a?esc(a.status):'not marked')+'</span>'+(a&&a.marked_by==='owner'?' <span class="small text-muted">by owner</span>':'')+(a&&a.note?'<div class="small text-muted">'+esc(a.note)+'</div>':'')+'</td>'
        +'<td class="text-end text-nowrap">'+btn('present','P','success')+' '+btn('half','½','warning')+' '+btn('leave','L','info')+' '+btn('absent','A','danger')+' <button class="btn btn-sm btn-light py-0" onclick="TM.markTime('+x.staff_id+')" title="Set time"><i class="bi bi-clock"></i></button></td></tr>'; }).join('')||'<tr><td colspan="6" class="text-muted text-center py-3">No staff yet. Add staff in Staff page.</td></tr>';
    $('attSum').textContent=p+' of '+n+' present'; }); TM.attMonth(); },
  mark(id,st){ AK.post(API+'att_mark',{staff_id:id,date:$('attDate').value,status:st}).then(r=>{ if(ok(r)) TM.att(); }); },
  markTime(id){ Swal.fire({title:'Set in / out time',html:'<input type="time" id="swIn" class="form-control mb-2"><input type="time" id="swOut" class="form-control mb-2"><input id="swNote" class="form-control" placeholder="Note">',showCancelButton:true,
    preConfirm:()=>({staff_id:id,date:$('attDate').value,status:'present',in:document.getElementById('swIn').value,out:document.getElementById('swOut').value,note:document.getElementById('swNote').value})}).then(r=>{ if(r.isConfirmed) AK.post(API+'att_mark',r.value).then(x=>{ if(ok(x)) TM.att(); }); }); },
  attMonth(){ AK.get(API+'att_month&month='+$('attMonth').value).then(r=>{ if(!ok(r)) return; const D=r.data.days, L={present:'P',half:'H',leave:'L',absent:'A'};
    let h='<thead><tr><th class="text-start">Staff</th>'; for(let d=1;d<=D;d++) h+='<th>'+d+'</th>'; h+='<th>P</th></tr></thead><tbody>';
    r.data.rows.forEach(x=>{ let c=0; h+='<tr><td class="text-start text-nowrap">'+esc(x.name)+'</td>'; for(let d=1;d<=D;d++){ const s=x.days[d]; const l=s?L[s]:''; if(s==='present') c++; if(s==='half') c+=.5; h+='<td class="'+l+'">'+l+'</td>'; } h+='<td><b>'+c+'</b></td></tr>'; });
    $('attGrid').innerHTML=h+'</tbody>'; }); },
  attSettings(){ const a=S.att; Swal.fire({title:'Attendance location',html:'<p class="small text-muted">Stand inside the restaurant and press "Use my location".</p><div class="row g-1"><div class="col"><input id="aLat" class="form-control" placeholder="Latitude" value="'+(a.lat||'')+'"></div><div class="col"><input id="aLng" class="form-control" placeholder="Longitude" value="'+(a.lng||'')+'"></div></div>'
      +'<button type="button" class="btn btn-sm btn-light my-2" id="aLoc"><i class="bi bi-crosshair"></i> Use my location</button><label class="form-label small d-block text-start">Allowed distance (metres)</label><input id="aRad" type="number" class="form-control mb-2" value="'+a.radius+'">'
      +'<label class="form-check text-start"><input type="checkbox" class="form-check-input" id="aStrict" '+(a.strict?'checked':'')+'> Block check-in from outside this distance</label><label class="form-check text-start"><input type="checkbox" class="form-check-input" id="aSelfie" '+(a.selfie?'checked':'')+'> Selfie required</label>',
    didOpen:()=>{ document.getElementById('aLoc').onclick=()=>navigator.geolocation&&navigator.geolocation.getCurrentPosition(p=>{ document.getElementById('aLat').value=p.coords.latitude.toFixed(6); document.getElementById('aLng').value=p.coords.longitude.toFixed(6); },()=>AK.toast('error','Allow location in the browser')); },
    showCancelButton:true, preConfirm:()=>({lat:document.getElementById('aLat').value,lng:document.getElementById('aLng').value,radius:document.getElementById('aRad').value,strict:document.getElementById('aStrict').checked?1:'',selfie:document.getElementById('aSelfie').checked?1:''})})
    .then(r=>{ if(r.isConfirmed) AK.post(API+'att_settings',r.value).then(x=>{ if(ok(x)){ AK.toast('success',x.message); boot(); } }); }); },
  // ---------- salary
  pay(){ const m=$('payMonth').value; AK.get(API+'payroll&month='+m).then(r=>{ if(!ok(r)) return;
    $('payRows').innerHTML=r.data.rows.map(x=>{ const minus=(+x.advance||0)+(+x.deduction||0)+(+x.meals||0);
      return '<tr><td><b>'+esc(x.name)+'</b></td><td class="small">'+(x.paid?'':(x.salary_amount?money(x.salary_amount)+(x.salary_type==='daily'?'/day':'/month'):'<span class="text-danger">not set</span>'))+'</td>'
      +'<td class="text-center small">'+(+x.present)+(x.paid_leave?' +'+x.paid_leave+'L':'')+(x.weekly_off?' +'+x.weekly_off+'off':'')+(x.absent?' <span class="text-danger">'+x.absent+'A</span>':'')+'</td><td class="text-end">'+money(x.gross)+'</td><td class="text-end">'+money(x.bonus)+'</td><td class="text-end">'+money(minus)+'</td><td class="text-end fw-bold">'+money(x.net)+'</td>'
      +'<td class="text-end text-nowrap">'+(x.paid?'<span class="badge bg-success">Paid '+esc(x.paid_on)+'</span> <button class="btn btn-sm btn-link text-danger p-0" onclick="TM.unpay('+x.staff_id+')">undo</button>':'<button class="btn btn-sm btn-success" onclick="TM.payNow('+x.staff_id+','+x.net+')">Pay</button>')+'</td></tr>'; }).join('')||'<tr><td colspan="8" class="text-center text-muted py-3">No staff.</td></tr>'; });
    AK.get(API+'money_list&month='+m).then(r=>{ if(!ok(r)) return; $('moneyRows').innerHTML=r.data.rows.map(x=>'<tr><td>'+esc(x.on_date)+'</td><td>'+esc(x.name)+'</td><td><span class="badge bg-'+({advance:'warning text-dark',bonus:'success',deduction:'danger'}[x.kind])+'">'+esc(x.kind)+'</span></td><td class="text-end">'+money(x.amount)+'</td><td class="small">'+esc(x.mode)+' '+esc(x.note||'')+'</td><td class="text-end"><button class="btn btn-sm btn-link text-danger" onclick="TM.moneyDel('+x.id+')"><i class="bi bi-trash"></i></button></td></tr>').join('')||'<tr><td class="text-muted">Nothing yet.</td></tr>'; }); },
  money(){ Swal.fire({title:'Advance / Bonus / Deduction',html:'<select id="mS" class="form-select mb-2">'+staffOpts()+'</select><select id="mK" class="form-select mb-2"><option value="advance">Advance (cut from salary)</option><option value="bonus">Bonus (add)</option><option value="deduction">Deduction / fine (cut)</option></select>'
      +'<input id="mA" type="number" class="form-control mb-2" placeholder="Amount ₹"><input id="mD" type="date" class="form-control mb-2" value="'+today+'"><select id="mM" class="form-select mb-2"><option>cash</option><option>upi</option><option>bank</option></select><input id="mN" class="form-control" placeholder="Note">',
    showCancelButton:true, preConfirm:()=>({staff_id:document.getElementById('mS').value,kind:document.getElementById('mK').value,amount:document.getElementById('mA').value,date:document.getElementById('mD').value,mode:document.getElementById('mM').value,note:document.getElementById('mN').value})})
    .then(r=>{ if(r.isConfirmed) AK.post(API+'money_save',r.value).then(x=>{ if(ok(x)){ AK.toast('success',x.message); TM.pay(); } }); }); },
  moneyDel(id){ AK.confirm('Delete this entry?').then(y=>{ if(y) AK.post(API+'money_delete',{id}).then(x=>{ if(ok(x)) TM.pay(); }); }); },
  payNow(id,net){ Swal.fire({title:'Pay salary',html:'<label class="small d-block text-start">Amount paid</label><input id="pN" type="number" class="form-control mb-2" value="'+net+'"><select id="pM" class="form-select mb-2"><option>cash</option><option>upi</option><option>bank</option></select><input id="pT" class="form-control mb-2" placeholder="Note"><label class="form-check text-start"><input type="checkbox" class="form-check-input" id="pW" checked> Send salary slip on WhatsApp</label>',
    showCancelButton:true, preConfirm:()=>({staff_id:id,month:$('payMonth').value,net:document.getElementById('pN').value,mode:document.getElementById('pM').value,note:document.getElementById('pT').value,send_wa:document.getElementById('pW').checked?1:''})})
    .then(r=>{ if(r.isConfirmed) AK.post(API+'payroll_pay',r.value).then(x=>{ if(ok(x)){ AK.toast('success',x.message); TM.pay(); } }); }); },
  unpay(id){ AK.confirm('Remove this payment record?').then(y=>{ if(y) AK.post(API+'payroll_undo',{staff_id:id,month:$('payMonth').value}).then(x=>{ if(ok(x)) TM.pay(); }); }); },
  // ---------- performance
  perf(){ AK.get(API+'performance&from='+$('pfFrom').value+'&to='+$('pfTo').value).then(r=>{ if(!ok(r)) return;
    $('perfRows').innerHTML=r.data.rows.map((x,i)=>'<tr><td>'+(i===0?'🥇':i===1?'🥈':i===2?'🥉':i+1)+'</td><td><b>'+esc(x.name)+'</b> <span class="small text-muted">'+esc(ROLES[x.role]||'')+'</span></td><td class="text-end">'+x.orders+'</td><td class="text-end fw-bold">'+money(x.sales)+'</td><td class="text-end">'+money(x.avg_bill)+'</td><td class="text-end">'+x.items+'</td><td class="text-end">'+(x.per_day!=null?money(x.per_day):'—')+'</td><td class="text-end">'+(x.avg_min!=null?x.avg_min+' min':'—')+'</td><td class="text-end">'+(+x.cancelled||0)+'</td><td class="text-end">'+x.voids+'</td><td class="text-end">'+money(x.tips)+'</td></tr>').join('')||'<tr><td colspan="11" class="text-center text-muted py-3">No orders by staff in this period.</td></tr>'; }); },
  // ---------- tips
  tips(){ AK.get(API+'tips&from='+$('tpFrom').value+'&to='+$('tpTo').value+'&method='+$('tpMethod').value).then(r=>{ if(!ok(r)) return; const d=r.data; $('tpMethod').value=d.method;
    $('tpTotal').textContent=money(d.preview.total)+' ('+d.preview.count+')';
    $('tpSplit').innerHTML=d.preview.split.map(s=>'<tr><td>'+esc(s.name)+(s.days?' <span class="small text-muted">'+s.days+' days</span>':'')+'</td><td class="text-end fw-bold">'+money(s.amount)+'</td></tr>').join('')||'<tr><td class="text-muted">No unpaid tips.</td></tr>';
    $('tpRows').innerHTML=d.rows.map(t=>'<tr><td class="small">'+esc(t.created_at.slice(0,16))+'</td><td>'+esc(t.order_no||t.note||'')+'</td><td>'+esc(t.name||'—')+'</td><td class="small">'+esc(t.mode)+'</td><td class="text-end">'+money(t.amount)+'</td><td>'+(t.payout_id?'<span class="badge bg-success">paid</span>':'<button class="btn btn-sm btn-link text-danger p-0" onclick="TM.tipDel('+t.id+')"><i class="bi bi-trash"></i></button>')+'</td></tr>').join('')||'<tr><td class="text-muted">No tips yet.</td></tr>';
    $('tpPayouts').innerHTML=d.payouts.map(p=>'<div class="border-bottom py-1"><b>'+money(p.total)+'</b> · '+esc(p.date_from)+' → '+esc(p.date_to)+' · '+esc(p.method)+'<div class="text-muted">'+p.split.map(s=>esc(s.name)+' '+money(s.amount)).join(', ')+'</div></div>').join('')||'<span class="text-muted">None yet.</span>'; }); },
  tipAdd(){ Swal.fire({title:'Tip box entry',html:'<input id="tA" type="number" class="form-control mb-2" placeholder="Amount ₹"><select id="tS" class="form-select mb-2">'+staffOpts(true)+'</select><select id="tM" class="form-select mb-2"><option>cash</option><option>upi</option><option>card</option></select><input id="tN" class="form-control" placeholder="Note">',
    showCancelButton:true, preConfirm:()=>({amount:document.getElementById('tA').value,staff_id:document.getElementById('tS').value,mode:document.getElementById('tM').value,note:document.getElementById('tN').value})}).then(r=>{ if(r.isConfirmed) AK.post(API+'tip_add',r.value).then(x=>{ if(ok(x)) TM.tips(); }); }); },
  tipDel(id){ AK.post(API+'tip_delete',{id}).then(x=>{ if(ok(x)) TM.tips(); }); },
  tipPayout(){ AK.confirm('Pay out these tips as shown and mark them closed?').then(y=>{ if(y) AK.post(API+'tip_payout',{from:$('tpFrom').value,to:$('tpTo').value,method:$('tpMethod').value}).then(x=>{ if(ok(x)){ AK.toast('success',x.message); TM.tips(); } }); }); },
  // ---------- permissions
  perm(){ boot().then(()=>{ const tn=Object.fromEntries(S.tables.map(t=>[t.id,t.table_no]));
    $('permRows').innerHTML=S.staff.map(s=>'<tr class="'+(+s.status===1?'':'opacity-50')+'"><td><b>'+esc(s.name)+'</b><div class="small text-muted">'+esc(s.mobile||'')+'</div></td><td>'+esc(ROLES[s.role]||s.role)+'</td><td class="small">'+(s.salary_amount?money(s.salary_amount)+(s.salary_type==='daily'?'/day':'/mo'):'—')+'</td>'
      +'<td class="small">'+Object.keys(S.perm_labels).map(k=>(s.perms[k]?(k==='cancel_reason'?'<span class="badge bg-info text-dark me-1">reason needed</span>':''):(k==='cancel_reason'?'':'<span class="badge bg-danger me-1">no '+esc(k.replace('_',' '))+'</span>'))).join('')+(Object.keys(S.perm_labels).every(k=>k==='cancel_reason'||s.perms[k])?'<span class="text-muted">full</span>':'')+'</td>'
      +'<td class="small">'+(s.tables.length?s.tables.map(i=>'T'+esc(tn[i]||i)).join(', '):'<span class="text-muted">any</span>')+'</td><td class="text-end"><button class="btn btn-sm btn-outline-primary" onclick="TM.permEdit('+s.id+')"><i class="bi bi-pencil"></i> Edit</button></td></tr>').join('')||'<tr><td colspan="6" class="text-center text-muted py-3">No staff yet.</td></tr>'; }); },
  permEdit(id){ const s=S.staff.find(x=>+x.id===id); const f=S.features;
    let h='';
    if(f.payroll) h+='<h6 class="text-start">Salary</h6><div class="row g-1 mb-2"><div class="col-5"><select id="eT" class="form-select"><option value="monthly">Monthly</option><option value="daily">Per day</option></select></div><div class="col-7"><input id="eA" type="number" class="form-control" placeholder="Amount ₹" value="'+(s.salary_amount||'')+'"></div></div>'
      +'<div class="text-start small mb-1">Weekly off (paid)</div><div class="d-flex flex-wrap gap-2 mb-2">'+DOW.map((d,i)=>'<label class="form-check form-check-inline small m-0"><input type="checkbox" class="form-check-input eW" value="'+i+'" '+((s.weekly_off||'').split(',').includes(String(i))?'checked':'')+'> '+d+'</label>').join('')+'</div><input type="date" id="eJ" class="form-control mb-3" value="'+(s.joined_on||'')+'" title="Joined on">';
    if(f.staff_perms) h+='<h6 class="text-start">Permissions</h6>'+Object.entries(S.perm_labels).map(([k,l])=>'<label class="form-check text-start small"><input type="checkbox" class="form-check-input eP" value="'+k+'" '+(s.perms[k]?'checked':'')+'> '+esc(l)+'</label>').join('')
      +'<h6 class="text-start mt-3">Assigned tables</h6><div class="d-flex flex-wrap gap-1">'+S.tables.map(t=>'<label class="btn btn-sm btn-outline-secondary"><input type="checkbox" class="form-check-input me-1 eTb" value="'+t.id+'" '+(s.tables.includes(+t.id)?'checked':'')+'>'+esc(t.table_no)+'</label>').join('')+'</div>';
    Swal.fire({title:esc(s.name),html:h,width:560,showCancelButton:true,didOpen:()=>{ const e=document.getElementById('eT'); if(e) e.value=s.salary_type||'monthly'; },
      preConfirm:()=>{ const d={staff_id:id}; if(f.payroll){ d.salary_type=document.getElementById('eT').value; d.salary_amount=document.getElementById('eA').value||0; d.weekly_off=[...document.querySelectorAll('.eW:checked')].map(x=>x.value).join(','); d.joined_on=document.getElementById('eJ').value; }
        if(f.staff_perms){ const p={}; document.querySelectorAll('.eP').forEach(x=>p[x.value]=x.checked); d.perms=JSON.stringify(p); d.tables=JSON.stringify([...document.querySelectorAll('.eTb:checked')].map(x=>+x.value)); } return d; }})
    .then(r=>{ if(r.isConfirmed) AK.post(API+'profile_save',r.value).then(x=>{ if(ok(x)){ AK.toast('success',x.message); TM.perm(); } }); }); },
  // ---------- voids
  voids(){ const q='&from='+$('vdFrom').value+'&to='+$('vdTo').value; $('vdCsv').href=API+'voids&format=csv'+q;
    AK.get(API+'voids'+q).then(r=>{ if(!ok(r)) return; const t=r.data.total||{};
      $('vdCards').innerHTML='<div class="col-md-3"><div class="card border-0 shadow-sm"><div class="card-body"><div class="small text-muted">Orders cancelled</div><div class="fs-4 fw-bold">'+(+t.orders||0)+'</div></div></div></div><div class="col-md-3"><div class="card border-0 shadow-sm"><div class="card-body"><div class="small text-muted">Items removed</div><div class="fs-4 fw-bold">'+(+t.items||0)+'</div></div></div></div><div class="col-md-3"><div class="card border-0 shadow-sm"><div class="card-body"><div class="small text-muted">Value</div><div class="fs-4 fw-bold text-danger">'+money(t.amt)+'</div></div></div></div>'
        +'<div class="col-md-3"><div class="card border-0 shadow-sm"><div class="card-body small">'+r.data.by.map(b=>'<div>'+esc(b.by_name)+' <span class="text-muted">('+esc(b.by_type)+')</span>: <b>'+b.n+'</b> · '+money(b.amt)+'</div>').join('')+'</div></div></div>';
      $('vdRows').innerHTML=r.data.rows.map(v=>'<tr><td class="small">'+esc(v.created_at.slice(0,16))+'</td><td>'+esc(v.order_no)+'</td><td>'+(v.kind==='order'?'<span class="badge bg-danger">Whole order</span>':'<span class="badge bg-warning text-dark">Item</span> '+esc(v.qty)+'× '+esc(v.item_name))+(v.prev_status?' <span class="small text-muted">was '+esc(v.prev_status)+'</span>':'')+'</td><td class="text-end">'+money(v.amount)+'</td><td class="small">'+(v.reason?esc(v.reason):'<span class="text-muted">—</span>')+'</td><td class="small">'+esc(v.by_name)+' <span class="text-muted">'+esc(v.by_type)+'</span></td></tr>').join('')||'<tr><td colspan="6" class="text-center text-muted py-3">Nothing cancelled. 👍</td></tr>'; }); },
  // ---------- shifts
  week(n){ const d=new Date(weekFrom+'T00:00'); d.setDate(d.getDate()+n); weekFrom=iso(d); TM.shifts(); },
  shifts(){ AK.get(API+'shifts&from='+weekFrom).then(r=>{ if(!ok(r)) return; const d=r.data; $('shRemind').checked=d.remind; const days=[];
    for(let i=0;i<7;i++){ const x=new Date(d.from+'T00:00'); x.setDate(x.getDate()+i); days.push(iso(x)); }
    $('shWeek').textContent=new Date(d.from+'T00:00').toLocaleDateString([], {day:'numeric',month:'short'})+' – '+new Date(d.to+'T00:00').toLocaleDateString([], {day:'numeric',month:'short'});
    $('shHead').innerHTML='<tr><th>Staff</th>'+days.map(x=>'<th class="small">'+DOW[new Date(x+'T00:00').getDay()]+' '+x.slice(8)+'</th>').join('')+'</tr>';
    const map={}; d.rows.forEach(s=>map[s.staff_id+'_'+s.shift_date]=s);
    $('shBody').innerHTML=d.staff.map(s=>'<tr><td class="text-nowrap"><b>'+esc(s.name)+'</b></td>'+days.map(x=>{ const z=map[s.id+'_'+x]; return '<td class="sh-cell" onclick="TM.shEdit('+s.id+',\''+x+'\')">'+(z?'<b>'+z.start_time+'–'+z.end_time+'</b>'+(z.label?'<div class="text-muted">'+esc(z.label)+'</div>':'')+(+z.notified?' <i class="bi bi-check2 text-success"></i>':''):'<span class="text-muted">off</span>')+'</td>'; }).join('')+'</tr>').join('')||'<tr><td>No active staff.</td></tr>';
    TM._sh=map; }); },
  shEdit(sid,date){ const z=(TM._sh||{})[sid+'_'+date]; const dts=[]; for(let i=0;i<7;i++){ const x=new Date(weekFrom+'T00:00'); x.setDate(x.getDate()+i); dts.push(iso(x)); }
    Swal.fire({title:'Shift',html:'<div class="row g-1 mb-2"><div class="col"><input type="time" id="sA" class="form-control" value="'+(z?z.start_time:'10:00')+'"></div><div class="col"><input type="time" id="sB" class="form-control" value="'+(z?z.end_time:'18:00')+'"></div></div><input id="sL" class="form-control mb-2" placeholder="Label e.g. Morning" value="'+esc(z?z.label||'':'')+'">'
      +'<div class="text-start small">Also apply to:</div><div class="d-flex flex-wrap gap-2">'+dts.map(x=>'<label class="form-check small m-0"><input type="checkbox" class="form-check-input sD" value="'+x+'" '+(x===date?'checked':'')+'> '+DOW[new Date(x+'T00:00').getDay()]+'</label>').join('')+'</div>',
      showCancelButton:true,showDenyButton:!!z,denyButtonText:'Make off',confirmButtonText:'Save',
      preConfirm:()=>({staff_id:sid,start:document.getElementById('sA').value,end:document.getElementById('sB').value,label:document.getElementById('sL').value,dates:JSON.stringify([...document.querySelectorAll('.sD:checked')].map(x=>x.value))})})
    .then(r=>{ if(r.isConfirmed) AK.post(API+'shift_save',r.value).then(x=>{ if(ok(x)) TM.shifts(); }); else if(r.isDenied) AK.post(API+'shift_save',{staff_id:sid,off:1,dates:JSON.stringify([date])}).then(x=>{ if(ok(x)) TM.shifts(); }); }); },
  shCopy(){ AK.post(API+'shift_copy',{from:weekFrom}).then(x=>{ if(ok(x)){ AK.toast('success',x.message); TM.shifts(); } }); },
  shNotify(){ AK.confirm('Send this week\'s shifts to each staff on WhatsApp?').then(y=>{ if(y) AK.post(API+'shift_notify',{from:weekFrom,send:1}).then(x=>{ if(ok(x)){ AK.toast('success',x.message); TM.shifts(); } }); }); },
  shRemind(){ AK.post(API+'shift_notify',{remind:$('shRemind').checked?1:''}).then(x=>{ if(ok(x)) AK.toast('success','Saved'); }); },
  // ---------- checklist
  check(){ AK.get(API+'tasks&date='+$('ckDate').value).then(r=>{ if(!ok(r)) return; const rows=r.data.rows; const act=rows.filter(t=>+t.status===1), dn=act.filter(t=>t.done_at).length;
    $('ckSum').textContent=dn+' / '+act.length+' done';
    $('ckRows').innerHTML=rows.map(t=>'<tr class="'+(+t.status?'':'opacity-50')+'"><td><b>'+esc(t.title)+'</b>'+(+t.need_photo?' <i class="bi bi-camera text-muted" title="photo needed"></i>':'')+'</td><td>'+(t.due||'any')+(t.late?' <span class="badge bg-danger">late</span>':'')+'</td><td class="small">'+esc(t.role==='all'?'Everyone':(ROLES[t.role]||t.role))+'</td>'
      +'<td class="small">'+(t.done_at?'<i class="bi bi-check-circle-fill text-success"></i> '+tm(t.done_at)+' · '+esc(t.done_by||'owner')+(t.done_note?'<div class="text-muted">'+esc(t.done_note)+'</div>':''):'—')+'</td><td>'+(t.photo?'<img src="'+esc(t.photo)+'" class="tm-photo" onclick="window.open(this.src)">':'')+'</td>'
      +'<td class="text-end text-nowrap">'+($('ckDate').value===today&&+t.status?(t.done_at?'<button class="btn btn-sm btn-light" onclick="TM.tick('+t.id+',1)">Undo</button>':'<button class="btn btn-sm btn-outline-success" onclick="TM.tick('+t.id+')">Tick</button>'):'')+' <button class="btn btn-sm btn-outline-primary" onclick="TM.task('+t.id+')"><i class="bi bi-pencil"></i></button> <button class="btn btn-sm btn-outline-danger" onclick="TM.taskDel('+t.id+')"><i class="bi bi-trash"></i></button></td></tr>').join('')||'<tr><td colspan="6" class="text-center text-muted py-3">No tasks yet. Add your first task.</td></tr>';
    TM._tasks=rows; }); },
  task(id){ const t=id?(TM._tasks||[]).find(x=>+x.id===id):null;
    Swal.fire({title:id?'Edit task':'New task',html:'<input id="kT" class="form-control mb-2" placeholder="e.g. Fridge temperature" value="'+esc(t?t.title:'')+'"><input type="time" id="kD" class="form-control mb-2" value="'+(t&&t.due?t.due:'')+'"><select id="kR" class="form-select mb-2"><option value="all">Everyone</option><option value="kitchen">Kitchen</option><option value="waiter">Waiter</option><option value="reception">Reception</option><option value="rider">Rider</option></select>'
      +'<label class="form-check text-start"><input type="checkbox" class="form-check-input" id="kP" '+(t&&+t.need_photo?'checked':'')+'> Photo needed</label><label class="form-check text-start"><input type="checkbox" class="form-check-input" id="kS" '+(!t||+t.status?'checked':'')+'> Active</label>',
      didOpen:()=>{ if(t) document.getElementById('kR').value=t.role; }, showCancelButton:true,
      preConfirm:()=>({id:id||0,title:document.getElementById('kT').value,due:document.getElementById('kD').value,role:document.getElementById('kR').value,need_photo:document.getElementById('kP').checked?1:'',status:document.getElementById('kS').checked?1:''})})
    .then(r=>{ if(r.isConfirmed) AK.post(API+'task_save',r.value).then(x=>{ if(ok(x)) TM.check(); }); }); },
  taskDel(id){ AK.confirm('Delete this task and its history?').then(y=>{ if(y) AK.post(API+'task_delete',{id}).then(x=>{ if(ok(x)) TM.check(); }); }); },
  tick(id,undo){ AK.post(API+'task_tick',{id,undo:undo?1:''}).then(x=>{ if(ok(x)) TM.check(); }); },
  // ---------- meals
  meals(){ AK.get(API+'meals&month='+$('mlMonth').value).then(r=>{ if(!ok(r)) return; $('mlTotal').textContent='Total: '+money(r.data.total);
    $('mlBy').innerHTML=r.data.by.map(b=>'<tr><td>'+esc(b.name)+'</td><td>'+b.n+'×</td><td class="text-end">'+money(b.amt)+(+b.ded?'<div class="small text-danger">'+money(b.ded)+' from salary</div>':'')+'</td></tr>').join('')||'<tr><td class="text-muted">None.</td></tr>';
    $('mlRows').innerHTML=r.data.rows.map(m=>'<tr><td class="small">'+esc(m.on_date)+'</td><td>'+esc(m.name||'All staff')+'</td><td class="small">'+esc(m.items||'')+' '+esc(m.note||'')+'</td><td class="text-end">'+money(m.amount)+(+m.deduct?' <span class="badge bg-danger">salary</span>':'')+'</td><td class="text-end"><button class="btn btn-sm btn-link text-danger" onclick="TM.mealDel('+m.id+')"><i class="bi bi-trash"></i></button></td></tr>').join('')||'<tr><td class="text-muted p-3">No staff meals this month.</td></tr>'; }); },
  meal(){ Swal.fire({title:'Staff meal',html:'<select id="lS" class="form-select mb-2">'+staffOpts(true)+'</select><input id="lI" class="form-control mb-2" placeholder="Items e.g. Thali ×4"><input id="lA" type="number" class="form-control mb-2" placeholder="Cost ₹"><input id="lD" type="date" class="form-control mb-2" value="'+today+'"><label class="form-check text-start"><input type="checkbox" class="form-check-input" id="lX"> Cut from this person\'s salary</label>',
    showCancelButton:true, preConfirm:()=>({staff_id:document.getElementById('lS').value,items:document.getElementById('lI').value,amount:document.getElementById('lA').value,date:document.getElementById('lD').value,deduct:document.getElementById('lX').checked?1:''})})
    .then(r=>{ if(r.isConfirmed) AK.post(API+'meal_save',r.value).then(x=>{ if(ok(x)) TM.meals(); }); }); },
  mealDel(id){ AK.post(API+'meal_delete',{id}).then(x=>{ if(ok(x)) TM.meals(); }); }
};
const LOAD={att:TM.att,pay:TM.pay,perf:TM.perf,tips:TM.tips,perm:TM.perm,void:TM.voids,shift:TM.shifts,check:TM.check,meal:TM.meals};
function show(k){ document.querySelectorAll('.tm-pane').forEach(p=>p.classList.add('d-none')); $('p-'+k).classList.remove('d-none');
  document.querySelectorAll('#tmTabs .nav-link').forEach(a=>a.classList.toggle('active',a.dataset.tab===k)); LOAD[k](); history.replaceState(null,'','#'+k); }
document.querySelectorAll('#tmTabs .nav-link').forEach(a=>a.addEventListener('click',e=>{ e.preventDefault(); show(a.dataset.tab); }));
[['attDate',TM.att],['attMonth',TM.attMonth],['payMonth',TM.pay],['ckDate',TM.check],['mlMonth',TM.meals],['tpMethod',TM.tips]].forEach(([i,f])=>$(i)&&$(i).addEventListener('change',f));
fill();
boot().then(()=>{ const h=location.hash.slice(1); const first=document.querySelector('#tmTabs .nav-link').dataset.tab; show(LOAD[h]&&$('p-'+h)&&document.querySelector('[data-tab="'+h+'"]')?h:first); });
})();
</script>
JS;
require __DIR__ . '/_footer.php';
