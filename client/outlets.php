<?php
/**
 * Client — Outlets / Branches (v1.20): one owner, many branches.
 * HQ: branches list + combined sales, add / link branch, open branch panel, central menu,
 * outlet-wise prices, royalty, stock transfer. Branch: its HQ, royalty and incoming stock.
 */
$pageTitle = 'Outlets / Branches';
$activeNav = 'outlets';
require __DIR__ . '/_header.php';
$tidp = (int)currentTenantId();
if (!planHasFeature(outletHq($tidp), 'multi_outlet')) { echo clientUpgradeCard('multi_outlet'); require __DIR__ . '/_footer.php'; exit; }
?>
<div id="olHead" class="mb-3"></div>
<ul class="nav nav-pills flex-wrap gap-1 mb-3" id="olTabs">
  <li class="nav-item hq"><a class="nav-link" href="#" data-tab="list"><i class="bi bi-buildings"></i> Branches &amp; Sales</a></li>
  <li class="nav-item hq"><a class="nav-link" href="#" data-tab="menu"><i class="bi bi-card-list"></i> Central Menu</a></li>
  <li class="nav-item hq"><a class="nav-link" href="#" data-tab="price"><i class="bi bi-tags"></i> Outlet Prices</a></li>
  <li class="nav-item"><a class="nav-link" href="#" data-tab="roy"><i class="bi bi-percent"></i> Royalty</a></li>
  <li class="nav-item"><a class="nav-link" href="#" data-tab="stock"><i class="bi bi-truck"></i> Stock Transfer <span class="badge bg-danger d-none" id="olIn"></span></a></li>
</ul>

<div class="ol-pane d-none" id="p-list">
  <div class="d-flex flex-wrap gap-2 mb-2 align-items-center">
    <input type="date" id="olFrom" class="form-control form-control-sm" style="max-width:160px"><input type="date" id="olTo" class="form-control form-control-sm" style="max-width:160px"><button class="btn btn-sm btn-outline-primary" onclick="OL.list()">Show</button>
    <div class="ms-auto d-flex gap-2"><button class="btn btn-sm btn-primary" onclick="OL.create()"><i class="bi bi-plus-lg"></i> New branch</button><button class="btn btn-sm btn-outline-primary" onclick="OL.link()"><i class="bi bi-link-45deg"></i> Add existing account</button></div>
  </div>
  <div class="row g-3 mb-3" id="olCards"></div>
  <div class="card border-0 shadow-sm"><div class="table-responsive"><table class="table align-middle mb-0"><thead class="table-light"><tr><th>Outlet</th><th class="text-end">Orders</th><th class="text-end">Sales</th><th class="text-end">Share</th><th>Royalty</th><th class="text-end"></th></tr></thead><tbody id="olRows"></tbody></table></div></div>
  <p class="small text-muted mt-2">Branches use the HQ plan and renewal date. Each branch has its own menu link, tables, staff, stock and reports. "Open" switches this panel to that branch (a bar on top brings you back).</p>
</div>

<div class="ol-pane d-none" id="p-menu">
  <div class="card border-0 shadow-sm"><div class="card-body">
    <h6>Send the HQ menu to branches</h6>
    <p class="small text-muted">Change dishes once here at HQ (Menu Management) and send them to all branches. Categories and dishes are matched by name. Sold-out status stays with each branch.</p>
    <div id="mpTargets" class="d-flex flex-wrap gap-2 mb-3"></div>
    <label class="form-check"><input type="radio" class="form-check-input" name="mpPrice" value="keep" checked> Keep each branch's own prices (new dishes get HQ price)</label>
    <label class="form-check"><input type="radio" class="form-check-input" name="mpPrice" value="copy"> Use HQ prices everywhere</label>
    <label class="form-check mt-2"><input type="checkbox" class="form-check-input" id="mpAdd" checked> Add dishes the branch does not have yet</label>
    <label class="form-check"><input type="checkbox" class="form-check-input" id="mpHide"> Hide branch dishes that are not in the HQ menu</label>
    <button class="btn btn-primary mt-3" onclick="OL.push()"><i class="bi bi-send"></i> Send menu</button>
    <div id="mpOut" class="small mt-3"></div>
  </div></div>
