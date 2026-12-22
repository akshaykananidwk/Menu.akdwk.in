<?php
/**
 * Client — Accounts (v1.20): Profit & Loss, expenses, GST (GSTR-1 ready), Tally export,
 * cash / UPI / card reconciliation.
 */
$pageTitle = 'P&L, GST & Expenses';
$activeNav = 'accounts';
require __DIR__ . '/_header.php';
$tidp = (int)currentTenantId();
$tabs = ['pnl' => ['pnl', 'bi-graph-up', 'Profit & Loss'], 'exp' => ['expenses', 'bi-receipt', 'Expenses'], 'gst' => ['gst_report', 'bi-percent', 'GST Report'],
         'tally' => ['tally_export', 'bi-journal-arrow-up', 'Tally Export'], 'recon' => ['reconciliation', 'bi-bank', 'Reconciliation']];
$on = array_filter($tabs, fn($t) => planHasFeature($tidp, $t[0]));
if (!$on) { echo clientUpgradeCard('pnl'); require __DIR__ . '/_footer.php'; exit; }
?>
<div class="d-flex flex-wrap gap-2 align-items-center mb-3">
  <ul class="nav nav-pills flex-wrap gap-1 mb-0" id="acTabs">
    <?php foreach ($on as $k => $t): ?><li class="nav-item"><a class="nav-link" href="#" data-tab="<?= $k ?>"><i class="bi <?= $t[1] ?>"></i> <?= e($t[2]) ?></a></li><?php endforeach; ?>
  </ul>
  <div class="ms-auto d-flex flex-wrap gap-1 align-items-center">
    <select id="acPreset" class="form-select form-select-sm" style="width:auto"><option value="tm">This month</option><option value="lm">Last month</option><option value="today">Today</option><option value="7">Last 7 days</option><option value="q">This quarter</option><option value="fy">This financial year</option><option value="c">Custom</option></select>
    <input type="date" id="acFrom" class="form-control form-control-sm" style="width:150px"><input type="date" id="acTo" class="form-control form-control-sm" style="width:150px">
  </div>
</div>

<div class="ac-pane d-none" id="p-pnl">
  <div class="row g-3">
    <div class="col-lg-6"><div class="card border-0 shadow-sm"><div class="card-body">
      <div class="d-flex justify-content-between"><h6>Profit &amp; Loss</h6><a class="btn btn-sm btn-light" id="pnlCsv" href="#"><i class="bi bi-download"></i> Excel</a></div>
      <table class="table mb-0" id="pnlTable"></table>
    </div></div></div>
    <div class="col-lg-6"><div class="card border-0 shadow-sm"><div class="card-body"><h6>Last 6 months</h6><canvas id="pnlChart" height="200"></canvas></div></div>
      <div class="small text-muted mt-2" id="pnlNote"></div></div>
  </div>
</div>

<div class="ac-pane d-none" id="p-exp">
  <div class="row g-3">
    <div class="col-lg-4"><div class="card border-0 shadow-sm"><div class="card-body">
      <h6>Add expense</h6>
      <form id="expForm">
        <input type="hidden" name="id" value="0">
        <div class="row g-2">
          <div class="col-6"><input type="date" name="date" class="form-control" required></div>
          <div class="col-6"><input type="number" step="0.01" name="amount" class="form-control" placeholder="Amount ₹" required></div>
          <div class="col-12"><input name="category" list="expCats" class="form-control" placeholder="Category (Rent, Electricity, Gas …)" required><datalist id="expCats"></datalist></div>
          <div class="col-6"><select name="mode" class="form-select"><option value="cash">Cash</option><option value="upi">UPI</option><option value="card">Card</option><option value="bank">Bank</option></select></div>
          <div class="col-6"><input name="paid_to" class="form-control" placeholder="Paid to"></div>
          <div class="col-12"><input name="note" class="form-control" placeholder="Note"></div>
          <div class="col-12"><label class="small text-muted">Bill photo (optional)</label><input type="file" name="photo" accept="image/*,application/pdf" class="form-control form-control-sm"></div>
          <div class="col-12 d-flex gap-2"><button class="btn btn-primary flex-grow-1">Save expense</button><button type="button" class="btn btn-light d-none" id="expCancel">Cancel edit</button></div>
        </div>
      </form>
    </div></div>
    <div class="card border-0 shadow-sm mt-3"><div class="card-body"><h6>By category <span class="float-end" id="expTotal"></span></h6><table class="table table-sm mb-0"><tbody id="expBy"></tbody></table></div></div></div>
    <div class="col-lg-8"><div class="card border-0 shadow-sm"><div class="card-body">
      <div class="d-flex justify-content-between"><h6>Expenses</h6><a class="btn btn-sm btn-light" id="expCsv" href="#"><i class="bi bi-download"></i> Excel</a></div>
      <div class="table-responsive"><table class="table table-sm align-middle mb-0"><tbody id="expRows"></tbody></table></div></div></div></div>
  </div>
