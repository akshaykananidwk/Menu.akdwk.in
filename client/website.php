<?php
/**
 * Client — Website & Marketing (v1.21): mini website, own domain, Google kit,
 * Wi-Fi & social links, announcements, directory, print menu card,
 * Instagram post maker, offer poster maker, festival table tents.
 */
$pageTitle = 'Website & Marketing';
$activeNav = 'website';
require __DIR__ . '/_header.php';
$tidp = (int)currentTenantId();
$tn = currentTenant();
$tabs = ['site' => ['mini_website', 'bi-globe2', 'Website'], 'domain' => ['custom_domain', 'bi-link-45deg', 'Own Domain'], 'google' => ['google_profile', 'bi-google', 'Google Kit'],
         'social' => ['social_wifi', 'bi-wifi', 'Wi-Fi & Social'], 'events' => ['announcements', 'bi-megaphone', 'Events & Offers'], 'dir' => ['directory_listing', 'bi-list-stars', 'Directory'],
         'card' => ['menu_pdf', 'bi-file-earmark-pdf', 'Menu Card PDF'], 'post' => ['social_post', 'bi-instagram', 'Instagram Post'], 'poster' => ['poster_maker', 'bi-image', 'Offer Poster'],
         'tent' => ['festival_standees', 'bi-stars', 'Festival Table Tents']];
$on = array_filter($tabs, fn($t) => planHasFeature($tidp, $t[0]));
if (!$on) { echo clientUpgradeCard('mini_website'); require __DIR__ . '/_footer.php'; exit; }
$first = array_key_first($on);
$dishes = db_all('SELECT id, name, price, discount_price, image FROM ' . tbl('items') . ' WHERE tenant_id = :t AND status = 1 ORDER BY (image IS NULL OR image = \'\'), name', [':t' => $tidp]);
foreach ($dishes as &$d) { $d['img'] = $d['image'] ? mediaUrl($d['image']) : ''; $d['p'] = (float)((float)$d['discount_price'] > 0 ? $d['discount_price'] : $d['price']); unset($d['image']); }
unset($d);
$brandsList = [];
if (planHasFeature($tidp, 'cloud_brands')) { foreach (bizBrands($tidp) as $b) { if ((int)$b['active']) $brandsList[] = ['code' => $b['code'], 'name' => $b['name']]; } }
$W = ['menu' => publicMenuUrl($tn['slug']), 'name' => $tn['restaurant_name'], 'logo' => $tn['logo'] ? mediaUrl($tn['logo']) : '', 'color' => $tn['primary_color'] ?: '#e63946',
      'city' => (string)$tn['city'], 'phone' => (string)($tn['whatsapp_no'] ?: $tn['mobile']), 'slug' => $tn['slug'], 'dishes' => $dishes, 'brands' => $brandsList, 'print' => BASE_URL . '/r/print.php?slug=' . rawurlencode($tn['slug']),
      'dir' => BASE_URL . '/restaurants'];
