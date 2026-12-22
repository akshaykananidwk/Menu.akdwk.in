<?php
/**
 * Client — Business Insights (v1.20): menu engineering, table turnover,
 * year-on-year / festival compare, daily sales picture on WhatsApp, owner phone widget.
 */
$pageTitle = 'Business Insights';
$activeNav = 'bizinsights';
require __DIR__ . '/_header.php';
$tidp = (int)currentTenantId();
$tabs = ['me' => ['menu_engineering', 'bi-grid-3x3-gap', 'Menu Engineering'], 'tt' => ['table_turnover', 'bi-arrow-repeat', 'Table Turnover'],
         'cmp' => ['compare', 'bi-arrow-left-right', 'Compare (YoY / Festival)'], 'dr' => ['daily_chart', 'bi-whatsapp', 'Daily WhatsApp Report'], 'wd' => ['owner_widget', 'bi-phone', 'Owner Widget']];
$on = array_filter($tabs, fn($t) => planHasFeature($tidp, $t[0]));
if (!$on) { echo clientUpgradeCard('menu_engineering'); require __DIR__ . '/_footer.php'; exit; }
?>
<style>.me-q{border-radius:14px;padding:12px;min-height:150px}.me-q h6{margin-bottom:4px}.me-q .chip{display:inline-block;background:rgba(255,255,255,.7);border-radius:20px;padding:2px 9px;margin:2px;font-size:.8rem}
.q-star{background:#d1f2dc}.q-plowhorse{background:#fff3c4}.q-puzzle{background:#dbe7fb}.q-dog{background:#fadbd8}.hr-bar{display:flex;align-items:flex-end;gap:3px;height:120px}.hr-bar div{flex:1;background:#7aa2f7;border-radius:3px 3px 0 0;position:relative}.hr-bar span{position:absolute;bottom:-18px;left:0;right:0;font-size:.6rem;text-align:center;color:#888}</style>
<ul class="nav nav-pills flex-wrap gap-1 mb-3" id="inTabs">
  <?php foreach ($on as $k => $t): ?><li class="nav-item"><a class="nav-link" href="#" data-tab="<?= $k ?>"><i class="bi <?= $t[1] ?>"></i> <?= e($t[2]) ?></a></li><?php endforeach; ?>
</ul>

<div class="in-pane d-none" id="p-me">
  <div class="d-flex flex-wrap gap-2 mb-3 align-items-center"><input type="date" id="meFrom" class="form-control form-control-sm" style="max-width:160px"><input type="date" id="meTo" class="form-control form-control-sm" style="max-width:160px">
    <button class="btn btn-sm btn-outline-primary" onclick="IN.me()">Show</button><a class="btn btn-sm btn-light" id="meCsv" href="#"><i class="bi bi-download"></i> Excel</a>
    <span class="small ms-auto">Food cost when no recipe: <input type="number" id="mePct" class="form-control form-control-sm d-inline-block" style="width:70px">% <button class="btn btn-sm btn-light" onclick="IN.me(1)">Apply</button></span></div>
  <div class="row g-3 mb-3">
    <div class="col-md-6"><div class="me-q q-star"><h6>⭐ Stars <small class="text-muted">— popular &amp; profitable: keep, highlight</small></h6><div id="q-star"></div></div></div>
    <div class="col-md-6"><div class="me-q q-plowhorse"><h6>🐴 Plowhorses <small class="text-muted">— popular, low profit: raise price a little / cut cost</small></h6><div id="q-plowhorse"></div></div></div>
    <div class="col-md-6"><div class="me-q q-puzzle"><h6>🧩 Puzzles <small class="text-muted">— profitable, few sales: promote, better photo, upsell</small></h6><div id="q-puzzle"></div></div></div>
    <div class="col-md-6"><div class="me-q q-dog"><h6>🐶 Dogs <small class="text-muted">— low sales &amp; low profit: change or remove</small></h6><div id="q-dog"></div></div></div>
  </div>
  <div class="card border-0 shadow-sm"><div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead class="table-light"><tr><th>Dish</th><th>Class</th><th class="text-end">Sold</th><th class="text-end">Mix</th><th class="text-end">Avg price</th><th class="text-end">Cost</th><th class="text-end">Margin</th><th class="text-end">Profit</th></tr></thead><tbody id="meRows"></tbody></table></div></div>
</div>

<div class="in-pane d-none" id="p-tt">
  <div class="d-flex flex-wrap gap-2 mb-3"><input type="date" id="ttFrom" class="form-control form-control-sm" style="max-width:160px"><input type="date" id="ttTo" class="form-control form-control-sm" style="max-width:160px"><button class="btn btn-sm btn-outline-primary" onclick="IN.tt()">Show</button></div>
  <div class="row g-3 mb-3" id="ttCards"></div>
  <div class="row g-3"><div class="col-lg-7"><div class="card border-0 shadow-sm"><div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead class="table-light"><tr><th>Table</th><th>Section</th><th class="text-end">Orders</th><th class="text-end">Turns / day</th><th class="text-end">Avg sitting</th><th class="text-end">Sales</th><th class="text-end">Sales / day</th></tr></thead><tbody id="ttRows"></tbody></table></div></div></div>
    <div class="col-lg-5"><div class="card border-0 shadow-sm"><div class="card-body"><h6>Busy hours (table orders)</h6><div class="hr-bar mt-3 mb-4" id="ttHours"></div></div></div></div></div>
</div>

<div class="in-pane d-none" id="p-cmp">
  <div class="card border-0 shadow-sm mb-3"><div class="card-body">
    <div class="row g-2 align-items-end">
      <div class="col-md-3"><label class="small">Period A (now)</label><div class="d-flex gap-1"><input type="date" id="cAf" class="form-control form-control-sm"><input type="date" id="cAt" class="form-control form-control-sm"></div></div>
      <div class="col-md-3"><label class="small">Period B (compare with)</label><div class="d-flex gap-1"><input type="date" id="cBf" class="form-control form-control-sm"><input type="date" id="cBt" class="form-control form-control-sm"></div></div>
      <div class="col-md-4"><label class="small">Quick</label><div class="d-flex flex-wrap gap-1"><button class="btn btn-sm btn-light" onclick="IN.cq('yoy')">This month vs last year</button><button class="btn btn-sm btn-light" onclick="IN.cq('mom')">vs last month</button>
        <select id="cFest" class="form-select form-select-sm" style="width:auto"><option value="">Festival…</option></select></div></div>
      <div class="col-md-2"><button class="btn btn-primary w-100" onclick="IN.cmp()">Compare</button></div>
    </div>
  </div></div>
  <div class="row g-3" id="cmpOut"></div>
  <div class="card border-0 shadow-sm mt-3"><div class="card-body"><canvas id="cmpChart" height="110"></canvas></div></div>
</div>

<div class="in-pane d-none" id="p-dr">
  <div class="row g-3"><div class="col-lg-5"><div class="card border-0 shadow-sm"><div class="card-body">
    <h6>Daily sales picture on WhatsApp</h6>
    <p class="small text-muted">Every night you get a picture with today's sales, last 7 days bars and hourly sales — plus a short text.</p>
    <label class="form-check form-switch mb-2"><input type="checkbox" class="form-check-input" id="drOn"> Send every day</label>
    <label class="small">Time</label><select id="drHour" class="form-select mb-2"></select>
    <label class="small">WhatsApp number</label><input id="drMob" class="form-control mb-2" inputmode="numeric">
    <div class="d-flex gap-2"><button class="btn btn-primary" onclick="IN.drSave()">Save</button><button class="btn btn-outline-success" onclick="IN.drSave(1)"><i class="bi bi-send"></i> Save &amp; send test now</button></div>
    <div class="small text-muted mt-2" id="drLast"></div>
  </div></div></div>
  <div class="col-lg-7"><div class="card border-0 shadow-sm"><div class="card-body"><h6>Preview (today)</h6><img id="drImg" class="img-fluid border rounded" alt="Sales picture"></div></div></div></div>
</div>

<div class="in-pane d-none" id="p-wd">
  <div class="row g-3"><div class="col-lg-6"><div class="card border-0 shadow-sm"><div class="card-body">
    <h6>Owner widget — today's sales on your phone</h6>
    <div class="row g-2 text-center my-2" id="wdNow"></div>
    <p class="small">1. Open this link on your phone and choose <b>Add to Home screen</b> — it opens like an app and refreshes by itself:</p>
    <div class="input-group input-group-sm mb-2"><input id="wdPage" class="form-control" readonly><button class="btn btn-outline-secondary" onclick="IN.copy('wdPage')"><i class="bi bi-clipboard"></i></button><a class="btn btn-outline-primary" id="wdOpen" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right"></i></a></div>
    <p class="small">2. For a real home-screen widget: use the data link below in a widget app (Android: KWGT / "HTTP Request Widget"; iPhone: Shortcuts + Scriptable / Widgy).</p>
    <div class="input-group input-group-sm mb-2"><input id="wdJson" class="form-control" readonly><button class="btn btn-outline-secondary" onclick="IN.copy('wdJson')"><i class="bi bi-clipboard"></i></button></div>
    <p class="small text-muted">Anyone with these links can see today's sales numbers (nothing else). If a link is shared by mistake, make a new one.</p>
    <button class="btn btn-sm btn-outline-danger" onclick="IN.wdReset()"><i class="bi bi-arrow-repeat"></i> Make new link</button>
    <a class="btn btn-sm btn-primary ms-1" href="<?= e(BASE_URL) ?>/client/index.php"><i class="bi bi-speedometer2"></i> Full dashboard</a>
  </div></div></div></div>
</div>

<?php
$pageScript = <<<'JS'
<script>
(function(){
const B=AK.base, API=B+'/api/accounts.php?action=';
const esc=s=>(s==null?'':String(s)).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const money=n=>'₹'+Number(n||0).toLocaleString('en-IN',{maximumFractionDigits:0});
const $=id=>document.getElementById(id);
const ok=r=>{ if(r&&r.status==='success') return true; AK.toast('error',(r&&r.message)||'Error'); return false; };
const iso=d=>new Date(d.getTime()-d.getTimezoneOffset()*60000).toISOString().slice(0,10);
const now=new Date(), today=iso(now), m1=iso(new Date(now.getFullYear(),now.getMonth(),1));
const add=(s,n,unit)=>{ const d=new Date(s+'T00:00'); if(unit==='y') d.setFullYear(d.getFullYear()+n); else if(unit==='m') d.setMonth(d.getMonth()+n); else d.setDate(d.getDate()+n); return iso(d); };
let chart=null, fest={};
const IN=window.IN={
  me(save){ const q='&from='+$('meFrom').value+'&to='+$('meTo').value; $('meCsv').href=API+'menu_eng&format=csv'+q;
    const p=save?AK.post(API+'menu_eng'+q,{cost_pct:$('mePct').value}):AK.get(API+'menu_eng'+q);
    p.then(r=>{ if(!ok(r)) return; const d=r.data; $('mePct').value=d.cost_pct;
      ['star','plowhorse','puzzle','dog'].forEach(c=>{ const xs=d.rows.filter(x=>x.class===c); $('q-'+c).innerHTML=xs.map(x=>'<span class="chip">'+esc(x.name)+' <b>'+x.qty+'</b></span>').join('')||'<span class="small text-muted">—</span>'; });
      const L={star:'⭐ Star',plowhorse:'🐴 Plowhorse',puzzle:'🧩 Puzzle',dog:'🐶 Dog'};
      $('meRows').innerHTML=d.rows.map(x=>'<tr><td>'+esc(x.name)+'</td><td>'+L[x.class]+'</td><td class="text-end">'+x.qty+'</td><td class="text-end">'+x.mix_pct+'%</td><td class="text-end">'+money(x.avg_price)+'</td><td class="text-end">'+money(x.unit_cost)+' <span class="small text-muted">'+(x.cost_basis==='recipe'?'recipe':x.cost_basis==='estimate'?'est.':'')+'</span></td><td class="text-end">'+money(x.margin)+'</td><td class="text-end fw-semibold">'+money(x.profit)+'</td></tr>').join('')||'<tr><td colspan="8" class="text-muted">No sales.</td></tr>'; }); },
  tt(){ AK.get(API+'turnover&from='+$('ttFrom').value+'&to='+$('ttTo').value).then(r=>{ if(!ok(r)) return; const d=r.data, s=d.summary;
    const card=(l,v)=>'<div class="col-6 col-md-3"><div class="card border-0 shadow-sm"><div class="card-body"><div class="small text-muted">'+l+'</div><div class="fs-4 fw-bold">'+v+'</div></div></div></div>';
    $('ttCards').innerHTML=card('Tables',s.tables)+card('Table orders',s.orders)+card('Turns per table / day',s.turns_per_table_day)+card('Avg sitting time',s.avg_min!=null?s.avg_min+' min':'—');
    $('ttRows').innerHTML=d.rows.map(x=>'<tr><td><b>'+esc(x.table_no)+'</b></td><td class="small">'+esc(x.section||'')+'</td><td class="text-end">'+x.orders+'</td><td class="text-end">'+x.turns_per_day+'</td><td class="text-end">'+(x.avg_min!=null?x.avg_min+' min':'—')+'</td><td class="text-end">'+money(x.sales)+'</td><td class="text-end">'+money(x.per_day_sales)+'</td></tr>').join('')||'<tr><td colspan="7" class="text-muted">No tables.</td></tr>';
    const mx=Math.max(1,...d.hours); $('ttHours').innerHTML=d.hours.map((n,h)=>'<div style="height:'+Math.max(2,n/mx*100)+'%" title="'+h+':00 — '+n+' orders">'+(h%3===0?'<span>'+((h%12)||12)+(h<12?'a':'p')+'</span>':'')+'</div>').join(''); }); },
  cq(k){ if(k==='yoy'){ $('cAf').value=m1; $('cAt').value=today; $('cBf').value=add(m1,-1,'y'); $('cBt').value=add(today,-1,'y'); }
    else { $('cAf').value=m1; $('cAt').value=today; $('cBf').value=add(m1,-1,'m'); $('cBt').value=add(today,-1,'m'); } IN.cmp(); },
  festPick(){ const f=$('cFest').value; if(!f) return; const ys=Object.keys(fest[f]).sort(); const y=String(now.getFullYear()); let a=fest[f][y]&&fest[f][y]<=today?y:String(+y-1); const b=String(+a-1);
    if(!fest[f][a]||!fest[f][b]){ AK.toast('info','Dates not known for that year — set the dates yourself.'); return; }
    $('cAf').value=add(fest[f][a],-3); $('cAt').value=add(fest[f][a],3); $('cBf').value=add(fest[f][b],-3); $('cBt').value=add(fest[f][b],3); IN.cmp(); },
  cmp(){ const q='&a_from='+$('cAf').value+'&a_to='+$('cAt').value+'&b_from='+$('cBf').value+'&b_to='+$('cBt').value;
    AK.get(API+'compare'+q).then(r=>{ if(!ok(r)) return; const a=r.data.a, b=r.data.b; fest=r.data.festivals;
      if($('cFest').options.length<2) Object.keys(fest).forEach(k=>$('cFest').insertAdjacentHTML('beforeend','<option>'+esc(k)+'</option>'));
      const pc=(x,y)=>y?Math.round((x-y)/y*100):null; const c=(l,x,y,f)=>{ const p=pc(x,y); return '<div class="col-6 col-md-3"><div class="card border-0 shadow-sm"><div class="card-body"><div class="small text-muted">'+l+'</div><div class="fs-5 fw-bold">'+f(x)+'</div><div class="small text-muted">was '+f(y)+(p!==null?' <b class="'+(p>=0?'text-success':'text-danger')+'">'+(p>=0?'▲':'▼')+Math.abs(p)+'%</b>':'')+'</div></div></div></div>'; };
      $('cmpOut').innerHTML=c('Sales',a.sales,b.sales,money)+c('Orders',a.orders,b.orders,String)+c('Avg bill',a.avg_bill,b.avg_bill,money)+c('Customers',a.customers,b.customers,String)
        +'<div class="col-md-6"><div class="card border-0 shadow-sm"><div class="card-body small"><b>Top dishes A</b><br>'+a.top.map(t=>esc(t.item_name)+' ×'+t.q).join(', ')+'</div></div></div><div class="col-md-6"><div class="card border-0 shadow-sm"><div class="card-body small"><b>Top dishes B</b><br>'+(b.top.map(t=>esc(t.item_name)+' ×'+t.q).join(', ')||'—')+'</div></div></div>';
      const days=n=>Math.round((new Date(n.to)-new Date(n.from))/864e5)+1, len=Math.max(days(a),days(b));
      const ser=p=>{ const o=[]; for(let i=0;i<len;i++){ const d=add(p.from,i); o.push(p.daily[d]||0); } return o; };
      if(window.Chart){ if(chart) chart.destroy(); chart=new Chart($('cmpChart'),{type:'line',data:{labels:[...Array(len).keys()].map(i=>'Day '+(i+1)),datasets:[{label:'A '+a.from+' → '+a.to,data:ser(a),borderColor:'#2563eb',tension:.3},{label:'B '+b.from+' → '+b.to,data:ser(b),borderColor:'#aaa',borderDash:[5,4],tension:.3}]},options:{plugins:{legend:{position:'bottom'}}}}); } }); },
  dr(){ $('drHour').innerHTML=[...Array(24).keys()].map(h=>'<option value="'+h+'">'+((h%12)||12)+':00 '+(h<12?'AM':'PM')+(h<4?' (next day, for yesterday)':'')+'</option>').join('');
    AK.get(API+'daily_chart').then(r=>{ if(!ok(r)) return; $('drOn').checked=r.data.on; $('drHour').value=r.data.hour; $('drMob').value=r.data.mobile; $('drMob').placeholder=r.data.default_mobile||'Owner mobile'; $('drLast').textContent=r.data.last?'Last sent for '+r.data.last:''; });
    $('drImg').src=API+'daily_chart&format=png&t='+Date.now(); },
  drSave(test){ AK.post(API+'daily_chart',{on:$('drOn').checked?1:'',hour:$('drHour').value,mobile:$('drMob').value,test:test?1:''}).then(x=>{ if(ok(x)) AK.toast('success',x.message); }); },
  wd(){ AK.get(API+'widget').then(r=>{ if(!ok(r)) return; IN.wdShow(r.data); }); },
  wdShow(d){ $('wdPage').value=d.page_url; $('wdOpen').href=d.page_url; $('wdJson').value=d.json_url; const w=d.data;
    $('wdNow').innerHTML='<div class="col-4"><div class="border rounded p-2"><div class="fs-5 fw-bold">'+money(w.sales)+'</div><div class="small text-muted">sales today</div></div></div><div class="col-4"><div class="border rounded p-2"><div class="fs-5 fw-bold">'+w.orders+'</div><div class="small text-muted">orders</div></div></div><div class="col-4"><div class="border rounded p-2"><div class="fs-5 fw-bold">'+w.open+'</div><div class="small text-muted">running</div></div></div>'; },
  wdReset(){ AK.confirm('Make a new link? The old link and widget stop working.').then(y=>{ if(y) AK.post(API+'widget',{reset:1}).then(x=>{ if(ok(x)){ AK.toast('success',x.message); IN.wdShow(x.data); } }); }); },
  copy(id){ navigator.clipboard.writeText($(id).value); AK.toast('success','Copied'); }
};
['meFrom','ttFrom'].forEach(i=>$(i).value=m1); ['meTo','ttTo'].forEach(i=>$(i).value=today);
$('cFest').onchange=IN.festPick;
const LOAD={me:()=>IN.me(),tt:IN.tt,cmp:()=>IN.cq('yoy'),dr:IN.dr,wd:IN.wd};
function show(k){ document.querySelectorAll('.in-pane').forEach(p=>p.classList.add('d-none')); $('p-'+k).classList.remove('d-none');
  document.querySelectorAll('#inTabs .nav-link').forEach(a=>a.classList.toggle('active',a.dataset.tab===k)); LOAD[k](); history.replaceState(null,'','#'+k); }
document.querySelectorAll('#inTabs .nav-link').forEach(a=>a.addEventListener('click',e=>{ e.preventDefault(); show(a.dataset.tab); }));
const h=location.hash.slice(1); show(LOAD[h]&&document.querySelector('[data-tab="'+h+'"]')?h:document.querySelector('#inTabs .nav-link').dataset.tab);
})();
</script>
JS;
require __DIR__ . '/_footer.php';
