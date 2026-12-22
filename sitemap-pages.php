<?php
/** Static marketing pages sitemap (cached 6h). */
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/seo.php';
header('Content-Type: application/xml; charset=utf-8');

if ($c = seoCacheGet('sitemap-pages')) { echo $c; return; }   // return (not exit) so sitemap.php can include this file

$base = rtrim(BASE_URL, '/');
$today = date('Y-m-d');
$pages = [
    ['', 'weekly', '1.0'],
    ['signup.php', 'monthly', '0.8'],
    ['blog', 'weekly', '0.6'],
    ['free-qr-code-generator', 'monthly', '0.8'],
    ['terms', 'yearly', '0.3'],
    ['privacy', 'yearly', '0.3'],
    ['refund', 'yearly', '0.3'],
    ['shipping', 'yearly', '0.3'],
    ['contact', 'yearly', '0.4'],
];
// Cuisine/type pages.
foreach (array_keys(seoCuisineTypes()) as $slug) { $pages[] = ["qr-menu-for/$slug", 'monthly', '0.6']; }
// v1.21: restaurant directory + per-city lists, restaurant websites.
try {
    $dirRows = db_all('SELECT id, slug, city FROM ' . tbl('tenants') . " t WHERE status = 'active' AND allow_indexing = 1 AND slug <> ''
                       AND NOT EXISTS (SELECT 1 FROM " . tbl('tenant_settings') . " s WHERE s.tenant_id = t.id AND s.k = 'dir_hide' AND s.v = '1') LIMIT 5000");
    $dirCities = [];
    $any = false;
    foreach ($dirRows as $r) {
        if (planHasFeature((int)$r['id'], 'directory_listing')) {
            $any = true;
            $c = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower((string)$r['city'])), '-');
            if ($c !== '') { $dirCities[$c] = true; }
        }
        if (planHasFeature((int)$r['id'], 'mini_website') && tset((int)$r['id'], 'site_on', '1') === '1') { $pages[] = ['site/' . $r['slug'], 'weekly', '0.5']; }
    }
    if ($any) { $pages[] = ['restaurants', 'daily', '0.7']; }
    foreach (array_keys($dirCities) as $c) { $pages[] = ['restaurants/' . $c, 'daily', '0.6']; }
} catch (Throwable $e) { }

$xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
$xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($pages as $p) {
    $xml .= "  <url>\n    <loc>" . htmlspecialchars($base . '/' . $p[0], ENT_XML1) . "</loc>\n";
    $xml .= "    <lastmod>$today</lastmod>\n    <changefreq>{$p[1]}</changefreq>\n    <priority>{$p[2]}</priority>\n  </url>\n";
}
$xml .= '</urlset>';
seoCacheSet('sitemap-pages', $xml);
echo $xml;
