<?php
/**
 * Public order tracking — /r/track.php?t=<token>
 * Shows the order's progress (placed → accepted → preparing → ready/out for
 * delivery → delivered), the rider and their last live location. The token is
 * random (80 bits) and only given to the customer who placed the order.
 */
require_once dirname(__DIR__) . '/config/config.php';
header('X-Robots-Tag: noindex, nofollow');
$tok = preg_replace('/[^a-f0-9]/', '', (string)($_GET['t'] ?? ''));
$m = $tok !== '' ? db_one('SELECT * FROM ' . tbl('order_meta') . ' WHERE track_token = :t', [':t' => $tok]) : null;
$o = $m ? db_one('SELECT * FROM ' . tbl('orders') . ' WHERE id = :i', [':i' => $m['order_id']]) : null;
if (!$o) {
    http_response_code(404);
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Order not found</title>'
       . '<body style="font-family:system-ui;text-align:center;padding:60px 20px"><h2>Order not found</h2><p>This tracking link is invalid.</p></body>';
    exit;
}
$t = db_one('SELECT restaurant_name, slug, mobile, whatsapp_no, logo, primary_color, currency FROM ' . tbl('tenants') . ' WHERE id = :i', [':i' => $o['tenant_id']]) ?: [];
$items = db_all('SELECT item_name, variant_label, qty, total FROM ' . tbl('order_items') . ' WHERE order_id = :o ORDER BY id', [':o' => $o['id']]);
$primary = ($t['primary_color'] ?? '') ?: '#e63946';
$cur = ($t['currency'] ?? '') ?: '₹';
?>
<!doctype html><html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title>Track order #<?= e($o['order_no']) ?> · <?= e($t['restaurant_name'] ?? '') ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<style>
*{box-sizing:border-box}body{margin:0;font-family:system-ui,-apple-system,'Segoe UI',sans-serif;background:#f5f6f8;color:#1d2939}
.wrap{max-width:520px;margin:0 auto;padding:18px}
.hd{display:flex;align-items:center;gap:10px;margin-bottom:12px}.hd img{width:44px;height:44px;border-radius:10px;object-fit:cover}
.card{background:#fff;border-radius:18px;box-shadow:0 2px 10px rgba(16,24,40,.06);padding:18px;margin-bottom:14px}
.big{font-size:1.35rem;font-weight:800;margin:0 0 2px}
.steps{list-style:none;margin:14px 0 0;padding:0}
.steps li{display:flex;gap:12px;align-items:flex-start;padding:0 0 16px;position:relative;color:#98a2b3}
.steps li:before{content:'';position:absolute;left:13px;top:28px;bottom:0;width:2px;background:#eaecf0}
.steps li:last-child:before{display:none}
.steps .dot{width:28px;height:28px;border-radius:50%;background:#eaecf0;display:flex;align-items:center;justify-content:center;flex:none;color:#fff;z-index:1}
.steps li.on{color:#1d2939}.steps li.on .dot{background:<?= e($primary) ?>}
.steps li.now .dot{box-shadow:0 0 0 6px <?= e($primary) ?>33}
.row{display:flex;justify-content:space-between;padding:4px 0;font-size:.92rem}
.btn{display:inline-flex;align-items:center;gap:6px;padding:10px 14px;border-radius:12px;text-decoration:none;font-weight:600;border:1px solid #d0d5dd;color:#1d2939;background:#fff}
.btn.p{background:<?= e($primary) ?>;border-color:<?= e($primary) ?>;color:#fff}
.muted{color:#667085;font-size:.85rem}
</style></head><body><div class="wrap">
  <div class="hd"><?php if (!empty($t['logo'])): ?><img src="<?= e(BASE_URL . '/' . $t['logo']) ?>" alt=""><?php endif; ?>
    <div><b><?= e($t['restaurant_name'] ?? '') ?></b><div class="muted">Order #<?= e($o['order_no']) ?></div></div></div>
  <div class="card">
    <p class="big" id="headline">…</p>
    <div class="muted" id="sub"></div>
    <ul class="steps" id="steps"></ul>
    <div id="rider"></div>
  </div>
  <div class="card">
    <?php foreach ($items as $i): ?>
      <div class="row"><span><?= (int)$i['qty'] ?> × <?= e($i['item_name']) ?><?= $i['variant_label'] ? ' (' . e($i['variant_label']) . ')' : '' ?></span><span><?= e($cur . number_format((float)$i['total'], 2)) ?></span></div>
    <?php endforeach; ?>
    <div class="row" style="border-top:1px dashed #d0d5dd;margin-top:6px;padding-top:8px;font-weight:800"><span>Total</span><span><?= e($cur . number_format((float)$o['total'], 2)) ?></span></div>
    <?php if (!empty($m['address'])): ?><div class="muted" style="margin-top:6px"><i class="bi bi-geo-alt"></i> <?= e($m['address']) ?><?= $m['landmark'] ? ', ' . e($m['landmark']) : '' ?></div><?php endif; ?>
    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px">
      <?php if (!empty($t['mobile'])): ?><a class="btn" href="tel:<?= e($t['mobile']) ?>"><i class="bi bi-telephone"></i> Call restaurant</a><?php endif; ?>
      <a class="btn p" href="<?= e(publicMenuUrl($t['slug'] ?? '')) ?>"><i class="bi bi-arrow-repeat"></i> Order again</a>
    </div>
  </div>
  <div class="muted" style="text-align:center">Updates automatically · <?= e(getSetting('site_name', 'Krishna menu')) ?></div>
</div>
<script>
const TOK=<?= json_encode($tok) ?>, B=<?= json_encode(BASE_URL) ?>;
const esc=s=>(s==null?'':String(s)).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
function render(d){
  const o=d.order, ds=d.delivery_status||'', isDel=o.order_type==='delivery';
  const st=o.status;
  const rank={new:0,accepted:1,preparing:2,ready:3,served:3,completed:4,cancelled:-1};
  let r=rank[st]??0;
  if(isDel){ if(ds==='picked') r=Math.max(r,3); if(ds==='delivered') r=4; }
  const labels=isDel?['Order placed','Accepted','Being prepared','Out for delivery','Delivered']:['Order placed','Accepted','Being prepared','Ready'+(o.order_type==='takeaway'?' for pickup':''),'Completed'];
  const icons=['bi-receipt','bi-check2','bi-fire',isDel?'bi-scooter':'bi-bag-check','bi-emoji-smile'];
  if(st==='cancelled'){ document.getElementById('headline').textContent='Order cancelled'; document.getElementById('steps').innerHTML=''; document.getElementById('sub').textContent='Please contact the restaurant.'; return; }
  document.getElementById('headline').textContent=labels[r]+(r<4?'…':' ✓');
  document.getElementById('sub').textContent=d.scheduled_for?('Scheduled for '+new Date(d.scheduled_for.replace(' ','T')).toLocaleString('en-IN',{weekday:'short',hour:'numeric',minute:'2-digit'})):('Placed at '+new Date(o.created_at.replace(' ','T')).toLocaleTimeString('en-IN',{hour:'numeric',minute:'2-digit'}));
  document.getElementById('steps').innerHTML=labels.map((l,i)=>`<li class="${i<=r?'on':''} ${i===r?'now':''}"><span class="dot"><i class="bi ${icons[i]}"></i></span><span style="padding-top:4px">${l}</span></li>`).join('');
  let rh='';
  if(d.rider&&isDel&&ds!=='delivered'){
    rh=`<div style="background:#f9fafb;border-radius:12px;padding:12px;margin-top:4px"><b><i class="bi bi-scooter"></i> ${esc(d.rider.name)}</b> is delivering your order`+
      (d.rider.mobile?` <div style="margin-top:8px"><a class="btn" href="tel:${esc(d.rider.mobile)}"><i class="bi bi-telephone"></i> Call rider</a> `:'<div style="margin-top:8px">')+
      (d.rider_location?`<a class="btn" target="_blank" href="https://www.google.com/maps/search/?api=1&query=${d.rider_location.lat},${d.rider_location.lng}"><i class="bi bi-geo"></i> Rider on map</a>`:'')+`</div>`+
      (d.rider_location?`<div class="muted" style="margin-top:6px">Location updated ${d.rider_location.age_sec<60?'just now':Math.round(d.rider_location.age_sec/60)+' min ago'}</div>`:'')+`</div>`;
  }
  document.getElementById('rider').innerHTML=rh;
}
function poll(){ fetch(B+'/api/delivery.php?action=track&t='+TOK).then(r=>r.json()).then(res=>{ if(res&&res.status==='success') render(res.data); }).catch(()=>{}); }
poll(); setInterval(()=>{ if(!document.hidden) poll(); },15000);
</script>
</body></html>