</div>

<div class="ol-pane d-none" id="p-price">
  <div class="d-flex gap-2 mb-2"><input id="prSearch" class="form-control form-control-sm" style="max-width:260px" placeholder="Search dish"><button class="btn btn-sm btn-success ms-auto" onclick="OL.priceSave()"><i class="bi bi-save"></i> Save changed prices</button></div>
  <div class="card border-0 shadow-sm"><div class="table-responsive" style="max-height:70vh"><table class="table table-sm align-middle mb-0"><thead class="table-light" id="prHead"></thead><tbody id="prBody"></tbody></table></div></div>
  <p class="small text-muted mt-2">Empty box = dish not on that branch menu (send the menu first). Changed boxes turn yellow until saved.</p>
</div>

<div class="ol-pane d-none" id="p-roy">
  <div class="d-flex gap-2 mb-2"><input type="month" id="ryMonth" class="form-control form-control-sm" style="max-width:170px"><button class="btn btn-sm btn-outline-primary" onclick="OL.roy()">Show</button><a class="btn btn-sm btn-light" id="ryCsv" href="#"><i class="bi bi-download"></i> Excel</a></div>
  <div class="card border-0 shadow-sm"><div class="table-responsive"><table class="table align-middle mb-0"><thead class="table-light"><tr><th>Outlet</th><th class="text-end">Orders</th><th class="text-end">Sales base</th><th class="text-end">Royalty %</th><th class="text-end">Royalty</th><th class="text-end">Paid</th><th class="text-end">Due</th><th></th></tr></thead><tbody id="ryRows"></tbody></table></div></div>
  <p class="small text-muted mt-2">Royalty = branch sales × % (on net sales without GST, or gross — set per branch).</p>
</div>

<div class="ol-pane d-none" id="p-stock">
  <div class="row g-3">
    <div class="col-lg-5"><div class="card border-0 shadow-sm"><div class="card-body">
      <h6>Send stock (e.g. central kitchen → outlet)</h6>
      <div id="stNoInv" class="alert alert-warning small d-none">Inventory is needed to send stock. Add raw materials in Inventory first.</div>
      <select id="stTo" class="form-select mb-2"></select>
      <div id="stLines"></div>
      <button class="btn btn-sm btn-light mb-2" onclick="OL.stLine()"><i class="bi bi-plus"></i> Add material</button>
      <input id="stNote" class="form-control mb-2" placeholder="Note (vehicle, person …)">
      <button class="btn btn-primary w-100" onclick="OL.stSend()"><i class="bi bi-truck"></i> Send</button>
    </div></div></div>
    <div class="col-lg-7"><div class="card border-0 shadow-sm"><div class="card-body"><h6>Transfers</h6><div id="stRows"></div></div></div></div>
  </div>
</div>

