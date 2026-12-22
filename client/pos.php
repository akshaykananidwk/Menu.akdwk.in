<?php
/**
 * Client — POS billing counter.
 * Tables / open orders on the left, menu in the middle, the running bill on
 * the right: Save & KOT, print bill (GST, FSSAI, UPI QR), discount (manager
 * PIN), complimentary, split payment, khata, move / merge tables, round-off,
 * and Zomato / Swiggy / phone order entry.
 */
$pageTitle = 'POS Billing';
$activeNav = 'pos';
require __DIR__ . '/_header.php';

if (!planHasFeature((int)currentTenantId(), 'pos')) { echo clientUpgradeCard('pos'); require __DIR__ . '/_footer.php'; exit; }
$currency = $tenant['currency'] ?: '₹';
?>
<style>
.pos-wrap{display:grid;grid-template-columns:230px 1fr 380px;gap:12px;align-items:start}
@media(max-width:1200px){.pos-wrap{grid-template-columns:1fr 1fr}.pos-left{grid-column:1/-1}}
@media(max-width:768px){.pos-wrap{grid-template-columns:1fr}}
.pos-card{background:var(--card-bg,#fff);border-radius:14px;box-shadow:0 1px 4px rgba(0,0,0,.06);padding:12px}
.tbl-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(62px,1fr));gap:6px}
.tbl-btn{border:1px solid #d0d5dd;border-radius:10px;padding:8px 2px;text-align:center;background:#fff;cursor:pointer;font-weight:600;line-height:1.1}
.tbl-btn small{display:block;font-weight:400;font-size:.7rem;color:#667085}
.tbl-btn.busy{background:#fff4e5;border-color:#f79009}
.tbl-btn.sel{outline:3px solid var(--primary,#e63946)}
.open-row{display:flex;justify-content:space-between;gap:6px;padding:6px 8px;border-radius:8px;cursor:pointer;font-size:.85rem}
.open-row:hover,.open-row.sel{background:#f2f4f7}
.cat-pills{display:flex;gap:6px;overflow-x:auto;padding-bottom:6px}
.cat-pills button{white-space:nowrap}
.item-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(130px,1fr));gap:8px;max-height:62vh;overflow:auto}
.item-btn{border:1px solid #eaecf0;border-radius:12px;padding:10px;text-align:left;background:#fff;cursor:pointer;min-height:72px}
.item-btn:hover{border-color:var(--primary,#e63946)}
.item-btn.off{opacity:.45}
.item-btn .nm{font-weight:600;font-size:.88rem;line-height:1.2}
.item-btn .pr{color:#475467;font-size:.82rem;margin-top:4px}
.veg{display:inline-block;width:10px;height:10px;border:1.5px solid #12b76a;border-radius:2px;position:relative;margin-right:4px}
.veg.nv{border-color:#d92d20}
.bill-lines{max-height:38vh;overflow:auto}
.bl{display:flex;justify-content:space-between;align-items:center;gap:6px;padding:5px 0;border-bottom:1px dashed #eaecf0;font-size:.9rem}
.bl.new{background:#ecfdf3}
.bl .q button{width:26px;height:26px;padding:0;line-height:1}
.tot-row{display:flex;justify-content:space-between;font-size:.9rem}
.tot-row.big{font-size:1.25rem;font-weight:800}
.pay-row{display:flex;gap:6px;margin-bottom:6px}
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
  <div class="text-muted small"><i class="bi bi-info-circle"></i> Choose a table (or Takeaway / Delivery / Zomato / Swiggy), tap items, then <b>Save &amp; KOT</b> → <b>Pay</b>.</div>
  <div class="d-flex gap-2">
    <select id="kotWidth" class="form-select form-select-sm" style="width:auto" title="KOT printer width"><option value="80">KOT 80mm</option><option value="58">KOT 58mm</option></select>
    <input type="checkbox" id="autoPrint" class="d-none"><button id="kotTest" type="button" class="d-none"></button>
    <span id="offBadge" class="badge bg-warning text-dark align-self-center d-none"><i class="bi bi-wifi-off"></i> OFFLINE</span>
    <button class="btn btn-sm btn-outline-warning d-none" id="offSync" onclick="POS.syncOffline(true)"><i class="bi bi-cloud-upload"></i> <span id="offCount">0</span> offline bill(s) · Sync</button>
    <button class="btn btn-sm btn-outline-secondary" id="btnSettings"><i class="bi bi-gear"></i> POS settings</button>
  </div>
</div>

<div class="pos-wrap">
  <!-- LEFT: tables + open orders -->
  <div class="pos-left">
    <div class="pos-card mb-2">
      <div class="d-flex justify-content-between align-items-center mb-2"><b><i class="bi bi-grid-3x3-gap"></i> Tables</b>
        <button class="btn btn-sm btn-light" onclick="POS.reload()" title="Refresh"><i class="bi bi-arrow-clockwise"></i></button></div>
      <div id="tblGrid" class="tbl-grid"></div>
      <div class="d-grid gap-1 mt-2">
        <button class="btn btn-sm btn-outline-dark" onclick="POS.newOrder('takeaway','pos')"><i class="bi bi-bag"></i> New Takeaway</button>
        <button class="btn btn-sm btn-outline-dark" onclick="POS.newOrder('delivery','phone')"><i class="bi bi-telephone"></i> Phone / Delivery</button>
        <div class="d-flex gap-1 agg-only">
          <button class="btn btn-sm btn-outline-danger flex-fill" onclick="POS.newOrder('delivery','zomato')">Zomato</button>
          <button class="btn btn-sm btn-outline-warning flex-fill" onclick="POS.newOrder('delivery','swiggy')">Swiggy</button>
        </div>
      </div>
    </div>
    <div class="pos-card">
      <b><i class="bi bi-receipt"></i> Open orders</b>
      <div id="openList" class="mt-2 small"></div>
    </div>
  </div>

  <!-- MIDDLE: menu -->
  <div class="pos-card">
    <input id="itemSearch" class="form-control form-control-sm mb-2" placeholder="Search item… (press / to focus)">
    <div id="catPills" class="cat-pills"></div>
    <div id="itemGrid" class="item-grid"></div>
  </div>

  <!-- RIGHT: bill -->
  <div class="pos-card" id="billPanel">
    <div class="d-flex justify-content-between align-items-start">
      <div><div class="fw-bold fs-5" id="billTitle">Select a table</div><div class="small text-muted" id="billSub"></div></div>
      <div class="dropdown">
        <button class="btn btn-sm btn-light" data-bs-toggle="dropdown"><i class="bi bi-three-dots-vertical"></i></button>
        <ul class="dropdown-menu dropdown-menu-end">
          <li><a class="dropdown-item" href="#" onclick="POS.moveDlg();return false"><i class="bi bi-arrow-left-right"></i> Move to table</a></li>
          <li><a class="dropdown-item" href="#" onclick="POS.mergeDlg();return false"><i class="bi bi-intersect"></i> Merge another order into this</a></li>
          <li><a class="dropdown-item" href="#" onclick="POS.ncDlg();return false"><i class="bi bi-gift"></i> Complimentary (NC)</a></li>
          <li><hr class="dropdown-divider"></li>
          <li><a class="dropdown-item text-danger" href="#" onclick="POS.cancelOrder();return false"><i class="bi bi-x-circle"></i> Cancel order</a></li>
        </ul>
      </div>
    </div>
    <div class="row g-1 mt-2" id="custBox">
      <div class="col-6"><input id="cName" class="form-control form-control-sm" placeholder="Customer name"></div>
      <div class="col-6"><input id="cMobile" class="form-control form-control-sm" placeholder="Mobile" inputmode="numeric"></div>
      <div class="col-12 small" id="guestBadge" style="display:none"></div>
      <div class="col-12" id="extRefBox" style="display:none"><input id="extRef" class="form-control form-control-sm" placeholder="Zomato / Swiggy order ID"></div>
    </div>
    <div class="bill-lines mt-2" id="billLines"><div class="text-muted small py-4 text-center">No items yet</div></div>
    <div class="mt-2" id="billTotals"></div>
    <div class="d-grid gap-2 mt-2">
      <button class="btn btn-primary" id="btnSave" onclick="POS.save()"><i class="bi bi-send"></i> Save &amp; KOT</button>
      <div class="d-flex gap-2">
        <button class="btn btn-outline-secondary flex-fill" onclick="POS.discountDlg()"><i class="bi bi-percent"></i> Discount</button>
        <button class="btn btn-outline-dark flex-fill" onclick="POS.printBill()"><i class="bi bi-printer"></i> Bill</button>
        <button class="btn btn-success flex-fill" onclick="POS.payDlg()"><i class="bi bi-cash-coin"></i> Pay</button>
      </div>
    </div>
  </div>
</div>

<!-- Pay modal -->
<div class="modal fade" id="payModal" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
  <div class="modal-header py-2"><h6 class="modal-title">Settle bill — <span id="payTotal"></span></h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body">
    <div class="d-flex flex-wrap gap-1 mb-2" id="quickPay"></div>
    <div id="payRows"></div>
    <button class="btn btn-sm btn-light" onclick="POS.addPayRow()"><i class="bi bi-plus"></i> Split: add another payment</button>
    <div id="khataBox" class="border rounded p-2 mt-2" style="display:none">
      <div class="small fw-semibold mb-1"><i class="bi bi-journal-text"></i> Khata customer</div>
      <div class="row g-1"><div class="col-6"><input id="kName" class="form-control form-control-sm" placeholder="Name"></div>
        <div class="col-6"><input id="kMobile" class="form-control form-control-sm" placeholder="Mobile" inputmode="numeric"></div></div>
    </div>
    <div id="tipBox" class="border rounded p-2 mt-2" style="display:none">
      <div class="small fw-semibold mb-1"><i class="bi bi-heart"></i> Tip (optional, not added to the bill)</div>
      <div class="row g-1"><div class="col-4"><input id="tipAmt" type="number" min="0" step="1" class="form-control form-control-sm" placeholder="₹ 0"></div>
        <div class="col-4"><select id="tipMode" class="form-select form-select-sm"><option value="cash">Cash</option><option value="upi">UPI</option><option value="card">Card</option></select></div>
        <div class="col-4"><select id="tipStaff" class="form-select form-select-sm"><option value="0">Waiter of order</option></select></div></div>
    </div>
    <div class="mt-2 d-flex justify-content-between"><span>Received</span><b id="payRecv"></b></div>
    <div class="d-flex justify-content-between"><span id="payDiffLbl">Balance</span><b id="payDiff"></b></div>
  </div>
  <div class="modal-footer py-2">
    <label class="form-check small me-auto"><input type="checkbox" class="form-check-input" id="printAfterPay" checked> Print bill</label>
    <button class="btn btn-success" onclick="POS.settle()"><i class="bi bi-check2-circle"></i> Settle</button>
  </div>
</div></div></div>

<!-- Settings modal -->
<div class="modal fade" id="setModal" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
  <div class="modal-header py-2"><h6 class="modal-title">POS &amp; bill settings</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body">
    <div class="mb-2"><label class="form-label small mb-0">UPI ID (QR on bill)</label><input id="sUpi" class="form-control form-control-sm" placeholder="yourname@okhdfcbank"></div>
    <div class="mb-2"><label class="form-label small mb-0">FSSAI licence no. (14 digits)</label><input id="sFssai" class="form-control form-control-sm" inputmode="numeric" maxlength="14"></div>
    <div class="mb-2"><label class="form-label small mb-0">Bill footer</label><input id="sFooter" class="form-control form-control-sm" placeholder="Thank you! Visit again."></div>
    <div class="row g-2 mb-2">
      <div class="col-6"><label class="form-label small mb-0">Bill paper</label><select id="sWidth" class="form-select form-select-sm"><option value="80">80 mm</option><option value="58">58 mm</option></select></div>
      <div class="col-6 d-flex align-items-end"><label class="form-check"><input type="checkbox" class="form-check-input" id="sRound"> Round off to ₹1</label></div>
    </div>
    <div class="row g-2 mb-2 agg-only">
      <div class="col-6"><label class="form-label small mb-0">Zomato commission %</label><input id="sZom" type="number" step="0.1" class="form-control form-control-sm"></div>
      <div class="col-6"><label class="form-label small mb-0">Swiggy commission %</label><input id="sSwg" type="number" step="0.1" class="form-control form-control-sm"></div>
    </div>
    <div class="border rounded p-2">
      <div class="small fw-semibold">Manager PIN <span class="text-muted fw-normal" id="pinState"></span></div>
      <div class="small text-muted mb-1">Needed for discounts, removing items and complimentary bills.</div>
      <div class="d-flex gap-2"><input id="sPin" class="form-control form-control-sm" placeholder="New 4–6 digit PIN" inputmode="numeric" maxlength="6">
        <label class="form-check small text-nowrap"><input type="checkbox" class="form-check-input" id="sClearPin"> Remove PIN</label></div>
    </div>
  </div>
  <div class="modal-footer py-2"><button class="btn btn-primary" onclick="POS.saveSettings()">Save</button></div>
</div></div></div>

<?php
$posCfg = json_encode(['base' => BASE_URL, 'cur' => $currency, 'tid' => (int)$tenant['id'], 'name' => $tenant['restaurant_name'],
    'autoPrint' => planHasFeature((int)$tenant['id'], 'auto_print')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
$kotJs  = e(assetUrl('assets/js/kot-print.js'));
$billJs = e(assetUrl('assets/js/bill-print.js'));
$pageScript = '<script src="' . $kotJs . '"></script><script src="' . $billJs . '"></script><script>const POSCFG=' . $posCfg . ';</script>' . <<<'JS'
<script>
(function(){
const C=POSCFG, B=C.base;
const esc=s=>(s==null?'':String(s)).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const money=n=>C.cur+Number(n||0).toFixed(2);
const csrf=document.querySelector('meta[name="csrf-token"]').content;
AKKot.init({tenant:C.tid,name:C.name,allowed:true,autoEl:document.getElementById('autoPrint'),widthEl:document.getElementById('kotWidth'),testEl:document.getElementById('kotTest')});

function api(action,body){
  return fetch(B+'/api/pos.php?action='+action,{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf,'X-Requested-With':'XMLHttpRequest'},body:JSON.stringify(body||{})}).then(r=>r.json());
}
/** POST that asks for the manager PIN when the server says so, then retries. */
function apiPin(action,body){
  return api(action,body).then(res=>{
    if(res&&res.status!=='success'&&res.data&&res.data.need_pin){
      return Swal.fire({title:'Manager PIN',input:'password',inputAttributes:{inputmode:'numeric',maxlength:6,autocomplete:'off'},showCancelButton:true,confirmButtonText:'OK'})
        .then(r=>{ if(!r.isConfirmed) return null; const b2=Object.assign({},body,{pin:r.value}); return api(action,b2).then(x=>needAppr(x,action,b2)); });
    }
    return needAppr(res,action,body);
  });
}
/** v1.21 owner approval: big discount / remove item / NC waits for the owner's OK (WhatsApp link or panel). */
function needAppr(res,action,body){
  if(!(res&&res.status!=='success'&&res.data&&res.data.need_approval)) return res;
  const d=res.data;
  return Swal.fire({icon:'info',title:'Owner approval needed',html:esc(res.message||'')+'<div class="small text-muted mt-2">The owner gets a WhatsApp link to approve.</div>',
      showCancelButton:true,showDenyButton:!!d.pin_ok,confirmButtonText:'Ask owner',denyButtonText:'Manager PIN',cancelButtonText:'Cancel'}).then(r=>{
    if(r.isDenied) return Swal.fire({title:'Manager PIN',input:'password',inputAttributes:{inputmode:'numeric',maxlength:6,autocomplete:'off'},showCancelButton:true})
        .then(p=>p.isConfirmed?api(action,Object.assign({},body,{pin:p.value})):null);
    if(!r.isConfirmed) return null;
    const reason=body.reason||'';
    return AK.post(B+'/api/biz.php?action=appr_request',{kind:d.kind,order_id:body.order_id||0,amount:d.amount,detail:res.message||'',reason:reason}).then(a=>{
      if(!a||a.status!=='success'){ AK.toast('error',(a&&a.message)||'Could not send'); return null; }
      const aid=a.data.approval_id;
      return new Promise(resolve=>{
        let stop=false, t=null;
        const poll=()=>{ if(stop) return; AK.get(B+'/api/biz.php?action=appr_status&id='+aid).then(x=>{ if(stop) return;
            const st=x&&x.status==='success'?x.data.status:'';
            if(st==='approved'){ stop=true; Swal.close(); api(action,Object.assign({},body,{approval_id:aid})).then(resolve); return; }
            if(st==='rejected'||st==='expired'||st==='used'){ stop=true; Swal.close(); AK.toast('error','Owner '+(st==='rejected'?'rejected':st)+' this request.'); resolve(null); return; }
            t=setTimeout(poll,3000); }).catch(()=>{ t=setTimeout(poll,5000); }); };
        Swal.fire({title:'Waiting for owner…',html:'Request sent on WhatsApp. This closes by itself when the owner approves.',allowOutsideClick:false,showCancelButton:true,showConfirmButton:false,cancelButtonText:'Stop waiting',didOpen:()=>{ Swal.showLoading(); poll(); }})
          .then(()=>{ if(!stop){ stop=true; clearTimeout(t); resolve(null); } });
      });
    });
  });
}
function done(res,msg){ if(!res) return false; if(res.status==='success'){ AK.toast('success',msg||res.message||'Done'); return true; } AK.toast('error',res.message||'Something went wrong'); return false; }

const S={boot:null,cat:0,q:'',tableId:null,orderId:null,order:null,type:'dinein',source:'pos',lines:[]};
const TYPE_LBL={dinein:'Dine-in',takeaway:'Takeaway',delivery:'Delivery'};

const OFFKEY='akPosBoot_'+C.tid, QKEY='akPosOffline_'+C.tid;
function load(){
  return AK.get(B+'/api/pos.php?action=boot').catch(()=>{
    // v1.21 offline: use the last saved menu on this device.
    let saved=null; try{ saved=JSON.parse(localStorage.getItem(OFFKEY)||'null'); }catch(e){}
    if(saved&&saved.features&&saved.features.offline){ setOffline(true); saved.open=[]; return {status:'success',data:saved,offline:true}; }
    return {status:'error',message:'No internet. Open POS once while online to use offline billing.'};
  }).then(res=>{
    if(!res||res.status!=='success'){ AK.toast('error',(res&&res.message)||'Could not load POS'); return; }
    S.boot=res.data;
    if(!res.offline){ setOffline(false); if(S.boot.features&&S.boot.features.offline){ try{ localStorage.setItem(OFFKEY,JSON.stringify(Object.assign({},S.boot,{open:[]}))); }catch(e){} } }
    document.querySelectorAll('.agg-only').forEach(el=>el.style.display=S.boot.features.aggregators?'':'none');
    renderTables(); renderOpen(); renderCats(); renderItems();
  });
}
function openByTable(){ const m={}; (S.boot.open||[]).forEach(o=>{ if(o.table_id){ (m[o.table_id]=m[o.table_id]||[]).push(o); } }); return m; }
function renderTables(){
  const busy=openByTable();
  document.getElementById('tblGrid').innerHTML=(S.boot.tables||[]).map(t=>{
    const os=busy[t.id]||[]; const amt=os.reduce((s,o)=>s+(+o.total),0);
    return `<div class="tbl-btn ${os.length?'busy':''} ${S.tableId==t.id?'sel':''}" onclick="POS.pickTable(${t.id})">${esc(t.table_no)}<small>${os.length?money(amt):'free'}</small></div>`;
  }).join('')||'<div class="small text-muted">No tables yet — add them in Tables.</div>';
}
function renderOpen(){
  const tn={}; (S.boot.tables||[]).forEach(t=>tn[t.id]=t.table_no);
  const list=(S.boot.open||[]);
  document.getElementById('openList').innerHTML=list.length?list.map(o=>
    `<div class="open-row ${S.orderId==o.id?'sel':''}" onclick="POS.pickOrder(${o.id})"><span><b>${o.table_id?('T'+esc(tn[o.table_id]||'')):esc(TYPE_LBL[o.order_type]||o.order_type)}</b> · ${esc(o.customer_name||'')}<br><span class="text-muted">#${esc(o.order_no)}</span></span><b>${money(o.total)}</b></div>`).join('')
    :'<div class="text-muted">No open orders</div>';
}
function renderCats(){
  const cats=[{id:0,name:'All'}].concat(S.boot.categories||[]);
  document.getElementById('catPills').innerHTML=cats.map(c=>`<button class="btn btn-sm ${S.cat==c.id?'btn-dark':'btn-outline-secondary'}" onclick="POS.cat(${c.id})">${esc(c.name)}</button>`).join('');
}
function renderItems(){
  const q=S.q.toLowerCase();
  const items=(S.boot.items||[]).filter(i=>(!S.cat||i.category_id==S.cat)&&(!q||i.name.toLowerCase().includes(q)));
  document.getElementById('itemGrid').innerHTML=items.map(i=>
    `<div class="item-btn ${+i.is_available?'':'off'}" onclick="POS.add(${i.id})" title="${+i.is_available?'':'Sold out'}"><div class="nm"><span class="veg ${+i.is_veg?'':'nv'}"></span>${esc(i.name)}</div><div class="pr">${money(i.price)}${i.variants.length?' +':''}</div></div>`).join('')
    ||'<div class="text-muted small p-3">No items</div>';
}
function itemById(id){ return (S.boot.items||[]).find(i=>i.id==id); }
function lineUnit(l){ const it=itemById(l.id); let u=+it.price; if(l.variant){ const v=it.variants.find(v=>v.label===l.variant); if(v) u=+v.price; } (l.addons||[]).forEach(a=>{ const x=it.addons.find(y=>y.name===a); if(x) u+=+x.price; }); return u; }

function header(){
  const tn={}; (S.boot&&S.boot.tables||[]).forEach(t=>tn[t.id]=t.table_no);
  let title='Select a table', sub='';
  if(S.order){ title=(S.order.table_no?('Table '+S.order.table_no):(TYPE_LBL[S.order.order_type]||S.order.order_type)); sub='#'+S.order.order_no+' · '+S.order.status+((S.order.meta&&S.order.meta.source&&S.order.meta.source!=='pos')?(' · '+S.order.meta.source.toUpperCase()):''); }
  else if(S.tableId){ title='Table '+(tn[S.tableId]||''); sub='New order'; }
  else if(S.type!=='dinein'||S.source!=='pos'){ title=(S.source==='zomato'||S.source==='swiggy')?S.source.charAt(0).toUpperCase()+S.source.slice(1)+' order':(S.source==='phone'?'Phone / Delivery':TYPE_LBL[S.type]); sub='New order'; }
  document.getElementById('billTitle').textContent=title; document.getElementById('billSub').textContent=sub;
  document.getElementById('extRefBox').style.display=(!S.order&&(S.source==='zomato'||S.source==='swiggy'))?'':'none';
}
function renderBill(){
  header();
  const o=S.order, rows=[];
  if(o){ (o.items||[]).forEach(i=>rows.push(`<div class="bl"><div><div>${esc(i.item_name)}${i.variant_label?' <small>('+esc(i.variant_label)+')</small>':''}</div><small class="text-muted">${i.qty} × ${money(i.price)}${i.notes?' · '+esc(i.notes):''}</small></div>
      <div class="d-flex align-items-center gap-1"><b>${money(i.total)}</b>
      <div class="dropdown"><button class="btn btn-sm btn-link text-muted p-0 px-1" data-bs-toggle="dropdown"><i class="bi bi-three-dots"></i></button><ul class="dropdown-menu dropdown-menu-end">
      <li><a class="dropdown-item" href="#" onclick="POS.lineDisc(${i.id});return false">Item discount %</a></li>
      <li><a class="dropdown-item text-danger" href="#" onclick="POS.voidLine(${i.id});return false">Remove item</a></li></ul></div></div></div>`)); }
  S.lines.forEach((l,ix)=>{ const u=lineUnit(l); rows.push(`<div class="bl new"><div><div>${esc(itemById(l.id).name)}${l.variant?' <small>('+esc(l.variant)+')</small>':''}${(l.addons||[]).length?' <small>+'+esc(l.addons.join(', +'))+'</small>':''}</div><small class="text-muted">${money(u)} · not sent yet</small></div>
      <div class="d-flex align-items-center gap-1 q"><button class="btn btn-sm btn-outline-secondary" onclick="POS.qty(${ix},-1)">−</button><b style="min-width:22px;text-align:center">${l.qty}</b><button class="btn btn-sm btn-outline-secondary" onclick="POS.qty(${ix},1)">+</button><b style="min-width:70px;text-align:right">${money(u*l.qty)}</b></div></div>`); });
  document.getElementById('billLines').innerHTML=rows.join('')||'<div class="text-muted small py-4 text-center">No items yet</div>';
  const pend=S.lines.reduce((s,l)=>s+lineUnit(l)*l.qty,0);
  let t='';
  if(o){
    const m=o.meta||{};
    t+=`<div class="tot-row"><span>Subtotal</span><span>${money(o.subtotal)}</span></div>`;
    if(+o.tax) t+=`<div class="tot-row"><span>GST</span><span>${money(o.tax)}</span></div>`;
    if(+o.service_charge) t+=`<div class="tot-row"><span>Service</span><span>${money(o.service_charge)}</span></div>`;
    if(+m.delivery_charge) t+=`<div class="tot-row"><span>Delivery</span><span>${money(m.delivery_charge)}</span></div>`;
    if(+o.discount) t+=`<div class="tot-row text-success"><span>${m.nc?'Complimentary':'Discount'}</span><span>−${money(o.discount)}</span></div>`;
    if(+m.round_off) t+=`<div class="tot-row text-muted"><span>Round off</span><span>${(+m.round_off>0?'+':'')+Number(m.round_off).toFixed(2)}</span></div>`;
    t+=`<div class="tot-row big"><span>Total</span><span>${money(o.total)}</span></div>`;
  }
  if(pend>0) t+=`<div class="tot-row text-success mt-1"><span>+ New items (before tax)</span><span>${money(pend)}</span></div>`;
  document.getElementById('billTotals').innerHTML=t;
  document.getElementById('btnSave').disabled=!S.lines.length;
  renderTables(); renderOpen();
}
// ---- v1.21 offline helpers ----
const OFF={on:false,busy:false};
function offQueue(){ try{ return JSON.parse(localStorage.getItem(QKEY)||'[]'); }catch(e){ return []; } }
function offSave(q){ try{ localStorage.setItem(QKEY,JSON.stringify(q)); }catch(e){} offBadge(); }
function offBadge(){ const n=offQueue().length; const b=document.getElementById('offSync'); if(!b) return; b.classList.toggle('d-none',!n); document.getElementById('offCount').textContent=n; }
function setOffline(v){ OFF.on=!!v; const b=document.getElementById('offBadge'); if(b) b.classList.toggle('d-none',!OFF.on); offBadge(); }
// ---- v1.21 guest recognition badge ----
let gTimer=null;
function guestBadge(){
  const box=document.getElementById('guestBadge'); const m=document.getElementById('cMobile').value.replace(/\D/g,'');
  if(!S.boot||!S.boot.features||!S.boot.features.guest||m.length!==10||OFF.on){ box.style.display='none'; return; }
  clearTimeout(gTimer); gTimer=setTimeout(()=>AK.get(B+'/api/guest.php?action=lookup&mobile='+m).then(r=>{
    if(!r||r.status!=='success'||!r.data.visits){ box.style.display='none'; return; } const g=r.data;
    if(!document.getElementById('cName').value&&g.name) document.getElementById('cName').value=g.name;
    box.innerHTML='<div class="alert alert-info py-1 px-2 mb-0">'+(g.vip?'⭐ <b>VIP</b> · ':'')+'<b>'+esc(g.level)+'</b> · '+g.visits+' visits · avg '+money(g.avg)+(g.occasion?' · '+esc(g.occasion):'')+
      (g.favourites.length?'<br>Likes: '+esc(g.favourites.slice(0,4).join(', ')):'')+(g.prefs?'<br>Note: '+esc(g.prefs):'')+(g.points!=null&&g.points>0?' · '+g.points+' pts':'')+'</div>';
    box.style.display=''; }).catch(()=>{}),350);
}
function setOrder(o){ S.order=o; S.orderId=o?o.id:null; if(o){ S.tableId=o.table_id||null; document.getElementById('cName').value=o.customer_name||''; document.getElementById('cMobile').value=o.customer_mobile||''; } }
function refreshOrder(){ if(!S.orderId) return Promise.resolve(); return AK.get(B+'/api/pos.php?action=order&id='+S.orderId).then(r=>{ if(r&&r.status==='success'){ setOrder(r.data.order); renderBill(); } }); }
function reset(){ S.order=null;S.orderId=null;S.tableId=null;S.lines=[];S.type='dinein';S.source='pos'; document.getElementById('cName').value='';document.getElementById('cMobile').value='';document.getElementById('extRef').value=''; document.getElementById('guestBadge').style.display='none'; }

const POS=window.POS={
  reload(){ return load().then(()=>{ if(S.orderId) refreshOrder(); else renderBill(); }); },
  cat(id){ S.cat=id; renderCats(); renderItems(); },
  pickTable(id){
    if(S.lines.length&&!confirm('Discard items not sent yet?')) return;
    reset(); S.tableId=id;
    const os=(openByTable()[id]||[]);
    if(os.length){ S.orderId=os[os.length-1].id; refreshOrder(); } else { renderBill(); }
  },
  pickOrder(id){ if(S.lines.length&&!confirm('Discard items not sent yet?')) return; reset(); S.orderId=id; refreshOrder(); },
  newOrder(type,source){ if(S.lines.length&&!confirm('Discard items not sent yet?')) return; reset(); S.type=type; S.source=source; renderBill(); document.getElementById('cName').focus(); },
  add(id){
    const it=itemById(id); if(!it) return;
    if(!S.tableId&&!S.orderId&&S.type==='dinein'&&S.source==='pos'){ AK.toast('info','Choose a table or New Takeaway first'); return; }
    if(!+it.is_available){ AK.toast('warning',it.name+' is marked sold out'); }
    if(!it.variants.length&&!it.addons.length){ POS.push({id:id,qty:1,variant:'',addons:[]}); return; }
    const vHtml=it.variants.length?('<div class="text-start mb-2"><b>Size</b>'+[{label:'',price:it.price}].concat(it.variants).map((v,i)=>`<label class="d-block"><input type="radio" name="pv" value="${esc(v.label)}" ${i===0?'checked':''}> ${v.label?esc(v.label):'Regular'} — ${money(v.price)}</label>`).join('')+'</div>'):'';
    const aHtml=it.addons.length?('<div class="text-start"><b>Add-ons</b>'+it.addons.map(a=>`<label class="d-block"><input type="checkbox" name="pa" value="${esc(a.name)}"> ${esc(a.name)} +${money(a.price)}</label>`).join('')+'</div>'):'';
    Swal.fire({title:esc(it.name),html:vHtml+aHtml,showCancelButton:true,confirmButtonText:'Add',preConfirm:()=>{
      const v=document.querySelector('input[name="pv"]:checked'); return {variant:v?v.value:'',addons:[...document.querySelectorAll('input[name="pa"]:checked')].map(x=>x.value)}; }})
      .then(r=>{ if(r.isConfirmed) POS.push({id:id,qty:1,variant:r.value.variant,addons:r.value.addons}); });
  },
  push(l){ const k=JSON.stringify([l.id,l.variant,l.addons]); const ex=S.lines.find(x=>JSON.stringify([x.id,x.variant,x.addons])===k); if(ex) ex.qty++; else S.lines.push(l); renderBill(); },
  qty(ix,d){ S.lines[ix].qty+=d; if(S.lines[ix].qty<=0) S.lines.splice(ix,1); renderBill(); },
  save(){
    if(!S.lines.length) return;
    if(OFF.on){ POS.offlineBill(); return; }
    const btn=document.getElementById('btnSave'); btn.disabled=true;
    const body={items:S.lines.map(l=>({id:l.id,qty:l.qty,variant:l.variant,addons:l.addons}))};
    if(S.orderId) body.order_id=S.orderId;
    else Object.assign(body,{table_id:S.tableId||0,order_type:S.tableId?'dinein':S.type,source:S.source,customer_name:document.getElementById('cName').value,customer_mobile:document.getElementById('cMobile').value,ext_ref:document.getElementById('extRef').value});
    api('save',body).then(res=>{
      btn.disabled=false;
      if(!done(res)) return;
      const o=res.data.order; S.lines=[];
      if(o.kot_items&&o.kot_items.length){ AKKot.print(Object.assign({},o,{items:o.kot_items})); }
      setOrder(o); load().then(renderBill);
    }).catch(()=>{ btn.disabled=false;
      if(S.boot&&S.boot.features&&S.boot.features.offline&&!S.orderId){ setOffline(true); AK.toast('warning','Internet is down — billing offline'); POS.offlineBill(); return; }
      AK.toast('error','Network error'); });
  },
  // ---- v1.21 offline billing ----
  offlineBill(){
    if(S.orderId){ AK.toast('warning','This running order is on the server. Start a new bill (takeaway / table) while offline.'); return; }
    if(!S.tableId&&S.type==='dinein'&&S.source==='pos'){ AK.toast('info','Choose a table or New Takeaway first'); return; }
    const tx=S.boot.tax||{cgst:0,sgst:0,svc:0};
    const sub=S.lines.reduce((s,l)=>s+lineUnit(l)*l.qty,0), tax=sub*((+tx.cgst||0)+(+tx.sgst||0))/100, svc=sub*(+tx.svc||0)/100;
    let total=Math.round((sub+tax+svc)*100)/100; if(S.boot.settings&&S.boot.settings.round_off) total=Math.round(total);
    Swal.fire({title:'Offline bill · '+money(total),html:'<div class="text-start small mb-2">Saved on this device and uploaded when the internet is back.</div><select id="ofMode" class="form-select"><option value="cash">Cash</option><option value="upi">UPI</option><option value="card">Card</option></select>',
      showCancelButton:true,confirmButtonText:'Paid · print bill'}).then(r=>{
      if(!r.isConfirmed) return;
      const bill={local_id:'L'+C.tid+'-'+Date.now().toString(36)+Math.random().toString(36).slice(2,6),created_at:new Date(Date.now()-new Date().getTimezoneOffset()*60000).toISOString().slice(0,19).replace('T',' '),
        order_type:S.tableId?'dinein':(S.type==='delivery'?'delivery':(S.type||'takeaway')),table_id:S.tableId||0,customer_name:document.getElementById('cName').value,customer_mobile:document.getElementById('cMobile').value,
        items:S.lines.map(l=>({id:l.id,qty:l.qty,variant:l.variant,addons:l.addons})),payments:[{mode:document.getElementById('ofMode').value,amount:total}],total:total,
        _print:{lines:S.lines.map(l=>({name:itemById(l.id).name+(l.variant?' ('+l.variant+')':''),qty:l.qty,amt:lineUnit(l)*l.qty})),sub:sub,tax:tax,svc:svc}};
      const q=offQueue(); q.push(bill); offSave(q);
      POS.offlinePrint(bill); reset(); renderBill(); AK.toast('success','Offline bill saved');
    });
  },
  offlinePrint(b){
    const p=b._print, w=window.open('','_blank','width=380,height=600'); if(!w){ AK.toast('info','Allow pop-ups to print'); return; }
    w.document.write('<html><head><meta charset="utf-8"><title>Bill</title><style>body{font-family:monospace;font-size:13px;width:72mm;margin:0 auto}td{padding:1px 0}.r{text-align:right}hr{border:0;border-top:1px dashed #000}</style></head><body>'+
      '<div style="text-align:center"><b>'+esc(C.name)+'</b><br>Bill (offline) '+esc(b.local_id.slice(-6))+'<br>'+esc(b.created_at)+'</div><hr><table style="width:100%">'+
      p.lines.map(l=>'<tr><td>'+l.qty+' x '+esc(l.name)+'</td><td class="r">'+l.amt.toFixed(2)+'</td></tr>').join('')+'</table><hr><table style="width:100%">'+
      '<tr><td>Subtotal</td><td class="r">'+p.sub.toFixed(2)+'</td></tr>'+(p.tax?'<tr><td>GST</td><td class="r">'+p.tax.toFixed(2)+'</td></tr>':'')+(p.svc?'<tr><td>Service</td><td class="r">'+p.svc.toFixed(2)+'</td></tr>':'')+
      '<tr><td><b>Total</b></td><td class="r"><b>'+b.total.toFixed(2)+'</b></td></tr><tr><td>Paid ('+esc(b.payments[0].mode)+')</td><td class="r">'+b.total.toFixed(2)+'</td></tr></table><hr><div style="text-align:center">Thank you!</div>'+
      '<script>window.onload=function(){window.print();setTimeout(function(){window.close()},500)}<\/script></body></html>');
    w.document.close();
  },
  syncOffline(manual){
    const q=offQueue(); if(!q.length||OFF.busy) return Promise.resolve();
    OFF.busy=true;
    return api('offline_sync',{bills:q.slice(0,50).map(b=>{ const c=Object.assign({},b); delete c._print; return c; })}).then(res=>{
      OFF.busy=false;
      if(!res||res.status!=='success'){ if(manual) AK.toast('error',(res&&res.message)||'Sync failed'); return; }
      const ok=new Set((res.data.results||[]).filter(x=>!x.error||x.error==='No valid items').map(x=>x.local_id));
      offSave(offQueue().filter(b=>!ok.has(b.local_id))); setOffline(false);
      AK.toast('success',res.message); load().then(renderBill);
    }).catch(()=>{ OFF.busy=false; setOffline(true); if(manual) AK.toast('error','Still offline'); });
  },
  printBill(){ if(!S.orderId){ AK.toast('info','Save the order first'); return; } if(S.lines.length){ AK.toast('warning','Save & KOT the new items first'); return; } AKBill.print(S.orderId); },
  discountDlg(){
    if(!S.orderId){ AK.toast('info','Save the order first'); return; }
    Swal.fire({title:'Bill discount',html:`<div class="d-flex gap-2"><select id="dType" class="form-select"><option value="pct">%</option><option value="flat">${esc(C.cur)} flat</option></select><input id="dVal" type="number" min="0" step="0.01" class="form-control" placeholder="0 = remove"></div><input id="dWhy" class="form-control mt-2" placeholder="Reason (regular customer, offer…)">`,
      showCancelButton:true,confirmButtonText:'Apply',preConfirm:()=>({type:document.getElementById('dType').value,value:document.getElementById('dVal').value,reason:document.getElementById('dWhy').value})})
      .then(r=>{ if(!r.isConfirmed) return; apiPin('discount',Object.assign({order_id:S.orderId},r.value)).then(res=>{ if(done(res)){ setOrder(res.data.order); renderBill(); load(); } }); });
  },
  lineDisc(lineId){
    Swal.fire({title:'Item discount %',input:'number',inputAttributes:{min:0,max:100,step:1},inputValue:0,showCancelButton:true}).then(r=>{
      if(!r.isConfirmed) return; apiPin('line_discount',{order_id:S.orderId,line_id:lineId,pct:r.value}).then(res=>{ if(done(res)){ setOrder(res.data.order); renderBill(); load(); } }); });
  },
  voidLine(lineId){
    Swal.fire({title:'Remove this item?',input:'text',inputPlaceholder:'Reason',showCancelButton:true,confirmButtonText:'Remove',confirmButtonColor:'#d92d20'}).then(r=>{
      if(!r.isConfirmed) return; apiPin('void_line',{order_id:S.orderId,line_id:lineId,reason:r.value}).then(res=>{ if(done(res)){ setOrder(res.data.order); renderBill(); load(); } }); });
  },
  ncDlg(){
    if(!S.orderId){ AK.toast('info','Save the order first'); return; }
    Swal.fire({title:'Complimentary (no charge)',input:'text',inputPlaceholder:'Reason: owner guest, staff meal, complaint…',showCancelButton:true,confirmButtonText:'Mark NC'}).then(r=>{
      if(!r.isConfirmed) return; apiPin('nc',{order_id:S.orderId,reason:r.value}).then(res=>{ if(done(res)){ const id=S.orderId; reset(); load().then(renderBill); AKBill.print(id); } }); });
  },
  moveDlg(){
    if(!S.orderId){ AK.toast('info','Open an order first'); return; }
    const opts={}; (S.boot.tables||[]).forEach(t=>{ if(t.id!=S.order.table_id) opts[t.id]='Table '+t.table_no; });
    Swal.fire({title:'Move to table',input:'select',inputOptions:opts,showCancelButton:true}).then(r=>{
      if(!r.isConfirmed) return; api('move',{order_id:S.orderId,table_id:r.value}).then(res=>{ if(done(res)){ setOrder(res.data.order); load().then(renderBill); } }); });
  },
  mergeDlg(){
    if(!S.orderId){ AK.toast('info','Open the order to keep first'); return; }
    const tn={}; (S.boot.tables||[]).forEach(t=>tn[t.id]=t.table_no);
    const opts={}; (S.boot.open||[]).forEach(o=>{ if(o.id!=S.orderId) opts[o.id]=(o.table_id?('Table '+tn[o.table_id]):(TYPE_LBL[o.order_type]||''))+' · #'+o.order_no+' · '+money(o.total); });
    if(!Object.keys(opts).length){ AK.toast('info','No other open order to merge'); return; }
    Swal.fire({title:'Merge into this bill',input:'select',inputOptions:opts,showCancelButton:true,confirmButtonText:'Merge'}).then(r=>{
      if(!r.isConfirmed) return; api('merge',{from_id:r.value,into_id:S.orderId}).then(res=>{ if(done(res)){ setOrder(res.data.order); load().then(renderBill); } }); });
  },
  cancelOrder(){
    if(!S.orderId) return;
    Swal.fire({title:'Cancel this order?',text:'Stock will be returned.',input:'text',inputPlaceholder:'Reason (customer left, wrong order …)',showCancelButton:true,confirmButtonText:'Cancel order',confirmButtonColor:'#dc3545'}).then(r=>{ if(!r.isConfirmed) return;
      AK.post(B+'/api/order.php?action=status',{order_id:S.orderId,status:'cancelled',reason:r.value||''}).then(res=>{ if(done(res,'Order cancelled')){ reset(); load().then(renderBill); } }); });
  },
  // ---- payment ----
  payDlg(){
    if(!S.orderId){ AK.toast('info','Save the order first'); return; }
    if(S.lines.length){ AK.toast('warning','Save & KOT the new items first'); return; }
    const tot=POS.due();
    document.getElementById('payTotal').textContent=money(tot)+(tot<+S.order.total?' (gift card paid '+money(+S.order.total-tot)+')':'');
    const modes=[['cash','Cash'],['upi','UPI'],['card','Card']]; if(S.boot.features.khata) modes.push(['khata','Khata']);
    if(S.order.meta&&['zomato','swiggy'].includes(S.order.meta.source)) modes.unshift(['online',S.order.meta.source.charAt(0).toUpperCase()+S.order.meta.source.slice(1)]);
    document.getElementById('quickPay').innerHTML=modes.map(m=>`<button class="btn btn-sm btn-outline-success" onclick="POS.quick('${m[0]}')">${esc(m[1])} full</button>`).join('');
    document.getElementById('payRows').innerHTML=''; POS.addPayRow(modes[0][0],tot);
    { const tb=document.getElementById('tipBox'); if(tb){ tb.style.display=S.boot.features.tips?'':'none'; document.getElementById('tipAmt').value='';
        const ts=document.getElementById('tipStaff'); if(ts.options.length<2){ (S.boot.staff||[]).forEach(x=>{ const o=document.createElement('option'); o.value=x.id; o.textContent=x.name; ts.appendChild(o); }); } ts.value='0'; } }
    document.getElementById('kName').value=S.order.customer_name&&S.order.customer_name!=='Walk-in'?S.order.customer_name:''; document.getElementById('kMobile').value=S.order.customer_mobile||'';
    POS.payCalc(); bootstrap.Modal.getOrCreateInstance(document.getElementById('payModal')).show();
  },
  addPayRow(mode,amt){
    const modes=['cash','upi','card','bank','online'].concat(S.boot.features.khata?['khata']:[]).concat(S.boot.features.gift_cards?['giftcard']:[]);
    const rem=Math.max(0,POS.due()-POS.payRecv());
    const d=document.createElement('div'); d.className='pay-row';
    d.innerHTML=`<select class="form-select form-select-sm pm" style="width:120px">${modes.map(m=>`<option value="${m}" ${m===(mode||'upi')?'selected':''}>${m.toUpperCase()}</option>`).join('')}</select>
      <input type="number" step="0.01" min="0" class="form-control form-control-sm pa" value="${(amt!=null?amt:rem).toFixed?(amt!=null?amt:rem).toFixed(2):amt}">
      <input class="form-control form-control-sm pr" placeholder="Ref (optional)" style="width:120px"><button class="btn btn-sm btn-light" onclick="this.parentNode.remove();POS.payCalc()">×</button>`;
    d.querySelectorAll('select,input').forEach(x=>x.addEventListener('input',POS.payCalc));
    const pm=d.querySelector('.pm'), pr=d.querySelector('.pr'); const ph=()=>{ pr.placeholder=pm.value==='giftcard'?'Gift card code':'Ref (optional)'; }; pm.addEventListener('change',ph); ph();
    document.getElementById('payRows').appendChild(d); POS.payCalc();
  },
  quick(mode){ document.getElementById('payRows').innerHTML=''; POS.addPayRow(mode,POS.due()); },
  /** Bill amount still to collect (a gift card used on the menu already paid part). */
  due(){ const pre=(S.order.payments||[]).filter(p=>p.mode==='giftcard').reduce((a,p)=>a+(+p.amount||0),0); return Math.max(0,Math.round((+S.order.total-pre)*100)/100); },
  payRows(){ return [...document.querySelectorAll('#payRows .pay-row')].map(r=>({mode:r.querySelector('.pm').value,amount:+r.querySelector('.pa').value||0,ref:r.querySelector('.pr').value})); },
  payRecv(){ return POS.payRows().reduce((s,p)=>s+p.amount,0); },
  payCalc(){
    const tot=POS.due(), recv=POS.payRecv(), diff=recv-tot;
    document.getElementById('payRecv').textContent=money(recv);
    document.getElementById('payDiffLbl').textContent=diff>=0?'Change to return':'Still due';
    document.getElementById('payDiff').textContent=money(Math.abs(diff));
    document.getElementById('payDiff').className=diff>=-0.009?'text-success':'text-danger';
    document.getElementById('khataBox').style.display=POS.payRows().some(p=>p.mode==='khata')?'':'none';
  },
  settle(){
    const id=S.orderId;
    api('settle',{order_id:id,payments:POS.payRows(),khata_name:document.getElementById('kName').value,khata_mobile:document.getElementById('kMobile').value,
      tip:+(document.getElementById('tipAmt').value||0),tip_mode:document.getElementById('tipMode').value,tip_staff_id:+document.getElementById('tipStaff').value}).then(res=>{
      if(!done(res)) return;
      bootstrap.Modal.getOrCreateInstance(document.getElementById('payModal')).hide();
      if(res.data.change>0) Swal.fire({icon:'success',title:'Return change',text:money(res.data.change)});
      if(document.getElementById('printAfterPay').checked) AKBill.print(id);
      reset(); load().then(renderBill);
    });
  },
  // ---- settings ----
  openSettings(){
    const s=S.boot.settings;
    document.getElementById('sUpi').value=s.upi_id; document.getElementById('sFssai').value=s.fssai; document.getElementById('sFooter').value=s.bill_footer;
    document.getElementById('sWidth').value=s.width; document.getElementById('sRound').checked=s.round_off;
    document.getElementById('sZom').value=s.agg_zomato; document.getElementById('sSwg').value=s.agg_swiggy;
    document.getElementById('sPin').value=''; document.getElementById('sClearPin').checked=false;
    document.getElementById('pinState').textContent=s.has_pin?'(set)':'(not set — anyone can give discounts)';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('setModal')).show();
  },
  saveSettings(){
    api('settings_save',{upi_id:sUpi.value,fssai:sFssai.value,bill_footer:sFooter.value,width:sWidth.value,round_off:sRound.checked?1:0,agg_zomato:sZom.value,agg_swiggy:sSwg.value,new_pin:sPin.value,clear_pin:sClearPin.checked?1:0})
      .then(res=>{ if(done(res)){ bootstrap.Modal.getOrCreateInstance(document.getElementById('setModal')).hide(); load(); } });
  }
};
document.getElementById('btnSettings').addEventListener('click',POS.openSettings);
document.getElementById('itemSearch').addEventListener('input',e=>{ S.q=e.target.value; renderItems(); });
document.addEventListener('keydown',e=>{ if(e.key==='/'&&document.activeElement.tagName!=='INPUT'){ e.preventDefault(); document.getElementById('itemSearch').focus(); } });
document.getElementById('cMobile').addEventListener('input',guestBadge);
load().then(()=>{ renderBill(); offBadge(); if(offQueue().length&&!OFF.on) POS.syncOffline(false); });
setInterval(()=>{ if(!document.hidden&&!S.lines.length) AK.get(B+'/api/pos.php?action=boot').then(r=>{ if(r&&r.status==='success'){ if(OFF.on){ setOffline(false); POS.reload(); } S.boot.open=r.data.open; renderTables(); renderOpen(); if(offQueue().length) POS.syncOffline(false); } }).catch(()=>{ if(S.boot&&S.boot.features&&S.boot.features.offline) setOffline(true); }); },15000);
window.addEventListener('online',()=>{ setTimeout(()=>POS.syncOffline(false),1500); });
window.addEventListener('offline',()=>{ if(S.boot&&S.boot.features&&S.boot.features.offline){ setOffline(true); AK.toast('warning','Internet is down — you can keep billing offline'); } });
})();
</script>
JS;
require __DIR__ . '/_footer.php';
