<?php
/**
 * Client — Day close / shift report: the business day's sales by payment mode
 * and source (QR, POS, waiter, Zomato, Swiggy …), complimentary and cancelled
 * orders, then a cash tally (opening + cash sales + cash in − cash out vs counted).
 */
$pageTitle = 'Day Close';
$activeNav = 'dayclose';
require __DIR__ . '/_header.php';
if (!planHasFeature((int)currentTenantId(), 'day_close')) { echo clientUpgradeCard('day_close'); require __DIR__ . '/_footer.php'; exit; }
?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
  <label class="small text-muted">Business day (4 AM → 4 AM)</label>
  <input type="date" id="dDate" class="form-control form-control-sm" style="width:auto" value="<?= e(businessDate()) ?>">
  <button class="btn btn-sm btn-outline-secondary" onclick="DC.load()"><i class="bi bi-arrow-clockwise"></i></button>
  <button class="btn btn-sm btn-outline-dark ms-auto" onclick="DC.print()"><i class="bi bi-printer"></i> Print report</button>
</div>
<div class="row g-3">
  <div class="col-lg-7">
    <div class="row g-3 mb-3" id="kpis"></div>
    <div class="card border-0 shadow-sm mb-3"><div class="card-body">
      <h6>Payment modes</h6><table class="table table-sm mb-0" id="tModes"></table>
    </div></div>
    <div class="card border-0 shadow-sm mb-3"><div class="card-body">
      <h6>Order source</h6><table class="table table-sm mb-0" id="tSrc"></table>
      <div id="aggBox" class="mt-2"></div>
    </div></div>
  </div>
  <div class="col-lg-5">
    <div class="card border-0 shadow-sm"><div class="card-body">
      <h6><i class="bi bi-cash-stack"></i> Cash tally</h6>
      <div id="closedNote"></div>
      <div class="mb-2"><label class="form-label small mb-0">Opening cash (in drawer at start)</label><input id="fOpen" type="number" step="0.01" class="form-control" oninput="DC.calc()"></div>
      <div class="d-flex justify-content-between small mb-2"><span>Cash sales + khata cash received</span><b id="fCashSales"></b></div>
      <div class="row g-2 mb-2">
        <div class="col-6"><label class="form-label small mb-0">Cash added</label><input id="fIn" type="number" step="0.01" class="form-control" value="0" oninput="DC.calc()"></div>
        <div class="col-6"><label class="form-label small mb-0">Cash paid out (expenses)</label><input id="fOut" type="number" step="0.01" class="form-control" value="0" oninput="DC.calc()"></div>
      </div>
      <div class="d-flex justify-content-between mb-2"><span>Expected in drawer</span><b id="fExp"></b></div>
      <div class="mb-2"><label class="form-label small mb-0">Counted cash</label><input id="fCount" type="number" step="0.01" class="form-control form-control-lg" oninput="DC.calc()"></div>
      <div class="d-flex justify-content-between mb-2"><span>Difference</span><b id="fDiff"></b></div>
      <input id="fNote" class="form-control mb-2" placeholder="Note (optional)">
      <label class="form-check small mb-2"><input type="checkbox" class="form-check-input" id="fWa" checked> Send summary to my WhatsApp</label>
      <button class="btn btn-primary w-100" onclick="DC.close()"><i class="bi bi-lock"></i> Close day</button>
    </div></div>
    <div class="card border-0 shadow-sm mt-3"><div class="card-body">
      <h6>Previous closings</h6><div class="table-responsive"><table class="table table-sm mb-0" id="tHist"></table></div>
    </div></div>
  </div>
