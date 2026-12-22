<?php
/**
 * /sitemap.xml      — ONE flat <urlset> with every public URL (home, pages, business
 *                     types, city/state pages, blog, restaurant menus & websites).
 *                     If it would pass 45,000 URLs it falls back to the index below.
 * /sitemap_index.xml — sitemap INDEX that points to the child sitemaps
 *                     (pages, cities, blog, restaurants split per 40k).
 */
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/seo.php';
header('Content-Type: application/xml; charset=utf-8');

$base = rtrim(BASE_URL, '/');
$now  = date('c');

$children = ['sitemap-pages.xml', 'sitemap-cities.xml'];
blogSeedSync();
// List the blog sitemap only when there is at least one published post —
// Google reports an empty sitemap as an error.
try { $posts = (int)db_val('SELECT COUNT(*) FROM ' . tbl('blog_posts') . " WHERE status='published'"); }
catch (Throwable $e) { $posts = 0; }
if ($posts > 0) { $children[] = 'sitemap-blog.xml'; }

// Restaurants may need splitting into 40k chunks.
try { $rc = (int)db_val('SELECT COUNT(*) FROM ' . tbl('tenants') . " WHERE status='active' AND allow_indexing=1 AND slug<>''"); }
catch (Throwable $e) { $rc = 0; }
$chunks = max(1, (int)ceil($rc / 40000));
for ($i = 1; $i <= $chunks; $i++) {
    $children[] = $chunks === 1 ? 'sitemap-restaurants.xml' : "sitemap-restaurants-$i.xml";
}

// ---- Flat sitemap (default for /sitemap.xml) ---------------------------------
if (empty($_GET['index']) && $chunks === 1) {
    if ($c = seoCacheGet('sitemap-all')) { echo $c; exit; }
    $smChild = function (string $file, int $p = 1): string {
        $_GET['p'] = $p;
        ob_start();
        try { include __DIR__ . '/' . $file; } catch (Throwable $e) { error_log('sitemap ' . $file . ': ' . $e->getMessage()); }
        return (string)ob_get_clean();
    };
    $urls = []; $seen = [];
    foreach ($children as $child) {
        $php = preg_replace('/\.xml$/', '.php', $child);
        if (!is_file(__DIR__ . '/' . $php)) continue;
        preg_match_all('#<url>.*?</url>#s', $smChild($php), $m);
        foreach ($m[0] as $u) {
            if (!preg_match('#<loc>(.*?)</loc>#', $u, $lm) || isset($seen[$lm[1]])) continue;
            $seen[$lm[1]] = true;
            $urls[] = '  ' . trim($u);
        }
    }
    header('Content-Type: application/xml; charset=utf-8');
    if (count($urls) <= 45000) {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n"
             . implode("\n", $urls) . "\n" . '</urlset>';
        seoCacheSet('sitemap-all', $xml);
        echo $xml;
        exit;
    }
}

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($children as $c) {
    echo "  <sitemap>\n    <loc>" . htmlspecialchars($base . '/' . $c, ENT_XML1) . "</loc>\n    <lastmod>$now</lastmod>\n  </sitemap>\n";
}
echo '</sitemapindex>';
