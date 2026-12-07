<?php
/**
 * Shared <head> SEO block for EVERY public menu template (one source of truth):
 * keyword-rich title + description, robots (honours "Allow Google indexing"),
 * canonical, Open Graph / Twitter, and Restaurant + Menu + Breadcrumb JSON-LD.
 * Needs: $tenant, $categories, $lang, $menuUrl, $logoUrl.
 */
$seoTitle  = menuSeoTitle($tenant);
$seoDesc   = menuSeoDescription($tenant, $categories);
$seoRobots = menuRobots($tenant);
$seoImage  = !empty($tenant['logo']) ? mediaUrl($tenant['logo']) : '';
?>
<title><?= e($seoTitle) ?></title>
<meta name="description" content="<?= e($seoDesc) ?>">
<meta name="robots" content="<?= e($seoRobots) ?>">
<link rel="canonical" href="<?= e($menuUrl) ?>">
<meta property="og:type" content="restaurant.menu">
<meta property="og:site_name" content="<?= e($tenant['restaurant_name']) ?>">
<meta property="og:title" content="<?= e($seoTitle) ?>">
<meta property="og:description" content="<?= e($seoDesc) ?>">
<meta property="og:url" content="<?= e($menuUrl) ?>">
<meta property="og:locale" content="<?= $lang === 'gu' ? 'gu_IN' : 'en_IN' ?>">
<?php if ($seoImage): ?><meta property="og:image" content="<?= e($seoImage) ?>"><meta name="twitter:image" content="<?= e($seoImage) ?>"><?php endif; ?>
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="<?= e($seoTitle) ?>">
<meta name="twitter:description" content="<?= e($seoDesc) ?>">
<?php
echo jsonldBlock(jsonldRestaurantMenu($tenant, $categories, $lang)) . "\n";
$__bc = [['Home', absUrl('')]];
if (!empty($tenant['city'])) { $__bc[] = [$tenant['city'], absUrl('digital-menu/' . strtolower(str_replace(' ', '-', $tenant['city'])))]; }
$__bc[] = [$tenant['restaurant_name'] . ' Menu', $menuUrl];
echo jsonldBlock(jsonldBreadcrumb($__bc)) . "\n";
// Plan without Multi-language: hide the language switch (each template has exactly one dropdown, the language one).
if (isset($multiLang) && !$multiLang) { echo "<style>.dropdown{display:none!important}</style>\n"; }
