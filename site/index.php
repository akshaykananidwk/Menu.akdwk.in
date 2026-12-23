<?php
/**
 * Restaurant mini website (v1.21, feature 81) — /site/{slug}, or the
 * restaurant's own domain (82) when it is live (root index.php hands over).
 * About, popular dishes, gallery, events, timings, map, contact, social links.
 */
require_once dirname(__DIR__) . '/config/config.php';
checkMaintenance();

$t = $siteTenant ?? null;   // set by index.php for a custom domain
if (!$t) {
    $slug = (string)($_GET['slug'] ?? '');
    $t = $slug !== '' ? db_one('SELECT * FROM ' . tbl('tenants') . ' WHERE slug = :s', [':s' => $slug]) : null;
}
$tid = $t ? (int)$t['id'] : 0;
$cfg = $t ? siteConfig($tid) : [];
if (!$t || $t['status'] !== 'active' || ($t['expiry_date'] && $t['expiry_date'] < date('Y-m-d')) || !planHasFeature($tid, 'mini_website') || ($cfg['site_on'] ?? '1') !== '1') {
    http_response_code(404);
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><div style="font-family:system-ui;text-align:center;padding:60px"><h1>Page not found</h1><p>This restaurant website is not available.</p></div>';
    exit;
}

$name = $t['restaurant_name'];
$menuUrl = publicMenuUrl($t['slug']);
$color = preg_match('/^#[0-9a-f]{6}$/i', (string)$t['primary_color']) ? $t['primary_color'] : '#e63946';
$hero = $cfg['site_hero'] !== '' ? mediaUrl($cfg['site_hero']) : (!empty($t['cover_image']) ? mediaUrl($t['cover_image']) : (!empty($t['banner_image']) ? mediaUrl($t['banner_image']) : ''));
$logo = !empty($t['logo']) ? mediaUrl($t['logo']) : '';
$phone = substr(preg_replace('/\D/', '', (string)($t['mobile'] ?: $t['whatsapp_no'])), -10);
$wa = substr(preg_replace('/\D/', '', (string)($t['whatsapp_no'] ?: $t['mobile'])), -10);
$hours = siteHours($t, $cfg);
$todayKey = strtolower(date('D'));
$events = siteEventsNow($tid, 6);
$gallery = db_all('SELECT image, caption FROM ' . tbl('site_gallery') . ' WHERE tenant_id = :t ORDER BY sort_order, id LIMIT 30', [':t' => $tid]);
$menu = getTenantMenu($tid, false);
menuApplyFoodType($tid, $menu);
$popular = [];
foreach ($menu['categories'] as $c) { foreach ($c['items'] as $it) { if ($it['image'] && ((int)$it['is_bestseller'] || count($popular) < 4)) $popular[(int)$it['id']] = $it; } }
usort($popular, fn($a, $b) => (int)$b['is_bestseller'] <=> (int)$a['is_bestseller']);
$popular = array_slice($popular, 0, 8);
$rating = db_one('SELECT COUNT(*) c, AVG(rating) a FROM ' . tbl('feedback') . ' WHERE tenant_id = :t', [':t' => $tid]);
$reviews = db_all("SELECT customer_name, rating, comment FROM " . tbl('feedback') . " WHERE tenant_id = :t AND rating >= 4 AND comment IS NOT NULL AND CHAR_LENGTH(comment) >= 12 ORDER BY id DESC LIMIT 3", [':t' => $tid]);
$about = $cfg['site_about'] !== '' ? $cfg['site_about'] : $name . ($t['city'] ? ' in ' . $t['city'] : '') . ' — see our menu, timings and location.';
$desc = mb_substr(preg_replace('/\s+/', ' ', $about), 0, 155);
$mapSrc = ($cfg['site_lat'] !== '' && $cfg['site_lng'] !== '') ? 'https://maps.google.com/maps?q=' . rawurlencode($cfg['site_lat'] . ',' . $cfg['site_lng']) . '&z=16&output=embed'
        : (($t['address'] || $t['city']) ? 'https://maps.google.com/maps?q=' . rawurlencode($name . ', ' . $t['address'] . ', ' . $t['city']) . '&z=15&output=embed' : '');
