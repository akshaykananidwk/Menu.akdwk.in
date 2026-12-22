<?php
/**
 * Kitchen KOT display — full-screen dark board.
 * Polls api/order.php?action=list (new/accepted/preparing) every 5s, alerts on
 * new tickets, shows elapsed time (turns .late red after 15 min), advances status.
 */
require_once dirname(__DIR__) . '/config/config.php';
requireStaff('kitchen');
if (!planHasFeature((int)($_SESSION['staff_tenant_id'] ?? 0), 'kot_screen')) { staffFeatureLockedPage('kot_screen'); } // plan feature

$tid    = (int)($_SESSION['staff_tenant_id'] ?? 0);
$tenant = db_one('SELECT restaurant_name FROM ' . tbl('tenants') . ' WHERE id = :i', [':i' => $tid]);
// v1.21 kitchen voice alerts (late orders, table number).
$kdsVoice = planHasFeature($tid, 'kds_voice') && tset($tid, 'kds_voice_on', '1') === '1';
$kdsCfg = ['on' => $kdsVoice, 'late' => (int)tset($tid, 'kds_late_min', '20'), 'lang' => (string)tset($tid, 'kds_voice_lang', 'en-IN')];
?>
<!doctype html><html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow">
<meta name="csrf-token" content="<?= e(csrfToken()) ?>">
<meta name="base-url" content="<?= e(BASE_URL) ?>">
<title>Kitchen · <?= e($tenant['restaurant_name'] ?? '') ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="<?= e(assetUrl('assets/css/app.css')) ?>" rel="stylesheet">
<style>
body{margin:0}
.kot-top{background:#161b22;color:#fff;padding:12px 18px;display:flex;justify-content:space-between;align-items:center;position:sticky;top:0;z-index:20}
.kot-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:14px;padding:16px}
.kot-card{padding:12px}
.kot-card h5{margin:0}
.kot-item{font-size:1.05rem;padding:3px 0;border-bottom:1px solid rgba(255,255,255,.08)}
.kot-note{color:#f1a208;font-weight:600;font-size:.9rem}
.kot-time{font-variant-numeric:tabular-nums}
.kot-btn{min-height:46px;font-weight:600}
.svc-bar{display:flex;flex-wrap:wrap;gap:10px;padding:0 16px}
.svc-bar:not(:empty){padding:14px 16px}
.svc-pill{display:flex;align-items:center;gap:10px;background:#f1a208;color:#161b22;font-weight:700;border-radius:12px;padding:10px 14px;box-shadow:0 4px 14px rgba(241,162,8,.35)}
.svc-pill.bill{background:#e23744;color:#fff}
.svc-pill button{border:0;background:rgba(0,0,0,.18);color:inherit;border-radius:8px;padding:5px 10px;font-weight:700;cursor:pointer}
</style>
</head><body class="kot-screen">

<div class="kot-top">
  <div><i class="bi bi-fire text-danger"></i> <strong><?= e($tenant['restaurant_name'] ?? 'Kitchen') ?></strong> — KOT Display</div>
  <div class="d-flex align-items-center gap-3">
    <select id="stationSel" class="form-select form-select-sm bg-dark text-white border-secondary" style="width:auto;display:none" title="Show only this station's items">
      <option value="0">All stations</option>
    </select>
    <div class="form-check form-switch text-white mb-0" title="Print a KOT automatically for every new order">
      <input class="form-check-input" type="checkbox" id="autoPrint">
      <label class="form-check-label small" for="autoPrint"><i class="bi bi-printer"></i> Auto-print KOT</label>
    </div>
    <select id="kotWidth" class="form-select form-select-sm bg-dark text-white border-secondary" style="width:auto" title="Printer paper width">
      <option value="80">80mm</option><option value="58">58mm</option>
    </select>
    <button class="btn btn-sm btn-outline-light" id="kotTest" type="button" title="Print a test KOT"><i class="bi bi-printer"></i> Test</button>
    <div class="form-check form-switch text-white mb-0">
      <input class="form-check-input" type="checkbox" id="soundToggle" checked>
      <label class="form-check-label small" for="soundToggle">Sound</label>
    </div>
    <a href="<?= e(BASE_URL) ?>/staffhub/index.php" class="btn btn-sm btn-outline-light me-1" title="Attendance, checklist, shift"><i class="bi bi-fingerprint"></i></a> <a href="<?= e(BASE_URL) ?>/kitchen/logout.php" class="btn btn-sm btn-outline-light"><i class="bi bi-box-arrow-right"></i> Logout</a>
  </div>
</div>

<div id="svcBar" class="svc-bar"></div>
<div id="laterNote" class="alert alert-warning py-1 px-2 small mb-2" style="display:none"></div>
<div id="grid" class="kot-grid"></div>
<div id="empty" class="text-center text-secondary py-5" style="display:none"><i class="bi bi-check2-circle" style="font-size:3rem"></i><p>No active tickets. All caught up!</p></div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(assetUrl('assets/js/kot-print.js')) ?>"></script>
<?php $base = BASE_URL; $csrf = csrfToken(); ?>
<script>
const B='<?= e($base) ?>', CSRF='<?= e($csrf) ?>';
const esc=s=>(s==null?'':String(s)).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
let lastMaxId=0, firstLoad=true, kotOrders={};
AKKot.init({tenant: <?= (int)$tid ?>, allowed: <?= planHasFeature((int)$tid, 'auto_print') ? 'true' : 'false' ?>, name: <?= json_encode((string)($tenant['restaurant_name'] ?? ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
  autoEl: document.getElementById('autoPrint'), widthEl: document.getElementById('kotWidth'), testEl: document.getElementById('kotTest')});
window.reprint=function(id){ if(kotOrders[id]) AKKot.print(kotOrders[id]); };

// ---- Kitchen stations: each screen can show / print only its own items ----
let STATION=+(localStorage.getItem('akStation_<?= (int)$tid ?>')||0);
const stSel=document.getElementById('stationSel');
fetch(B+'/api/kitchen_tools.php?action=stations',{headers:{'X-Requested-With':'XMLHttpRequest'}}).then(r=>r.json()).then(res=>{
  const list=(res&&res.data&&res.data.stations)||[];
  if(!list.length){ STATION=0; return; }
  list.forEach(s=>{ const o=document.createElement('option'); o.value=s.id; o.textContent=s.name; stSel.appendChild(o); });
  if(!list.some(s=>+s.id===STATION)) STATION=0;
  stSel.value=String(STATION); stSel.style.display='';
}).catch(()=>{});
stSel.addEventListener('change',()=>{ STATION=+stSel.value; localStorage.setItem('akStation_<?= (int)$tid ?>',STATION); firstLoad=true; poll(); });
/** Keep only this station's lines (items with no station show everywhere). */
function forStation(orders){
  if(!STATION) return orders;
  return orders.map(o=>Object.assign({},o,{items:(o.items||[]).filter(i=>!+i.station_id||+i.station_id===STATION)})).filter(o=>o.items.length);
}

// ---- Sound + Hindi voice alert ----
let audioCtx=null;
function unlockAudio(){
  try{ if(!audioCtx){audioCtx=new (window.AudioContext||window.webkitAudioContext)();} if(audioCtx.state==='suspended')audioCtx.resume(); }catch(e){}
  if(window.speechSynthesis){ try{ speechSynthesis.getVoices(); const u=new SpeechSynthesisUtterance(''); u.volume=0; speechSynthesis.speak(u); }catch(e){} }
}
['click','keydown','touchstart'].forEach(ev=>document.addEventListener(ev, unlockAudio, {once:true}));
function playChime(){
  if(!audioCtx){ try{audioCtx=new (window.AudioContext||window.webkitAudioContext)();}catch(e){return;} }
  try{ if(audioCtx.state==='suspended')audioCtx.resume(); const now=audioCtx.currentTime;
    [[880,0],[1320,.18]].forEach(([f,t])=>{ const o=audioCtx.createOscillator(),g=audioCtx.createGain();
      o.type='sine';o.frequency.value=f;g.gain.setValueAtTime(0,now+t);g.gain.linearRampToValueAtTime(.35,now+t+.02);
      g.gain.exponentialRampToValueAtTime(.001,now+t+.35);o.connect(g);g.connect(audioCtx.destination);o.start(now+t);o.stop(now+t+.36); });
  }catch(e){}
}
function speakHindi(text){
  if(!window.speechSynthesis) return;
  try{ const u=new SpeechSynthesisUtterance(text); const vs=speechSynthesis.getVoices()||[];
    const v=vs.find(x=>/hi[-_]?IN/i.test(x.lang))||vs.find(x=>/^hi/i.test(x.lang));
    if(v){u.voice=v;u.lang=v.lang;}else{u.lang='hi-IN';} u.rate=.95;
    speechSynthesis.cancel(); speechSynthesis.speak(u);
  }catch(e){}
}
function orderAlert(){ playChime(); setTimeout(()=>speakHindi('रसोई में एक नया ऑर्डर आया है, कृपया देख लीजिए।'),550); }

// Next status per current status (kitchen flow).
const NEXT={new:'accepted', accepted:'preparing', preparing:'ready'};
const NEXTLABEL={new:'Accept', accepted:'Start Preparing', preparing:'Mark Ready'};

function mins(ts){ const d=new Date((ts||'').replace(' ','T')); const m=(Date.now()-d.getTime())/60000; return isNaN(m)?0:m; }
function fmt(ts){ const m=Math.floor(mins(ts)); return m<60?(m+'m'):(Math.floor(m/60)+'h '+(m%60)+'m'); }

function cardHtml(o){
  const late = mins(o.created_at) > 15;
  const items=(o.items||[]).map(i=>{
    let ad=''; try{(JSON.parse(i.addons_json)||[]).forEach(a=>ad+=' +'+esc(a.name));}catch(e){}
    return `<div class="kot-item">${i.qty}× ${esc(i.item_name)}${i.variant_label?' ('+esc(i.variant_label)+')':''}${ad}`+
      `${i.notes?'<div class="kot-note">↳ '+esc(i.notes)+'</div>':''}</div>`;
  }).join('');
  const nxt=NEXT[o.status];
  return `<div class="kot-card ${late?'late':''}">
    <div class="d-flex justify-content-between align-items-start mb-2">
      <div><h5>${o.table_no?('Table '+esc(o.table_no)):esc(o.order_type)}</h5>
        <small class="text-secondary">#${esc(o.order_no)} · ${esc(o.status)}</small>
        ${o.meta&&o.meta.scheduled_for?`<div><span class="badge bg-warning text-dark"><i class="bi bi-alarm"></i> For ${esc(o.meta.scheduled_for.slice(5,16))}</span></div>`:''}
        ${o.meta&&o.meta.source&&['zomato','swiggy'].includes(o.meta.source)?`<div><span class="badge bg-danger">${esc(o.meta.source.toUpperCase())}</span></div>`:''}
        ${o.brand?`<div><span class="badge bg-info text-dark">${esc(o.brand)}</span></div>`:''}${o.meta&&o.meta.source==='kiosk'?`<div><span class="badge bg-secondary">KIOSK</span></div>`:''}</div>
      <div class="kot-time ${late?'text-danger fw-bold':'text-secondary'}"><i class="bi bi-clock"></i> ${fmt(o.created_at)}</div>
    </div>
    ${items}
    <div class="mt-2 d-flex gap-2"><button class="btn btn-outline-light kot-btn" title="Print KOT" onclick="reprint(${o.id})"><i class="bi bi-printer"></i></button>
      <div class="d-grid flex-grow-1">${nxt?`<button class="btn btn-primary kot-btn" onclick="adv(${o.id},'${nxt}')">${NEXTLABEL[o.status]}</button>`:''}</div></div>
  </div>`;
}

function poll(){
  fetch(B+'/api/order.php?action=list&status=new,accepted,preparing',{headers:{'X-Requested-With':'XMLHttpRequest'}})
    .then(r=>r.json()).then(res=>{
      if(!res||res.status!=='success') return;
      // v1.19: advance / party orders stay hidden until 90 minutes before their time.
      let later=0;
      const orders=forStation(res.data.orders||[]).filter(o=>{ const s=o.meta&&o.meta.scheduled_for;
          if(s && new Date(s.replace(' ','T'))-Date.now()>90*60000){ later++; return false; } return true; })
        .sort((a,b)=>new Date(a.created_at)-new Date(b.created_at));
      const ln=document.getElementById('laterNote'); if(ln){ ln.style.display=later?'':'none'; ln.textContent='⏰ '+later+' advance order(s) will appear here 90 minutes before their time.'; }
      const maxId=orders.reduce((m,o)=>Math.max(m,+o.id),0);
      if(!firstLoad && maxId>lastMaxId && document.getElementById('soundToggle').checked){
        orderAlert();
      }
      kotOrders={}; orders.forEach(o=>kotOrders[o.id]=o);
      AKKot.handle(orders, firstLoad);
      lastMaxId=Math.max(lastMaxId,maxId); firstLoad=false;
      document.getElementById('grid').innerHTML=orders.map(cardHtml).join('');
      if(window.kdsVoice) kdsVoice(orders);
      document.getElementById('empty').style.display=orders.length?'none':'block';
    }).catch(()=>{});
}

window.adv=function(id,status){
  const body=new URLSearchParams({order_id:id,status:status,csrf_token:CSRF});
  fetch(B+'/api/order.php?action=status',{method:'POST',
    headers:{'Content-Type':'application/x-www-form-urlencoded','X-Requested-With':'XMLHttpRequest','X-CSRF-Token':CSRF},
    body:body.toString()}).then(r=>r.json()).then(()=>poll());
};

// ---- Table service requests ----
const SVCLABEL={call:'🔔 Call Waiter',bill:'🧾 Bring Bill',water:'💧 Water',clean:'🧹 Clean Table'};
let lastSvcId=0, svcFirst=true;
function pollSvc(){
  fetch(B+'/api/service.php?action=list',{headers:{'X-Requested-With':'XMLHttpRequest'}})
    .then(r=>r.json()).then(res=>{
      if(!res||res.status!=='success') return;
      const reqs=res.data.requests||[];
      const maxId=reqs.reduce((m,r)=>Math.max(m,+r.id),0);
      if(!svcFirst && maxId>lastSvcId && document.getElementById('soundToggle').checked){
        playChime(); setTimeout(()=>speakHindi('टेबल से सेवा के लिए बुलाया गया है, कृपया देख लीजिए।'),550);
      }
      lastSvcId=Math.max(lastSvcId,maxId); svcFirst=false;
      document.getElementById('svcBar').innerHTML=reqs.map(r=>
        `<div class="svc-pill ${r.type==='bill'?'bill':''}"><span>${r.table_no?('T'+esc(r.table_no)+' · '):''}${SVCLABEL[r.type]||esc(r.type)}</span>`+
        `<button onclick="svcDone(${r.id})">Done</button></div>`).join('');
    }).catch(()=>{});
}
window.svcDone=function(id){
  fetch(B+'/api/service.php?action=done',{method:'POST',
    headers:{'Content-Type':'application/x-www-form-urlencoded','X-Requested-With':'XMLHttpRequest','X-CSRF-Token':CSRF},
    body:new URLSearchParams({id:id,csrf_token:CSRF}).toString()}).then(r=>r.json()).then(()=>pollSvc());
};

// ---- v1.21 voice alerts: "Table 5 order is waiting for 20 minutes" ----
const KDS=<?= json_encode($kdsCfg) ?>;
const kdsSaid={};
function kdsSpeak(text){
  if(!window.speechSynthesis) return;
  try{ const u=new SpeechSynthesisUtterance(text); const vs=speechSynthesis.getVoices()||[];
    const v=vs.find(x=>x.lang&&x.lang.replace('_','-').toLowerCase()===KDS.lang.toLowerCase())||vs.find(x=>x.lang&&x.lang.slice(0,2)===KDS.lang.slice(0,2));
    if(v){u.voice=v;} u.lang=KDS.lang; u.rate=.95; speechSynthesis.speak(u); }catch(e){}
}
function kdsWho(o){ return o.table_no?({'hi-IN':'टेबल '+o.table_no,'gu-IN':'ટેબલ '+o.table_no}[KDS.lang]||'Table '+o.table_no):({'hi-IN':'ऑर्डर '+o.order_no,'gu-IN':'ઓર્ડર '+o.order_no}[KDS.lang]||'Order '+o.order_no); }
window.kdsVoice=function(orders){
  if(!KDS.on||!document.getElementById('soundToggle').checked) return;
  const late=Math.max(5,KDS.late||20);
  orders.forEach(o=>{
    const m=Math.floor(mins(o.created_at)); if(m<late||o.status==='ready') return;
    const step=Math.floor((m-late)/10);                 // remind again every 10 minutes
    if(kdsSaid[o.id]===step) return; kdsSaid[o.id]=step;
    const who=kdsWho(o);
    kdsSpeak({'hi-IN':who+' का ऑर्डर '+m+' मिनट से बाकी है।','gu-IN':who+' નો ઓર્ડર '+m+' મિનિટથી બાકી છે.'}[KDS.lang]||(who+' has been waiting for '+m+' minutes.'));
  });
};

poll(); pollSvc();
setInterval(poll,5000);
setInterval(pollSvc,5000);
</script>
</body></html>
