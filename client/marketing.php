<?php
/**
 * Client — Marketing (v1.19): customer groups, WhatsApp / SMS campaigns,
 * automatic messages (birthday, anniversary, win-back, review booster),
 * WhatsApp menu bot and Google "Order online" links.
 */
$pageTitle = 'Marketing';
$activeNav = 'marketing';
require __DIR__ . '/_header.php';
$tidM = (int)currentTenantId();
if (!planHasFeature($tidM, 'campaigns') && !planHasFeature($tidM, 'auto_messages') && !planHasFeature($tidM, 'review_booster')) {
    echo clientUpgradeCard('campaigns'); require __DIR__ . '/_footer.php'; exit;
}
?>
<ul class="nav nav-tabs mb-3" role="tablist">
  <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tCust" type="button"><i class="bi bi-people"></i> Customer groups</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tCamp" type="button"><i class="bi bi-megaphone"></i> Campaigns</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tAuto" type="button" onclick="MK.loadAuto()"><i class="bi bi-magic"></i> Automatic messages</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tLinks" type="button"><i class="bi bi-google"></i> WhatsApp bot &amp; Google</button></li>
</ul>
<div class="tab-content">
  <!-- ============ CUSTOMERS ============ -->
  <div class="tab-pane fade show active" id="tCust">
    <div class="row g-2 mb-3" id="segCards"></div>
    <div class="card border-0 shadow-sm"><div class="card-body">
      <div class="d-flex flex-wrap gap-2 mb-2 align-items-center">
        <select id="segSel" class="form-select form-select-sm" style="width:auto" onchange="MK.loadCust()"></select>
        <input id="custQ" class="form-control form-control-sm" style="max-width:220px" placeholder="Search name / mobile" oninput="clearTimeout(window._cq);window._cq=setTimeout(MK.loadCust,300)">
        <span class="small text-muted" id="custCount"></span>
        <button class="btn btn-sm btn-outline-secondary ms-auto" onclick="MK.rules()"><i class="bi bi-sliders"></i> Group rules</button>
        <button class="btn btn-sm btn-primary" onclick="MK.editCust()"><i class="bi bi-plus-lg"></i> Add / birthday</button>
      </div>
      <div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0">
        <thead class="table-light"><tr><th>Customer</th><th>Mobile</th><th class="text-end">Visits</th><th class="text-end">Spend</th><th>Last visit</th><th>Groups</th><th>Birthday</th><th></th></tr></thead>
        <tbody id="custRows"><tr><td colspan="8" class="text-center text-muted py-4">Loading…</td></tr></tbody>
      </table></div>
    </div></div>
    <p class="small text-muted mt-2"><i class="bi bi-info-circle"></i> Customers come from orders (mobile number). Birthdays come from the cart (optional field), the guest's "My orders" page, or you can add them here.</p>
  </div>

  <!-- ============ CAMPAIGNS ============ -->
  <div class="tab-pane fade" id="tCamp">
    <div class="row g-3">
      <div class="col-lg-6"><div class="card border-0 shadow-sm"><div class="card-body">
        <h6 class="mb-3"><i class="bi bi-send"></i> New campaign</h6>
        <div class="row g-2">
          <div class="col-8"><label class="form-label small mb-0">Name (for you)</label><input id="cName" class="form-control form-control-sm" placeholder="Sunday 20% off"></div>
          <div class="col-4"><label class="form-label small mb-0">Send by</label><select id="cChan" class="form-select form-select-sm"><option value="whatsapp">WhatsApp</option><option value="sms">SMS</option></select></div>
          <div class="col-12"><label class="form-label small mb-0">Send to</label><select id="cSeg" class="form-select form-select-sm" onchange="MK.preview()"></select></div>
          <div class="col-12" id="cNumsBox" style="display:none"><textarea id="cNums" class="form-control form-control-sm" rows="3" placeholder="Paste mobile numbers (one per line or comma separated)" oninput="clearTimeout(window._cp);window._cp=setTimeout(MK.preview,500)"></textarea></div>
          <div class="col-12"><label class="form-label small mb-0">Message</label>
            <textarea id="cMsg" class="form-control form-control-sm" rows="5">Hi {name}! 😊 This Sunday at {restaurant}: {offer} on your order with code *{coupon}*.
