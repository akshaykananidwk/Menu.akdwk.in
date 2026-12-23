<?php
/**
 * Print-ready menu card (v1.21, feature 86) — /r/print.php?slug=…&size=a4|a5&cols=1|2|3&lang=en|gu&photos=0|1&style=classic|modern|dark
 * Opens in the browser; "Save as PDF" / Print makes the PDF. A QR to the live menu is on every card.
 */
require_once dirname(__DIR__) . '/config/config.php';
header('X-Robots-Tag: noindex');

$slug = trim((string)($_GET['slug'] ?? ''));
$tenant = $slug !== '' ? db_one('SELECT * FROM ' . tbl('tenants') . ' WHERE slug = :s', [':s' => $slug]) : null;
if (!$tenant || $tenant['status'] !== 'active') { http_response_code(404); echo '<!doctype html><meta charset="utf-8"><div style="font-family:system-ui;text-align:center;padding:60px"><h1>Menu not found</h1></div>'; exit; }
$tid = (int)$tenant['id'];
if (!planHasFeature($tid, 'menu_pdf')) { http_response_code(403); echo '<!doctype html><meta charset="utf-8"><div style="font-family:system-ui;text-align:center;padding:60px"><h2>Printable menu card is not included in this plan.</h2></div>'; exit; }

