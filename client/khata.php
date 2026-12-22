<?php
/**
 * Client — Khata (credit book): customers who owe money, statement,
 * payment received, WhatsApp reminder. Bills go on khata from POS → Pay.
 */
$pageTitle = 'Khata (Credit)';
$activeNav = 'khata';
require __DIR__ . '/_header.php';
if (!planHasFeature((int)currentTenantId(), 'khata')) { echo clientUpgradeCard('khata'); require __DIR__ . '/_footer.php'; exit; }
?>
<div class="row g-3 mb-3">
  <div class="col-md-4"><div class="card border-0 shadow-sm"><div class="card-body"><div class="text-muted small">Total to collect</div><div class="fs-3 fw-bold text-danger" id="kDue">—</div></div></div></div>
  <div class="col-md-8 d-flex align-items-center justify-content-md-end gap-2">
    <input id="kSearch" class="form-control" style="max-width:260px" placeholder="Search name / mobile">
    <button class="btn btn-primary" onclick="KH.edit()"><i class="bi bi-plus-lg"></i> Add customer</button>
  </div>
</div>
<div class="card border-0 shadow-sm"><div class="card-body p-0">
  <div class="table-responsive"><table class="table table-hover mb-0 align-middle">
    <thead class="table-light"><tr><th>Customer</th><th>Mobile</th><th class="text-end">Balance due</th><th>Last entry</th><th class="text-end">Actions</th></tr></thead>
    <tbody id="kRows"><tr><td colspan="5" class="text-center text-muted py-4">Loading…</td></tr></tbody>
  </table></div>
</div></div>
<p class="small text-muted mt-2"><i class="bi bi-info-circle"></i> To give credit on a bill: <b>POS → Pay → KHATA</b>. Payments received here are counted in <b>Day Close</b> (cash) automatically.</p>

<div class="modal fade" id="stmtModal" tabindex="-1"><div class="modal-dialog modal-lg"><div class="modal-content">
  <div class="modal-header py-2"><h6 class="modal-title" id="stmtTitle"></h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body"><div class="table-responsive"><table class="table table-sm"><thead><tr><th>Date</th><th>Details</th><th class="text-end">Credit given</th><th class="text-end">Received</th></tr></thead><tbody id="stmtRows"></tbody></table></div></div>
</div></div></div>

