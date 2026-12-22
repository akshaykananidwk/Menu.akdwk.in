<?php
/**
 * Programmatic SEO landing page:
 *   /digital-menu/{city}   — city page (from seo_cities)
 *   /digital-menu/{state}  — state page listing its cities
 * Unique content, live restaurant listings, LocalBusiness + Service + FAQ +
 * Breadcrumb JSON-LD. Server-rendered.
 */
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/seo.php';
checkMaintenance();
seedSeoCitiesIfEmpty();

$slug = strtolower(trim((string)($_GET['slug'] ?? '')));
$site = getSetting('site_name', 'AK Menu System');
$primary = getSetting('primary_color', '#e63946');
$secondary = getSetting('secondary_color', '#1d3557');
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

$city = getSeoCity($slug);

// Is it a state slug?
$isState = false; $stateName = '';
if (!$city) {
    try {
        $stateName = (string)db_val('SELECT state FROM ' . tbl('seo_cities') . ' WHERE LOWER(REPLACE(state," ","-")) = :s AND is_active=1 LIMIT 1', [':s' => $slug]);
    } catch (Throwable $e2) { $stateName = ''; }
    if ($stateName !== '') { $isState = true; }
}

if (!$city && !$isState) {
    require __DIR__ . '/404.php';
    exit;
}

$canonicalPath = 'digital-menu/' . $slug;

// -------------------------------------------------------------- STATE PAGE ----
if ($isState) {
    try { $cities = db_all('SELECT * FROM ' . tbl('seo_cities') . ' WHERE state = :st AND is_active=1 ORDER BY priority DESC', [':st' => $stateName]); }
    catch (Throwable $e2) { $cities = []; }
    $meta = [
        'title'       => "QR Code Menu for Restaurants in $stateName (" . date('Y') . ") | $site",
        'description' => seoTrim("✓ Free 7-day trial" . (seoStartingPrice() ? " · Plans from " . seoStartingPrice() : '')
                         . ". QR menu & online ordering for restaurants in " . count($cities) . (count($cities) === 1 ? " city" : " cities") . " of $stateName. AI builds your menu from a photo →", 155),
        'canonical'   => absUrl($canonicalPath),
        'og_type'     => 'website',
    ];
    $h1 = "Digital Menu &amp; QR Code Ordering in $stateName";
    render_landing_head($meta, $primary, $secondary, $site, [
        jsonldBreadcrumb([[ 'Home', absUrl('') ], [ $stateName, absUrl($canonicalPath) ]]),
    ]);
    ?>
    <header class="lp-hero"><div class="wrap">
        <div class="eyebrow">📍 <?= $e($stateName) ?>, India</div>
        <h1><?= $h1 ?></h1>
        <p class="lead">Turn your <?= $e($stateName) ?> restaurant's menu into a smart QR code menu with online ordering — in minutes. Free 7-day trial.</p>
        <a href="<?= $e(absUrl('signup.php')) ?>" class="btn-cta">Start Free Trial</a>
    </div></header>
    <main class="wrap lp-main">
        <p>Restaurants across <strong><?= $e($stateName) ?></strong> are switching to digital QR menus with <?= $e($site) ?>. Pick your city below to learn more, or start your free trial now.</p>
        <h2>Cities we serve in <?= $e($stateName) ?></h2>
        <div class="city-grid">
            <?php foreach ($cities as $c): ?>
                <a class="city-chip" href="<?= $e(absUrl('digital-menu/' . $c['slug'])) ?>"><?= $e($c['city_name']) ?></a>
            <?php endforeach; ?>
        </div>
    </main>
    <?php
    render_landing_foot($site);
    exit;
}

