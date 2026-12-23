<?php
/**
 * Self-ordering kiosk (v1.21, feature 99) — /kiosk/?k={kiosk key}
 * Full-screen tablet menu at the counter: pick dishes → name (+ mobile) → dine-in / takeaway →
 * order number on screen. Pay at the counter (or a UPI QR when set). Resets itself when idle.
 */
require_once dirname(__DIR__) . '/config/config.php';
header('X-Robots-Tag: noindex, nofollow');

$key = (string)($_GET['k'] ?? '');
$tenant = kioskTenant($key);
if (!$tenant) {
    http_response_code(404);
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><div style="font-family:system-ui;text-align:center;padding:60px"><h1>Kiosk is off</h1><p>Switch it on from the panel → AI &amp; Modern → Kiosk, then open the kiosk link again.</p></div>';
    exit;
}
$tid = (int)$tenant['id'];
$menu = getTenantMenu($tid, true);
menuApplyFoodType($tid, $menu);
$cats = [];
foreach ($menu['categories'] as $c) {
    $items = [];
    foreach ($c['items'] as $it) {
        $unit = ($it['discount_price'] !== null && (float)$it['discount_price'] > 0) ? (float)$it['discount_price'] : (float)$it['price'];
        if (function_exists('growthLineUnit')) { $unit = growthLineUnit($tid, $it, $unit); }
        $items[] = ['id' => (int)$it['id'], 'name' => $it['name'], 'gu' => (string)($it['name_gu'] ?? ''), 'desc' => mb_strimwidth(strip_tags((string)$it['description']), 0, 110, '…'),
            'price' => round($unit, 2), 'veg' => (int)$it['is_veg'], 'img' => $it['image'] ? mediaUrl($it['image']) : '', 'avail' => (int)$it['is_available'] === 1,
            'best' => (int)($it['is_bestseller'] ?? 0),
            'variants' => array_map(fn($v) => ['name' => $v['name'] ?? $v['label'] ?? '', 'price' => (float)$v['price']], $it['variants'] ?? []),
            'addons' => array_map(fn($a) => ['name' => $a['name'], 'price' => (float)$a['price']], $it['addons'] ?? [])];
    }
    if ($items) { $cats[] = ['id' => (int)$c['id'], 'name' => $c['name'], 'gu' => (string)($c['name_gu'] ?? ''), 'items' => $items]; }
}
$color = preg_match('/^#[0-9a-f]{6}$/i', (string)$tenant['primary_color']) ? $tenant['primary_color'] : '#e63946';
$title = (string)tset($tid, 'kiosk_title', '') ?: $tenant['restaurant_name'];
$upi = tset($tid, 'kiosk_pay', 'counter') === 'upi' ? (string)tset($tid, 'upi_id', '') : '';
$cfg = ['slug' => $tenant['slug'], 'key' => $key, 'base' => BASE_URL, 'cur' => $tenant['currency'] ?: '₹', 'upi' => $upi, 'name' => $tenant['restaurant_name'],
        'tax' => (float)$tenant['cgst'] + (float)$tenant['sgst']];