<?php
$pageScript = <<<'JS'
<script>
(function(){
const B=AK.base, esc=s=>(s==null?'':String(s)).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const money=n=>'₹'+Number(n||0).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});
let rows=[];
function load(){
  AK.get(B+'/api/khata.php?action=list&q='+encodeURIComponent(document.getElementById('kSearch').value)).then(res=>{
    if(!res||res.status!=='success'){ AK.toast('error',(res&&res.message)||'Could not load'); return; }
    rows=res.data.accounts; document.getElementById('kDue').textContent=money(res.data.total_due);
    document.getElementById('kRows').innerHTML=rows.length?rows.map(a=>`<tr>
      <td><a href="#" onclick="KH.stmt(${a.id});return false" class="fw-semibold">${esc(a.name)}</a>${a.note?'<div class="small text-muted">'+esc(a.note)+'</div>':''}</td>
      <td>${esc(a.mobile||'')}</td>
      <td class="text-end fw-bold ${+a.balance>0?'text-danger':'text-success'}">${money(a.balance)}${+a.credit_limit>0&&+a.balance>+a.credit_limit?' <span class="badge bg-danger">over limit</span>':''}</td>
      <td class="small text-muted">${esc(a.last_at||'')}</td>
      <td class="text-end text-nowrap">
        <button class="btn btn-sm btn-success" onclick="KH.receive(${a.id})"><i class="bi bi-cash"></i> Received</button>
        <button class="btn btn-sm btn-outline-success" onclick="KH.remind(${a.id})" title="WhatsApp reminder"><i class="bi bi-whatsapp"></i></button>
        <button class="btn btn-sm btn-outline-secondary" onclick="KH.charge(${a.id})" title="Add old dues / credit"><i class="bi bi-plus"></i></button>
        <button class="btn btn-sm btn-outline-secondary" onclick="KH.edit(${a.id})"><i class="bi bi-pencil"></i></button></td></tr>`).join('')
      :'<tr><td colspan="5" class="text-center text-muted py-4">No khata customers yet</td></tr>';
  });
}
const byId=id=>rows.find(r=>r.id==id)||{};
window.KH={
  edit(id){
    const a=id?byId(id):{};
    Swal.fire({title:id?'Edit customer':'Add customer',html:`<input id="fN" class="form-control mb-2" placeholder="Name" value="${esc(a.name||'')}"><input id="fM" class="form-control mb-2" placeholder="Mobile" inputmode="numeric" value="${esc(a.mobile||'')}"><input id="fL" type="number" class="form-control mb-2" placeholder="Credit limit (0 = none)" value="${esc(a.credit_limit||'')}"><input id="fT" class="form-control" placeholder="Note" value="${esc(a.note||'')}">`,
      showCancelButton:true,confirmButtonText:'Save',preConfirm:()=>({id:id||0,name:fN.value,mobile:fM.value,credit_limit:fL.value,note:fT.value})})
      .then(r=>{ if(r.isConfirmed) AK.post(B+'/api/khata.php?action=save',r.value).then(res=>AK.handle(res,load)); });
  },
  receive(id){
    const a=byId(id);
    Swal.fire({title:'Payment received — '+esc(a.name),html:`<input id="fA" type="number" step="0.01" class="form-control mb-2" value="${Math.max(0,+a.balance).toFixed(2)}"><select id="fP" class="form-select mb-2"><option value="cash">Cash</option><option value="upi">UPI</option><option value="card">Card</option><option value="bank">Bank</option></select><input id="fT" class="form-control" placeholder="Note">`,
      showCancelButton:true,confirmButtonText:'Save',preConfirm:()=>({id:id,amount:fA.value,mode:fP.value,note:fT.value})})
      .then(r=>{ if(r.isConfirmed) AK.post(B+'/api/khata.php?action=receive',r.value).then(res=>AK.handle(res,load)); });
  },
  charge(id){
    const a=byId(id);
    Swal.fire({title:'Add credit — '+esc(a.name),html:`<input id="fA" type="number" step="0.01" class="form-control mb-2" placeholder="Amount"><input id="fT" class="form-control" placeholder="Note (e.g. old dues)">`,
      showCancelButton:true,confirmButtonText:'Add',preConfirm:()=>({id:id,amount:fA.value,note:fT.value})})
      .then(r=>{ if(r.isConfirmed) AK.post(B+'/api/khata.php?action=charge',r.value).then(res=>AK.handle(res,load)); });
  },
  remind(id){
    AK.post(B+'/api/khata.php?action=remind',{id:id}).then(res=>{
      if(!res||res.status!=='success'){ AK.toast('error',(res&&res.message)||'Failed'); return; }
      if(res.data.sent) AK.toast('success',res.message); else window.open(res.data.wa_link,'_blank');
    });
  },
  stmt(id){
    AK.get(B+'/api/khata.php?action=entries&id='+id).then(res=>{
      if(!res||res.status!=='success') return;
      document.getElementById('stmtTitle').textContent=res.data.account.name+' — balance '+money(res.data.account.balance);
      document.getElementById('stmtRows').innerHTML=res.data.entries.map(e=>`<tr><td class="small">${esc(e.created_at)}</td><td>${e.order_no?'Bill #'+esc(e.order_no):''} ${esc(e.note||'')} ${e.mode&&e.type==='credit'?'<span class="badge bg-light text-dark">'+esc(e.mode)+'</span>':''}</td>
        <td class="text-end text-danger">${e.type==='debit'?money(e.amount):''}</td><td class="text-end text-success">${e.type==='credit'?money(e.amount):''}</td></tr>`).join('')||'<tr><td colspan="4" class="text-muted">No entries</td></tr>';
      bootstrap.Modal.getOrCreateInstance(document.getElementById('stmtModal')).show();
    });
  }
};
let t; document.getElementById('kSearch').addEventListener('input',()=>{ clearTimeout(t); t=setTimeout(load,300); });
load();
})();
</script>
JS;
require __DIR__ . '/_footer.php';
