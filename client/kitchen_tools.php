<?php
/**
 * Client — Kitchen stations (category → station routing for KOT screens and
 * printers), prep-time report, and tomorrow's prep list forecast.
 */
$pageTitle = 'Kitchen Stations';
$activeNav = 'kitchen_tools';
require __DIR__ . '/_header.php';
if (!planHasFeature((int)currentTenantId(), 'kitchen_tools')) { echo clientUpgradeCard('kitchen_tools'); require __DIR__ . '/_footer.php'; exit; }
?>
<ul class="nav nav-tabs mb-3">
  <li class="nav-item"><a class="nav-link active" data-bs-toggle="tab" href="#tSt"><i class="bi bi-diagram-3"></i> Stations</a></li>
  <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tPrep" id="tabPrep"><i class="bi bi-stopwatch"></i> Prep time</a></li>
  <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tList" id="tabList"><i class="bi bi-list-check"></i> Prep list</a></li>
</ul>
<div class="tab-content">
  <div class="tab-pane fade show active" id="tSt">
    <div class="row g-3">
      <div class="col-md-5"><div class="card border-0 shadow-sm"><div class="card-body">
        <h6>Stations</h6>
        <div class="input-group input-group-sm mb-2"><input id="stName" class="form-control" placeholder="e.g. Tandoor, Chinese, Bar, Desserts"><button class="btn btn-primary" onclick="KT.add()">Add</button></div>
        <ul class="list-group list-group-flush" id="stList"></ul>
      </div></div>
      <div class="alert alert-info small mt-3"><b>How it works:</b> map each menu category to a station. On the kitchen tablet/PC (Staff app → Kitchen) choose the station at the top —
        that screen then shows and auto-prints <b>only its own items</b>. Put one printer on each station PC. Categories with no station show on every screen.</div>
      </div>
      <div class="col-md-7"><div class="card border-0 shadow-sm"><div class="card-body">
        <h6>Category → station</h6>
        <table class="table table-sm align-middle mb-0"><tbody id="catRows"></tbody></table>
      </div></div></div>
    </div>
  </div>
  <div class="tab-pane fade" id="tPrep">
    <div class="d-flex gap-2 align-items-center mb-2"><select id="prDays" class="form-select form-select-sm" style="width:auto"><option value="1">Today/24h</option><option value="7" selected>Last 7 days</option><option value="30">Last 30 days</option></select>
      <span class="text-muted small">Time from order placed to <b>Ready</b> on the kitchen screen.</span></div>
    <div class="row g-3" id="prKpi"></div>
    <div class="row g-3 mt-1">
      <div class="col-lg-7"><div class="card border-0 shadow-sm"><div class="card-body"><h6>Per dish</h6><table class="table table-sm mb-0"><thead><tr><th>Dish</th><th class="text-end">Orders</th><th class="text-end">Avg minutes</th><th class="text-end">Target</th></tr></thead><tbody id="prItems"></tbody></table></div></div></div>
      <div class="col-lg-5"><div class="card border-0 shadow-sm"><div class="card-body"><h6>Slowest orders</h6><table class="table table-sm mb-0"><tbody id="prSlow"></tbody></table></div></div></div>
    </div>
  </div>
  <div class="tab-pane fade" id="tList">
    <div class="d-flex gap-2 align-items-center mb-2"><input type="date" id="plDate" class="form-control form-control-sm" style="width:auto" value="<?= date('Y-m-d', strtotime('+1 day')) ?>">
      <span class="text-muted small" id="plBasis"></span><button class="btn btn-sm btn-outline-dark ms-auto" onclick="window.print()"><i class="bi bi-printer"></i> Print</button></div>
    <div class="row g-3">
      <div class="col-md-6"><div class="card border-0 shadow-sm"><div class="card-body"><h6>Expected dishes</h6><table class="table table-sm mb-0"><tbody id="plDishes"></tbody></table></div></div></div>
      <div class="col-md-6"><div class="card border-0 shadow-sm"><div class="card-body"><h6>Raw material needed</h6><table class="table table-sm mb-0"><thead><tr><th>Material</th><th class="text-end">Need</th><th class="text-end">In stock</th><th class="text-end">Buy</th></tr></thead><tbody id="plMats"></tbody></table>
        <div class="small text-muted mt-1">Needs recipes in Inventory.</div></div></div></div>
    </div>
  </div>