Order here 👉 {menu_link}</textarea>
            <div class="small text-muted">Words in {curly brackets} are filled in for each customer: <code>{name}</code> <code>{restaurant}</code> <code>{menu_link}</code> <code>{coupon}</code> <code>{offer}</code></div></div>
          <div class="col-12"><div class="border rounded p-2 bg-light">
            <div class="small fw-semibold mb-1">Offer coupon (optional — leave 0 for none)</div>
            <div class="row g-2">
              <div class="col-4"><select id="cCt" class="form-select form-select-sm"><option value="percent">% off</option><option value="flat">₹ off</option></select></div>
              <div class="col-3"><input id="cCv" type="number" min="0" class="form-control form-control-sm" value="0" placeholder="Value"></div>
              <div class="col-5"><div class="input-group input-group-sm"><input id="cCd" type="number" min="1" class="form-control" value="7"><span class="input-group-text">days</span></div></div>
              <div class="col-6"><div class="input-group input-group-sm"><span class="input-group-text">Min order ₹</span><input id="cCm" type="number" min="0" class="form-control" value="0"></div></div>
            </div></div></div>
        </div>
        <div class="d-flex align-items-center gap-2 mt-3">
          <span class="small" id="cPrev"></span>
          <button class="btn btn-success ms-auto" onclick="MK.send()"><i class="bi bi-send"></i> Send campaign</button>
        </div>
        <div class="small text-muted mt-2" id="cLimit"></div>
      </div></div></div>
      <div class="col-lg-6"><div class="card border-0 shadow-sm"><div class="card-body">
        <div class="d-flex"><h6 class="mb-3">Sent campaigns</h6><button class="btn btn-sm btn-light ms-auto" onclick="MK.loadCamps()"><i class="bi bi-arrow-clockwise"></i></button></div>
        <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Campaign</th><th>To</th><th>Progress</th><th></th></tr></thead><tbody id="campRows"></tbody></table></div>
      </div></div>
      <div class="alert alert-light border small mt-3 mb-0"><i class="bi bi-shield-check"></i> Customers can reply <b>STOP</b> to stop offers — they are skipped automatically. Send offers only to people who ordered from you, not to bought lists. SMS in India needs a DLT-registered template (ask your SMS provider).</div>
      </div>
    </div>
  </div>

  <!-- ============ AUTOMATIC ============ -->
  <div class="tab-pane fade" id="tAuto">
    <form id="autoForm" class="row g-3">
      <div class="col-lg-6">
        <div class="card border-0 shadow-sm mb-3"><div class="card-body">
          <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="am_bday_on" id="aB"><label class="form-check-label fw-semibold" for="aB">🎂 Birthday wish with a coupon</label></div>
          <textarea name="am_bday_msg" class="form-control form-control-sm mt-2" rows="4"></textarea>
          <div class="form-check form-switch mt-3"><input class="form-check-input" type="checkbox" name="am_anniv_on" id="aA"><label class="form-check-label fw-semibold" for="aA">💐 Anniversary wish with a coupon</label></div>
          <textarea name="am_anniv_msg" class="form-control form-control-sm mt-2" rows="3"></textarea>
          <div class="row g-2 mt-1">
            <div class="col-4"><label class="small">Gift</label><select name="am_gift_type" class="form-select form-select-sm"><option value="percent">% off</option><option value="flat">₹ off</option></select></div>
            <div class="col-4"><label class="small">Value</label><input name="am_gift_value" type="number" min="0" class="form-control form-control-sm"></div>
            <div class="col-4"><label class="small">Valid days</label><input name="am_gift_days" type="number" min="1" class="form-control form-control-sm"></div>
          </div>
          <div class="small text-muted mt-1">Sent once a year, on the day, after 10 AM. A personal one-time coupon is made for each guest.</div>
          <button type="button" class="btn btn-sm btn-outline-secondary mt-2" onclick="MK.test('bday')">Send me a test</button>
        </div></div>
        <div class="card border-0 shadow-sm"><div class="card-body">
          <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="am_wb_on" id="aW"><label class="form-check-label fw-semibold" for="aW">💌 "We miss you" (win-back)</label></div>
          <div class="row g-2 mt-1">
            <div class="col-4"><label class="small">After days away</label><input name="am_wb_days" type="number" min="7" class="form-control form-control-sm"></div>
            <div class="col-4"><label class="small">Offer</label><select name="am_wb_type" class="form-select form-select-sm"><option value="percent">% off</option><option value="flat">₹ off</option></select></div>
            <div class="col-4"><label class="small">Value</label><input name="am_wb_value" type="number" min="0" class="form-control form-control-sm"></div>
          </div>
          <textarea name="am_wb_msg" class="form-control form-control-sm mt-2" rows="4"></textarea>
          <div class="small text-muted mt-1">At most once in 60 days per customer.</div>
          <button type="button" class="btn btn-sm btn-outline-secondary mt-2" onclick="MK.test('winback')">Send me a test</button>
        </div></div>
      </div>
      <div class="col-lg-6">
        <div class="card border-0 shadow-sm mb-3"><div class="card-body">
          <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="am_rv_on" id="aR"><label class="form-check-label fw-semibold" for="aR">⭐ Google review booster</label></div>
          <div class="small text-muted">After an order is completed, the guest gets a WhatsApp link to rate it. Happy guests (stars below or more) are sent to your Google review page; unhappy ones write to you privately.</div>
          <div class="row g-2 mt-1">
            <div class="col-6"><label class="small">Send after (minutes)</label><input name="am_rv_delay" type="number" min="10" class="form-control form-control-sm"></div>
            <div class="col-6"><label class="small">Google review from (stars)</label><select name="rv_google_min" class="form-select form-select-sm"><option>4</option><option>5</option><option>3</option></select></div>
          </div>
          <textarea name="am_rv_msg" class="form-control form-control-sm mt-2" rows="3"></textarea>
          <div class="small mt-1" id="gReviewNote"></div>
          <div class="form-check form-switch mt-3"><input class="form-check-input" type="checkbox" name="am_low_alert" id="aL"><label class="form-check-label" for="aL">Alert me on WhatsApp for 1–2 star ratings</label></div>
          <button type="button" class="btn btn-sm btn-outline-secondary mt-2" onclick="MK.test('review')">Send me a test</button>
        </div></div>
        <div class="d-flex gap-2 mb-3">
          <button type="submit" class="btn btn-primary"><i class="bi bi-save"></i> Save</button>
          <button type="button" class="btn btn-outline-success" onclick="MK.runNow()"><i class="bi bi-play"></i> Run now</button>
        </div>
        <div class="card border-0 shadow-sm"><div class="card-body">
          <h6>Recently sent</h6>
          <div class="table-responsive" style="max-height:300px"><table class="table table-sm mb-0"><tbody id="autoLog"></tbody></table></div>
        </div></div>
      </div>
    </form>
  </div>

  <!-- ============ LINKS ============ -->
  <div class="tab-pane fade" id="tLinks">
    <div class="row g-3">
      <div class="col-lg-6"><div class="card border-0 shadow-sm"><div class="card-body">
        <h6><i class="bi bi-whatsapp text-success"></i> WhatsApp menu bot</h6>
        <div id="botBox" class="small"></div>
        <table class="table table-sm small mt-2 mb-0">
          <tr><td><code>MENU <span class="slug"></span></code></td><td>Menu + order link</td></tr>
          <tr><td><code>OFFERS <span class="slug"></span></code></td><td>Your running coupons</td></tr>
          <tr><td><code>TIMING</code> / <code>LOCATION</code></td><td>Opening hours / address &amp; map</td></tr>
          <tr><td><code>TRACK</code></td><td>Live status of their last order</td></tr>
          <tr><td><code>STOP</code> / <code>START</code></td><td>Stop / restart offer messages</td></tr>
        </table>
        <div class="small text-muted mt-2">Guests order through the menu link the bot sends (cart, payment and tracking work there). Your own WhatsApp number is not connected to the bot — messages to it come to your phone as usual.</div>
      </div></div></div>
      <div class="col-lg-6"><div class="card border-0 shadow-sm"><div class="card-body">
        <h6><i class="bi bi-google"></i> "Order online" on Google</h6>
        <div id="gLinks" class="small"></div>
        <ol class="small mt-2 mb-1">
          <li>Open <b>business.google.com</b> (or search your restaurant name on Google while logged in) → <b>Edit profile</b>.</li>
          <li>In <b>Food ordering / Order online</b> choose <b>Add link</b> (or "Online ordering" → Add) and paste the <b>Order link</b>.</li>
          <li>In <b>Menu link</b> paste the <b>Menu link</b>. Save. Google shows an "Order online" button after a short review.</li>
        </ol>
        <div class="small text-muted">Your menu page also tells Google that online ordering is available (OrderAction structured data). Google's own "Order with Google" checkout is only for approved ordering partners.</div>
      </div></div></div>
    </div>
  </div>
