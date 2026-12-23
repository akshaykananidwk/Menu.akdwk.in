<?php
/**
 * MENU DESIGN TEMPLATE: "Modern" (premium redesign)
 * Receives (from /r/index.php): $menu, $tenant, $categories, $orderingMode,
 * $tableToken, $tableNo, $currency, $lang, $showBranding, $folder.
 * Templates ONLY read the provided data — no DB queries here.
 * Design goal: top-tier, app-quality digital menu (Zomato/Swiggy calibre) —
 * polished hero, sticky pill category nav with scroll-spy, gorgeous item cards
 * with floating ADD buttons, bottom-sheet item detail, refined floating cart.
 */
if (!isset($tenant)) { exit('Template must be rendered through /r/'); }
$primary   = $tenant['primary_color'] ?: '#e63946';
$secondary = $tenant['secondary_color'] ?: '#1d3557';
$accent    = $tenant['accent_color'] ?: '#f1a208';
$isOpen    = isRestaurantOpen($tenant);
$canOrder  = $orderingMode === 'direct';
$menuUrl   = publicMenuUrl($tenant['slug']);
$logoUrl   = $tenant['logo'] ? mediaUrl($tenant['logo']) : '';

/** Localised item name with EN fallback. */
$L = function(array $row, string $field) use ($lang) {
    $gu = $field . '_gu';
    return ($lang === 'gu' && !empty($row[$gu])) ? $row[$gu] : ($row[$field] ?? '');
};
// Count total items (for a subtle hero stat)
$itemCount = 0; foreach ($categories as $c) { $itemCount += count($c['items']); }
?>
<?php
// v1.19 growth extras (combos, upsell, dish info, ratings, rewards) from r/index.php
$GX = (isset($menuExtras) && is_array($menuExtras)) ? $menuExtras : [];
$GX += ['f' => [], 'combos' => [], 'upsell' => [], 'info' => [], 'ratings' => [], 'hh' => [], 'hh_banner' => '', 'items' => [], 'stamp' => null, 'referral' => null];
$gxVP = []; $gxAP = [];
foreach (($categories ?? []) as $gxc) { foreach ($gxc['items'] as $gxi) {
    foreach ($gxi['variants'] ?? [] as $gxv) { $gxVP[(int)$gxi['id']][$gxv['label']] = (float)$gxv['price']; }
    foreach ($gxi['addons'] ?? [] as $gxa) { $gxAP[(int)$gxi['id']][$gxa['name']] = (float)$gxa['price']; }
} }
?>
<!doctype html>
<html lang="<?= e($lang) ?>" data-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, viewport-fit=cover">
<meta name="theme-color" content="<?= e($primary) ?>">
<?php require TEMPLATE_PATH . '/_seo_head.php'; ?>
<link rel="manifest" href="<?= e(BASE_URL) ?>/r/manifest.php?slug=<?= e($tenant['slug']) ?>">
<link rel="icon" href="<?= e($logoUrl ?: BASE_URL.'/assets/img/favicon.png') ?>">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&family=Noto+Sans+Gujarati:wght@400;500;600;700&display=swap" rel="stylesheet">
<link href="<?= e(assetUrl('assets/css/app.css')) ?>" rel="stylesheet">
<style>
:root{
  --primary:<?= e($primary) ?>;--secondary:<?= e($secondary) ?>;--accent:<?= e($accent) ?>;
  --ink:#141824;--muted:#7b8398;--line:#eef0f5;--bg:#f6f7fb;--card:#ffffff;
  --shadow:0 6px 22px rgba(20,24,36,.07);--shadow-sm:0 2px 10px rgba(20,24,36,.05);
  --radius:20px;
}
*{-webkit-tap-highlight-color:transparent;}
body{font-family:<?= $lang==='gu'?"'Noto Sans Gujarati',":'' ?>'Poppins',system-ui,-apple-system,sans-serif;background:var(--bg);color:var(--ink);padding-bottom:96px;overflow-x:hidden;}
.wrap{max-width:480px;margin:0 auto;position:relative;}
img{max-width:100%;}

/* ===== HERO ===== */
.hero{position:relative;padding:calc(env(safe-area-inset-top) + 20px) 18px 62px;color:#fff;overflow:hidden;
  background:linear-gradient(150deg,var(--primary) 0%,color-mix(in srgb,var(--secondary) 78%,var(--primary)) 100%);}
.hero::before{content:"";position:absolute;inset:0;
  background:radial-gradient(120% 90% at 85% -10%,rgba(255,255,255,.22),transparent 55%),
             radial-gradient(90% 70% at -10% 110%,rgba(0,0,0,.20),transparent 60%);pointer-events:none;}
.hero-top{position:relative;display:flex;justify-content:space-between;align-items:flex-start;z-index:2;}
.brand{display:flex;gap:14px;align-items:center;}
.brand .logo{width:66px;height:66px;border-radius:18px;object-fit:cover;background:#fff;
  box-shadow:0 6px 18px rgba(0,0,0,.22);border:2px solid rgba(255,255,255,.55);}
