<?php
/**
 * Client — Menu Boost (v1.19): combos / meal builder, upsell suggestions,
 * happy hours, dish info (calories, allergens, spice choice, video),
 * dish ratings and extra menu languages (Hindi, Marathi, Tamil).
 * These show on the "Modern" menu design (the one that takes orders).
 */
$pageTitle = 'Menu Boost';
$activeNav = 'menuplus';
require __DIR__ . '/_header.php';
$tidP = (int)currentTenantId();
if (!array_filter(array_map(fn($f) => planHasFeature($tidP, $f), ['combos', 'upsell', 'happy_hours', 'dish_info', 'item_reviews', 'multi_language']))) {
    echo clientUpgradeCard('combos'); require __DIR__ . '/_footer.php'; exit;
}
?>
<div class="alert alert-light border small py-2"><i class="bi bi-info-circle"></i> Combos, suggestions, dish info, ratings and voice search appear on the <b>Modern</b> menu design (Design → Modern). Happy-hour prices and languages work on every design.</div>
<ul class="nav nav-tabs mb-3">
  <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#mCombo" type="button"><i class="bi bi-box2-heart"></i> Combos</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#mUp" type="button"><i class="bi bi-plus-circle-dotted"></i> Upsell</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#mHH" type="button"><i class="bi bi-clock-history"></i> Happy hours</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#mInfo" type="button"><i class="bi bi-info-square"></i> Dish info &amp; video</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#mRev" type="button"><i class="bi bi-star-half"></i> Dish ratings</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#mLang" type="button"><i class="bi bi-translate"></i> Languages</button></li>
