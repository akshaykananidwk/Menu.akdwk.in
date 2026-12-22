<?php
/** /qr-menu-for/{type} — business-type landing page (café, dhaba, bakery, …). */
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/seo.php';
checkMaintenance();

$type = strtolower(trim((string)($_GET['type'] ?? '')));
$types = seoCuisineTypes();
if (!isset($types[$type])) { require __DIR__ . '/404.php'; exit; }

[$label, $plural, $emoji, $pitch] = $types[$type];
$site = getSetting('site_name', 'AK Menu System');
$primary = getSetting('primary_color', '#e63946');
$secondary = getSetting('secondary_color', '#1d3557');
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$canonicalPath = 'qr-menu-for/' . $type;

$tc = seoTypeContent()[$type] ?? null;                     // v1.22 hand-written content for this type
$sub = fn($t) => str_replace('{SITE}', $site, (string)$t);
$faq = [
    ["How does a QR menu work for a $label?",
     "Customers scan the QR code on your table or counter and your $label menu opens instantly in their browser — no app needed. They can browse items, see prices and place an order."],
    ["Can I update my $label menu anytime?",
     "Yes. Change items, prices or photos from your dashboard and the live menu updates immediately for every customer."],
    ["Is there a free trial for my $label?",
     "Yes — start free for 7 days with no card required, then choose an affordable plan in ₹."],
];
if ($tc) { foreach ($tc['faq'] as $f) { $faq[] = [$f[0], $sub($f[1])]; } }
$demoSlug = (string)getSetting('demo_menu_slug', '');
$demoUrl = '';
if ($demoSlug !== '') { try { if (db_val('SELECT id FROM ' . tbl('tenants') . " WHERE slug = :s AND status = 'active'", [':s' => $demoSlug])) { $demoUrl = publicMenuUrl($demoSlug); } } catch (Throwable $e2) { } }
$nearCities = [];
try { $nearCities = db_all('SELECT city_name, slug FROM ' . tbl('seo_cities') . " WHERE is_active = 1 AND slug IN ('dwarka','jamnagar','rajkot','porbandar','junagadh','khambhalia','morbi','veraval') ORDER BY priority DESC, city_name"); } catch (Throwable $e2) { }

$meta = [
    'title'       => ucfirst($label) . " QR Menu & Ordering (" . date('Y') . ") – Free Trial | $site",
    'description' => seoTrim("✓ Free 7-day trial" . (seoStartingPrice() ? " · Plans from " . seoStartingPrice() : '') . ". $pitch", 155),
    'canonical'   => absUrl($canonicalPath),
];
$ld = [
    ['@context' => 'https://schema.org', '@type' => 'Service',
     'name' => "QR Menu Software for {$plural}", 'serviceType' => "Digital menu for {$plural}",
     'provider' => ['@type' => 'Organization', 'name' => $site, 'url' => absUrl('')],
     'areaServed' => ['@type' => 'Country', 'name' => 'India'],
     'url' => absUrl($canonicalPath),
     'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'INR', 'description' => '7-day free trial']],
    jsonldFaq($faq),
    jsonldBreadcrumb([['Home', absUrl('')], ["QR menu for $label", absUrl($canonicalPath)]]),
];

render_landing_head($meta, $primary, $secondary, $site, $ld);
?>
<header class="lp-hero"><div class="wrap">
    <div class="eyebrow"><?= $emoji ?> For <?= $e($plural) ?></div>
    <h1>QR Code Menu &amp; Ordering for <?= $e($plural) ?></h1>
    <p class="lead"><?= $e($pitch) ?></p>
    <a href="<?= $e(absUrl('signup.php')) ?>" class="btn-cta">Start Free Trial</a>
</div></header>
<main class="wrap lp-main">
    <article class="lp-content">
        <?php if ($tc): ?>
        <p><?= $e($sub($tc['intro'])) ?></p>
        <h2>What usually goes wrong without it</h2>
        <ul><?php foreach ($tc['pains'] as $pn): ?><li><?= $e($pn) ?></li><?php endforeach; ?></ul>
        <h2>What <?= $e($site) ?> does for <?= $e($plural) ?></h2>
        <ul><?php foreach ($tc['features'] as $ft): ?><li><strong><?= $e($ft[0]) ?></strong> — <?= $e($sub($ft[1])) ?></li><?php endforeach; ?></ul>
        <h2>A normal day, with <?= $e($site) ?></h2>
        <p><?= $e($sub($tc['day'])) ?></p>
        <h2>Also included</h2>
        <p>AI menu import from a photo, print-ready QR standees, English + ગુજરાતી menus with veg / non-veg markers, and no commission on orders from your own menu link.</p>
        <?php else: ?>
        <p>Running a <?= $e($label) ?> in India? <?= $e($site) ?> gives you a beautiful, scannable digital menu with online ordering built specifically for <?= $e($plural) ?>. No app for your customers, no printing costs for you, and instant updates whenever your menu changes.</p>
        <h2>Why <?= $e($plural) ?> love <?= $e($site) ?></h2>
        <ul>
            <li><strong>AI menu import</strong> — build your <?= $e($label) ?> menu from a photo in seconds.</li>
            <li><strong>QR standees</strong> — print-ready designs for tables and counters.</li>
            <li><strong>Online &amp; WhatsApp ordering</strong> — take orders without commission.</li>
            <li><strong>Live kitchen screen (KOT)</strong> and payment tracking.</li>
            <li><strong>English + ગુજરાતી</strong> menus with veg/non-veg markers.</li>
        </ul>
        <?php endif; ?>
        <h2>Simple pricing</h2>
        <p>Start free for 7 days, then pick a yearly plan in ₹<?= seoStartingPrice() ? ' (from ' . $e(seoStartingPrice()) . ')' : '' ?>. Perfect for single outlets and growing chains alike.</p>
        <?php if ($demoUrl): ?><p><a href="<?= $e($demoUrl) ?>" target="_blank" rel="noopener">Open a live demo menu</a> on your phone to see what your guests will see.</p><?php endif; ?>
    </article>
    <h2>FAQ</h2>
    <div class="faq">
        <?php foreach ($faq as $f): ?><details><summary><?= $e($f[0]) ?></summary><p><?= $e($f[1]) ?></p></details><?php endforeach; ?>
    </div>
    <h2>Other businesses</h2>
    <p class="lp-links"><?php $i = 0; foreach ($types as $ts => $tv): if ($ts === $type) continue; ?><?= $i++ ? ' · ' : '' ?><a href="<?= $e(absUrl('qr-menu-for/' . $ts)) ?>">QR menu for <?= $e($tv[1]) ?></a><?php endforeach; ?></p>
    <?php if ($nearCities): ?>
    <h2><?= $e($plural) ?> near you</h2>
    <p class="lp-links"><?php foreach ($nearCities as $i => $nc): ?><?= $i ? ' · ' : '' ?><a href="<?= $e(absUrl('digital-menu/' . $nc['slug'])) ?>">QR menu for restaurants in <?= $e($nc['city_name']) ?></a><?php endforeach; ?></p>
    <?php endif; ?>
    <div class="lp-cta-band">
        <h2>Give your <?= $e($label) ?> a digital menu today</h2>
        <a href="<?= $e(absUrl('signup.php')) ?>" class="btn-cta">Start your free trial</a>
    </div>
</main>
<?php
render_landing_foot($site);