$size = in_array($_GET['size'] ?? '', ['a4', 'a5', 'a3'], true) ? $_GET['size'] : 'a4';
$cols = max(1, min(3, (int)($_GET['cols'] ?? ($size === 'a5' ? 1 : 2))));
$lang = in_array($_GET['lang'] ?? '', ['en', 'gu', 'both'], true) ? $_GET['lang'] : 'en';
$photos = !empty($_GET['photos']);
$style = in_array($_GET['style'] ?? '', ['classic', 'modern', 'dark'], true) ? $_GET['style'] : 'classic';
$brand = function_exists('bizBrandForMenu') ? bizBrandForMenu($tid, (string)($_GET['brand'] ?? '')) : null;
$menu = getTenantMenu($tid, false);
menuApplyFoodType($tid, $menu);
if ($brand) { bizFilterMenuByBrand($tid, $menu, (int)$brand['id']); }
$name = $brand['name'] ?? $tenant['restaurant_name'];
$logo = ($brand['logo'] ?? '') ?: $tenant['logo'];
$color = preg_match('/^#[0-9a-f]{6}$/i', (string)(($brand['color'] ?? '') ?: $tenant['primary_color'])) ? (($brand['color'] ?? '') ?: $tenant['primary_color']) : '#b91c1c';
$cur = $tenant['currency'] ?: '₹';
$menuUrl = publicMenuUrl($tenant['slug']) . ($brand ? '?brand=' . rawurlencode($brand['code']) : '');
$qr = qrDataUri($menuUrl, 5);
$N = fn($row, $f) => $lang === 'gu' && !empty($row[$f . '_gu']) ? $row[$f . '_gu'] : ($row[$f] ?? '');
$price = function ($it) use ($cur) {
    if (!empty($it['variants'])) {
        return implode(' · ', array_map(fn($v) => ($v['label'] ?? '') . ' ' . $cur . rtrim(rtrim(number_format((float)$v['price'], 2), '0'), '.'), array_slice($it['variants'], 0, 3)));
    }
    $p = ($it['discount_price'] ?? 0) > 0 ? (float)$it['discount_price'] : (float)$it['price'];
    return $cur . rtrim(rtrim(number_format($p, 2), '0'), '.');
};
$dims = ['a4' => ['210mm', '297mm'], 'a5' => ['148mm', '210mm'], 'a3' => ['297mm', '420mm']][$size];
$bg = $style === 'dark' ? '#16181d' : ($style === 'modern' ? '#ffffff' : '#fffaf0');
$fg = $style === 'dark' ? '#f3f4f6' : '#1f2937';
$addr = trim($tenant['address'] . ($tenant['city'] ? ', ' . $tenant['city'] : ''), ', ');
$phone = substr(preg_replace('/\D/', '', (string)$tenant['mobile']), -10);
?>
<!doctype html><html lang="<?= $lang === 'gu' ? 'gu' : 'en' ?>"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title><?= e($name) ?> — Menu card</title>
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700;800&family=Poppins:wght@400;500;600&family=Noto+Sans+Gujarati:wght@400;600&display=swap" rel="stylesheet">
<style>
@page{size:<?= $size ?>;margin:0}
*{box-sizing:border-box;-webkit-print-color-adjust:exact;print-color-adjust:exact}
body{margin:0;background:#e5e7eb;font-family:Poppins,"Noto Sans Gujarati",system-ui,sans-serif;color:<?= $fg ?>}
.sheet{width:<?= $dims[0] ?>;min-height:<?= $dims[1] ?>;margin:16px auto;background:<?= $bg ?>;padding:<?= $size === 'a5' ? '10mm 9mm' : '14mm 13mm' ?>;position:relative;box-shadow:0 6px 30px rgba(0,0,0,.15)}
<?php if ($style === 'classic'): ?>.sheet:before{content:"";position:absolute;inset:6mm;border:1.5px solid <?= e($color) ?>;border-radius:4px;pointer-events:none}.sheet:after{content:"";position:absolute;inset:7.5mm;border:.5px solid <?= e($color) ?>;pointer-events:none}<?php endif; ?>
<?php if ($style === 'modern'): ?>.sheet{border-top:10mm solid <?= e($color) ?>}<?php endif; ?>
.head{text-align:center;margin-bottom:6mm;position:relative}
.head img.logo{height:<?= $size === 'a5' ? '16mm' : '22mm' ?>;border-radius:8px;object-fit:contain}
.head h1{font-family:"Playfair Display",Georgia,serif;font-size:<?= $size === 'a5' ? '22pt' : ($size === 'a3' ? '40pt' : '30pt') ?>;margin:2mm 0 0;color:<?= $style === 'dark' ? '#fff' : e($color) ?>;letter-spacing:.02em}
.head .sub{font-size:9pt;opacity:.75}
.cols{column-count:<?= $cols ?>;column-gap:9mm}
.cat{break-inside:avoid-column;margin-bottom:5mm}
.cat h2{font-family:"Playfair Display",Georgia,serif;font-size:<?= $size === 'a5' ? '13pt' : '15pt' ?>;margin:0 0 2mm;color:<?= e($color) ?>;border-bottom:1px solid <?= e($color) ?>55;padding-bottom:1mm;text-transform:uppercase;letter-spacing:.05em}
.it{display:flex;gap:2.5mm;align-items:flex-start;padding:1.3mm 0;break-inside:avoid}
.it img{width:13mm;height:13mm;border-radius:2mm;object-fit:cover;flex:none}
.it .n{flex:1;min-width:0}.it .t{display:flex;align-items:baseline;gap:2mm;font-weight:600;font-size:<?= $size === 'a5' ? '9.5pt' : '10.5pt' ?>}
.it .t .dots{flex:1;border-bottom:1px dotted currentColor;opacity:.35;transform:translateY(-1mm)}
.it .t .p{white-space:nowrap;font-weight:600}
.it .d{font-size:7.8pt;opacity:.7;line-height:1.35}.it .gu{font-size:8.5pt;opacity:.8}
.veg{display:inline-block;width:3mm;height:3mm;border:1px solid #15803d;position:relative;flex:none;transform:translateY(.4mm)}.veg:after{content:"";position:absolute;inset:.6mm;border-radius:50%;background:#15803d}
.veg.nv{border-color:#b91c1c}.veg.nv:after{background:#b91c1c}
.foot{display:flex;align-items:center;gap:5mm;margin-top:6mm;border-top:1px solid <?= e($color) ?>44;padding-top:4mm;font-size:8.5pt;break-inside:avoid}
.foot img{width:<?= $size === 'a5' ? '22mm' : '26mm' ?>;height:auto;background:#fff;padding:1mm;border-radius:2mm}
.bar{position:sticky;top:0;background:#111827;color:#fff;padding:10px 14px;display:flex;flex-wrap:wrap;gap:8px;align-items:center;z-index:5;font-size:14px}
.bar select,.bar button{padding:6px 10px;border-radius:8px;border:0;font-size:14px}.bar button{background:<?= e($color) ?>;color:#fff;font-weight:700;cursor:pointer}
@media print{body{background:none}.bar{display:none}.sheet{margin:0;box-shadow:none}}
</style></head><body>
<form class="bar" method="get">
  <input type="hidden" name="slug" value="<?= e($slug) ?>"><?php if ($brand): ?><input type="hidden" name="brand" value="<?= e($brand['code']) ?>"><?php endif; ?>
  <b>Menu card</b>
  <select name="size" onchange="this.form.submit()"><?php foreach (['a4' => 'A4', 'a5' => 'A5', 'a3' => 'A3'] as $k => $v): ?><option value="<?= $k ?>"<?= $size === $k ? ' selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select>
  <select name="cols" onchange="this.form.submit()"><?php for ($c = 1; $c <= 3; $c++): ?><option value="<?= $c ?>"<?= $cols === $c ? ' selected' : '' ?>><?= $c ?> column<?= $c > 1 ? 's' : '' ?></option><?php endfor; ?></select>
  <select name="style" onchange="this.form.submit()"><?php foreach (['classic' => 'Classic', 'modern' => 'Modern', 'dark' => 'Dark'] as $k => $v): ?><option value="<?= $k ?>"<?= $style === $k ? ' selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select>
  <select name="lang" onchange="this.form.submit()"><?php foreach (['en' => 'English', 'gu' => 'ગુજરાતી', 'both' => 'English + ગુજરાતી'] as $k => $v): ?><option value="<?= $k ?>"<?= $lang === $k ? ' selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select>
  <select name="photos" onchange="this.form.submit()"><option value="0">No photos</option><option value="1"<?= $photos ? ' selected' : '' ?>>With photos</option></select>
  <button type="button" onclick="window.print()">🖨 Print / Save PDF</button>
</form>
<div class="sheet">
  <div class="head">
    <?php if ($logo): ?><img class="logo" src="<?= e(mediaUrl($logo)) ?>" alt=""><?php endif; ?>
    <h1><?= e($name) ?></h1>
    <div class="sub"><?= e($addr) ?><?= $phone ? ' · ' . e($phone) : '' ?></div>
  </div>
  <div class="cols">
  <?php foreach ($menu['categories'] as $c): if (!$c['items']) continue; ?>
    <div class="cat"><h2><?= e($N($c, 'name')) ?></h2>
    <?php foreach ($c['items'] as $it): ?>
      <div class="it">
        <?php if ($photos && $it['image']): ?><img src="<?= e(mediaUrl($it['image'])) ?>" alt=""><?php endif; ?>
        <div class="n"><div class="t"><span class="veg <?= (int)$it['is_veg'] ? '' : 'nv' ?>"></span><span><?= e($N($it, 'name')) ?></span><span class="dots"></span><span class="p"><?= e($price($it)) ?></span></div>
          <?php if ($lang === 'both' && !empty($it['name_gu'])): ?><div class="gu"><?= e($it['name_gu']) ?></div><?php endif; ?>
          <?php if (!empty($it['description']) && $size !== 'a5'): ?><div class="d"><?= e(mb_strimwidth(strip_tags((string)$it['description']), 0, 90, '…')) ?></div><?php endif; ?></div>
      </div>
    <?php endforeach; ?></div>
  <?php endforeach; ?>
  </div>
  <div class="foot">
    <?php if ($qr): ?><img src="<?= $qr ?>" alt="QR"><?php endif; ?>
    <div><b>Scan for the live menu<?= $tenant['ordering_mode'] === 'direct' ? ' &amp; order' : '' ?></b><br><?= e(preg_replace('#^https?://#', '', $menuUrl)) ?><br>
      <?php if ((float)$tenant['cgst'] + (float)$tenant['sgst'] > 0): ?>Prices exclusive of GST. <?php endif; ?><span style="opacity:.7">● Veg &nbsp; <span style="color:#b91c1c">●</span> Non-veg</span></div>
  </div>
</div>
</body></html>