</ul>
<div class="tab-content">
  <div class="tab-pane fade show active" id="mCombo">
    <div class="d-flex mb-2"><div class="small text-muted">"Burger + Fries + Coke = ₹199" — guests pick one dish from each choice.</div><button class="btn btn-primary btn-sm ms-auto" onclick="MP.editCombo()"><i class="bi bi-plus-lg"></i> New combo</button></div>
    <div class="row g-3" id="comboRows"></div>
  </div>
  <div class="tab-pane fade" id="mUp">
    <div class="card border-0 shadow-sm"><div class="card-body">
      <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" id="upAuto" onchange="MP.upAuto()"><label class="form-check-label" for="upAuto">Also suggest automatically from what guests usually order together (last 90 days)</label></div>
      <div class="small text-muted mb-2">When a guest adds a dish, they see "Add these too?" with up to 4 dishes. Set your own picks below (they win over automatic ones).</div>
      <input id="upQ" class="form-control form-control-sm mb-2" style="max-width:260px" placeholder="Search dish" oninput="MP.renderUp()">
      <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>When guest adds</th><th>Suggest</th><th></th></tr></thead><tbody id="upRows"></tbody></table></div>
    </div></div>
  </div>
  <div class="tab-pane fade" id="mHH">
    <div class="d-flex mb-2 align-items-center"><div class="small" id="hhNow"></div><button class="btn btn-primary btn-sm ms-auto" onclick="MP.editHH()"><i class="bi bi-plus-lg"></i> New happy hour</button></div>
    <div class="card border-0 shadow-sm"><div class="card-body p-0"><div class="table-responsive"><table class="table align-middle mb-0"><thead class="table-light"><tr><th>Name</th><th>When</th><th>Offer</th><th>On</th><th></th></tr></thead><tbody id="hhRows"></tbody></table></div></div></div>
    <p class="small text-muted mt-2">During happy hours the menu shows the lower price with a "Happy hour" tag, and orders (menu, waiter app and POS) are charged that price.</p>
  </div>
  <div class="tab-pane fade" id="mInfo">
    <div class="card border-0 shadow-sm"><div class="card-body">
      <div class="d-flex gap-2 mb-2 align-items-center"><input id="infoQ" class="form-control form-control-sm" style="max-width:240px" placeholder="Search dish" oninput="MP.renderInfo()"><button class="btn btn-success btn-sm ms-auto" onclick="MP.saveInfo()"><i class="bi bi-save"></i> Save all</button></div>
      <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead class="table-light"><tr><th>Dish</th><th style="width:90px">Calories</th><th>Allergens (comma)</th><th style="width:110px">Serves</th><th>Spice choice</th><th>Video (YouTube / link / upload)</th></tr></thead><tbody id="infoRows"></tbody></table></div>
      <div class="small text-muted mt-2">Allergen examples: Milk, Nuts, Gluten, Soy, Egg, Sesame. "Spice choice" lets guests pick Mild / Medium / Spicy — it prints on the KOT.</div>
    </div></div>
  </div>
  <div class="tab-pane fade" id="mRev">
    <div class="row g-3">
      <div class="col-lg-4"><div class="card border-0 shadow-sm"><div class="card-body">
        <h6>Settings</h6>
        <div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="rvAuto"><label class="form-check-label" for="rvAuto">Show new reviews on the menu straight away</label></div>
        <label class="small mt-2">Show the rating after at least</label><div class="input-group input-group-sm" style="max-width:180px"><input id="rvMin" type="number" min="1" class="form-control"><span class="input-group-text">ratings</span></div>
        <button class="btn btn-sm btn-primary mt-2" onclick="MP.saveRv()">Save</button>
        <hr><h6>Dish scores</h6><div id="rvStats" class="small"></div>
      </div></div></div>
      <div class="col-lg-8"><div class="card border-0 shadow-sm"><div class="card-body">
        <h6>Latest reviews</h6>
        <div class="table-responsive" style="max-height:520px"><table class="table table-sm align-middle mb-0"><tbody id="rvRows"></tbody></table></div>
        <div class="small text-muted mt-2">Guests rate dishes after ordering (thank-you screen, tracking page, or the review WhatsApp link).</div>
      </div></div></div>
    </div>
  </div>
  <div class="tab-pane fade" id="mLang">
    <div class="card border-0 shadow-sm mb-3"><div class="card-body">
      <div id="langNote"></div>
      <div class="d-flex flex-wrap gap-3 align-items-center" id="langChecks"></div>
      <button class="btn btn-sm btn-primary mt-2" onclick="MP.saveLangs()">Save languages</button>
      <div class="small text-muted mt-1">English and Gujarati are always there. Guests switch the language from the menu's language button.</div>
    </div></div>
    <div class="card border-0 shadow-sm"><div class="card-body">
      <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
        <select id="trLang" class="form-select form-select-sm" style="width:auto" onchange="MP.loadTr()"></select>
        <button class="btn btn-sm btn-outline-primary" id="aiBtn" onclick="MP.aiTr()"><i class="bi bi-stars"></i> Translate missing with AI</button>
        <button class="btn btn-sm btn-success ms-auto" onclick="MP.saveTr()"><i class="bi bi-save"></i> Save translations</button>
      </div>
      <div class="table-responsive" style="max-height:560px"><table class="table table-sm align-middle mb-0"><thead class="table-light"><tr><th>English</th><th>Translation</th></tr></thead><tbody id="trRows"></tbody></table></div>
    </div></div>
  </div>
