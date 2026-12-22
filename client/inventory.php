<?php
/**
 * Client — Inventory: raw-material stock, recipes (auto stock deduction on
 * every order), dish costing & profit, purchases with bill photo, suppliers
 * and balances, wastage, physical count, low-stock alert and auto sold-out.
 */
$pageTitle = 'Inventory';
$activeNav = 'inventory';
require __DIR__ . '/_header.php';
if (!planHasFeature((int)currentTenantId(), 'inventory')) { echo clientUpgradeCard('inventory'); require __DIR__ . '/_footer.php'; exit; }
?>
<ul class="nav nav-tabs mb-3" id="invTabs">
  <li class="nav-item"><a class="nav-link active" data-bs-toggle="tab" href="#tStock"><i class="bi bi-box-seam"></i> Stock</a></li>
  <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tRecipe"><i class="bi bi-journal-richtext"></i> Recipes &amp; Costing</a></li>
  <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tPurchase"><i class="bi bi-cart-plus"></i> Purchase</a></li>
  <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tSupp"><i class="bi bi-truck"></i> Suppliers</a></li>
  <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tHist"><i class="bi bi-clock-history"></i> History</a></li>
</ul>
<div class="tab-content">
  <!-- STOCK -->
  <div class="tab-pane fade show active" id="tStock">
    <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
      <span class="badge bg-light text-dark border">Stock value: <b id="stVal">—</b></span>
      <span class="badge bg-danger-subtle text-danger" id="stLow"></span>
      <label class="form-check form-switch small ms-2 mb-0" title="Mark a dish sold out automatically when its ingredients run out, and back on when restocked">
        <input class="form-check-input" type="checkbox" id="autoSo"> Auto sold-out when stock finishes</label>
      <button class="btn btn-primary btn-sm ms-auto" onclick="INV.mat()"><i class="bi bi-plus-lg"></i> Add material</button>
    </div>
    <div class="card border-0 shadow-sm"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
      <thead class="table-light"><tr><th>Material</th><th class="text-end">In stock</th><th class="text-end">Min</th><th class="text-end">Cost / unit</th><th>Used in</th><th class="text-end">Actions</th></tr></thead>
      <tbody id="matRows"></tbody></table></div></div>
    <p class="small text-muted mt-2"><i class="bi bi-whatsapp"></i> When a material falls to its minimum you get a WhatsApp alert (once a day).</p>
  </div>
  <!-- RECIPES -->
  <div class="tab-pane fade" id="tRecipe">
    <div class="row g-3">
      <div class="col-lg-5"><div class="card border-0 shadow-sm"><div class="card-body">
        <h6>Dishes</h6><input id="dishQ" class="form-control form-control-sm mb-2" placeholder="Search dish">
        <div id="dishList" style="max-height:60vh;overflow:auto" class="list-group list-group-flush small"></div>
      </div></div></div>
      <div class="col-lg-7">
        <div class="card border-0 shadow-sm mb-3"><div class="card-body" id="recipeBox"><div class="text-muted">Choose a dish to set its recipe (ingredients per 1 plate).</div></div></div>
        <div class="card border-0 shadow-sm"><div class="card-body">
          <h6>Dish costing &amp; profit</h6>
          <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Dish</th><th class="text-end">Price</th><th class="text-end">Food cost</th><th class="text-end">Profit</th><th class="text-end">Cost %</th></tr></thead><tbody id="costRows"></tbody></table></div>
          <div class="small text-muted mt-1" id="costNote"></div>
        </div></div>
      </div>
    </div>
  </div>
  <!-- PURCHASE -->
  <div class="tab-pane fade" id="tPurchase">
    <div class="card border-0 shadow-sm mb-3"><div class="card-body">
      <h6>New purchase (stock in)</h6>
      <form id="purForm" class="row g-2">
        <div class="col-md-4"><select name="supplier_id" id="purSupp" class="form-select form-select-sm"></select></div>
        <div class="col-md-3"><input name="bill_no" class="form-control form-control-sm" placeholder="Bill no."></div>
        <div class="col-md-3"><input name="bill_date" type="date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>"></div>
        <div class="col-md-2"><input name="paid" type="number" step="0.01" class="form-control form-control-sm" placeholder="Paid now"></div>
        <div class="col-12"><table class="table table-sm mb-1"><thead><tr><th>Material</th><th style="width:120px">Qty</th><th style="width:130px">Rate / unit</th><th class="text-end" style="width:110px">Amount</th><th></th></tr></thead><tbody id="purLines"></tbody></table>
          <button type="button" class="btn btn-sm btn-light" onclick="INV.purLine()"><i class="bi bi-plus"></i> Add line</button> <b class="float-end">Total: <span id="purTot">₹0.00</span></b></div>
        <div class="col-md-6"><label class="form-label small mb-0">Bill photo (optional)</label><input type="file" name="image" accept="image/*" capture="environment" class="form-control form-control-sm"></div>
        <div class="col-md-6"><label class="form-label small mb-0">Note</label><input name="note" class="form-control form-control-sm"></div>
        <div class="col-12"><button class="btn btn-primary btn-sm"><i class="bi bi-check2"></i> Save purchase</button></div>
      </form>
    </div></div>
    <div class="card border-0 shadow-sm"><div class="table-responsive"><table class="table table-sm align-middle mb-0">
      <thead class="table-light"><tr><th>Date</th><th>Supplier</th><th>Bill</th><th class="text-end">Total</th><th class="text-end">Paid</th><th>Photo</th></tr></thead><tbody id="purRows"></tbody></table></div></div>
  </div>
  <!-- SUPPLIERS -->
  <div class="tab-pane fade" id="tSupp">
    <div class="d-flex mb-2"><button class="btn btn-primary btn-sm ms-auto" onclick="INV.supp()"><i class="bi bi-plus-lg"></i> Add supplier</button></div>
    <div class="card border-0 shadow-sm"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
      <thead class="table-light"><tr><th>Supplier</th><th>Mobile</th><th>GST</th><th class="text-end">You owe</th><th class="text-end">Actions</th></tr></thead><tbody id="suppRows"></tbody></table></div></div>
  </div>
  <!-- HISTORY -->
  <div class="tab-pane fade" id="tHist">
    <div class="card border-0 shadow-sm"><div class="table-responsive"><table class="table table-sm mb-0">
      <thead class="table-light"><tr><th>Date</th><th>Material</th><th>Type</th><th class="text-end">Qty</th><th>Ref / note</th></tr></thead><tbody id="histRows"></tbody></table></div></div>
  </div>