.brand h1{font-size:1.42rem;font-weight:700;margin:0 0 3px;letter-spacing:-.2px;line-height:1.15;}
.brand .loc{font-size:.8rem;opacity:.9;display:flex;align-items:center;gap:5px;}
.pill{display:inline-flex;align-items:center;gap:6px;font-size:.72rem;font-weight:600;padding:4px 11px;border-radius:30px;backdrop-filter:blur(6px);}
.pill.open{background:rgba(46,196,120,.22);color:#c8ffe0;box-shadow:inset 0 0 0 1px rgba(120,255,180,.35);}
.pill.closed{background:rgba(255,90,90,.22);color:#ffd6d6;box-shadow:inset 0 0 0 1px rgba(255,150,150,.35);}
.pill .dot{width:7px;height:7px;border-radius:50%;background:currentColor;box-shadow:0 0 0 3px rgba(255,255,255,.15);}
.hero-meta{position:relative;z-index:2;display:flex;gap:8px;flex-wrap:wrap;margin-top:14px;}
.chip-i{font-size:.72rem;font-weight:500;background:rgba(255,255,255,.16);padding:5px 11px;border-radius:30px;display:inline-flex;align-items:center;gap:6px;}
.langbtn{background:rgba(255,255,255,.18)!important;color:#fff!important;border:0!important;border-radius:30px!important;font-weight:600;font-size:.78rem;padding:6px 12px;backdrop-filter:blur(6px);}
.act-row{position:relative;z-index:2;display:grid;grid-template-columns:repeat(auto-fit,minmax(0,1fr));gap:9px;margin-top:16px;}
.act{background:rgba(255,255,255,.15);color:#fff;border-radius:14px;padding:9px 4px;font-size:.72rem;font-weight:500;
  text-decoration:none;display:flex;flex-direction:column;align-items:center;gap:3px;backdrop-filter:blur(6px);
  box-shadow:inset 0 0 0 1px rgba(255,255,255,.14);transition:transform .12s,background .2s;}
.act i{font-size:1.05rem;}
.act:active{transform:scale(.94);background:rgba(255,255,255,.26);}

/* ===== SEARCH (overlaps hero) ===== */
.searchwrap{position:relative;z-index:3;margin:-46px 16px 0;}
.searchbox{display:flex;align-items:center;gap:10px;background:var(--card);border-radius:16px;padding:12px 16px;box-shadow:var(--shadow);}
.searchbox i{color:var(--primary);font-size:1.1rem;}
.searchbox input{border:0;outline:0;width:100%;font-size:.92rem;background:transparent;color:var(--ink);font-family:inherit;}
.filters{display:flex;gap:8px;overflow-x:auto;padding:14px 16px 4px;scrollbar-width:none;}
.filters::-webkit-scrollbar{display:none;}
.filterchip{flex-shrink:0;font-size:.78rem;font-weight:500;padding:7px 14px;border-radius:30px;border:1px solid var(--line);
  background:var(--card);color:var(--ink);cursor:pointer;display:inline-flex;align-items:center;gap:6px;transition:.15s;box-shadow:var(--shadow-sm);}
.filterchip:active{transform:scale(.95);}
.filterchip.on{background:var(--ink);color:#fff;border-color:var(--ink);}
.filterchip .g{color:#22a45d;}.filterchip .r{color:#e23744;}.filterchip .y{color:var(--accent);}
.filterchip.on .g,.filterchip.on .r,.filterchip.on .y{color:#fff;}

/* ===== CATEGORY NAV ===== */
.catnav{position:sticky;top:0;z-index:30;background:rgba(246,247,251,.92);backdrop-filter:blur(10px);
  border-bottom:1px solid var(--line);overflow-x:auto;white-space:nowrap;padding:11px 12px;scrollbar-width:none;}
.catnav::-webkit-scrollbar{display:none;}
.catnav a{display:inline-block;padding:8px 16px;margin-right:8px;border-radius:30px;background:var(--card);color:var(--muted);
  text-decoration:none;font-size:.84rem;font-weight:600;box-shadow:var(--shadow-sm);transition:.2s;}
.catnav a.active{background:linear-gradient(135deg,var(--primary),color-mix(in srgb,var(--secondary) 60%,var(--primary)));color:#fff;box-shadow:0 4px 14px color-mix(in srgb,var(--primary) 45%,transparent);}

/* ===== SECTION + CARDS ===== */
main{padding:6px 16px 10px;}
.cat-head{display:flex;align-items:baseline;gap:9px;margin:24px 2px 12px;}
.cat-head h2{font-size:1.22rem;font-weight:700;margin:0;letter-spacing:-.3px;}
.cat-head .cnt{font-size:.72rem;font-weight:600;color:var(--muted);background:var(--card);padding:2px 9px;border-radius:20px;box-shadow:var(--shadow-sm);}
.cat-head .rule{flex:1;height:1px;background:var(--line);}

.item{background:var(--card);border-radius:var(--radius);padding:14px;margin-bottom:14px;display:flex;gap:14px;
  box-shadow:var(--shadow-sm);opacity:0;transform:translateY(14px);transition:opacity .45s ease,transform .45s ease,box-shadow .2s;}
.item.in{opacity:1;transform:none;}
.item:active{box-shadow:var(--shadow);}
.item .info{flex:1;min-width:0;display:flex;flex-direction:column;}
.item .toprow{display:flex;align-items:center;gap:7px;margin-bottom:5px;flex-wrap:wrap;}
.item .iname{font-weight:600;font-size:1rem;line-height:1.25;letter-spacing:-.2px;}
.item .idesc{font-size:.82rem;color:var(--muted);line-height:1.4;margin:1px 0 8px;
  display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;}
.priceline{display:flex;align-items:baseline;gap:8px;margin-top:auto;flex-wrap:wrap;}
.iprice{font-weight:700;font-size:1.02rem;color:var(--ink);}
.iprice .cur{font-size:.86em;}
.strike{text-decoration:line-through;color:#b6bccb;font-weight:500;font-size:.85rem;}
.onwards{font-size:.7rem;color:var(--muted);font-weight:500;}
.off{font-size:.68rem;font-weight:700;color:#22a45d;background:#e7f7ee;padding:2px 7px;border-radius:6px;}

.badge-soft{font-size:.62rem;padding:3px 8px;border-radius:20px;font-weight:600;display:inline-flex;align-items:center;gap:4px;}
.b-best{background:linear-gradient(135deg,#fff4d6,#ffe6a8);color:#8a5b00;}
.b-new{background:#e3f0ff;color:#0a5bd3;}
.b-jain{background:#e7f7ee;color:#1c7a45;}
.b-spice{background:#fdecec;color:#d0342c;}
.b-spice .bi{font-size:.72em;}
.tagline{display:flex;flex-wrap:wrap;gap:5px;margin-top:6px;}
.tagchip{font-size:.6rem;font-weight:600;color:var(--muted);background:var(--soft,#f1f2f7);border:1px solid var(--line);padding:2px 8px;border-radius:20px;}

/* media column with floating ADD */
.media{position:relative;width:112px;flex-shrink:0;display:flex;flex-direction:column;align-items:center;}
.media img.thumb{width:112px;height:104px;border-radius:16px;object-fit:cover;box-shadow:var(--shadow-sm);}
.noimg{width:112px;height:104px;border-radius:16px;background:linear-gradient(135deg,#f3f4f9,#e9ebf3);
  display:flex;align-items:center;justify-content:center;color:#c2c7d6;font-size:1.7rem;}
.addbtn{position:absolute;bottom:-13px;left:50%;transform:translateX(-50%);background:var(--card);color:var(--primary);
  border:1px solid var(--line);border-radius:12px;padding:7px 20px;font-size:.82rem;font-weight:700;letter-spacing:.4px;
  box-shadow:0 6px 16px rgba(20,24,36,.14);text-transform:uppercase;transition:.12s;white-space:nowrap;}
.addbtn:active{transform:translateX(-50%) scale(.92);}
.addbtn .pl{color:var(--accent);margin-left:2px;font-weight:800;}
.media.noimgcol{width:auto;justify-content:flex-end;}
.addbtn.inline{position:static;transform:none;align-self:flex-start;}
.addbtn.inline:active{transform:scale(.94);}
.soldout{font-size:.72rem;font-weight:600;color:#9aa0b2;background:#f0f1f5;border-radius:10px;padding:6px 12px;margin-top:8px;}

.empty-state{text-align:center;color:var(--muted);padding:70px 20px;}
.empty-state i{font-size:2.6rem;opacity:.4;}

/* veg marker refinement */
.veg-marker{width:15px;height:15px;flex-shrink:0;}

/* ===== FLOATING CART ===== */
.cartbar{position:fixed;left:0;right:0;bottom:calc(env(safe-area-inset-bottom) + 14px);width:calc(100% - 32px);max-width:448px;
  margin:0 auto;background:linear-gradient(135deg,var(--primary),color-mix(in srgb,var(--secondary) 55%,var(--primary)));
  color:#fff;padding:13px 18px;display:flex;justify-content:space-between;align-items:center;z-index:50;cursor:pointer;
  border-radius:18px;box-shadow:0 12px 30px color-mix(in srgb,var(--primary) 40%,transparent);
  transform:translateY(180%);transition:transform .32s cubic-bezier(.2,.9,.3,1.2);}
.cartbar.show{transform:none;}
.cartbar .cl{display:flex;align-items:center;gap:10px;font-weight:600;font-size:.9rem;}
.cartbar .cc{background:rgba(255,255,255,.24);width:26px;height:26px;border-radius:9px;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:.85rem;}
.cartbar .cr{display:flex;align-items:center;gap:8px;font-weight:700;font-size:.92rem;}

/* ===== BOTTOM SHEET MODAL ===== */
.aksheet .modal-dialog{position:fixed;left:0;right:0;bottom:0;margin:0;max-width:480px;width:100%;}
@media(min-width:480px){.aksheet .modal-dialog{left:50%;transform:translateX(-50%);}}
.aksheet .modal-content{border:0;border-radius:24px 24px 0 0;box-shadow:0 -10px 40px rgba(0,0,0,.22);overflow:hidden;}
.aksheet .modal-content::before{content:"";position:absolute;top:9px;left:50%;transform:translateX(-50%);width:42px;height:5px;border-radius:10px;background:#dfe2ec;z-index:5;}
.aksheet .modal-header{border:0;padding:26px 20px 6px;}
.aksheet .modal-title{font-weight:700;font-size:1.12rem;}
.aksheet .modal-body{padding:6px 20px 12px;}
.aksheet .modal-footer{border:0;padding:12px 20px calc(env(safe-area-inset-bottom) + 16px);}
.aksheet .modal-footer .btn{width:100%;border-radius:14px;padding:12px;font-weight:700;font-size:.98rem;background:var(--primary);border:0;}
.sheet-sec{margin-bottom:14px;}
.sheet-sec .lbl{font-size:.74rem;font-weight:700;text-transform:uppercase;letter-spacing:.6px;color:var(--muted);margin-bottom:8px;display:block;}
.opt{display:flex;align-items:center;gap:10px;padding:11px 13px;border:1px solid var(--line);border-radius:13px;margin-bottom:8px;cursor:pointer;transition:.15s;}
.opt:has(input:checked){border-color:var(--primary);background:color-mix(in srgb,var(--primary) 6%,#fff);}
.opt .form-check-input{margin:0;flex-shrink:0;}
.opt .oname{flex:1;font-size:.9rem;font-weight:500;}
.opt .oprice{font-weight:600;font-size:.86rem;color:var(--primary);}
.qtyrow{display:flex;align-items:center;justify-content:space-between;background:#f6f7fb;border-radius:13px;padding:8px 12px;}
.qtystep{display:flex;align-items:center;gap:0;background:#fff;border-radius:11px;box-shadow:var(--shadow-sm);}
.qtystep button{width:36px;height:36px;border:0;background:transparent;font-size:1.2rem;font-weight:700;color:var(--primary);}
.qtystep span{min-width:34px;text-align:center;font-weight:700;}
.fld{width:100%;border:1px solid var(--line);border-radius:13px;padding:12px 14px;font-size:.92rem;outline:0;font-family:inherit;margin-bottom:10px;background:#fbfbfd;}
.fld:focus{border-color:var(--primary);}
.cart-line{display:flex;justify-content:space-between;align-items:flex-start;gap:10px;padding:12px 0;border-bottom:1px solid var(--line);}
.cart-line .cn{font-weight:600;font-size:.92rem;}
.cart-line .csub{font-size:.78rem;color:var(--muted);}
.cart-line .cx{border:0;background:#f6f7fb;color:#e23744;width:28px;height:28px;border-radius:9px;font-size:1rem;line-height:1;}
.totrow{display:flex;justify-content:space-between;font-weight:700;font-size:1.05rem;padding:14px 0 4px;}
.stars-wrap{font-size:2.3rem;letter-spacing:6px;color:var(--accent);}
.stars-wrap .star{cursor:pointer;transition:transform .12s;}
.stars-wrap .star:active{transform:scale(1.2);}

footer.brand-foot{text-align:center;color:var(--muted);font-size:.76rem;padding:26px 0 30px;}
footer.brand-foot b{color:var(--ink);font-weight:600;}
/* v1.19 growth extras */
.gx-hh{margin:10px 16px 0;padding:9px 13px;border-radius:12px;background:#fff4e5;border:1px solid #ffd8a8;color:#8a4b00;font-size:.84rem;}
.gx-mic{border:0;background:transparent;color:var(--primary,#e63946);font-size:1.15rem;padding:0 4px;cursor:pointer;}
.gx-mic.on{animation:gxp 1s infinite;} @keyframes gxp{50%{opacity:.35}}
.gx-combos{margin-bottom:8px;} .gx-crow{display:flex;gap:12px;overflow-x:auto;padding:4px 2px 10px;scrollbar-width:none;}
.gx-combo{flex:0 0 190px;background:#fff;border:1px solid var(--line,#e8eaf1);border-radius:16px;padding:10px;cursor:pointer;position:relative;box-shadow:var(--shadow-sm,0 4px 14px rgba(20,24,36,.06));}
.gx-combo img{width:100%;height:100px;object-fit:cover;border-radius:12px;margin-bottom:6px;}
.gx-cn{font-weight:700;font-size:.9rem;} .gx-cs{font-size:.72rem;color:var(--muted,#8a90a2);margin:2px 0 4px;}
.gx-cadd{position:absolute;right:10px;bottom:10px;font-size:.75rem;font-weight:700;color:var(--primary,#e63946);}
.gx-meta{display:flex;flex-wrap:wrap;gap:8px;align-items:center;font-size:.72rem;color:var(--muted,#8a90a2);margin-top:3px;}
.gx-meta a{color:var(--primary,#e63946);text-decoration:none;font-weight:600;}
.gx-rt{color:#b7791f;font-weight:700;} .gx-hhtag{background:#fff4e5;color:#8a4b00;border-radius:8px;padding:1px 6px;font-weight:600;}
.gx-chip{display:inline-block;background:#f2f4f7;border-radius:10px;padding:2px 8px;margin:2px;font-size:.75rem;}
.gx-box{background:#f8f9fc;border:1px solid #e8eaf1;border-radius:12px;padding:10px 12px;margin:8px 0;font-size:.84rem;}
.gx-up{display:flex;align-items:center;gap:10px;padding:8px 0;border-bottom:1px solid #f0f1f5;}
.gx-up img{width:44px;height:44px;border-radius:10px;object-fit:cover;}
.gx-up button{margin-left:auto;border:1px solid var(--primary,#e63946);color:var(--primary,#e63946);background:#fff;border-radius:16px;padding:3px 12px;font-weight:700;font-size:.78rem;}
.gx-stamps{font-size:1.2rem;letter-spacing:2px;}
.gx-video{width:100%;border-radius:12px;max-height:240px;background:#000;}
</style>
</head>
<body>
<div class="wrap">

<!-- ===== HERO / HEADER ===== -->
<header class="hero">
  <div class="hero-top">
    <div class="brand">
      <?php if ($logoUrl): ?><img src="<?= e($logoUrl) ?>" class="logo" alt="logo"><?php endif; ?>
      <div>
        <h1><?= e($tenant['restaurant_name']) ?></h1>
        <?php if ($tenant['city'] || $tenant['address']): ?>
          <div class="loc"><i class="bi bi-geo-alt-fill"></i> <?= e($tenant['city'] ?: $tenant['address']) ?></div>
        <?php endif; ?>
        <div class="mt-2">
          <span class="pill <?= $isOpen?'open':'closed' ?>"><span class="dot"></span><?= $isOpen ? __('open_now') : __('closed_now') ?></span>
        </div>
      </div>
    </div>
    <div class="dropdown">
      <?php $mlShort = ['en' => 'EN', 'gu' => 'ગુ', 'hi' => 'हि', 'mr' => 'म', 'ta' => 'த']; $mlList = $menuLangs ?? ['en' => 'English', 'gu' => 'ગુજરાતી']; ?>
      <button class="btn langbtn dropdown-toggle" data-bs-toggle="dropdown"><i class="bi bi-translate"></i> <?= e($mlShort[$lang] ?? 'EN') ?></button>
      <ul class="dropdown-menu dropdown-menu-end">
        <?php foreach ($mlList as $mlK => $mlV): ?>
        <li><a class="dropdown-item" href="?lang=<?= e($mlK) ?><?= $tableToken?'&table='.e($tableToken):'' ?>"><?= e($mlV) ?></a></li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
  <div class="hero-meta">
    <?php if ($tableNo): ?><span class="chip-i"><i class="bi bi-grid-3x3-gap-fill"></i> Table <?= e($tableNo) ?></span><?php endif; ?>
    <?php if ($itemCount): ?><span class="chip-i"><i class="bi bi-egg-fried"></i> <?= (int)$itemCount ?> <?= __('items') ?></span><?php endif; ?>
  </div>
  <?php if ($canOrder): ?>
  <div class="act-row">
    <?php if ($planFeat('call_waiter')): ?><button type="button" class="act" onclick="serviceSheet()"><i class="bi bi-bell-fill"></i> <?= $lang==='gu'?'વેઈટર બોલાવો':'Call Waiter' ?></button><?php endif; ?>
    <?php if ($planFeat('reservations')): ?><button type="button" class="act" onclick="bookTable()"><i class="bi bi-calendar-check"></i> <?= $lang==='gu'?'ટેબલ બુક કરો':'Book a Table' ?></button><?php endif; ?>
    <?php if (!empty($GX['f']['my_orders'])): ?><button type="button" class="act" onclick="myOrders()"><i class="bi bi-person-heart"></i> <?= $lang==='gu'?'મારા ઓર્ડર':'My orders' ?></button><?php endif; ?>
  </div>
  <?php endif; ?>
  <?php if ($tenant['mobile'] || $tenant['whatsapp_no'] || $tenant['maps_url'] || $tenant['google_review_url']): ?>
  <div class="act-row">
    <?php if ($tenant['mobile']): ?><a class="act" href="tel:<?= e($tenant['mobile']) ?>"><i class="bi bi-telephone-fill"></i><?= __('call') ?></a><?php endif; ?>
    <?php if ($tenant['whatsapp_no']): ?><a class="act" href="<?= e(waMeUrl($tenant['whatsapp_no'])) ?>"><i class="bi bi-whatsapp"></i><?= __('whatsapp') ?></a><?php endif; ?>
    <?php if ($tenant['maps_url']): ?><a class="act" href="<?= e($tenant['maps_url']) ?>" target="_blank" rel="noopener"><i class="bi bi-geo-alt"></i><?= __('directions') ?></a><?php endif; ?>
    <?php if ($tenant['google_review_url']): ?><a class="act" href="<?= e($tenant['google_review_url']) ?>" target="_blank" rel="noopener"><i class="bi bi-star-fill"></i>Review</a><?php endif; ?>
  </div>
  <?php endif; ?>
</header>
<?php if (!empty($GX['hh_banner'])): ?>
<div class="gx-hh"><i class="bi bi-clock-history"></i> <b>Happy hours!</b> <?= e($GX['hh_banner']) ?></div>
<?php endif; ?>

<!-- ===== SEARCH + FILTERS ===== -->
<div class="searchwrap">
  <div class="searchbox">
    <i class="bi bi-search"></i>
    <input id="search" placeholder="<?= __('search') ?>...">
    <?php if (!empty($GX['f']['smart_search'])): ?><button type="button" id="voiceBtn" class="gx-mic" style="display:none" title="Search by voice" onclick="voiceSearch()"><i class="bi bi-mic-fill"></i></button><?php endif; ?>
  </div>
</div>
<div class="filters">
  <?php if ($foodCfg['chip_veg'] ?? true): ?><span class="filterchip" data-filter="veg"><i class="bi bi-circle-fill g"></i> <?= __('veg') ?></span><?php endif; ?>
  <?php if ($foodCfg['chip_nonveg'] ?? true): ?><span class="filterchip" data-filter="nonveg"><i class="bi bi-circle-fill r"></i> <?= __('non_veg') ?></span><?php endif; ?>
  <span class="filterchip" data-filter="jain"><i class="bi bi-flower1 g"></i> <?= __('jain') ?></span>
  <span class="filterchip" data-filter="best"><i class="bi bi-star-fill y"></i> <?= __('bestseller') ?></span>
</div>

<!-- ===== CATEGORY NAV ===== -->
<nav class="catnav" id="catnav">
  <?php foreach ($categories as $i => $c): ?>
    <a href="#cat<?= (int)$c['id'] ?>" class="<?= $i===0?'active':'' ?>"><?= e($L($c,'name')) ?></a>
  <?php endforeach; ?>
</nav>

<!-- ===== MENU ===== -->
<main>
  <?php if (empty($categories)): ?>
    <div class="empty-state"><i class="bi bi-journal-x"></i><p class="mt-2">Menu coming soon.</p></div>
  <?php endif; ?>
  <?php if (!empty($GX['combos'])): ?>
    <section class="gx-combos">
      <div class="cat-head"><h2>🍱 <?= $lang==='gu' ? 'કોમ્બો ઓફર' : 'Combos' ?></h2><span class="cnt"><?= count($GX['combos']) ?></span><span class="rule"></span></div>
      <div class="gx-crow">
      <?php foreach ($GX['combos'] as $ci => $cb): ?>
        <div class="gx-combo" <?= $canOrder ? 'onclick="openCombo(' . (int)$ci . ')"' : '' ?>>
          <?php if ($cb['image']): ?><img src="<?= e($cb['image']) ?>" alt="<?= e($cb['name']) ?>" loading="lazy"><?php endif; ?>
          <div class="gx-cn"><?= e($cb['name']) ?></div>
          <div class="gx-cs"><?= e(implode(' + ', array_map(fn($sl) => $sl['title'], $cb['slots']))) ?></div>
          <div><b><?= e($currency) . number_format($cb['price'], 0) ?></b><?php if ($cb['worth'] > $cb['price']): ?> <span class="strike"><?= e($currency) . number_format($cb['worth'], 0) ?></span><?php endif; ?></div>
          <?php if ($canOrder): ?><span class="gx-cadd"><?= __('add') ?> +</span><?php endif; ?>
        </div>
      <?php endforeach; ?>
      </div>
    </section>
  <?php endif; ?>
  <?php foreach ($categories as $c): ?>
    <section id="cat<?= (int)$c['id'] ?>" class="cat-section">
      <div class="cat-head">
        <h2><?= e($L($c,'name')) ?></h2>
        <span class="cnt"><?= count($c['items']) ?></span>
        <span class="rule"></span>
      </div>
      <?php foreach ($c['items'] as $it):
        $price = $it['discount_price'] > 0 ? $it['discount_price'] : $it['price'];
        $hasVar = !empty($it['variants']);
        $hasImg = $tenant['show_images'] && $it['image'];
        $off = ($it['discount_price'] > 0 && $it['price'] > 0) ? (int)round(100 - ($it['discount_price']/$it['price']*100)) : 0; ?>
        <div class="item" data-id="<?= (int)$it['id'] ?>" data-name="<?= e(strtolower($L($it,'name'))) ?>"
             data-s="<?= e(mb_strtolower(implode(' ', array_filter([$it['name'], $it['name_orig'] ?? '', $it['name_gu'] ?? '', $it['tags'] ?? '', mb_substr((string)($it['description'] ?? ''), 0, 160)])))) ?>"
             data-veg="<?= (int)$it['is_veg'] ?>" data-best="<?= (int)$it['is_bestseller'] ?>"
             data-jain="<?= (int)($it['is_jain'] ?? 0) ?>">
          <div class="info">
            <div class="toprow">
              <?php if ($tenant['show_veg_marker']): ?>
                <span class="veg-marker <?= $it['is_veg']?'':'nonveg' ?>"></span>
              <?php endif; ?>
              <?php if (!empty($it['is_jain'])): ?><span class="badge-soft b-jain"><i class="bi bi-flower1"></i> <?= __('jain') ?></span><?php endif; ?>
              <?php $sl = (int)($it['spice_level'] ?? 0); if ($sl > 0): ?><span class="badge-soft b-spice" title="<?= __('spicy') ?>"><?php for ($si=0;$si<min($sl,3);$si++): ?><i class="bi bi-fire"></i><?php endfor; ?></span><?php endif; ?>
              <?php if ($it['is_bestseller']): ?><span class="badge-soft b-best"><i class="bi bi-star-fill"></i> <?= __('bestseller') ?></span><?php endif; ?>
              <?php if ($it['is_new']): ?><span class="badge-soft b-new"><?= __('new') ?></span><?php endif; ?>
            </div>
            <div class="iname"><?= e($L($it,'name')) ?></div>
            <?php $gxR = $GX['ratings'][(int)$it['id']] ?? null; $gxI = $GX['info'][(int)$it['id']] ?? null;
              if ($gxR || $gxI || isset($GX['hh'][(int)$it['id']])): ?>
              <div class="gx-meta">
                <?php if (isset($GX['hh'][(int)$it['id']])): ?><span class="gx-hhtag">⏰ Happy hour</span><?php endif; ?>
                <?php if ($gxR): ?><span class="gx-rt">★ <?= e(number_format($gxR[0], 1)) ?> <small>(<?= (int)$gxR[1] ?>)</small></span><?php endif; ?>
                <?php if ($gxI && $gxI['cal'] !== null): ?><span><?= (int)$gxI['cal'] ?> kcal</span><?php endif; ?>
                <?php if ($gxI && $gxI['video']): ?><span>▶ Video</span><?php endif; ?>
                <?php if ($gxR || $gxI): ?><a href="javascript:void(0)" onclick="itemInfo(<?= (int)$it['id'] ?>)">Details</a><?php endif; ?>
              </div>
            <?php endif; ?>
            <?php if ($tenant['show_descriptions'] && $L($it,'description')): ?>
              <div class="idesc"><?= e($L($it,'description')) ?></div>
            <?php endif; ?>
            <?php if (!empty($it['tags'])): ?>
              <div class="tagline">
                <?php foreach (array_slice(array_filter(array_map('trim', explode(',', $it['tags']))), 0, 4) as $tag): ?>
                  <span class="tagchip"><?= e($tag) ?></span>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
            <?php if ($tenant['show_prices']): ?>
              <div class="priceline">
                <span class="iprice"><span class="cur"><?= e($currency) ?></span><?= number_format($price,0) ?></span>
                <?php if ($it['discount_price'] > 0): ?><span class="strike"><?= e($currency).number_format($it['price'],0) ?></span><?php endif; ?>
                <?php if ($off > 0): ?><span class="off"><?= $off ?>% OFF</span><?php endif; ?>
                <?php if ($hasVar): ?><span class="onwards">onwards</span><?php endif; ?>
              </div>
            <?php endif; ?>
            <?php if ($canOrder && !$hasImg): ?>
              <?php if ($it['is_available']): ?>
                <button class="addbtn inline mt-2" onclick='openItem(<?= json_encode([
                  "id"=>(int)$it["id"],"name"=>$L($it,"name"),"price"=>(float)$price,
                  "veg"=>(int)$it["is_veg"],"variants"=>array_map(fn($v)=>["label"=>$v["label"],"price"=>(float)$v["price"]],$it["variants"]),
                  "addons"=>array_map(fn($a)=>["id"=>$a["id"],"name"=>$a["name"],"price"=>(float)$a["price"]],$it["addons"]),
                ], JSON_UNESCAPED_UNICODE) ?>)'><?= __('add') ?> <span class="pl">+</span></button>
              <?php else: ?><span class="soldout">Sold out</span><?php endif; ?>
            <?php endif; ?>
          </div>
          <?php if ($hasImg || ($canOrder && $it['is_available'])): ?>
          <div class="media <?= $hasImg?'':'noimgcol' ?>">
            <?php if ($hasImg): ?>
              <img src="<?= e(mediaUrl($it['image'])) ?>" class="thumb" loading="lazy" width="96" height="96" alt="<?= e($L($it,'name') . ' at ' . $tenant['restaurant_name'] . ($tenant['city'] ? ', ' . $tenant['city'] : '')) ?>">
            <?php endif; ?>
            <?php if ($canOrder && $hasImg): ?>
              <?php if ($it['is_available']): ?>
                <button class="addbtn" onclick='openItem(<?= json_encode([
                  "id"=>(int)$it["id"],"name"=>$L($it,"name"),"price"=>(float)$price,
                  "veg"=>(int)$it["is_veg"],"variants"=>array_map(fn($v)=>["label"=>$v["label"],"price"=>(float)$v["price"]],$it["variants"]),
                  "addons"=>array_map(fn($a)=>["id"=>$a["id"],"name"=>$a["name"],"price"=>(float)$a["price"]],$it["addons"]),
                ], JSON_UNESCAPED_UNICODE) ?>)'><?= __('add') ?> <span class="pl">+</span></button>
              <?php else: ?><span class="soldout">Sold out</span><?php endif; ?>
            <?php endif; ?>
          </div>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </section>
  <?php endforeach; ?>
</main>

<?php if ($showBranding): ?>
  <footer class="brand-foot"><?= e(POWERED_BY) ?></footer>
<?php endif; ?>

<?php if ($canOrder): ?>
<!-- ===== FLOATING CART ===== -->
<div class="cartbar" id="cartbar" onclick="openCart()">
  <span class="cl"><span class="cc" id="cartCount">0</span> <?= __('items') ?></span>
  <span class="cr"><span id="cartTotal"><?= e($currency) ?>0</span> · <?= __('place_order') ?> <i class="bi bi-arrow-right-circle-fill"></i></span>
</div>
<?php endif; ?>

<?php if (!empty($chatbotOn)): ?>
<!-- ===== MENU CHATBOT ===== -->
<style>
.ak-chat-fab{position:fixed;right:16px;bottom:<?= $canOrder ? '78px' : '18px' ?>;z-index:60;width:54px;height:54px;border-radius:50%;
  background:linear-gradient(135deg,var(--primary,#e63946),#c92b39);color:#fff;border:0;box-shadow:0 8px 22px rgba(20,24,36,.28);
  font-size:1.5rem;display:flex;align-items:center;justify-content:center;cursor:pointer;transition:.15s;}
.ak-chat-fab:active{transform:scale(.9);}
.ak-chat-panel{position:fixed;right:12px;bottom:12px;z-index:70;width:min(380px,calc(100vw - 24px));height:min(560px,80vh);
  background:#fff;border-radius:18px;box-shadow:0 18px 50px rgba(20,24,36,.32);display:none;flex-direction:column;overflow:hidden;}
.ak-chat-panel.open{display:flex;}
.ak-chat-head{background:linear-gradient(135deg,var(--primary,#e63946),#c92b39);color:#fff;padding:13px 16px;display:flex;align-items:center;justify-content:space-between;}
.ak-chat-head b{font-size:.95rem;} .ak-chat-head small{opacity:.85;font-size:.7rem;display:block;}
.ak-chat-x{background:transparent;border:0;color:#fff;font-size:1.3rem;line-height:1;cursor:pointer;}
.ak-chat-body{flex:1;overflow-y:auto;padding:14px;background:#f6f7fb;display:flex;flex-direction:column;gap:9px;}
.ak-msg{max-width:82%;padding:9px 12px;border-radius:14px;font-size:.86rem;line-height:1.4;white-space:pre-wrap;}
.ak-msg.bot{background:#fff;color:#1a1d29;border:1px solid #e8eaf1;align-self:flex-start;border-bottom-left-radius:4px;}
.ak-msg.me{background:var(--primary,#e63946);color:#fff;align-self:flex-end;border-bottom-right-radius:4px;}
.ak-msg.typing{color:#9aa1b2;font-style:italic;}
.ak-chat-foot{display:flex;gap:8px;padding:10px;border-top:1px solid #eee;background:#fff;}
.ak-chat-foot input{flex:1;border:1px solid #dcdfe8;border-radius:22px;padding:9px 14px;font-size:.88rem;outline:none;}
.ak-chat-foot button{background:var(--primary,#e63946);color:#fff;border:0;width:40px;height:40px;border-radius:50%;font-size:1.05rem;cursor:pointer;flex-shrink:0;}
.ak-chip-row{display:flex;flex-wrap:wrap;gap:6px;}
.ak-chip{font-size:.74rem;background:#fff;border:1px solid #e2e5ee;color:#444;border-radius:16px;padding:5px 11px;cursor:pointer;}
</style>
<button class="ak-chat-fab" id="akChatFab" onclick="akChatToggle()" aria-label="Ask about the menu"><i class="bi bi-chat-dots-fill"></i></button>
<div class="ak-chat-panel" id="akChatPanel">
  <div class="ak-chat-head">
    <div><b><?= e($tenant['restaurant_name']) ?></b><small><?= $lang==='gu' ? 'મેનુ વિશે પૂછો' : 'Ask me about the menu' ?></small></div>
    <button class="ak-chat-x" onclick="akChatToggle()">&times;</button>
  </div>
  <div class="ak-chat-body" id="akChatBody">
    <div class="ak-msg bot"><?= $lang==='gu' ? 'નમસ્તે! 🙏 મેનુ વિશે કંઈ પણ પૂછો — શાકાહારી, જૈન, ભાવ, બેસ્ટસેલર…' : 'Hi! 🙏 Ask me anything about the menu — veg, Jain, prices, bestsellers…' ?></div>
    <div class="ak-chip-row" id="akChatChips">
      <span class="ak-chip" onclick="akChatAsk(this.textContent)"><?= $lang==='gu' ? 'બેસ્ટસેલર શું છે?' : 'What are your bestsellers?' ?></span>
      <span class="ak-chip" onclick="akChatAsk(this.textContent)"><?= $lang==='gu' ? 'જૈન વિકલ્પ?' : 'Any Jain options?' ?></span>
      <span class="ak-chip" onclick="akChatAsk(this.textContent)">₹200 <?= $lang==='gu' ? 'ની અંદર?' : 'or less?' ?></span>
    </div>
  </div>
  <div class="ak-chat-foot">
    <input id="akChatInput" placeholder="<?= $lang==='gu' ? 'તમારો પ્રશ્ન…' : 'Type your question…' ?>" onkeydown="if(event.key==='Enter'){akChatAsk(this.value);}">
    <button onclick="akChatAsk(document.getElementById('akChatInput').value)"><i class="bi bi-send-fill"></i></button>
  </div>
</div>
<script>
(function(){
  const B='<?= e(BASE_URL) ?>', SLUG='<?= e($tenant['slug']) ?>', TOK='<?= e($tableToken ?? '') ?>';
  let busy=false;
  window.akChatToggle=function(){
    const p=document.getElementById('akChatPanel'), f=document.getElementById('akChatFab');
    const open=p.classList.toggle('open'); f.style.display=open?'none':'flex';
    if(open) setTimeout(()=>document.getElementById('akChatInput').focus(),100);
  };
  function add(text,cls){
    const b=document.getElementById('akChatBody');
    const d=document.createElement('div'); d.className='ak-msg '+cls; d.textContent=text;
    b.appendChild(d); b.scrollTop=b.scrollHeight; return d;
  }
  window.akChatAsk=function(q){
    q=(q||'').trim(); if(!q||busy) return;
    const chips=document.getElementById('akChatChips'); if(chips) chips.remove();
    document.getElementById('akChatInput').value='';
    add(q,'me'); busy=true;
    const t=add('…','bot typing');
    const body=new URLSearchParams({action:'ask',slug:SLUG,table:TOK,q:q});
    fetch(B+'/api/chat.php?action=ask',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:body})
      .then(r=>r.json()).then(res=>{
        t.classList.remove('typing');
        t.textContent=(res&&res.data&&res.data.answer)?res.data.answer:(res&&res.message)||'Sorry, please try again.';
      }).catch(()=>{t.classList.remove('typing');t.textContent='Network error — please try again.';})
      .finally(()=>{busy=false; document.getElementById('akChatBody').scrollTop=1e9;});
  };
})();
</script>
<?php endif; ?>

</div><!-- /wrap -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// ---- Fade-in on scroll ----
const io=new IntersectionObserver((es)=>{es.forEach(x=>{if(x.isIntersecting){x.target.classList.add('in');io.unobserve(x.target);}});},{threshold:.08});
document.querySelectorAll('.item').forEach(el=>io.observe(el));

// ---- Category scroll spy + smooth scroll ----
const cats=[...document.querySelectorAll('.cat-section')];
const navlinks=[...document.querySelectorAll('#catnav a')];
navlinks.forEach(a=>a.addEventListener('click',e=>{e.preventDefault();
  const t=document.querySelector(a.getAttribute('href'));
  const y=t.getBoundingClientRect().top+window.scrollY-70;
  window.scrollTo({top:y,behavior:'smooth'});}));
window.addEventListener('scroll',()=>{let cur=cats[0]?.id;
  for(const s of cats){if(s.getBoundingClientRect().top<130)cur=s.id;}
  navlinks.forEach(a=>{const on=a.getAttribute('href')==='#'+cur;a.classList.toggle('active',on);
    if(on){a.scrollIntoView({behavior:'smooth',inline:'center',block:'nearest'});}});},{passive:true});

// ---- Live search ----
document.getElementById('search').addEventListener('input',function(){
  const q=this.value.toLowerCase();
  document.querySelectorAll('.item').forEach(it=>{it.style.display=it.dataset.name.includes(q)?'':'none';});
  syncSections();});
// ---- Filter chips ----
let filters={veg:false,nonveg:false,jain:false,best:false};
document.querySelectorAll('.filterchip').forEach(c=>c.addEventListener('click',()=>{
  c.classList.toggle('on');filters[c.dataset.filter]=c.classList.contains('on');applyFilters();}));
function applyFilters(){document.querySelectorAll('.item').forEach(it=>{
  let ok=true;
  if(filters.veg&&it.dataset.veg!=='1')ok=false;
  if(filters.nonveg&&it.dataset.veg!=='0')ok=false;
  if(filters.jain&&it.dataset.jain!=='1')ok=false;
  if(filters.best&&it.dataset.best!=='1')ok=false;
  it.style.display=ok?'':'none';});syncSections();}
// hide a category header if all its items are filtered out
function syncSections(){document.querySelectorAll('.cat-section').forEach(s=>{
  const any=[...s.querySelectorAll('.item')].some(i=>i.style.display!=='none');
  s.style.display=any?'':'none';});}

// ---- v1.19 growth extras: smart / voice search, dish info ----
const GX=<?= json_encode([
  'f' => $GX['f'] ?? [], 'combos' => $GX['combos'] ?? [], 'upsell' => (object)($GX['upsell'] ?? []), 'info' => (object)($GX['info'] ?? []),
  'ratings' => (object)($GX['ratings'] ?? []), 'items' => (object)($GX['items'] ?? []), 'stamp' => $GX['stamp'] ?? null, 'referral' => $GX['referral'] ?? null,
  'vp' => (object)$gxVP, 'ap' => (object)$gxAP,
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP) ?>;
const GXB='<?= e(BASE_URL) ?>', GXSLUG='<?= e($tenant['slug']) ?>';
function gxEsc(s){return String(s==null?'':s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));}
function gxNorm(t){ return String(t||'').toLowerCase().normalize('NFKD').replace(/[\u0300-\u036f]/g,'')
  .replace(/ph/g,'f').replace(/w/g,'v').replace(/z/g,'j').replace(/q/g,'k').replace(/(sh|kh|gh|bh|dh|th|ch)/g,m=>m[0])
  .replace(/ee|ii|y/g,'i').replace(/oo|uu/g,'u').replace(/aa/g,'a').replace(/(.)\1+/g,'$1').replace(/[^a-z0-9\u0900-\u0dff ]/g,' '); }
if(GX.f.smart_search){
  // Smart search: every word must match name / translation / tags / description, spelling-tolerant.
  const srch=document.getElementById('search'), fresh=srch.cloneNode(true); srch.parentNode.replaceChild(fresh,srch);
  document.querySelectorAll('.item').forEach(it=>{ it.dataset.n2=gxNorm(it.dataset.s||it.dataset.name); });
  fresh.addEventListener('input',function(){
    const words=gxNorm(this.value).split(/\s+/).filter(Boolean), raw=this.value.toLowerCase().trim();
    document.querySelectorAll('.item').forEach(it=>{
      const ok=!words.length||(it.dataset.s||'').includes(raw)||words.every(w=>it.dataset.n2.includes(w));
      it.style.display=ok?'':'none'; });
    syncSections();
    const cb=document.querySelector('.gx-combos'); if(cb) cb.style.display=raw?'none':'';
  });
  const SR=window.SpeechRecognition||window.webkitSpeechRecognition, vb=document.getElementById('voiceBtn');
  if(SR&&vb){ vb.style.display='';
    window.voiceSearch=function(){
      const r=new SR(); r.lang=({gu:'gu-IN',hi:'hi-IN',mr:'mr-IN',ta:'ta-IN'})['<?= e($lang) ?>']||'en-IN'; r.interimResults=false;
      vb.classList.add('on'); r.onresult=e=>{ const t=e.results[0][0].transcript; fresh.value=t; fresh.dispatchEvent(new Event('input')); };
      r.onend=()=>vb.classList.remove('on'); r.onerror=()=>vb.classList.remove('on'); r.start(); };
  }
}
function gxInfoHtml(id){
  const inf=GX.info[id], rt=GX.ratings[id]; let h='';
  if(inf){
    if(inf.video){ const yt=inf.video.match(/(?:youtu\.be\/|v=|shorts\/)([\w-]{11})/);
      h+=yt?`<iframe class="gx-video" style="aspect-ratio:16/9;border:0" src="https://www.youtube-nocookie.com/embed/${yt[1]}" allowfullscreen loading="lazy"></iframe>`
           :`<video class="gx-video" src="${gxEsc(inf.video.startsWith('/')?GXB+inf.video:inf.video)}" controls playsinline preload="metadata"></video>`; }
    const bits=[]; if(inf.cal!=null) bits.push('🔥 '+inf.cal+' kcal'); if(inf.serves) bits.push('🍽️ Serves '+gxEsc(inf.serves));
    if(bits.length) h+=`<div class="mt-2">${bits.map(b=>`<span class="gx-chip">${b}</span>`).join('')}</div>`;
    if(inf.allergens&&inf.allergens.length) h+=`<div class="small mt-1"><b>Contains:</b> ${inf.allergens.map(gxEsc).join(', ')}</div>`;
  }
  if(rt) h+=`<div class="mt-2"><span class="gx-rt">★ ${rt[0]}</span> <small class="text-muted">(${rt[1]} ratings)</small><div id="gxRevs" class="small mt-1"></div></div>`;
  return h;
}
function gxLoadReviews(id){
  if(!GX.ratings[id]) return;
  fetch(GXB+'/api/diner.php?action=reviews&slug='+encodeURIComponent(GXSLUG)+'&item_id='+id).then(r=>r.json()).then(res=>{
    const b=document.getElementById('gxRevs'); if(!b||!res.data) return;
    b.innerHTML=res.data.reviews.filter(x=>x.comment).slice(0,5).map(x=>`<div class="border-top py-1"><span class="gx-rt">${'★'.repeat(x.rating)}</span> ${gxEsc(x.comment)} <span class="text-muted">— ${gxEsc(x.name)}</span></div>`).join('');
  }).catch(()=>{});
}
window.itemInfo=function(id){
  const it=GX.items[id]||{name:''};
  showModal(it.name,(it.img?`<img src="${gxEsc(it.img)}" style="width:100%;max-height:220px;object-fit:cover;border-radius:14px">`:'')+(gxInfoHtml(id)||'<div class="text-muted">No extra details.</div>'),null);
  gxLoadReviews(id);
};

<?php if ($canOrder): ?>
// ---- Cart (in-memory) ----
const CURRENCY='<?= e($currency) ?>';
const TABLE_TOKEN='<?= e($tableToken ?? '') ?>';
const SLUG='<?= e($tenant['slug']) ?>';
const COUPONS_ON=<?= $planFeat('coupons') ? 'true' : 'false' ?>; // plan feature
const DELIVERY_ON=<?= $planFeat('delivery') ? 'true' : 'false' ?>; // own delivery / takeaway pre-order (v1.18)
let DLINFO=null, dlCharge=0, dlLat='', dlLng='';
let cart=[];
let couponCode='';      // applied promo code (re-validated on every cart open)
let couponDiscount=0;   // server-computed discount amount
let loyaltyRedeem=0;    // client-side estimate of points discount (server is authoritative)
let loyaltyState={enabled:false,balance:0,min:0,redeemable:0,on:false};
function money(n){return CURRENCY+Number(n).toFixed(0);}
function openItem(it){
  let vhtml='';
  if(it.variants&&it.variants.length){vhtml='<div class="sheet-sec"><span class="lbl">Choose one</span>'+
    it.variants.map((v,i)=>`<label class="opt"><input class="form-check-input" type="radio" name="variant" value="${i}" ${i===0?'checked':''}><span class="oname">${v.label}</span><span class="oprice">${money(v.price)}</span></label>`).join('')+'</div>';}
  let ahtml='';
  if(it.addons&&it.addons.length){ahtml='<div class="sheet-sec"><span class="lbl">Add-ons</span>'+
    it.addons.map((a,i)=>`<label class="opt"><input class="form-check-input addon-chk" type="checkbox" value="${i}"><span class="oname">${a.name}</span><span class="oprice">+${money(a.price)}</span></label>`).join('')+'</div>';}
  const ginf=GX.info[it.id]||null;
  const shtml=(ginf&&ginf.spice)?'<div class="sheet-sec"><span class="lbl">Spice level</span><div class="d-flex flex-wrap gap-2">'+
    ['Mild','Medium','Spicy','Extra spicy'].map((s,i)=>`<label class="opt" style="flex:1;min-width:45%"><input class="form-check-input" type="radio" name="gxspice" value="${s}" ${i===1?'checked':''}><span class="oname">${['🙂','🌶️','🌶️🌶️','🔥'][i]} ${s}</span></label>`).join('')+'</div></div>':'';
  const ihtml=gxInfoHtml(it.id);
  const html=`${ihtml?'<div class="sheet-sec">'+ihtml+'</div>':''}${vhtml}${ahtml}${shtml}
    <div class="sheet-sec"><span class="lbl">Special instructions</span>
      <input id="itemNotes" class="fld" placeholder="e.g. less spicy, no onion"></div>
    <div class="sheet-sec"><span class="lbl">Quantity</span>
      <div class="qtyrow"><span style="font-weight:600">How many?</span>
        <div class="qtystep"><button type="button" onclick="qStep(-1)">−</button><span id="itemQty">1</span><button type="button" onclick="qStep(1)">+</button></div>
      </div></div>`;
  showModal(it.name,html,()=>{
    let variant=null,price=it.price;
    const vr=document.querySelector('input[name=variant]:checked');
    if(vr){variant=it.variants[vr.value];price=variant.price;}
    let addons=[];document.querySelectorAll('.addon-chk:checked').forEach(c=>{const a=it.addons[c.value];addons.push(a);price+=a.price;});
    const qty=Math.max(1,parseInt(document.getElementById('itemQty').textContent)||1);
    const sp=document.querySelector('input[name=gxspice]:checked');
    const line={id:it.id,name:it.name,variant:variant?variant.label:null,addons:addons,qty,price,notes:document.getElementById('itemNotes').value};
    if(sp) line.spice=sp.value;
    cart.push(line);
    renderCart();bsModal.hide();
    gxUpsell(it.id);
  },'<?= __('add_to_cart') ?>');
  gxLoadReviews(it.id);
}
// ---- Upsell: "Add these too?" after adding a dish ----
function gxUpsell(id){
  if(!GX.f.upsell) return;
  const inCart=new Set(cart.map(c=>+c.id));
  const list=(GX.upsell[id]||[]).map(x=>GX.items[x]).filter(x=>x&&x.avail&&!x.hasopt&&!inCart.has(+x.id)).slice(0,4);
  if(!list.length) return;
  setTimeout(()=>{
    showModal('<?= $lang==='gu' ? 'આ પણ ઉમેરશો?' : 'Add these too?' ?>',list.map(x=>`<div class="gx-up">${x.img?`<img src="${gxEsc(x.img)}">`:''}<div><div style="font-weight:600">${gxEsc(x.name)}</div><div class="small text-muted">${money(x.price)}</div></div>
      <button type="button" onclick="gxQuickAdd(${x.id},this)">+ <?= __('add') ?></button></div>`).join(''),null);
  },350);
}
window.gxQuickAdd=function(id,btn){
  const x=GX.items[id]; if(!x) return;
  const ex=cart.find(c=>+c.id===+id&&!c.variant&&!(c.addons||[]).length&&!c.combo_id);
  if(ex) ex.qty++; else cart.push({id:x.id,name:x.name,variant:null,addons:[],qty:1,price:x.price,notes:''});
  renderCart(); if(btn){ btn.disabled=true; btn.textContent='✓'; }
};
// ---- Combo / meal builder ----
window.openCombo=function(i){
  const c=GX.combos[i]; if(!c) return;
  const html=(c.description?`<div class="small text-muted mb-2">${gxEsc(c.description)}</div>`:'')+c.slots.map((s,k)=>`<div class="sheet-sec"><span class="lbl">${gxEsc(s.title)}</span>`+
    s.items.map((o,j)=>`<label class="opt"><input class="form-check-input" type="radio" name="cslot${k}" value="${o.id}" ${j===0?'checked':''}><span class="oname">${gxEsc(o.name)}</span></label>`).join('')+'</div>').join('')+
    `<div class="sheet-sec"><span class="lbl">Quantity</span><div class="qtyrow"><span style="font-weight:600">${money(c.price)} each</span>
      <div class="qtystep"><button type="button" onclick="qStep(-1)">−</button><span id="itemQty">1</span><button type="button" onclick="qStep(1)">+</button></div></div></div>`;
  showModal('🍱 '+c.name,html,()=>{
    const picks=c.slots.map((s,k)=>+(document.querySelector(`input[name=cslot${k}]:checked`)||{}).value);
    const names=picks.map((p,k)=>(c.slots[k].items.find(o=>o.id===p)||{}).name||'');
    const qty=Math.max(1,parseInt(document.getElementById('itemQty').textContent)||1);
    cart.push({combo_id:c.id,picks,id:picks[0],name:'🍱 '+c.name,variant:names.join(' + '),addons:[],qty,price:c.price,notes:''});
    renderCart();bsModal.hide();
  },'<?= __('add_to_cart') ?>');
};
window.qStep=function(d){const el=document.getElementById('itemQty');el.textContent=Math.max(1,(parseInt(el.textContent)||1)+d);};
function renderCart(){
  const count=cart.reduce((s,c)=>s+c.qty,0);
  const total=cart.reduce((s,c)=>s+c.qty*c.price,0);
  document.getElementById('cartCount').textContent=count;
  document.getElementById('cartTotal').textContent=money(total);
  document.getElementById('cartbar').classList.toggle('show',count>0);
}
function cartSubtotal(){return cart.reduce((s,c)=>s+c.qty*c.price,0);}
// ---- Reorder last order (this device) ----
function maybeShowReorder(){
  let last; try{ last=JSON.parse(localStorage.getItem('akLast_'+SLUG)||'null'); }catch(e){ return; }
  if(!last||!last.items||!last.items.length) return;
  if(last.at && (Date.now()-last.at) > 30*864e5) return;           // ignore older than 30 days
  const names=last.items.slice(0,3).map(i=>i.name).join(', ')+(last.items.length>3?'…':'');
  const bar=document.createElement('div');
  bar.style.cssText='margin:12px 16px;padding:11px 14px;border-radius:14px;background:#fff;border:1px solid var(--line,#e8eaf1);'+
    'box-shadow:var(--shadow-sm,0 4px 14px rgba(20,24,36,.06));display:flex;align-items:center;justify-content:space-between;gap:10px;';
  bar.innerHTML='<div style="min-width:0"><div style="font-weight:700;font-size:.86rem"><i class="bi bi-arrow-repeat"></i> '+
    '<?= $lang==='gu' ? 'ફરી ઓર્ડર કરો' : 'Order again' ?></div>'+
    '<div style="font-size:.74rem;color:var(--muted,#8a90a2);white-space:nowrap;overflow:hidden;text-overflow:ellipsis">'+esc(names)+'</div></div>'+
    '<button id="reorderBtn" style="flex-shrink:0;background:var(--primary,#e63946);color:#fff;border:0;border-radius:20px;padding:7px 16px;font-size:.8rem;font-weight:700;cursor:pointer"><?= $lang==='gu' ? 'ઉમેરો' : 'Add' ?></button>';
  const main=document.querySelector('main'); if(main) main.insertBefore(bar,main.firstChild);
  bar.querySelector('#reorderBtn').addEventListener('click',()=>{
    cart=last.items.map(i=>Object.assign({},i,{id:i.id,name:i.name,variant:i.variant||null,addons:i.addons||[],qty:i.qty||1,price:i.price,notes:i.notes||''}));
    renderCart(); openCart();
    const n=document.getElementById('custName'), m=document.getElementById('custMobile');
    if(n&&last.name) n.value=last.name; if(m&&last.mobile){ m.value=last.mobile; if(typeof loyaltyCheck==='function') loyaltyCheck(); }
    bar.remove();
  });
}
function esc(s){return String(s==null?'':s).replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));}
function openCart(){
  if(!cart.length){couponCode='';couponDiscount=0;return;}
  const rows=cart.map((c,i)=>`<div class="cart-line">
    <div><div class="cn">${c.name}</div><div class="csub">${c.variant?c.variant+' · ':''}${c.spice?'🌶️ '+c.spice+' · ':''}${c.qty} × ${money(c.price)}</div></div>
    <div class="d-flex align-items-center gap-2"><b>${money(c.qty*c.price)}</b><button class="cx" onclick="cart.splice(${i},1);renderCart();bsModal.hide();openCart();">×</button></div></div>`).join('');
  const subtotal=cartSubtotal();
  const form=`${rows}
    <div class="totrow"><span>Subtotal</span><span id="cartSub">${money(subtotal)}</span></div>
    <div class="d-flex gap-2 mt-2" style="${COUPONS_ON?'':'display:none!important'}">
      <input id="couponInput" class="fld mb-0 text-uppercase" placeholder="Have a coupon?" value="${couponCode}" style="flex:1">
      <button type="button" class="btn btn-outline-dark btn-sm px-3" onclick="applyCoupon(false)">Apply</button>
    </div>
    <div id="couponMsg" class="small mt-1"></div>
    <div class="totrow" id="discRow" style="display:none"><span>Discount</span><span id="discAmt" style="color:#1a7f37"></span></div>
    <div class="totrow" id="dlChargeRow" style="display:none"><span>Delivery charge</span><span></span></div>
    <div class="totrow" id="grandRow"><span>Total</span><span id="grandTotal">${money(subtotal)}</span></div>
    <div class="mt-3">
    <input id="custName" class="fld" placeholder="<?= __('your_name') ?>">
    <input id="custMobile" class="fld" placeholder="Mobile number" inputmode="numeric" oninput="loyaltyCheck();gxRewards()">
    <div id="loyaltyBox" class="small"></div>
    <div id="gxRewardBox" class="small"></div>
    ${GX.referral?`<div class="d-flex gap-2"><input id="gxRef" class="fld mb-0 text-uppercase" placeholder="Friend's invite code (first order)" value="${gxEsc(gxRefCode)}" style="flex:1"><button type="button" class="btn btn-outline-dark btn-sm px-3" onclick="gxRefCheck()">Apply</button></div><div id="gxRefMsg" class="small mt-1 mb-2"></div>`:''}
    ${GX.f.gift_cards?`<div class="d-flex gap-2"><input id="gxGift" class="fld mb-0 text-uppercase" placeholder="Gift card code (optional)" value="${gxEsc(gxGiftCode)}" style="flex:1"><button type="button" class="btn btn-outline-dark btn-sm px-3" onclick="gxGiftCheck()">Check</button></div><div id="gxGiftMsg" class="small mt-1 mb-2"></div>`:''}
    ${GX.f.my_orders?`<details class="small mb-2"><summary style="cursor:pointer;color:#667085">🎂 Add your birthday for a treat (optional)</summary><input id="gxBday" type="date" class="fld mt-1"></details>`:''}
    <select id="orderType" class="fld">
      <option value="dinein">Dine-in</option><option value="takeaway">Takeaway</option><option value="delivery">Delivery</option></select>
    <div id="dlBox"></div></div>`;
  showModal('<?= __('cart') ?>',form,placeOrder,'<?= __('place_order') ?>');
  dlCharge=0; initOrderType();
  // Re-validate any previously applied code against the current subtotal.
  if(couponCode){ applyCoupon(true); }
  loyaltyRedeem=0; loyaltyState.on=false; loyaltyCheck();
  gxRewardEst=0; gxPrefill(); gxRewards();
  if(gxRefCode) gxRefCheck(true);
}
// ---- Book a table ----
function bookTable(){
  const gu = <?= $lang==='gu' ? 'true':'false' ?>;
  const today = new Date().toISOString().slice(0,10);
  const html=`<div class="sheet-sec"><span class="lbl">${gu?'નામ':'Your name'}</span><input id="rvName" class="fld"></div>
    <div class="sheet-sec"><span class="lbl">${gu?'મોબાઈલ':'Mobile number'}</span><input id="rvMobile" class="fld" inputmode="numeric"></div>
    <div class="d-flex gap-2">
      <div class="sheet-sec" style="flex:1"><span class="lbl">${gu?'તારીખ':'Date'}</span><input id="rvDate" type="date" class="fld" min="${today}" value="${today}"></div>
      <div class="sheet-sec" style="flex:1"><span class="lbl">${gu?'સમય':'Time'}</span><input id="rvTime" type="time" class="fld"></div>
      <div class="sheet-sec" style="width:90px"><span class="lbl">${gu?'લોકો':'Guests'}</span><input id="rvPax" type="number" min="1" max="50" value="2" class="fld"></div>
    </div>
    <div class="sheet-sec"><span class="lbl">${gu?'નોંધ (વૈકલ્પિક)':'Note (optional)'}</span><input id="rvNote" class="fld" placeholder="${gu?'દા.ત. બર્થડે, બારી પાસે':'e.g. birthday, window seat'}"></div>`;
  showModal(gu?'ટેબલ બુક કરો':'Book a Table',html,function(){
    const name=document.getElementById('rvName').value.trim();
    const mobile=(document.getElementById('rvMobile').value||'').replace(/\D/g,'');
    const date=document.getElementById('rvDate').value, time=document.getElementById('rvTime').value;
    if(!name){ alert(gu?'નામ લખો':'Enter your name'); return; }
    if(mobile.length<10){ alert(gu?'સાચો મોબાઈલ નંબર લખો':'Enter a valid mobile number'); return; }
    if(!time){ alert(gu?'સમય પસંદ કરો':'Choose a time'); return; }
    const ok=document.getElementById('modalOk'); ok.disabled=true; ok.textContent=gu?'મોકલી રહ્યા છીએ…':'Sending…';
    fetch('<?= e(BASE_URL) ?>/api/reserve.php?action=create',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},
      body:new URLSearchParams({slug:SLUG,table:TABLE_TOKEN,name:name,mobile:mobile,date:date,time:time,party_size:document.getElementById('rvPax').value,note:document.getElementById('rvNote').value})})
      .then(r=>r.json()).then(res=>{
        if(res&&res.status==='success'){ showModal(gu?'થઈ ગયું!':'Requested!','<div class="text-center py-3"><div style="font-size:2.6rem">📅</div><p class="mt-2 mb-0">'+esc(res.message||'')+'</p></div>',null); }
        else { alert((res&&res.message)||'Please try again.'); ok.disabled=false; ok.textContent=gu?'બુક કરો':'Book'; }
      }).catch(()=>{ alert('Network error'); ok.disabled=false; ok.textContent=gu?'બુક કરો':'Book'; });
  },gu?'બુક કરો':'Book');
}
// ---- Table service (call waiter / bill / water / clean) ----
function serviceSheet(){
  const gu = <?= $lang==='gu' ? 'true':'false' ?>;
  const opts=[['call','🔔',gu?'વેઈટર બોલાવો':'Call Waiter'],['bill','🧾',gu?'બિલ મંગાવો':'Ask for Bill'],
              ['water','💧',gu?'પાણી':'Water'],['clean','🧹',gu?'ટેબલ સાફ કરો':'Clean Table']];
  const html='<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">'+
    opts.map(o=>`<button type="button" class="btn btn-light border" style="padding:16px 8px;font-weight:600" onclick="callService('${o[0]}')"><div style="font-size:1.6rem">${o[1]}</div>${o[2]}</button>`).join('')+'</div>';
  showModal(gu?'સેવા માટે':'Need something?',html,null);
}
window.callService=function(type){
  fetch('<?= e(BASE_URL) ?>/api/service.php?action=request',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},
    body:new URLSearchParams({slug:SLUG,table:TABLE_TOKEN,type:type})}).then(r=>r.json()).then(()=>{
      const gu=<?= $lang==='gu' ? 'true':'false' ?>;
      showModal(gu?'થઈ ગયું!':'Done!','<div class="text-center py-3"><div style="font-size:2.6rem">✅</div><p class="mt-2 mb-0">'+
        (gu?'સ્ટાફને જાણ કરી દીધી છે. થોડી વાર રાહ જુઓ.':'Our staff has been notified. Please wait a moment.')+'</p></div>',null);
    }).catch(()=>alert('Please try again.'));
};
// ---- Loyalty points in the cart ----
let loyaltyTimer;
function loyaltyCheck(){
  const m=(document.getElementById('custMobile')?.value||'').replace(/\D/g,'');
  const box=document.getElementById('loyaltyBox'); if(!box) return;
  if(m.length<10){ box.innerHTML=''; loyaltyRedeem=0; loyaltyState.on=false; updateCartTotals(); return; }
  clearTimeout(loyaltyTimer);
  loyaltyTimer=setTimeout(()=>{
    fetch('<?= e(BASE_URL) ?>/api/loyalty.php?action=balance&slug='+encodeURIComponent(SLUG)+'&mobile='+m+'&subtotal='+cartSubtotal())
      .then(r=>r.json()).then(res=>{
        const d=(res&&res.data)||{};
        if(!d.enabled){ box.innerHTML=''; return; }
        loyaltyState={enabled:true,balance:d.balance||0,min:d.min_redeem||0,redeemable:d.redeemable||0,on:loyaltyState.on};
        renderLoyaltyBox();
      }).catch(()=>{ box.innerHTML=''; });
  },350);
}
function renderLoyaltyBox(){
  const box=document.getElementById('loyaltyBox'); if(!box) return;
  const s=loyaltyState;
  if(s.redeemable>0){
    box.innerHTML='<label style="display:flex;align-items:center;gap:8px;background:#fff6e5;border:1px solid #ffe0a3;border-radius:10px;padding:8px 10px;margin:6px 0;cursor:pointer">'+
      '<input type="checkbox" id="lyRedeem" '+(s.on?'checked':'')+'>'+
      '<span>🎁 Use <b>'+s.redeemable+'</b> points to save <b>'+money(s.redeemable)+'</b> <span style="color:#8a90a2">(balance: '+s.balance+')</span></span></label>';
    box.querySelector('#lyRedeem').addEventListener('change',function(){
      loyaltyState.on=this.checked; loyaltyRedeem=this.checked?s.redeemable:0; updateCartTotals();
    });
    loyaltyRedeem=s.on?s.redeemable:0;
  } else if(s.balance>0){
    box.innerHTML='<div style="color:#8a90a2;margin:6px 0">⭐ You have '+s.balance+' points'+(s.balance<s.min?(' — earn '+(s.min-s.balance)+' more to redeem'):'')+'.</div>';
    loyaltyRedeem=0;
  } else { box.innerHTML=''; loyaltyRedeem=0; }
  updateCartTotals();
}
function updateCartTotals(){
  const subtotal=cartSubtotal();
  const sub=document.getElementById('cartSub'); if(sub) sub.textContent=money(subtotal);
  const dr=document.getElementById('discRow'), da=document.getElementById('discAmt'), gt=document.getElementById('grandTotal');
  const totalDisc=couponDiscount+(loyaltyRedeem||0)+(gxRewardEst||0);
  if(totalDisc>0){ if(dr) dr.style.display=''; if(da) da.textContent='−'+money(totalDisc); }
  else { if(dr) dr.style.display='none'; }
  const grand=Math.max(0,subtotal-totalDisc)+(dlCharge||0);
  const dcr=document.getElementById('dlChargeRow');
  if(dcr){ dcr.style.display=dlCharge>0?'':'none'; dcr.querySelector('span:last-child').textContent=money(dlCharge); }
  if(gt) gt.textContent=money(grand);
}
function applyCoupon(silent){
  const inp=document.getElementById('couponInput');
  const code=(inp?inp.value:couponCode).trim().toUpperCase();
  const msg=document.getElementById('couponMsg');
  const subtotal=cartSubtotal();
  if(!code){ couponCode=''; couponDiscount=0; if(msg) msg.innerHTML=''; updateCartTotals(); return; }
  fetch('<?= e(BASE_URL) ?>/api/coupon.php?action=apply',{method:'POST',headers:{'Content-Type':'application/json'},
    body:JSON.stringify({slug:SLUG,code:code,subtotal:subtotal})})
    .then(r=>r.json()).then(d=>{
      if(d.status==='success' && d.data && d.data.valid){
        couponCode=d.data.code; couponDiscount=Number(d.data.discount)||0;
        if(msg) msg.innerHTML='<span style="color:#1a7f37">✓ '+(d.data.message||'Coupon applied')+'</span>';
      } else {
        couponCode=''; couponDiscount=0;
        if(msg) msg.innerHTML=silent?'':'<span style="color:#e23744">'+((d.data&&d.data.message)||'Invalid coupon')+'</span>';
      }
      updateCartTotals();
    }).catch(()=>{ if(msg&&!silent) msg.innerHTML='<span style="color:#e23744">Could not check coupon</span>'; });
}
function placeOrder(){
  const name=document.getElementById('custName').value.trim();
  if(!name){document.getElementById('custName').focus();document.getElementById('custName').style.borderColor='#e23744';return;}
  const payload={slug:SLUG,table_token:TABLE_TOKEN,customer_name:name,
    customer_mobile:document.getElementById('custMobile').value,order_type:document.getElementById('orderType').value,
    coupon_code:couponCode,redeem_points:(loyaltyState.on?1:0),items:cart};
  gxPayload(payload);
  const dlErr=dlPayload(payload); if(dlErr){ alert(dlErr); return; }
  const okb=document.getElementById('modalOk');okb.disabled=true;okb.textContent='Placing…';
  fetch('<?= e(BASE_URL) ?>/api/order.php?action=place',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(payload)})
    .then(r=>r.json()).then(d=>{
      if(d.status==='success'){
        try{ localStorage.setItem('akLast_'+SLUG, JSON.stringify({items:cart, name:name,
          mobile:document.getElementById('custMobile').value, at:Date.now()})); }catch(e){}
        bsModal.hide();cart=[];couponCode='';couponDiscount=0;loyaltyRedeem=0;loyaltyState.on=false;renderCart();
        showFeedback(d.data.order_id,d.data);}
      else{ if(d.data&&d.data.need_otp){ const ob=document.getElementById('dlOtpRow'); if(ob){ ob.style.display=''; document.getElementById('dlOtp').focus(); } }
        alert(d.message||'Order failed');okb.disabled=false;okb.textContent='<?= __('place_order') ?>';}})
    .catch(()=>{alert('Network error');okb.disabled=false;okb.textContent='<?= __('place_order') ?>';});
}
function showFeedback(orderId,data){
  data=data||{};
  let pts='';
  if(data.points_used>0){ pts+=`<div style="color:#1a7f37;font-weight:600">🎁 ${data.points_used} points redeemed</div>`; }
  if(data.points_earned>0){ pts+=`<div style="background:#fff6e5;border:1px solid #ffe0a3;border-radius:12px;padding:8px 12px;margin:8px auto;display:inline-block">⭐ You earned <b>${data.points_earned}</b> points!`+
    (data.points_balance!=null?` <span style="color:#8a90a2">Balance: ${data.points_balance}</span>`:'')+`</div>`; }
  if(data.saved>0){ pts+=`<div style="color:#1a7f37;font-weight:600">🎁 You saved ${money(data.saved)} with your rewards</div>`; }
  if(data.gift_used>0){ pts+=`<div class="gx-box">🎁 Gift card used: <b>${money(data.gift_used)}</b>${data.due>0?' · Still to pay: <b>'+money(data.due)+'</b>':' · Fully paid ✓'}</div>`; }
  let payBtn='';
  if(data.pay_online && data.total>0){
    payBtn=`<button id="payNowBtn" class="btn btn-success w-100 mb-3" style="padding:12px;font-weight:700;font-size:1rem"
      onclick="payOnline(${orderId},${Number(data.total)})"><i class="bi bi-credit-card"></i> Pay ${money(data.total)} Online</button>
      <div class="text-muted small mb-2" style="margin-top:-6px">or pay at the counter</div>`;
  }
  const html=`<div class="text-center py-2">
    <div style="font-size:3rem;line-height:1">🎉</div>
    <h5 class="fw-bold mt-2"><?= __('order_placed') ?></h5>
    ${pts}
    ${payBtn}
    ${data.scheduled_for?`<div class="mb-2" style="color:#b54708;font-weight:600">⏰ Scheduled for ${esc(new Date(data.scheduled_for.replace(' ','T')).toLocaleString('en-IN',{weekday:'short',hour:'numeric',minute:'2-digit'}))}</div>`:''}
    ${data.track_url?`<a href="${esc(data.track_url)}" target="_blank" class="btn btn-outline-dark w-100 mb-3" style="padding:10px;font-weight:600">📍 Track your order</a>`:''}
    ${(GX.f.item_reviews&&data.token)?`<a href="${GXB}/r/review.php?t=${esc(data.token)}" target="_blank" class="btn btn-outline-warning w-100 mb-3" style="padding:10px;font-weight:600">⭐ Rate the dishes</a>`:''}
    <p class="text-muted mb-3"><?= __('rate_experience') ?></p>
    <div class="stars-wrap" id="stars">${[1,2,3,4,5].map(s=>`<i class="bi bi-star star" data-s="${s}" onclick="rate(${s},${orderId})"></i>`).join('')}</div></div>`;
  showModal('Thank you!',html,null);
}
// ---- Diner online payment (Razorpay) ----
function loadRzp(){ return new Promise((res,rej)=>{
  if(window.Razorpay) return res();
  const s=document.createElement('script'); s.src='https://checkout.razorpay.com/v1/checkout.js';
  s.onload=res; s.onerror=()=>rej(new Error('load')); document.head.appendChild(s); }); }
function payOnline(orderId,total){
  const btn=document.getElementById('payNowBtn'); if(btn){ btn.disabled=true; btn.textContent='Loading…'; }
  loadRzp().then(()=>
    fetch('<?= e(BASE_URL) ?>/api/pay.php?action=create_order',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},
      body:new URLSearchParams({slug:SLUG,table:TABLE_TOKEN,order_id:orderId})}).then(r=>r.json())
  ).then(res=>{
    if(!res||res.status!=='success'){ alert((res&&res.message)||'Could not start payment.'); if(btn){btn.disabled=false;btn.innerHTML='<i class="bi bi-credit-card"></i> Pay '+money(total)+' Online';} return; }
    const d=res.data;
    const rzp=new Razorpay({
      key:d.key_id, order_id:d.order_id, amount:d.amount, currency:d.currency, name:d.name,
      description:'Order payment', prefill:d.prefill||{},
      theme:{color:'<?= e($tenant['primary_color'] ?: '#e63946') ?>'},
      handler:function(resp){ verifyPay(orderId,resp,total); },
      modal:{ondismiss:function(){ if(btn){btn.disabled=false;btn.innerHTML='<i class="bi bi-credit-card"></i> Pay '+money(total)+' Online';}}}
    });
    rzp.on('payment.failed',function(){ alert('Payment failed. You can try again or pay at the counter.'); if(btn){btn.disabled=false;btn.innerHTML='<i class="bi bi-credit-card"></i> Pay '+money(total)+' Online';} });
    rzp.open();
  }).catch(()=>{ alert('Could not load the payment gateway.'); if(btn){btn.disabled=false;btn.innerHTML='<i class="bi bi-credit-card"></i> Pay '+money(total)+' Online';} });
}
function verifyPay(orderId,resp,total){
  fetch('<?= e(BASE_URL) ?>/api/pay.php?action=verify',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},
    body:new URLSearchParams({slug:SLUG,table:TABLE_TOKEN,order_id:orderId,
      razorpay_order_id:resp.razorpay_order_id,razorpay_payment_id:resp.razorpay_payment_id,razorpay_signature:resp.razorpay_signature})})
    .then(r=>r.json()).then(res=>{
      const btn=document.getElementById('payNowBtn');
      if(res&&res.status==='success'){ if(btn){ btn.className='btn btn-success w-100 mb-3'; btn.disabled=true; btn.innerHTML='<i class="bi bi-check-circle-fill"></i> Paid ✓'; } }
      else { alert((res&&res.message)||'Payment could not be verified.'); if(btn){btn.disabled=false;btn.innerHTML='<i class="bi bi-credit-card"></i> Pay '+money(total)+' Online';} }
    }).catch(()=>alert('Could not confirm payment. If money was deducted, please tell the restaurant.'));
}
window.rate=function(stars,orderId){
  document.querySelectorAll('.star').forEach((el,i)=>el.className='bi '+(i<stars?'bi-star-fill':'bi-star')+' star');
  const rev='<?= e($tenant['google_review_url']) ?>';
  fetch('<?= e(BASE_URL) ?>/api/order.php?action=feedback',{method:'POST',headers:{'Content-Type':'application/json'},
    body:JSON.stringify({order_id:orderId,slug:SLUG,rating:stars})}).then(()=>{});
  if(stars>=4&&rev){setTimeout(()=>location.href=rev,700);}  // smart routing: happy → Google review
  else{setTimeout(()=>{bsModal.hide();alert('Thank you for your feedback!');},700);}
}
// ---- Takeaway / delivery (v1.18): address, distance charge, time slot, COD OTP ----
function initOrderType(){
  const sel=document.getElementById('orderType'); if(!sel) return;
  if(TABLE_TOKEN){ sel.value='dinein'; }
  sel.addEventListener('change',renderDl);
  if(!DELIVERY_ON||TABLE_TOKEN){ return; }
  if(DLINFO){ prepSel(); renderDl(); return; }
  fetch('<?= e(BASE_URL) ?>/api/delivery.php?action=info&slug='+encodeURIComponent(SLUG)).then(r=>r.json()).then(res=>{
    if(res&&res.status==='success'){ DLINFO=res.data; prepSel(); renderDl(); }
  }).catch(()=>{});
}
function dlActive(){ const t=(document.getElementById('orderType')||{}).value; return !!(DLINFO&&!TABLE_TOKEN&&((t==='delivery'&&DLINFO.delivery)||(t==='takeaway'&&DLINFO.takeaway))); }
function prepSel(){
  const sel=document.getElementById('orderType'); if(!sel||!DLINFO) return;
  if(DLINFO.delivery||DLINFO.takeaway){ if(sel.value==='dinein') sel.value=DLINFO.delivery?'delivery':'takeaway'; }
}
function renderDl(){
  const box=document.getElementById('dlBox'); if(!box) return;
  const t=document.getElementById('orderType').value;
  dlCharge=0; updateCartTotals();
  if(!dlActive()){ box.innerHTML=''; return; }
  let h='';
  if(t==='delivery'){
    h+=`<textarea id="dlAddr" class="fld" rows="2" placeholder="Full delivery address (house no., street, area)"></textarea>
      <input id="dlLand" class="fld" placeholder="Landmark (optional)">
      ${DLINFO.has_location?`<button type="button" class="btn btn-sm btn-outline-dark w-100 mb-2" onclick="dlLocate()">📍 Use my current location (for exact charge)</button>`:''}
      <div id="dlMsg" class="small mb-2" style="color:#475467">${DLINFO.min_order>0?'Minimum order '+money(DLINFO.min_order)+'. ':''}${DLINFO.free_above>0?'Free delivery above '+money(DLINFO.free_above)+'.':''}</div>
      <div id="dlOtpRow" style="display:${DLINFO.cod_otp?'':'none'}"><div class="d-flex gap-2"><input id="dlOtp" class="fld mb-0" inputmode="numeric" maxlength="6" placeholder="WhatsApp OTP" style="flex:1">
        <button type="button" class="btn btn-sm btn-outline-success" id="dlOtpBtn" onclick="dlSendOtp()">Send OTP</button></div>
        <div class="small mt-1 mb-2" style="color:#8a90a2">Cash on delivery needs a one-time code on your WhatsApp.</div></div>`;
  }
  if((DLINFO.slots||[]).length){
    h+=`<select id="dlWhen" class="fld"><option value="">${t==='delivery'?'Deliver':'Pickup'}: as soon as possible</option>${DLINFO.slots.map(s=>`<option value="${esc(s.value)}">${esc(s.label)}</option>`).join('')}</select>`;
  }
  box.innerHTML=h;
  if(t==='delivery') dlQuote();
}
function dlLocate(){
  if(!navigator.geolocation){ alert('Location is not supported on this phone.'); return; }
  const m=document.getElementById('dlMsg'); if(m) m.textContent='Getting your location…';
  navigator.geolocation.getCurrentPosition(p=>{ dlLat=p.coords.latitude.toFixed(6); dlLng=p.coords.longitude.toFixed(6); dlQuote(); },
    ()=>{ if(m) m.textContent='Could not get location — please type your full address.'; },{enableHighAccuracy:true,timeout:15000});
}
function dlQuote(){
  const m=document.getElementById('dlMsg');
  fetch('<?= e(BASE_URL) ?>/api/delivery.php?action=quote&slug='+encodeURIComponent(SLUG)+'&subtotal='+cartSubtotal()+'&lat='+dlLat+'&lng='+dlLng).then(r=>r.json()).then(res=>{
    const d=res.data||{};
    dlCharge=res.status==='success'?(+d.charge||0):0; updateCartTotals();
    if(m){ m.style.color=res.status==='success'?'#1a7f37':'#e23744'; m.textContent=(res.message||'')+(d.km?' · about '+d.km+' km':''); }
  }).catch(()=>{});
}
function dlSendOtp(){
  const mob=(document.getElementById('custMobile').value||'').replace(/\D/g,'').slice(-10);
  if(mob.length<10){ alert('Enter your 10-digit mobile number first.'); document.getElementById('custMobile').focus(); return; }
  const b=document.getElementById('dlOtpBtn'); b.disabled=true;
  fetch('<?= e(BASE_URL) ?>/api/delivery.php?action=send_otp',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({slug:SLUG,mobile:mob})})
    .then(r=>r.json()).then(res=>{ alert(res.message||''); setTimeout(()=>{b.disabled=false;},30000); }).catch(()=>{ b.disabled=false; });
}
/** Adds delivery / schedule fields to the order. Returns an error text or ''. */
function dlPayload(p){
  if(!dlActive()) return '';
  const t=document.getElementById('orderType').value, when=document.getElementById('dlWhen');
  if(when&&when.value) p.schedule=when.value;
  if(t!=='delivery') return '';
  const a=(document.getElementById('dlAddr').value||'').trim();
  if(a.length<8){ document.getElementById('dlAddr').focus(); return 'Please enter your full delivery address.'; }
  if((document.getElementById('custMobile').value||'').replace(/\D/g,'').length<10){ document.getElementById('custMobile').focus(); return 'Please enter your mobile number for delivery.'; }
  p.delivery={address:a,landmark:document.getElementById('dlLand').value,lat:dlLat,lng:dlLng};
  const o=document.getElementById('dlOtp'); if(o&&o.value) p.otp=o.value.trim();
  return '';
}
// ---- v1.19 rewards in the cart: invite code, gift card, membership packs, stamp card ----
let gxRefCode='', gxGiftCode='', gxRewardEst=0, gxMe=null, gxRefOk=false, gxRewardTimer;
try{ const u=new URLSearchParams(location.search).get('ref'); if(u) localStorage.setItem('akRef_'+SLUG,u.toUpperCase()); gxRefCode=localStorage.getItem('akRef_'+SLUG)||''; }catch(e){}
function gxDiner(){ try{ return JSON.parse(localStorage.getItem('akDiner_'+SLUG)||'null'); }catch(e){ return null; } }
function gxPrefill(){ const d=gxDiner(), m=document.getElementById('custMobile'), n=document.getElementById('custName');
  if(d&&m&&!m.value){ m.value=d.mobile; if(n&&!n.value&&d.name) n.value=d.name; loyaltyCheck(); } }
window.gxRefCheck=function(silent){
  const i=document.getElementById('gxRef'), msg=document.getElementById('gxRefMsg'); if(!i) return;
  const code=i.value.trim().toUpperCase(); gxRefOk=false;
  if(!code){ if(msg) msg.innerHTML=''; gxRefCode=''; return; }
  fetch(GXB+'/api/diner.php?action=ref_check&slug='+encodeURIComponent(SLUG)+'&code='+encodeURIComponent(code)).then(r=>r.json()).then(res=>{
    gxRefOk=res.status==='success'; gxRefCode=gxRefOk?code:'';
    if(msg) msg.innerHTML=gxRefOk?'<span style="color:#1a7f37">✓ '+gxEsc(res.message)+' (if this is your first order)</span>':(silent?'':'<span style="color:#e23744">'+gxEsc(res.message)+'</span>');
  }).catch(()=>{});
};
window.gxGiftCheck=function(){
  const i=document.getElementById('gxGift'), msg=document.getElementById('gxGiftMsg'); if(!i) return;
  const code=i.value.trim().toUpperCase(); gxGiftCode='';
  if(!code){ msg.innerHTML=''; return; }
  fetch(GXB+'/api/diner.php?action=gift_check&slug='+encodeURIComponent(SLUG)+'&code='+encodeURIComponent(code)).then(r=>r.json()).then(res=>{
    if(res.status==='success'){ gxGiftCode=code; msg.innerHTML='<span style="color:#1a7f37">✓ '+gxEsc(res.message)+' — it will pay your bill.</span>'; }
    else msg.innerHTML='<span style="color:#e23744">'+gxEsc(res.message)+'</span>';
  }).catch(()=>{});
};
/** Packs / stamp reward need the guest's verified number (My orders). */
window.gxRewards=function(){
  const box=document.getElementById('gxRewardBox'); if(!box) return;
  const d=gxDiner(), m=(document.getElementById('custMobile').value||'').replace(/\D/g,'').slice(-10);
  gxRewardEst=0;
  if(!d||d.mobile!==m){ box.innerHTML=''; updateCartTotals(); return; }
  clearTimeout(gxRewardTimer);
  gxRewardTimer=setTimeout(()=>gxFetchMe().then(me=>{
    if(!me){ box.innerHTML=''; return; }
    let h='';
    (me.packs||[]).forEach(p=>{ const ln=cart.find(c=>+c.id===+p.item_id&&!c.combo_id); if(!ln||p.today<1) return;
      h+=`<label class="gx-box d-flex gap-2" style="cursor:pointer"><input type="checkbox" class="gxPack" data-v="${Math.min(p.today,ln.qty)*ln.price}" checked onchange="gxEst()"> <span>🎟️ Use <b>${gxEsc(p.plan)}</b> for ${Math.min(p.today,ln.qty)} × ${gxEsc(p.item)} (${p.left} left)</span></label>`; });
    const st=me.stamps; if(st&&st.balance>=st.target){
      h+=`<label class="gx-box d-flex gap-2" style="cursor:pointer"><input type="checkbox" id="gxStamp" checked onchange="gxEst()"> <span>🏅 Stamp card full! Use reward: <b>${gxEsc(st.reward)}</b></span></label>`; }
    else if(st){ h+=`<div class="text-muted mb-1">🏅 Stamps: ${st.balance}/${st.target}</div>`; }
    box.innerHTML=h; gxEst();
  }),300);
};
function gxFetchMe(){
  const d=gxDiner(); if(!d) return Promise.resolve(null);
  if(gxMe) return Promise.resolve(gxMe);
  return fetch(GXB+'/api/diner.php?action=me&slug='+encodeURIComponent(SLUG)+'&token='+encodeURIComponent(d.token)).then(r=>r.json()).then(res=>{
    if(res.status==='success'){ gxMe=res.data; return gxMe; }
    if(res.data&&res.data.relogin){ localStorage.removeItem('akDiner_'+SLUG); }
    return null; }).catch(()=>null);
}
window.gxEst=function(){
  let v=0; document.querySelectorAll('.gxPack:checked').forEach(x=>v+=+x.dataset.v||0);
  const s=document.getElementById('gxStamp');
  if(s&&s.checked&&gxMe&&gxMe.stamps){ const r=String(gxMe.stamps.reward||''); const mm=r.match(/[\d,.]+/); if(mm&&/off/i.test(r)) v+=parseFloat(mm[0].replace(/,/g,''))||0; }
  gxRewardEst=Math.min(v,cartSubtotal()); updateCartTotals();
};
function gxPayload(p){
  const d=gxDiner();
  if(d&&p.customer_mobile&&p.customer_mobile.replace(/\D/g,'').slice(-10)===d.mobile){
    p.diner_token=d.token;
    if(document.querySelector('.gxPack:checked')) p.use_membership=1;
    const s=document.getElementById('gxStamp'); if(s&&s.checked) p.use_stamp=1;
  }
  const r=document.getElementById('gxRef'); if(r&&r.value.trim()) p.ref_code=r.value.trim().toUpperCase();
  const g=document.getElementById('gxGift'); if(g&&g.value.trim()) p.gift_code=g.value.trim().toUpperCase();
  const b=document.getElementById('gxBday'); if(b&&b.value) p.birthday=b.value;
  gxMe=null;
}
// ---- My orders: OTP login, reorder, favourites, stamps, packs, invite ----
window.myOrders=function(){
  const d=gxDiner();
  if(!d){
    showModal('<?= $lang==='gu' ? 'મારા ઓર્ડર' : 'My orders' ?>',`<p class="small text-muted">See your past orders, reorder in one tap, and your rewards. We'll send a code to your WhatsApp.</p>
      <input id="gxM" class="fld" inputmode="numeric" placeholder="Mobile number">
      <button type="button" class="btn btn-outline-success w-100 mb-2" id="gxSend" onclick="gxOtp()">Send code on WhatsApp</button>
      <input id="gxO" class="fld" inputmode="numeric" maxlength="6" placeholder="6-digit code" style="display:none">`,gxVerify,'Verify');
    return;
  }
  gxMe=null;
  showModal('<?= $lang==='gu' ? 'મારા ઓર્ડર' : 'My orders' ?>','<div class="text-center text-muted py-4">Loading…</div>',null);
  gxFetchMe().then(me=>{
    if(!me){ myOrders(); return; }
    let h='';
    if(me.stamps){ const s=me.stamps; h+=`<div class="gx-box"><b>🏅 ${gxEsc(s.title||'Stamp card')}</b><div class="gx-stamps">${'●'.repeat(Math.min(s.balance,s.target))}${'○'.repeat(Math.max(0,s.target-s.balance))}</div><div class="small">${s.balance}/${s.target} · Reward: ${gxEsc(s.reward)}</div></div>`; }
    if(me.points!=null) h+=`<div class="gx-box">⭐ Loyalty points: <b>${me.points}</b></div>`;
    (me.packs||[]).forEach(p=>h+=`<div class="gx-box">🎟️ <b>${gxEsc(p.plan)}</b> — ${p.left} × ${gxEsc(p.item)} left · till ${gxEsc(p.expires_on)}</div>`);
    (me.gifts||[]).forEach(g=>h+=`<div class="gx-box">🎁 Gift card <b>${gxEsc(g.code)}</b> — ${money(g.balance)} <button type="button" class="btn btn-sm btn-link p-0" onclick="gxGiftCode='${gxEsc(g.code)}';bsModal.hide();">use</button></div>`);
    if(me.referral){ const msg=encodeURIComponent('Try '+document.title.split('|')[0].trim()+'! '+me.referral.friend_text+' on your first order with my code '+me.referral.code+': '+me.referral.link);
      h+=`<div class="gx-box">🤝 <b>Invite friends</b> — they get ${gxEsc(me.referral.friend_text)}, you get ${gxEsc(me.referral.reward_text)}.<br>Your code: <b>${gxEsc(me.referral.code)}</b>
        <a class="btn btn-sm btn-success mt-1 w-100" target="_blank" href="https://wa.me/?text=${msg}"><i class="bi bi-whatsapp"></i> Share on WhatsApp</a></div>`; }
    const fav=(me.favourites||[]).map(id=>GX.items[id]).filter(x=>x&&x.avail);
    if(fav.length) h+=`<div class="fw-bold mt-2">❤️ Your favourites</div>`+fav.map(x=>`<div class="gx-up">${x.img?`<img src="${gxEsc(x.img)}">`:''}<div>${gxEsc(x.name)}<div class="small text-muted">${money(x.price)}</div></div>`+
      (x.hasopt?`<button type="button" onclick="bsModal.hide();document.querySelector('.item[data-id=&quot;${x.id}&quot;]')?.scrollIntoView({behavior:'smooth',block:'center'})">See</button>`:`<button type="button" onclick="gxQuickAdd(${x.id},this)">+ <?= __('add') ?></button>`)+`</div>`).join('');
    if((me.orders||[]).length) h+=`<div class="fw-bold mt-3">🧾 Recent orders</div>`+me.orders.map((o,k)=>`<div class="gx-box"><div class="d-flex"><b>#${gxEsc(o.order_no)}</b><span class="ms-auto">${money(o.total)}</span></div>
      <div class="small text-muted">${gxEsc(o.created_at.slice(0,16))} · ${gxEsc(o.status)}</div><div class="small">${o.items.map(i=>gxEsc(i.qty+'× '+i.item_name)).join(', ')}</div>
      <button type="button" class="btn btn-sm btn-dark mt-1" onclick="gxReorder(${k})"><i class="bi bi-arrow-repeat"></i> Order again</button></div>`).join('');
    else h+='<div class="text-muted small mt-2">No orders yet with this number.</div>';
    const p=me.profile||{};
    h+=`<details class="mt-3"><summary class="fw-bold" style="cursor:pointer">👤 My details</summary>
      <input id="gxPn" class="fld mt-2" placeholder="Name" value="${gxEsc(p.name)}">
      <label class="small">Birthday</label><input id="gxPb" type="date" class="fld" value="${gxEsc(p.birthday||'')}">
      <label class="small">Anniversary</label><input id="gxPa" type="date" class="fld" value="${gxEsc(p.anniversary||'')}">
      <label class="small d-flex gap-2 mb-2"><input type="checkbox" id="gxPo" ${+p.opt_out?'checked':''}> Don't send me offers</label>
      <button type="button" class="btn btn-sm btn-primary" onclick="gxProfile()">Save</button>
      <button type="button" class="btn btn-sm btn-link text-danger" onclick="gxLogout()">Log out</button></details>`;
    document.querySelector('#akModal .modal-body').innerHTML=h;
  });
};
window.gxOtp=function(){
  const m=(document.getElementById('gxM').value||'').replace(/\D/g,'').slice(-10);
  if(m.length<10){ alert('Enter your 10-digit mobile number.'); return; }
  const b=document.getElementById('gxSend'); b.disabled=true;
  fetch(GXB+'/api/diner.php?action=otp_send',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({slug:SLUG,mobile:m})}).then(r=>r.json()).then(res=>{
    alert(res.message||''); if(res.status==='success'){ document.getElementById('gxO').style.display=''; document.getElementById('gxO').focus(); }
    setTimeout(()=>{b.disabled=false;},30000);
  }).catch(()=>{ b.disabled=false; });
};
function gxVerify(){
  const m=(document.getElementById('gxM').value||'').replace(/\D/g,'').slice(-10), o=(document.getElementById('gxO').value||'').trim();
  if(!o){ gxOtp(); return; }
  fetch(GXB+'/api/diner.php?action=otp_verify',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({slug:SLUG,mobile:m,otp:o})}).then(r=>r.json()).then(res=>{
    if(res.status!=='success'){ alert(res.message||'Wrong code'); return; }
    localStorage.setItem('akDiner_'+SLUG,JSON.stringify({token:res.data.token,mobile:res.data.mobile})); gxMe=null; myOrders();
  }).catch(()=>alert('Network error'));
}
window.gxReorder=function(k){
  const o=gxMe&&gxMe.orders[k]; if(!o) return; let skipped=0;
  o.items.forEach(i=>{
    const x=GX.items[i.item_id]; if(!x||!x.avail||String(i.item_name).indexOf('🍱')===0){ skipped++; return; }
    let price=x.price, variant=null, addons=[];
    if(i.variant_label){ const vp=(GX.vp[i.item_id]||{})[i.variant_label]; if(vp==null){ skipped++; return; } price=vp; variant=i.variant_label; }
    try{ (JSON.parse(i.addons_json||'[]')||[]).forEach(a=>{ const ap=(GX.ap[i.item_id]||{})[a.name]; if(ap!=null){ addons.push({id:a.id,name:a.name,price:ap}); price+=ap; } }); }catch(e){}
    cart.push({id:x.id,name:x.name,variant,addons,qty:+i.qty||1,price,notes:''});
  });
  renderCart(); bsModal.hide(); if(skipped) alert(skipped+' item(s) are not available now.'); if(cart.length) setTimeout(openCart,400);
};
window.gxProfile=function(){
  const d=gxDiner(); if(!d) return;
  fetch(GXB+'/api/diner.php?action=profile',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({slug:SLUG,token:d.token,name:document.getElementById('gxPn').value,
    birthday:document.getElementById('gxPb').value,anniversary:document.getElementById('gxPa').value,opt_out:document.getElementById('gxPo').checked?1:0})}).then(r=>r.json()).then(res=>alert(res.message||''));
};
window.gxLogout=function(){
  const d=gxDiner(); if(d) fetch(GXB+'/api/diner.php?action=logout',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({slug:SLUG,token:d.token})}).catch(()=>{});
  localStorage.removeItem('akDiner_'+SLUG); gxMe=null; bsModal.hide();
};
maybeShowReorder();
<?php endif; ?>

// ---- Bottom-sheet modal helper ----
let bsModal;
function showModal(title,body,onOk,okText){
  let el=document.getElementById('akModal');
  if(!el){el=document.createElement('div');el.id='akModal';el.className='modal fade aksheet';
    el.innerHTML=`<div class="modal-dialog modal-dialog-scrollable"><div class="modal-content">
      <div class="modal-header"><h6 class="modal-title"></h6><button class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body"></div>
      <div class="modal-footer"><button class="btn btn-primary" id="modalOk"></button></div></div></div>`;
    document.body.appendChild(el);bsModal=new bootstrap.Modal(el);}
  el.querySelector('.modal-title').textContent=title;
  el.querySelector('.modal-body').innerHTML=body;
  const ok=el.querySelector('#modalOk');
  ok.disabled=false;
  ok.textContent=okText||'<?= __('add_to_cart') ?>';
  ok.parentElement.style.display=onOk?'':'none';
  ok.onclick=onOk||null;
  bsModal.show();
}

// ---- PWA service worker ----
if('serviceWorker' in navigator){navigator.serviceWorker.register('<?= e(BASE_URL) ?>/r/sw.js').catch(()=>{});}
</script>
</body>
</html>