</div>
<?php
$pageScript = <<<'JS'
<script>
(function(){
const B=AK.base, esc=s=>(s==null?'':String(s)).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const q3=n=>(Math.round((+n||0)*1000)/1000).toString();
let ST=[];
function load(){
  AK.get(B+'/api/kitchen_tools.php?action=stations').then(res=>{
    if(!res||res.status!=='success'){ AK.toast('error',(res&&res.message)||'Could not load'); return; }
    ST=res.data.stations;
    document.getElementById('stList').innerHTML=ST.map(s=>`<li class="list-group-item d-flex justify-content-between align-items-center"><span><i class="bi bi-fire text-danger"></i> ${esc(s.name)} <small class="text-muted">${s.cats} categories</small></span>
      <span><button class="btn btn-sm btn-link" onclick="KT.ren(${s.id})"><i class="bi bi-pencil"></i></button><button class="btn btn-sm btn-link text-danger" onclick="KT.del(${s.id})"><i class="bi bi-trash"></i></button></span></li>`).join('')||'<li class="list-group-item text-muted">No stations yet — one kitchen screen shows everything.</li>';
    const opts=sel=>'<option value="0">All screens</option>'+ST.map(s=>`<option value="${s.id}" ${s.id==sel?'selected':''}>${esc(s.name)}</option>`).join('');
    document.getElementById('catRows').innerHTML=res.data.categories.map(c=>`<tr><td>${esc(c.name)}</td><td style="width:200px"><select class="form-select form-select-sm" onchange="KT.map(${c.id},this.value)">${opts(c.station_id)}</select></td></tr>`).join('')||'<tr><td class="text-muted">No categories</td></tr>';
  });
}
window.KT={
  add(){ const n=document.getElementById('stName'); AK.post(B+'/api/kitchen_tools.php?action=station_save',{name:n.value}).then(res=>AK.handle(res,()=>{ n.value=''; load(); })); },
  ren(id){ const s=ST.find(x=>x.id==id); Swal.fire({title:'Rename station',input:'text',inputValue:s.name,showCancelButton:true}).then(r=>{ if(r.isConfirmed) AK.post(B+'/api/kitchen_tools.php?action=station_save',{id:id,name:r.value}).then(res=>AK.handle(res,load)); }); },
  del(id){ AK.confirm('Delete this station? Its categories will show on all screens.').then(ok=>{ if(ok) AK.post(B+'/api/kitchen_tools.php?action=station_delete',{id:id}).then(res=>AK.handle(res,load)); }); },
  map(cid,sid){ AK.post(B+'/api/kitchen_tools.php?action=map',{category_id:cid,station_id:sid}).then(res=>AK.handle(res,load)); },
  prep(){
    AK.get(B+'/api/kitchen_tools.php?action=prep_report&days='+document.getElementById('prDays').value).then(res=>{
      if(!res||res.status!=='success') return; const d=res.data;
      document.getElementById('prKpi').innerHTML=[['Orders measured',d.orders],['Average prep time',d.avg_minutes==null?'—':d.avg_minutes+' min']].map(k=>`<div class="col-6 col-md-3"><div class="card border-0 shadow-sm"><div class="card-body py-2"><div class="small text-muted">${k[0]}</div><div class="fs-4 fw-bold">${k[1]}</div></div></div></div>`).join('');
      document.getElementById('prItems').innerHTML=d.items.map(i=>`<tr><td>${esc(i.name)}</td><td class="text-end">${i.orders}</td><td class="text-end fw-semibold ${i.target&&i.avg_minutes>i.target?'text-danger':''}">${i.avg_minutes}</td><td class="text-end text-muted">${i.target?i.target+' min':'-'}</td></tr>`).join('')||'<tr><td class="text-muted">No data yet — kitchen must press "Mark Ready".</td></tr>';
      document.getElementById('prSlow').innerHTML=d.slowest.map(s=>`<tr><td>#${esc(s.order_no)} ${s.table_no?'· T'+esc(s.table_no):''}<div class="small text-muted">${esc(s.at)}</div></td><td class="text-end fw-bold">${s.minutes} min</td></tr>`).join('')||'<tr><td class="text-muted">—</td></tr>';
    });
  },
  list(){
    AK.get(B+'/api/kitchen_tools.php?action=prep_list&date='+document.getElementById('plDate').value).then(res=>{
      if(!res||res.status!=='success') return; const d=res.data;
      document.getElementById('plBasis').textContent='Forecast based on: '+d.basis;
      document.getElementById('plDishes').innerHTML=d.dishes.map(x=>`<tr><td>${esc(x.name)}</td><td class="text-end fw-bold">${x.qty}</td></tr>`).join('')||'<tr><td class="text-muted">Not enough order history yet.</td></tr>';
      document.getElementById('plMats').innerHTML=d.materials.map(m=>`<tr><td>${esc(m.name)}</td><td class="text-end">${q3(m.need)} ${esc(m.unit)}</td><td class="text-end">${q3(m.stock)}</td><td class="text-end ${m.short>0?'text-danger fw-bold':'text-success'}">${m.short>0?q3(m.short):'OK'}</td></tr>`).join('')||'<tr><td colspan="4" class="text-muted">—</td></tr>';
    });
  }
};
document.getElementById('tabPrep').addEventListener('shown.bs.tab',KT.prep);
document.getElementById('prDays').addEventListener('change',KT.prep);
document.getElementById('tabList').addEventListener('shown.bs.tab',KT.list);
document.getElementById('plDate').addEventListener('change',KT.list);
load();
})();
</script>
JS;
require __DIR__ . '/_footer.php';