</div>
<?php
$pageScript = <<<'JS'
<script>
(function(){
const B=AK.base, esc=s=>(s==null?'':String(s)).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const money=n=>'₹'+Number(n||0).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});
const q3=n=>{ n=+n||0; return (Math.round(n*1000)/1000).toString(); };
let MATS=[],UNITS=[],SUPP=[],DISHES=[],curDish=null;
function loadMats(){
  return AK.get(B+'/api/inventory.php?action=materials').then(res=>{
    if(!res||res.status!=='success') return;
    MATS=res.data.materials; UNITS=res.data.units;
    document.getElementById('stVal').textContent=money(res.data.stock_value);
    document.getElementById('stLow').textContent=res.data.low_count?res.data.low_count+' low':'';
    document.getElementById('autoSo').checked=res.data.auto_soldout;
    document.getElementById('matRows').innerHTML=MATS.length?MATS.map(m=>{ const low=+m.min_stock>0&&+m.stock<=+m.min_stock;
      return `<tr class="${low?'table-danger':''}"><td class="fw-semibold">${esc(m.name)}</td><td class="text-end ${+m.stock<0?'text-danger':''}">${q3(m.stock)} ${esc(m.unit)}</td><td class="text-end">${q3(m.min_stock)}</td><td class="text-end">${money(m.cost_per_unit)}</td><td>${m.used_in} dishes</td>
      <td class="text-end text-nowrap"><button class="btn btn-sm btn-outline-danger" onclick="INV.waste(${m.id})" title="Wastage"><i class="bi bi-trash3"></i> Waste</button>
      <button class="btn btn-sm btn-outline-secondary" onclick="INV.count(${m.id})" title="Physical count"><i class="bi bi-123"></i></button>
      <button class="btn btn-sm btn-outline-secondary" onclick="INV.mat(${m.id})"><i class="bi bi-pencil"></i></button>
      <button class="btn btn-sm btn-outline-secondary" onclick="INV.del(${m.id})"><i class="bi bi-x"></i></button></td></tr>`; }).join('')
      :'<tr><td colspan="6" class="text-center text-muted py-4">Add your raw materials (Cheese, Milk, Paneer, Oil …) to start.</td></tr>';
  });
}
const matById=id=>MATS.find(m=>m.id==id)||{};
function unitOpts(sel){ return UNITS.map(u=>`<option ${u===sel?'selected':''}>${u}</option>`).join(''); }
function matOpts(sel){ return '<option value="">— material —</option>'+MATS.map(m=>`<option value="${m.id}" ${m.id==sel?'selected':''}>${esc(m.name)} (${esc(m.unit)})</option>`).join(''); }
function loadDishes(){ return AK.get(B+'/api/inventory.php?action=items').then(res=>{ if(res&&res.status==='success'){ DISHES=res.data.items; renderDishes(); } }); }
function renderDishes(){
  const q=document.getElementById('dishQ').value.toLowerCase();
  document.getElementById('dishList').innerHTML=DISHES.filter(d=>!q||d.name.toLowerCase().includes(q)).map(d=>`<a href="#" class="list-group-item list-group-item-action d-flex justify-content-between ${curDish==d.id?'active':''}" onclick="INV.recipe(${d.id});return false"><span>${esc(d.name)} <small class="opacity-75">${esc(d.category||'')}</small></span>${+d.recipe_lines?'<span class="badge bg-success">'+d.recipe_lines+'</span>':'<span class="badge bg-light text-muted">no recipe</span>'}</a>`).join('');
}
function loadCosting(){
  AK.get(B+'/api/inventory.php?action=costing').then(res=>{
    if(!res||res.status!=='success') return;
    document.getElementById('costRows').innerHTML=res.data.rows.map(r=>`<tr><td>${esc(r.name)}</td><td class="text-end">${money(r.price)}</td><td class="text-end">${money(r.cost)}</td><td class="text-end fw-semibold ${r.profit<0?'text-danger':'text-success'}">${money(r.profit)}</td><td class="text-end"><span class="badge ${r.food_cost_pct>40?'bg-danger':(r.food_cost_pct>30?'bg-warning text-dark':'bg-success')}">${r.food_cost_pct==null?'-':r.food_cost_pct+'%'}</span></td></tr>`).join('')||'<tr><td colspan="5" class="text-muted">Set recipes to see the cost of each dish.</td></tr>';
    document.getElementById('costNote').textContent=res.data.without_recipe>0?res.data.without_recipe+' dishes have no recipe yet. Ideal food cost is 25–35%.':'Ideal food cost is 25–35%.';
  });
}
function loadSupp(){
  return AK.get(B+'/api/inventory.php?action=suppliers').then(res=>{
    if(!res||res.status!=='success') return; SUPP=res.data.suppliers;
    document.getElementById('purSupp').innerHTML='<option value="">— supplier (optional) —</option>'+SUPP.map(s=>`<option value="${s.id}">${esc(s.name)}</option>`).join('');
    document.getElementById('suppRows').innerHTML=SUPP.map(s=>`<tr><td class="fw-semibold">${esc(s.name)}<div class="small text-muted">${esc(s.address||'')}</div></td><td>${esc(s.mobile||'')}</td><td>${esc(s.gst_no||'')}</td><td class="text-end fw-bold ${+s.balance>0?'text-danger':''}">${money(s.balance)}</td>
      <td class="text-end text-nowrap"><button class="btn btn-sm btn-success" onclick="INV.pay(${s.id})"><i class="bi bi-cash"></i> Pay</button> <button class="btn btn-sm btn-outline-secondary" onclick="INV.supp(${s.id})"><i class="bi bi-pencil"></i></button></td></tr>`).join('')||'<tr><td colspan="5" class="text-center text-muted py-4">No suppliers yet</td></tr>';
  });
}
function loadPurch(){
  AK.get(B+'/api/inventory.php?action=purchases').then(res=>{
    if(!res||res.status!=='success') return;
    document.getElementById('purRows').innerHTML=res.data.purchases.map(p=>`<tr><td>${esc(p.bill_date)}</td><td>${esc(p.supplier||'-')}</td><td>${esc(p.bill_no||'')}</td><td class="text-end">${money(p.total)}</td><td class="text-end">${money(p.paid)}</td><td>${p.image?`<a href="${B}/${esc(p.image)}" target="_blank"><i class="bi bi-image"></i> View</a>`:''}</td></tr>`).join('')||'<tr><td colspan="6" class="text-muted text-center py-3">No purchases yet</td></tr>';
  });
}
function loadHist(){
  AK.get(B+'/api/inventory.php?action=history').then(res=>{
    if(!res||res.status!=='success') return;
    const col={purchase:'success',consume:'secondary',return:'info',waste:'danger',adjust:'warning'};
    document.getElementById('histRows').innerHTML=res.data.rows.map(r=>`<tr><td class="small">${esc(r.created_at)}</td><td>${esc(r.name)}</td><td><span class="badge bg-${col[r.type]||'light'}">${esc(r.type)}</span></td><td class="text-end ${+r.qty<0?'text-danger':'text-success'}">${+r.qty>0?'+':''}${q3(r.qty)} ${esc(r.unit)}</td><td class="small">${r.ref_type?esc(r.ref_type)+' #'+esc(r.ref_id):''} ${esc(r.note||'')}</td></tr>`).join('')||'<tr><td colspan="5" class="text-muted text-center py-3">No movements yet</td></tr>';
  });
}
function purCalc(){ let t=0; document.querySelectorAll('#purLines tr').forEach(r=>{ const a=(+r.querySelector('.lq').value||0)*(+r.querySelector('.lr').value||0); r.querySelector('.la').textContent=money(a); t+=a; }); document.getElementById('purTot').textContent=money(t); }