</div>
<?php
$pageScript = <<<'JS'
<script>
(function(){
const B=AK.base, esc=s=>(s==null?'':String(s)).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const money=n=>'₹'+Number(n||0).toLocaleString('en-IN',{maximumFractionDigits:0});
let OV=null, CUST=[];
const SEGC={vip:'warning',regular:'success',new:'info',lost:'danger',onetime:'secondary',birthday_month:'primary',anniv_month:'primary'};
function copyBtn(v){ return v?`<button type="button" class="btn btn-sm btn-outline-secondary py-0" onclick="navigator.clipboard.writeText('${esc(v)}');AK.toast('success','Copied')">Copy</button>`:''; }
function overview(){
  return AK.get(B+'/api/marketing.php?action=overview').then(r=>{
    if(!r||r.status!=='success'){ AK.toast('error',(r&&r.message)||'Could not load'); return; }
    OV=r.data;
    const keys=Object.keys(OV.labels);
    document.getElementById('segCards').innerHTML=keys.map(k=>`<div class="col-6 col-md-3 col-xl"><a href="#" class="card border-0 shadow-sm text-decoration-none" onclick="MK.seg('${k}');return false"><div class="card-body py-2"><div class="small text-muted">${esc(OV.labels[k])}</div><div class="fs-4 fw-bold text-dark">${OV.counts[k]||0}</div></div></a></div>`).join('');
    const opts=keys.map(k=>`<option value="${k}">${esc(OV.labels[k])} (${OV.counts[k]||0})</option>`).join('');
    document.getElementById('segSel').innerHTML=opts;
    document.getElementById('cSeg').innerHTML=opts+'<option value="custom">Paste numbers…</option>';
    document.getElementById('cLimit').innerHTML=`This month: <b>${OV.month_used}</b> of ${OV.month_limit} messages used.`+(OV.sms?'':' SMS is not set up on this server (WhatsApp only).');
    if(!OV.sms){ document.querySelector('#cChan option[value=sms]').disabled=true; }
    document.querySelectorAll('.slug').forEach(e=>e.textContent=OV.slug);
    const L=OV.links;
    document.getElementById('botBox').innerHTML=!OV.features.whatsapp_bot?'<div class="alert alert-warning py-1">Not in your plan.</div>':
      (L.bot?`Share this link (on your Instagram, Google profile, table cards). Guests tap it, send the message and get your menu instantly:<div class="input-group input-group-sm mt-1"><input class="form-control" readonly value="${esc(L.bot)}">${copyBtn(L.bot)}</div>`
        :'<div class="alert alert-light border py-1 mb-0">The WhatsApp bot number is not set by the admin yet. Guests can still send the words below to the platform WhatsApp number.</div>');
    const row=(t,v)=>`<div class="mb-2"><div class="fw-semibold">${t}</div><div class="input-group input-group-sm"><input class="form-control" readonly value="${esc(v)}">${copyBtn(v)}</div></div>`;
    document.getElementById('gLinks').innerHTML=(OV.ordering==='direct'?row('Order link',L.order):'<div class="alert alert-warning py-1">Turn on ordering (Settings → Ordering mode: Direct) to use an order link.</div>')+row('Menu link',L.menu)+(L.own_wa?row('WhatsApp chat link',L.own_wa):'');
    MK.preview();
  });
}
window.MK={
  seg(k){ document.getElementById('segSel').value=k; MK.loadCust(); },
  loadCust(){
    const seg=document.getElementById('segSel').value||'all', q=document.getElementById('custQ').value;
    AK.get(B+'/api/marketing.php?action=customers&segment='+encodeURIComponent(seg)+'&q='+encodeURIComponent(q)).then(r=>{
      if(!r||r.status!=='success') return;
      CUST=r.data.customers; document.getElementById('custCount').textContent=r.data.total+' customers';
      document.getElementById('custRows').innerHTML=CUST.length?CUST.map((c,i)=>`<tr class="${c.opt_out?'text-muted':''}"><td>${esc(c.name||'—')}${c.opt_out?' <span class="badge bg-light text-dark border">no offers</span>':''}</td><td>${esc(c.mobile)}</td>
        <td class="text-end">${c.visits}</td><td class="text-end">${money(c.spend)}</td><td class="small">${esc((c.last_at||'').slice(0,10))}${c.days_since!=null?' <span class="text-muted">('+c.days_since+'d)</span>':''}</td>
        <td>${(c.segments||[]).map(s=>`<span class="badge bg-${SEGC[s]||'secondary'} me-1">${esc(s.replace('_month',''))}</span>`).join('')}</td>
        <td class="small">${esc(c.birthday?c.birthday.slice(5):'')}</td>
        <td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-success" target="_blank" href="https://wa.me/91${esc(c.mobile)}"><i class="bi bi-whatsapp"></i></a> <button class="btn btn-sm btn-outline-secondary" onclick="MK.editCust(${i})"><i class="bi bi-pencil"></i></button></td></tr>`).join('')
        :'<tr><td colspan="8" class="text-center text-muted py-4">No customers in this group yet</td></tr>';
    });
  },
  editCust(i){
    const c=i!=null?CUST[i]:{};
    Swal.fire({title:i!=null?'Edit customer':'Add customer',html:`<input id="pM" class="form-control mb-2" placeholder="Mobile" value="${esc(c.mobile||'')}" ${i!=null?'readonly':''}>
      <input id="pN" class="form-control mb-2" placeholder="Name" value="${esc(c.name||'')}">
      <label class="small d-block text-start">Birthday</label><input id="pB" type="date" class="form-control mb-2" value="${esc(c.birthday||'')}">
      <label class="small d-block text-start">Anniversary</label><input id="pA" type="date" class="form-control mb-2" value="${esc(c.anniversary||'')}">
      <div class="form-check text-start"><input class="form-check-input" type="checkbox" id="pO" ${c.opt_out?'checked':''}><label class="form-check-label" for="pO">Do not send offers</label></div>`,
      showCancelButton:true,confirmButtonText:'Save',preConfirm:()=>({mobile:pM.value,name:pN.value,birthday:pB.value,anniversary:pA.value,opt_out:pO.checked?1:0})})
      .then(x=>{ if(x.isConfirmed) AK.post(B+'/api/marketing.php?action=profile_save',x.value).then(r=>AK.handle(r,()=>{ overview(); MK.loadCust(); })); });
  },
  rules(){
    const r=OV.rules;
    Swal.fire({title:'Group rules',html:`<label class="small d-block text-start">VIP: spent at least ₹</label><input id="rV" type="number" class="form-control mb-2" value="${r.vip_spend}">
      <label class="small d-block text-start">Regular: at least N visits</label><input id="rR" type="number" class="form-control mb-2" value="${r.regular_visits}">
      <label class="small d-block text-start">Lost: not seen for N days</label><input id="rL" type="number" class="form-control mb-2" value="${r.lost_days}">
      <label class="small d-block text-start">New: first visit within N days</label><input id="rN" type="number" class="form-control" value="${r.new_days}">`,
      showCancelButton:true,confirmButtonText:'Save',preConfirm:()=>({vip_spend:rV.value,regular_visits:rR.value,lost_days:rL.value,new_days:rN.value})})
      .then(x=>{ if(x.isConfirmed) AK.post(B+'/api/marketing.php?action=rules_save',x.value).then(r=>AK.handle(r,()=>{ overview(); MK.loadCust(); })); });
  },
  preview(){
    const seg=document.getElementById('cSeg').value;
    document.getElementById('cNumsBox').style.display=seg==='custom'?'':'none';
    if(!seg) return;
    AK.post(B+'/api/marketing.php?action=campaign_preview',{segment:seg,numbers:document.getElementById('cNums').value}).then(r=>{
      document.getElementById('cPrev').innerHTML=r&&r.status==='success'?`Will go to <b>${r.data.count}</b> customers (${r.data.left} left this month)`:'<span class="text-danger">'+esc((r&&r.message)||'')+'</span>';
    });
  },
  send(){
    const d={name:cName.value,channel:cChan.value,segment:cSeg.value,numbers:cNums.value,message:cMsg.value,coupon_type:cCt.value,coupon_value:cCv.value,coupon_days:cCd.value,coupon_min:cCm.value};
    AK.confirm('Send this message now? It cannot be taken back once sent.','Send campaign').then(ok=>{ if(!ok) return;
      AK.post(B+'/api/marketing.php?action=campaign_create',d).then(r=>AK.handle(r,data=>{ if(data.coupon) Swal.fire('Coupon created','Code: '+data.coupon,'success'); MK.loadCamps(); overview(); })); });
  },
  loadCamps(){
    AK.get(B+'/api/marketing.php?action=campaigns').then(r=>{
      if(!r||r.status!=='success') return;
      document.getElementById('campRows').innerHTML=r.data.campaigns.length?r.data.campaigns.map(c=>{ const p=c.total?Math.round((+c.sent+ +c.failed)/c.total*100):0;
        return `<tr><td><div class="fw-semibold">${esc(c.name)}</div><div class="small text-muted">${esc(c.created_at.slice(0,16))} · ${c.channel.toUpperCase()}${c.coupon_code?' · '+esc(c.coupon_code):''}</div></td>
        <td class="small">${esc((OV&&OV.labels[c.segment])||c.segment)}</td>
        <td style="min-width:120px"><div class="progress" style="height:6px"><div class="progress-bar bg-success" style="width:${p}%"></div></div><div class="small">${c.sent} sent${+c.failed?', '+c.failed+' failed':''} / ${c.total} · ${esc(c.status)}</div></td>
        <td>${['queued','sending'].includes(c.status)?`<button class="btn btn-sm btn-outline-danger" onclick="MK.stop(${c.id})">Stop</button>`:''}</td></tr>`; }).join('')
        :'<tr><td colspan="4" class="text-muted text-center py-3">No campaigns yet</td></tr>';
    });
  },
  stop(id){ AK.confirm('Stop this campaign?').then(ok=>{ if(ok) AK.post(B+'/api/marketing.php?action=campaign_cancel',{id}).then(r=>AK.handle(r,MK.loadCamps)); }); },
  loadAuto(){
    AK.get(B+'/api/marketing.php?action=auto_get').then(r=>{
      if(!r||r.status!=='success') return;
      const c=r.data.config, f=document.getElementById('autoForm');
      const set=(n,v)=>{ const el=f.elements[n]; if(!el) return; if(el.type==='checkbox') el.checked=!!v; else el.value=v; };
      set('am_bday_on',c.bday_on); set('am_bday_msg',c.bday_msg); set('am_anniv_on',c.anniv_on); set('am_anniv_msg',c.anniv_msg);
      set('am_gift_type',c.gift_type); set('am_gift_value',c.gift_value); set('am_gift_days',c.gift_days);
      set('am_wb_on',c.wb_on); set('am_wb_days',c.wb_days); set('am_wb_msg',c.wb_msg); set('am_wb_type',c.wb_type); set('am_wb_value',c.wb_value);
      set('am_rv_on',c.rv_on); set('am_rv_delay',c.rv_delay); set('am_rv_msg',c.rv_msg); set('am_low_alert',c.low_alert); set('rv_google_min',r.data.google_min);
      document.getElementById('gReviewNote').innerHTML=r.data.google_review_url?'<span class="text-success"><i class="bi bi-check-circle"></i> Google review link is set.</span>':'<span class="text-danger"><i class="bi bi-exclamation-triangle"></i> Add your Google review link in Settings first.</span>';
      const K={bday:'🎂 Birthday',anniv:'💐 Anniversary',winback:'💌 Win-back',review:'⭐ Review request'};
      document.getElementById('autoLog').innerHTML=r.data.log.length?r.data.log.map(l=>`<tr><td>${K[l.kind]||esc(l.kind)}</td><td>${esc(l.mobile)}</td><td>${esc(l.coupon_code||'')}</td><td class="small text-muted">${esc(l.created_at.slice(0,16))}</td></tr>`).join(''):'<tr><td class="text-muted">Nothing sent yet</td></tr>';
    });
  },
  test(kind){ AK.post(B+'/api/marketing.php?action=auto_test',{kind}).then(r=>AK.handle(r)); },
  runNow(){ AK.post(B+'/api/marketing.php?action=auto_run',{}).then(r=>AK.handle(r,MK.loadAuto)); },
};
document.getElementById('autoForm').addEventListener('submit',e=>{
  e.preventDefault(); const f=e.target, d={};
  [...f.elements].forEach(el=>{ if(!el.name) return; d[el.name]=el.type==='checkbox'?(el.checked?1:''):el.value; });
  AK.post(B+'/api/marketing.php?action=auto_save',d).then(r=>AK.handle(r,MK.loadAuto));
});
overview().then(()=>{ MK.loadCust(); MK.loadCamps(); });
})();
</script>
JS;
require __DIR__ . '/_footer.php';