// --------------------------------------------------------------- CITY PAGE ----
$restaurants = cityRestaurants($city['city_name']);
$liveCount   = count($restaurants);
try { $liveCount = (int)db_val('SELECT COUNT(*) FROM ' . tbl('tenants') . " WHERE status='active' AND allow_indexing=1 AND city = :c", [':c' => $city['city_name']]); }
catch (Throwable $e2) {}
$nearby = nearbyCities($city);
$faq    = cityFaq($city);
// v1.22: hand-written local section for the towns around Dwarka, and nearby = closest by distance.
$local  = seoCityLocal()[$city['slug']] ?? null;
if ($local && !empty($city['latitude']) && !empty($city['longitude'])) {
    try {
        $near = db_all('SELECT city_name, slug, state, latitude, longitude FROM ' . tbl('seo_cities') . ' WHERE is_active = 1 AND slug <> :s AND latitude IS NOT NULL AND state = :st', [':s' => $city['slug'], ':st' => $city['state']]);
        $la = (float)$city['latitude']; $lo = (float)$city['longitude'];
        foreach ($near as &$n) { $n['km'] = (int)round(111 * sqrt(pow((float)$n['latitude'] - $la, 2) + pow(((float)$n['longitude'] - $lo) * cos(deg2rad($la)), 2))); }
        unset($n);
        usort($near, fn($a, $b) => $a['km'] <=> $b['km']);
        if ($near) { $nearby = array_slice($near, 0, 8); }
    } catch (Throwable $e2) { }
    // Keep only the generic questions the page body doesn't already answer (price, Gujarati).
    $faq = array_values(array_filter($faq, fn($f) => stripos($f[0], 'How much') === 0 || stripos($f[0], 'Gujarati') !== false));
    // Confirmed by the owner (v1.22.2). The WhatsApp part shows only when a support WhatsApp number is set.
    $faq[] = ["Is there local support for restaurants in {$city['city_name']}?", "Yes. $site is run from Dwarka, Gujarat"
        . (trim((string)getSetting('support_whatsapp', '')) !== '' ? '. Setup help and support are available on WhatsApp in Gujarati and English.' : '.')];
}
$cityTypes = seoCuisineTypes();
$content = $local ? cityLocalExtraHtml($city, $liveCount) : cityLandingHtml($city, $liveCount);   // v1.22 local towns: own text
$cityName = $city['city_name'];
$stateSlug = strtolower(str_replace(' ', '-', (string)$city['state']));

// Titles/descriptions that were auto-saved by the old seeder are NOT custom text:
// ignore them so every city uses the current (better) templates. Anything the
// admin really wrote in SEO Manager still wins.
$customTitle = trim((string)($city['meta_title'] ?? ''));
if (stripos($customTitle, 'Digital Menu & QR Code Ordering in') === 0) { $customTitle = ''; }
$customDesc  = trim((string)($city['meta_description'] ?? ''));
if (stripos($customDesc, 'Create a QR code menu for your') === 0) { $customDesc = ''; }
$city['meta_title'] = $customTitle; $city['meta_description'] = $customDesc;

$meta = [
    // Written for clicks: who it is for + city + year in the title; free trial,
    // real benefit, starting price and a call to action in the description.
    'title'       => $city['meta_title'] ?: ($local ? "QR Menu for Restaurants in $cityName (" . date('Y') . ") – Free Trial | $site" : "QR Code Menu for $cityName Restaurants (" . date('Y') . ") | $site"),
    'description' => $city['meta_description'] ?: seoTrim("✓ Free 7-day trial" . (seoStartingPrice() ? " · Plans from " . seoStartingPrice() : '')
                         . ". QR menu for $cityName restaurants & cafés — guests scan, order & pay by phone. AI builds your menu from a photo. Start in 5 min →", 155),
    'canonical'   => absUrl($canonicalPath),
    'og_type'     => 'website',
];
$h1 = $city['h1'] ?: ($local ? "QR Menu &amp; Ordering for Restaurants in " . htmlspecialchars($cityName, ENT_QUOTES) : "Digital Menu &amp; QR Code Ordering System in $cityName");
if ($local && stripos((string)$city['h1'], 'Digital Menu & QR Code Ordering System in') === 0) { $h1 = "QR Menu &amp; Ordering for Restaurants in " . htmlspecialchars($cityName, ENT_QUOTES); }

// JSON-LD: Service (areaServed city) + FAQPage + Breadcrumb
$ld = [
    [
        '@context' => 'https://schema.org', '@type' => 'Service',
        'name' => "Digital QR Menu Software in $cityName",
        'serviceType' => 'Digital restaurant menu & ordering',
        'provider' => ['@type' => 'Organization', 'name' => $site, 'url' => absUrl('')],
        'areaServed' => ['@type' => 'City', 'name' => $cityName,
            'containedInPlace' => ['@type' => 'AdministrativeArea', 'name' => $city['state']]],
        'url' => absUrl($canonicalPath),
        'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'INR', 'description' => '7-day free trial'],
    ],
    jsonldFaq($faq),
    jsonldBreadcrumb([['Home', absUrl('')], [$city['state'], absUrl('digital-menu/' . $stateSlug)], [$cityName, absUrl($canonicalPath)]]),
];

