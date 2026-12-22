<?php
/**
 * Restaurant menus sitemap. Only active, indexable menus. Split into 40k chunks
 * (?p=N via /sitemap-restaurants-N.xml). Cached 6h per chunk.
 */
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/seo.php';
header('Content-Type: application/xml; charset=utf-8');

$per  = 40000;
$page = max(1, (int)($_GET['p'] ?? 1));
$key  = 'sitemap-restaurants-v2-' . $page;   // v2: old cache held an empty list
if ($c = seoCacheGet($key)) { echo $c; return; }   // return (not exit) so sitemap.php can include this file

$base = rtrim(BASE_URL, '/');
$off  = ($page - 1) * $per;

try {
    // lastmod = latest menu change (newest item) or the sign-up date.
    // (Was GREATEST() with ONE argument — a MySQL error, so this sitemap was always empty.)
    $rows = db_all('SELECT t.slug, COALESCE(MAX(i.created_at), t.created_at) AS updated_col
                    FROM ' . tbl('tenants') . ' t
                    LEFT JOIN ' . tbl('items') . " i ON i.tenant_id = t.id AND i.status = 1
                    WHERE t.status = 'active' AND t.allow_indexing = 1 AND t.slug <> ''
                    GROUP BY t.id, t.slug, t.created_at
                    HAVING COUNT(i.id) > 0
                    ORDER BY t.slug LIMIT $per OFFSET $off");
} catch (Throwable $e) { error_log('sitemap-restaurants: ' . $e->getMessage()); $rows = []; }

$xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
$xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($rows as $r) {
    $lastmod = !empty($r['updated_col']) ? date('Y-m-d', strtotime($r['updated_col'])) : date('Y-m-d');
    $xml .= "  <url>\n    <loc>" . htmlspecialchars($base . '/r/' . rawurlencode($r['slug']), ENT_XML1) . "</loc>\n";
    $xml .= "    <lastmod>$lastmod</lastmod>\n    <changefreq>weekly</changefreq>\n    <priority>0.7</priority>\n  </url>\n";
}
$xml .= '</urlset>';
seoCacheSet($key, $xml);
echo $xml;
