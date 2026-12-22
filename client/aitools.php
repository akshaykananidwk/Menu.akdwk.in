<?php
/**
 * Client — AI & Modern (v1.21): demand forecast, price tips, review replies,
 * food photo enhancer, one-click menu translator, kitchen voice alerts,
 * guest recognition, self-order kiosk, voice ordering, offline billing.
 */
$pageTitle = 'AI & Modern Tools';
$activeNav = 'aitools';
require __DIR__ . '/_header.php';
$tidp = (int)currentTenantId();
$tabs = ['fc' => ['ai_forecast', 'bi-graph-up-arrow', 'Demand Forecast'], 'price' => ['ai_pricing', 'bi-tags', 'Price Tips'], 'review' => ['ai_review_reply', 'bi-chat-heart', 'Review Replies'],
         'photo' => ['ai_photo_enhance', 'bi-magic', 'Photo Enhancer'], 'lang' => ['multi_language', 'bi-translate', 'Menu Translator'], 'guest' => ['guest_recognition', 'bi-person-badge', 'Guest Recognition'],
         'kds' => ['kds_voice', 'bi-megaphone', 'Kitchen Voice'], 'kiosk' => ['kiosk', 'bi-tablet', 'Self-Order Kiosk'], 'voice' => ['voice_order', 'bi-mic', 'Voice Ordering'], 'offline' => ['offline_pos', 'bi-wifi-off', 'Offline Billing']];