?>
<style>.ws-pane .form-label{font-size:.82rem;margin-bottom:2px}.gal-img{width:110px;height:84px;object-fit:cover;border-radius:8px}.hrs td{padding:3px 6px}
canvas.mk{width:100%;max-width:420px;border-radius:12px;box-shadow:0 6px 24px rgba(0,0,0,.15);background:#eee}.dns td{font-family:monospace;font-size:.85rem;word-break:break-all}</style>
<ul class="nav nav-pills flex-wrap gap-1 mb-3" id="wsTabs">
  <?php foreach ($on as $k => $t): ?><li class="nav-item"><a class="nav-link <?= $k === $first ? 'active' : '' ?>" href="#" data-tab="<?= $k ?>"><i class="bi <?= $t[1] ?>"></i> <?= e($t[2]) ?></a></li><?php endforeach; ?>
</ul>

<!-- WEBSITE -->
<div class="ws-pane d-none" id="p-site">
  <div class="alert alert-light border small d-flex flex-wrap gap-2 align-items-center"><i class="bi bi-globe2"></i> Your restaurant website: <a id="siteLink" target="_blank" href="#"></a>
    <button class="btn btn-sm btn-outline-secondary ms-auto" onclick="navigator.clipboard.writeText(document.getElementById('siteLink').href);AK.toast('success','Link copied')"><i class="bi bi-clipboard"></i> Copy</button></div>
  <div class="row g-3">
    <div class="col-lg-7"><div class="card border-0 shadow-sm"><div class="card-body">
      <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" id="sOn"><label class="form-check-label" for="sOn">Website is ON</label></div>
      <label class="form-label">Tagline (one line)</label><input id="sTag" class="form-control form-control-sm mb-2" maxlength="160" placeholder="e.g. Dwarka's favourite family restaurant since 2010">
      <label class="form-label">About us</label><textarea id="sAbout" class="form-control form-control-sm mb-2" rows="5" maxlength="3000" placeholder="Your story, speciality dishes, seating, parking…"></textarea>
      <div class="row g-2"><div class="col-md-6"><label class="form-label">Cuisine (comma separated)</label><input id="sCui" class="form-control form-control-sm" placeholder="Gujarati, Punjabi, Chinese"></div>
        <div class="col-md-3"><label class="form-label">Price level</label><select id="sPrice" class="form-select form-select-sm"><option value="">—</option><option>₹</option><option>₹₹</option><option>₹₹₹</option><option>₹₹₹₹</option></select></div>
        <div class="col-md-3"><label class="form-label">E-mail</label><input id="sMail" type="email" class="form-control form-control-sm"></div>
        <div class="col-md-6"><label class="form-label">Map location (lat, long)</label><div class="input-group input-group-sm"><input id="sLat" class="form-control" placeholder="22.2394"><input id="sLng" class="form-control" placeholder="68.9678"><button class="btn btn-outline-secondary" type="button" onclick="WS.gps()" title="Use this device's location"><i class="bi bi-crosshair"></i></button></div></div></div>
      <h6 class="mt-3">Opening hours</h6><table class="hrs mb-2"><tbody id="sHours"></tbody></table>
      <button class="btn btn-primary btn-sm" onclick="WS.saveSite()">Save website</button>
    </div></div></div>
    <div class="col-lg-5"><div class="card border-0 shadow-sm mb-3"><div class="card-body">
      <h6>Cover photo</h6><img id="heroImg" class="w-100 rounded mb-2 d-none" style="max-height:180px;object-fit:cover"><input type="file" id="heroFile" accept="image/*" class="form-control form-control-sm" onchange="WS.hero()">
    </div></div>
    <div class="card border-0 shadow-sm"><div class="card-body">
      <div class="d-flex mb-2"><h6 class="mb-0">Gallery</h6><label class="btn btn-sm btn-outline-primary ms-auto mb-0"><i class="bi bi-plus"></i> Add photos<input type="file" id="galFile" accept="image/*" multiple hidden onchange="WS.galAdd()"></label></div>
      <div id="gal" class="d-flex flex-wrap gap-2"></div>
    </div></div></div>
  </div>
</div>

<!-- DOMAIN -->
<div class="ws-pane d-none" id="p-domain">
  <div class="card border-0 shadow-sm"><div class="card-body">
    <p class="small text-muted mb-2">Use your own address (like <b>www.myrestaurant.com</b>) for your website. Buy a domain from GoDaddy / Hostinger etc., then add the 2 records below in its DNS settings.</p>
    <div class="input-group input-group-sm mb-3" style="max-width:520px"><input id="dName" class="form-control" placeholder="www.myrestaurant.com"><button class="btn btn-primary" onclick="WS.domSave()">Save</button></div>
    <div id="dBox"></div>
  </div></div>
</div>

<!-- GOOGLE -->
<div class="ws-pane d-none" id="p-google">
  <div class="alert alert-light border small">Google does not let apps change your Google Business Profile automatically without their approval, so here is everything ready to copy-paste into <a href="https://business.google.com/" target="_blank" rel="noopener">business.google.com</a>. Your menu page and website already tell Google your hours, location, menu and prices (structured data).</div>
  <div class="row g-3">
    <div class="col-lg-6"><div class="card border-0 shadow-sm"><div class="card-body">
      <h6>Checklist</h6><div id="gChecks" class="small mb-3"></div>
      <h6>Links to add on Google</h6>
      <div class="small mb-1">Menu link</div><div class="input-group input-group-sm mb-2"><input id="gMenu" class="form-control" readonly><button class="btn btn-outline-secondary" onclick="WS.copy('gMenu')"><i class="bi bi-clipboard"></i></button></div>
      <div class="small mb-1">Website / order link</div><div class="input-group input-group-sm mb-2"><input id="gSite" class="form-control" readonly><button class="btn btn-outline-secondary" onclick="WS.copy('gSite')"><i class="bi bi-clipboard"></i></button></div>
      <a class="btn btn-sm btn-outline-secondary" id="gCsv" href="#"><i class="bi bi-filetype-csv"></i> Menu items CSV (for Google menu editor)</a>
    </div></div></div>
    <div class="col-lg-6"><div class="card border-0 shadow-sm"><div class="card-body">
      <div class="d-flex mb-1"><h6 class="mb-0">Business description</h6><button class="btn btn-sm btn-outline-primary ms-auto" onclick="WS.google(1)"><i class="bi bi-stars"></i> Write with AI</button></div>
      <textarea id="gDesc" class="form-control form-control-sm mb-1" rows="5"></textarea><button class="btn btn-sm btn-outline-secondary mb-3" onclick="WS.copy('gDesc')"><i class="bi bi-clipboard"></i> Copy</button>
      <h6>Opening hours</h6><textarea id="gHours" class="form-control form-control-sm" rows="7" readonly></textarea>
    </div></div></div>
  </div>
</div>

<!-- SOCIAL & WIFI -->
<div class="ws-pane d-none" id="p-social">
  <div class="card border-0 shadow-sm"><div class="card-body" style="max-width:720px">
    <div class="row g-2">
      <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="soOn"><label class="form-check-label" for="soOn">Show social buttons on the menu</label></div></div>
      <div class="col-md-6"><label class="form-label">Instagram link</label><input id="soIg" class="form-control form-control-sm" placeholder="https://instagram.com/…"></div>
      <div class="col-md-6"><label class="form-label">Facebook link</label><input id="soFb" class="form-control form-control-sm"></div>
      <div class="col-md-6"><label class="form-label">YouTube link</label><input id="soYt" class="form-control form-control-sm"></div>
      <div class="col-md-6"><label class="form-label">Google review link</label><input id="soGr" class="form-control form-control-sm"></div>
      <div class="col-md-12"><label class="form-label">Google Maps link</label><input id="soMp" class="form-control form-control-sm"></div>
      <div class="col-12 mt-3"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="wfOn"><label class="form-check-label" for="wfOn">Show Wi-Fi password on the menu (guests tap to copy)</label></div></div>
      <div class="col-md-6"><label class="form-label">Wi-Fi name</label><input id="wfN" class="form-control form-control-sm" maxlength="64"></div>
      <div class="col-md-6"><label class="form-label">Wi-Fi password</label><input id="wfP" class="form-control form-control-sm" maxlength="64"></div>
      <div class="col-12 mt-3 d-none" id="vcRow"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="vcOn"><label class="form-check-label" for="vcOn">🎤 Voice ordering button on the menu (guests speak their order)</label></div></div>
    </div>
    <button class="btn btn-primary btn-sm mt-3" onclick="WS.saveSocial()">Save</button>
  </div></div>
</div>

<!-- EVENTS -->
<div class="ws-pane d-none" id="p-events">
  <div class="card border-0 shadow-sm"><div class="card-body">
    <div class="d-flex mb-2"><h6 class="mb-0">Events & announcements on your menu</h6><button class="btn btn-sm btn-primary ms-auto" onclick="WS.evForm()"><i class="bi bi-plus"></i> Add</button></div>
    <p class="small text-muted">Live music, Sunday buffet, new dish launch, festival offer… It shows as a banner at the top of your menu and on your website.</p>
    <div class="table-responsive"><table class="table align-middle mb-0"><thead class="table-light"><tr><th></th><th>Title</th><th>When</th><th>Shows from</th><th></th></tr></thead><tbody id="evRows"></tbody></table></div>
  </div></div>
</div>

<!-- DIRECTORY -->
<div class="ws-pane d-none" id="p-dir">
  <div class="card border-0 shadow-sm"><div class="card-body" style="max-width:640px">
    <p>Your restaurant is listed free on our public restaurant directory, so new customers in your city can find your menu on Google.</p>
    <p><a href="<?= e($W['dir']) ?>" target="_blank" rel="noopener"><?= e($W['dir']) ?></a><?php if ($tn['city']): ?> · <a href="<?= e($W['dir'] . '/' . trim(preg_replace('/[^a-z0-9]+/', '-', strtolower((string)$tn['city'])), '-')) ?>" target="_blank" rel="noopener"><?= e($tn['city']) ?> page</a><?php endif; ?></p>
    <div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="dirHide"><label class="form-check-label" for="dirHide">Hide my restaurant from the directory</label></div>
    <div class="small text-muted mt-2">Tip: fill the city in Settings so you appear on your city's page. Menus marked "do not index" in Design are never listed.</div>
  </div></div>
</div>

<!-- MENU CARD -->
<div class="ws-pane d-none" id="p-card">
  <div class="card border-0 shadow-sm"><div class="card-body" style="max-width:640px">
    <p>Print-ready menu card with your logo, prices, veg marks and a QR code to the live menu. Open it, choose size / columns / language, then press <b>Print → Save as PDF</b>.</p>
    <div class="row g-2 mb-3"><div class="col-4"><label class="form-label">Size</label><select id="mcSize" class="form-select form-select-sm"><option value="a4">A4</option><option value="a5">A5 (table)</option><option value="a3">A3 (wall)</option></select></div>
      <div class="col-4"><label class="form-label">Style</label><select id="mcStyle" class="form-select form-select-sm"><option value="classic">Classic</option><option value="modern">Modern</option><option value="dark">Dark</option></select></div>
      <div class="col-4"><label class="form-label">Language</label><select id="mcLang" class="form-select form-select-sm"><option value="en">English</option><option value="gu">ગુજરાતી</option><option value="both">Both</option></select></div>
      <?php if ($brandsList): ?><div class="col-6"><label class="form-label">Brand</label><select id="mcBrand" class="form-select form-select-sm"><option value="">Main restaurant</option><?php foreach ($brandsList as $b): ?><option value="<?= e($b['code']) ?>"><?= e($b['name']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
      <div class="col-6 d-flex align-items-end"><div class="form-check"><input class="form-check-input" type="checkbox" id="mcPh"><label class="form-check-label" for="mcPh">With dish photos</label></div></div></div>
    <button class="btn btn-primary" onclick="WS.card()"><i class="bi bi-file-earmark-pdf"></i> Open menu card</button>
  </div></div>
</div>

<!-- INSTAGRAM POST -->
<div class="ws-pane d-none" id="p-post">
  <div class="row g-3">
    <div class="col-lg-5"><div class="card border-0 shadow-sm"><div class="card-body">
      <label class="form-label">Dish</label><select id="ipDish" class="form-select form-select-sm mb-2"></select>
      <label class="form-label">Or your own photo</label><input type="file" id="ipFile" accept="image/*" class="form-control form-control-sm mb-2">
      <div class="row g-2 mb-2"><div class="col-6"><label class="form-label">Layout</label><select id="ipLay" class="form-select form-select-sm"><option value="bottom">Name at bottom</option><option value="frame">Coloured frame</option><option value="split">Split card</option></select></div>
        <div class="col-6"><label class="form-label">Colour</label><input type="color" id="ipCol" class="form-control form-control-sm form-control-color w-100"></div>
        <div class="col-12"><label class="form-label">Top line</label><input id="ipTop" class="form-control form-control-sm" maxlength="40" placeholder="e.g. TODAY'S SPECIAL"></div>
        <div class="col-6"><div class="form-check"><input class="form-check-input" type="checkbox" id="ipPrice" checked><label class="form-check-label" for="ipPrice">Show price</label></div></div>
        <div class="col-6"><div class="form-check"><input class="form-check-input" type="checkbox" id="ipSq" checked><label class="form-check-label" for="ipSq">Square (post) · off = story</label></div></div></div>
      <hr><div class="row g-2"><div class="col-6"><label class="form-label">Caption language</label><select id="ipLang" class="form-select form-select-sm"><option value="en">English</option><option value="gu">ગુજરાતી</option><option value="hi">हिन्दी</option></select></div>
        <div class="col-6"><label class="form-label">Tone</label><select id="ipTone" class="form-select form-select-sm"><option value="fun">Fun</option><option value="premium">Premium</option><option value="offer">Offer</option></select></div></div>
      <button class="btn btn-sm btn-outline-primary mt-2" onclick="WS.caption()"><i class="bi bi-stars"></i> Write caption</button>
      <textarea id="ipCap" class="form-control form-control-sm mt-2" rows="6"></textarea>
      <div class="d-flex gap-2 mt-2"><button class="btn btn-sm btn-outline-secondary" onclick="WS.copy('ipCap')"><i class="bi bi-clipboard"></i> Copy caption</button><button class="btn btn-sm btn-success" onclick="WS.dl('ipCanvas','post')"><i class="bi bi-download"></i> Download image</button></div>
    </div></div></div>
    <div class="col-lg-7 text-center"><canvas id="ipCanvas" class="mk" width="1080" height="1080"></canvas><div class="small text-muted mt-1">Post it on Instagram / Facebook / WhatsApp.</div></div>
  </div>
</div>

<!-- POSTER -->
<div class="ws-pane d-none" id="p-poster">
  <div class="row g-3">
    <div class="col-lg-5"><div class="card border-0 shadow-sm"><div class="card-body">
      <div class="row g-2">
        <div class="col-6"><label class="form-label">Occasion</label><select id="poOcc" class="form-select form-select-sm"><option value="">Special offer</option><option>Diwali</option><option>Navratri</option><option>Uttarayan</option><option>Holi</option><option>Raksha Bandhan</option><option>Janmashtami</option><option>Independence Day</option><option>Christmas</option><option>New Year</option><option>Weekend</option><option>Monsoon</option></select></div>
        <div class="col-6"><label class="form-label">Size</label><select id="poSize" class="form-select form-select-sm"><option value="story">WhatsApp status / story</option><option value="sq">Square post</option></select></div>
        <div class="col-12"><label class="form-label">Offer</label><input id="poOffer" class="form-control form-control-sm" maxlength="120" placeholder="e.g. Flat 20% off on all pizzas"></div>
        <div class="col-6"><label class="form-label">Text language</label><select id="poLang" class="form-select form-select-sm"><option value="en">English</option><option value="gu">ગુજરાતી</option><option value="hi">हिन्दी</option></select></div>
        <div class="col-6 d-flex align-items-end"><button class="btn btn-sm btn-outline-primary w-100" onclick="WS.posterAi()"><i class="bi bi-stars"></i> Write text</button></div>
        <div class="col-12"><label class="form-label">Headline</label><input id="poH" class="form-control form-control-sm" maxlength="40" value="Special Offer!"></div>
        <div class="col-12"><label class="form-label">Sub-line</label><input id="poS" class="form-control form-control-sm" maxlength="80"></div>
        <div class="col-6"><label class="form-label">Button text</label><input id="poC" class="form-control form-control-sm" maxlength="40" value="Order now"></div>
        <div class="col-6"><label class="form-label">Valid till</label><input id="poV" class="form-control form-control-sm" maxlength="40" placeholder="e.g. 31 Dec"></div>
        <div class="col-6"><label class="form-label">Dish photo</label><select id="poDish" class="form-select form-select-sm"></select></div>
        <div class="col-3"><label class="form-label">Colour 1</label><input type="color" id="poC1" class="form-control form-control-sm form-control-color w-100"></div>
        <div class="col-3"><label class="form-label">Colour 2</label><input type="color" id="poC2" class="form-control form-control-sm form-control-color w-100" value="#1d3557"></div>
        <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" id="poQr" checked><label class="form-check-label" for="poQr">QR code to my menu</label></div></div>
      </div>
      <button class="btn btn-success btn-sm mt-3" onclick="WS.dl('poCanvas','poster')"><i class="bi bi-download"></i> Download poster</button>
    </div></div></div>
    <div class="col-lg-7 text-center"><canvas id="poCanvas" class="mk" width="1080" height="1920" style="max-width:300px"></canvas></div>
  </div>
</div>

<!-- TABLE TENTS -->
<div class="ws-pane d-none" id="p-tent">
  <div class="card border-0 shadow-sm"><div class="card-body" style="max-width:640px">
    <p>Festival table tents with your QR code: <b>Diwali diyas, Uttarayan kites, Holi colours, Navratri garba, Christmas, Independence Day</b> — plus all regular designs.</p>
    <a class="btn btn-primary" href="<?= e(BASE_URL) ?>/client/standees.php#festival"><i class="bi bi-stars"></i> Open festival designs</a>
  </div></div>
</div>
<?php
$wsJson = json_encode($W, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$pageScript = '<script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.min.js"></script><script>window.WSD=' . $wsJson . ';</script>' . <<<'JS'
<script>
(function(){
const B=AK.base, API=B+'/api/site.php?action=', D=window.WSD;
const esc=s=>(s==null?'':String(s)).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const money=n=>'₹'+Number(n||0).toLocaleString('en-IN',{maximumFractionDigits:2});
const $=id=>document.getElementById(id);
const ok=r=>{ if(r&&r.status==='success') return true; AK.toast('error',(r&&r.message)||'Error'); return false; };
const done=r=>{ if(ok(r)){ AK.toast('success',r.message||'Saved'); return true; } return false; };
let SITE=null;
function img(src){ return new Promise(res=>{ if(!src) return res(null); const i=new Image(); i.onload=()=>res(i); i.onerror=()=>res(null); i.src=src; }); }
function cover(ctx,im,x,y,w,h){ const r=Math.max(w/im.width,h/im.height), iw=im.width*r, ih=im.height*r; ctx.save(); ctx.beginPath(); ctx.rect(x,y,w,h); ctx.clip(); ctx.drawImage(im,x+(w-iw)/2,y+(h-ih)/2,iw,ih); ctx.restore(); }
function rr(ctx,x,y,w,h,r){ ctx.beginPath(); ctx.moveTo(x+r,y); ctx.arcTo(x+w,y,x+w,y+h,r); ctx.arcTo(x+w,y+h,x,y+h,r); ctx.arcTo(x,y+h,x,y,r); ctx.arcTo(x,y,x+w,y,r); ctx.closePath(); }
function fit(ctx,text,maxW,size,weight,min){ let s=size; do{ ctx.font=weight+' '+s+'px "Noto Sans Gujarati","Poppins",system-ui,sans-serif'; if(ctx.measureText(text).width<=maxW) break; s-=2; } while(s>(min||20)); return s; }
function wrap(ctx,text,maxW){ const words=String(text).split(/\s+/); const lines=[]; let cur=''; words.forEach(w=>{ const t=cur?cur+' '+w:w; if(ctx.measureText(t).width>maxW&&cur){ lines.push(cur); cur=w; } else cur=t; }); if(cur) lines.push(cur); return lines; }
const DAYS={mon:'Mon',tue:'Tue',wed:'Wed',thu:'Thu',fri:'Fri',sat:'Sat',sun:'Sun'};

const WS=window.WS={
  copy(id){ const el=$(id); navigator.clipboard.writeText(el.value||el.textContent||''); AK.toast('success','Copied'); },
  // ---------- website
  site(){ return AK.get(API+'site_get').then(r=>{ if(!ok(r)) return; SITE=r.data; const c=r.data.cfg;
    $('siteLink').href=r.data.site_url; $('siteLink').textContent=r.data.site_url;
    $('sOn').checked=c.site_on==='1'; $('sTag').value=c.site_tagline; $('sAbout').value=c.site_about; $('sCui').value=c.site_cuisine; $('sPrice').value=c.site_price; $('sMail').value=c.site_email; $('sLat').value=c.site_lat; $('sLng').value=c.site_lng;
    $('sHours').innerHTML=r.data.hours.map(h=>`<tr data-d="${h.day}"><td class="small fw-semibold">${h.label}</td><td><input type="time" class="form-control form-control-sm h-o" value="${esc(h.open)}"></td><td><input type="time" class="form-control form-control-sm h-c" value="${esc(h.close)}"></td>
      <td><div class="form-check"><input type="checkbox" class="form-check-input h-x" ${h.closed?'checked':''}><label class="form-check-label small">Closed</label></div></td></tr>`).join('')+'<tr><td></td><td colspan="3"><a href="#" class="small" onclick="WS.copyMon();return false">Copy Monday to all days</a></td></tr>';
    if(r.data.hero_url){ $('heroImg').src=r.data.hero_url; $('heroImg').classList.remove('d-none'); }
    $('gal').innerHTML=r.data.gallery.map(g=>`<div class="position-relative"><img src="${esc(g.url)}" class="gal-img"><button class="btn btn-sm btn-danger position-absolute top-0 end-0 py-0 px-1" onclick="WS.galDel(${g.id})">✕</button></div>`).join('')||'<span class="small text-muted">No photos yet.</span>';
    // social tab
    const t=r.data.tenant; $('soIg').value=t.instagram_url||''; $('soFb').value=t.facebook_url||''; $('soGr').value=t.google_review_url||''; $('soMp').value=t.maps_url||''; $('soYt').value=c.youtube_url;
    $('soOn').checked=c.social_on==='1'; $('wfOn').checked=c.wifi_on==='1'; $('wfN').value=c.wifi_name; $('wfP').value=c.wifi_pass; $('dirHide').checked=c.dir_hide==='1';
  }); },
  copyMon(){ const m=document.querySelector('#sHours tr[data-d="mon"]'); document.querySelectorAll('#sHours tr[data-d]').forEach(tr=>{ tr.querySelector('.h-o').value=m.querySelector('.h-o').value; tr.querySelector('.h-c').value=m.querySelector('.h-c').value; tr.querySelector('.h-x').checked=m.querySelector('.h-x').checked; }); },
  gps(){ if(!navigator.geolocation) return AK.toast('error','Location not available'); navigator.geolocation.getCurrentPosition(p=>{ $('sLat').value=p.coords.latitude.toFixed(6); $('sLng').value=p.coords.longitude.toFixed(6); },()=>AK.toast('error','Allow location, or type it from Google Maps')); },
  saveSite(){ const hours={}; document.querySelectorAll('#sHours tr[data-d]').forEach(tr=>hours[tr.dataset.d]={open:tr.querySelector('.h-o').value,close:tr.querySelector('.h-c').value,closed:tr.querySelector('.h-x').checked});
    AK.post(API+'site_save',{site_on:$('sOn').checked?1:0,tagline:$('sTag').value,about:$('sAbout').value,cuisine:$('sCui').value,price:$('sPrice').value,email:$('sMail').value,lat:$('sLat').value,lng:$('sLng').value,hours:JSON.stringify(hours)}).then(done); },
  hero(){ const f=$('heroFile').files[0]; if(!f) return; const fd=new FormData(); fd.append('photo',f); AK.post(API+'hero_upload',fd).then(r=>{ if(done(r)){ $('heroImg').src=r.data.url; $('heroImg').classList.remove('d-none'); } }); },
  galAdd(){ const files=[...$('galFile').files]; let p=Promise.resolve(); files.forEach(f=>{ p=p.then(()=>{ const fd=new FormData(); fd.append('photo',f); return AK.post(API+'gallery_add',fd).then(ok); }); }); p.then(()=>{ $('galFile').value=''; WS.site(); }); },
  galDel(id){ AK.post(API+'gallery_delete',{id}).then(r=>{ done(r); WS.site(); }); },
  // ---------- domain
  dom(){ AK.get(API+'domain_get').then(r=>{ if(!ok(r)) return; WS.domDraw(r.data.domain,r.data.host,r.data.ip); }); },
  domDraw(d,host,ip){ if(!d){ $('dBox').innerHTML='<p class="small text-muted mb-0">No domain added yet.</p>'; return; } $('dName').value=d.domain;
    const st={pending:['warning text-dark','Waiting for DNS'],verified:['info text-dark','DNS OK — going live soon'],active:['success','LIVE'],failed:['danger','Problem']}[d.status]||['secondary',d.status];
    const isWww=d.domain.startsWith('www.');
    $('dBox').innerHTML=`<p>Status: <span class="badge bg-${st[0]}">${st[1]}</span> ${d.check_note?'<span class="small text-muted">'+esc(d.check_note)+'</span>':''}</p>
      <table class="table table-sm dns" style="max-width:760px"><thead class="table-light"><tr><th>Type</th><th>Name / Host</th><th>Value / Points to</th></tr></thead><tbody>
      <tr><td>TXT</td><td>_akmenu${isWww?'.www':''}</td><td>akmenu=${esc(d.verify_token)}</td></tr>
      ${isWww?`<tr><td>CNAME</td><td>www</td><td>${esc(host)}</td></tr>`:`<tr><td>A</td><td>@</td><td>${esc(ip||'(ask support for the server IP)')}</td></tr>`}</tbody></table>
      <div class="small text-muted mb-2">Tip: www.yourdomain.com is easiest (CNAME). DNS changes take 15 minutes to a few hours.</div>
      <button class="btn btn-sm btn-primary" onclick="WS.domCheck()"><i class="bi bi-arrow-repeat"></i> Check now</button> <button class="btn btn-sm btn-outline-danger" onclick="WS.domDel()">Remove</button>
      ${d.status==='active'?`<a class="btn btn-sm btn-success ms-1" target="_blank" href="https://${esc(d.domain)}">Open https://${esc(d.domain)}</a>`:''}`; },
  domSave(){ AK.post(API+'domain_save',{domain:$('dName').value}).then(r=>{ if(done(r)) WS.dom(); }); },
  domCheck(){ AK.post(API+'domain_check',{}).then(r=>{ if(ok(r)){ AK.toast(r.data.check.ok?'success':'warning',r.message); WS.dom(); } }); },
  domDel(){ AK.confirm('Remove this domain?').then(y=>{ if(y) AK.post(API+'domain_remove',{}).then(r=>{ done(r); $('dName').value=''; WS.dom(); }); }); },
  // ---------- google
  google(ai){ if(ai) AK.toast('info','Writing…'); AK.get(API+'google_kit'+(ai?'&ai=1':'')).then(r=>{ if(!ok(r)) return; const d=r.data;
    $('gChecks').innerHTML=d.checks.map(c=>`<div>${c.ok?'✅':'⬜'} ${esc(c.text)}</div>`).join(''); $('gMenu').value=d.menu_url; $('gSite').value=d.site_url; $('gDesc').value=d.description; $('gHours').value=d.hours; $('gCsv').href=API+'google_items_csv'; }); },
  // ---------- social
  saveSocial(){ AK.post(API+'social_save',{instagram_url:$('soIg').value,facebook_url:$('soFb').value,google_review_url:$('soGr').value,maps_url:$('soMp').value,youtube_url:$('soYt').value,social_on:$('soOn').checked?1:0,wifi_on:$('wfOn').checked?1:0,wifi_name:$('wfN').value,wifi_pass:$('wfP').value,voice_on:$('vcOn').checked?1:0}).then(done); },
  // ---------- events
  evs(){ AK.get(API+'events').then(r=>{ if(!ok(r)) return; WS._ev=r.data.rows;
    $('evRows').innerHTML=r.data.rows.map(e=>`<tr class="${e.past||!+e.active?'text-muted':''}"><td>${e.image_url?`<img src="${esc(e.image_url)}" style="width:54px;height:40px;object-fit:cover;border-radius:6px">`:''}</td><td><b>${esc(e.title)}</b>${+e.active?'':' <span class="badge bg-secondary">off</span>'}${e.past?' <span class="badge bg-light text-dark">over</span>':''}<div class="small text-muted">${esc(e.details||'')}</div></td>
      <td class="small">${esc(e.when)}</td><td class="small">${+e.show_days?e.show_days+' days before':'same day'}</td><td class="text-end text-nowrap"><button class="btn btn-sm btn-outline-primary" onclick="WS.evForm(${e.id})"><i class="bi bi-pencil"></i></button> <button class="btn btn-sm btn-outline-danger" onclick="WS.evDel(${e.id})"><i class="bi bi-trash"></i></button></td></tr>`).join('')||'<tr><td colspan="5" class="small text-muted">Nothing yet.</td></tr>'; }); },
  evForm(id){ const e=(WS._ev||[]).find(x=>+x.id===+id)||{active:1,show_days:7,event_date:new Date().toISOString().slice(0,10)};
    Swal.fire({title:id?'Edit':'New event / offer',width:560,showCancelButton:true,confirmButtonText:'Save',html:`<div class="text-start">
      <label class="form-label">Title *</label><input id="eT" class="form-control form-control-sm mb-2" maxlength="160" value="${esc(e.title||'')}" placeholder="🎸 Live music night">
      <label class="form-label">Details</label><textarea id="eDt" class="form-control form-control-sm mb-2" rows="2" maxlength="500">${esc(e.details||'')}</textarea>
      <div class="row g-2"><div class="col-4"><label class="form-label">Date *</label><input id="eD" type="date" class="form-control form-control-sm" value="${esc(e.event_date)}"></div><div class="col-4"><label class="form-label">Till (optional)</label><input id="eE" type="date" class="form-control form-control-sm" value="${esc(e.end_date||'')}"></div>
      <div class="col-4"><label class="form-label">Time</label><input id="eS" type="time" class="form-control form-control-sm" value="${esc((e.start_time||'').slice(0,5))}"></div>
      <div class="col-6"><label class="form-label">Show on menu from (days before)</label><input id="eSd" type="number" min="0" max="60" class="form-control form-control-sm" value="${e.show_days}"></div><div class="col-6"><label class="form-label">Photo</label><input id="eI" type="file" accept="image/*" class="form-control form-control-sm"></div></div>
      <div class="form-check mt-2"><input type="checkbox" class="form-check-input" id="eA" ${+e.active?'checked':''}><label class="form-check-label" for="eA">Active</label></div></div>`,
      preConfirm(){ const fd=new FormData(); fd.append('id',id||0); fd.append('title',$('eT').value); fd.append('details',$('eDt').value); fd.append('event_date',$('eD').value); fd.append('end_date',$('eE').value); fd.append('start_time',$('eS').value); fd.append('show_days',$('eSd').value); fd.append('active',$('eA').checked?1:0); if($('eI').files[0]) fd.append('image',$('eI').files[0]);
        return AK.post(API+'event_save',fd).then(r=>{ if(!ok(r)){ Swal.showValidationMessage((r&&r.message)||'Error'); return false; } AK.toast('success',r.message); WS.evs(); }); }}); },
  evDel(id){ AK.confirm('Delete this?').then(y=>{ if(y) AK.post(API+'event_delete',{id}).then(r=>{ done(r); WS.evs(); }); }); },
  // ---------- menu card
  card(){ const b=$('mcBrand'); window.open(D.print+'&size='+$('mcSize').value+'&style='+$('mcStyle').value+'&lang='+$('mcLang').value+'&photos='+($('mcPh').checked?1:0)+(b&&b.value?'&brand='+encodeURIComponent(b.value):''),'_blank'); },
  // ---------- instagram
  async post(){ const c=$('ipCanvas'), sq=$('ipSq').checked; c.width=1080; c.height=sq?1080:1920; const ctx=c.getContext('2d'), W=c.width, H=c.height, col=$('ipCol').value;
    const dish=D.dishes.find(d=>+d.id===+$('ipDish').value); const f=$('ipFile').files[0];
    const photo=await img(f?URL.createObjectURL(f):(dish&&dish.img)); const logo=await img(D.logo);
    const lay=$('ipLay').value; ctx.fillStyle='#fff'; ctx.fillRect(0,0,W,H);
    const name=dish?dish.name:D.name, price=dish&&$('ipPrice').checked?money(dish.p):'', top=$('ipTop').value.trim();
    if(lay==='frame'){ ctx.fillStyle=col; ctx.fillRect(0,0,W,H); const m=60; if(photo) cover(ctx,photo,m,m+90,W-2*m,H-2*m-300); else { ctx.fillStyle='#ffffff33'; ctx.fillRect(m,m+90,W-2*m,H-2*m-300); }
      ctx.fillStyle='#fff'; ctx.textAlign='center'; if(top){ fit(ctx,top.toUpperCase(),W-160,56,'800'); ctx.fillText(top.toUpperCase(),W/2,m+62); }
      fit(ctx,name,W-160,86,'800'); ctx.fillText(name,W/2,H-140); if(price){ ctx.font='700 56px Poppins,system-ui'; ctx.fillText(price,W/2,H-62); } }
    else if(lay==='split'){ const ph=H*0.68; if(photo) cover(ctx,photo,0,0,W,ph); ctx.fillStyle=col; ctx.fillRect(0,ph,W,H-ph); ctx.fillStyle='#fff'; ctx.textAlign='left';
      if(top){ ctx.font='800 40px Poppins,system-ui'; ctx.fillText(top.toUpperCase(),70,ph+80); } const s=fit(ctx,name,W-140-(price?260:0),84,'800'); ctx.fillText(name,70,ph+(top?170:140));
      if(price){ ctx.textAlign='right'; ctx.font='800 70px Poppins,system-ui'; ctx.fillText(price,W-70,ph+(top?170:140)); } }
    else { if(photo) cover(ctx,photo,0,0,W,H); const g=ctx.createLinearGradient(0,H*0.45,0,H); g.addColorStop(0,'rgba(0,0,0,0)'); g.addColorStop(1,'rgba(0,0,0,.85)'); ctx.fillStyle=g; ctx.fillRect(0,0,W,H);
      if(top){ ctx.font='800 42px Poppins,system-ui'; const tw=ctx.measureText(top.toUpperCase()).width+60; ctx.fillStyle=col; rr(ctx,60,60,tw,80,40); ctx.fill(); ctx.fillStyle='#fff'; ctx.textAlign='left'; ctx.fillText(top.toUpperCase(),90,115); }
      ctx.fillStyle='#fff'; ctx.textAlign='left'; fit(ctx,name,W-140,96,'800'); ctx.fillText(name,70,H-(price?190:120)); if(price){ ctx.fillStyle=col; ctx.font='800 70px Poppins,system-ui'; const pw=ctx.measureText(price).width+60; rr(ctx,70,H-160,pw,96,20); ctx.fill(); ctx.fillStyle='#fff'; ctx.fillText(price,100,H-88); } }
    // brand strip
    ctx.textAlign='right'; ctx.fillStyle=lay==='bottom'?'#fff':'#fff'; ctx.font='600 34px Poppins,system-ui'; const bx=W-60, by=lay==='split'?H-60:(lay==='frame'?H-20:100);
    if(lay!=='frame'){ if(logo){ ctx.save(); rr(ctx,bx-90,by-75,90,90,20); ctx.clip(); ctx.drawImage(logo,bx-90,by-75,90,90); ctx.restore(); ctx.fillText(D.name,bx-110,by-15); } else ctx.fillText(D.name,bx,by-15); } },
  caption(){ const dish=$('ipDish').value; if(!dish) return AK.toast('error','Choose a dish'); AK.toast('info','Writing…'); AK.post(API+'ai_caption',{item_id:dish,lang:$('ipLang').value,tone:$('ipTone').value}).then(r=>{ if(ok(r)) $('ipCap').value=r.data.caption; }); },
  dl(id,name){ const c=$(id); try{ const a=document.createElement('a'); a.download=D.slug+'-'+name+'.png'; a.href=c.toDataURL('image/png'); a.click(); }catch(e){ AK.toast('error','Could not save the image (photo from another site). Upload the photo instead.'); } },
  // ---------- poster
  posterAi(){ AK.toast('info','Writing…'); AK.post(API+'ai_poster_text',{occasion:$('poOcc').value,offer:$('poOffer').value,lang:$('poLang').value}).then(r=>{ if(!ok(r)) return; $('poH').value=r.data.headline; $('poS').value=r.data.sub; $('poC').value=r.data.cta; WS.poster(); }); },
  async poster(){ const c=$('poCanvas'), story=$('poSize').value==='story'; c.width=1080; c.height=story?1920:1080; c.style.maxWidth=story?'300px':'420px'; const ctx=c.getContext('2d'), W=c.width, H=c.height;
    const c1=$('poC1').value, c2=$('poC2').value, occ=$('poOcc').value;
    const g=ctx.createLinearGradient(0,0,W,H); g.addColorStop(0,c1); g.addColorStop(1,c2); ctx.fillStyle=g; ctx.fillRect(0,0,W,H);
    // festive pattern
    const EM={Diwali:'🪔✨',Navratri:'💃🥁',Uttarayan:'🪁☀️',Holi:'🎨💦','Raksha Bandhan':'🧵🎁',Janmashtami:'🦚🪈','Independence Day':'🇮🇳🎉',Christmas:'🎄⭐','New Year':'🎉🥂',Weekend:'🎉😋',Monsoon:'☔🌧️'}[occ]||'⭐🎉';
    ctx.globalAlpha=.18; ctx.font='70px system-ui'; ctx.textAlign='center'; let k=0; for(let y=60;y<H;y+=170){ for(let x=(k%2?150:60);x<W;x+=220){ ctx.fillText([...EM][(k+x)%[...EM].length],x,y); } k++; } ctx.globalAlpha=1;
    const dish=D.dishes.find(d=>+d.id===+$('poDish').value); const photo=await img(dish&&dish.img), logo=await img(D.logo);
    let y=story?150:90; ctx.fillStyle='#fff'; ctx.textAlign='center';
    if(logo){ ctx.save(); ctx.beginPath(); ctx.arc(W/2,y+50,60,0,Math.PI*2); ctx.fillStyle='#fff'; ctx.fill(); ctx.clip(); ctx.drawImage(logo,W/2-60,y-10,120,120); ctx.restore(); y+=150; }
    ctx.fillStyle='#fff'; fit(ctx,D.name,W-160,48,'700'); ctx.fillText(D.name,W/2,y); y+=story?140:95;
    const h=$('poH').value||'Special Offer!'; ctx.font='900 '+(story?120:96)+'px "Noto Sans Gujarati",Poppins,system-ui'; const hl=wrap(ctx,h,W-140); if(hl.length>2){ fit(ctx,h,W-140,story?90:72,'900'); } wrap(ctx,h,W-140).slice(0,3).forEach(l=>{ ctx.fillText(l,W/2,y); y+=story?120:96; });
    ctx.font='600 '+(story?54:44)+'px "Noto Sans Gujarati",Poppins,system-ui'; wrap(ctx,$('poS').value||$('poOffer').value,W-160).slice(0,3).forEach(l=>{ ctx.fillText(l,W/2,y); y+=story?68:56; });
    if(photo){ const ph=story?620:330, pw=story?820:520; y+=20; ctx.save(); rr(ctx,(W-pw)/2,y,pw,ph,40); ctx.clip(); cover(ctx,photo,(W-pw)/2,y,pw,ph); ctx.restore(); ctx.lineWidth=10; ctx.strokeStyle='#fff'; rr(ctx,(W-pw)/2,y,pw,ph,40); ctx.stroke(); y+=ph+40; } else y+=30;
    const cta=$('poC').value; if(cta){ ctx.font='800 '+(story?56:46)+'px "Noto Sans Gujarati",Poppins,system-ui'; const cw=ctx.measureText(cta).width+100; ctx.fillStyle='#fff'; rr(ctx,(W-cw)/2,y,cw,story?110:90,55); ctx.fill(); ctx.fillStyle=c1; ctx.fillText(cta,W/2,y+(story?74:62)); y+=story?150:120; }
    const qrOn=$('poQr').checked&&window.qrcode; const foot=H-(story?90:50);
    if(qrOn){ const q=qrcode(0,'M'); q.addData(D.menu); q.make(); const n=q.getModuleCount(), s=story?230:170, cell=s/n, qx=W-s-70, qy=foot-s-10; ctx.fillStyle='#fff'; rr(ctx,qx-14,qy-14,s+28,s+28,18); ctx.fill(); ctx.fillStyle='#111';
      for(let r=0;r<n;r++) for(let cc=0;cc<n;cc++) if(q.isDark(r,cc)) ctx.fillRect(qx+cc*cell,qy+r*cell,Math.ceil(cell),Math.ceil(cell)); }
    ctx.fillStyle='#fff'; ctx.textAlign=qrOn?'left':'center'; ctx.font='600 '+(story?40:32)+'px Poppins,system-ui'; const tx=qrOn?70:W/2;
    const v=$('poV').value; if(v) { ctx.fillText('Valid till '+v,tx,foot-(story?110:80)); } if(D.phone) ctx.fillText('📞 '+D.phone,tx,foot-(story?55:40)); ctx.fillText(D.menu.replace(/^https?:\/\//,''),tx,foot); },
};
const LOAD={site:WS.site,domain:WS.dom,google:()=>WS.google(0),social:()=>{ AK.get(B+'/api/aitools.php?action=modern_get').then(r=>{ if(r&&r.status==='success'&&r.data.voice){ $('vcRow').classList.remove('d-none'); $('vcOn').checked=r.data.voice_on; } }); return SITE?null:WS.site(); },
  events:WS.evs,dir:()=>SITE?null:WS.site(),card:()=>{},post:()=>WS.post(),poster:()=>WS.poster(),tent:()=>{}};
// pickers
const opts=D.dishes.map(d=>`<option value="${d.id}">${esc(d.name)}${d.img?'':' (no photo)'}</option>`).join('');
$('ipDish').innerHTML=opts; $('poDish').innerHTML='<option value="">— no photo —</option>'+opts; $('ipCol').value=D.color; $('poC1').value=D.color;
['ipDish','ipLay','ipCol','ipPrice','ipSq','ipFile'].forEach(i=>$(i).addEventListener('change',()=>WS.post())); $('ipTop').addEventListener('input',()=>WS.post());
['poSize','poDish','poC1','poC2','poQr','poOcc'].forEach(i=>$(i).addEventListener('change',()=>WS.poster())); ['poH','poS','poC','poV','poOffer'].forEach(i=>$(i).addEventListener('input',()=>WS.poster()));
$('dirHide').addEventListener('change',()=>AK.post(API+'directory_save',{hide:$('dirHide').checked?1:0}).then(done));
function show(k){ document.querySelectorAll('.ws-pane').forEach(p=>p.classList.add('d-none')); $('p-'+k).classList.remove('d-none');
  document.querySelectorAll('#wsTabs .nav-link').forEach(a=>a.classList.toggle('active',a.dataset.tab===k)); LOAD[k]&&LOAD[k](); history.replaceState(null,'','#'+k); }
document.querySelectorAll('#wsTabs .nav-link').forEach(a=>a.addEventListener('click',e=>{ e.preventDefault(); show(a.dataset.tab); }));
const h=location.hash.slice(1), first=document.querySelector('#wsTabs .nav-link').dataset.tab;
show(LOAD[h]&&document.querySelector('[data-tab="'+h+'"]')?h:first);
})();
</script>
JS;
require __DIR__ . '/_footer.php';
