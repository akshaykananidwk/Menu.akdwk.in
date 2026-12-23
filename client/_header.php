<?php
/**
 * Client (restaurant owner) panel layout header + sidebar.
 * Usage: set $pageTitle and $activeNav before including. Call client_footer() after.
 */
require_once dirname(__DIR__) . '/config/config.php';
requireClient();
ak_run_pending_migrations();   // self-heal: apply any pending DB updates on panel load

$tenant    = currentTenant();
$pageTitle = $pageTitle ?? 'Dashboard';
$activeNav = $activeNav ?? '';
$primary   = $tenant['primary_color'] ?: '#e63946';
$secondary = $tenant['secondary_color'] ?: '#1d3557';
$plan      = tenantPlan((int)$tenant['id']);
$impersonating = !empty($_SESSION['impersonated_by']);

function cnav(string $key, string $active, string $url, string $icon, string $label, bool $show = true): string {
    if (!$show) return '';
    $cls = $key === $active ? 'active' : '';
    return '<a class="nav-link ' . $cls . '" href="' . e(BASE_URL . $url) . '"><i class="bi ' . $icon . '"></i> ' . e($label) . '</a>';
}
$canOrder = $tenant['ordering_mode'] !== 'view_only';
?>
<!doctype html>
<html lang="en" data-theme="light">
<head>
<meta charset="utf-8">
<meta name="robots" content="noindex,nofollow">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?= e(csrfToken()) ?>">
<meta name="base-url" content="<?= e(BASE_URL) ?>">
<title><?= e($pageTitle) ?> · <?= e($tenant['restaurant_name']) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/datatables.net-bs5@2.1.8/css/dataTables.bootstrap5.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/toastr@2.1.4/build/toastr.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link href="<?= e(assetUrl('assets/css/app.css')) ?>" rel="stylesheet">
<link rel="manifest" href="<?= e(BASE_URL) ?>/client/manifest.php">
<meta name="theme-color" content="<?= e($primary) ?>">
<link rel="icon" href="<?= e(BASE_URL) ?>/assets/img/icon-192.png">
<link rel="apple-touch-icon" href="<?= e(BASE_URL) ?>/assets/img/icon-192.png">
<style>:root{--primary:<?= e($primary) ?>;--secondary:<?= e($secondary) ?>;--sidebar-bg:<?= e($secondary) ?>;}</style>
</head>
<body>
<div class="app-shell">
  <aside class="sidebar">
    <div class="brand">
      <?php if ($tenant['logo']): ?><img src="<?= e(BASE_URL.'/'.$tenant['logo']) ?>" style="height:30px;border-radius:6px"><?php endif; ?>
      <span class="text-truncate"><?= e($tenant['restaurant_name']) ?></span>
    </div>
    <nav class="nav flex-column py-2">
      <div class="nav-section">Main</div>
      <?= cnav('dashboard',$activeNav,'/client/index.php','bi-speedometer2','Dashboard') ?>
      <?= cnav('menu',$activeNav,'/client/menu.php','bi-card-list','Menu Management') ?>
      <?= cnav('ai',$activeNav,'/client/ai_extract.php','bi-magic','AI Menu Import') ?>
      <?= cnav('design',$activeNav,'/client/design.php','bi-palette','Design & Branding') ?>
      <?= cnav('qr',$activeNav,'/client/qr.php','bi-qr-code','QR & Standee') ?>
      <div class="nav-section">Operations</div>
      <?= cnav('orders',$activeNav,'/client/orders.php','bi-receipt-cutoff','Orders',$canOrder) ?>
      <?= cnav('coupons',$activeNav,'/client/coupons.php','bi-ticket-perforated','Coupons',$canOrder) ?>
      <?= cnav('tables',$activeNav,'/client/tables.php','bi-grid-3x3-gap','Tables',$canOrder) ?>
      <?= cnav('reservations_book',$activeNav,'/client/reservations.php','bi-calendar-check','Reservations',$canOrder) ?>
      <?= cnav('staff',$activeNav,'/client/staff.php','bi-people','Staff') ?>
      <?= cnav('feedback',$activeNav,'/client/feedback.php','bi-star','Feedback') ?>
      <?= cnav('customers',$activeNav,'/client/customers.php','bi-person-vcard','Customers',$canOrder) ?>
      <?= cnav('loyalty',$activeNav,'/client/loyalty.php','bi-award','Loyalty',$canOrder) ?>
      <?= cnav('payments',$activeNav,'/client/payments.php','bi-credit-card','Online Payment',$canOrder) ?>
      <?= cnav('menu_report',$activeNav,'/client/analytics.php','bi-clipboard-data','Menu Report') ?>
      <?= cnav('reports',$activeNav,'/client/reports.php','bi-graph-up','Reports',$canOrder) ?>
      <?= cnav('insights',$activeNav,'/client/insights.php','bi-lightbulb','AI Advisor',$canOrder) ?>
      <div class="nav-section">Billing &amp; Stock</div>
      <?= cnav('pos',$activeNav,'/client/pos.php','bi-calculator','POS Billing') ?>
      <?= cnav('delivery',$activeNav,'/client/delivery.php','bi-scooter','Delivery & Takeaway') ?>
      <?= cnav('khata',$activeNav,'/client/khata.php','bi-journal-text','Khata (Credit)') ?>
      <?= cnav('dayclose',$activeNav,'/client/dayclose.php','bi-cash-stack','Day Close') ?>
      <?= cnav('inventory',$activeNav,'/client/inventory.php','bi-box-seam','Inventory') ?>
      <?= cnav('kitchen_tools',$activeNav,'/client/kitchen_tools.php','bi-fire','Kitchen Stations') ?>
      <div class="nav-section">Growth</div>
      <?= cnav('marketing',$activeNav,'/client/marketing.php','bi-megaphone','Marketing') ?>
      <?= cnav('rewards',$activeNav,'/client/rewards.php','bi-gift','Rewards & Gift Cards') ?>
      <?= cnav('menuplus',$activeNav,'/client/menuplus.php','bi-stars','Menu Boost') ?>
      <div class="nav-section">Staff &amp; Accounts</div>
      <?= cnav('team',$activeNav,'/client/team.php','bi-person-check','Team (Attendance & Salary)') ?>
      <?= cnav('accounts',$activeNav,'/client/accounts.php','bi-calculator-fill','P&L, GST & Expenses') ?>
      <?= cnav('bizinsights',$activeNav,'/client/bizinsights.php','bi-graph-up-arrow','Business Insights') ?>
      <?= cnav('outlets',$activeNav,'/client/outlets.php','bi-buildings','Outlets / Branches') ?>
      <div class="nav-section">Business &amp; Online</div>
      <?= cnav('business',$activeNav,'/client/business.php','bi-briefcase','Brands, Company & Events') ?>
      <?= cnav('website',$activeNav,'/client/website.php','bi-globe2','Website & Marketing') ?>
      <?= cnav('aitools',$activeNav,'/client/aitools.php','bi-robot','AI & Modern Tools') ?>
      <div class="nav-section">Account</div>
      <?= cnav('plans',$activeNav,'/client/plans.php','bi-gem','Plans & Billing') ?>
      <?= cnav('referrals',$activeNav,'/client/referrals.php','bi-gift','Refer & Earn') ?>
      <?= cnav('whatsapp',$activeNav,'/client/whatsapp.php','bi-whatsapp','WhatsApp') ?>
      <?= cnav('settings',$activeNav,'/client/settings.php','bi-gear','Settings') ?>
      <?= cnav('help',$activeNav,'/client/help.php','bi-life-preserver','Help & Guide') ?>
      <a class="nav-link" href="<?= e(BASE_URL) ?>/client/logout.php"><i class="bi bi-box-arrow-right"></i> Logout</a>
    </nav>
  </aside>
  <div class="content">
    <?php if (!empty($_SESSION['hq_tenant_id'])): ?>
      <div class="alert alert-info rounded-0 mb-0 py-2 text-center small">
        <i class="bi bi-buildings"></i> You are managing the branch <b><?= e($tenant['restaurant_name']) ?></b>.
        <a href="#" onclick="AK.post(AK.base+'/api/outlets.php?action=back',{}).then(r=>{ if(r.status==='success') location.href=r.data.redirect; else AK.toast('error',r.message); });return false;">Back to HQ</a>
      </div>
    <?php endif; ?>
    <?php if ($impersonating): ?>
      <div class="alert alert-warning rounded-0 mb-0 py-2 text-center small">
        You are impersonating this client. <a href="<?= e(BASE_URL) ?>/admin/impersonate.php?stop=1">Return to Super Admin</a>
      </div>
    <?php endif; ?>
    <?php
      // Show active broadcast notice.
      $notice = db_one('SELECT * FROM ' . tbl('notices') . ' WHERE status=1 ORDER BY id DESC LIMIT 1');
      if ($notice): ?>
      <div class="alert alert-info rounded-0 mb-0 py-2 small"><i class="bi bi-megaphone"></i> <strong><?= e($notice['title']) ?>:</strong> <?= e($notice['message']) ?></div>
    <?php endif; ?>
    <header class="topbar">
      <button class="sidebar-toggle d-lg-none"><i class="bi bi-list"></i></button>
      <h6 class="mb-0 fw-semibold"><?= e($pageTitle) ?></h6>
      <div class="d-flex align-items-center gap-3">
        <button type="button" class="btn btn-sm btn-primary js-install-app d-none" onclick="akInstallApp()" title="Install this panel as an app on this computer"><i class="bi bi-download"></i> <span class="d-none d-md-inline">Install App</span></button>
        <a href="<?= e(publicMenuUrl($tenant['slug'])) ?>" target="_blank" class="btn btn-sm btn-outline-primary"><i class="bi bi-box-arrow-up-right"></i> View Menu</a>
        <a href="<?= e(BASE_URL) ?>/client/plans.php" class="badge bg-secondary text-decoration-none" title="View plans & upgrade"><i class="bi bi-gem"></i> <?= e($plan['name'] ?? 'No plan') ?></a>
        <div class="dropdown">
          <a class="dropdown-toggle text-decoration-none text-dark" data-bs-toggle="dropdown" href="#"><i class="bi bi-person-circle fs-5"></i></a>
          <ul class="dropdown-menu dropdown-menu-end">
            <li><a class="dropdown-item" href="<?= e(BASE_URL) ?>/client/settings.php">Settings</a></li>
            <li><a class="dropdown-item" href="<?= e(BASE_URL) ?>/client/logout.php">Logout</a></li>
          </ul>
        </div>
      </div>
    </header>
    <main class="page-wrap">