$dirUrl = (string)$t['maps_url'] ?: ($cfg['site_lat'] !== '' ? 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode($cfg['site_lat'] . ',' . $cfg['site_lng']) : '');
$branding = !planHasFeature($tid, 'remove_branding');
$canon = siteUrl($t);
$robots = tenantAllowsIndexing($t) ? 'index,follow' : 'noindex,nofollow';
$openNow = null;
foreach ($hours as $h) {
    if ($h['day'] !== $todayKey || $h['closed'] || $h['open'] === '' || $h['close'] === '') continue;
    $n = date('H:i'); $openNow = $h['close'] > $h['open'] ? ($n >= $h['open'] && $n < $h['close']) : ($n >= $h['open'] || $n < $h['close']);
}
?>
<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($name) ?><?= $t['city'] ? ' · ' . e($t['city']) : '' ?> — Menu, Timings &amp; Location</title>
<meta name="description" content="<?= e($desc) ?>">
<meta name="robots" content="<?= $robots ?>">
<link rel="canonical" href="<?= e($canon) ?>">
<meta property="og:title" content="<?= e($name) ?>"><meta property="og:description" content="<?= e($desc) ?>"><meta property="og:url" content="<?= e($canon) ?>">
<?php if ($hero || $logo): ?><meta property="og:image" content="<?= e($hero ?: $logo) ?>"><?php endif; ?>
<?php if ($logo): ?><link rel="icon" href="<?= e($logo) ?>"><?php endif; ?>
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<?= siteJsonLd($t, $menu) ?>
<style>
:root{--c:<?= e($color) ?>}
*{box-sizing:border-box}body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",Roboto,"Noto Sans Gujarati",sans-serif;color:#1d2433;background:#fafafa;line-height:1.55}
a{color:var(--c)}.wrap{max-width:1080px;margin:0 auto;padding:0 18px}
.nav{position:sticky;top:0;z-index:10;background:rgba(255,255,255,.95);backdrop-filter:blur(6px);border-bottom:1px solid #eee}
.nav .wrap{display:flex;align-items:center;gap:12px;height:60px}.nav img{width:38px;height:38px;border-radius:10px;object-fit:cover}.nav b{font-size:1.05rem}
.nav .sp{flex:1}.nav a.lnk{color:#333;text-decoration:none;font-size:.9rem;margin-left:12px}@media(max-width:700px){.nav a.lnk{display:none}}
.btn{display:inline-flex;align-items:center;gap:6px;padding:11px 18px;border-radius:12px;font-weight:600;text-decoration:none;border:0;cursor:pointer;font-size:.95rem}
.btn-p{background:var(--c);color:#fff}.btn-l{background:#fff;color:#1d2433;border:1px solid #dde}
.hero{position:relative;min-height:380px;display:flex;align-items:flex-end;color:#fff;background:#222 center/cover no-repeat}
.hero:before{content:"";position:absolute;inset:0;background:linear-gradient(180deg,rgba(0,0,0,.1),rgba(0,0,0,.72))}
.hero .wrap{position:relative;padding-bottom:34px;width:100%}.hero h1{font-size:2.4rem;margin:0 0 6px;line-height:1.15}.hero p{margin:0 0 16px;opacity:.95;font-size:1.05rem}
.badge{display:inline-block;padding:3px 10px;border-radius:20px;font-size:.78rem;font-weight:600;margin-bottom:10px}
.open{background:#12b76a}.closed{background:#d92d20}
section{padding:40px 0}section h2{font-size:1.5rem;margin:0 0 16px}
.grid{display:grid;gap:14px;grid-template-columns:repeat(auto-fill,minmax(220px,1fr))}
.card{background:#fff;border-radius:16px;box-shadow:0 2px 10px rgba(0,0,0,.06);overflow:hidden}
.card img{width:100%;height:160px;object-fit:cover;display:block}.card .b{padding:12px}
.gal{display:grid;gap:8px;grid-template-columns:repeat(auto-fill,minmax(160px,1fr))}.gal img{width:100%;height:150px;object-fit:cover;border-radius:12px;cursor:zoom-in}
.ev{display:flex;gap:12px;align-items:center;background:#fff;border-radius:14px;padding:12px;border-left:5px solid var(--c);margin-bottom:10px}
.ev img{width:70px;height:70px;border-radius:10px;object-fit:cover}
table.hrs{width:100%;border-collapse:collapse;background:#fff;border-radius:14px;overflow:hidden}table.hrs td{padding:9px 14px;border-bottom:1px solid #f0f0f0}table.hrs tr.today td{font-weight:700;background:#fff7f7}
.two{display:grid;gap:22px;grid-template-columns:1fr 1fr}@media(max-width:800px){.two{grid-template-columns:1fr}.hero h1{font-size:1.9rem}}
iframe.map{width:100%;height:320px;border:0;border-radius:16px}
.rev{background:#fff;border-radius:14px;padding:14px;font-size:.92rem}.stars{color:#f5a524}
.soc a{display:inline-flex;width:42px;height:42px;align-items:center;justify-content:center;border-radius:50%;background:#fff;border:1px solid #e5e5e5;margin-right:6px;font-size:1.2rem;color:#333}
footer{background:#111827;color:#aab;padding:26px 0;font-size:.85rem}footer a{color:#fff}
.fab{position:fixed;right:16px;bottom:16px;z-index:20}
#lb{position:fixed;inset:0;background:rgba(0,0,0,.85);display:none;align-items:center;justify-content:center;z-index:50}#lb img{max-width:94vw;max-height:88vh;border-radius:10px}
</style>
</head><body>
<div class="nav"><div class="wrap">
  <?php if ($logo): ?><img src="<?= e($logo) ?>" alt="<?= e($name) ?> logo"><?php endif; ?>
  <b><?= e($name) ?></b><span class="sp"></span>
  <a class="lnk" href="#about">About</a><?php if ($gallery): ?><a class="lnk" href="#gallery">Gallery</a><?php endif; ?><a class="lnk" href="#visit">Timings &amp; Location</a>
  <a class="btn btn-p" href="<?= e($menuUrl) ?>" style="padding:8px 14px"><i class="bi bi-journal-text"></i> Menu</a>
</div></div>

<div class="hero" style="<?= $hero ? 'background-image:url(\'' . e($hero) . '\')' : 'background:linear-gradient(135deg,' . e($color) . ',#1d2433)' ?>"><div class="wrap">
  <?php if ($openNow !== null): ?><span class="badge <?= $openNow ? 'open' : 'closed' ?>"><?= $openNow ? 'Open now' : 'Closed now' ?></span><?php endif; ?>
  <h1><?= e($name) ?></h1>
  <p><?= e($cfg['site_tagline'] ?: (($t['city'] ? $t['city'] . ' · ' : '') . ($cfg['site_cuisine'] ?: 'Restaurant'))) ?><?php if ($rating && (int)$rating['c'] > 0): ?> · <span class="stars">★</span> <?= number_format((float)$rating['a'], 1) ?> (<?= (int)$rating['c'] ?>)<?php endif; ?></p>
  <div style="display:flex;flex-wrap:wrap;gap:8px">
    <a class="btn btn-p" href="<?= e($menuUrl) ?>"><i class="bi bi-bag"></i> <?= $t['ordering_mode'] === 'direct' ? 'See menu &amp; order' : 'See menu' ?></a>
    <?php if ($phone): ?><a class="btn btn-l" href="tel:+91<?= e($phone) ?>"><i class="bi bi-telephone"></i> Call</a><?php endif; ?>
    <?php if ($wa): ?><a class="btn btn-l" href="https://wa.me/91<?= e($wa) ?>" target="_blank" rel="noopener"><i class="bi bi-whatsapp"></i> WhatsApp</a><?php endif; ?>
    <?php if ($dirUrl): ?><a class="btn btn-l" href="<?= e($dirUrl) ?>" target="_blank" rel="noopener"><i class="bi bi-geo-alt"></i> Directions</a><?php endif; ?>
  </div>
</div></div>

<?php if ($events): ?>
<section style="padding-bottom:0"><div class="wrap"><h2>🎉 What's on</h2>
  <?php foreach ($events as $ev): ?><div class="ev"><?php if ($ev['image']): ?><img src="<?= e(mediaUrl($ev['image'])) ?>" alt=""><?php endif; ?><div><b><?= e($ev['title']) ?></b><div style="color:#667"><?= e(siteEventWhen($ev)) ?></div><?php if ($ev['details']): ?><div><?= e($ev['details']) ?></div><?php endif; ?></div></div><?php endforeach; ?>
</div></section>
<?php endif; ?>

<section id="about"><div class="wrap two">
  <div><h2>About us</h2><div style="white-space:pre-line"><?= e($about) ?></div>
    <?php if ($cfg['site_cuisine']): ?><p><b>Cuisine:</b> <?= e($cfg['site_cuisine']) ?><?= $cfg['site_price'] ? ' · <b>Price:</b> ' . e($cfg['site_price']) : '' ?></p><?php endif; ?>
    <div class="soc"><?php foreach ([['instagram_url', 'bi-instagram'], ['facebook_url', 'bi-facebook']] as $s): if (!empty($t[$s[0]])): ?><a href="<?= e($t[$s[0]]) ?>" target="_blank" rel="noopener" aria-label="<?= e($s[0]) ?>"><i class="bi <?= $s[1] ?>"></i></a><?php endif; endforeach; ?>
      <?php if ($cfg['youtube_url']): ?><a href="<?= e($cfg['youtube_url']) ?>" target="_blank" rel="noopener" aria-label="YouTube"><i class="bi bi-youtube"></i></a><?php endif; ?></div>
  </div>
  <div><?php if ($reviews): ?><h2>What guests say</h2><?php foreach ($reviews as $r): ?><div class="rev" style="margin-bottom:10px"><span class="stars"><?= str_repeat('★', (int)$r['rating']) ?></span><div>“<?= e(mb_substr($r['comment'], 0, 220)) ?>”</div><small style="color:#667">— <?= e($r['customer_name'] ?: 'Guest') ?></small></div><?php endforeach; ?>
    <?php if (!empty($t['google_review_url'])): ?><a class="btn btn-l" href="<?= e($t['google_review_url']) ?>" target="_blank" rel="noopener"><i class="bi bi-google"></i> Review us on Google</a><?php endif; ?>
  <?php elseif ($logo): ?><img src="<?= e($logo) ?>" alt="" style="max-width:220px;border-radius:20px"><?php endif; ?></div>
</div></section>

<?php if ($popular): ?>
<section style="background:#fff"><div class="wrap"><h2>Popular dishes</h2><div class="grid">
  <?php foreach ($popular as $it): ?><div class="card"><img src="<?= e(mediaUrl($it['image'])) ?>" alt="<?= e($it['name']) ?>" loading="lazy"><div class="b"><b><?= e($it['name']) ?></b><div style="color:#667"><?= e(money((float)(($it['discount_price'] ?? 0) > 0 ? $it['discount_price'] : $it['price']), $t['currency'] ?: '₹')) ?></div></div></div><?php endforeach; ?>
</div><p style="margin-top:16px"><a class="btn btn-p" href="<?= e($menuUrl) ?>">See the full menu <i class="bi bi-arrow-right"></i></a></p></div></section>
<?php endif; ?>

<?php if ($gallery): ?>
<section id="gallery"><div class="wrap"><h2>Gallery</h2><div class="gal">
  <?php foreach ($gallery as $g): ?><img src="<?= e(mediaUrl($g['image'])) ?>" alt="<?= e($g['caption'] ?: $name) ?>" loading="lazy" onclick="lb(this.src)"><?php endforeach; ?>
</div></div></section>
<?php endif; ?>

<section id="visit" style="background:#fff"><div class="wrap two">
  <div><h2>Opening hours</h2><table class="hrs">
    <?php foreach ($hours as $h): ?><tr class="<?= $h['day'] === $todayKey ? 'today' : '' ?>"><td><?= e($h['label']) ?></td><td style="text-align:right"><?= $h['closed'] ? 'Closed' : (($h['open'] && $h['close']) ? e(date('g:i A', strtotime($h['open'])) . ' – ' . date('g:i A', strtotime($h['close']))) : '—') ?></td></tr><?php endforeach; ?>
  </table>
  <h2 style="margin-top:24px">Contact</h2>
  <p><?php if ($t['address'] || $t['city']): ?><i class="bi bi-geo-alt"></i> <?= e(trim($t['address'] . ', ' . $t['city'], ', ')) ?><br><?php endif; ?>
     <?php if ($phone): ?><i class="bi bi-telephone"></i> <a href="tel:+91<?= e($phone) ?>">+91 <?= e($phone) ?></a><br><?php endif; ?>
     <?php if ($cfg['site_email']): ?><i class="bi bi-envelope"></i> <a href="mailto:<?= e($cfg['site_email']) ?>"><?= e($cfg['site_email']) ?></a><?php endif; ?></p></div>
  <div><?php if ($mapSrc): ?><h2>Find us</h2><iframe class="map" src="<?= e($mapSrc) ?>" loading="lazy" referrerpolicy="no-referrer-when-downgrade" title="Map"></iframe><?php endif; ?></div>
</div></section>

<footer><div class="wrap">© <?= date('Y') ?> <?= e($name) ?> · <a href="<?= e($menuUrl) ?>">Menu</a><?php if ($branding): ?> · Website by <a href="<?= e(BASE_URL) ?>/" rel="noopener"><?= e(getSetting('site_name', 'AK Menu')) ?></a><?php endif; ?></div></footer>
<a class="btn btn-p fab" href="<?= e($menuUrl) ?>"><i class="bi bi-journal-text"></i> Menu</a>
<div id="lb" onclick="this.style.display='none'"><img alt=""></div>
<script>function lb(s){var d=document.getElementById('lb');d.querySelector('img').src=s;d.style.display='flex';}</script>
</body></html>
