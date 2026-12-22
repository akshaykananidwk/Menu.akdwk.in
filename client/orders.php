<?php
/**
 * Client — Live Orders board (Kanban) + history.
 * Polls api/order.php?action=list every 5s, plays a sound on new orders,
 * supports status advance, KOT/Bill printing, and a filterable history table.
 */
$pageTitle = 'Orders';
$activeNav = 'orders';
require __DIR__ . '/_header.php';

$canOrder = $tenant['ordering_mode'] !== 'view_only';
$currency = $tenant['currency'] ?: '₹';
?>

<?php if (!$canOrder): ?>
  <div class="alert alert-warning">
    <i class="bi bi-info-circle"></i> This account is in <strong>view-only</strong> mode. Online ordering is disabled, so there are no live orders to manage.
  </div>
<?php else: ?>

<!-- Toolbar -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div class="d-flex align-items-center gap-2">
    <span class="badge bg-success-subtle text-success"><i class="bi bi-broadcast"></i> Live</span>
    <span class="text-muted small">Auto-refreshing every 5s</span>
  </div>
  <div class="d-flex align-items-center gap-2">
    <div class="form-check form-switch mb-0" title="Print a KOT automatically for every new order">
      <input class="form-check-input" type="checkbox" id="autoPrint">
      <label class="form-check-label small" for="autoPrint"><i class="bi bi-printer"></i> Auto-print KOT</label>
    </div>
    <select id="kotWidth" class="form-select form-select-sm" style="width:auto" title="Printer paper width">
      <option value="80">80mm</option><option value="58">58mm</option>
    </select>
    <button class="btn btn-sm btn-outline-secondary" id="kotTest" type="button" title="Print a test KOT"><i class="bi bi-printer"></i> Test</button>
    <div class="form-check form-switch mb-0">
      <input class="form-check-input" type="checkbox" id="soundToggle" checked>
      <label class="form-check-label small" for="soundToggle"><i class="bi bi-volume-up"></i> Sound</label>
    </div>
    <button class="btn btn-sm btn-outline-secondary" id="notifyBtn"><i class="bi bi-bell"></i> Enable alerts</button>
  </div>
</div>

<div id="svcBar" class="d-flex flex-wrap gap-2 mb-2"></div>

<!-- Simplified POS board: Active + Completed, with a collapsible Cancelled column. -->
<div class="orders-board d-flex gap-3 pb-2" id="board" style="overflow-x:auto">
  <div class="kanban-col flex-shrink-0" style="width:340px" data-col="active">
    <div class="d-flex justify-content-between align-items-center mb-2">
      <h6 class="mb-0"><span class="badge bg-primary">New / Active</span></h6>
      <span class="badge bg-light text-dark" id="count-active">0</span>
    </div>
    <div class="kanban-cards d-flex flex-column gap-2" id="col-active"></div>
  </div>
  <div class="kanban-col flex-shrink-0" style="width:340px" data-col="completed">
    <div class="d-flex justify-content-between align-items-center mb-2">
      <h6 class="mb-0"><span class="badge bg-success">Completed today</span></h6>
      <span class="badge bg-light text-dark" id="count-completed">0</span>
    </div>
    <div class="kanban-cards d-flex flex-column gap-2" id="col-completed"></div>
  </div>
  <div class="kanban-col flex-shrink-0" style="width:300px" data-col="cancelled">
    <div class="d-flex justify-content-between align-items-center mb-2">
      <button class="btn btn-sm btn-link text-decoration-none p-0" type="button" data-bs-toggle="collapse" data-bs-target="#col-cancelled-wrap">
        <span class="badge bg-secondary">Cancelled today</span> <i class="bi bi-chevron-down small"></i>
      </button>
      <span class="badge bg-light text-dark" id="count-cancelled">0</span>
    </div>
    <div class="collapse" id="col-cancelled-wrap">
      <div class="kanban-cards d-flex flex-column gap-2" id="col-cancelled"></div>
    </div>
  </div>
</div>

<hr class="my-4">