</div>
<?php
$pageScript = <<<'JS'
<script>
(function(){
const B=AK.base, esc=s=>(s==null?'':String(s)).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const money=n=>'₹'+Number(n||0).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});
const LBL={cash:'Cash',upi:'UPI',card:'Card',bank:'Bank',online:'Online / app',khata:'Khata (credit)',split:'Split',nc:'Complimentary',qr:'QR menu (customer)',pos:'POS counter',waiter:'Waiter app',phone:'Phone',zomato:'Zomato',swiggy:'Swiggy'};
let S=null;
const v=id=>+document.getElementById(id).value||0;
window.DC={
  load(){
    const d=document.getElementById('dDate').value;
    AK.get(B+'/api/dayclose.php?action=summary&date='+d).then(res=>{
      if(!res||res.status!=='success'){ AK.toast('error',(res&&res.message)||'Could not load'); return; }
      S=res.data.summary; const c=res.data.closed;
      const k=[['Orders',S.orders],['Sales',money(S.sales)],['Discounts',money(S.discount)],['Unpaid',money(S.unpaid)],['Complimentary',S.nc_orders+' · '+money(S.nc_value)],['Cancelled',S.cancelled]];
      document.getElementById('kpis').innerHTML=k.map(x=>`<div class="col-6 col-md-4"><div class="card border-0 shadow-sm"><div class="card-body py-2"><div class="small text-muted">${x[0]}</div><div class="fs-5 fw-bold">${x[1]}</div></div></div></div>`).join('');
      const tr=(o)=>Object.keys(o).length?Object.entries(o).map(([m,a])=>`<tr><td>${esc(LBL[m]||m)}</td><td class="text-end fw-semibold">${money(a)}</td></tr>`).join(''):'<tr><td class="text-muted">No sales</td></tr>';
      document.getElementById('tModes').innerHTML=tr(S.by_mode);
      document.getElementById('tSrc').innerHTML=tr(S.by_source);
      document.getElementById('aggBox').innerHTML=Object.entries(S.aggregators||{}).map(([k,a])=>`<div class="alert alert-light border py-2 small mb-1"><b>${esc(LBL[k])}</b>: sales ${money(a.sales)} − commission ${a.commission_pct}% = <b>${money(a.sales-a.commission)}</b> to you (commission ${money(a.commission)})</div>`).join('');
      document.getElementById('fCashSales').textContent=money(S.cash_sales+S.khata_cash_received+(S.prepaid_cash||0));
      if(S.prepaid&&(S.prepaid.gift_cards>0||S.prepaid.memberships>0)) document.getElementById('aggBox').innerHTML+=`<div class="alert alert-light border py-2 small mb-1"><b>Gift cards sold</b> ${money(S.prepaid.gift_cards)} · <b>Membership packs sold</b> ${money(S.prepaid.memberships)} (cash ${money(S.prepaid.cash)} is in the cash count)</div>`;
      document.getElementById('fOpen').value=c?c.opening_cash:res.data.suggest_opening;
      document.getElementById('fIn').value=c?c.cash_in:0; document.getElementById('fOut').value=c?c.cash_out:0;
      document.getElementById('fCount').value=c?c.counted_cash:''; document.getElementById('fNote').value=c?(c.note||''):'';
      document.getElementById('closedNote').innerHTML=c?`<div class="alert alert-success py-1 small">Closed on ${esc(c.created_at||'')} — you can close again to update.</div>`:'';
      DC.calc();
    });
    AK.get(B+'/api/dayclose.php?action=history').then(res=>{
      if(!res||res.status!=='success') return;
      document.getElementById('tHist').innerHTML='<tr><th>Date</th><th class="text-end">Expected</th><th class="text-end">Counted</th><th class="text-end">Diff</th></tr>'+
        res.data.rows.map(r=>`<tr><td><a href="#" onclick="document.getElementById('dDate').value='${r.business_date}';DC.load();return false">${esc(r.business_date)}</a></td><td class="text-end">${money(r.expected_cash)}</td><td class="text-end">${money(r.counted_cash)}</td><td class="text-end ${+r.difference<0?'text-danger':'text-success'}">${money(r.difference)}</td></tr>`).join('');
    });
  },
  calc(){
    if(!S) return;
    const exp=v('fOpen')+S.cash_sales+S.khata_cash_received+(S.prepaid_cash||0)+v('fIn')-v('fOut');
    document.getElementById('fExp').textContent=money(exp);
    const has=document.getElementById('fCount').value!=='';
    const diff=v('fCount')-exp;
    document.getElementById('fDiff').textContent=has?money(diff):'—';
    document.getElementById('fDiff').className=!has?'':(Math.abs(diff)<0.01?'text-success':(diff<0?'text-danger':'text-warning'));
  },
  close(){
    if(document.getElementById('fCount').value===''){ AK.toast('warning','Enter the counted cash'); return; }
    AK.post(B+'/api/dayclose.php?action=close',{date:document.getElementById('dDate').value,opening_cash:v('fOpen'),cash_in:v('fIn'),cash_out:v('fOut'),counted_cash:v('fCount'),note:document.getElementById('fNote').value,send_whatsapp:document.getElementById('fWa').checked?1:''})
      .then(res=>AK.handle(res,()=>DC.load()));
  },
  print(){
    if(!S) return;
    const rows=o=>Object.entries(o).map(([m,a])=>`<tr><td>${esc(LBL[m]||m)}</td><td style="text-align:right">${money(a)}</td></tr>`).join('');
    const html=`<!doctype html><html><head><meta charset="utf-8"><style>@page{size:80mm auto;margin:0}body{font-family:Arial;font-size:12px;width:76mm;margin:0 auto;padding:3mm}table{width:100%}h3{text-align:center;margin:0}.l{border-top:1px dashed #000;margin:5px 0}</style></head><body>
      <h3>Day Close</h3><div style="text-align:center">${esc(S.date)}</div><div class="l"></div>
      <table><tr><td>Orders</td><td style="text-align:right">${S.orders}</td></tr><tr><td><b>Sales</b></td><td style="text-align:right"><b>${money(S.sales)}</b></td></tr><tr><td>Discounts</td><td style="text-align:right">${money(S.discount)}</td></tr><tr><td>Complimentary</td><td style="text-align:right">${S.nc_orders} (${money(S.nc_value)})</td></tr><tr><td>Cancelled</td><td style="text-align:right">${S.cancelled}</td></tr></table>
      <div class="l"></div><b>Payment modes</b><table>${rows(S.by_mode)}</table><div class="l"></div><b>Source</b><table>${rows(S.by_source)}</table><div class="l"></div>
      <table><tr><td>Expected cash</td><td style="text-align:right">${document.getElementById('fExp').textContent}</td></tr><tr><td>Counted</td><td style="text-align:right">${money(v('fCount'))}</td></tr><tr><td>Difference</td><td style="text-align:right">${document.getElementById('fDiff').textContent}</td></tr></table></body></html>`;
    if(window.AKBill) AKBill.printHtml(html);
  }
};
DC.load();
})();
</script>
JS;
$pageScript = '<script src="' . e(assetUrl('assets/js/bill-print.js')) . '"></script>' . $pageScript;
require __DIR__ . '/_footer.php';