</div>
<?php
$pageScript = <<<'JS'
<script>
(function(){
const B=AK.base, esc=s=>(s==null?'':String(s)).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const money=n=>'₹'+Number(n||0).toLocaleString('en-IN',{maximumFractionDigits:2});
const DAYS=['Sun','Mon','Tue','Wed','Thu','Fri','Sat'];
let D=null, TR=[];
const itemName=id=>{ const i=D.items.find(x=>+x.id===+id); return i?i.name:'#'+id; };
const itemOpts=(sel)=>D.items.map(i=>`<option value="${i.id}" ${sel.includes(+i.id)?'selected':''}>${esc((i.cat?i.cat+' › ':'')+i.name)} (${money(+i.discount_price>0?i.discount_price:i.price)})</option>`).join('');
function load(){
  return AK.get(B+'/api/menuplus.php?action=boot').then(r=>{
    if(!r||r.status!=='success'){ AK.toast('error',(r&&r.message)||'Could not load'); return; }
    D=r.data; renderCombos(); MP.renderUp(); renderHH(); MP.renderInfo(); renderRv(); renderLangs();
  });
}
function renderCombos(){
  document.getElementById('comboRows').innerHTML=D.combos.length?D.combos.map((c,i)=>`<div class="col-md-6 col-xl-4"><div class="card border-0 shadow-sm h-100 ${+c.status?'':'opacity-50'}"><div class="card-body">
    <div class="d-flex gap-2">${c.image_url?`<img src="${esc(c.image_url)}" style="width:56px;height:56px;object-fit:cover;border-radius:10px">`:''}<div><div class="fw-bold">${esc(c.name)}</div><div class="fs-5 text-success fw-bold">${money(c.price)}</div></div></div>
    <div class="small text-muted mt-1">${c.slots.map(s=>'<b>'+esc(s.title)+'</b>: '+s.item_ids.map(itemName).map(esc).join(' / ')).join('<br>')}</div>
    <div class="mt-2"><button class="btn btn-sm btn-outline-secondary" onclick="MP.editCombo(${i})">Edit</button> <button class="btn btn-sm btn-outline-danger" onclick="MP.delCombo(${c.id})">Delete</button></div></div></div></div>`).join('')
    :'<div class="col-12 text-muted">No combos yet.</div>';
}
function renderHH(){
  document.getElementById('hhNow').innerHTML=D.hh_now?'<span class="badge bg-success">Running now</span> '+esc(D.hh_now):'<span class="text-muted">No happy hour running right now.</span>';
  document.getElementById('hhRows').innerHTML=D.hh.length?D.hh.map((h,i)=>`<tr class="${+h.status?'':'text-muted'}"><td class="fw-semibold">${esc(h.name)}</td>
    <td class="small">${h.days.split(',').map(d=>DAYS[+d]).join(', ')}<br>${esc(h.start_time.slice(0,5))} – ${esc(h.end_time.slice(0,5))}</td>
    <td>${h.type==='flat'?money(h.value)+' off':(+h.value)+'% off'}</td>
    <td class="small">${h.scope==='all'?'All dishes':(h.scope==='cats'?'Categories: ':'Dishes: ')+(h.ref_ids||'').split(',').filter(Boolean).map(id=>h.scope==='cats'?((D.categories.find(c=>+c.id===+id)||{}).name||id):itemName(id)).map(esc).join(', ')}</td>
    <td class="text-end text-nowrap"><button class="btn btn-sm btn-outline-secondary" onclick="MP.editHH(${i})">Edit</button> <button class="btn btn-sm btn-outline-danger" onclick="MP.delHH(${h.id})">Delete</button></td></tr>`).join('')
    :'<tr><td colspan="5" class="text-center text-muted py-3">No happy hours yet</td></tr>';
}
function renderRv(){
  document.getElementById('rvAuto').checked=D.settings.rv_auto_show; document.getElementById('rvMin').value=D.settings.rv_min_count;
  document.getElementById('rvStats').innerHTML=D.review_stats.length?D.review_stats.map(s=>`<div class="d-flex border-bottom py-1"><span>${esc(s.name)}</span><span class="ms-auto">⭐ ${s.avg} <span class="text-muted">(${s.n})</span></span></div>`).join(''):'<span class="text-muted">No ratings yet</span>';
  document.getElementById('rvRows').innerHTML=D.reviews.length?D.reviews.map(r=>`<tr class="${+r.is_visible?'':'text-muted'}"><td><b>${esc(r.item_name||'')}</b> <span class="text-warning">${'★'.repeat(r.rating)}${'☆'.repeat(5-r.rating)}</span><div class="small">${esc(r.comment||'')}</div><div class="small text-muted">${esc(r.name||'')} · ${esc(r.created_at.slice(0,10))}</div></td>
    <td class="text-end"><button class="btn btn-sm btn-outline-${+r.is_visible?'secondary':'success'}" onclick="MP.rvToggle(${r.id},${+r.is_visible?0:1})">${+r.is_visible?'Hide':'Show'}</button></td></tr>`).join('')
    :'<tr><td class="text-muted">No reviews yet</td></tr>';
}
function renderLangs(){
  document.getElementById('langNote').innerHTML=D.multi_language?'':'<div class="alert alert-warning py-1 small">Multi-language menu is not in your plan.</div>';
  document.getElementById('langChecks').innerHTML=Object.entries(D.langs).map(([k,v])=>`<div class="form-check"><input class="form-check-input lgc" type="checkbox" value="${k}" id="lg_${k}" ${D.langs_on.includes(k)?'checked':''}><label class="form-check-label" for="lg_${k}">${esc(v)}</label></div>`).join('');
  document.getElementById('trLang').innerHTML=Object.entries(D.langs).map(([k,v])=>`<option value="${k}">${esc(v)}</option>`).join('');
  document.getElementById('aiBtn').style.display=D.ai?'':'none';
  MP.loadTr();
}
window.MP={
  editCombo(i){
    const c=i!=null?D.combos[i]:{status:1,slots:[{title:'Choose a main',item_ids:[]},{title:'Choose a drink',item_ids:[]}]};
    const slotHtml=(s,k)=>`<div class="border rounded p-2 mb-2 slot"><input class="form-control form-control-sm mb-1 st" placeholder="Choice title" value="${esc(s.title)}"><select multiple size="5" class="form-select form-select-sm si">${itemOpts(s.item_ids||[])}</select><div class="small text-muted text-start">Hold Ctrl / long-press to pick several</div></div>`;
    Swal.fire({title:i!=null?'Edit combo':'New combo',width:640,html:`<input id="c1" class="form-control mb-2" placeholder="Combo name (Burger Meal)" value="${esc(c.name||'')}">
      <input id="c2" class="form-control mb-2" placeholder="Short description" value="${esc(c.description||'')}">
      <div class="row g-2 mb-2"><div class="col"><input id="c3" type="number" class="form-control" placeholder="Combo price ₹" value="${esc(c.price||'')}"></div><div class="col"><input id="c4" type="file" accept="image/*" class="form-control"></div></div>
      <div id="slots" class="text-start">${c.slots.map(slotHtml).join('')}</div>
      <button type="button" class="btn btn-sm btn-outline-secondary" id="addSlot">+ Add a choice</button>
      <div class="form-check text-start mt-2"><input class="form-check-input" type="checkbox" id="c5" ${+c.status?'checked':''}><label class="form-check-label" for="c5">Show on menu</label></div>`,
      didOpen:()=>{ document.getElementById('addSlot').onclick=()=>document.getElementById('slots').insertAdjacentHTML('beforeend',slotHtml({title:'',item_ids:[]})); },
      showCancelButton:true,confirmButtonText:'Save',preConfirm:()=>{
        const slots=[...document.querySelectorAll('#slots .slot')].map(s=>({title:s.querySelector('.st').value,item_ids:[...s.querySelector('.si').selectedOptions].map(o=>+o.value)})).filter(s=>s.title&&s.item_ids.length);
        const fd=new FormData(); fd.append('json',JSON.stringify({id:c.id||0,name:c1.value,description:c2.value,price:c3.value,status:c5.checked?1:0,slots}));
        if(c4.files[0]) fd.append('image',c4.files[0]); return fd; }})
      .then(x=>{ if(x.isConfirmed) AK.post(B+'/api/menuplus.php?action=combo_save',x.value).then(r=>AK.handle(r,load)); });
  },
  delCombo(id){ AK.confirm('Delete this combo?').then(ok=>{ if(ok) AK.post(B+'/api/menuplus.php?action=combo_delete',{id}).then(r=>AK.handle(r,load)); }); },
  renderUp(){
    if(!D) return; document.getElementById('upAuto').checked=D.settings.upsell_auto;
    const q=(document.getElementById('upQ').value||'').toLowerCase();
    document.getElementById('upRows').innerHTML=D.items.filter(i=>i.name.toLowerCase().includes(q)).map(i=>`<tr><td>${esc(i.name)}</td><td class="small">${(D.upsell[i.id]||[]).map(itemName).map(esc).join(', ')||'<span class="text-muted">auto</span>'}</td>
      <td class="text-end"><button class="btn btn-sm btn-outline-secondary" onclick="MP.editUp(${i.id})">Choose</button></td></tr>`).join('');
  },
  editUp(id){
    Swal.fire({title:'Suggest with "'+esc(itemName(id))+'"',width:600,html:`<select id="u1" multiple size="10" class="form-select">${itemOpts(D.upsell[id]||[])}</select><div class="small text-muted mt-1">Pick up to 4. Pick none to use automatic suggestions.</div>`,
      showCancelButton:true,confirmButtonText:'Save',preConfirm:()=>[...u1.selectedOptions].map(o=>+o.value)})
      .then(x=>{ if(x.isConfirmed){ const fd=new FormData(); fd.append('json',JSON.stringify({item_id:id,suggest_ids:x.value})); AK.post(B+'/api/menuplus.php?action=upsell_save',fd).then(r=>AK.handle(r,load)); } });
  },
  upAuto(){ AK.post(B+'/api/menuplus.php?action=upsell_settings',{upsell_auto:document.getElementById('upAuto').checked?1:''}).then(r=>AK.handle(r,load)); },
  editHH(i){
    const h=i!=null?D.hh[i]:{name:'Happy Hours',days:'1,2,3,4,5',start_time:'15:00',end_time:'18:00',type:'percent',value:20,scope:'all',ref_ids:'',status:1};
    const days=h.days.split(','), ids=(h.ref_ids||'').split(',').filter(Boolean).map(Number);
    Swal.fire({title:i!=null?'Edit happy hour':'New happy hour',width:620,html:`<input id="h1" class="form-control mb-2" placeholder="Name" value="${esc(h.name)}">
      <div class="mb-2">${DAYS.map((d,k)=>`<label class="me-2"><input type="checkbox" class="hd" value="${k}" ${days.includes(String(k))?'checked':''}> ${d}</label>`).join('')}</div>
      <div class="row g-2 mb-2"><div class="col"><label class="small">From</label><input id="h2" type="time" class="form-control" value="${esc(h.start_time.slice(0,5))}"></div><div class="col"><label class="small">To</label><input id="h3" type="time" class="form-control" value="${esc(h.end_time.slice(0,5))}"></div></div>
      <div class="row g-2 mb-2"><div class="col"><select id="h4" class="form-select"><option value="percent" ${h.type==='percent'?'selected':''}>% off</option><option value="flat" ${h.type==='flat'?'selected':''}>₹ off each</option></select></div><div class="col"><input id="h5" type="number" class="form-control" value="${esc(h.value)}"></div></div>
      <select id="h6" class="form-select mb-2"><option value="all" ${h.scope==='all'?'selected':''}>All dishes</option><option value="cats" ${h.scope==='cats'?'selected':''}>Some categories</option><option value="items" ${h.scope==='items'?'selected':''}>Some dishes</option></select>
      <select id="h7" multiple size="6" class="form-select mb-2"></select>
      <div class="form-check text-start"><input class="form-check-input" type="checkbox" id="h8" ${+h.status?'checked':''}><label class="form-check-label" for="h8">On</label></div>`,
      didOpen:()=>{ const sc=document.getElementById('h6'), sel=document.getElementById('h7');
        const fill=()=>{ sel.style.display=sc.value==='all'?'none':''; sel.innerHTML=sc.value==='cats'?D.categories.map(c=>`<option value="${c.id}" ${ids.includes(+c.id)?'selected':''}>${esc(c.name)}</option>`).join(''):itemOpts(ids); };
        sc.onchange=fill; fill(); },
      showCancelButton:true,confirmButtonText:'Save',preConfirm:()=>{ const fd=new FormData(); fd.append('json',JSON.stringify({id:h.id||0,name:h1.value,days:[...document.querySelectorAll('.hd:checked')].map(x=>x.value),
        start_time:h2.value,end_time:h3.value,type:h4.value,value:h5.value,scope:h6.value,ref_ids:[...h7.selectedOptions].map(o=>+o.value),status:h8.checked?1:0})); return fd; }})
      .then(x=>{ if(x.isConfirmed) AK.post(B+'/api/menuplus.php?action=hh_save',x.value).then(r=>AK.handle(r,load)); });
  },
  delHH(id){ AK.confirm('Delete this happy hour?').then(ok=>{ if(ok) AK.post(B+'/api/menuplus.php?action=hh_delete',{id}).then(r=>AK.handle(r,load)); }); },
  renderInfo(){
    if(!D) return; const q=(document.getElementById('infoQ').value||'').toLowerCase();
    document.getElementById('infoRows').innerHTML=D.items.filter(i=>i.name.toLowerCase().includes(q)).map(i=>{ const e=D.extras[i.id]||{};
      return `<tr data-id="${i.id}"><td class="small fw-semibold">${esc(i.name)}</td><td><input class="form-control form-control-sm ic" type="number" min="0" value="${esc(e.calories??'')}"></td>
      <td><input class="form-control form-control-sm ia" value="${esc(e.allergens||'')}"></td><td><input class="form-control form-control-sm iv" placeholder="1-2 people" value="${esc(e.serves||'')}"></td>
      <td class="text-center"><input class="form-check-input isp" type="checkbox" ${+e.spice_choice?'checked':''}></td>
      <td><div class="input-group input-group-sm"><input class="form-control iu" value="${esc(e.video_url||'')}" placeholder="https://youtu.be/…"><label class="btn btn-outline-secondary mb-0" title="Upload MP4"><i class="bi bi-upload"></i><input type="file" accept="video/mp4,video/webm" hidden onchange="MP.upVideo(${i.id},this)"></label></div></td></tr>`; }).join('');
  },
  saveInfo(){
    const rows=[...document.querySelectorAll('#infoRows tr')].map(tr=>({item_id:+tr.dataset.id,calories:tr.querySelector('.ic').value,allergens:tr.querySelector('.ia').value,serves:tr.querySelector('.iv').value,spice_choice:tr.querySelector('.isp').checked?1:0,video_url:tr.querySelector('.iu').value}));
    const fd=new FormData(); fd.append('json',JSON.stringify({rows})); AK.post(B+'/api/menuplus.php?action=extras_save',fd).then(r=>AK.handle(r,load));
  },
  upVideo(id,inp){ if(!inp.files[0]) return; const fd=new FormData(); fd.append('item_id',id); fd.append('video',inp.files[0]); AK.toast('info','Uploading…');
    AK.post(B+'/api/menuplus.php?action=video_upload',fd).then(r=>AK.handle(r,d=>{ inp.closest('tr').querySelector('.iu').value=d.url; })); },
  rvToggle(id,v){ AK.post(B+'/api/menuplus.php?action=review_toggle',{id,visible:v?1:''}).then(r=>AK.handle(r,load)); },
  saveRv(){ AK.post(B+'/api/menuplus.php?action=review_settings',{rv_auto_show:document.getElementById('rvAuto').checked?1:'',rv_min_count:document.getElementById('rvMin').value}).then(r=>AK.handle(r,load)); },
  saveLangs(){ const fd=new FormData(); fd.append('json',JSON.stringify({langs:[...document.querySelectorAll('.lgc:checked')].map(x=>x.value)})); AK.post(B+'/api/menuplus.php?action=langs_save',fd).then(r=>AK.handle(r,load)); },
  loadTr(){
    const l=document.getElementById('trLang').value; if(!l) return;
    AK.get(B+'/api/menuplus.php?action=translations&lang='+l).then(r=>{ if(!r||r.status!=='success') return; TR=r.data.rows;
      document.getElementById('trRows').innerHTML=TR.map((x,k)=>`<tr${x.kind==='cat'?' class="table-light"':''}><td class="small">${x.kind==='cat'?'<b>'+esc(x.en)+'</b> <span class="badge bg-secondary">category</span>':esc(x.en)}</td>
        <td><input class="form-control form-control-sm tn" data-k="${k}" value="${esc(x.name)}">${x.kind==='item'&&x.en_desc?`<input class="form-control form-control-sm mt-1 td" data-k="${k}" placeholder="Description" value="${esc(x.description)}">`:''}</td></tr>`).join(''); });
  },
  saveTr(){
    const l=document.getElementById('trLang').value;
    document.querySelectorAll('#trRows .tn').forEach(i=>TR[+i.dataset.k].name=i.value); document.querySelectorAll('#trRows .td').forEach(i=>TR[+i.dataset.k].description=i.value);
    const fd=new FormData(); fd.append('json',JSON.stringify({lang:l,rows:TR})); AK.post(B+'/api/menuplus.php?action=tr_save',fd).then(r=>AK.handle(r,MP.loadTr));
  },
  aiTr(){
    const l=document.getElementById('trLang').value, b=document.getElementById('aiBtn'); b.disabled=true;
    const step=()=>AK.post(B+'/api/menuplus.php?action=tr_ai',{lang:l}).then(r=>{
      if(!r||r.status!=='success'){ AK.toast('error',(r&&r.message)||'Failed'); b.disabled=false; MP.loadTr(); return; }
      AK.toast('success',r.message); if(r.data.left>0) step(); else { b.disabled=false; MP.loadTr(); } });
    step();
  },
};
load();
})();
</script>
JS;
require __DIR__ . '/_footer.php';