<?php
$pageScript = <<<'JS'
<script>
(function(){
const B=AK.base, API=B+'/api/outlets.php?action=';
const esc=s=>(s==null?'':String(s)).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const money=n=>'₹'+Number(n||0).toLocaleString('en-IN',{maximumFractionDigits:2});
const $=id=>document.getElementById(id);
const ok=r=>{ if(r&&r.status==='success') return true; AK.toast('error',(r&&r.message)||'Error'); return false; };
const iso=d=>new Date(d.getTime()-d.getTimezoneOffset()*60000).toISOString().slice(0,10);
let O={}, MATS=[], PR={};
const OL=window.OL={
  boot(){ return AK.get(API+'overview&from='+$('olFrom').value+'&to='+$('olTo').value).then(r=>{ if(!ok(r)) return; O=r.data;
    document.querySelectorAll('#olTabs .hq').forEach(li=>li.classList.toggle('d-none',!O.is_hq));
    $('olIn').textContent=O.incoming; $('olIn').classList.toggle('d-none',!O.incoming);
    $('olHead').innerHTML=O.is_hq?'<div class="alert alert-light border mb-0 small"><i class="bi bi-building"></i> <b>Head office (HQ)</b> · Outlets used: <b>'+O.used+' / '+O.limit+'</b> (from your plan)'+(O.used>=O.limit?' — <a href="'+B+'/client/plans.php">upgrade for more branches</a>':'')+'</div>'
      :'<div class="alert alert-info mb-0 small"><i class="bi bi-diagram-3"></i> This restaurant is a branch of <b>'+esc(O.hq.restaurant_name)+'</b>. The HQ manages the plan, central menu and royalty.</div>'; }); },
  list(){ OL.boot().then(()=>{ if(!O.is_hq) return; const tot=O.total.sales||0;
    $('olCards').innerHTML='<div class="col-md-4"><div class="card border-0 shadow-sm"><div class="card-body"><div class="small text-muted">All outlets — sales</div><div class="fs-3 fw-bold">'+money(tot)+'</div></div></div></div><div class="col-md-4"><div class="card border-0 shadow-sm"><div class="card-body"><div class="small text-muted">Orders</div><div class="fs-3 fw-bold">'+O.total.orders+'</div></div></div></div><div class="col-md-4"><div class="card border-0 shadow-sm"><div class="card-body"><div class="small text-muted">Outlets</div><div class="fs-3 fw-bold">'+O.used+'</div></div></div></div>';
    $('olRows').innerHTML=O.group.map(g=>'<tr><td><b>'+esc(g.restaurant_name)+'</b> '+(g.is_hq?'<span class="badge bg-dark">HQ</span>':'')+(g.label?' <span class="badge bg-light text-dark">'+esc(g.label)+'</span>':'')+'<div class="small text-muted">'+esc(g.city||'')+' · <a href="'+esc(g.menu_url)+'" target="_blank" rel="noopener">menu</a>'+(g.status!=='active'?' · <span class="text-danger">'+esc(g.status)+'</span>':'')+'</div></td>'
      +'<td class="text-end">'+g.stats.orders+'</td><td class="text-end fw-semibold">'+money(g.stats.sales)+'</td><td class="text-end">'+(tot?Math.round(g.stats.sales/tot*100):0)+'%</td><td class="small">'+(g.is_hq?'—':(+g.royalty_pct)+'% on '+esc(g.royalty_on||'net'))+'</td>'
      +'<td class="text-end text-nowrap">'+(g.is_hq?'':'<button class="btn btn-sm btn-primary" onclick="OL.open('+g.id+')"><i class="bi bi-box-arrow-in-right"></i> Open</button> <button class="btn btn-sm btn-outline-secondary" onclick="OL.edit('+g.id+')"><i class="bi bi-gear"></i></button> <button class="btn btn-sm btn-outline-danger" onclick="OL.unlink('+g.id+')"><i class="bi bi-x-lg"></i></button>')+'</td></tr>').join(''); }); },
  create(){ Swal.fire({title:'New branch',html:'<input id="cN" class="form-control mb-2" placeholder="Branch name e.g. Krishna Cafe - Station Road"><input id="cC" class="form-control mb-2" placeholder="City / area"><input id="cL" class="form-control mb-2" placeholder="Short label (optional)">'
      +'<div class="small text-start text-muted mb-1">Branch manager login (optional — you can always open it from HQ):</div><input id="cE" class="form-control mb-2" placeholder="Manager e-mail"><input id="cM" class="form-control mb-2" placeholder="Manager mobile"><input id="cP" type="password" class="form-control mb-2" placeholder="Manager password (min 6)">'
      +'<input id="cR" type="number" class="form-control mb-2" placeholder="Royalty % (0 if own branch)"><label class="form-check text-start"><input type="checkbox" class="form-check-input" id="cMenu" checked> Copy the HQ menu now</label>',
    showCancelButton:true,confirmButtonText:'Create',preConfirm:()=>({name:document.getElementById('cN').value,city:document.getElementById('cC').value,label:document.getElementById('cL').value,email:document.getElementById('cE').value,mobile:document.getElementById('cM').value,password:document.getElementById('cP').value,royalty_pct:document.getElementById('cR').value,copy_menu:document.getElementById('cMenu').checked?1:''})})
    .then(r=>{ if(r.isConfirmed) AK.post(API+'create',r.value).then(x=>{ if(ok(x)){ AK.toast('success',x.message); OL.list(); } }); }); },
  link(){ Swal.fire({title:'Add an existing restaurant account',html:'<p class="small text-muted">Enter that restaurant\'s login. It will use your plan from now on.</p><input id="lE" class="form-control mb-2" placeholder="E-mail or mobile"><input id="lP" type="password" class="form-control mb-2" placeholder="Password"><input id="lR" type="number" class="form-control" placeholder="Royalty %">',
    showCancelButton:true,confirmButtonText:'Link',preConfirm:()=>({login:document.getElementById('lE').value,password:document.getElementById('lP').value,royalty_pct:document.getElementById('lR').value})})
    .then(r=>{ if(r.isConfirmed) AK.post(API+'link',r.value).then(x=>{ if(ok(x)){ AK.toast('success',x.message); OL.list(); } }); }); },
  edit(id){ const g=O.group.find(x=>+x.id===id); Swal.fire({title:esc(g.restaurant_name),html:'<input id="eL" class="form-control mb-2" placeholder="Label" value="'+esc(g.label||'')+'"><div class="row g-1 mb-2"><div class="col"><input id="eR" type="number" class="form-control" placeholder="Royalty %" value="'+(+g.royalty_pct)+'"></div><div class="col"><select id="eO" class="form-select"><option value="net">on net sales (no GST)</option><option value="gross">on gross sales</option></select></div></div>'
      +'<label class="form-check text-start"><input type="checkbox" class="form-check-input" id="eP" '+(+g.own_prices?'checked':'')+'> Branch keeps its own prices</label>',didOpen:()=>{ document.getElementById('eO').value=g.royalty_on||'net'; },
    showCancelButton:true,preConfirm:()=>({id,label:document.getElementById('eL').value,royalty_pct:document.getElementById('eR').value,royalty_on:document.getElementById('eO').value,own_prices:document.getElementById('eP').checked?1:''})})
    .then(r=>{ if(r.isConfirmed) AK.post(API+'link_save',r.value).then(x=>{ if(ok(x)) OL.list(); }); }); },
  unlink(id){ AK.confirm('Remove this branch from the group? Its account and data are kept; it will need its own plan.').then(y=>{ if(y) AK.post(API+'unlink',{id}).then(x=>{ if(ok(x)){ AK.toast('success',x.message); OL.list(); } }); }); },
  open(id){ AK.post(API+'switch',{id}).then(x=>{ if(ok(x)) location.href=x.data.redirect; }); },
  menu(){ OL.boot().then(()=>{ $('mpTargets').innerHTML=O.group.filter(g=>!g.is_hq).map(g=>'<label class="btn btn-outline-secondary btn-sm"><input type="checkbox" class="form-check-input me-1 mpT" value="'+g.id+'" checked> '+esc(g.restaurant_name)+'</label>').join('')||'<span class="text-muted small">Add a branch first.</span>'; }); },
  push(){ const t=[...document.querySelectorAll('.mpT:checked')].map(x=>+x.value); if(!t.length){ AK.toast('info','Choose a branch'); return; }
    const hide=$('mpHide').checked; (hide?AK.confirm('Dishes not in the HQ menu will be hidden at the branches. Continue?'):Promise.resolve(true)).then(y=>{ if(!y) return;
      AK.post(API+'menu_push',{targets:JSON.stringify(t),prices:document.querySelector('[name=mpPrice]:checked').value,add_new:$('mpAdd').checked?1:'',hide_missing:hide?1:''}).then(x=>{ if(ok(x)){ AK.toast('success','Menu sent'); $('mpOut').innerHTML=x.data.result.map(esc).join('<br>'); } }); }); },
  price(){ AK.get(API+'prices').then(r=>{ if(!ok(r)) return; PR=r.data; PR.changed={};
    $('prHead').innerHTML='<tr><th>Dish</th><th class="text-end">HQ</th>'+PR.outlets.map(o=>'<th style="min-width:110px">'+esc(o.name)+'</th>').join('')+'</tr>'; OL.priceRender(); }); },
  priceRender(){ const q=$('prSearch').value.toLowerCase();
    $('prBody').innerHTML=PR.items.filter(i=>!q||i.name.toLowerCase().includes(q)).map(i=>'<tr><td>'+esc(i.name)+'<div class="small text-muted">'+esc(i.cat||'')+'</div></td><td class="text-end">'+money(i.price)+'</td>'+PR.outlets.map(o=>{ const v=i.prices[o.id]; const k=o.id+'|'+i.name; const cv=PR.changed[k];
      return '<td>'+(v===null&&cv===undefined?'<span class="small text-muted">not on menu</span>':'<input type="number" step="0.01" class="form-control form-control-sm prI '+(cv!==undefined?'bg-warning-subtle':'')+'" data-o="'+o.id+'" data-n="'+esc(i.name)+'" value="'+(cv!==undefined?cv:v)+'">')+'</td>'; }).join('')+'</tr>').join('');
    document.querySelectorAll('.prI').forEach(inp=>inp.oninput=()=>{ PR.changed[inp.dataset.o+'|'+inp.dataset.n]=inp.value; inp.classList.add('bg-warning-subtle'); }); },
  priceSave(){ const ch=Object.entries(PR.changed||{}).map(([k,v])=>{ const i=k.indexOf('|'); return {outlet:+k.slice(0,i),name:k.slice(i+1),price:v}; }); if(!ch.length){ AK.toast('info','No changes'); return; }
    AK.post(API+'price_save',{changes:JSON.stringify(ch)}).then(x=>{ if(ok(x)){ AK.toast('success',x.message); OL.price(); } }); },
  roy(){ const m=$('ryMonth').value; $('ryCsv').href=API+'royalty&format=csv&month='+m; AK.get(API+'royalty&month='+m).then(r=>{ if(!ok(r)) return;
    $('ryRows').innerHTML=r.data.rows.map(x=>'<tr><td><b>'+esc(x.name)+'</b></td><td class="text-end">'+x.orders+'</td><td class="text-end">'+money(x.base)+' <span class="small text-muted">'+esc(x.royalty_on)+'</span></td><td class="text-end">'+x.pct+'%</td><td class="text-end fw-bold">'+money(x.amount)+'</td><td class="text-end">'+money(x.paid)+(x.paid_on?'<div class="small text-muted">'+esc(x.paid_on)+'</div>':'')+'</td><td class="text-end '+(x.due>0?'text-danger fw-bold':'text-success')+'">'+money(x.due)+'</td>'
      +'<td class="text-end">'+(r.data.is_hq?'<button class="btn btn-sm btn-outline-success" onclick="OL.royPay('+x.child_id+','+x.amount+')">Paid</button>':'')+'</td></tr>').join('')||'<tr><td colspan="8" class="text-center text-muted py-3">No branches.</td></tr>'; }); },
  royPay(id,amt){ Swal.fire({title:'Royalty received',input:'number',inputValue:amt,showCancelButton:true}).then(r=>{ if(r.isConfirmed) AK.post(API+'royalty_pay',{id,month:$('ryMonth').value,amount:r.value}).then(x=>{ if(ok(x)) OL.roy(); }); }); },
  stock(){ OL.boot().then(()=>AK.get(API+'transfers')).then(r=>{ if(!ok(r)) return; MATS=r.data.materials;
    $('stNoInv').classList.toggle('d-none',!!(O.has_inventory&&MATS.length));
    $('stTo').innerHTML=r.data.destinations.map(d=>'<option value="'+d.id+'">To: '+esc(d.name)+'</option>').join('')||'<option value="">No other outlet</option>';
    if(!$('stLines').children.length) OL.stLine();
    $('stRows').innerHTML=r.data.rows.map(t=>'<div class="border rounded p-2 mb-2"><div class="d-flex justify-content-between"><b>#'+t.id+' '+esc(t.from_name)+' → '+esc(t.to_name)+'</b><span class="badge bg-'+({sent:'warning text-dark',received:'success',cancelled:'secondary'}[t.status])+'">'+esc(t.status)+'</span></div>'
      +'<div class="small text-muted">'+esc(t.created_at.slice(0,16))+' · value '+money(t.value)+(t.note?' · '+esc(t.note):'')+'</div><div class="small">'+t.lines.map(l=>esc(l.name)+' '+(+l.qty)+' '+esc(l.unit)+(l.recv_qty!==null&&+l.recv_qty!==+l.qty?' <span class="text-danger">(got '+(+l.recv_qty)+')</span>':'')).join(', ')+'</div>'
      +(t.can_receive?'<button class="btn btn-sm btn-success mt-1" onclick=\'OL.stRecv('+t.id+','+JSON.stringify(t.lines.map(l=>[l.name,l.qty,l.unit])).replace(/'/g,'&#39;')+')\'><i class="bi bi-box-arrow-in-down"></i> Receive</button>':'')
      +(t.can_cancel?' <button class="btn btn-sm btn-outline-danger mt-1" onclick="OL.stCancel('+t.id+')">Cancel</button>':'')+'</div>').join('')||'<span class="small text-muted">No transfers yet.</span>'; }); },
  stLine(){ const d=document.createElement('div'); d.className='d-flex gap-1 mb-1 stL'; d.innerHTML='<select class="form-select form-select-sm sM">'+MATS.map(m=>'<option value="'+m.id+'">'+esc(m.name)+' ('+(+m.stock)+' '+esc(m.unit)+')</option>').join('')+'</select><input type="number" step="0.001" class="form-control form-control-sm sQ" style="max-width:100px" placeholder="Qty"><button class="btn btn-sm btn-light" onclick="this.parentNode.remove()">×</button>'; $('stLines').appendChild(d); },
  stSend(){ const lines=[...document.querySelectorAll('.stL')].map(d=>({material_id:d.querySelector('.sM').value,qty:d.querySelector('.sQ').value})).filter(l=>+l.qty>0);
    AK.post(API+'transfer_send',{to_id:$('stTo').value,lines:JSON.stringify(lines),note:$('stNote').value}).then(x=>{ if(ok(x)){ AK.toast('success',x.message); $('stLines').innerHTML=''; $('stNote').value=''; OL.stock(); } }); },
  stRecv(id,lines){ AK.confirm('Receive this stock into your inventory?').then(y=>{ if(y) AK.post(API+'transfer_receive',{id}).then(x=>{ if(ok(x)){ AK.toast('success',x.message); OL.stock(); } }); }); },
  stCancel(id){ AK.confirm('Cancel this transfer and return the stock?').then(y=>{ if(y) AK.post(API+'transfer_cancel',{id}).then(x=>{ if(ok(x)) OL.stock(); }); }); }
};
$('olFrom').value=$('olTo').value=iso(new Date()); $('ryMonth').value=iso(new Date()).slice(0,7); $('prSearch').oninput=()=>OL.priceRender();
const LOAD={list:OL.list,menu:OL.menu,price:OL.price,roy:OL.roy,stock:OL.stock};
function show(k){ document.querySelectorAll('.ol-pane').forEach(p=>p.classList.add('d-none')); $('p-'+k).classList.remove('d-none');
  document.querySelectorAll('#olTabs .nav-link').forEach(a=>a.classList.toggle('active',a.dataset.tab===k)); LOAD[k](); history.replaceState(null,'','#'+k); }
document.querySelectorAll('#olTabs .nav-link').forEach(a=>a.addEventListener('click',e=>{ e.preventDefault(); show(a.dataset.tab); }));
OL.boot().then(()=>{ const h=location.hash.slice(1); const def=O.is_hq?'list':'roy'; show(LOAD[h]&&(O.is_hq||['roy','stock'].includes(h))?h:def); });
})();
</script>
JS;
require __DIR__ . '/_footer.php';