</div>

<div class="ac-pane d-none" id="p-gst">
  <div class="row g-3 mb-3" id="gstCards"></div>
  <div class="card border-0 shadow-sm mb-3"><div class="card-body">
    <h6>Download for your CA (open in Excel)</h6>
    <div class="d-flex flex-wrap gap-2" id="gstLinks"></div>
    <div class="d-flex gap-2 align-items-center mt-3 small"><span>Place of supply:</span><input id="gstPos" class="form-control form-control-sm" style="max-width:200px"><button class="btn btn-sm btn-light" onclick="AC.gstPos()">Save</button></div>
    <p class="small text-muted mt-2 mb-0">All restaurant bills are B2C (customers without GSTIN) under SAC/HSN <b>996331</b>. The GST rate comes from Settings (CGST + SGST). Check with your CA before filing.</p>
  </div></div>
  <div class="card border-0 shadow-sm"><div class="card-body"><h6>Day-wise</h6><div class="table-responsive"><table class="table table-sm mb-0"><thead class="table-light"><tr><th>Date</th><th class="text-end">Bills</th><th class="text-end">Taxable</th><th class="text-end">CGST</th><th class="text-end">SGST</th><th class="text-end">Total</th></tr></thead><tbody id="gstDays"></tbody></table></div></div></div>
</div>

<div class="ac-pane d-none" id="p-tally">
  <div class="row g-3">
    <div class="col-lg-6"><div class="card border-0 shadow-sm"><div class="card-body">
      <h6>Export to Tally (XML)</h6>
      <p class="small text-muted">One sales voucher per day (cash / bank / credit split, CGST, SGST). Expenses can be added as payment vouchers. In Tally: <b>Gateway → Import → Vouchers</b> and choose this file.</p>
      <label class="form-check mb-2"><input type="checkbox" class="form-check-input" id="tlExp" checked> Include expenses</label>
      <a class="btn btn-primary" id="tlDl" href="#"><i class="bi bi-download"></i> Download Tally XML</a>
    </div></div></div>
    <div class="col-lg-6"><div class="card border-0 shadow-sm"><div class="card-body">
      <h6>Ledger names (must match your Tally company)</h6><form id="tlForm" class="row g-2 small"></form>
      <button class="btn btn-sm btn-outline-primary mt-2" onclick="AC.tallySave()">Save names</button>
      <p class="small text-muted mt-2 mb-0">Create these ledgers in Tally before importing. Expense ledgers use the category name (with the prefix if you set one).</p>
    </div></div></div>
  </div>
</div>

<div class="ac-pane d-none" id="p-recon">
  <div class="row g-3 mb-3" id="rcCards"></div>
  <div class="card border-0 shadow-sm"><div class="card-body">
    <div class="d-flex justify-content-between"><h6>System vs bank / UPI app</h6><a class="btn btn-sm btn-light" id="rcCsv" href="#"><i class="bi bi-download"></i> Excel</a></div>
    <p class="small text-muted">Enter what actually came into the bank / UPI app (or cash counted) for each day. Charges = bank / card fees cut before settlement.</p>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead class="table-light"><tr><th>Date</th><th>Mode</th><th class="text-end">As per system</th><th style="width:130px">Received</th><th style="width:100px">Charges</th><th class="text-end">Difference</th><th>Note</th><th></th></tr></thead><tbody id="rcRows"></tbody></table></div>
  </div></div>
</div>

<?php
$pageScript = <<<'JS'
<script>
(function(){
const B=AK.base, API=B+'/api/accounts.php?action=';
const esc=s=>(s==null?'':String(s)).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const money=n=>'₹'+Number(n||0).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});
const $=id=>document.getElementById(id);
const ok=r=>{ if(r&&r.status==='success') return true; AK.toast('error',(r&&r.message)||'Error'); return false; };
const iso=d=>new Date(d.getTime()-d.getTimezoneOffset()*60000).toISOString().slice(0,10);
let cur='pnl', chart=null;
function preset(v){ const n=new Date(); let f,t=iso(n);
  if(v==='tm') f=iso(new Date(n.getFullYear(),n.getMonth(),1));
  else if(v==='lm'){ f=iso(new Date(n.getFullYear(),n.getMonth()-1,1)); t=iso(new Date(n.getFullYear(),n.getMonth(),0)); }
  else if(v==='today') f=t; else if(v==='7'){ const x=new Date(n); x.setDate(x.getDate()-6); f=iso(x); }
  else if(v==='q'){ const q=Math.floor(n.getMonth()/3)*3; f=iso(new Date(n.getFullYear(),q,1)); }
  else if(v==='fy'){ const y=n.getMonth()>=3?n.getFullYear():n.getFullYear()-1; f=iso(new Date(y,3,1)); }
  else return; $('acFrom').value=f; $('acTo').value=t; }
