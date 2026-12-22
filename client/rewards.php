<?php
/**
 * Client — Rewards (v1.19): counter lookup, gift cards, membership packs,
 * stamp card and refer-a-friend for diners.
 */
$pageTitle = 'Rewards & Gift Cards';
$activeNav = 'rewards';
require __DIR__ . '/_header.php';
$tidR = (int)currentTenantId();
if (!array_filter(array_map(fn($f) => planHasFeature($tidR, $f), ['gift_cards', 'memberships', 'stamp_card', 'diner_referral']))) {
    echo clientUpgradeCard('gift_cards'); require __DIR__ . '/_footer.php'; exit;
}
?>
<ul class="nav nav-tabs mb-3">
  <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#rLook" type="button"><i class="bi bi-search"></i> Customer at counter</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#rGift" type="button" onclick="RW.gifts()"><i class="bi bi-gift"></i> Gift cards</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#rMem" type="button" onclick="RW.plans();RW.subs()"><i class="bi bi-cup-hot"></i> Membership packs</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#rStamp" type="button" onclick="RW.stamps()"><i class="bi bi-patch-check"></i> Stamp card</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#rRef" type="button" onclick="RW.refs()"><i class="bi bi-share"></i> Refer a friend</button></li>
</ul>
<div class="tab-content">
  <div class="tab-pane fade show active" id="rLook">
    <div class="card border-0 shadow-sm" style="max-width:720px"><div class="card-body">
      <div class="input-group mb-3"><input id="lkM" class="form-control" placeholder="Customer mobile number" inputmode="numeric" onkeydown="if(event.key==='Enter')RW.lookup()"><button class="btn btn-primary" onclick="RW.lookup()"><i class="bi bi-search"></i> Find</button></div>
      <div id="lkOut" class="small text-muted">Type the customer's number to see their stamps, packs, gift cards and points — and use them at the counter.</div>
    </div></div>
  </div>

  <div class="tab-pane fade" id="rGift">
    <div class="row g-3 mb-3">
      <div class="col-6 col-md-3"><div class="card border-0 shadow-sm"><div class="card-body py-2"><div class="small text-muted">Sold (all time)</div><div class="fs-5 fw-bold" id="gSold">—</div></div></div></div>
      <div class="col-6 col-md-3"><div class="card border-0 shadow-sm"><div class="card-body py-2"><div class="small text-muted">Balance still to be used</div><div class="fs-5 fw-bold text-warning" id="gOut">—</div></div></div></div>
      <div class="col-md-6 d-flex align-items-center justify-content-md-end gap-2"><input id="gQ" class="form-control" style="max-width:220px" placeholder="Search code / mobile" oninput="clearTimeout(window._gq);window._gq=setTimeout(RW.gifts,300)"><button class="btn btn-primary" onclick="RW.sellGift()"><i class="bi bi-plus-lg"></i> Sell gift card</button></div>
    </div>
    <div class="card border-0 shadow-sm"><div class="card-body p-0"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
      <thead class="table-light"><tr><th>Code</th><th>For</th><th>From</th><th class="text-end">Value</th><th class="text-end">Balance</th><th>Valid till</th><th></th></tr></thead><tbody id="gRows"></tbody></table></div></div></div>
    <p class="small text-muted mt-2"><i class="bi bi-info-circle"></i> Guests use the code in the menu cart ("Gift card"), or you take it in <b>POS → Pay → GIFTCARD</b> (type the code in Ref). Money from gift cards sold today shows in Day Close.</p>
  </div>

  <div class="tab-pane fade" id="rMem">
    <div class="row g-3">
      <div class="col-lg-5"><div class="card border-0 shadow-sm"><div class="card-body">
        <div class="d-flex mb-2"><h6 class="mb-0">Packs you sell</h6><button class="btn btn-sm btn-primary ms-auto" onclick="RW.editPlan()"><i class="bi bi-plus-lg"></i> New pack</button></div>
        <div id="planRows" class="small"></div>
        <div class="small text-muted mt-2">Example: "30 Tea Pack" — Masala Tea × 30 for ₹999, valid 30 days, max 2 a day.</div>
      </div></div></div>
      <div class="col-lg-7"><div class="card border-0 shadow-sm"><div class="card-body">
        <div class="d-flex mb-2 gap-2"><h6 class="mb-0">Customers with packs</h6><input id="sQ" class="form-control form-control-sm ms-auto" style="max-width:180px" placeholder="Search" oninput="clearTimeout(window._sq);window._sq=setTimeout(RW.subs,300)"><button class="btn btn-sm btn-success" onclick="RW.sellSub()"><i class="bi bi-cart-plus"></i> Sell a pack</button></div>
        <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Customer</th><th>Pack</th><th>Left</th><th>Valid till</th><th></th></tr></thead><tbody id="subRows"></tbody></table></div>
      </div></div></div>
    </div>
  </div>

  <div class="tab-pane fade" id="rStamp">
    <div class="row g-3">
      <div class="col-lg-5"><div class="card border-0 shadow-sm"><div class="card-body">
        <form id="stForm">
          <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" name="enabled" id="stOn"><label class="form-check-label fw-semibold" for="stOn">Stamp card is ON</label></div>
          <div class="row g-2">
            <div class="col-6"><label class="small">Stamps needed</label><input name="target" type="number" min="2" class="form-control form-control-sm"></div>
            <div class="col-6"><label class="small">Min order for a stamp ₹</label><input name="min_order" type="number" min="0" class="form-control form-control-sm"></div>
            <div class="col-6"><label class="small">Reward</label><select name="reward_type" class="form-select form-select-sm" onchange="RW.stUi()"><option value="amount">₹ off the bill</option><option value="item">A free dish</option></select></div>
            <div class="col-6" id="stVal"><label class="small">₹ off</label><input name="reward_value" type="number" min="0" class="form-control form-control-sm"></div>
            <div class="col-6" id="stItem"><label class="small">Free dish</label><select name="reward_item" class="form-select form-select-sm"></select></div>
            <div class="col-12"><label class="small">Title on the menu (optional)</label><input name="title" class="form-control form-control-sm" placeholder="Buy 9 coffees, the 10th is free!"></div>
          </div>
          <div class="form-check mt-2"><input class="form-check-input" type="checkbox" name="notify" id="stN"><label class="form-check-label small" for="stN">WhatsApp the guest when the card is full</label></div>
          <button class="btn btn-primary btn-sm mt-2">Save</button>
        </form>
        <div class="small text-muted mt-2">One stamp per completed order with a mobile number. Guests see their card in "My orders" on the menu and use the reward at checkout; or give it at the counter from the "Customer at counter" tab.</div>
      </div></div></div>
      <div class="col-lg-7"><div class="card border-0 shadow-sm"><div class="card-body">
        <h6>Guests with stamps</h6>
        <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Customer</th><th>Stamps</th><th>Last</th></tr></thead><tbody id="stRows"></tbody></table></div>
      </div></div></div>
    </div>
  </div>

  <div class="tab-pane fade" id="rRef">
    <div class="row g-3">
      <div class="col-lg-5"><div class="card border-0 shadow-sm"><div class="card-body">
        <form id="rfForm">
          <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" name="enabled" id="rfOn"><label class="form-check-label fw-semibold" for="rfOn">Refer-a-friend is ON</label></div>
          <div class="fw-semibold small mt-2">The friend gets (first order only)</div>
          <div class="row g-2">
            <div class="col-5"><select name="friend_type" class="form-select form-select-sm"><option value="flat">₹ off</option><option value="percent">% off</option></select></div>
            <div class="col-3"><input name="friend_value" type="number" min="0" class="form-control form-control-sm"></div>
            <div class="col-4"><div class="input-group input-group-sm"><span class="input-group-text">min ₹</span><input name="min_order" type="number" min="0" class="form-control"></div></div>
          </div>
          <div class="fw-semibold small mt-2">The guest who invited gets (after the friend's order is completed)</div>
          <div class="row g-2">
            <div class="col-7"><select name="reward_type" class="form-select form-select-sm"><option value="coupon">₹ coupon on WhatsApp</option><option value="points">Loyalty points</option></select></div>
            <div class="col-5"><input name="reward_value" type="number" min="0" class="form-control form-control-sm"></div>
          </div>
          <button class="btn btn-primary btn-sm mt-3">Save</button>
        </form>
        <div class="small text-muted mt-2">Each guest finds their own invite link in "My orders" on your menu and shares it on WhatsApp.</div>
      </div></div></div>
      <div class="col-lg-7"><div class="card border-0 shadow-sm"><div class="card-body">
        <h6>Referrals</h6>
        <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Invited by</th><th>Friend</th><th>Order</th><th>Status</th></tr></thead><tbody id="rfRows"></tbody></table></div>
      </div></div></div>
    </div>
  </div>
</div>
<?php
$pageScript = <<<'JS'
<script>
(function(){
const B=AK.base, esc=s=>(s==null?'':String(s)).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const money=n=>'₹'+Number(n||0).toLocaleString('en-IN',{maximumFractionDigits:2});
let BOOT=null, PLANS=[], GIFTS=[];
const done=(r,cb)=>AK.handle(r,cb);
function fillForm(f,obj){ Object.entries(obj).forEach(([k,v])=>{ const el=f.elements[k]; if(!el) return; if(el.type==='checkbox') el.checked=!!v; else el.value=v; }); }
function formData(f){ const d={}; [...f.elements].forEach(el=>{ if(el.name) d[el.name]=el.type==='checkbox'?(el.checked?1:''):el.value; }); return d; }
function boot(){
  return AK.get(B+'/api/rewards.php?action=boot').then(r=>{
    if(!r||r.status!=='success') return; BOOT=r.data;
    const s=BOOT.stamp, f=document.getElementById('stForm');
    f.elements.reward_item.innerHTML='<option value="0">— choose —</option>'+BOOT.items.map(i=>`<option value="${i.id}">${esc(i.name)}</option>`).join('');
    fillForm(f,{enabled:s.on,target:s.target,min_order:s.min_order,reward_type:s.reward_type,reward_value:s.reward_value,reward_item:s.reward_item,title:(s.title||'').startsWith('Collect ')?'':s.title,notify:s.notify});
    RW.stUi();
    const rf=BOOT.referral; fillForm(document.getElementById('rfForm'),{enabled:rf.on,friend_type:rf.friend_type,friend_value:rf.friend_value,min_order:rf.min_order,reward_type:rf.reward_type,reward_value:rf.reward_value});
  });
}
window.RW={
  lookup(){
    const m=document.getElementById('lkM').value;
    AK.get(B+'/api/rewards.php?action=lookup&mobile='+encodeURIComponent(m)).then(r=>{
      const o=document.getElementById('lkOut');
      if(!r||r.status!=='success'){ o.innerHTML='<span class="text-danger">'+esc((r&&r.message)||'')+'</span>'; return; }
      const d=r.data; let h=`<div class="fs-6 fw-semibold text-dark mb-2">${esc(d.name||'Guest')} · ${esc(d.mobile)} · ${d.visits} visits${d.points!=null?' · ⭐ '+d.points+' points':''}</div>`;
      if(d.stamps.enabled){ const full=d.stamps.balance>=d.stamps.target;
        h+=`<div class="border rounded p-2 mb-2"><b>Stamp card:</b> ${d.stamps.balance} / ${d.stamps.target} ${'●'.repeat(Math.min(d.stamps.balance,d.stamps.target))}${'○'.repeat(Math.max(0,d.stamps.target-d.stamps.balance))}
          <div class="mt-1">${full?`<button class="btn btn-sm btn-success" onclick="RW.stRedeem('${d.mobile}')">Give reward: ${esc(d.stamps.reward)}</button>`:''}
          <button class="btn btn-sm btn-outline-secondary" onclick="RW.stAdjust('${d.mobile}')">+ / − stamps</button></div></div>`; }
      h+=d.packs.length?d.packs.map(p=>`<div class="border rounded p-2 mb-2"><b>${esc(p.plan_name)}</b> (${esc(p.item_name||'')}) — <b>${p.units_left}</b> left, valid till ${esc(p.expires_on)}${+p.per_day?' · '+p.usable_today+' usable today':''}
          <div class="mt-1"><button class="btn btn-sm btn-success" ${p.usable_today<1?'disabled':''} onclick="RW.useSub(${p.id})">Use 1 now</button></div></div>`).join(''):'';
      h+=d.gifts.length?d.gifts.map(g=>`<div class="border rounded p-2 mb-2"><b>Gift card ${esc(g.code)}</b> — balance ${money(g.balance)}${g.expires_on?' · till '+esc(g.expires_on):''} <span class="text-muted">(take it in POS → Pay → GIFTCARD)</span></div>`).join(''):'';
      if(!d.stamps.enabled&&!d.packs.length&&!d.gifts.length) h+='<div class="text-muted">No stamps, packs or gift cards for this number.</div>';
      o.innerHTML=h;
    });
  },
  stRedeem(m){ AK.confirm('Give the reward now? Stamps will be used.').then(ok=>{ if(ok) AK.post(B+'/api/rewards.php?action=stamp_redeem',{mobile:m}).then(r=>done(r,RW.lookup)); }); },
  stAdjust(m){ Swal.fire({title:'Add or remove stamps',input:'number',inputValue:1,showCancelButton:true}).then(x=>{ if(x.isConfirmed) AK.post(B+'/api/rewards.php?action=stamp_adjust',{mobile:m,stamps:x.value}).then(r=>done(r,RW.lookup)); }); },
  useSub(id){ AK.post(B+'/api/rewards.php?action=sub_use',{id,units:1}).then(r=>done(r,()=>{ RW.lookup(); RW.subs(); })); },
  gifts(){
    AK.get(B+'/api/rewards.php?action=gifts&q='+encodeURIComponent(document.getElementById('gQ').value)).then(r=>{
      if(!r||r.status!=='success'){ document.getElementById('gRows').innerHTML='<tr><td colspan="7" class="text-danger">'+esc((r&&r.message)||'')+'</td></tr>'; return; }
      GIFTS=r.data.cards; document.getElementById('gSold').textContent=money(r.data.sold); document.getElementById('gOut').textContent=money(r.data.outstanding);
      document.getElementById('gRows').innerHTML=GIFTS.length?GIFTS.map(g=>`<tr class="${+g.status?'':'text-muted'}"><td class="fw-semibold font-monospace">${esc(g.code)}</td>
        <td>${esc(g.to_name||'')}<div class="small text-muted">${esc(g.to_mobile||'')}</div></td><td class="small">${esc(g.buyer_name||'')} ${esc(g.buyer_mobile||'')}</td>
        <td class="text-end">${money(g.amount)}</td><td class="text-end fw-bold">${money(g.balance)}</td><td class="small">${esc(g.expires_on||'—')}</td>
        <td class="text-end text-nowrap"><button class="btn btn-sm btn-outline-secondary" title="History" onclick="RW.giftTx(${g.id})"><i class="bi bi-clock-history"></i></button>
          ${g.to_mobile?`<button class="btn btn-sm btn-outline-success" title="Send on WhatsApp" onclick="RW.giftSend(${g.id})"><i class="bi bi-whatsapp"></i></button>`:''}
          <button class="btn btn-sm btn-outline-secondary" title="Adjust balance" onclick="RW.giftAdj(${g.id})"><i class="bi bi-plus-slash-minus"></i></button>
          <button class="btn btn-sm btn-outline-${+g.status?'danger':'success'}" onclick="RW.giftStatus(${g.id},${+g.status?0:1})">${+g.status?'Block':'Unblock'}</button></td></tr>`).join('')
        :'<tr><td colspan="7" class="text-center text-muted py-4">No gift cards yet</td></tr>';
    });
  },
  sellGift(){
    Swal.fire({title:'Sell a gift card',html:`<input id="g1" type="number" class="form-control mb-2" placeholder="Amount ₹">
      <div class="row g-2 mb-2"><div class="col"><input id="g2" class="form-control" placeholder="Bought by (name)"></div><div class="col"><input id="g3" class="form-control" placeholder="Buyer mobile"></div></div>
      <div class="row g-2 mb-2"><div class="col"><input id="g4" class="form-control" placeholder="For (name)"></div><div class="col"><input id="g5" class="form-control" placeholder="Receiver mobile"></div></div>
      <input id="g6" class="form-control mb-2" placeholder="Message (Happy birthday!)">
      <div class="row g-2"><div class="col"><select id="g7" class="form-select"><option value="cash">Paid cash</option><option value="upi">Paid UPI</option><option value="card">Paid card</option><option value="free">Free / promo</option></select></div>
      <div class="col"><div class="input-group"><input id="g8" type="number" class="form-control" value="365"><span class="input-group-text">days</span></div></div></div>
      <div class="form-check text-start mt-2"><input class="form-check-input" type="checkbox" id="g9" checked><label class="form-check-label" for="g9">Send to the receiver on WhatsApp</label></div>`,
      showCancelButton:true,confirmButtonText:'Create',preConfirm:()=>({amount:g1.value,buyer_name:g2.value,buyer_mobile:g3.value,to_name:g4.value,to_mobile:g5.value,message:g6.value,pay_mode:g7.value,valid_days:g8.value,send_wa:g9.checked?1:''})})
      .then(x=>{ if(x.isConfirmed) AK.post(B+'/api/rewards.php?action=gift_sell',x.value).then(r=>done(r,d=>{ Swal.fire('Gift card ready','Code: '+d.code,'success'); RW.gifts(); })); });
  },
  giftSend(id){ AK.post(B+'/api/rewards.php?action=gift_send',{id}).then(r=>done(r)); },
  giftStatus(id,s){ AK.post(B+'/api/rewards.php?action=gift_status',{id,status:s?1:''}).then(r=>done(r,RW.gifts)); },
  giftAdj(id){ Swal.fire({title:'Adjust balance',html:'<input id="a1" type="number" class="form-control mb-2" placeholder="+100 or -50"><input id="a2" class="form-control" placeholder="Reason">',showCancelButton:true,preConfirm:()=>({id,amount:a1.value,note:a2.value})})
      .then(x=>{ if(x.isConfirmed) AK.post(B+'/api/rewards.php?action=gift_adjust',x.value).then(r=>done(r,RW.gifts)); }); },
  giftTx(id){ AK.get(B+'/api/rewards.php?action=gift_txns&id='+id).then(r=>{ if(!r||r.status!=='success') return;
      Swal.fire({title:r.data.card.code,width:600,html:'<table class="table table-sm text-start"><tbody>'+r.data.txns.map(t=>`<tr><td class="small">${esc(t.created_at.slice(0,16))}</td><td>${esc(t.note||'')}${t.order_no?' #'+esc(t.order_no):''}</td><td class="text-end ${+t.amount<0?'text-danger':'text-success'}">${money(t.amount)}</td></tr>`).join('')+'</tbody></table>'}); }); },
  plans(){
    AK.get(B+'/api/rewards.php?action=plans').then(r=>{ if(!r||r.status!=='success'){ document.getElementById('planRows').innerHTML='<span class="text-danger">'+esc((r&&r.message)||'')+'</span>'; return; }
      PLANS=r.data.plans;
      document.getElementById('planRows').innerHTML=PLANS.length?PLANS.map((p,i)=>`<div class="border rounded p-2 mb-2 ${+p.status?'':'opacity-50'}"><div class="d-flex"><b>${esc(p.name)}</b><span class="ms-auto fw-bold">${money(p.price)}</span></div>
        <div class="text-muted">${esc(p.item_name||'')} × ${p.units} · ${p.valid_days} days${+p.per_day?' · max '+p.per_day+'/day':''} · ${p.active} active</div>
        <div class="mt-1"><button class="btn btn-sm btn-outline-secondary" onclick="RW.editPlan(${i})">Edit</button> <button class="btn btn-sm btn-outline-danger" onclick="RW.delPlan(${p.id})">Delete</button></div></div>`).join('')
        :'<div class="text-muted">No packs yet.</div>';
    });
  },
  editPlan(i){
    const p=i!=null?PLANS[i]:{status:1,units:30,valid_days:30,per_day:0};
    Swal.fire({title:i!=null?'Edit pack':'New pack',html:`<input id="p1" class="form-control mb-2" placeholder="Name (30 Tea Pack)" value="${esc(p.name||'')}">
      <select id="p2" class="form-select mb-2"><option value="">Dish covered…</option>${BOOT.items.map(it=>`<option value="${it.id}" ${+it.id===+p.item_id?'selected':''}>${esc(it.name)} (${money(it.price)})</option>`).join('')}</select>
      <div class="row g-2 mb-2"><div class="col"><label class="small">Price ₹</label><input id="p3" type="number" class="form-control" value="${esc(p.price||'')}"></div><div class="col"><label class="small">Units</label><input id="p4" type="number" class="form-control" value="${esc(p.units)}"></div></div>
      <div class="row g-2 mb-2"><div class="col"><label class="small">Valid days</label><input id="p5" type="number" class="form-control" value="${esc(p.valid_days)}"></div><div class="col"><label class="small">Max per day (0 = any)</label><input id="p6" type="number" class="form-control" value="${esc(p.per_day)}"></div></div>
      <div class="form-check text-start"><input class="form-check-input" type="checkbox" id="p7" ${+p.status?'checked':''}><label class="form-check-label" for="p7">On sale</label></div>`,
      showCancelButton:true,confirmButtonText:'Save',preConfirm:()=>({id:p.id||0,name:p1.value,item_id:p2.value,price:p3.value,units:p4.value,valid_days:p5.value,per_day:p6.value,status:p7.checked?1:''})})
      .then(x=>{ if(x.isConfirmed) AK.post(B+'/api/rewards.php?action=plan_save',x.value).then(r=>done(r,RW.plans)); });
  },
  delPlan(id){ AK.confirm('Delete this pack?').then(ok=>{ if(ok) AK.post(B+'/api/rewards.php?action=plan_delete',{id}).then(r=>done(r,RW.plans)); }); },
  subs(){
    AK.get(B+'/api/rewards.php?action=subs&q='+encodeURIComponent(document.getElementById('sQ').value)).then(r=>{ if(!r||r.status!=='success') return;
      const today=new Date().toISOString().slice(0,10);
      document.getElementById('subRows').innerHTML=r.data.subs.length?r.data.subs.map(s=>{ const live=+s.status&&s.expires_on>=today&&+s.units_left>0;
        return `<tr class="${live?'':'text-muted'}"><td>${esc(s.name||'')}<div class="small">${esc(s.mobile)}</div></td><td class="small">${esc(s.plan_name)}</td><td><b>${s.units_left}</b>/${s.units_total}</td><td class="small">${esc(s.expires_on)}</td>
        <td class="text-end text-nowrap">${live?`<button class="btn btn-sm btn-success" onclick="RW.useSub(${s.id})">Use 1</button> <button class="btn btn-sm btn-outline-danger" onclick="RW.stopSub(${s.id})">Stop</button>`:''}</td></tr>`; }).join('')
        :'<tr><td colspan="5" class="text-center text-muted py-3">No packs sold yet</td></tr>';
    });
  },
  sellSub(){
    const on=PLANS.filter(p=>+p.status); if(!on.length){ AK.toast('info','Create a pack first'); return; }
    Swal.fire({title:'Sell a pack',html:`<select id="s1" class="form-select mb-2">${on.map(p=>`<option value="${p.id}">${esc(p.name)} — ${money(p.price)}</option>`).join('')}</select>
      <input id="s2" class="form-control mb-2" placeholder="Customer mobile"><input id="s3" class="form-control mb-2" placeholder="Name">
      <select id="s4" class="form-select mb-2"><option value="cash">Paid cash</option><option value="upi">Paid UPI</option><option value="card">Paid card</option></select>
      <div class="form-check text-start"><input class="form-check-input" type="checkbox" id="s5" checked><label class="form-check-label" for="s5">Send confirmation on WhatsApp</label></div>`,
      showCancelButton:true,confirmButtonText:'Sell',preConfirm:()=>({plan_id:s1.value,mobile:s2.value,name:s3.value,pay_mode:s4.value,send_wa:s5.checked?1:''})})
      .then(x=>{ if(x.isConfirmed) AK.post(B+'/api/rewards.php?action=sub_sell',x.value).then(r=>done(r,()=>{ RW.subs(); RW.plans(); })); });
  },
  stopSub(id){ AK.confirm('Stop this pack? Remaining units cannot be used.').then(ok=>{ if(ok) AK.post(B+'/api/rewards.php?action=sub_cancel',{id}).then(r=>done(r,RW.subs)); }); },
  stUi(){ const f=document.getElementById('stForm'); const item=f.elements.reward_type.value==='item'; document.getElementById('stItem').style.display=item?'':'none'; document.getElementById('stVal').style.display=item?'none':''; },
  stamps(){ AK.get(B+'/api/rewards.php?action=stamps').then(r=>{ if(!r||r.status!=='success') return;
      document.getElementById('stRows').innerHTML=r.data.holders.length?r.data.holders.map(h=>`<tr><td>${esc(h.name||'')} <span class="text-muted">${esc(h.mobile)}</span></td><td><b>${h.bal}</b></td><td class="small">${esc((h.last_at||'').slice(0,10))}</td></tr>`).join(''):'<tr><td colspan="3" class="text-muted">No stamps yet</td></tr>'; }); },
  refs(){ AK.get(B+'/api/rewards.php?action=referrals').then(r=>{ if(!r||r.status!=='success') return;
      const C={pending:'warning',rewarded:'success',cancelled:'secondary'};
      document.getElementById('rfRows').innerHTML=r.data.referrals.length?r.data.referrals.map(x=>`<tr><td>${esc(x.referrer_mobile)}</td><td>${esc(x.friend_name||'')} <span class="text-muted">${esc(x.friend_mobile)}</span></td><td>#${esc(x.order_no||'')} <span class="small text-muted">−${money(x.friend_discount)}</span></td><td><span class="badge bg-${C[x.status]||'secondary'}">${esc(x.status)}</span> <span class="small">${esc(x.reward_note||'')}</span></td></tr>`).join(''):'<tr><td colspan="4" class="text-muted">No referrals yet</td></tr>'; }); },
};
document.getElementById('stForm').addEventListener('submit',e=>{ e.preventDefault(); AK.post(B+'/api/rewards.php?action=stamp_save',formData(e.target)).then(r=>done(r,boot)); });
document.getElementById('rfForm').addEventListener('submit',e=>{ e.preventDefault(); AK.post(B+'/api/rewards.php?action=ref_save',formData(e.target)).then(r=>done(r,boot)); });
boot();
})();
</script>
JS;
require __DIR__ . '/_footer.php';
