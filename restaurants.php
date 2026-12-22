<?php
/**
 * Restaurant directory (v1.21, feature 87) — /restaurants and /restaurants/{city}.
 * Lists live restaurants (active, indexable, not hidden by the owner, plan allows it).
 */
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/seo.php';
checkMaintenance();

$site = getSetting('site_name', 'AK Menu System');
$primary = getSetting('primary_color', '#e63946');
$secondary = getSetting('secondary_color', '#1d3557');
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$citySlug = strtolower(trim((string)($_GET['city'] ?? '')));
$q = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 60);
$dirSlug = fn($c) => trim(preg_replace('/[^a-z0-9]+/', '-', strtolower((string)$c)), '-');

$all = [];
try {
    $all = db_all('SELECT id, restaurant_name, slug, logo, city, address, ordering_mode FROM ' . tbl('tenants') . " t
                   WHERE status = 'active' AND allow_indexing = 1 AND slug <> '' AND (expiry_date IS NULL OR expiry_date >= CURDATE())
                   AND NOT EXISTS (SELECT 1 FROM " . tbl('tenant_settings') . " s WHERE s.tenant_id = t.id AND s.k = 'dir_hide' AND s.v = '1')
                   ORDER BY restaurant_name LIMIT 3000");
} catch (Throwable $ex) { $all = []; }
$all = array_values(array_filter($all, fn($r) => planHasFeature((int)$r['id'], 'directory_listing')));

$cities = [];
foreach ($all as $r) { $c = trim((string)$r['city']); if ($c !== '') { $k = $dirSlug($c); $cities[$k] = ['name' => $cities[$k]['name'] ?? $c, 'n' => ($cities[$k]['n'] ?? 0) + 1]; } }
uasort($cities, fn($a, $b) => $b['n'] <=> $a['n']);

$cityName = '';
if ($citySlug !== '') {
    if (!isset($cities[$citySlug])) { http_response_code(404); require __DIR__ . '/404.php'; exit; }
    $cityName = $cities[$citySlug]['name'];
    $all = array_values(array_filter($all, fn($r) => $dirSlug($r['city']) === $citySlug));
}
if ($q !== '') { $all = array_values(array_filter($all, fn($r) => mb_stripos($r['restaurant_name'] . ' ' . $r['city'] . ' ' . $r['address'], $q) !== false)); }

// Average rating per restaurant (real feedback only).
$ratings = [];
if ($all) {
    try {
        $ids = implode(',', array_map(fn($r) => (int)$r['id'], array_slice($all, 0, 600)));
        foreach (db_all('SELECT tenant_id, COUNT(*) c, AVG(rating) a FROM ' . tbl('feedback') . " WHERE tenant_id IN ($ids) GROUP BY tenant_id") as $f) { $ratings[(int)$f['tenant_id']] = $f; }
    } catch (Throwable $ex) { }
}
$siteOn = [];
foreach (array_slice($all, 0, 600) as $r) { $siteOn[(int)$r['id']] = planHasFeature((int)$r['id'], 'mini_website') && tset((int)$r['id'], 'site_on', '1') === '1'; }

$title = $cityName !== '' ? "Restaurants in $cityName – Menu, Prices & Online Order" : 'Restaurants near you – Menus, Prices & Online Order';
$path = 'restaurants' . ($citySlug !== '' ? '/' . $citySlug : '');
$meta = [
    'title' => seoTitleWithSite($title, $site),
    'description' => seoTrim(($cityName !== '' ? count($all) . " restaurants, cafés and food places in $cityName" : count($all) . ' restaurants and cafés') . ' with full menus, prices, photos and online ordering. Updated ' . date('M Y') . '.', 155),
    'canonical' => absUrl($path),
    'robots' => $q !== '' || !$all ? 'noindex,follow' : 'index,follow',
];
$list = [];
foreach (array_slice($all, 0, 50) as $i => $r) { $list[] = ['@type' => 'ListItem', 'position' => $i + 1, 'url' => publicMenuUrl($r['slug']), 'name' => $r['restaurant_name']]; }
$ld = [['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => $title, 'itemListElement' => $list],
       jsonldBreadcrumb(array_filter([['Home', absUrl('')], ['Restaurants', absUrl('restaurants')], $cityName !== '' ? [$cityName, absUrl($path)] : null]))];

render_landing_head($meta, $primary, $secondary, $site, $ld);
?>
<style>
.dir-search{display:flex;gap:.5rem;max-width:520px;margin:0 auto}.dir-search input{flex:1;border:0;border-radius:12px;padding:.75rem 1rem;font-size:1rem}
.dir-search button{border:0;border-radius:12px;padding:.7rem 1.2rem;font-weight:700;background:#fff;color:var(--s)}
.dir-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:.8rem;margin:1rem 0 2rem}
.dir-card{border:1px solid var(--line);border-radius:16px;padding:.9rem;display:flex;gap:.8rem;align-items:flex-start;background:#fff}
.dir-card img,.dir-card .ph{width:58px;height:58px;border-radius:12px;object-fit:cover;background:var(--soft);display:grid;place-items:center;font-size:1.5rem;flex:none}
.dir-card h3{font-size:1rem;margin:0 0 .15rem}.dir-card small{color:var(--muted)}
.dir-card .acts{margin-top:.45rem;display:flex;gap:.4rem;flex-wrap:wrap}.dir-card .acts a{font-size:.82rem;font-weight:700;border-radius:8px;padding:.3rem .6rem;background:var(--soft);color:var(--ink)}
.dir-card .acts a.p{background:var(--p);color:#fff}.star{color:#f5a524}
</style>
<header class="lp-hero"><div class="wrap">
  <div class="eyebrow">🍽️ <?= $cityName !== '' ? $e($cityName) : 'All cities' ?></div>
  <h1><?= $cityName !== '' ? 'Restaurants in ' . $e($cityName) : 'Find restaurants &amp; menus' ?></h1>
  <p class="lead">See menus with prices, photos and order online — no app needed.</p>
  <form class="dir-search" method="get" action="<?= $e(absUrl($path)) ?>"><input name="q" value="<?= $e($q) ?>" placeholder="Search restaurant or area" aria-label="Search"><button>Search</button></form>
</div></header>
<main class="wrap lp-main">
  <?php if ($cities): ?><div class="city-grid"><a class="city-chip" href="<?= $e(absUrl('restaurants')) ?>"<?= $citySlug === '' ? ' style="border-color:var(--p);color:var(--p)"' : '' ?>>All</a>
    <?php foreach (array_slice($cities, 0, 30, true) as $k => $c): ?><a class="city-chip" href="<?= $e(absUrl('restaurants/' . $k)) ?>"<?= $k === $citySlug ? ' style="border-color:var(--p);color:var(--p)"' : '' ?>><?= $e($c['name']) ?> (<?= (int)$c['n'] ?>)</a><?php endforeach; ?></div><?php endif; ?>
  <?php if (!$all): ?><p style="text-align:center;color:var(--muted);padding:2rem 0">No restaurants found<?= $q !== '' ? ' for “' . $e($q) . '”' : '' ?>.</p><?php endif; ?>
  <div class="dir-grid">
  <?php foreach (array_slice($all, 0, 600) as $r): $rt = $ratings[(int)$r['id']] ?? null; ?>
    <div class="dir-card">
      <?php if ($r['logo']): ?><img src="<?= $e(mediaUrl($r['logo'])) ?>" alt="<?= $e($r['restaurant_name']) ?>" loading="lazy"><?php else: ?><span class="ph">🍽️</span><?php endif; ?>
      <div><h3><a href="<?= $e(publicMenuUrl($r['slug'])) ?>" style="color:var(--ink)"><?= $e($r['restaurant_name']) ?></a></h3>
        <small><?= $e(trim(mb_substr((string)$r['address'], 0, 60) . ($r['city'] ? ', ' . $r['city'] : ''), ', ')) ?></small>
        <?php if ($rt && (int)$rt['c'] > 0): ?><div><span class="star">★</span> <?= number_format((float)$rt['a'], 1) ?> <small>(<?= (int)$rt['c'] ?>)</small></div><?php endif; ?>
        <div class="acts"><a class="p" href="<?= $e(publicMenuUrl($r['slug'])) ?>"><?= $r['ordering_mode'] === 'direct' ? 'Menu &amp; order' : 'Menu' ?></a>
          <?php if (!empty($siteOn[(int)$r['id']])): ?><a href="<?= $e(siteUrl($r)) ?>">Website</a><?php endif; ?></div></div>
    </div>
  <?php endforeach; ?>
  </div>
  <div class="lp-cta-band"><h2 style="margin-top:0">Own a restaurant?</h2><p>Get your QR menu, online ordering and a free listing here.</p><a class="btn-cta" href="<?= $e(absUrl('signup.php')) ?>">Start Free</a></div>
</main>
<?php render_landing_foot($site); ?>