const R=()=>'&from='+$('acFrom').value+'&to='+$('acTo').value;
const AC=window.AC={
  pnl(){ $('pnlCsv').href=API+'pnl&format=csv'+R(); AK.get(API+'pnl'+R()).then(r=>{ if(!ok(r)) return; const c=r.data.cur, p=r.data.prev;
    const chg=(a,b)=>b?'<span class="small '+(a>=b?'text-success':'text-danger')+'">'+(a>=b?'▲':'▼')+Math.abs(Math.round((a-b)/Math.abs(b)*100))+'%</span>':'';
    const row=(l,v,cls,pv)=>'<tr class="'+(cls||'')+'"><td>'+l+'</td><td class="text-end">'+money(l.charAt(0)==='−'?Math.abs(v):v)+' '+(pv!==undefined?chg(v,pv):'')+'</td></tr>';
    let h=row('Gross sales <span class="small text-muted">('+c.orders+' bills)</span>',c.gross_sales,'',p.gross_sales)+row('− GST collected',-c.tax,'text-muted')+row('<b>Net sales</b>',c.net_sales,'fw-bold',p.net_sales)
      +row('− Food / material cost <span class="small text-muted">('+({recipes:'from recipes',purchases:'purchases',none:'no inventory data'}[c.food_basis])+', '+c.food_pct+'%)</span>',-c.food_cost)+(c.wastage?row('− Wastage',-c.wastage):'')
      +row('− Salaries <span class="small text-muted">('+esc(c.salary_basis.replace('slips','salary paid').replace('attendance','from attendance').replace('estimate','estimate from salary set'))+')</span>',-c.salary)+(c.commission?row('− Zomato / Swiggy commission',-c.commission):'');
    Object.entries(c.expenses).forEach(([k,v])=>h+=row('− '+esc(k),-v));
    h+='<tr class="'+(c.profit>=0?'table-success':'table-danger')+' fs-5"><td><b>Net profit</b> <span class="small">('+c.margin+'%)</span></td><td class="text-end"><b>'+money(c.profit)+'</b> '+chg(c.profit,p.profit)+'</td></tr>';
    if(c.discount) h+='<tr class="small text-muted"><td>Discounts given (already less in sales)</td><td class="text-end">'+money(c.discount)+'</td></tr>';
    if(c.nc_value) h+='<tr class="small text-muted"><td>No-charge / complimentary value</td><td class="text-end">'+money(c.nc_value)+'</td></tr>';
    $('pnlTable').innerHTML=h;
    $('pnlNote').innerHTML='▲▼ compared with the previous '+(Math.round((new Date(c.to)-new Date(c.from))/864e5)+1)+' days. Add rent, electricity etc. in <b>Expenses</b>; set salaries in <b>Team</b>; add recipes in <b>Inventory</b> for exact food cost.';
    const m=r.data.monthly; if(window.Chart){ if(chart) chart.destroy(); chart=new Chart($('pnlChart'),{type:'bar',data:{labels:m.map(x=>x.month),datasets:[{label:'Net sales',data:m.map(x=>x.net_sales),backgroundColor:'#9db7f5'},{label:'Profit',data:m.map(x=>x.profit),backgroundColor:m.map(x=>x.profit>=0?'#2e9e5b':'#d9534f')}]},options:{plugins:{legend:{position:'bottom'}}}}); } }); },
  exp(){ $('expCsv').href=API+'expenses&format=csv'+R(); AK.get(API+'expenses'+R()).then(r=>{ if(!ok(r)) return; const d=r.data;
    $('expCats').innerHTML=d.cats.map(c=>'<option value="'+esc(c)+'">').join(''); $('expTotal').textContent=money(d.total);
    $('expBy').innerHTML=d.by.map(b=>'<tr><td>'+esc(b.category)+'</td><td class="text-end">'+money(b.amt)+'</td></tr>').join('')||'<tr><td class="text-muted">No expenses.</td></tr>';
    $('expRows').innerHTML=d.rows.map(e=>'<tr><td class="small">'+esc(e.on_date)+'</td><td><b>'+esc(e.category)+'</b><div class="small text-muted">'+esc(e.paid_to||'')+' '+esc(e.note||'')+'</div></td><td class="small">'+esc(e.mode)+'</td><td class="text-end">'+money(e.amount)+'</td><td>'+(e.photo?'<a href="'+esc(e.photo)+'" target="_blank" rel="noopener"><i class="bi bi-paperclip"></i></a>':'')+'</td><td class="text-end text-nowrap"><button class="btn btn-sm btn-link" onclick=\'AC.expEdit('+JSON.stringify(e).replace(/'/g,'&#39;')+')\'><i class="bi bi-pencil"></i></button><button class="btn btn-sm btn-link text-danger" onclick="AC.expDel('+e.id+')"><i class="bi bi-trash"></i></button></td></tr>').join('')||'<tr><td class="text-muted p-3">No expenses in this period.</td></tr>'; }); },
  expEdit(e){ const f=$('expForm'); f.querySelector('[name=id]').value=e.id; f.date.value=e.on_date; f.amount.value=e.amount; f.category.value=e.category; f.mode.value=e.mode; f.paid_to.value=e.paid_to||''; f.note.value=e.note||''; $('expCancel').classList.remove('d-none'); f.scrollIntoView({behavior:'smooth'}); },
  expReset(){ const f=$('expForm'); f.reset(); f.querySelector('[name=id]').value=0; f.date.value=iso(new Date()); $('expCancel').classList.add('d-none'); },
  expDel(id){ AK.confirm('Delete this expense?').then(y=>{ if(y) AK.post(API+'expense_delete',{id}).then(x=>{ if(ok(x)) AC.exp(); }); }); },
  gst(){ const q=R(); AK.get(API+'gst'+q).then(r=>{ if(!ok(r)) return; const g=r.data, t=g.total;
    const card=(l,v,c)=>'<div class="col-6 col-md"><div class="card border-0 shadow-sm"><div class="card-body"><div class="small text-muted">'+l+'</div><div class="fs-5 fw-bold '+(c||'')+'">'+v+'</div></div></div></div>';
    $('gstCards').innerHTML=card('Bills',t.count)+card('Taxable value',money(t.taxable))+card('CGST '+(g.rates.cgst)+'%',money(t.cgst))+card('SGST '+(g.rates.sgst)+'%',money(t.sgst))+card('Invoice total',money(t.total),'text-primary')+card('GSTIN',esc(g.rates.gstin||'not set'));
    const L=[['invoices','All invoices'],['b2cs','GSTR-1 B2CS'],['hsn','GSTR-1 HSN summary'],['docs','GSTR-1 Documents issued'],['daily','Day-wise summary']];
    $('gstLinks').innerHTML=L.map(([p,l])=>'<a class="btn btn-sm btn-outline-primary" href="'+API+'gst&format=csv&part='+p+q+'"><i class="bi bi-file-earmark-spreadsheet"></i> '+l+'</a>').join('');
    $('gstPos').value=g.pos;
    $('gstDays').innerHTML=g.days.map(d=>'<tr><td>'+d.date+'</td><td class="text-end">'+d.count+'</td><td class="text-end">'+money(d.taxable)+'</td><td class="text-end">'+money(d.cgst)+'</td><td class="text-end">'+money(d.sgst)+'</td><td class="text-end">'+money(d.total)+'</td></tr>').join('')||'<tr><td colspan="6" class="text-muted">No bills.</td></tr>'; }); },
  gstPos(){ AK.post(API+'gst_settings',{pos:$('gstPos').value}).then(x=>{ if(ok(x)) AK.toast('success','Saved'); }); },
  tally(){ const upd=()=>$('tlDl').href=API+'tally'+R()+($('tlExp').checked?'&expenses=1':''); upd(); $('tlExp').onchange=upd;
    AK.get(API+'tally_settings').then(r=>{ if(!ok(r)) return; const L={sales:'Sales ledger',cgst:'Output CGST',sgst:'Output SGST',cash:'Cash',bank:'Bank (UPI / card / online)',debtors:'Credit (khata) debtors',giftcard:'Gift card advance',roundoff:'Round off',expense_prefix:'Expense ledger prefix (optional)'};
      $('tlForm').innerHTML='<div class="col-12"><label>Company name in Tally (optional)</label><input class="form-control form-control-sm" name="company" value="'+esc(r.data.company)+'"></div>'+Object.entries(L).map(([k,l])=>'<div class="col-6"><label>'+l+'</label><input class="form-control form-control-sm" name="'+k+'" value="'+esc(r.data.ledgers[k])+'"></div>').join(''); }); },
  tallySave(){ const d=Object.fromEntries(new FormData($('tlForm'))); AK.post(API+'tally_settings',d).then(x=>{ if(ok(x)) AK.toast('success',x.message); }); },
  recon(){ $('rcCsv').href=API+'recon&format=csv'+R(); AK.get(API+'recon'+R()).then(r=>{ if(!ok(r)) return; const s=r.data.sum;
    $('rcCards').innerHTML='<div class="col-md-3"><div class="card border-0 shadow-sm"><div class="card-body"><div class="small text-muted">As per system</div><div class="fs-5 fw-bold">'+money(s.system)+'</div></div></div></div><div class="col-md-3"><div class="card border-0 shadow-sm"><div class="card-body"><div class="small text-muted">Entered as received</div><div class="fs-5 fw-bold">'+money(s.bank)+'</div></div></div></div>'
      +'<div class="col-md-3"><div class="card border-0 shadow-sm"><div class="card-body"><div class="small text-muted">Days not checked (UPI/card)</div><div class="fs-5 fw-bold text-warning">'+s.pending+'</div></div></div></div><div class="col-md-3"><div class="card border-0 shadow-sm"><div class="card-body"><div class="small text-muted">Mismatch</div><div class="fs-5 fw-bold '+(s.mismatch?'text-danger':'text-success')+'">'+s.mismatch+'</div></div></div></div>';
    $('rcRows').innerHTML=r.data.rows.map((x,i)=>{ const d=x.diff; return '<tr data-i="'+i+'"><td class="small">'+x.date+'</td><td><span class="badge bg-secondary">'+esc(x.mode.toUpperCase())+'</span></td><td class="text-end">'+money(x.system)+'</td>'
      +'<td><input type="number" step="0.01" class="form-control form-control-sm rB" value="'+(x.bank!==null?x.bank:'')+'"></td><td><input type="number" step="0.01" class="form-control form-control-sm rC" value="'+(x.charges||'')+'"></td>'
      +'<td class="text-end '+(d===null?'text-muted':(Math.abs(d)<1?'text-success':'text-danger fw-bold'))+'">'+(d===null?'—':(Math.abs(d)<1?'✔ ok':money(d)))+'</td><td><input class="form-control form-control-sm rN" value="'+esc(x.note)+'"></td><td><button class="btn btn-sm btn-outline-primary" onclick="AC.rcSave('+i+',\''+x.date+'\',\''+x.mode+'\')">Save</button></td></tr>'; }).join('')||'<tr><td colspan="8" class="text-muted text-center py-3">No paid bills in this period.</td></tr>'; }); },
  rcSave(i,date,mode){ const tr=document.querySelector('#rcRows tr[data-i="'+i+'"]'); AK.post(API+'recon_save',{date,mode,bank_amount:tr.querySelector('.rB').value,charges:tr.querySelector('.rC').value,note:tr.querySelector('.rN').value}).then(x=>{ if(ok(x)) AC.recon(); }); }
};
$('expForm').addEventListener('submit',e=>{ e.preventDefault(); AK.post(API+'expense_save',new FormData(e.target)).then(x=>{ if(ok(x)){ AK.toast('success',x.message); AC.expReset(); AC.exp(); } }); });
$('expCancel').onclick=AC.expReset;
const LOAD={pnl:AC.pnl,exp:AC.exp,gst:AC.gst,tally:AC.tally,recon:AC.recon};
function show(k){ cur=k; document.querySelectorAll('.ac-pane').forEach(p=>p.classList.add('d-none')); $('p-'+k).classList.remove('d-none');
  document.querySelectorAll('#acTabs .nav-link').forEach(a=>a.classList.toggle('active',a.dataset.tab===k)); LOAD[k](); history.replaceState(null,'','#'+k); }
document.querySelectorAll('#acTabs .nav-link').forEach(a=>a.addEventListener('click',e=>{ e.preventDefault(); show(a.dataset.tab); }));
$('acPreset').onchange=()=>{ preset($('acPreset').value); LOAD[cur](); };
['acFrom','acTo'].forEach(i=>$(i).onchange=()=>{ $('acPreset').value='c'; LOAD[cur](); });
preset('tm'); AC.expReset();
const h=location.hash.slice(1); show(LOAD[h]&&document.querySelector('[data-tab="'+h+'"]')?h:document.querySelector('#acTabs .nav-link').dataset.tab);
})();
</script>
JS;
require __DIR__ . '/_footer.php';
