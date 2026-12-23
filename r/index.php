<?php
/**
 * Public menu router — /r/{slug} (or /t/{token} for a specific table).
 * Loads the tenant, builds the $menu array, and renders the selected design template.
 */
require_once dirname(__DIR__) . '/config/config.php';
checkMaintenance();

// ---- Resolve tenant by slug or table QR token -------------------------------
$slug   = $_GET['slug'] ?? '';
$token  = $_GET['table'] ?? '';
$tenant = null; $tableRow = null;

if ($token !== '') {
    $tableRow = db_one('SELECT * FROM ' . tbl('tables') . ' WHERE qr_token = :t', [':t' => $token]);
    if ($tableRow) { $tenant = db_one('SELECT * FROM ' . tbl('tenants') . ' WHERE id = :id', [':id' => $tableRow['tenant_id']]); }
} elseif ($slug !== '') {
    $tenant = db_one('SELECT * FROM ' . tbl('tenants') . ' WHERE slug = :s', [':s' => $slug]);
}

if (!$tenant) {
    http_response_code(404);
    echo '<!doctype html><meta charset="utf-8"><div style="font-family:system-ui;text-align:center;padding:60px">'
       . '<h1>Menu not found</h1><p>This restaurant menu does not exist.</p></div>';
    exit;
}

// Suspended / expired tenants show a friendly notice, not the menu.
if ($tenant['status'] !== 'active' || ($tenant['expiry_date'] && $tenant['expiry_date'] < date('Y-m-d'))) {
    http_response_code(403);
    echo '<!doctype html><meta charset="utf-8"><div style="font-family:system-ui;text-align:center;padding:60px">'
       . '<h1>Menu temporarily unavailable</h1><p>Please check back later.</p></div>';
    exit;
}

// ---- Language switch ---------------------------------------------------------
// v1.19: Hindi / Marathi / Tamil when the restaurant switched them on.
$menuLangs = ['en' => 'English', 'gu' => 'ગુજરાતી'];
try { $menuLangs = tenantMenuLangs((int)$tenant['id']); } catch (Throwable $e) { }
if (isset($_GET['lang']) && isset($menuLangs[$_GET['lang']])) {
    $_SESSION['public_lang'] = $_GET['lang'];
    // Redirect to clean URL preserving context.
    $back = strtok($_SERVER['REQUEST_URI'], '?');
    redirect($back . ($token ? '?table=' . urlencode($token) : ''));
}
$lang = $_SESSION['public_lang'] ?? ($tenant['language'] ?: 'en');
if (!isset($menuLangs[$lang])) { $lang = $tenant['language'] ?: 'en'; }
// Plan feature: without Multi-language the menu stays in the restaurant's own language.
$multiLang = planHasFeature((int)$tenant['id'], 'multi_language');
if (!$multiLang) { $lang = $tenant['language'] ?: 'en'; }
$_SESSION['lang'] = $lang;

// ---- Record the menu open for scan analytics (once per device/day) ----------
recordMenuView((int)$tenant['id']);
// v1.23: detailed row for the report (source, device, which table QR).
trafficRecord('menu', (int)$tenant['id'], (int)($tableRow['id'] ?? 0), '/r/' . $tenant['slug']);

// ---- Build menu + template context ------------------------------------------
$menuData     = getTenantMenu((int)$tenant['id'], true);
menuApplyFoodType((int)$tenant['id'], $menuData);   // v1.22.3 Veg only / Non-Veg only
$foodCfg      = menuFoodCfg((int)$tenant['id']);     // templates: Veg / Non-Veg filter buttons
// v1.21: cloud-kitchen brand menu (/r/{slug}?brand={code}) shows only that brand's dishes and name.
$menuBrand = null;
try {
    $menuBrand = function_exists('bizBrandForMenu') ? bizBrandForMenu((int)$tenant['id'], (string)($_GET['brand'] ?? '')) : null;
    if ($menuBrand) {
        bizFilterMenuByBrand((int)$tenant['id'], $menuData, (int)$menuBrand['id']);
        $_SESSION['ak_brand'][(int)$tenant['id']] = (int)$menuBrand['id'];
        foreach (['restaurant_name' => $menuBrand['name'], 'logo' => $menuBrand['logo'] ?: $tenant['logo'], 'primary_color' => $menuBrand['color'] ?: $tenant['primary_color']] as $bk => $bv) {
            $tenant[$bk] = $bv; $menuData['tenant'][$bk] = $bv;
        }
    } elseif (isset($_SESSION['ak_brand'][(int)$tenant['id']])) {
        unset($_SESSION['ak_brand'][(int)$tenant['id']]);
    }
} catch (Throwable $e) { error_log('menu brand: ' . $e->getMessage()); }
// v1.19: happy-hour prices, translations, combos, upsell, dish info, ratings (Modern design shows the extras).
$menuExtras   = [];
try { $menuExtras = growthMenuExtras((int)$tenant['id'], $menuData, $lang); } catch (Throwable $e) { error_log('menu extras: ' . $e->getMessage()); }
$menu         = $menuData;                       // templates read $menu['tenant'], $menu['categories']
$categories   = $menuData['categories'];
$orderingMode = $tenant['ordering_mode'];
// Plan feature: guest (QR) ordering only when the plan includes Direct Ordering.
if ($orderingMode === 'direct' && !planHasFeature((int)$tenant['id'], 'direct_ordering')) { $orderingMode = 'view_only'; }
$tableToken   = $token ?: null;
$tableNo      = $tableRow['table_no'] ?? null;
$currency     = $tenant['currency'] ?: getSetting('currency', '₹');
$showBranding = !planHasFeature((int)$tenant['id'], 'remove_branding');
$chatbotOn    = getSetting('ai_chatbot_enabled', '0') === '1'
             && trim((string)getSetting('gemini_api_key', '')) !== ''
             && planHasFeature((int)$tenant['id'], 'ai_chatbot');                  // plan feature
$planFeat     = fn(string $k) => planHasFeature((int)$tenant['id'], $k);           // templates: $planFeat('coupons') …
$folder       = tenantTemplateFolder($tenant);
$tplFile      = TEMPLATE_PATH . '/' . $folder . '/index.php';
if (!file_exists($tplFile)) { $tplFile = TEMPLATE_PATH . '/modern/index.php'; }

// Expose everything the template needs, then render it.
// v1.21: events / Wi-Fi / social / voice-order bar (88, 90, 91) on every design (Google schema: config/seo.php).
ob_start();
require $tplFile;
$__html = (string)ob_get_clean();
try {
    if (function_exists('bizMenuBar')) {
        $__bar = bizMenuBar($tenant, (string)$orderingMode, $tableToken);
        if ($__bar !== '') { $__html = stripos($__html, '</body>') !== false ? substr_replace($__html, $__bar . '</body>', strripos($__html, '</body>'), 7) : $__html . $__bar; }
    }
} catch (Throwable $e) { error_log('menu bar: ' . $e->getMessage()); }
// v1.23: what guests search for in the menu (for the restaurant's report).
$__js = trafficSearchScript((int)$tenant['id']);
$__html = stripos($__html, '</body>') !== false ? substr_replace($__html, $__js . '</body>', strripos($__html, '</body>'), 7) : $__html . $__js;
echo $__html;