<!-- History -->
<h5 class="mb-1"><i class="bi bi-clock-history"></i> Order History</h5>
<p class="text-muted small mb-3">Shows the last 30 days. Pick From / To dates and press Apply to see older orders.</p>
<div class="card mb-3"><div class="card-body">
  <div class="row g-2 align-items-end">
    <div class="col-6 col-md-2"><label class="form-label small">From</label><input type="date" id="hFrom" class="form-control form-control-sm"></div>
    <div class="col-6 col-md-2"><label class="form-label small">To</label><input type="date" id="hTo" class="form-control form-control-sm"></div>
    <div class="col-6 col-md-2"><label class="form-label small">Status</label>
      <select id="hStatus" class="form-select form-select-sm">
        <option value="">All</option>
        <?php foreach (['new','accepted','preparing','ready','served','completed','cancelled'] as $s): ?>
          <option value="<?= $s ?>"><?= ucfirst($s) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-2"><label class="form-label small">Table</label><input type="text" id="hTable" class="form-control form-control-sm" placeholder="Table no"></div>
    <div class="col-12 col-md-4 d-flex gap-2">
      <button class="btn btn-sm btn-primary" id="hApply"><i class="bi bi-funnel"></i> Apply</button>
      <button class="btn btn-sm btn-outline-secondary" id="hReset">Reset</button>
    </div>
  </div>
</div></div>
<div class="table-responsive">
  <table class="table table-sm table-hover align-middle" id="historyTable" style="width:100%">
    <thead><tr>
      <th>Order</th><th>Table/Type</th><th>Items</th><th>Total</th><th>Status</th><th>Time</th><th></th>
    </tr></thead>
    <tbody></tbody>
  </table>
</div>

<!-- Order detail modal -->
<div class="modal fade" id="orderModal" tabindex="-1"><div class="modal-dialog modal-dialog-scrollable">
  <div class="modal-content">
    <div class="modal-header py-2"><h6 class="modal-title" id="omTitle">Order</h6>
      <button class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body" id="omBody"></div>
    <div class="modal-footer py-2 flex-wrap gap-1" id="omFooter"></div>
  </div>
</div></div>

<!-- Payment collection modal -->
<div class="modal fade" id="payModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered">
  <div class="modal-content">
    <div class="modal-header py-2"><h6 class="modal-title" id="pmTitle">Collect Payment</h6>
      <button class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
      <input type="hidden" id="pmOrderId">
      <div class="text-center mb-3">
        <div class="text-muted small">Amount payable</div>
        <div class="display-6 fw-bold" id="pmTotal">—</div>
      </div>
      <label class="form-label small fw-bold">Payment mode</label>
      <div class="d-flex flex-wrap gap-2 mb-3" id="pmModes">
        <?php foreach (['cash'=>'Cash','upi'=>'UPI','card'=>'Card','bank'=>'Bank Transfer','online'=>'Online','due'=>'Due (unpaid)'] as $mv=>$ml): ?>
          <button type="button" class="btn btn-outline-primary pm-mode" data-mode="<?= e($mv) ?>"><?= e($ml) ?></button>
        <?php endforeach; ?>
      </div>
      <div id="pmCashBox" style="display:none">
        <label class="form-label small">Amount received (cash)</label>
        <input type="number" id="pmReceived" class="form-control" min="0" step="1" placeholder="0">
        <div class="mt-1 small">Change to return: <strong id="pmChange">—</strong></div>
      </div>
    </div>
    <div class="modal-footer py-2">
      <button class="btn btn-success" id="pmConfirm" disabled><i class="bi bi-check2-circle"></i> Confirm Payment</button>
    </div>
  </div>
</div></div>