window.INV={
  mat(id){
    const m=id?matById(id):{unit:'kg'};
    Swal.fire({title:id?'Edit material':'Add material',html:`<input id="fN" class="form-control mb-2" placeholder="Name (e.g. Mozzarella cheese)" value="${esc(m.name||'')}">
      <div class="d-flex gap-2 mb-2"><select id="fU" class="form-select">${unitOpts(m.unit)}</select>${id?'':'<input id="fS" type="number" step="0.001" class="form-control" placeholder="Opening stock">'}</div>
      <div class="d-flex gap-2"><input id="fMin" type="number" step="0.001" class="form-control" placeholder="Min stock (alert)" value="${esc(m.min_stock||'')}"><input id="fC" type="number" step="0.01" class="form-control" placeholder="Cost per unit ₹" value="${esc(m.cost_per_unit||'')}"></div>`,
      showCancelButton:true,confirmButtonText:'Save',preConfirm:()=>({id:id||0,name:fN.value,unit:fU.value,stock:id?0:(document.getElementById('fS').value||0),min_stock:fMin.value,cost_per_unit:fC.value})})
      .then(r=>{ if(r.isConfirmed) AK.post(B+'/api/inventory.php?action=material_save',r.value).then(res=>AK.handle(res,()=>{loadMats();loadCosting();})); });
  },
  del(id){ AK.confirm('Remove '+matById(id).name+'? It is also removed from recipes.').then(ok=>{ if(ok) AK.post(B+'/api/inventory.php?action=material_delete',{id:id}).then(res=>AK.handle(res,()=>{loadMats();loadDishes();loadCosting();})); }); },
  waste(id){
    const m=matById(id);
    Swal.fire({title:'Wastage — '+esc(m.name),html:`<input id="fQ" type="number" step="0.001" class="form-control mb-2" placeholder="Quantity (${esc(m.unit)})"><input id="fT" class="form-control" placeholder="Reason (spoiled, spilled, expired…)">`,
      showCancelButton:true,confirmButtonText:'Save',preConfirm:()=>({material_id:id,qty:fQ.value,note:fT.value})})
      .then(r=>{ if(r.isConfirmed) AK.post(B+'/api/inventory.php?action=waste',r.value).then(res=>AK.handle(res,()=>{loadMats();loadHist();})); });
  },
  count(id){
    const m=matById(id);
    Swal.fire({title:'Physical count — '+esc(m.name),html:`<div class="small text-muted mb-1">System says ${q3(m.stock)} ${esc(m.unit)}</div><input id="fQ" type="number" step="0.001" class="form-control" placeholder="Actual stock (${esc(m.unit)})">`,
      showCancelButton:true,confirmButtonText:'Save',preConfirm:()=>({material_id:id,stock:fQ.value})})
      .then(r=>{ if(r.isConfirmed) AK.post(B+'/api/inventory.php?action=adjust',r.value).then(res=>AK.handle(res,()=>{loadMats();loadHist();})); });
  },
  recipe(itemId){
    curDish=itemId; renderDishes();
    AK.get(B+'/api/inventory.php?action=recipe&item_id='+itemId).then(res=>{
      if(!res||res.status!=='success') return;
      const it=res.data.item;
      const box=document.getElementById('recipeBox');
      box.innerHTML=`<h6 class="mb-1">${esc(it.name)} <small class="text-muted">· price ${money(it.price)}</small></h6><div class="small text-muted mb-2">Ingredients for ONE plate. Stock is reduced automatically for every order.</div>
        <table class="table table-sm"><tbody id="rcLines"></tbody></table><button class="btn btn-sm btn-light" onclick="INV.rcLine()"><i class="bi bi-plus"></i> Add ingredient</button>
        <div class="d-flex justify-content-between align-items-center mt-2"><span>Cost per plate: <b id="rcCost">₹0.00</b></span><button class="btn btn-primary btn-sm" onclick="INV.saveRecipe()">Save recipe</button></div>`;
      (res.data.lines.length?res.data.lines:[{}]).forEach(l=>INV.rcLine(l.material_id,l.qty));
    });
  },
  rcLine(mid,qty){
    const tr=document.createElement('tr');
    tr.innerHTML=`<td><select class="form-select form-select-sm rm">${matOpts(mid)}</select></td><td style="width:140px"><div class="input-group input-group-sm"><input type="number" step="0.001" class="form-control rq" value="${qty?q3(qty):''}" placeholder="Qty"><span class="input-group-text ru"></span></div></td><td style="width:30px"><button class="btn btn-sm btn-link text-danger p-0" onclick="this.closest('tr').remove();INV.rcCalc()">×</button></td>`;
    tr.querySelectorAll('select,input').forEach(x=>x.addEventListener('input',INV.rcCalc));
    document.getElementById('rcLines').appendChild(tr); INV.rcCalc();
  },
  rcCalc(){ let c=0; document.querySelectorAll('#rcLines tr').forEach(r=>{ const m=matById(r.querySelector('.rm').value); r.querySelector('.ru').textContent=m.unit||''; c+=(+r.querySelector('.rq').value||0)*(+m.cost_per_unit||0); }); const el=document.getElementById('rcCost'); if(el) el.textContent=money(c); },
  saveRecipe(){
    const lines=[...document.querySelectorAll('#rcLines tr')].map(r=>({material_id:r.querySelector('.rm').value,qty:r.querySelector('.rq').value})).filter(l=>l.material_id&&+l.qty>0);
    AK.post(B+'/api/inventory.php?action=recipe_save',{item_id:curDish,lines:JSON.stringify(lines)}).then(res=>AK.handle(res,()=>{loadDishes();loadCosting();loadMats();}));
  },
  purLine(){
    const tr=document.createElement('tr');
    tr.innerHTML=`<td><select class="form-select form-select-sm lm">${matOpts()}</select></td><td><input type="number" step="0.001" class="form-control form-control-sm lq"></td><td><input type="number" step="0.01" class="form-control form-control-sm lr"></td><td class="text-end la">₹0.00</td><td><button type="button" class="btn btn-sm btn-link text-danger p-0" onclick="this.closest('tr').remove();">×</button></td>`;
    tr.querySelector('.lm').addEventListener('change',e=>{ const m=matById(e.target.value); if(m.cost_per_unit&&!tr.querySelector('.lr').value) tr.querySelector('.lr').value=m.cost_per_unit; purCalc(); });
    tr.querySelectorAll('input').forEach(x=>x.addEventListener('input',purCalc));
    document.getElementById('purLines').appendChild(tr);
  },
  supp(id){
    const s=id?SUPP.find(x=>x.id==id):{};
    Swal.fire({title:id?'Edit supplier':'Add supplier',html:`<input id="fN" class="form-control mb-2" placeholder="Name" value="${esc(s.name||'')}"><input id="fM" class="form-control mb-2" placeholder="Mobile" value="${esc(s.mobile||'')}"><input id="fG" class="form-control mb-2" placeholder="GST no." value="${esc(s.gst_no||'')}"><input id="fA" class="form-control" placeholder="Address" value="${esc(s.address||'')}">`,
      showCancelButton:true,confirmButtonText:'Save',preConfirm:()=>({id:id||0,name:fN.value,mobile:fM.value,gst_no:fG.value,address:fA.value})})
      .then(r=>{ if(r.isConfirmed) AK.post(B+'/api/inventory.php?action=supplier_save',r.value).then(res=>AK.handle(res,loadSupp)); });
  },
  pay(id){
    const s=SUPP.find(x=>x.id==id);
    Swal.fire({title:'Pay '+esc(s.name),input:'number',inputValue:Math.max(0,+s.balance).toFixed(2),showCancelButton:true,confirmButtonText:'Save'})
      .then(r=>{ if(r.isConfirmed) AK.post(B+'/api/inventory.php?action=supplier_pay',{id:id,amount:r.value}).then(res=>AK.handle(res,loadSupp)); });
  }
};
document.getElementById('dishQ').addEventListener('input',renderDishes);
document.getElementById('autoSo').addEventListener('change',e=>AK.post(B+'/api/inventory.php?action=settings',{auto_soldout:e.target.checked?1:''}).then(res=>AK.handle(res)));
document.getElementById('purForm').addEventListener('submit',function(e){
  e.preventDefault();
  const fd=new FormData(this);
  const lines=[...document.querySelectorAll('#purLines tr')].map(r=>({material_id:r.querySelector('.lm').value,qty:r.querySelector('.lq').value,rate:r.querySelector('.lr').value})).filter(l=>l.material_id&&+l.qty>0);
  fd.append('lines',JSON.stringify(lines));
  AK.post(B+'/api/inventory.php?action=purchase',fd).then(res=>AK.handle(res,()=>{ this.reset(); document.getElementById('purLines').innerHTML=''; INV.purLine(); purCalc(); loadMats(); loadPurch(); loadSupp(); loadHist(); }));
});
document.querySelector('a[href="#tHist"]').addEventListener('shown.bs.tab',loadHist);
loadMats().then(()=>{ INV.purLine(); }); loadDishes(); loadCosting(); loadSupp(); loadPurch();
})();
</script>
JS;
require __DIR__ . '/_footer.php';