$on = array_filter($tabs, fn($t) => planHasFeature($tidp, $t[0]));
if (!$on) { echo clientUpgradeCard('ai_forecast'); require __DIR__ . '/_footer.php'; exit; }
$first = array_key_first($on);
$aiReady = trim((string)getSetting('gemini_api_key', '')) !== '';
?>
<style>.ai-pane .form-label{font-size:.82rem;margin-bottom:2px}.fc-day{min-width:150px}.ph-box img{width:100%;border-radius:10px;aspect-ratio:1/1;object-fit:cover;background:#f1f3f5}
.ph-thumb{width:64px;height:64px;object-fit:cover;border-radius:8px;cursor:pointer;border:3px solid transparent}.ph-thumb.on{border-color:var(--primary,#e63946)}.tip-raise{border-left:4px solid #16a34a}.tip-offer,.tip-happy_hour{border-left:4px solid #f59e0b}.tip-combo{border-left:4px solid #2563eb}.tip-remove{border-left:4px solid #dc2626}</style>
<?php if (!$aiReady): ?><div class="alert alert-warning small py-2"><i class="bi bi-info-circle"></i> AI writing is not switched on by the admin yet — these tools still work with ready-made text and calculations.</div><?php endif; ?>
<ul class="nav nav-pills flex-wrap gap-1 mb-3" id="aiTabs">
  <?php foreach ($on as $k => $t): ?><li class="nav-item"><a class="nav-link <?= $k === $first ? 'active' : '' ?>" href="#" data-tab="<?= $k ?>"><i class="bi <?= $t[1] ?>"></i> <?= e($t[2]) ?></a></li><?php endforeach; ?>
</ul>

<!-- FORECAST -->
<div class="ai-pane d-none" id="p-fc">
  <div class="d-flex flex-wrap gap-2 align-items-center mb-2"><select id="fcDays" class="form-select form-select-sm" style="max-width:140px"><option value="3">Next 3 days</option><option value="7" selected>Next 7 days</option><option value="14">Next 14 days</option></select>
    <button class="btn btn-sm btn-outline-primary" onclick="AI.fc(1)"><i class="bi bi-stars"></i> AI advice</button><span class="small text-muted ms-auto" id="fcInfo"></span></div>
  <div class="alert alert-info small d-none" id="fcAi" style="white-space:pre-line"></div>
  <div class="d-flex gap-2 overflow-auto pb-2" id="fcDaysBox"></div>
  <div class="card border-0 shadow-sm mt-3"><div class="card-body"><h6>Stock you need (from recipes)</h6>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead class="table-light"><tr><th>Material</th><th class="text-end">Needed</th><th class="text-end">In stock</th><th class="text-end">Buy</th></tr></thead><tbody id="fcMat"></tbody></table></div></div></div>
</div>

<!-- PRICE TIPS -->
<div class="ai-pane d-none" id="p-price">
  <div class="d-flex gap-2 align-items-center mb-2"><span class="small text-muted" id="prInfo"></span><button class="btn btn-sm btn-outline-primary ms-auto" onclick="AI.price(1)"><i class="bi bi-stars"></i> AI: top 3 actions</button></div>
  <div class="alert alert-info small d-none" id="prAi" style="white-space:pre-line"></div>
  <div id="prTips" class="row g-2"></div>
  <p class="small text-muted mt-2">Suggestions only — nothing changes until you edit the price in Menu. Happy-hour prices are set in <a href="<?= e(BASE_URL) ?>/client/marketing.php">Marketing</a>.</p>
</div>

<!-- REVIEWS -->
<div class="ai-pane d-none" id="p-review">
  <div class="row g-3">
    <div class="col-lg-6"><div class="card border-0 shadow-sm"><div class="card-body">
      <h6>Reply to a Google / Zomato review</h6>
      <label class="form-label">Paste the review</label><textarea id="rvText" class="form-control form-control-sm mb-2" rows="4"></textarea>
      <div class="row g-2"><div class="col-4"><label class="form-label">Stars</label><select id="rvStars" class="form-select form-select-sm"><option value="0">—</option><option>5</option><option>4</option><option>3</option><option>2</option><option>1</option></select></div>
        <div class="col-8"><label class="form-label">Customer name</label><input id="rvName" class="form-control form-control-sm"></div>
        <div class="col-6"><label class="form-label">Language</label><select id="rvLang" class="form-select form-select-sm"><option value="same">Same as review</option><option value="en">English</option><option value="gu">ગુજરાતી</option><option value="hi">हिन्दी</option></select></div>
        <div class="col-6"><label class="form-label">Tone</label><select id="rvTone" class="form-select form-select-sm"><option value="warm">Warm</option><option value="formal">Formal</option><option value="short">Short</option></select></div></div>
      <button class="btn btn-primary btn-sm mt-2" onclick="AI.reply()"><i class="bi bi-stars"></i> Write reply</button>
      <textarea id="rvOut" class="form-control form-control-sm mt-2" rows="5" placeholder="Reply appears here — edit it, copy it and post it on Google."></textarea>
      <div class="d-flex gap-2 mt-2"><button class="btn btn-sm btn-outline-secondary" onclick="navigator.clipboard.writeText(document.getElementById('rvOut').value);AK.toast('success','Copied')"><i class="bi bi-clipboard"></i> Copy</button>
        <a class="btn btn-sm btn-outline-secondary d-none" id="rvGoogle" target="_blank" rel="noopener"><i class="bi bi-google"></i> Open Google reviews</a>
        <button class="btn btn-sm btn-success d-none" id="rvSend" onclick="AI.sendReply()"><i class="bi bi-whatsapp"></i> Send to customer</button></div>
    </div></div></div>
    <div class="col-lg-6"><div class="card border-0 shadow-sm"><div class="card-body"><h6>Feedback from your guests</h6><div id="rvList" style="max-height:520px;overflow:auto"></div></div></div></div>
  </div>
</div>

<!-- PHOTO -->
<div class="ai-pane d-none" id="p-photo">
  <div class="card border-0 shadow-sm mb-3"><div class="card-body"><div class="small text-muted mb-2">Pick a dish photo. We brighten it, fix colours, add warmth and sharpness, and can crop it square. The original is kept — you can undo any time.</div><div id="phList" class="d-flex flex-wrap gap-2"></div></div></div>
  <div class="row g-3 d-none" id="phWork">
    <div class="col-md-4 ph-box"><div class="small fw-semibold mb-1">Before</div><img id="phBefore" alt=""></div>
    <div class="col-md-4 ph-box"><div class="small fw-semibold mb-1">After</div><img id="phAfter" alt=""></div>
    <div class="col-md-4"><h6 id="phName"></h6><label class="form-label">Strength</label><input type="range" id="phStr" min="0.3" max="1.5" step="0.1" value="0.8" class="form-range">
      <div class="form-check mb-3"><input class="form-check-input" type="checkbox" id="phSq" checked><label class="form-check-label" for="phSq">Crop square (best for menu)</label></div>
      <button class="btn btn-success btn-sm" onclick="AI.phApply()"><i class="bi bi-check2"></i> Use this photo</button> <button class="btn btn-outline-secondary btn-sm d-none" id="phUndo" onclick="AI.phUndo()"><i class="bi bi-arrow-counterclockwise"></i> Back to original</button></div>
  </div>
</div>

<!-- TRANSLATOR -->
<div class="ai-pane d-none" id="p-lang">
  <div class="card border-0 shadow-sm"><div class="card-body" style="max-width:760px">
    <p class="small text-muted">Tick languages and press <b>Translate all</b>. Guests get a language button on the menu. Dish names are written the way people say them (Paneer Tikka → पनीर टिक्का). You can correct any word later in Menu Plus → Languages.</p>
    <div id="lgList" class="mb-3"></div>
    <button class="btn btn-primary" id="lgGo" onclick="AI.translate()"><i class="bi bi-translate"></i> Save & translate all</button> <span class="small ms-2" id="lgMsg"></span>
  </div></div>
</div>

<!-- GUEST -->
<div class="ai-pane d-none" id="p-guest">
  <div class="row g-3">
    <div class="col-lg-5"><div class="card border-0 shadow-sm"><div class="card-body">
      <h6>Find a guest</h6><div class="input-group input-group-sm mb-3"><input id="gMob" class="form-control" placeholder="10-digit mobile" maxlength="10" inputmode="numeric"><button class="btn btn-primary" onclick="AI.guest()">Search</button></div>
      <div id="gOut"></div>
    </div></div></div>
    <div class="col-lg-7"><div class="card border-0 shadow-sm"><div class="card-body"><h6>Regulars & VIPs in today</h6><div id="gToday" class="small"></div>
      <div class="small text-muted mt-3">Staff see the same badge (visits, favourite dishes, birthday) when they type the guest's mobile in POS, reception or the waiter app. Based on the phone number — no face scanning.</div></div></div></div>
  </div>
</div>

<!-- KITCHEN VOICE -->
<div class="ai-pane d-none" id="p-kds">
  <div class="card border-0 shadow-sm"><div class="card-body" style="max-width:600px">
    <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" id="kOn"><label class="form-check-label" for="kOn">Kitchen screen speaks late orders aloud</label></div>
    <label class="form-label">Speak when an order waits more than (minutes)</label><input type="number" id="kLate" min="5" max="120" class="form-control form-control-sm mb-2" style="max-width:120px">
    <label class="form-label">Language</label><select id="kLang" class="form-select form-select-sm mb-3" style="max-width:220px"><option value="en-IN">English</option><option value="hi-IN">हिन्दी</option><option value="gu-IN">ગુજરાતી</option></select>
    <div class="small text-muted mb-3">Example: “Table 5 has been waiting for 20 minutes.” It repeats every 10 minutes until the order is marked ready. The kitchen screen's sound switch must be on.</div>
    <button class="btn btn-primary btn-sm" onclick="AI.saveModern()">Save</button> <button class="btn btn-outline-secondary btn-sm" onclick="AI.testVoice()"><i class="bi bi-volume-up"></i> Test voice</button>
  </div></div>
</div>

<!-- KIOSK -->
<div class="ai-pane d-none" id="p-kiosk">
  <div class="card border-0 shadow-sm"><div class="card-body" style="max-width:720px">
    <p class="small text-muted">Put a tablet at the counter: guests choose dishes, enter their name and get an order number. Orders go to the kitchen screen and POS like normal orders.</p>
    <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" id="kiOn"><label class="form-check-label" for="kiOn">Kiosk is ON</label></div>
    <label class="form-label">Welcome title (optional)</label><input id="kiTitle" class="form-control form-control-sm mb-2" maxlength="80">
    <label class="form-label">Payment</label><select id="kiPay" class="form-select form-select-sm mb-3" style="max-width:300px"><option value="counter">Pay at counter</option><option value="upi">Show UPI QR (uses the UPI ID from POS settings)</option></select>
    <button class="btn btn-primary btn-sm" onclick="AI.saveModern()">Save</button>
    <hr><label class="form-label">Kiosk link — open it on the tablet (full screen)</label>
    <div class="input-group input-group-sm"><input id="kiUrl" class="form-control" readonly><button class="btn btn-outline-secondary" onclick="navigator.clipboard.writeText(document.getElementById('kiUrl').value);AK.toast('success','Copied')"><i class="bi bi-clipboard"></i></button><a class="btn btn-outline-secondary" id="kiOpen" target="_blank"><i class="bi bi-box-arrow-up-right"></i></a></div>
    <button class="btn btn-link btn-sm text-danger px-0" onclick="AI.kioskReset()">Make a new link (old tablet stops working)</button>
  </div></div>
</div>

<!-- VOICE -->
<div class="ai-pane d-none" id="p-voice">
  <div class="card border-0 shadow-sm"><div class="card-body" style="max-width:640px">
    <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" id="vOn"><label class="form-check-label" for="vOn">🎤 Show the mic button on my menu</label></div>
    <p class="small text-muted">Guests tap the mic and say “two paneer pizza and one cold coffee” (English, Hindi or Gujarati). The dishes are added to their cart — they check and place the order. Works in Chrome / Android and Safari on iPhone. Needs QR ordering to be on.</p>
    <div class="small" id="vMode"></div>
    <button class="btn btn-primary btn-sm mt-2" onclick="AI.saveModern()">Save</button>
  </div></div>
</div>

<!-- OFFLINE -->
<div class="ai-pane d-none" id="p-offline">
  <div class="card border-0 shadow-sm"><div class="card-body" style="max-width:680px">
    <h6><i class="bi bi-wifi-off"></i> Billing without internet</h6>
    <ol class="small mb-2"><li>Open <a href="<?= e(BASE_URL) ?>/client/pos.php">POS</a> once while online (it is saved on the device).</li>
      <li>If the internet goes, POS shows <span class="badge bg-warning text-dark">OFFLINE</span> — keep billing; bills are saved on this device and a simple bill prints.</li>
      <li>When the internet is back, the bills upload by themselves (or press <b>Sync</b>). Each bill is uploaded once only.</li></ol>
    <div class="small text-muted">Offline bills are takeaway / dine-in cash or UPI bills. Coupons, loyalty points and online payment need internet.</div>
  </div></div>
</div>
<?php
$pageScript = <<<'JS'
<script>
(function(){
const B=AK.base, API=B+'/api/aitools.php?action=';
const esc=s=>(s==null?'':String(s)).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const money=n=>'₹'+Number(n||0).toLocaleString('en-IN',{maximumFractionDigits:2});
const $=id=>document.getElementById(id);
const ok=r=>{ if(r&&r.status==='success') return true; AK.toast('error',(r&&r.message)||'Error'); return false; };
const done=r=>{ if(ok(r)){ AK.toast('success',r.message||'Saved'); return true; } return false; };
let PH={rows:[],cur:null}, MOD=null, RV={cur:null};

const AI=window.AI={
  fc(ai){ if(ai) AK.toast('info','Thinking…'); AK.get(API+'forecast&days='+$('fcDays').value+(ai?'&ai=1':'')).then(r=>{ if(!ok(r)) return; const d=r.data;
    $('fcInfo').textContent='Based on '+d.history_days+' days of sales'+(d.trend_pct!=null?' · trend '+(d.trend_pct>0?'+':'')+d.trend_pct+'%':'');
    $('fcAi').classList.toggle('d-none',!d.ai_note); $('fcAi').textContent=d.ai_note||'';
    if(d.history_days<7){ $('fcDaysBox').innerHTML='<div class="alert alert-light border small w-100">Need at least a week of orders to forecast. Keep billing through POS / QR and come back soon.</div>'; $('fcMat').innerHTML=''; return; }
    $('fcDaysBox').innerHTML=d.days.map(x=>`<div class="card border-0 shadow-sm fc-day"><div class="card-body p-2"><div class="fw-bold">${esc(x.dow)} <span class="text-muted small">${esc(x.date.slice(5))}</span></div>${x.festival?'<span class="badge bg-warning text-dark">'+esc(x.festival)+'</span>':''}
      <div class="small">~${x.orders} orders · ${money(x.sales)}</div><hr class="my-1"><div class="small">${x.items.slice(0,8).map(i=>esc(i.name)+' <b>'+i.qty+'</b>').join('<br>')||'<span class="text-muted">—</span>'}</div></div></div>`).join('');
    $('fcMat').innerHTML=d.materials.map(m=>`<tr class="${m.short>0?'table-warning':''}"><td>${esc(m.name)}</td><td class="text-end">${m.need} ${esc(m.unit)}</td><td class="text-end">${m.stock} ${esc(m.unit)}</td><td class="text-end fw-bold">${m.short>0?m.short+' '+esc(m.unit):'✓'}</td></tr>`).join('')||'<tr><td colspan="4" class="small text-muted">Add recipes in Inventory to see the stock you need.</td></tr>'; }); },
  price(ai){ if(ai) AK.toast('info','Thinking…'); AK.get(API+'price_tips'+(ai?'&ai=1':'')).then(r=>{ if(!ok(r)) return; const d=r.data;
    $('prInfo').textContent='From sales '+d.from+' to '+d.to; $('prAi').classList.toggle('d-none',!d.ai_note); $('prAi').textContent=d.ai_note||'';
    $('prTips').innerHTML=d.tips.map(t=>`<div class="col-md-6"><div class="card border-0 shadow-sm tip-${t.type}"><div class="card-body py-2"><b>${esc(t.item)}</b> — ${esc(t.title)}<div class="small text-muted">${esc(t.detail)}</div></div></div></div>`).join('')||'<div class="col-12 small text-muted">Not enough sales yet (needs about 2 weeks of orders, and dish costs in Inventory for profit tips).</div>'; }); },
  reviews(){ AK.get(API+'reviews').then(r=>{ if(!ok(r)) return; if(r.data.review_url){ $('rvGoogle').href=r.data.review_url; $('rvGoogle').classList.remove('d-none'); } RV.rows=r.data.rows;
    $('rvList').innerHTML=r.data.rows.map((x,k)=>`<div class="border-bottom py-2" role="button" onclick="AI.pick(${k})"><span class="text-warning">${'★'.repeat(+x.rating||0)}</span> <b>${esc(x.name||'Guest')}</b> <span class="small text-muted">${esc((x.created_at||'').slice(0,10))}${x.dish?' · '+esc(x.dish):''}</span><div class="small">${esc(x.comment||'')}</div></div>`).join('')||'<span class="small text-muted">No feedback yet.</span>'; }); },
  pick(k){ const x=RV.rows[k]; RV.cur=x; $('rvText').value=x.comment||''; $('rvStars').value=x.rating||0; $('rvName').value=x.name||''; $('rvOut').value=''; $('rvSend').classList.toggle('d-none',!(x.src==='feedback'&&x.mobile)); window.scrollTo({top:0,behavior:'smooth'}); },
  reply(){ AK.toast('info','Writing…'); AK.post(API+'review_reply',{text:$('rvText').value,rating:$('rvStars').value,name:$('rvName').value,lang:$('rvLang').value,tone:$('rvTone').value}).then(r=>{ if(ok(r)) $('rvOut').value=r.data.reply; }); },
  sendReply(){ if(!RV.cur) return; AK.post(API+'review_send',{id:RV.cur.id,reply:$('rvOut').value}).then(done); },
  photos(){ AK.get(API+'photos').then(r=>{ if(!ok(r)) return; PH.rows=r.data.rows;
    $('phList').innerHTML=PH.rows.map(p=>`<img src="${esc(p.url)}" class="ph-thumb ${PH.cur&&+PH.cur.id===+p.id?'on':''}" title="${esc(p.name)}${p.has_backup?' (improved)':''}" onclick="AI.phPick(${p.id})">`).join('')||'<span class="small text-muted">No dish photos yet. Add photos in Menu first.</span>'; }); },
  phPick(id){ PH.cur=PH.rows.find(p=>+p.id===+id); $('phWork').classList.remove('d-none'); $('phName').textContent=PH.cur.name; $('phBefore').src=PH.cur.url; $('phUndo').classList.toggle('d-none',!PH.cur.has_backup);
    document.querySelectorAll('.ph-thumb').forEach(i=>i.classList.toggle('on',i.title.startsWith(PH.cur.name))); AI.phPrev(); },
  phPrev(){ if(!PH.cur) return; $('phAfter').src=API+'photo_preview&item_id='+PH.cur.id+'&strength='+$('phStr').value+'&square='+($('phSq').checked?1:0)+'&_='+Date.now(); },
  phApply(){ AK.post(API+'photo_apply',{item_id:PH.cur.id,strength:$('phStr').value,square:$('phSq').checked?1:0}).then(r=>{ if(!done(r)) return; PH.cur.url=r.data.url; PH.cur.has_backup=true; $('phBefore').src=r.data.url; $('phUndo').classList.remove('d-none'); AI.photos(); }); },
  phUndo(){ AK.post(API+'photo_undo',{item_id:PH.cur.id}).then(r=>{ if(!done(r)) return; PH.cur.url=r.data.url; PH.cur.has_backup=false; $('phBefore').src=r.data.url; $('phUndo').classList.add('d-none'); AI.phPrev(); AI.photos(); }); },
  langs(){ AK.get(API+'langs').then(r=>{ if(!ok(r)) return; AI._lg=r.data;
    $('lgList').innerHTML='<div class="row g-2">'+r.data.langs.map(l=>`<div class="col-md-4 col-6"><div class="border rounded p-2"><div class="form-check"><input class="form-check-input lg-cb" type="checkbox" id="lg_${l.code}" value="${l.code}" ${l.on?'checked':''}><label class="form-check-label fw-semibold" for="lg_${l.code}">${esc(l.label)}</label></div>
      <div class="progress mt-1" style="height:6px"><div class="progress-bar ${l.done>=l.total&&l.total?'bg-success':''}" id="lgp_${l.code}" style="width:${l.total?Math.round(l.done/l.total*100):0}%"></div></div><div class="small text-muted" id="lgt_${l.code}">${l.done}/${l.total}</div></div></div>`).join('')+'</div>';
    if(!r.data.ai){ $('lgMsg').textContent='AI is not set up — you can tick languages and type translations in Menu Plus.'; } }); },
  async translate(){ const sel=[...document.querySelectorAll('.lg-cb:checked')].map(c=>c.value); $('lgGo').disabled=true;
    const s=await AK.post(B+'/api/menuplus.php?action=langs_save',{json:JSON.stringify({langs:sel})}); if(!ok(s)){ $('lgGo').disabled=false; return; }
    if(!AI._lg.ai){ AK.toast('success','Languages saved'); $('lgGo').disabled=false; return; }
    for(const code of sel){ let left=1, guard=0; while(left>0&&guard<40){ guard++; $('lgMsg').textContent='Translating '+code+'…';
        const r=await AK.post(B+'/api/menuplus.php?action=tr_ai',{json:JSON.stringify({lang:code})}); if(!r||r.status!=='success'){ AK.toast('error',(r&&r.message)||'Error'); break; } left=r.data.left||0;
        const l=AI._lg.langs.find(x=>x.code===code); l.done=Math.min(l.total,l.total-left); $('lgp_'+code).style.width=(l.total?Math.round(l.done/l.total*100):100)+'%'; $('lgt_'+code).textContent=l.done+'/'+l.total; } }
    $('lgMsg').textContent='Done ✅'; $('lgGo').disabled=false; AI.langs(); },
  guest(){ const m=$('gMob').value.replace(/\D/g,''); AK.get(B+'/api/guest.php?action=lookup&mobile='+m).then(r=>{ if(!ok(r)) return; const g=r.data;
    $('gOut').innerHTML=`<div class="d-flex align-items-center gap-2 mb-2"><div class="rounded-circle bg-light d-grid" style="width:48px;height:48px;place-items:center;font-size:1.3rem">${g.vip?'⭐':'🙂'}</div><div><b>${esc(g.name||'Guest')}</b> <span class="badge bg-${g.vip?'warning text-dark':'secondary'}">${esc(g.level||'New')}</span><div class="small text-muted">${esc(g.mobile)}</div></div></div>
      ${g.occasion?'<div class="alert alert-warning py-1 small mb-2">'+esc(g.occasion)+'</div>':''}
      <div class="small mb-2">${g.visits} visits · spent ${money(g.spent)} · avg ${money(g.avg)}${g.points!=null?' · '+g.points+' points':''}${g.last_at?' · last '+esc(g.last_at.slice(0,10)):''}</div>
      ${g.favourites.length?'<div class="small mb-2"><b>Favourites:</b> '+g.favourites.map(esc).join(', ')+'</div>':''}
      <div class="form-check mb-1"><input class="form-check-input" type="checkbox" id="gVip" ${g.vip?'checked':''}><label class="form-check-label" for="gVip">VIP guest</label></div>
      <label class="form-label">Tags</label><input id="gTags" class="form-control form-control-sm mb-1" value="${esc(g.tags)}" placeholder="family, corporate, regular">
      <label class="form-label">Likes / allergies</label><input id="gPrefs" class="form-control form-control-sm mb-1" value="${esc(g.prefs)}" placeholder="less spicy, no onion, window table">
      <label class="form-label">Note</label><input id="gNote" class="form-control form-control-sm mb-2" value="${esc(g.note)}">
      <button class="btn btn-sm btn-primary" onclick="AI.guestSave('${esc(g.mobile)}')">Save</button>`; }); },
  guestSave(m){ AK.post(B+'/api/guest.php?action=save',{mobile:m,vip:$('gVip').checked?1:0,tags:$('gTags').value,prefs:$('gPrefs').value,note:$('gNote').value}).then(r=>{ if(done(r)) AI.today(); }); },
  today(){ AK.get(B+'/api/guest.php?action=today').then(r=>{ if(!ok(r)) return; $('gToday').innerHTML=r.data.rows.map(g=>`<div class="border-bottom py-1" role="button" onclick="document.getElementById('gMob').value='${esc(g.mobile)}';AI.guest()">${g.vip?'⭐ ':''}<b>${esc(g.name||g.mobile)}</b> · ${g.visits} visits${g.occasion?' · '+esc(g.occasion):''}<div class="text-muted">${esc(g.favourites.slice(0,3).join(', '))}</div></div>`).join('')||'<span class="text-muted">No regulars yet today.</span>'; }); },
  modern(){ return AK.get(API+'modern_get').then(r=>{ if(!ok(r)) return; MOD=r.data;
    $('kOn').checked=MOD.kds_on; $('kLate').value=MOD.kds_late; $('kLang').value=MOD.kds_lang; $('kiOn').checked=MOD.kiosk_on; $('kiTitle').value=MOD.kiosk_title; $('kiPay').value=MOD.kiosk_pay;
    $('kiUrl').value=MOD.kiosk_url; $('kiOpen').href=MOD.kiosk_url; $('vOn').checked=MOD.voice_on;
    $('vMode').innerHTML=MOD.ordering_mode==='direct'?'✅ QR ordering is on.':'⚠️ Your menu is in view-only mode, so the mic button stays hidden. Turn on ordering in Settings.'; }); },
  saveModern(){ AK.post(API+'modern_save',{kds_on:$('kOn').checked?1:0,kds_late:$('kLate').value,kds_lang:$('kLang').value,kiosk_on:$('kiOn').checked?1:0,kiosk_title:$('kiTitle').value,kiosk_pay:$('kiPay').value,voice_on:$('vOn').checked?1:0}).then(r=>{ done(r); AI.modern(); }); },
  testVoice(){ if(!window.speechSynthesis) return AK.toast('error','This browser cannot speak'); const L=$('kLang').value; const t={'hi-IN':'टेबल 5 का ऑर्डर 20 मिनट से बाकी है।','gu-IN':'ટેબલ 5 નો ઓર્ડર 20 મિનિટથી બાકી છે.'}[L]||'Table 5 has been waiting for 20 minutes.';
    const u=new SpeechSynthesisUtterance(t); u.lang=L; const v=(speechSynthesis.getVoices()||[]).find(x=>x.lang&&x.lang.replace('_','-')===L); if(v) u.voice=v; speechSynthesis.speak(u); },
  kioskReset(){ AK.confirm('Make a new kiosk link? The old link stops working.').then(y=>{ if(y) AK.post(API+'kiosk_reset',{}).then(r=>{ if(done(r)){ $('kiUrl').value=r.data.kiosk_url; $('kiOpen').href=r.data.kiosk_url; } }); }); },
};
const LOAD={fc:()=>AI.fc(0),price:()=>AI.price(0),review:AI.reviews,photo:AI.photos,lang:AI.langs,guest:AI.today,kds:AI.modern,kiosk:AI.modern,voice:AI.modern,offline:()=>{}};
$('fcDays').addEventListener('change',()=>AI.fc(0)); $('phStr').addEventListener('change',AI.phPrev); $('phSq').addEventListener('change',AI.phPrev);
$('gMob').addEventListener('keydown',e=>{ if(e.key==='Enter') AI.guest(); });
function show(k){ document.querySelectorAll('.ai-pane').forEach(p=>p.classList.add('d-none')); $('p-'+k).classList.remove('d-none');
  document.querySelectorAll('#aiTabs .nav-link').forEach(a=>a.classList.toggle('active',a.dataset.tab===k)); LOAD[k](); history.replaceState(null,'','#'+k); }
document.querySelectorAll('#aiTabs .nav-link').forEach(a=>a.addEventListener('click',e=>{ e.preventDefault(); show(a.dataset.tab); }));
const h=location.hash.slice(1), first=document.querySelector('#aiTabs .nav-link').dataset.tab;
show(LOAD[h]&&document.querySelector('[data-tab="'+h+'"]')?h:first);
})();
</script>
JS;
require __DIR__ . '/_footer.php';
