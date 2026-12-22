<?php
/**
 * Client — Business (v1.21): cloud-kitchen brands, owner approval, corporate
 * monthly bills, catering / party / banquet bookings.
 */
$pageTitle = 'Business';
$activeNav = 'business';
require __DIR__ . '/_header.php';
$tidp = (int)currentTenantId();
$tabs = ['brand' => [['cloud_brands'], 'bi-shop-window', 'Brands (Cloud Kitchen)'], 'appr' => [['approvals'], 'bi-shield-check', 'Owner Approval'],
         'corp' => [['corporate'], 'bi-building', 'Company Accounts'], 'ev' => [['catering', 'banquet'], 'bi-calendar-event', 'Party & Banquet']];
$on = array_filter($tabs, fn($t) => (bool)array_filter($t[0], fn($f) => planHasFeature($tidp, $f)));
if (!$on) { echo clientUpgradeCard('cloud_brands'); require __DIR__ . '/_footer.php'; exit; }
$first = array_key_first($on);
?>
<style>.bz-logo{width:42px;height:42px;border-radius:10px;object-fit:cover;background:#f1f3f5}.ev-day{min-height:86px;font-size:.78rem;vertical-align:top}.ev-day .d{font-weight:700}
.ev-chip{display:block;border-radius:6px;padding:2px 5px;margin-top:2px;color:#fff;cursor:pointer;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.st-enquiry{background:#f59e0b}.st-confirmed{background:#16a34a}.st-completed{background:#64748b}.st-cancelled{background:#dc2626;text-decoration:line-through}
.swal2-html-container .form-label{font-size:.82rem;margin-bottom:2px;text-align:left;display:block}</style>
<ul class="nav nav-pills flex-wrap gap-1 mb-3" id="bzTabs">
  <?php foreach ($on as $k => $t): ?><li class="nav-item"><a class="nav-link <?= $k === $first ? 'active' : '' ?>" href="#" data-tab="<?= $k ?>"><i class="bi <?= $t[1] ?>"></i> <?= e($t[2]) ?></a></li><?php endforeach; ?>
</ul>

<!-- BRANDS -->
<div class="bz-pane d-none" id="p-brand">
  <div class="alert alert-light border small">One kitchen, many brands: give each brand its own name, logo and menu link (for Swiggy/Zomato or Instagram). Orders show the brand on the kitchen screen and in reports.</div>
  <div class="row g-3">
    <div class="col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-body">
      <div class="d-flex mb-2"><h6 class="mb-0">Brands</h6><button class="btn btn-sm btn-primary ms-auto" onclick="BZ.brandForm()"><i class="bi bi-plus"></i> Add brand</button></div>
      <div id="brList"></div>
    </div></div></div>
    <div class="col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-body">
      <div class="d-flex mb-2"><h6 class="mb-0">Which categories belong to which brand?</h6><button class="btn btn-sm btn-success ms-auto" onclick="BZ.saveMap()">Save</button></div>
      <div class="table-responsive" style="max-height:420px"><table class="table table-sm align-middle mb-0"><tbody id="brCats"></tbody></table></div>
    </div></div></div>
  </div>
  <div class="card border-0 shadow-sm mt-3"><div class="card-body">
    <div class="d-flex flex-wrap gap-2 align-items-center mb-2"><h6 class="mb-0">Brand-wise sales</h6><input type="date" id="brFrom" class="form-control form-control-sm" style="max-width:160px"><input type="date" id="brTo" class="form-control form-control-sm" style="max-width:160px"><button class="btn btn-sm btn-outline-secondary" onclick="BZ.brandReport()">Show</button></div>
    <div class="table-responsive"><table class="table align-middle mb-0"><thead class="table-light"><tr><th>Brand</th><th class="text-end">Orders</th><th class="text-end">Sales</th><th class="text-end">Avg bill</th><th>Top dishes</th></tr></thead><tbody id="brRep"></tbody></table></div>
  </div></div>
</div>

<!-- APPROVALS -->
<div class="bz-pane d-none" id="p-appr">
  <div class="row g-3">
    <div class="col-lg-4"><div class="card border-0 shadow-sm"><div class="card-body">
      <h6>Rules</h6>
      <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" id="apOn"><label class="form-check-label" for="apOn">Ask me before big discounts, item removal, NC bills and cancels</label></div>
      <label class="form-label small mb-0">Discount more than (%)</label><input type="number" id="apPct" class="form-control form-control-sm mb-2" min="0" max="100">
      <label class="form-label small mb-0">Or amount more than (₹)</label><input type="number" id="apAmt" class="form-control form-control-sm mb-2" min="0">
      <label class="form-label small mb-0">Send requests to WhatsApp</label><input type="tel" id="apMob" class="form-control form-control-sm mb-1" maxlength="10"><div class="small text-muted mb-2" id="apMobHint"></div>
      <div class="form-check mb-3"><input class="form-check-input" type="checkbox" id="apPin"><label class="form-check-label small" for="apPin">Manager PIN can also allow it (when I am not reachable)</label></div>
      <button class="btn btn-primary btn-sm" onclick="BZ.apprSave()">Save rules</button>
    </div></div></div>
    <div class="col-lg-8"><div class="card border-0 shadow-sm"><div class="card-body">
      <div class="d-flex mb-2"><h6 class="mb-0">Requests</h6><span class="badge bg-danger ms-2 d-none" id="apPend"></span><button class="btn btn-sm btn-outline-secondary ms-auto" onclick="BZ.apprList()"><i class="bi bi-arrow-clockwise"></i></button></div>
      <div class="table-responsive"><table class="table align-middle mb-0"><thead class="table-light"><tr><th>When</th><th>What</th><th>Asked by</th><th class="text-end">Amount</th><th>Status</th><th></th></tr></thead><tbody id="apRows"></tbody></table></div>
    </div></div></div>
  </div>
</div>

<!-- CORPORATE -->
<div class="bz-pane d-none" id="p-corp">
  <div class="alert alert-light border small">Companies / offices eat now and pay once a month. Add their orders here (or attach a counter bill by its number), then make one monthly bill, send it on WhatsApp and mark it paid.</div>
  <div class="card border-0 shadow-sm mb-3"><div class="card-body">
    <div class="d-flex mb-2"><h6 class="mb-0">Companies</h6><button class="btn btn-sm btn-primary ms-auto" onclick="BZ.corpForm()"><i class="bi bi-plus"></i> Add company</button></div>
    <div class="table-responsive"><table class="table align-middle mb-0"><thead class="table-light"><tr><th>Company</th><th>Contact</th><th class="text-end">Discount</th><th class="text-end">This month</th><th class="text-end">Unpaid</th><th class="text-end"></th></tr></thead><tbody id="coRows"></tbody></table></div>
  </div></div>
  <div class="card border-0 shadow-sm d-none" id="coMonthCard"><div class="card-body">
    <div class="d-flex flex-wrap gap-2 align-items-center mb-2"><h6 class="mb-0" id="coTitle"></h6><input type="month" id="coMonth" class="form-control form-control-sm" style="max-width:160px">
      <div class="ms-auto d-flex flex-wrap gap-1" id="coActs"></div></div>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead class="table-light"><tr><th>Date</th><th>Bill</th><th>Person</th><th class="text-end">Total</th><th>Status</th><th></th></tr></thead><tbody id="coOrders"></tbody></table></div>
    <div class="mt-2 small" id="coSum"></div>
  </div></div>
</div>

<!-- EVENTS -->
<div class="bz-pane d-none" id="p-ev">
  <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
    <button class="btn btn-sm btn-outline-secondary" onclick="BZ.evMove(-1)"><i class="bi bi-chevron-left"></i></button><h6 class="mb-0" id="evMonthLbl" style="min-width:130px;text-align:center"></h6><button class="btn btn-sm btn-outline-secondary" onclick="BZ.evMove(1)"><i class="bi bi-chevron-right"></i></button>
    <span class="small text-muted ms-2" id="evSum"></span>
    <div class="ms-auto d-flex gap-1"><button class="btn btn-sm btn-outline-secondary" onclick="BZ.setup()"><i class="bi bi-gear"></i> Halls & packages</button><button class="btn btn-sm btn-primary" onclick="BZ.evForm()"><i class="bi bi-plus"></i> New booking</button></div>
  </div>
  <div class="row g-3">
    <div class="col-lg-8"><div class="card border-0 shadow-sm"><div class="card-body p-2"><div class="table-responsive"><table class="table table-bordered mb-0" id="evCal"></table></div>
      <div class="small mt-1"><span class="ev-chip st-enquiry d-inline-block">Enquiry</span> <span class="ev-chip st-confirmed d-inline-block">Confirmed</span> <span class="ev-chip st-completed d-inline-block">Completed</span></div></div></div></div>
    <div class="col-lg-4"><div class="card border-0 shadow-sm"><div class="card-body"><h6>Next 14 days</h6><div id="evUp" class="small"></div></div></div></div>
  </div>
  <div class="card border-0 shadow-sm mt-3"><div class="card-body">
    <div class="table-responsive"><table class="table align-middle mb-0"><thead class="table-light"><tr><th>Date</th><th>Booking</th><th>Guests</th><th>Hall / venue</th><th class="text-end">Total</th><th class="text-end">Received</th><th class="text-end">Balance</th><th>Status</th></tr></thead><tbody id="evRows"></tbody></table></div>
  </div></div>
</div>
<?php
$pageScript = <<<'JS'
<script>
(function(){
const B=AK.base, API=B+'/api/biz.php?action=';
const esc=s=>(s==null?'':String(s)).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const money=n=>'₹'+Number(n||0).toLocaleString('en-IN',{maximumFractionDigits:2});
const $=id=>document.getElementById(id);
const ok=r=>{ if(r&&r.status==='success') return true; AK.toast('error',(r&&r.message)||'Error'); return false; };
const done=r=>{ if(ok(r)){ AK.toast('success',r.message||'Saved'); return true; } return false; };
const today=new Date(Date.now()-new Date().getTimezoneOffset()*60000).toISOString().slice(0,10);
const dt=s=>s?new Date(s.replace(' ','T')).toLocaleString([], {day:'2-digit',month:'short',hour:'2-digit',minute:'2-digit'}):'';
const dd=s=>s?new Date(s+'T00:00').toLocaleDateString([], {weekday:'short',day:'2-digit',month:'short'}):'';
const f=(id,label,val,type,extra)=>`<div class="mb-2"><label class="form-label" for="${id}">${label}</label><input id="${id}" type="${type||'text'}" class="form-control form-control-sm" value="${esc(val==null?'':val)}" ${extra||''}></div>`;
const swalForm=(title,html,pre,width)=>Swal.fire({title,html,width:width||560,showCancelButton:true,confirmButtonText:'Save',focusConfirm:false,preConfirm:pre});
let BR={brands:[],categories:[]}, CO={rows:[],items:[],cur:null}, EV={month:today.slice(0,7),halls:[],packages:[],tax:5,banquet:false,catering:false};

const BZ=window.BZ={
  // ---------------- brands
  brands(){ return AK.get(API+'brands').then(r=>{ if(!ok(r)) return; BR=r.data;
    $('brList').innerHTML=BR.brands.length?BR.brands.map(b=>`<div class="d-flex align-items-center gap-2 border-bottom py-2">${b.logo_url?`<img src="${esc(b.logo_url)}" class="bz-logo">`:`<span class="bz-logo d-inline-grid" style="place-items:center;background:${esc(b.color||'#eee')}"><i class="bi bi-shop"></i></span>`}
      <div class="flex-grow-1"><b>${esc(b.name)}</b> ${+b.active?'':'<span class="badge bg-secondary">Off</span>'}<div class="small text-muted text-truncate" style="max-width:280px">${esc(b.menu_url)}</div></div>
      <button class="btn btn-sm btn-outline-secondary" title="Copy menu link" onclick="navigator.clipboard.writeText('${esc(b.menu_url)}');AK.toast('success','Link copied')"><i class="bi bi-clipboard"></i></button>
      <a class="btn btn-sm btn-outline-secondary" target="_blank" href="${esc(b.menu_url)}"><i class="bi bi-box-arrow-up-right"></i></a>
      <button class="btn btn-sm btn-outline-primary" onclick="BZ.brandForm(${b.id})"><i class="bi bi-pencil"></i></button>
      <button class="btn btn-sm btn-outline-danger" onclick="BZ.brandDel(${b.id})"><i class="bi bi-trash"></i></button></div>`).join(''):'<p class="text-muted small mb-0">No brands yet. Add your first brand (e.g. "Pizza Hub", "Chai Point").</p>';
    const opts=b=>'<option value="0">— Main restaurant —</option>'+BR.brands.filter(x=>+x.active).map(x=>`<option value="${x.id}" ${+b===+x.id?'selected':''}>${esc(x.name)}</option>`).join('');
    $('brCats').innerHTML=BR.categories.map(c=>`<tr><td>${esc(c.name)} <span class="text-muted small">(${c.dishes})</span></td><td style="width:55%"><select class="form-select form-select-sm" data-cat="${c.id}">${opts(c.brand_id)}</select></td></tr>`).join('')||'<tr><td class="text-muted small">Add menu categories first.</td></tr>';
  }); },
  brandForm(id){ const b=BR.brands.find(x=>+x.id===+id)||{active:1,color:'#e63946'};
    swalForm(id?'Edit brand':'New brand',f('bN','Brand name *',b.name)+f('bC','Link name (a-z, 0-9)',b.code,'text','placeholder="auto"')+f('bT','Tagline',b.tagline)+
      `<div class="row"><div class="col">${f('bCol','Colour',b.color||'#e63946','color')}</div><div class="col"><label class="form-label">Logo</label><input type="file" id="bL" accept="image/*" class="form-control form-control-sm"></div></div>
       <div class="form-check text-start"><input type="checkbox" class="form-check-input" id="bA" ${+b.active?'checked':''}><label class="form-check-label" for="bA">Active</label></div>`,()=>{
      const fd=new FormData(); fd.append('id',id||0); fd.append('name',$('bN').value); fd.append('code',$('bC').value); fd.append('tagline',$('bT').value); fd.append('color',$('bCol').value); fd.append('active',$('bA').checked?1:0);
      if($('bL').files[0]) fd.append('logo',$('bL').files[0]);
      return AK.post(API+'brand_save',fd).then(r=>{ if(!done(r)) return false; BZ.brands(); }); }); },
  brandDel(id){ AK.confirm('Delete this brand? Its categories go back to the main restaurant.').then(y=>{ if(y) AK.post(API+'brand_delete',{id}).then(r=>{ done(r); BZ.brands(); }); }); },
  saveMap(){ const map={}; document.querySelectorAll('#brCats select').forEach(s=>map[s.dataset.cat]=s.value); AK.post(API+'brand_cats',{map:JSON.stringify(map)}).then(r=>{ done(r); BZ.brands(); }); },
  brandReport(){ AK.get(API+'brand_report&from='+$('brFrom').value+'&to='+$('brTo').value).then(r=>{ if(!ok(r)) return;
    $('brRep').innerHTML=r.data.rows.map(x=>`<tr><td><b>${esc(x.name)}</b></td><td class="text-end">${x.orders}</td><td class="text-end">${money(x.sales)}</td><td class="text-end">${money(x.avg_bill)}</td><td class="small">${esc(x.top.join(', '))}</td></tr>`).join('')||'<tr><td colspan="5" class="text-muted small">No orders in these dates.</td></tr>'; }); },

  // ---------------- approvals
  appr(){ AK.get(API+'appr_settings').then(r=>{ if(!ok(r)) return; const c=r.data; $('apOn').checked=c.on; $('apPct').value=c.disc_pct; $('apAmt').value=c.amount; $('apPin').checked=c.pin_ok; $('apMob').value=c.mobile||'';
      $('apMobHint').textContent=c.owner_mobile?('Empty = your number '+c.owner_mobile):'Add a mobile here (or in Settings).'; }); BZ.apprList(); },
  apprSave(){ AK.post(API+'appr_settings',{on:$('apOn').checked?1:0,disc_pct:$('apPct').value,amount:$('apAmt').value,pin_ok:$('apPin').checked?1:0,mobile:$('apMob').value}).then(done); },
  apprList(){ AK.get(API+'appr_list').then(r=>{ if(!ok(r)) return; const K=r.data.kinds;
    $('apPend').textContent=r.data.pending+' pending'; $('apPend').classList.toggle('d-none',!r.data.pending);
    const SB={pending:'warning text-dark',approved:'success',used:'success',rejected:'danger',expired:'secondary'};
    $('apRows').innerHTML=r.data.rows.map(a=>`<tr><td class="small">${dt(a.created_at)}</td><td><b>${esc(K[a.kind]||a.kind)}</b>${a.order_no?' · #'+esc(a.order_no):''}<div class="small text-muted">${esc(a.detail||'')}${a.reason?' — '+esc(a.reason):''}</div></td>
      <td class="small">${esc(a.by_name||'')}</td><td class="text-end">${money(a.amount)}</td><td><span class="badge bg-${SB[a.status]||'secondary'}">${esc(a.status)}</span>${a.decided_via?'<div class="small text-muted">'+esc(a.decided_via)+'</div>':''}</td>
      <td class="text-end text-nowrap">${a.status==='pending'?`<button class="btn btn-sm btn-success" onclick="BZ.decide(${a.id},1)">Approve</button> <button class="btn btn-sm btn-outline-danger" onclick="BZ.decide(${a.id},0)">Reject</button>`:''}</td></tr>`).join('')||'<tr><td colspan="6" class="text-muted small">No requests yet. When staff try a big discount / cancel, the request comes here and on your WhatsApp.</td></tr>'; }); },
  decide(id,a){ AK.post(API+'appr_decide',{id,approve:a}).then(r=>{ done(r); BZ.apprList(); }); },

  // ---------------- corporate
  corp(){ return AK.get(API+'corp_list').then(r=>{ if(!ok(r)) return; CO.rows=r.data.rows; CO.items=r.data.items;
    $('coRows').innerHTML=CO.rows.map(c=>`<tr class="${+c.active?'':'text-muted'}"><td><b>${esc(c.name)}</b>${c.gstin?'<div class="small text-muted">GSTIN '+esc(c.gstin)+'</div>':''}</td><td class="small">${esc(c.contact_name||'')} ${esc(c.mobile||'')}</td>
      <td class="text-end">${+c.discount_pct?c.discount_pct+'%':'—'}</td><td class="text-end">${money(c.this_month)}</td><td class="text-end ${c.due>0?'text-danger fw-bold':''}">${money(c.due)}${+c.credit_limit?'<div class="small text-muted">limit '+money(c.credit_limit)+'</div>':''}</td>
      <td class="text-end text-nowrap">${+c.active?`<button class="btn btn-sm btn-primary" onclick="BZ.corpOrder(${c.id})"><i class="bi bi-bag-plus"></i> Order</button> <button class="btn btn-sm btn-outline-secondary" onclick="BZ.corpTag(${c.id})" title="Attach a counter bill"><i class="bi bi-link-45deg"></i></button> `:''}
      <button class="btn btn-sm btn-outline-dark" onclick="BZ.corpOpen(${c.id})"><i class="bi bi-receipt"></i> Month</button> <button class="btn btn-sm btn-outline-primary" onclick="BZ.corpForm(${c.id})"><i class="bi bi-pencil"></i></button></td></tr>`).join('')||'<tr><td colspan="6" class="text-muted small">No companies yet.</td></tr>';
    if(CO.cur) BZ.corpMonth(); }); },
  corpForm(id){ const c=CO.rows.find(x=>+x.id===+id)||{active:1,discount_pct:0,credit_limit:0};
    swalForm(id?'Edit company':'New company',f('cN','Company name *',c.name)+`<div class="row"><div class="col">${f('cP','Contact person',c.contact_name)}</div><div class="col">${f('cM','Mobile (WhatsApp)',c.mobile,'tel','maxlength="10"')}</div></div>`+
      `<div class="row"><div class="col">${f('cG','GSTIN',c.gstin)}</div><div class="col">${f('cE','E-mail',c.email,'email')}</div></div>`+f('cA','Address',c.address)+
      `<div class="row"><div class="col">${f('cD','Discount %',c.discount_pct,'number','min="0" max="50"')}</div><div class="col">${f('cL','Credit limit ₹ (0 = none)',c.credit_limit,'number','min="0"')}</div></div>
      <div class="d-flex justify-content-between"><div class="form-check"><input type="checkbox" class="form-check-input" id="cAc" ${+c.active?'checked':''}><label class="form-check-label" for="cAc">Active</label></div>${id?`<a href="#" class="small text-danger" onclick="Swal.close();BZ.corpDel(${id});return false">Switch off</a>`:''}</div>`,()=>
      AK.post(API+'corp_save',{id:id||0,name:$('cN').value,contact_name:$('cP').value,mobile:$('cM').value,gstin:$('cG').value,email:$('cE').value,address:$('cA').value,discount_pct:$('cD').value,credit_limit:$('cL').value,active:$('cAc').checked?1:0}).then(r=>{ if(!done(r)) return false; BZ.corp(); })); },
  corpDel(id){ AK.post(API+'corp_delete',{id}).then(r=>{ done(r); BZ.corp(); }); },
  corpOrder(id){ const c=CO.rows.find(x=>+x.id===+id); let lines=[];
    const opts=CO.items.map(i=>`<option value="${i.id}">${esc(i.name)} — ${money(+i.discount_price>0?i.discount_price:i.price)}</option>`).join('');
    Swal.fire({title:'Order for '+esc(c.name),width:620,showCancelButton:true,confirmButtonText:'Add to monthly bill',html:`<div class="d-flex gap-1 mb-2"><select id="oI" class="form-select form-select-sm">${opts}</select><input id="oQ" type="number" value="1" min="1" class="form-control form-control-sm" style="width:80px"><button type="button" class="btn btn-sm btn-primary" id="oAdd">Add</button></div>
      <table class="table table-sm text-start"><tbody id="oL"></tbody></table>${f('oE','Employee / person (optional)','')}${f('oNote','Note','')}${+c.discount_pct?'<div class="small text-muted">Company discount '+c.discount_pct+'% will apply.</div>':''}`,
      didOpen(){ const draw=()=>{ $('oL').innerHTML=lines.map((l,k)=>`<tr><td>${esc(l.name)}</td><td>×${l.qty}</td><td class="text-end">${money(l.price*l.qty)}</td><td><a href="#" data-k="${k}" class="text-danger">✕</a></td></tr>`).join('')+(lines.length?`<tr><th colspan="2">Food total</th><th class="text-end">${money(lines.reduce((s,l)=>s+l.price*l.qty,0))}</th><th></th></tr>`:'');
          document.querySelectorAll('#oL a[data-k]').forEach(a=>a.onclick=e=>{e.preventDefault();lines.splice(+a.dataset.k,1);draw();}); };
        $('oAdd').onclick=()=>{ const it=CO.items.find(i=>+i.id===+$('oI').value); const q=Math.max(1,+$('oQ').value||1); const ex=lines.find(l=>l.id===+it.id); if(ex) ex.qty+=q; else lines.push({id:+it.id,name:it.name,qty:q,price:+(+it.discount_price>0?it.discount_price:it.price)}); draw(); }; draw(); },
      preConfirm(){ if(!lines.length){ Swal.showValidationMessage('Add at least one dish'); return false; }
        return AK.post(API+'corp_order',{corporate_id:id,items:JSON.stringify(lines.map(l=>({id:l.id,qty:l.qty}))),emp_name:$('oE').value,note:$('oNote').value}).then(r=>{ if(!done(r)) return false; BZ.corp(); }); }}); },
  corpTag(id){ swalForm('Attach a counter bill',f('tN','Bill / order number *','')+f('tE','Employee / person','')+'<div class="small text-muted">The bill must be unpaid. It will be collected in the monthly bill.</div>',()=>
      AK.post(API+'corp_tag',{corporate_id:id,order_no:$('tN').value,emp_name:$('tE').value}).then(r=>{ if(!done(r)) return false; BZ.corp(); }),460); },
  corpOpen(id){ CO.cur=id; $('coMonthCard').classList.remove('d-none'); if(!$('coMonth').value) $('coMonth').value=today.slice(0,7); BZ.corpMonth(); $('coMonthCard').scrollIntoView({behavior:'smooth'}); },
  corpMonth(){ const id=CO.cur, m=$('coMonth').value; AK.get(API+'corp_month&corporate_id='+id+'&month='+m).then(r=>{ if(!ok(r)) return; const d=r.data, inv=d.invoice, s=d.sum;
    $('coTitle').textContent=d.corp.name+' — monthly bill';
    $('coOrders').innerHTML=d.rows.map(o=>`<tr><td class="small">${dt(o.created_at)}</td><td>${esc(o.order_no)}</td><td class="small">${esc(o.emp_name||'')}</td><td class="text-end">${money(o.total)}</td><td>${o.payment_status==='paid'?'<span class="badge bg-success">paid</span>':(o.invoice_id?'<span class="badge bg-info text-dark">on bill</span>':'<span class="badge bg-warning text-dark">open</span>')}</td>
      <td class="text-end">${o.payment_status!=='paid'?`<a href="#" class="small text-danger" onclick="BZ.untag(${o.id});return false">remove</a>`:''}</td></tr>`).join('')||'<tr><td colspan="6" class="text-muted small">No orders in this month.</td></tr>';
    $('coSum').innerHTML=`<b>${s.orders}</b> orders on the bill · food ${money(s.subtotal)}${s.discount>0?' · discount −'+money(s.discount):''} · GST ${money(s.tax)} · <b>Total ${money(s.total)}</b>`+(inv?` · Bill <b>${esc(inv.inv_no)}</b> ${inv.status==='paid'?'<span class="badge bg-success">PAID '+esc(inv.paid_on)+'</span>':'<span class="badge bg-warning text-dark">unpaid</span>'}`:'');
    const pr=B+'/api/biz.php?action=corp_print&corporate_id='+id+'&month='+m;
    $('coActs').innerHTML=(!inv||inv.status!=='paid'?`<button class="btn btn-sm btn-primary" onclick="BZ.corpInv()"><i class="bi bi-receipt"></i> ${inv?'Update':'Make'} monthly bill</button>`:'')+
      `<a class="btn btn-sm btn-outline-secondary" target="_blank" href="${pr}"><i class="bi bi-printer"></i> Print</a>`+(inv?`<button class="btn btn-sm btn-outline-success" onclick="BZ.corpSend()"><i class="bi bi-whatsapp"></i> Send</button>`:'')+
      (inv&&inv.status!=='paid'?`<button class="btn btn-sm btn-success" onclick="BZ.corpPay(${inv.id},${inv.total})"><i class="bi bi-cash"></i> Mark paid</button>`:''); }); },
  corpInv(){ AK.post(API+'corp_invoice',{corporate_id:CO.cur,month:$('coMonth').value}).then(r=>{ done(r); BZ.corp(); }); },
  corpSend(){ AK.post(API+'corp_send',{corporate_id:CO.cur,month:$('coMonth').value}).then(done); },
  corpPay(inv,total){ swalForm('Payment received',`<p>Amount <b>${money(total)}</b></p><div class="mb-2"><label class="form-label">Mode</label><select id="pM" class="form-select form-select-sm"><option value="bank">Bank transfer</option><option value="upi">UPI</option><option value="cheque">Cheque</option><option value="cash">Cash</option><option value="card">Card</option></select></div>`+f('pR','Reference / UTR','')+f('pD','Date',today,'date'),()=>
      AK.post(API+'corp_pay',{invoice_id:inv,mode:$('pM').value,ref:$('pR').value,paid_on:$('pD').value}).then(r=>{ if(!done(r)) return false; BZ.corp(); }),440); },
  untag(oid){ AK.confirm('Remove this bill from the company account?').then(y=>{ if(y) AK.post(API+'corp_untag',{order_id:oid}).then(r=>{ done(r); BZ.corp(); }); }); },

  // ---------------- events
  evBoot(){ return AK.get(API+'halls').then(r=>{ if(!ok(r)) return; EV.halls=r.data.halls; EV.packages=r.data.packages; EV.tax=r.data.tax_pct; EV.banquet=r.data.banquet; EV.catering=r.data.catering; }); },
  ev(){ return (EV.halls.length||EV.packages.length?Promise.resolve():BZ.evBoot()).then(()=>AK.get(API+'ev_list&month='+EV.month)).then(r=>{ if(!ok(r)) return; const d=r.data;
    const m=new Date(EV.month+'-01T00:00'); $('evMonthLbl').textContent=m.toLocaleDateString([], {month:'long',year:'numeric'});
    $('evSum').textContent=d.sum.count+' bookings · '+d.sum.guests+' guests · '+money(d.sum.value)+' (received '+money(d.sum.paid)+')';
    const by={}; d.rows.forEach(e=>(by[e.event_date]=by[e.event_date]||[]).push(e));
    const first=(m.getDay()+6)%7, days=new Date(m.getFullYear(),m.getMonth()+1,0).getDate();
    let h='<thead class="table-light"><tr>'+['Mon','Tue','Wed','Thu','Fri','Sat','Sun'].map(x=>'<th class="small text-center">'+x+'</th>').join('')+'</tr></thead><tbody><tr>';
    for(let i=0;i<first;i++) h+='<td class="ev-day bg-light"></td>';
    for(let dday=1;dday<=days;dday++){ const iso=EV.month+'-'+String(dday).padStart(2,'0'); if((first+dday-1)%7===0&&dday>1) h+='</tr><tr>';
      h+=`<td class="ev-day ${iso===today?'table-warning':''}" ondblclick="BZ.evForm(0,'${iso}')"><span class="d">${dday}</span>${(by[iso]||[]).map(e=>`<span class="ev-chip st-${e.status}" title="${esc(e.title)}" onclick="BZ.evForm(${e.id})">${esc((e.slot||'').slice(0,1).toUpperCase())} · ${esc(e.title)}</span>`).join('')}</td>`; }
    h+='</tr></tbody>'; $('evCal').innerHTML=h;
    $('evUp').innerHTML=d.upcoming.map(e=>`<div class="border-bottom py-1" role="button" onclick="BZ.evForm(${e.id})"><b>${dd(e.event_date)}</b> · ${esc(e.title)}<div class="text-muted">${e.guests} guests${e.hall_name?' · '+esc(e.hall_name):''} · <span class="badge st-${e.status}">${e.status}</span></div></div>`).join('')||'<span class="text-muted">Nothing booked.</span>';
    $('evRows').innerHTML=d.rows.map(e=>`<tr role="button" onclick="BZ.evForm(${e.id})"><td class="small text-nowrap">${dd(e.event_date)}<div class="text-muted">${esc(e.slot)}</div></td><td><b>${esc(e.title)}</b><div class="small text-muted">${esc(e.customer_name)} ${esc(e.mobile||'')}</div></td><td>${e.guests}</td><td class="small">${esc(e.hall_name||e.venue||'')}</td>
      <td class="text-end">${money(e.total)}</td><td class="text-end">${money(e.paid)}</td><td class="text-end ${e.due>0&&e.status!=='cancelled'?'text-danger':''}">${money(e.due)}</td><td><span class="badge st-${e.status}">${e.status}</span></td></tr>`).join('')||'<tr><td colspan="8" class="text-muted small">No bookings this month. Double-click a date or press “New booking”.</td></tr>'; }); },
  evMove(n){ const m=new Date(EV.month+'-01T00:00'); m.setMonth(m.getMonth()+n); EV.month=m.getFullYear()+'-'+String(m.getMonth()+1).padStart(2,'0'); BZ.ev(); },
  evForm(id,date){ const load=id?AK.get(API+'ev_get&id='+id).then(r=>ok(r)?r.data:null):Promise.resolve({kind:EV.catering?'party':'banquet',event_date:date||today,slot:'dinner',guests:50,tax_pct:EV.tax,status:'enquiry',extras:[],payments:[],paid:0});
    load.then(e=>{ if(!e) return; let extras=(e.extras||[]).slice();
      const kinds=(EV.catering?[['party','Party at restaurant'],['catering','Outdoor catering']]:[]).concat(EV.banquet?[['banquet','Banquet / hall']]:[]);
      const halls='<option value="0">— no hall —</option>'+EV.halls.filter(h=>+h.active||+h.id===+e.hall_id).map(h=>`<option value="${h.id}" data-rent="${h.rent}" ${+h.id===+e.hall_id?'selected':''}>${esc(h.name)} (${h.capacity} ppl)</option>`).join('');
      const pkgs='<option value="0">— custom —</option>'+EV.packages.filter(p=>+p.active||+p.id===+e.package_id).map(p=>`<option value="${p.id}" ${+p.id===+e.package_id?'selected':''}>${esc(p.name)} — ${money(p.per_plate)}/plate</option>`).join('');
      const sel=(id,arr,v)=>`<select id="${id}" class="form-select form-select-sm">${arr.map(([k,l])=>`<option value="${k}" ${k===v?'selected':''}>${l}</option>`).join('')}</select>`;
      Swal.fire({title:id?'Booking #'+id:'New booking',width:760,showCancelButton:true,confirmButtonText:'Save',showDenyButton:!!id,denyButtonText:'More…',denyButtonColor:'#6c757d',
        html:`<div class="row g-2 text-start"><div class="col-md-4"><label class="form-label">Type</label>${sel('eK',kinds,e.kind)}</div><div class="col-md-8">${f('eT','Title (e.g. Birthday — Mehta)',e.title)}</div>
          <div class="col-md-6">${f('eN','Customer name *',e.customer_name)}</div><div class="col-md-6">${f('eM','Mobile',e.mobile,'tel','maxlength="10"')}</div>
          <div class="col-md-4">${f('eD','Date *',e.event_date,'date')}</div><div class="col-md-4"><label class="form-label">Slot</label>${sel('eS',[['breakfast','Breakfast'],['lunch','Lunch'],['dinner','Dinner'],['full','Full day'],['custom','Custom']],e.slot)}</div>
          <div class="col-md-2">${f('eSt','From',(e.start_time||'').slice(0,5),'time')}</div><div class="col-md-2">${f('eEt','To',(e.end_time||'').slice(0,5),'time')}</div>
          <div class="col-md-4"><label class="form-label">Hall</label><select id="eH" class="form-select form-select-sm">${halls}</select></div><div class="col-md-8">${f('eV','Venue / address (outdoor catering)',e.venue)}</div>
          <div class="col-md-5"><label class="form-label">Package</label><select id="eP" class="form-select form-select-sm">${pkgs}</select></div><div class="col-md-2">${f('eG','Guests',e.guests,'number','min="0"')}</div>
          <div class="col-md-3">${f('ePP','Per plate ₹',e.per_plate||0,'number','min="0"')}</div><div class="col-md-2">${f('eR','Hall rent ₹',e.hall_rent||0,'number','min="0"')}</div>
          <div class="col-12"><label class="form-label">Extras (decoration, DJ, transport…)</label><div id="eX"></div><button type="button" class="btn btn-sm btn-outline-secondary mt-1" id="eXa">+ extra</button></div>
          <div class="col-md-3">${f('eDs','Discount ₹',e.discount||0,'number','min="0"')}</div><div class="col-md-3">${f('eTx','GST %',e.tax_pct,'number','min="0" max="28"')}</div>
          <div class="col-md-3"><label class="form-label">Status</label>${sel('eSs',[['enquiry','Enquiry'],['confirmed','Confirmed'],['completed','Completed'],['cancelled','Cancelled']],e.status)}</div><div class="col-md-3 d-flex align-items-end"><div class="fw-bold" id="eTot"></div></div>
          <div class="col-12"><label class="form-label">Menu</label><textarea id="eMn" class="form-control form-control-sm" rows="3">${esc(e.menu_text||'')}</textarea></div>
          <div class="col-12">${f('eNo','Note',e.note)}</div>
          ${id?`<div class="col-12"><hr class="my-1"><b>Payments</b> · received ${money(e.paid)} · balance ${money(Math.max(0,e.total-e.paid))}<div class="small">${e.payments.map(p=>`${esc(p.paid_on)} ${money(p.amount)} (${esc(p.mode)}${p.ref?' '+esc(p.ref):''}) <a href="#" class="text-danger" onclick="BZ.payDel(${p.id},${id});return false">✕</a>`).join('<br>')}</div></div>`:''}</div>`,
        didOpen(){ const drawX=()=>{ $('eX').innerHTML=extras.map((x,k)=>`<div class="d-flex gap-1 mb-1"><input class="form-control form-control-sm" data-xl="${k}" value="${esc(x.label)}" placeholder="What"><input type="number" class="form-control form-control-sm" style="width:120px" data-xa="${k}" value="${x.amount}"><a href="#" class="text-danger" data-xd="${k}">✕</a></div>`).join('');
              document.querySelectorAll('[data-xl]').forEach(i=>i.oninput=()=>{extras[+i.dataset.xl].label=i.value;calc();}); document.querySelectorAll('[data-xa]').forEach(i=>i.oninput=()=>{extras[+i.dataset.xa].amount=+i.value||0;calc();});
              document.querySelectorAll('[data-xd]').forEach(a=>a.onclick=ev=>{ev.preventDefault();extras.splice(+a.dataset.xd,1);drawX();calc();}); };
            const calc=()=>{ const food=(+$('ePP').value||0)*(+$('eG').value||0), ex=extras.reduce((s,x)=>s+(+x.amount||0),0), base=Math.max(0,food+(+$('eR').value||0)+ex-(+$('eDs').value||0)); $('eTot').textContent='Total '+money(base*(1+(+$('eTx').value||0)/100)); };
            $('eXa').onclick=()=>{extras.push({label:'',amount:0});drawX();};
            $('eP').onchange=()=>{ const p=EV.packages.find(x=>+x.id===+$('eP').value); if(p){ $('ePP').value=p.per_plate; if(p.menu_text&&!$('eMn').value.trim()) $('eMn').value=p.menu_text; if(+p.min_guests&&(+$('eG').value||0)<+p.min_guests) AK.toast('info','This package needs at least '+p.min_guests+' guests'); } calc(); };
            $('eH').onchange=()=>{ const o=$('eH').selectedOptions[0]; if(o&&o.dataset.rent&&!+$('eR').value) $('eR').value=o.dataset.rent; calc(); };
            ['ePP','eG','eR','eDs','eTx'].forEach(i=>$(i).oninput=calc); drawX(); calc(); },
        preConfirm(){ return AK.post(API+'ev_save',{id:id||0,kind:$('eK').value,title:$('eT').value,customer_name:$('eN').value,mobile:$('eM').value,event_date:$('eD').value,slot:$('eS').value,start_time:$('eSt').value,end_time:$('eEt').value,
            hall_id:$('eH').value,venue:$('eV').value,package_id:$('eP').value,guests:$('eG').value,per_plate:$('ePP').value,hall_rent:$('eR').value,extras:JSON.stringify(extras),discount:$('eDs').value,tax_pct:$('eTx').value,status:$('eSs').value,menu_text:$('eMn').value,note:$('eNo').value})
            .then(r=>{ if(!ok(r)){ Swal.showValidationMessage((r&&r.message)||'Error'); return false; } AK.toast('success',r.message); BZ.ev(); }); }
      }).then(res=>{ if(res.isDenied) BZ.evMore(id,e); }); }); },
  evMore(id,e){ Swal.fire({title:esc(e.title),showConfirmButton:false,showCloseButton:true,html:`<div class="d-grid gap-2"><button class="btn btn-success" onclick="BZ.pay(${id})"><i class="bi bi-cash"></i> Add payment / advance</button>
      <a class="btn btn-outline-secondary" target="_blank" href="${B}/api/biz.php?action=ev_print&id=${id}"><i class="bi bi-printer"></i> Print quotation / confirmation</a>
      <a class="btn btn-outline-secondary" target="_blank" href="${B}/api/biz.php?action=ev_print&id=${id}&view=kitchen"><i class="bi bi-egg-fried"></i> Kitchen prep sheet</a>
      <button class="btn btn-outline-success" onclick="BZ.evSend(${id})"><i class="bi bi-whatsapp"></i> Send to customer on WhatsApp</button></div>`}); },
  pay(id){ swalForm('Payment received',f('yA','Amount ₹ *','','number','min="1"')+`<div class="mb-2"><label class="form-label">Mode</label><select id="yM" class="form-select form-select-sm"><option value="cash">Cash</option><option value="upi">UPI</option><option value="bank">Bank</option><option value="card">Card</option><option value="cheque">Cheque</option></select></div>`+f('yR','Reference','')+f('yD','Date',today,'date'),()=>
      AK.post(API+'ev_pay',{event_id:id,amount:$('yA').value,mode:$('yM').value,ref:$('yR').value,paid_on:$('yD').value}).then(r=>{ if(!done(r)) return false; BZ.ev(); }),440); },
  payDel(pid,id){ Swal.close(); AK.confirm('Remove this payment?').then(y=>{ if(y) AK.post(API+'ev_pay_delete',{id:pid}).then(r=>{ done(r); BZ.ev().then(()=>BZ.evForm(id)); }); }); },
  evSend(id){ AK.post(API+'ev_send',{id}).then(done); },
  setup(){ BZ.evBoot().then(()=>{ Swal.fire({title:'Halls & packages',width:720,showConfirmButton:false,showCloseButton:true,html:`<div class="text-start">
      ${EV.banquet?`<div class="d-flex mb-1"><b>Halls</b><button class="btn btn-sm btn-outline-primary ms-auto" onclick="BZ.hallForm()">+ Hall</button></div><table class="table table-sm">${EV.halls.map(h=>`<tr class="${+h.active?'':'text-muted'}"><td>${esc(h.name)}</td><td>${h.capacity} ppl</td><td>${money(h.rent)}</td><td class="text-end"><a href="#" onclick="BZ.hallForm(${h.id});return false">edit</a></td></tr>`).join('')||'<tr><td class="text-muted">No halls.</td></tr>'}</table>`:''}
      <div class="d-flex mb-1"><b>Food packages</b><button class="btn btn-sm btn-outline-primary ms-auto" onclick="BZ.pkgForm()">+ Package</button></div><table class="table table-sm">${EV.packages.map(p=>`<tr class="${+p.active?'':'text-muted'}"><td>${esc(p.name)}</td><td>${money(p.per_plate)}/plate</td><td>min ${p.min_guests}</td><td class="text-end"><a href="#" onclick="BZ.pkgForm(${p.id});return false">edit</a></td></tr>`).join('')||'<tr><td class="text-muted">No packages.</td></tr>'}</table>
      <div class="small text-muted">Default GST for bookings: ${EV.tax}% (change it in a package).</div></div>`}); }); },
  hallForm(id){ const h=EV.halls.find(x=>+x.id===+id)||{active:1,capacity:100,rent:0};
    swalForm(id?'Edit hall':'New hall',f('hN','Hall name *',h.name)+`<div class="row"><div class="col">${f('hC','Capacity',h.capacity,'number')}</div><div class="col">${f('hR','Rent ₹',h.rent,'number')}</div></div>`+f('hNo','Note',h.note)+`<div class="form-check text-start"><input type="checkbox" class="form-check-input" id="hA" ${+h.active?'checked':''}><label class="form-check-label" for="hA">Active</label></div>`,()=>
      AK.post(API+'hall_save',{id:id||0,name:$('hN').value,capacity:$('hC').value,rent:$('hR').value,note:$('hNo').value,active:$('hA').checked?1:0}).then(r=>{ if(!done(r)) return false; EV.halls=[]; BZ.setup(); }),460); },
  pkgForm(id){ const p=EV.packages.find(x=>+x.id===+id)||{active:1,per_plate:0,min_guests:0};
    swalForm(id?'Edit package':'New package',f('kN','Package name *',p.name)+`<div class="row"><div class="col">${f('kP','Per plate ₹',p.per_plate,'number')}</div><div class="col">${f('kM','Min guests',p.min_guests,'number')}</div><div class="col">${f('kT','GST % (all bookings)',EV.tax,'number')}</div></div>
      <label class="form-label">Menu</label><textarea id="kMn" class="form-control form-control-sm" rows="5">${esc(p.menu_text||'')}</textarea><div class="form-check text-start mt-2"><input type="checkbox" class="form-check-input" id="kA" ${+p.active?'checked':''}><label class="form-check-label" for="kA">Active</label></div>`,()=>
      AK.post(API+'pkg_save',{id:id||0,name:$('kN').value,per_plate:$('kP').value,min_guests:$('kM').value,tax_pct:$('kT').value,menu_text:$('kMn').value,active:$('kA').checked?1:0}).then(r=>{ if(!done(r)) return false; EV.packages=[]; BZ.setup(); }),520); },
};
const LOAD={brand:()=>{BZ.brands();BZ.brandReport();},appr:BZ.appr,corp:BZ.corp,ev:BZ.ev};
function show(k){ document.querySelectorAll('.bz-pane').forEach(p=>p.classList.add('d-none')); $('p-'+k).classList.remove('d-none');
  document.querySelectorAll('#bzTabs .nav-link').forEach(a=>a.classList.toggle('active',a.dataset.tab===k)); LOAD[k](); history.replaceState(null,'','#'+k); }
document.querySelectorAll('#bzTabs .nav-link').forEach(a=>a.addEventListener('click',e=>{ e.preventDefault(); show(a.dataset.tab); }));
$('brFrom').value=today.slice(0,8)+'01'; $('brTo').value=today; $('coMonth').addEventListener('change',BZ.corpMonth);
const h=location.hash.slice(1), first=document.querySelector('#bzTabs .nav-link').dataset.tab;
show(LOAD[h]&&document.querySelector('[data-tab="'+h+'"]')?h:first);
})();
</script>
JS;
require __DIR__ . '/_footer.php';
