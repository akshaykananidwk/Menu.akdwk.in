<?php
/**
 * Public "rate your order" page — /r/review.php?t={tracking token}.
 * Sent on WhatsApp after an order (Review Booster). Happy guests are taken
 * to the restaurant's Google review page; unhappy ones write to the owner.
 */
require_once dirname(__DIR__) . '/config/config.php';
$tok = preg_replace('/[^a-f0-9]/', '', (string)($_GET['t'] ?? ''));
$m = $tok !== '' ? db_one('SELECT order_id, tenant_id FROM ' . tbl('order_meta') . ' WHERE track_token = :t', [':t' => $tok]) : null;
$t = $m ? db_one('SELECT * FROM ' . tbl('tenants') . ' WHERE id = :i', [':i' => $m['tenant_id']]) : null;
if (!$t) { http_response_code(404); echo '<!doctype html><meta charset="utf-8"><div style="font-family:system-ui;text-align:center;padding:60px"><h1>Link expired</h1></div>'; exit; }
$primary = $t['primary_color'] ?: '#e63946';
$logo = $t['logo'] ? mediaUrl($t['logo']) : '';
?><!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Rate your order — <?= e($t['restaurant_name']) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<style>
body{background:#f6f7fb;font-family:system-ui,-apple-system,'Segoe UI',sans-serif}
.wrap{max-width:460px;margin:0 auto;padding:18px}
.head{background:<?= e($primary) ?>;color:#fff;border-radius:18px;padding:18px;text-align:center}
.head img{width:56px;height:56px;border-radius:14px;object-fit:cover;background:#fff}
.stars{font-size:2.2rem;color:#f5a524;letter-spacing:6px;cursor:pointer;user-select:none}
.sm .stars{font-size:1.5rem;letter-spacing:3px}
.card{border:0;border-radius:16px;box-shadow:0 4px 18px rgba(20,24,36,.06)}
.btn-main{background:<?= e($primary) ?>;border:0;color:#fff;font-weight:700;border-radius:12px;padding:12px}
</style></head><body>
<div class="wrap">
  <div class="head mb-3">
    <?php if ($logo): ?><img src="<?= e($logo) ?>" alt=""><?php endif; ?>
    <h1 class="h5 fw-bold mt-2 mb-0"><?= e($t['restaurant_name']) ?></h1>
    <div class="small opacity-75" id="ordNo"></div>
  </div>
  <div id="box" class="card"><div class="card-body text-center py-4 text-muted">Loading…</div></div>
</div>
<script>
const B=<?= json_encode(BASE_URL) ?>, TOK=<?= json_encode($tok) ?>;
const esc=s=>String(s==null?'':s).replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
let overall=0; const dish={};
function starRow(key,val){ return `<div class="stars" data-k="${key}">`+[1,2,3,4,5].map(i=>`<i class="bi ${i<=val?'bi-star-fill':'bi-star'}" data-v="${i}"></i>`).join('')+'</div>'; }
function bindStars(){
  document.querySelectorAll('.stars').forEach(el=>el.onclick=e=>{
    const v=+(e.target.dataset.v||0); if(!v) return; const k=el.dataset.k;
    if(k==='all'){ overall=v; document.getElementById('lowBox').style.display=v<=3?'':'none'; } else { dish[k]=v; }
    el.outerHTML=starRow(k,v); bindStars();
  });
}
fetch(B+'/api/diner.php?action=order_items&t='+TOK).then(r=>r.json()).then(res=>{
  const box=document.getElementById('box');
  if(!res||res.status!=='success'){ box.innerHTML='<div class="card-body text-center py-4">This link has expired.</div>'; return; }
  const d=res.data; document.getElementById('ordNo').textContent='Order #'+d.order_no;
  const items=(d.items||[]).filter(i=>!d.rated.includes(+i.item_id));
  let h='<div class="card-body">';
  if(!d.feedback_done){ h+=`<div class="text-center"><div class="fw-semibold">How was your experience?</div>${starRow('all',0)}</div>
    <div id="lowBox" style="display:none"><textarea id="cmt" class="form-control mt-2" rows="3" placeholder="Sorry! Please tell us what went wrong — the owner will read this."></textarea></div><hr>`; }
  if(items.length){ h+='<div class="fw-semibold mb-2">Rate the dishes</div>'+items.map(i=>`<div class="sm d-flex justify-content-between align-items-center border-bottom py-2"><span>${esc(i.item_name)}</span>${starRow(i.item_id,0)}</div>`).join(''); }
  if(d.feedback_done && !items.length){ box.innerHTML='<div class="card-body text-center py-4">✅ You have already rated this order. Thank you!</div>'; return; }
  h+='<button class="btn btn-main w-100 mt-3" id="sendBtn">Submit</button></div>';
  box.innerHTML=h; bindStars();
  document.getElementById('sendBtn').onclick=()=>{
    const dishes=Object.keys(dish).map(k=>({item_id:+k,rating:dish[k]}));
    if(!overall && !dishes.length){ alert('Please tap the stars first.'); return; }
    const b=document.getElementById('sendBtn'); b.disabled=true; b.textContent='Sending…';
    fetch(B+'/api/diner.php?action=review',{method:'POST',headers:{'Content-Type':'application/json'},
      body:JSON.stringify({t:TOK,rating:overall,comment:(document.getElementById('cmt')||{}).value||'',dishes})}).then(r=>r.json()).then(r=>{
        if(!r||r.status!=='success'){ alert((r&&r.message)||'Please try again.'); b.disabled=false; b.textContent='Submit'; return; }
        const g=r.data.google_review_url;
        box.innerHTML='<div class="card-body text-center py-4"><div style="font-size:2.6rem">🙏</div><h2 class="h5 fw-bold">Thank you!</h2>'+
          (g?'<p class="text-muted">It would mean a lot if you shared this on Google too — it takes 20 seconds.</p><a class="btn btn-main w-100" href="'+esc(g)+'"><i class="bi bi-google"></i> Post a review on Google</a>'
            :(overall&&overall<=3?'<p class="text-muted mb-0">We are sorry. The owner has your message and will make it right.</p>':''))+'</div>';
      }).catch(()=>{ alert('Network error'); b.disabled=false; b.textContent='Submit'; });
  };
}).catch(()=>{ document.getElementById('box').innerHTML='<div class="card-body text-center py-4">Network error. Please reload.</div>'; });
</script>
</body></html>