render_landing_head($meta, $primary, $secondary, $site, $ld);
?>
<header class="lp-hero"><div class="wrap">
    <div class="eyebrow">📍 <?= $e($cityName) ?>, <?= $e($city['state']) ?></div>
    <h1><?= $h1 ?></h1>
    <p class="lead">Give your <?= $e($cityName) ?> restaurant a smart QR code menu with online ordering, WhatsApp alerts and a live kitchen screen — free for 7 days.</p>
    <div class="cta-row">
        <a href="<?= $e(absUrl('signup.php')) ?>" class="btn-cta">Start Free Trial</a>
        <a href="<?= $e(absUrl('client/login.php')) ?>" class="btn-ghost">Login</a>
    </div>
    <?php if ($liveCount > 0): ?><div class="hero-note"><i class="bi bi-shop"></i> <?= $liveCount ?>+ restaurants in <?= $e($cityName) ?> already onboard</div><?php endif; ?>
</div></header>

<main class="wrap lp-main">
    <?php if ($local): ?>
    <article class="lp-content">
        <p><?= $e($local['intro']) ?></p>
        <h2>Who uses a QR menu in <?= $e($cityName) ?></h2>
        <p><?= $e($local['who']) ?></p>
        <h2>What helps most in <?= $e($cityName) ?></h2>
        <ul><?php foreach ($local['features'] as $lf): ?><li><strong><?= $e($lf[0]) ?></strong> — <?= $e($lf[1]) ?></li><?php endforeach; ?></ul>
        <?php if ($local['season'] !== ''): ?>
        <h2>Busy seasons</h2>
        <p><?= $e($local['season']) ?></p>
        <?php endif; ?>
    </article>
    <?php endif; ?>
    <article class="lp-content"><?= $content ?></article>

    <?php if ($restaurants): ?>
    <h2>Restaurants using <?= $e($site) ?> in <?= $e($cityName) ?></h2>
    <div class="rest-grid">
        <?php foreach ($restaurants as $r): ?>
            <a class="rest-card" href="<?= $e(absUrl('r/' . $r['slug'])) ?>">
                <?php if ($r['logo']): ?><img src="<?= $e(mediaUrl($r['logo'])) ?>" alt="<?= $e($r['restaurant_name']) ?> menu in <?= $e($cityName) ?>" loading="lazy" width="46" height="46"><?php else: ?><span class="rlogo">🍽️</span><?php endif; ?>
                <span><?= $e($r['restaurant_name']) ?></span>
            </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <h2>Frequently asked questions</h2>
    <div class="faq">
        <?php foreach ($faq as $f): ?>
            <details><summary><?= $e($f[0]) ?></summary><p><?= $e($f[1]) ?></p></details>
        <?php endforeach; ?>
    </div>

    <?php if ($nearby): ?>
    <h2>Nearby cities</h2>
    <div class="city-grid">
        <?php foreach ($nearby as $n): ?>
            <a class="city-chip" href="<?= $e(absUrl('digital-menu/' . $n['slug'])) ?>"><?= $e($n['city_name']) ?><?= isset($n['km']) ? ' <small style="opacity:.6" title="Straight-line distance">~' . (int)$n['km'] . ' km</small>' : '' ?></a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <h2>By type of business</h2>
    <div class="city-grid">
        <?php foreach ($cityTypes as $ts => $tv): ?>
            <a class="city-chip" href="<?= $e(absUrl('qr-menu-for/' . $ts)) ?>"><?= $tv[2] ?> <?= $e($tv[1]) ?></a>
        <?php endforeach; ?>
    </div>

    <div class="lp-cta-band">
        <h2>Ready to digitise your <?= $e($cityName) ?> restaurant?</h2>
        <a href="<?= $e(absUrl('signup.php')) ?>" class="btn-cta">Start your free 7-day trial</a>
    </div>
</main>
<?php
render_landing_foot($site);