?>
<!doctype html><html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
<meta name="robots" content="noindex,nofollow"><meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-capable" content="yes">
<title><?= e($title) ?> · Order here</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.min.js"></script>
<style>
:root{--c:<?= e($color) ?>}
*{box-sizing:border-box;-webkit-tap-highlight-color:transparent;user-select:none}
html,body{margin:0;height:100%;overflow:hidden;font-family:system-ui,-apple-system,"Segoe UI",Roboto,"Noto Sans Gujarati",sans-serif;background:#f4f5f7;color:#111827}
.app{display:grid;grid-template-columns:200px 1fr 340px;height:100vh}
@media(max-width:1000px){.app{grid-template-columns:150px 1fr}.cart{position:fixed;right:0;top:0;bottom:0;width:min(360px,92vw);transform:translateX(100%);transition:.25s;z-index:20;box-shadow:-10px 0 30px rgba(0,0,0,.15)}.cart.open{transform:none}#cartFab{display:flex!important}}
.cats{background:#111827;color:#fff;overflow-y:auto;padding:10px}
.cats .logo{font-weight:800;font-size:1.1rem;padding:10px 6px 16px;line-height:1.2}
.cats button{display:block;width:100%;text-align:left;background:none;border:0;color:#cbd5e1;padding:14px 12px;border-radius:12px;font-size:1rem;font-weight:600;margin-bottom:4px}
.cats button.on{background:var(--c);color:#fff}
.items{overflow-y:auto;padding:18px}
.items h2{margin:6px 0 14px;font-size:1.5rem}
.grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:14px}
.card{background:#fff;border-radius:18px;overflow:hidden;box-shadow:0 2px 10px rgba(0,0,0,.06);display:flex;flex-direction:column;position:relative}
.card img,.card .ph{width:100%;height:140px;object-fit:cover;background:#eef0f3;display:grid;place-items:center;font-size:2.6rem}
.card .b{padding:12px;flex:1;display:flex;flex-direction:column}.card .n{font-weight:700;font-size:1.02rem}.card .d{font-size:.82rem;color:#6b7280;flex:1;margin:3px 0 8px}
.card .row{display:flex;justify-content:space-between;align-items:center}.card .p{font-weight:800;font-size:1.1rem}
.add{background:var(--c);color:#fff;border:0;border-radius:12px;padding:10px 16px;font-weight:800;font-size:1rem}
.qty{display:flex;align-items:center;gap:10px}.qty button{width:40px;height:40px;border-radius:12px;border:0;background:#f1f2f4;font-size:1.3rem;font-weight:800}
.sold{position:absolute;inset:0;background:rgba(255,255,255,.75);display:grid;place-items:center;font-weight:800;color:#b91c1c;font-size:1.2rem}
.veg{width:14px;height:14px;border:1.5px solid #15803d;display:inline-grid;place-items:center;margin-right:5px;vertical-align:-1px}.veg:after{content:"";width:6px;height:6px;border-radius:50%;background:#15803d}.veg.nv{border-color:#b91c1c}.veg.nv:after{background:#b91c1c}
.best{position:absolute;top:8px;left:8px;background:#f59e0b;color:#fff;font-size:.72rem;font-weight:800;padding:3px 8px;border-radius:20px}
.cart{background:#fff;display:flex;flex-direction:column;border-left:1px solid #e5e7eb}
.cart h3{margin:0;padding:18px;border-bottom:1px solid #eee;display:flex;justify-content:space-between;align-items:center}
.lines{flex:1;overflow-y:auto;padding:8px 18px}
.line{display:flex;gap:10px;align-items:center;padding:10px 0;border-bottom:1px dashed #eee}.line .t{flex:1;font-weight:600;font-size:.95rem}.line small{display:block;color:#6b7280;font-weight:400}
.sum{padding:14px 18px;border-top:1px solid #eee}.sum .tot{display:flex;justify-content:space-between;font-size:1.3rem;font-weight:800;margin-bottom:12px}
.go{width:100%;background:var(--c);color:#fff;border:0;border-radius:16px;padding:18px;font-size:1.2rem;font-weight:800}.go:disabled{opacity:.4}
.empty{color:#9ca3af;text-align:center;margin-top:40px}
.ov{position:fixed;inset:0;background:rgba(17,24,39,.6);display:none;align-items:center;justify-content:center;z-index:40;padding:16px}
.ov.show{display:flex}.dlg{background:#fff;border-radius:22px;padding:24px;width:min(520px,100%);max-height:92vh;overflow-y:auto}
.dlg h4{margin:0 0 14px;font-size:1.3rem}
.opt{display:flex;justify-content:space-between;align-items:center;padding:13px 14px;border:2px solid #e5e7eb;border-radius:14px;margin-bottom:8px;font-weight:600}.opt.on{border-color:var(--c);background:#fff5f5}
.big2{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:14px}.big2 button{padding:22px 10px;border-radius:18px;border:2px solid #e5e7eb;background:#fff;font-size:1.1rem;font-weight:800}.big2 button.on{border-color:var(--c);background:var(--c);color:#fff}
.inp{width:100%;padding:16px;border-radius:14px;border:2px solid #e5e7eb;font-size:1.15rem;margin-bottom:10px;user-select:text}
.btnrow{display:flex;gap:10px;margin-top:8px}.btnrow button{flex:1;padding:16px;border-radius:14px;border:0;font-size:1.05rem;font-weight:800}.btnrow .s{background:#f1f2f4}.btnrow .p{background:var(--c);color:#fff}
.done{text-align:center}.done .no{font-size:4.2rem;font-weight:900;color:var(--c);line-height:1;margin:10px 0}
#cartFab{display:none;position:fixed;right:16px;bottom:16px;z-index:15;background:var(--c);color:#fff;border:0;border-radius:40px;padding:16px 22px;font-size:1.1rem;font-weight:800;align-items:center;gap:8px;box-shadow:0 10px 24px rgba(0,0,0,.25)}
.hint{position:fixed;left:50%;bottom:20px;transform:translateX(-50%);background:#111827;color:#fff;padding:10px 18px;border-radius:30px;font-weight:600;display:none;z-index:60}
</style></head><body>
<div class="app">
  <nav class="cats" id="cats"><div class="logo"><?php if ($tenant['logo']): ?><img src="<?= e(mediaUrl($tenant['logo'])) ?>" alt="" style="width:46px;height:46px;border-radius:12px;object-fit:cover;display:block;margin-bottom:8px"><?php endif; ?><?= e($title) ?></div></nav>
  <main class="items" id="items"></main>
  <aside class="cart" id="cart">
    <h3><span><i class="bi bi-bag"></i> Your order</span><button onclick="clearCart()" style="border:0;background:none;color:#6b7280;font-weight:600">Clear</button></h3>
    <div class="lines" id="lines"></div>
    <div class="sum"><div class="tot"><span>Total</span><span id="tot">0</span></div><div id="taxNote" style="font-size:.8rem;color:#6b7280;margin:-8px 0 10px"></div>
      <button class="go" id="go" onclick="checkout()" disabled>Place order <i class="bi bi-arrow-right"></i></button></div>
  </aside>
</div>
<button id="cartFab" onclick="document.getElementById('cart').classList.toggle('open')"><i class="bi bi-bag"></i> <span id="fabN">0</span> · <span id="fabT"></span></button>
<div class="ov" id="ov"><div class="dlg" id="dlg"></div></div>
<div class="hint" id="hint"></div>
<script>
const C=<?= json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
const CATS=<?= json_encode($cats, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
let cart=[], step={type:'dinein'}, idleT=null, curCat=CATS.length?CATS[0].id:0;
const esc=s=>String(s==null?'':s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const money=n=>C.cur+(Math.round(n*100)/100).toLocaleString('en-IN',{maximumFractionDigits:2});
const ITEMS={}; CATS.forEach(c=>c.items.forEach(i=>ITEMS[i.id]=i));
function hint(t){const h=document.getElementById('hint');h.textContent=t;h.style.display='block';clearTimeout(h._t);h._t=setTimeout(()=>h.style.display='none',1800);}
function drawCats(){
  document.getElementById('cats').insertAdjacentHTML('beforeend',CATS.map(c=>`<button data-c="${c.id}" class="${c.id===curCat?'on':''}">${esc(c.name)}${c.gu?`<small style="display:block;opacity:.7;font-weight:400">${esc(c.gu)}</small>`:''}</button>`).join(''));
  document.querySelectorAll('#cats button[data-c]').forEach(b=>b.onclick=()=>{curCat=+b.dataset.c;document.querySelectorAll('#cats button[data-c]').forEach(x=>x.classList.toggle('on',x===b));drawItems();document.getElementById('items').scrollTop=0;});
}
function qtyOf(id){return cart.filter(l=>l.id===id).reduce((s,l)=>s+l.qty,0);}
function drawItems(){
  const c=CATS.find(x=>x.id===curCat); if(!c){document.getElementById('items').innerHTML='<p class="empty">Menu is empty.</p>';return;}
  document.getElementById('items').innerHTML=`<h2>${esc(c.name)}</h2><div class="grid">`+c.items.map(i=>{
    const q=qtyOf(i.id), simple=!i.variants.length&&!i.addons.length;
    return `<div class="card">${i.img?`<img src="${esc(i.img)}" alt="" loading="lazy">`:'<div class="ph">🍽️</div>'}${i.best?'<span class="best">★ Bestseller</span>':''}
    <div class="b"><div class="n"><span class="veg ${i.veg?'':'nv'}"></span>${esc(i.name)}</div>${i.gu?`<div style="font-size:.85rem;color:#4b5563">${esc(i.gu)}</div>`:''}<div class="d">${esc(i.desc)}</div>
    <div class="row"><span class="p">${i.variants.length?'from ':''}${money(i.variants.length?Math.min(...i.variants.map(v=>v.price)):i.price)}</span>
    ${q&&simple?`<span class="qty"><button onclick="chg(${i.id},-1)">−</button><b>${q}</b><button onclick="chg(${i.id},1)">+</button></span>`:`<button class="add" onclick="add(${i.id})">${q?'Add more':'Add'}</button>`}</div></div>
    ${i.avail?'':'<div class="sold">Sold out</div>'}</div>`;}).join('')+'</div>';
}
function lineKey(l){return l.id+'|'+(l.variant||'')+'|'+(l.addons||[]).map(a=>a.name).join(',');}
function push(l){const k=lineKey(l);const ex=cart.find(x=>lineKey(x)===k);if(ex)ex.qty+=l.qty;else cart.push(l);drawAll();hint('Added: '+l.name);}
window.add=function(id){
  const i=ITEMS[id]; if(!i||!i.avail) return;
  if(!i.variants.length&&!i.addons.length){push({id,name:i.name,qty:1,price:i.price,variant:'',addons:[]});return;}
  let v=i.variants.length?i.variants[0]:null, ads=[];
  const draw=()=>{const p=(v?v.price:i.price)+ads.reduce((s,a)=>s+a.price,0);
    showDlg(`<h4>${esc(i.name)}</h4>${i.variants.length?'<b>Choose size</b>'+i.variants.map((x,k)=>`<div class="opt ${v===x?'on':''}" data-v="${k}"><span>${esc(x.name)}</span><span>${money(x.price)}</span></div>`).join(''):''}
     ${i.addons.length?'<b style="display:block;margin-top:10px">Add extra</b>'+i.addons.map((a,k)=>`<div class="opt ${ads.includes(a)?'on':''}" data-a="${k}"><span>${esc(a.name)}</span><span>+${money(a.price)}</span></div>`).join(''):''}
     <div class="btnrow"><button class="s" onclick="hideDlg()">Cancel</button><button class="p" id="okAdd">Add · ${money(p)}</button></div>`);
    document.querySelectorAll('#dlg [data-v]').forEach(el=>el.onclick=()=>{v=i.variants[+el.dataset.v];draw();});
    document.querySelectorAll('#dlg [data-a]').forEach(el=>el.onclick=()=>{const a=i.addons[+el.dataset.a];ads=ads.includes(a)?ads.filter(x=>x!==a):ads.concat([a]);draw();});
    document.getElementById('okAdd').onclick=()=>{push({id,name:i.name,qty:1,price:p,variant:v?v.name:'',addons:ads.map(a=>({name:a.name,price:a.price}))});hideDlg();};};
  draw();
};
window.chg=function(id,d){const l=cart.find(x=>x.id===id&&!x.variant&&!(x.addons||[]).length);if(!l){if(d>0)add(id);return;}l.qty+=d;if(l.qty<=0)cart=cart.filter(x=>x!==l);drawAll();};
window.chgL=function(k,d){const l=cart[k];if(!l)return;l.qty+=d;if(l.qty<=0)cart.splice(k,1);drawAll();};
window.clearCart=function(){cart=[];drawAll();};
function total(){return cart.reduce((s,l)=>s+l.price*l.qty,0);}
function drawAll(){
  drawItems();
  document.getElementById('lines').innerHTML=cart.length?cart.map((l,k)=>`<div class="line"><div class="t">${esc(l.name)}${l.variant||l.addons.length?`<small>${esc([l.variant].concat(l.addons.map(a=>'+'+a.name)).filter(Boolean).join(' '))}</small>`:''}<small>${money(l.price*l.qty)}</small></div>
    <span class="qty"><button onclick="chgL(${k},-1)">−</button><b>${l.qty}</b><button onclick="chgL(${k},1)">+</button></span></div>`).join(''):'<p class="empty"><i class="bi bi-bag" style="font-size:2rem"></i><br>Tap a dish to add it</p>';
  const t=total(), n=cart.reduce((s,l)=>s+l.qty,0);
  document.getElementById('tot').textContent=money(t);
  document.getElementById('taxNote').textContent=C.tax>0&&n?'+ GST as applicable':'';
  document.getElementById('go').disabled=!n;
  document.getElementById('fabN').textContent=n; document.getElementById('fabT').textContent=money(t);
}
function showDlg(h){document.getElementById('dlg').innerHTML=h;document.getElementById('ov').classList.add('show');}
window.hideDlg=function(){document.getElementById('ov').classList.remove('show');};
window.checkout=function(){
  if(!cart.length) return;
  showDlg(`<h4>Almost done!</h4><div class="big2"><button data-t="dinein" class="${step.type==='dinein'?'on':''}">🍽️<br>Eat here</button><button data-t="takeaway" class="${step.type==='takeaway'?'on':''}">🛍️<br>Take away</button></div>
   <input class="inp" id="kName" placeholder="Your name *" maxlength="60" autocomplete="off" value="${esc(step.name||'')}">
   <input class="inp" id="kMob" placeholder="Mobile (optional, for bill on WhatsApp)" inputmode="numeric" maxlength="10" autocomplete="off" value="${esc(step.mob||'')}">
   <div class="btnrow"><button class="s" onclick="hideDlg()">Back</button><button class="p" id="kPlace">Place order · ${money(total())}</button></div>`);
  document.querySelectorAll('#dlg [data-t]').forEach(b=>b.onclick=()=>{step.type=b.dataset.t;document.querySelectorAll('#dlg [data-t]').forEach(x=>x.classList.toggle('on',x===b));});
  document.getElementById('kPlace').onclick=place;
};
function place(){
  const name=document.getElementById('kName').value.trim(), mob=document.getElementById('kMob').value.replace(/\D/g,'');
  step.name=name; step.mob=mob;
  if(!name){hint('Please enter your name');return;}
  if(mob&&!/^[6-9]\d{9}$/.test(mob)){hint('Mobile number looks wrong');return;}
  const btn=document.getElementById('kPlace'); btn.disabled=true; btn.textContent='Placing…';
  fetch(C.base+'/api/order.php?action=place',{method:'POST',headers:{'Content-Type':'application/json','X-Requested-With':'XMLHttpRequest'},
    body:JSON.stringify({slug:C.slug,kiosk_key:C.key,customer_name:name,customer_mobile:mob,order_type:step.type,items:cart.map(l=>({id:l.id,qty:l.qty,variant:l.variant,addons:l.addons}))})})
  .then(r=>r.json()).then(res=>{
    if(!res||res.status!=='success'){btn.disabled=false;btn.textContent='Try again';hint((res&&res.message)||'Could not place the order');return;}
    const d=res.data||{};
    let upi='';
    if(C.upi&&d.total>0&&window.qrcode){try{const q=qrcode(0,'M');q.addData('upi://pay?pa='+encodeURIComponent(C.upi)+'&pn='+encodeURIComponent(C.name)+'&am='+Number(d.total).toFixed(2)+'&cu=INR&tn='+encodeURIComponent('Order '+d.order_no));q.make();upi=`<div style="margin:10px auto;width:190px">${q.createSvgTag(5,0)}</div><div style="color:#6b7280">Scan to pay by UPI — or pay at the counter</div>`;}catch(e){}}
    showDlg(`<div class="done"><div style="font-size:3rem">✅</div><h4 style="margin:0">Thank you, ${esc(name)}!</h4><div style="color:#6b7280;margin-top:6px">Your order number</div>
      <div class="no">${esc(d.order_no)}</div><div style="font-size:1.4rem;font-weight:800">${money(d.total||0)}</div>${upi||'<div style="color:#6b7280;margin-top:6px">Please pay at the counter. We will call your number.</div>'}
      <div class="btnrow" style="margin-top:18px"><button class="p" onclick="resetAll()">New order (<span id="cd">20</span>)</button></div></div>`);
    let n=20; const t=setInterval(()=>{n--;const el=document.getElementById('cd');if(el)el.textContent=n;if(n<=0||!el){clearInterval(t);if(el)resetAll();}},1000);
  }).catch(()=>{btn.disabled=false;btn.textContent='Try again';hint('No internet. Please try again.');});
}
window.resetAll=function(){cart=[];step={type:'dinein'};hideDlg();curCat=CATS.length?CATS[0].id:0;document.querySelectorAll('#cats button[data-c]').forEach(x=>x.classList.toggle('on',+x.dataset.c===curCat));drawAll();document.getElementById('cart').classList.remove('open');};
// Idle 90s with something in the cart → ask, then reset.
function bump(){clearTimeout(idleT);idleT=setTimeout(()=>{if(cart.length&&!document.getElementById('ov').classList.contains('show')){resetAll();}else if(document.getElementById('ov').classList.contains('show')&&!document.querySelector('.done')){resetAll();}},90000);}
['click','touchstart','keydown'].forEach(ev=>document.addEventListener(ev,bump,{passive:true}));
// Keep the menu fresh (sold-out etc.) — reload every 30 min when idle.
setInterval(()=>{if(!cart.length&&!document.getElementById('ov').classList.contains('show'))location.reload();},1800000);
document.addEventListener('contextmenu',e=>e.preventDefault());
drawCats(); drawAll(); bump();
</script>
</body></html>