<?php
$cfg = json_encode([
  'base'     => BASE_URL,
  'currency' => $currency,
  'gstNo'    => $tenant['gst_no'],
  'cgst'     => (float)$tenant['cgst'],
  'sgst'     => (float)$tenant['sgst'],
  'svc'      => (float)$tenant['service_charge'],
  'name'     => $tenant['restaurant_name'],
  'address'  => $tenant['address'],
  'mobile'   => $tenant['mobile'],
  'tid'      => (int)$tenant['id'],
  'autoPrint'=> planHasFeature((int)$tenant['id'], 'auto_print'),
  'posBill'  => planHasFeature((int)$tenant['id'], 'pos'),
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
$kotJs = e(assetUrl('assets/js/kot-print.js'));
$billJs = e(assetUrl('assets/js/bill-print.js'));
?>
<?php $pageScript = <<<HTML
<script src="{$kotJs}"></script>
<script src="{$billJs}"></script>
<script>
const CFG = {$cfg};
AKKot.init({tenant: CFG.tid, name: CFG.name, allowed: CFG.autoPrint, autoEl: document.getElementById('autoPrint'),
  widthEl: document.getElementById('kotWidth'), testEl: document.getElementById('kotTest')});
const money = n => CFG.currency + Number(n||0).toFixed(2);
const esc = s => (s==null?'':String(s)).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
let lastMaxId = 0, firstLoad = true, allOrders = [], histOrders = [], dt = null;
// An order can be on the live board or only in the history table.
function findOrder(id){ return allOrders.find(x=>+x.id===+id) || histOrders.find(x=>+x.id===+id); }

// Simplified POS columns: anything not completed/cancelled is "active".
function colOf(s){ if(s==='completed') return 'completed'; if(s==='cancelled') return 'cancelled'; return 'active'; }

// Payment mode display labels.
const PAYLABEL = {cash:'Cash', upi:'UPI', card:'Card', bank:'Bank Transfer', online:'Online', counter:'Counter'};
function payLabel(m){ return PAYLABEL[m] || (m?m.charAt(0).toUpperCase()+m.slice(1):'-'); }
function isPaid(o){ return o.payment_status==='paid'; }

const TYPELABEL = {dinein:'Dine-in', takeaway:'Takeaway', delivery:'Delivery'};
function typeLabel(t){ return TYPELABEL[t] || esc(t||''); }
function itemsSummary(o){ return (o.items||[]).map(i => i.qty+'× '+esc(i.item_name)).join(', '); }

function payBadge(o){
  return isPaid(o)
    ? `<span class="badge bg-success-subtle text-success">Paid · \${payLabel(o.payment_mode)}</span>`
    : `<span class="badge bg-danger-subtle text-danger">Unpaid</span>`;
}

function cardHtml(o){
  const active = o.status!=='completed' && o.status!=='cancelled';
  let actions = '';
  if(active){
    actions = `<div class="d-grid gap-1 mt-2" onclick="event.stopPropagation()">
      <button class="btn btn-sm btn-success fw-semibold" onclick="openPay(\${o.id})"><i class="bi bi-cash-coin"></i> Complete &amp; Collect Payment</button>
      <button class="btn btn-sm btn-outline-danger" onclick="advance(\${o.id},'cancelled')">Cancel</button>
    </div>`;
  } else if(o.status==='completed' && !isPaid(o)){
    actions = `<div class="d-grid mt-2" onclick="event.stopPropagation()">
      <button class="btn btn-sm btn-warning" onclick="openPay(\${o.id})"><i class="bi bi-cash"></i> Mark Paid</button>
    </div>`;
  }
  return `<div class="card order-card shadow-sm" style="cursor:pointer" onclick="openOrder(\${o.id})">
    <div class="card-body p-2">
      <div class="d-flex justify-content-between">
        <strong>#\${esc(o.order_no)}</strong>
        <small class="\${active && minsSince(o.created_at)>=30 ? 'text-danger fw-semibold' : 'text-muted'}">\${active ? timeAgo(o.created_at) : clockTime(o.updated_at||o.created_at)}</small>
      </div>
      <div class="small text-muted">\${o.table_no?('Table '+esc(o.table_no)):typeLabel(o.order_type)}</div>
      <div class="small text-truncate">\${itemsSummary(o)}</div>
      <div class="d-flex justify-content-between align-items-center mt-1">
        <span class="fw-semibold">\${money(o.total)}</span>\${payBadge(o)}
      </div>
      \${actions}
    </div></div>`;
}

function minsSince(ts){ const d = new Date((ts||'').replace(' ','T')); return Math.floor((Date.now()-d.getTime())/60000); }
// Waiting time of an OPEN order.
function timeAgo(ts){
  const m = minsSince(ts);
  if(isNaN(m)) return '';
  if(m<1) return 'just now'; if(m<60) return m+'m ago';
  if(m<1440) return Math.floor(m/60)+'h '+(m%60)+'m';
  return Math.floor(m/1440)+'d '+Math.floor((m%1440)/60)+'h';
}
// Clock time a FINISHED order was closed (a running timer makes no sense there).
function clockTime(ts){
  const d = new Date((ts||'').replace(' ','T'));
  return isNaN(d) ? '' : d.toLocaleTimeString('en-IN',{hour:'numeric',minute:'2-digit'});
}

function render(orders){
  allOrders = orders;
  const cols = {active:[], completed:[], cancelled:[]};
  orders.forEach(o => { const c = colOf(o.status); if(cols[c]) cols[c].push(o); });
  Object.keys(cols).forEach(k => {
    document.getElementById('col-'+k).innerHTML = cols[k].map(cardHtml).join('') || '<div class="text-muted small text-center py-3">—</div>';
    document.getElementById('count-'+k).textContent = cols[k].length;
  });
}

function poll(){
  // Live board only: open orders + orders finished today (history loads separately).
  AK.get(CFG.base+'/api/order.php?action=list&scope=board').then(res => {
    if(!res || res.status!=='success') return;
    const orders = res.data.orders||[];
    const maxId = orders.reduce((m,o)=>Math.max(m,+o.id),0);
    // New order arrived since last poll -> alert.
    if(!firstLoad && maxId>lastMaxId){ notifyNew(orders.find(o=>+o.id===maxId)); }
    AKKot.handle(orders, firstLoad);
    lastMaxId = Math.max(lastMaxId, maxId);
    firstLoad = false;
    render(orders);
  });
}

// ---- Sound + Hindi voice alert ----------------------------------------------
let audioCtx = null, voicesReady = false;
function unlockAudio(){
  try{
    if(!audioCtx){ audioCtx = new (window.AudioContext||window.webkitAudioContext)(); }
    if(audioCtx.state==='suspended') audioCtx.resume();
  }catch(e){}
  // Warm up the speech engine within a user gesture so later calls are allowed.
  if(window.speechSynthesis && !voicesReady){
    try{ speechSynthesis.getVoices(); const u=new SpeechSynthesisUtterance(''); u.volume=0; speechSynthesis.speak(u); voicesReady=true; }catch(e){}
  }
}
// Any interaction unlocks audio (browsers block autoplay until a gesture).
['click','keydown','touchstart'].forEach(ev=>document.addEventListener(ev, unlockAudio, {once:true}));

// Pleasant two-tone chime via Web Audio (no external file needed).
function playChime(){
  if(!audioCtx){ try{ audioCtx=new (window.AudioContext||window.webkitAudioContext)(); }catch(e){ return; } }
  try{
    if(audioCtx.state==='suspended') audioCtx.resume();
    const now=audioCtx.currentTime;
    [[880,0],[1320,.18]].forEach(([f,t])=>{
      const o=audioCtx.createOscillator(), g=audioCtx.createGain();
      o.type='sine'; o.frequency.value=f;
      g.gain.setValueAtTime(0, now+t);
      g.gain.linearRampToValueAtTime(.35, now+t+.02);
      g.gain.exponentialRampToValueAtTime(.001, now+t+.35);
      o.connect(g); g.connect(audioCtx.destination);
      o.start(now+t); o.stop(now+t+.36);
    });
  }catch(e){}
}
function pickHindiVoice(){
  if(!window.speechSynthesis) return null;
  const vs = speechSynthesis.getVoices()||[];
  return vs.find(v=>/hi[-_]?IN/i.test(v.lang)) || vs.find(v=>/^hi/i.test(v.lang)) || null;
}
function speakHindi(text){
  if(!window.speechSynthesis) return;
  try{
    const u=new SpeechSynthesisUtterance(text);
    const v=pickHindiVoice();
    if(v){ u.voice=v; u.lang=v.lang; } else { u.lang='hi-IN'; }
    u.rate=.95; u.pitch=1; u.volume=1;
    speechSynthesis.cancel(); speechSynthesis.speak(u);
  }catch(e){}
}

function notifyNew(o){
  if(document.getElementById('soundToggle').checked){
    playChime();
    // Speak a short Hindi announcement shortly after the chime.
    setTimeout(()=>speakHindi('आपके यहाँ एक नया ऑर्डर आया है, प्लीज़ देख लीजिए।'), 550);
  }
  AK.toast('info','New order #'+(o?o.order_no:''));
  if(window.Notification && Notification.permission==='granted' && o){
    new Notification('New order #'+o.order_no, {body:(o.table_no?'Table '+o.table_no+' · ':'')+money(o.total)});
  }
}
if(window.speechSynthesis){ speechSynthesis.onvoiceschanged = ()=>{}; }

// ---- Detail modal ----
let omModal;
function openOrder(id){
  const o = findOrder(id); if(!o) return;
  document.getElementById('omTitle').textContent = 'Order #'+o.order_no;
  let rows = (o.items||[]).map(i=>{
    let ad=''; try{ (JSON.parse(i.addons_json)||[]).forEach(a=>ad+=' + '+esc(a.name)); }catch(e){}
    return `<tr><td>\${esc(i.item_name)}\${i.variant_label?' ('+esc(i.variant_label)+')':''}\${ad}\${i.notes?'<br><small class="text-danger">'+esc(i.notes)+'</small>':''}</td>
      <td class="text-center">\${i.qty}</td><td class="text-end">\${money(i.total)}</td></tr>`;
  }).join('');
  document.getElementById('omBody').innerHTML = `
    <div class="small mb-2">
      <div><b>Customer:</b> \${esc(o.customer_name)||'-'} \${o.customer_mobile?('· '+esc(o.customer_mobile)):''}</div>
      <div><b>Type:</b> \${typeLabel(o.order_type)} \${o.table_no?('· Table '+esc(o.table_no)):''} \${o.staff_name?('· by '+esc(o.staff_name)):''}</div>
      <div><b>Status:</b> <span class="badge bg-secondary">\${esc(o.status)}</span></div>
      <div><b>Payment:</b> \${isPaid(o)?('<span class="text-success">Paid · '+payLabel(o.payment_mode)+'</span>'):'<span class="text-danger">Unpaid</span>'}</div>
    </div>
    <table class="table table-sm"><thead><tr><th>Item</th><th class="text-center">Qty</th><th class="text-end">Total</th></tr></thead>
    <tbody>\${rows}</tbody>
    <tfoot>
      <tr><td colspan="2" class="text-end">Subtotal</td><td class="text-end">\${money(o.subtotal)}</td></tr>
      <tr><td colspan="2" class="text-end">Tax</td><td class="text-end">\${money(o.tax)}</td></tr>
      <tr><td colspan="2" class="text-end">Service</td><td class="text-end">\${money(o.service_charge)}</td></tr>
      \${(+o.discount>0)?`<tr class="text-success"><td colspan="2" class="text-end">Discount\${o.coupon_code?(' ('+esc(o.coupon_code)+')'):''}</td><td class="text-end">−\${money(o.discount)}</td></tr>`:''}
      <tr class="fw-bold"><td colspan="2" class="text-end">Total</td><td class="text-end">\${money(o.total)}</td></tr>
    </tfoot></table>`;
  const foot = document.getElementById('omFooter');
  const active = o.status!=='completed' && o.status!=='cancelled';
  let btns = '';
  if(active){
    btns = `<button class="btn btn-sm btn-success" onclick="openPay(\${o.id})"><i class="bi bi-cash-coin"></i> Complete &amp; Collect Payment</button>
            <button class="btn btn-sm btn-outline-danger" onclick="advance(\${o.id},'cancelled')">Cancel Order</button>`;
  } else if(o.status==='completed' && !isPaid(o)){
    btns = `<button class="btn btn-sm btn-warning" onclick="openPay(\${o.id})"><i class="bi bi-cash"></i> Mark Paid</button>`;
  }
  foot.innerHTML = btns +
    `<button class="btn btn-sm btn-outline-secondary" onclick="printKOT(\${o.id})"><i class="bi bi-printer"></i> KOT</button>
     <button class="btn btn-sm btn-outline-dark" onclick="printBill(\${o.id})"><i class="bi bi-receipt"></i> Bill</button>`;
  omModal = omModal || new bootstrap.Modal(document.getElementById('orderModal'));
  omModal.show();
}

// Advance/cancel via the legacy status action (kept for KOT compatibility).
function advance(id,status){
  const go = (reason) => AK.post(CFG.base+'/api/order.php?action=status', {order_id:id, status:status, reason:reason||''}).then(res=>{
    AK.handle(res, ()=>{ if(omModal) omModal.hide(); poll(); loadHistory(); });
  });
  if(status==='cancelled'){ Swal.fire({title:'Cancel this order?',input:'text',inputPlaceholder:'Reason (optional) — shows in the Cancel / Void report',showCancelButton:true,confirmButtonText:'Yes, cancel',confirmButtonColor:'#dc3545'}).then(r=>{ if(r.isConfirmed) go(r.value); }); }
  else go();
}

// ---- Payment collection modal ----
let payModal, pmMode = null;
function openPay(id){
  const o = findOrder(id); if(!o) return;
  if(omModal) omModal.hide();
  pmMode = null;
  document.getElementById('pmOrderId').value = o.id;
  document.getElementById('pmTitle').textContent = 'Collect Payment · #'+o.order_no;
  document.getElementById('pmTotal').textContent = money(o.total);
  document.getElementById('pmTotal').dataset.total = o.total;
  document.getElementById('pmConfirm').disabled = true;
  document.getElementById('pmCashBox').style.display = 'none';
  document.getElementById('pmReceived').value = '';
  document.getElementById('pmChange').textContent = '—';
  document.querySelectorAll('#pmModes .pm-mode').forEach(b=>{ b.classList.remove('active','btn-primary'); b.classList.add('btn-outline-primary'); });
  payModal = payModal || new bootstrap.Modal(document.getElementById('payModal'));
  payModal.show();
}
document.querySelectorAll('#pmModes .pm-mode').forEach(b=>b.addEventListener('click', ()=>{
  pmMode = b.dataset.mode;
  document.querySelectorAll('#pmModes .pm-mode').forEach(x=>{ x.classList.remove('active','btn-primary'); x.classList.add('btn-outline-primary'); });
  b.classList.add('active','btn-primary'); b.classList.remove('btn-outline-primary');
  document.getElementById('pmCashBox').style.display = (pmMode==='cash') ? 'block' : 'none';
  document.getElementById('pmConfirm').disabled = false;
  document.getElementById('pmConfirm').innerHTML = (pmMode==='due')
    ? '<i class="bi bi-hourglass"></i> Complete (leave unpaid)'
    : '<i class="bi bi-check2-circle"></i> Confirm Payment';
}));
document.getElementById('pmReceived').addEventListener('input', function(){
  const total = parseFloat(document.getElementById('pmTotal').dataset.total)||0;
  const rec = parseFloat(this.value)||0;
  const change = rec - total;
  document.getElementById('pmChange').textContent = change>=0 ? money(change) : '—';
});
document.getElementById('pmConfirm').addEventListener('click', function(){
  if(!pmMode) return;
  const id = document.getElementById('pmOrderId').value;
  const data = {order_id:id, payment_mode:pmMode};
  if(pmMode==='cash'){ const r = document.getElementById('pmReceived').value; if(r!=='') data.amount_received = r; }
  this.disabled = true;
  AK.post(CFG.base+'/api/order.php?action=collect', data).then(res=>{
    this.disabled = false;
    AK.handle(res, ()=>{ payModal.hide(); poll(); loadHistory(); });
  });
});

// ---- Printing (thermal-friendly popups) ----
function printWindow(html){
  const w = window.open('', '_blank', 'width=380,height=600');
  w.document.write('<html><head><title>Print</title><style>'+
    'body{font-family:monospace;font-size:12px;width:76mm;margin:0 auto;padding:6px}'+
    'h3,h4{text-align:center;margin:2px 0}.line{border-top:1px dashed #000;margin:4px 0}'+
    'table{width:100%;border-collapse:collapse}td{vertical-align:top}.r{text-align:right}.c{text-align:center}'+
    '@media print{@page{margin:0}}</style></head><body>'+html+
    '<script>window.onload=function(){window.print();}<\\/script></body></html>');
  w.document.close();
}
function printKOT(id){
  const o = findOrder(id); if(!o) return;
  AKKot.print(o); // same thermal layout + silent print as the auto-print
}
// Thermal bill with GST split, FSSAI, round-off and UPI QR (POS plans); simple bill otherwise.
function printBill(id){
  if(CFG.posBill && window.AKBill){ AKBill.print(id, ()=>printBillSimple(id)); return; }
  printBillSimple(id);
}
function printBillSimple(id){
  const o = findOrder(id); if(!o) return;
  let rows = (o.items||[]).map(i=>`<tr><td>\${esc(i.item_name)}\${i.variant_label?' ('+esc(i.variant_label)+')':''}</td>`+
    `<td class="c">\${i.qty}</td><td class="r">\${money(i.total)}</td></tr>`).join('');
  printWindow(`<h3>\${esc(CFG.name)}</h3>\${CFG.address?('<div class="c">'+esc(CFG.address)+'</div>'):''}
    \${CFG.mobile?('<div class="c">Ph: '+esc(CFG.mobile)+'</div>'):''}
    \${CFG.gstNo?('<div class="c">GSTIN: '+esc(CFG.gstNo)+'</div>'):''}
    <div class="line"></div><div class="c">Bill · #\${esc(o.order_no)} · \${new Date().toLocaleString()}</div>
    <div>\${o.table_no?('Table '+esc(o.table_no)):typeLabel(o.order_type)} · \${esc(o.customer_name)||''}</div>
    <div class="line"></div>
    <table><tr><td><b>Item</b></td><td class="c"><b>Qty</b></td><td class="r"><b>Amt</b></td></tr>\${rows}</table>
    <div class="line"></div>
    <table>
      <tr><td>Subtotal</td><td class="r">\${money(o.subtotal)}</td></tr>
      <tr><td>CGST (\${CFG.cgst}%)</td><td class="r">\${money(o.tax/2)}</td></tr>
      <tr><td>SGST (\${CFG.sgst}%)</td><td class="r">\${money(o.tax/2)}</td></tr>
      <tr><td>Service (\${CFG.svc}%)</td><td class="r">\${money(o.service_charge)}</td></tr>
      \${(+o.discount>0)?`<tr><td>Discount\${o.coupon_code?(' ('+esc(o.coupon_code)+')'):''}</td><td class="r">−\${money(o.discount)}</td></tr>`:''}
      <tr><td><b>TOTAL</b></td><td class="r"><b>\${money(o.total)}</b></td></tr>
    </table><div class="line"></div>
    <div class="c">Payment: \${isPaid(o)?(payLabel(o.payment_mode)+' — PAID'):'UNPAID (DUE)'}</div>
    <div class="line"></div><div class="c">Thank you! Visit again.</div>`);
}

// ---- History DataTable ----
// Fetch the history for the chosen dates (default: last 30 days), then draw it.
function loadHistory(){
  const f = document.getElementById('hFrom').value, t = document.getElementById('hTo').value;
  AK.get(CFG.base+'/api/order.php?action=list&scope=history'+(f?('&from='+f):'')+(t?('&to='+t):'')).then(res=>{
    if(!res || res.status!=='success') return;
    histOrders = res.data.orders||[];
    renderHistory();
  });
}
function renderHistory(){
  const st = document.getElementById('hStatus').value, tbl = document.getElementById('hTable').value.trim().toLowerCase();
  const rows = histOrders.filter(o=>{
    if(st && o.status!==st) return false;
    if(tbl && !String(o.table_no||'').toLowerCase().includes(tbl)) return false;
    return true;
  });
  const data = rows.map(o=>[
    esc(o.order_no),
    o.table_no?('Table '+esc(o.table_no)):typeLabel(o.order_type),
    esc(itemsSummary(o)),
    money(o.total),
    '<span class="badge bg-secondary">'+esc(o.status)+'</span> '+payBadge(o),
    esc((o.created_at||'').replace('T',' ')),
    '<button class="btn btn-sm btn-outline-primary" onclick="openOrder('+o.id+')">View</button>'
  ]);
  if(dt){ dt.clear(); dt.rows.add(data); dt.draw(false); }
  else { dt = new DataTable('#historyTable', {data:data, order:[[5,'desc']], pageLength:10,
           columnDefs:[{targets:[6],orderable:false}]}); }
}

document.getElementById('hApply').addEventListener('click', loadHistory);
document.getElementById('hReset').addEventListener('click', ()=>{
  ['hFrom','hTo','hTable'].forEach(id=>document.getElementById(id).value='');
  document.getElementById('hStatus').value=''; loadHistory();
});
document.getElementById('notifyBtn').addEventListener('click', ()=>{
  unlockAudio();
  if(window.Notification) Notification.requestPermission().then(()=>AK.toast('success','Alerts enabled'));
});
// Toggling sound ON plays a quick test so the owner knows it works.
document.getElementById('soundToggle').addEventListener('change', function(){
  if(this.checked){ unlockAudio(); playChime(); setTimeout(()=>speakHindi('साउंड चालू है।'),500); }
  else if(window.speechSynthesis){ speechSynthesis.cancel(); }
});

// ---- Table service requests ----
const SVCLABEL={call:'🔔 Call Waiter',bill:'🧾 Bring Bill',water:'💧 Water',clean:'🧹 Clean Table'};
let lastSvcId=0, svcFirst=true;
function pollSvc(){
  AK.get(CFG.base+'/api/service.php?action=list').then(res=>{
    if(!res||res.status!=='success') return;
    const reqs=res.data.requests||[];
    const maxId=reqs.reduce((m,r)=>Math.max(m,+r.id),0);
    if(!svcFirst && maxId>lastSvcId && document.getElementById('soundToggle').checked){
      playChime(); setTimeout(()=>speakHindi('टेबल से सेवा के लिए बुलाया गया है, कृपया देख लीजिए।'),550);
    }
    lastSvcId=Math.max(lastSvcId,maxId); svcFirst=false;
    document.getElementById('svcBar').innerHTML=reqs.map(r=>
      `<div class="alert \${r.type==='bill'?'alert-danger':'alert-warning'} d-flex align-items-center gap-2 mb-0 py-2 px-3">`+
      `<span class="fw-semibold">\${r.table_no?('Table '+esc(r.table_no)+' · '):''}\${SVCLABEL[r.type]||esc(r.type)}</span>`+
      `<button class="btn btn-sm btn-dark py-0" onclick="svcDone(\${r.id})">Done</button></div>`).join('');
  });
}
window.svcDone=function(id){ AK.post(CFG.base+'/api/service.php?action=done',{id:id}).then(()=>pollSvc()); };

poll(); pollSvc(); loadHistory();
setInterval(poll, 5000);
setInterval(loadHistory, 120000);   // keep history fresh without loading it every 5 seconds
setInterval(pollSvc, 5000);
</script>
HTML;
endif;
require __DIR__ . '/_footer.php';
?>
