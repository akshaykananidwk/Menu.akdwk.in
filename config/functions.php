<?php
/**
 * AK Menu System - Shared helper library.
 * Every reusable function lives here. All DB access is via PDO prepared statements.
 */

// =============================================================================
// DATABASE HELPERS
// =============================================================================

/** Prefix a bare table name with the configured DB prefix. */
function tbl(string $name): string {
    return (defined('DB_PREFIX') ? DB_PREFIX : '') . $name;
}

/** Run a prepared statement and return the PDOStatement. */
function db_query(string $sql, array $params = []): PDOStatement {
    global $pdo;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

/** Fetch a single row (assoc) or null. */
function db_one(string $sql, array $params = []): ?array {
    $row = db_query($sql, $params)->fetch();
    return $row === false ? null : $row;
}

/** Fetch all rows. */
function db_all(string $sql, array $params = []): array {
    return db_query($sql, $params)->fetchAll();
}

/** Fetch a single scalar value. */
function db_val(string $sql, array $params = []) {
    return db_query($sql, $params)->fetchColumn();
}

/** Execute INSERT/UPDATE/DELETE; returns last insert id for inserts. */
function db_exec(string $sql, array $params = []): int {
    global $pdo;
    db_query($sql, $params);
    return (int)$pdo->lastInsertId();
}

/**
 * Simple insert helper.
 * @return int inserted id
 */
function db_insert(string $table, array $data): int {
    $cols = array_keys($data);
    $ph   = array_map(fn($c) => ':' . $c, $cols);
    $sql  = 'INSERT INTO ' . tbl($table) . ' (`' . implode('`,`', $cols) . '`) VALUES (' . implode(',', $ph) . ')';
    return db_exec($sql, $data);
}

/** Simple update helper with a WHERE clause on id. */
function db_update(string $table, array $data, array $where): void {
    $set = implode(', ', array_map(fn($c) => "`$c` = :$c", array_keys($data)));
    $wh  = implode(' AND ', array_map(fn($c) => "`$c` = :w_$c", array_keys($where)));
    $params = $data;
    foreach ($where as $k => $v) { $params['w_' . $k] = $v; }
    db_query('UPDATE ' . tbl($table) . " SET $set WHERE $wh", $params);
}

// =============================================================================
// GLOBAL SETTINGS (white-label)
// =============================================================================

$__settings_cache = null;

/** Get a global setting value with optional default. */
function getSetting(string $key, $default = null) {
    global $__settings_cache;
    if ($__settings_cache === null) {
        $__settings_cache = [];
        foreach (db_all('SELECT setting_key, setting_value FROM ' . tbl('settings')) as $r) {
            $__settings_cache[$r['setting_key']] = $r['setting_value'];
        }
    }
    return array_key_exists($key, $__settings_cache) ? $__settings_cache[$key] : $default;
}

/** Persist a global setting (upsert). */
function setSetting(string $key, $value): void {
    global $__settings_cache;
    db_query('INSERT INTO ' . tbl('settings') . ' (setting_key, setting_value) VALUES (:k, :v)
              ON DUPLICATE KEY UPDATE setting_value = :v2', [':k' => $key, ':v' => $value, ':v2' => $value]);
    if ($__settings_cache !== null) { $__settings_cache[$key] = $value; }
}

$__wa_settings_cache = null;

/** Get a WhatsApp setting value. */
function getWaSetting(string $key, $default = null) {
    global $__wa_settings_cache;
    if ($__wa_settings_cache === null) {
        $__wa_settings_cache = [];
        foreach (db_all('SELECT setting_key, setting_value FROM ' . tbl('whatsapp_settings')) as $r) {
            $__wa_settings_cache[$r['setting_key']] = $r['setting_value'];
        }
    }
    return array_key_exists($key, $__wa_settings_cache) ? $__wa_settings_cache[$key] : $default;
}

/** Persist a WhatsApp setting. */
function setWaSetting(string $key, $value): void {
    global $__wa_settings_cache;
    db_query('INSERT INTO ' . tbl('whatsapp_settings') . ' (setting_key, setting_value) VALUES (:k, :v)
              ON DUPLICATE KEY UPDATE setting_value = :v2', [':k' => $key, ':v' => $value, ':v2' => $value]);
    if ($__wa_settings_cache !== null) { $__wa_settings_cache[$key] = $value; }
}

// =============================================================================
// SECURITY: escaping, CSRF, sessions
// =============================================================================

/** HTML-escape output. Use everywhere untrusted data is printed. */
function e($str): string {
    return htmlspecialchars((string)($str ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/** Get (or lazily create) the CSRF token for this session. */
function csrfToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/** Render a hidden CSRF input for forms. */
function csrfField(): string {
    return '<input type="hidden" name="csrf_token" value="' . e(csrfToken()) . '">';
}

/** Validate a submitted CSRF token; dies/JSON-errors on mismatch. */
function csrfCheck(): void {
    $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], (string)$token)) {
        if (isAjax()) { jsonError('Invalid session token. Please refresh the page.', 419); }
        http_response_code(419);
        die('Invalid CSRF token.');
    }
}

/** True when the request expects a JSON response. */
function isAjax(): bool {
    return (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
        || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);
}

/** Regenerate session id (call right after a successful login). */
function regenerateSession(): void {
    session_regenerate_id(true);
    $_SESSION['last_activity'] = time();
}

/** Log the current user out of a given realm and reset the session. */
function enforceSessionTimeout(): void {
    if (!empty($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > SESSION_TIMEOUT) {
        session_unset();
        session_destroy();
        return;
    }
    $_SESSION['last_activity'] = time();
}

/** Client IP (respects common proxy header safely). */
function clientIp(): string {
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

// =============================================================================
// LOGIN RATE LIMITING
// =============================================================================

/** True if this identifier is currently locked out. */
function isLoginLocked(string $identifier): bool {
    $row = db_one('SELECT locked_until FROM ' . tbl('login_attempts') . ' WHERE identifier = :i', [':i' => $identifier]);
    return $row && $row['locked_until'] && strtotime($row['locked_until']) > time();
}

/** Record a failed login; locks after MAX_LOGIN_ATTEMPTS. */
function recordFailedLogin(string $identifier): void {
    $row = db_one('SELECT id, attempts FROM ' . tbl('login_attempts') . ' WHERE identifier = :i', [':i' => $identifier]);
    $attempts = ($row['attempts'] ?? 0) + 1;
    $lockUntil = $attempts >= MAX_LOGIN_ATTEMPTS
        ? date('Y-m-d H:i:s', time() + LOGIN_LOCK_MINUTES * 60) : null;
    if ($row) {
        db_query('UPDATE ' . tbl('login_attempts') . ' SET attempts = :a, locked_until = :l, ip = :ip WHERE id = :id',
            [':a' => $attempts, ':l' => $lockUntil, ':ip' => clientIp(), ':id' => $row['id']]);
    } else {
        db_insert('login_attempts', ['identifier' => $identifier, 'ip' => clientIp(), 'attempts' => $attempts, 'locked_until' => $lockUntil]);
    }
}

/** Clear failed-login counter after a success. */
function clearLoginAttempts(string $identifier): void {
    db_query('DELETE FROM ' . tbl('login_attempts') . ' WHERE identifier = :i', [':i' => $identifier]);
}

// =============================================================================
// AUTH GUARDS  (session shape: role + id fields)
// =============================================================================

function isSuperAdmin(): bool { return !empty($_SESSION['admin_id']); }
function isClient(): bool { return !empty($_SESSION['tenant_id']); }
function isStaff(): bool { return !empty($_SESSION['staff_id']); }

/** Currently effective tenant id (client session, or admin impersonating). */
function currentTenantId(): ?int {
    if (!empty($_SESSION['tenant_id'])) return (int)$_SESSION['tenant_id'];
    if (!empty($_SESSION['staff_tenant_id'])) return (int)$_SESSION['staff_tenant_id'];
    return null;
}

/** Require super admin, else redirect to admin login. */
function requireAdmin(): void {
    if (!isSuperAdmin()) { redirect(BASE_URL . '/client/login.php'); }
}

/** Require a logged-in restaurant owner. */
function requireClient(): void {
    if (!isClient()) { redirect(BASE_URL . '/client/login.php'); }
    ensureTenantActive();
}

/** Require a staff session (waiter/kitchen/reception) of a specific role. */
function requireStaff(string $role): void {
    if (empty($_SESSION['staff_id']) || ($_SESSION['staff_role'] ?? '') !== $role) {
        redirect(BASE_URL . '/app/?role=' . urlencode($role));
    }
}

/** Block a suspended/expired tenant from the client panel. */
function ensureTenantActive(): void {
    $t = currentTenant();
    if (!$t) { session_unset(); redirect(BASE_URL . '/client/login.php'); }
    if ($t['status'] !== 'active' || ($t['expiry_date'] && $t['expiry_date'] < date('Y-m-d'))) {
        // Allow only the billing/upgrade page, logging out, and the read-only
        // Help guide (which is where "how do I renew?" is answered).
        $script  = $_SERVER['SCRIPT_NAME'] ?? '';
        $allowed = ['expired.php', 'logout.php', 'help.php'];
        foreach ($allowed as $ok) {
            if (strpos($script, $ok) !== false) { return; }
        }
        // An EXPIRED (not suspended) restaurant can renew by itself: let it
        // open the Plans page and the plan-payment API, and send it there.
        $suspended = $t['status'] === 'suspended';
        if (!$suspended) {
            foreach (['/client/plans.php', '/api/plan.php', '/invoice.php'] as $ok) {
                if (substr($script, -strlen($ok)) === $ok) { return; }
            }
            if (strpos($script, '/api/') !== false) { jsonError('Your plan has expired. Please renew.', 402); }
            redirect(BASE_URL . '/client/plans.php');
        }
        if (strpos($script, '/api/') !== false) { jsonError('Your account is suspended.', 403); }
        redirect(BASE_URL . '/client/expired.php');
    }
}

/** Load the current tenant row (cached per request). */
function currentTenant(): ?array {
    static $cache = null;
    $tid = currentTenantId();
    if (!$tid) return null;
    if ($cache && $cache['id'] == $tid) return $cache;
    $cache = db_one('SELECT * FROM ' . tbl('tenants') . ' WHERE id = :id', [':id' => $tid]);
    return $cache;
}

// =============================================================================
// PLAN LIMIT ENFORCEMENT (server-side)
// =============================================================================

/** Load the plan row for a tenant. */
function tenantPlan(int $tenantId): ?array {
    return db_one('SELECT p.* FROM ' . tbl('plans') . ' p
                   JOIN ' . tbl('tenants') . ' t ON t.plan_id = p.id WHERE t.id = :id', [':id' => $tenantId]);
}

/** Decode a plan feature flag. */
function planHasFeature(int $tenantId, string $feature): bool {
    $plan = tenantPlan($tenantId);
    if (!$plan) return false;
    $features = json_decode($plan['features_json'] ?? '{}', true) ?: [];
    if (!array_key_exists($feature, $features)) {
        // Not saved on this plan yet (feature added later) → use its default,
        // so new switches never take away something a restaurant already uses.
        return (bool)(planFeatureRegistry()[$feature]['default'] ?? false);
    }
    return !empty($features[$feature]);
}

/**
 * Every plan feature the software has (Admin → Plans → Features), grouped.
 * 'default' = value used when a plan was saved before the feature existed.
 */
function planFeatureRegistry(): array {
    return [
        // Ordering & operations
        'direct_ordering' => ['label' => 'Direct Ordering (customer QR)',  'group' => 'Ordering',   'default' => false],
        'waiter_ordering' => ['label' => 'Waiter Ordering',                'group' => 'Ordering',   'default' => false],
        'reception'       => ['label' => 'Reception Screen',               'group' => 'Ordering',   'default' => true],
        'kot_screen'      => ['label' => 'KOT / Kitchen Screen',           'group' => 'Ordering',   'default' => false],
        'auto_print'      => ['label' => 'Auto-print KOT',                 'group' => 'Ordering',   'default' => true],
        'call_waiter'     => ['label' => 'Call Waiter / Bill Request',     'group' => 'Ordering',   'default' => true],
        'reservations'    => ['label' => 'Table Reservations',             'group' => 'Ordering',   'default' => true],
        'payment_gateway' => ['label' => 'Online Payment (Razorpay)',      'group' => 'Ordering',   'default' => false],
        // Billing, stock & delivery (v1.18)
        'pos'             => ['label' => 'POS Billing Counter',             'group' => 'Billing & Stock', 'default' => true],
        'khata'           => ['label' => 'Khata / Credit Book',             'group' => 'Billing & Stock', 'default' => true],
        'day_close'       => ['label' => 'Day Close / Cash Tally',          'group' => 'Billing & Stock', 'default' => true],
        'aggregators'     => ['label' => 'Zomato / Swiggy Order Entry',     'group' => 'Billing & Stock', 'default' => true],
        'inventory'       => ['label' => 'Inventory & Recipe Costing',      'group' => 'Billing & Stock', 'default' => true],
        'kitchen_tools'   => ['label' => 'Kitchen Stations & Prep Reports', 'group' => 'Billing & Stock', 'default' => true],
        'delivery'        => ['label' => 'Own Delivery & Takeaway Ordering','group' => 'Billing & Stock', 'default' => true],
        // Growth: marketing, rewards & menu boosters (v1.19)
        'campaigns'       => ['label' => 'WhatsApp / SMS Campaigns',        'group' => 'Growth', 'default' => true],
        'auto_messages'   => ['label' => 'Birthday, Anniversary & Win-back Messages', 'group' => 'Growth', 'default' => true],
        'review_booster'  => ['label' => 'Google Review Booster',           'group' => 'Growth', 'default' => true],
        'whatsapp_bot'    => ['label' => 'WhatsApp Menu Bot',               'group' => 'Growth', 'default' => true],
        'gift_cards'      => ['label' => 'Gift Cards / Vouchers',           'group' => 'Growth', 'default' => true],
        'memberships'     => ['label' => 'Membership / Prepaid Packs',      'group' => 'Growth', 'default' => true],
        'stamp_card'      => ['label' => 'Stamp Card',                      'group' => 'Growth', 'default' => true],
        'diner_referral'  => ['label' => 'Customer Refer-a-Friend',         'group' => 'Growth', 'default' => true],
        'combos'          => ['label' => 'Combos / Meal Builder',           'group' => 'Growth', 'default' => true],
        'upsell'          => ['label' => 'Upsell Suggestions',              'group' => 'Growth', 'default' => true],
        'happy_hours'     => ['label' => 'Happy Hours (time-based price)',  'group' => 'Growth', 'default' => true],
        'dish_info'       => ['label' => 'Calories, Allergens, Spice Choice & Dish Video', 'group' => 'Growth', 'default' => true],
        'item_reviews'    => ['label' => 'Dish Ratings & Reviews',          'group' => 'Growth', 'default' => true],
        'smart_search'    => ['label' => 'Smart & Voice Search',            'group' => 'Growth', 'default' => true],
        'my_orders'       => ['label' => 'My Orders / Favourites (by phone)', 'group' => 'Growth', 'default' => true],
        // Staff & accounts (v1.20)
        'staff_attendance'=> ['label' => 'Staff Attendance (selfie + location)', 'group' => 'Staff & Accounts', 'default' => true],
        'payroll'         => ['label' => 'Salary & Advances',               'group' => 'Staff & Accounts', 'default' => true],
        'staff_reports'   => ['label' => 'Waiter Performance & Void Report','group' => 'Staff & Accounts', 'default' => true],
        'tips'            => ['label' => 'Tips Management',                 'group' => 'Staff & Accounts', 'default' => true],
        'staff_perms'     => ['label' => 'Staff Permissions & Table Assignment', 'group' => 'Staff & Accounts', 'default' => true],
        'shifts'          => ['label' => 'Shift Schedule',                  'group' => 'Staff & Accounts', 'default' => true],
        'checklist'       => ['label' => 'Daily Staff Checklist',           'group' => 'Staff & Accounts', 'default' => true],
        'staff_meals'     => ['label' => 'Staff Meals',                     'group' => 'Staff & Accounts', 'default' => true],
        'pnl'             => ['label' => 'Profit & Loss',                   'group' => 'Staff & Accounts', 'default' => true],
        'gst_report'      => ['label' => 'GST Report (GSTR-1 ready)',       'group' => 'Staff & Accounts', 'default' => true],
        'expenses'        => ['label' => 'Expense Tracker',                 'group' => 'Staff & Accounts', 'default' => true],
        'tally_export'    => ['label' => 'Tally Export',                    'group' => 'Staff & Accounts', 'default' => true],
        'menu_engineering'=> ['label' => 'Menu Engineering',                'group' => 'Staff & Accounts', 'default' => true],
        'daily_chart'     => ['label' => 'Daily Sales Picture on WhatsApp', 'group' => 'Staff & Accounts', 'default' => true],
        'table_turnover'  => ['label' => 'Table Turnover Report',           'group' => 'Staff & Accounts', 'default' => true],
        'reconciliation'  => ['label' => 'Cash / UPI / Card Reconciliation','group' => 'Staff & Accounts', 'default' => true],
        'compare'         => ['label' => 'Year-on-Year & Festival Compare', 'group' => 'Staff & Accounts', 'default' => true],
        'owner_widget'    => ['label' => 'Owner Today Widget',              'group' => 'Staff & Accounts', 'default' => true],
        // Multi-outlet (v1.20) — number of outlets comes from the plan's Max Outlets.
        'multi_outlet'    => ['label' => 'Multi-Outlet (HQ, central menu, royalty, stock transfer)', 'group' => 'Multi-outlet', 'default' => true],
        // Business (v1.21)
        'cloud_brands'    => ['label' => 'Cloud Kitchen Brands',           'group' => 'Business', 'default' => true],
        'approvals'       => ['label' => 'Owner Approval (big discount / void / cancel)', 'group' => 'Business', 'default' => true],
        'corporate'       => ['label' => 'Corporate / Office Monthly Billing', 'group' => 'Business', 'default' => true],
        'catering'        => ['label' => 'Catering & Party Booking',       'group' => 'Business', 'default' => true],
        'banquet'         => ['label' => 'Banquet / Hall Booking',         'group' => 'Business', 'default' => true],
        // Online presence (v1.21)
        'mini_website'    => ['label' => 'Restaurant Mini Website',        'group' => 'Online Presence', 'default' => true],
        'google_profile'  => ['label' => 'Google Business Kit (schema + hours)', 'group' => 'Online Presence', 'default' => true],
        'social_post'     => ['label' => 'Instagram Post Maker',           'group' => 'Online Presence', 'default' => true],
        'poster_maker'    => ['label' => 'Offer Poster / Status Maker',    'group' => 'Online Presence', 'default' => true],
        'menu_pdf'        => ['label' => 'Print-ready Menu Card / PDF',    'group' => 'Online Presence', 'default' => true],
        'directory_listing' => ['label' => 'Listing in Restaurant Directory', 'group' => 'Online Presence', 'default' => true],
        'announcements'   => ['label' => 'Events / Live Music on Menu',    'group' => 'Online Presence', 'default' => true],
        'festival_standees' => ['label' => 'Festival Table Tent Designs',  'group' => 'Online Presence', 'default' => true],
        'social_wifi'     => ['label' => 'Wi-Fi & Social Links on Menu',   'group' => 'Online Presence', 'default' => true],
        // AI & modern (v1.21)
        'voice_order'     => ['label' => 'Voice Ordering on Menu',         'group' => 'AI & Modern', 'default' => true],
        'ai_forecast'     => ['label' => 'AI Demand Forecast',             'group' => 'AI & Modern', 'default' => true],
        'ai_pricing'      => ['label' => 'AI Price Suggestions',           'group' => 'AI & Modern', 'default' => true],
        'ai_review_reply' => ['label' => 'AI Review Reply',                'group' => 'AI & Modern', 'default' => true],
        'ai_photo_enhance'=> ['label' => 'Food Photo Enhancer',            'group' => 'AI & Modern', 'default' => true],
        'kds_voice'       => ['label' => 'Kitchen Voice Alerts',           'group' => 'AI & Modern', 'default' => true],
        'guest_recognition' => ['label' => 'Guest Recognition (by phone)', 'group' => 'AI & Modern', 'default' => true],
        'kiosk'           => ['label' => 'Self-order Kiosk Mode',          'group' => 'AI & Modern', 'default' => true],
        'offline_pos'     => ['label' => 'Offline POS Billing',            'group' => 'AI & Modern', 'default' => true],
        // Customers & marketing
        'coupons'         => ['label' => 'Discount Coupons',               'group' => 'Customers',  'default' => true],
        'loyalty'         => ['label' => 'Loyalty Points',                 'group' => 'Customers',  'default' => true],
        'customers'       => ['label' => 'Customers (CRM)',                'group' => 'Customers',  'default' => true],
        'feedback'        => ['label' => 'Customer Feedback',              'group' => 'Customers',  'default' => true],
        'whatsapp'        => ['label' => 'WhatsApp Notifications',         'group' => 'Customers',  'default' => false],
        // Reports & AI
        'analytics'       => ['label' => 'Reports & Analytics',            'group' => 'Reports & AI', 'default' => false],
        'ai_advisor'      => ['label' => 'AI Business Advisor',            'group' => 'Reports & AI', 'default' => true],
        'ai_chatbot'      => ['label' => 'AI Menu Chatbot',                'group' => 'Reports & AI', 'default' => true],
        'ai_writer'       => ['label' => 'AI Description Writer',          'group' => 'Reports & AI', 'default' => true],
        'ai_photo'        => ['label' => 'AI Auto Photos',                 'group' => 'Reports & AI', 'default' => false],
        // Menu & branding
        'multi_language'  => ['label' => 'Multi-Language Menu',            'group' => 'Menu & Branding', 'default' => false],
        'tv_board'        => ['label' => 'TV Menu Board',                  'group' => 'Menu & Branding', 'default' => true],
        'remove_branding' => ['label' => 'Remove Branding + Premium Designs', 'group' => 'Menu & Branding', 'default' => false],
        'custom_domain'   => ['label' => 'Custom Domain',    'group' => 'Menu & Branding', 'default' => false],
    ];
}

/** Human labels for plan features (Admin → Plans → Features). */
function planFeatureLabels(): array {
    return array_map(fn($f) => preg_replace('/\s*\(.*\)$/', '', $f['label']), planFeatureRegistry());
}

/** Upgrade card shown inside the client panel when the plan lacks a feature. */
function clientUpgradeCard(string $feature): string {
    $label = planFeatureLabels()[$feature] ?? $feature;
    return '<div class="card border-0 shadow-sm"><div class="card-body text-center py-5">'
         . '<i class="bi bi-lock-fill text-warning" style="font-size:2.5rem"></i>'
         . '<h5 class="mt-2">' . e($label) . ' is not included in your plan</h5>'
         . '<p class="text-muted mb-3">Upgrade your plan to use this feature. It turns on instantly after payment.</p>'
         . '<a href="' . e(BASE_URL) . '/client/plans.php" class="btn btn-primary"><i class="bi bi-gem"></i> View plans &amp; upgrade</a>'
         . '</div></div>';
}

/** Full-page notice for staff screens (waiter / kitchen / reception) when the plan lacks a feature. */
function staffFeatureLockedPage(string $feature): void {
    $label = planFeatureLabels()[$feature] ?? $feature;
    http_response_code(403);
    echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Not in plan</title></head>'
       . '<body style="font-family:system-ui;background:#161b22;color:#fff;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;text-align:center;padding:20px">'
       . '<div><div style="font-size:3rem">🔒</div><h2>' . e($label) . ' is not in this restaurant\'s plan</h2>'
       . '<p style="opacity:.8">Please ask the owner to upgrade the plan from the panel (Plans &amp; Billing).</p>'
       . '<p><a href="' . e(BASE_URL) . '/app/" style="color:#f1a208">← Back</a></p></div></body></html>';
    exit;
}

/**
 * Check whether a tenant may add one more of a resource.
 * @param string $type items|categories|tables|waiters|ai
 * @return array{allowed:bool, used:int, max:int, message:string}
 */
function checkPlanLimit(int $tenantId, string $type): array {
    $plan = tenantPlan($tenantId);
    if (!$plan) return ['allowed' => false, 'used' => 0, 'max' => 0, 'message' => 'No plan assigned.'];

    switch ($type) {
        case 'items':
            $used = (int)db_val('SELECT COUNT(*) FROM ' . tbl('items') . ' WHERE tenant_id = :t AND status = 1', [':t' => $tenantId]);
            $max  = (int)$plan['max_items']; break;
        case 'categories':
            $used = (int)db_val('SELECT COUNT(*) FROM ' . tbl('categories') . ' WHERE tenant_id = :t AND status = 1', [':t' => $tenantId]);
            $max  = (int)$plan['max_categories']; break;
        case 'tables':
            $used = (int)db_val('SELECT COUNT(*) FROM ' . tbl('tables') . ' WHERE tenant_id = :t', [':t' => $tenantId]);
            $max  = (int)$plan['max_tables']; break;
        case 'waiters':
            $used = (int)db_val('SELECT COUNT(*) FROM ' . tbl('staff') . ' WHERE tenant_id = :t', [':t' => $tenantId]);
            $max  = (int)$plan['max_waiters']; break;
        case 'ai':
            $used = (int)db_val('SELECT ai_credits_used FROM ' . tbl('tenants') . ' WHERE id = :t', [':t' => $tenantId]);
            $max  = (int)$plan['ai_credits']; break;
        default:
            return ['allowed' => false, 'used' => 0, 'max' => 0, 'message' => 'Unknown limit type.'];
    }
    $allowed = $used < $max;
    return [
        'allowed' => $allowed,
        'used'    => $used,
        'max'     => $max,
        'message' => $allowed ? '' : "Plan limit reached ($used/$max). Please upgrade your plan.",
    ];
}

// =============================================================================
// SUBSCRIPTION / PLAN PURCHASE
// =============================================================================

/**
 * Activate (or renew) a subscription plan for a tenant.
 * Sets plan_id, start_date = today and expiry_date = base + validity_days, and
 * reactivates the account. When the tenant already has an unexpired subscription,
 * the new validity is stacked on top of the remaining days (a true renewal) so
 * paying early never loses time. Used by admin approval and online payment.
 */
function activatePlanForTenant(int $tenantId, int $planId): bool {
    $plan = db_one('SELECT validity_days FROM ' . tbl('plans') . ' WHERE id = :id AND status = 1', [':id' => $planId]);
    if (!$plan) return false;
    $days   = max(1, (int)$plan['validity_days']);
    $today  = date('Y-m-d');
    $tenant = db_one('SELECT plan_id, expiry_date FROM ' . tbl('tenants') . ' WHERE id = :id', [':id' => $tenantId]);
    // Extend from the current expiry when renewing the SAME plan and it's still valid.
    $base = $today;
    if ($tenant && (int)$tenant['plan_id'] === $planId
        && !empty($tenant['expiry_date']) && $tenant['expiry_date'] >= $today) {
        $base = $tenant['expiry_date'];
    }
    $expiry = date('Y-m-d', strtotime($base . ' +' . $days . ' days'));
    db_update('tenants', [
        'plan_id'     => $planId,
        'start_date'  => $today,
        'expiry_date' => $expiry,
        'status'      => 'active',
    ], ['id' => $tenantId]);
    // Reward the referrer (once) now that this restaurant has paid for a plan.
    creditReferralOnActivation($tenantId);
    return true;
}

/** One-time message shown after a redirect (rendered as a toast by admin/_footer.php). */
function flash(string $type, string $message): void {
    $_SESSION['flash'][] = ['type' => $type === 'error' ? 'error' : ($type === 'success' ? 'success' : 'info'), 'msg' => $message];
}

/** Payment modes an admin can record for a subscription payment. */
function planPaymentModes(): array {
    return [
        'upi'    => 'GPay / PhonePe / UPI',
        'cash'   => 'Cash',
        'bank'   => 'Bank transfer (NEFT/IMPS)',
        'card'   => 'Card',
        'cheque' => 'Cheque',
        'online' => 'Online (Razorpay)',
        'other'  => 'Other',
    ];
}

/** Gross plan price incl. GST, before any discount. */
function planGross(array $plan): float {
    $price = (float)$plan['price'];
    $rate  = defined('INVOICE_TAX_RATE') ? INVOICE_TAX_RATE : 0;
    return round($price + $price * $rate / 100, 2);
}

/**
 * Validate an admin-created subscription coupon for a tenant + plan against an
 * amount (incl. GST). Does NOT consume it.
 * @return array{valid:bool,discount:float,code:?string,coupon:?array,message:string}
 */
function planCouponEvaluate(string $code, int $tenantId, array $plan, float $amount): array {
    $fail = fn(string $m) => ['valid' => false, 'discount' => 0.0, 'code' => null, 'coupon' => null, 'message' => $m];
    $code = strtoupper(trim($code));
    if ($code === '') return $fail('Please enter a coupon code.');
    try {
        $c = db_one('SELECT * FROM ' . tbl('plan_coupons') . ' WHERE code = :c AND status = 1', [':c' => $code]);
    } catch (Throwable $e) { return $fail('Coupons are not available yet.'); }
    if (!$c) return $fail('Invalid coupon code.');
    if (!empty($c['expiry_date']) && $c['expiry_date'] < date('Y-m-d')) return $fail('This coupon has expired.');
    if ((int)$c['usage_limit'] > 0 && (int)$c['used_count'] >= (int)$c['usage_limit']) return $fail('This coupon has been fully used.');
    if (!empty($c['plan_id']) && (int)$c['plan_id'] !== (int)$plan['id']) return $fail('This coupon is not valid for the ' . $plan['name'] . ' plan.');
    if ((int)$c['once_per_client'] === 1 && $tenantId > 0) {
        $used = (int)db_val('SELECT COUNT(*) FROM ' . tbl('invoice_details') . ' d JOIN ' . tbl('invoices') . " i ON i.id = d.invoice_id
                             WHERE d.coupon_code = :c AND i.tenant_id = :t AND i.status = 'paid'", [':c' => $code, ':t' => $tenantId]);
        if ($used > 0) return $fail('You have already used this coupon.');
    }
    $d = $c['type'] === 'percent' ? $amount * (float)$c['value'] / 100 : (float)$c['value'];
    if ($c['type'] === 'percent' && (float)$c['max_discount'] > 0) $d = min($d, (float)$c['max_discount']);
    $d = round(min(max($d, 0), $amount), 2);
    return ['valid' => true, 'discount' => $d, 'code' => $code, 'coupon' => $c,
            'message' => 'Coupon applied — you save ' . getSetting('currency', '₹') . rtrim(rtrim(number_format($d, 2), '0'), '.') . '!'];
}

/**
 * Server-side price of a plan for a tenant: GST, launch offer, then coupon.
 * @return array{list_total:float,launch_discount:float,coupon_discount:float,discount:float,total:float,coupon:?string,label:string,message:string,coupon_ok:bool}
 */
function planQuote(int $tenantId, array $plan, string $coupon = ''): array {
    $gross  = planGross($plan);
    $after  = applyLaunchDiscount($tenantId, $gross);
    $launch = round($gross - $after, 2);
    $cd = 0.0; $code = null; $msg = ''; $ok = true;
    if (trim($coupon) !== '') {
        $ev = planCouponEvaluate($coupon, $tenantId, $plan, $after);
        $ok = $ev['valid']; $msg = $ev['message'];
        if ($ev['valid']) { $cd = $ev['discount']; $code = $ev['code']; }
    }
    $labels = [];
    if ($launch > 0) $labels[] = 'Welcome offer';
    if ($code)       $labels[] = 'Coupon ' . $code;
    return [
        'list_total' => $gross, 'launch_discount' => $launch, 'coupon_discount' => $cd,
        'discount' => round($launch + $cd, 2), 'total' => round($after - $cd, 2),
        'coupon' => $code, 'label' => implode(' + ', $labels), 'message' => $msg, 'coupon_ok' => $ok,
    ];
}

/**
 * Raise an invoice for a plan purchase and return [invoiceId, invoiceNo, total].
 *
 * $opts (all optional):
 *   total          final amount incl. GST actually charged (default: planQuote without coupon)
 *   list_total     price incl. GST before discounts (default: planGross)
 *   discount_label e.g. "Coupon WELCOME50" / "Special discount 50%"
 *   coupon_code    consumed (used_count+1) when the invoice is paid
 *   payment_mode   upi|cash|bank|card|cheque|online|other
 *   payment_ref    UTR / Razorpay payment id / receipt no.
 *   note           free text
 *   paid_on        Y-m-d (default today when paid)
 *
 * The final total is split back into taxable value + GST so the invoice stays
 * GST-correct after a discount.
 */
function planInvoice(int $tenantId, array $plan, string $status, array $opts = []): array {
    $rate  = defined('INVOICE_TAX_RATE') ? INVOICE_TAX_RATE : 0;
    if (isset($opts['total'])) {
        $total = round((float)$opts['total'], 2);
        $list  = round((float)($opts['list_total'] ?? planGross($plan)), 2);
        $label = $opts['discount_label'] ?? '';
    } else {
        $q = planQuote($tenantId, $plan);
        $total = $q['total']; $list = $q['list_total']; $label = $q['label'];
    }
    $amount = $rate > 0 ? round($total / (1 + $rate / 100), 2) : $total;
    $tax    = round($total - $amount, 2);
    $next   = (int)db_val('SELECT COALESCE(MAX(id),0) FROM ' . tbl('invoices')) + 1;
    $invNo  = 'INV-' . date('Ym') . '-' . str_pad((string)$next, 4, '0', STR_PAD_LEFT);
    $paidOn = $status === 'paid' ? ($opts['paid_on'] ?? date('Y-m-d')) : null;
    $id = db_insert('invoices', [
        'tenant_id'  => $tenantId,
        'invoice_no' => $invNo,
        'plan_id'    => (int)$plan['id'],
        'amount'     => $amount,
        'tax'        => $tax,
        'total'      => $total,
        'status'     => $status,
        'paid_on'    => $paidOn,
    ]);
    if (function_exists('attrSaveInvoice')) { attrSaveInvoice((int)$id, $tenantId); }   // v1.22.1 campaign on the invoice
    try {
        db_insert('invoice_details', [
            'invoice_id'     => (int)$id,
            'list_total'     => $list,
            'discount'       => max(0, round($list - $total, 2)),
            'discount_label' => $label !== '' ? mb_substr($label, 0, 120) : null,
            'coupon_code'    => !empty($opts['coupon_code']) ? strtoupper($opts['coupon_code']) : null,
            'payment_mode'   => $opts['payment_mode'] ?? null,
            'payment_ref'    => !empty($opts['payment_ref']) ? mb_substr((string)$opts['payment_ref'], 0, 120) : null,
            'note'           => !empty($opts['note']) ? mb_substr((string)$opts['note'], 0, 255) : null,
        ]);
        if ($status === 'paid' && !empty($opts['coupon_code'])) {
            db_query('UPDATE ' . tbl('plan_coupons') . ' SET used_count = used_count + 1 WHERE code = :c', [':c' => strtoupper($opts['coupon_code'])]);
        }
    } catch (Throwable $e) { error_log('planInvoice details: ' . $e->getMessage()); }
    // AK Earn: paid → payment_success / renewal, unpaid → order_created (runs after the response).
    if (function_exists('akEarnInvoicePaid')) {
        $status === 'paid' ? akEarnInvoicePaid((int)$id) : akEarnInvoiceCreated((int)$id);
    }
    if ($status === 'paid' && function_exists('trackInvoicePaid')) { trackInvoicePaid((int)$id); }   // v1.22 conversion: purchase
    return [$id, $invNo, $total];
}

/** Mark an unpaid plan invoice paid (and consume its coupon once). */
function markPlanInvoicePaid(int $invoiceId, string $mode = '', string $ref = ''): void {
    db_update('invoices', ['status' => 'paid', 'paid_on' => date('Y-m-d')], ['id' => $invoiceId]);
    if (function_exists('akEarnInvoicePaid')) { akEarnInvoicePaid($invoiceId); } // AK Earn: payment confirmed
    if (function_exists('trackInvoicePaid')) { trackInvoicePaid($invoiceId); }    // v1.22 conversion: purchase
    try {
        $d = db_one('SELECT * FROM ' . tbl('invoice_details') . ' WHERE invoice_id = :i', [':i' => $invoiceId]);
        if ($d) {
            $upd = [];
            if ($mode !== '' && empty($d['payment_mode'])) $upd['payment_mode'] = $mode;
            if ($ref !== '' && empty($d['payment_ref']))   $upd['payment_ref'] = $ref;
            if ($upd) db_update('invoice_details', $upd, ['invoice_id' => $invoiceId]);
            if (!empty($d['coupon_code'])) {
                db_query('UPDATE ' . tbl('plan_coupons') . ' SET used_count = used_count + 1 WHERE code = :c', [':c' => $d['coupon_code']]);
            }
        }
    } catch (Throwable $e) { /* details table not migrated yet */ }
}

/** WhatsApp the client that a payment was received, with the invoice link (template: payment_received). */
function notifyPlanPaid(int $tenantId, int $invoiceId, array $plan, float $total): void {
    try {
        $t = db_one('SELECT * FROM ' . tbl('tenants') . ' WHERE id = :id', [':id' => $tenantId]);
        if (!$t) return;
        $to = preg_replace('/\D/', '', (string)(($t['whatsapp_no'] ?? '') ?: ($t['mobile'] ?? '')));
        if ($to === '') return;
        sendWaTemplate('payment_received', $to, [
            'plan_name'   => $plan['name'],
            'total'       => getSetting('currency', '₹') . number_format($total, 2),
            'invoice_url' => rtrim(BASE_URL, '/') . '/invoice.php?id=' . $invoiceId,
        ], null, $tenantId);
    } catch (Throwable $e) { error_log('notifyPlanPaid: ' . $e->getMessage()); }
}

/** Whether online (Razorpay) checkout is fully configured. */
function razorpayEnabled(): bool {
    return trim((string)getSetting('razorpay_key_id', '')) !== ''
        && trim((string)getSetting('razorpay_secret', '')) !== '';
}

/**
 * Platform UPI / manual-payment config used for offline subscription payments.
 * Falls back to the owner's default GPay number so it works out of the box.
 */
function platformUpi(): array {
    $number = trim((string)getSetting('upi_number', '9978123146'));
    return [
        'number'   => $number,
        'id'       => trim((string)getSetting('upi_id', '')),
        'name'     => trim((string)getSetting('upi_payee_name', getSetting('site_name', 'AK Menu System'))),
        'whatsapp' => preg_replace('/\D/', '', (string)getWaSetting('support_number', getSetting('support_whatsapp', $number))),
    ];
}

/** Build a UPI deep-link (upi://pay?...) for a given amount. Empty if no VPA/number. */
function upiPayLink(float $amount, string $note = 'Subscription'): string {
    $cfg = platformUpi();
    $pa  = $cfg['id'] !== '' ? $cfg['id'] : '';
    if ($pa === '') return '';   // a bare mobile number is not a valid UPI address
    $q = http_build_query([
        'pa' => $pa,
        'pn' => $cfg['name'] ?: 'AK Menu System',
        'am' => number_format($amount, 2, '.', ''),
        'cu' => 'INR',
        'tn' => $note,
    ]);
    return 'upi://pay?' . $q;
}

/** Count of pending subscription upgrade requests (for the admin badge). */
function pendingPlanRequests(): int {
    try {
        return (int)db_val('SELECT COUNT(*) FROM ' . tbl('plan_requests') . " WHERE status = 'pending'");
    } catch (Throwable $e) {
        return 0;
    }
}

// =============================================================================
// TRIAL PLAN + LAUNCH OFFER + PLAN SUGGESTION
// =============================================================================

/**
 * The plan a new signup should get for its free trial. Admin can pin one via the
 * `trial_plan_id` setting; otherwise the most feature-rich free plan is used,
 * falling back to the most feature-rich active plan (so trials get the BEST plan).
 */
function trialPlan(): ?array {
    $id = (int)getSetting('trial_plan_id', 0);
    if ($id) {
        $p = db_one('SELECT * FROM ' . tbl('plans') . ' WHERE id = :id AND status = 1', [':id' => $id]);
        if ($p) return $p;
    }
    // Best free plan (unlimited-ish) …
    $p = db_one('SELECT * FROM ' . tbl('plans') . ' WHERE price = 0 AND status = 1 ORDER BY max_items DESC, validity_days DESC LIMIT 1');
    if ($p) return $p;
    // … else the most generous active plan.
    return db_one('SELECT * FROM ' . tbl('plans') . ' WHERE status = 1 ORDER BY max_items DESC, price DESC LIMIT 1');
}

/** Configured trial length in days (default 7). */
function trialDays(): int {
    $d = (int)getSetting('trial_days', 0);
    return $d > 0 ? $d : 7;
}

/**
 * Launch (welcome) discount state for a tenant: a % off if they upgrade within
 * N hours of opening the account. Configurable + auto-expiring.
 * @return array{active:bool,percent:int,seconds_left:int,ends_at:?string}
 */
function launchOffer(int $tenantId): array {
    $out = ['active' => false, 'percent' => 0, 'seconds_left' => 0, 'ends_at' => null];
    if (getSetting('launch_offer_enabled', '1') !== '1') return $out;
    $percent = (int)getSetting('launch_offer_percent', 50);
    $hours   = (int)getSetting('launch_offer_hours', 24);
    if ($percent <= 0 || $hours <= 0 || $tenantId <= 0) return $out;
    $t = db_one('SELECT created_at FROM ' . tbl('tenants') . ' WHERE id = :id', [':id' => $tenantId]);
    if (!$t || empty($t['created_at'])) return $out;
    $ends = strtotime($t['created_at']) + $hours * 3600;
    $left = $ends - time();
    if ($left <= 0) return $out;
    return ['active' => true, 'percent' => min(100, $percent), 'seconds_left' => $left, 'ends_at' => date('c', $ends)];
}

/** Apply the launch discount to a gross amount for a tenant (returns the payable). */
function applyLaunchDiscount(int $tenantId, float $amount): float {
    $o = launchOffer($tenantId);
    if (!$o['active']) return round($amount, 2);
    return round($amount * (100 - $o['percent']) / 100, 2);
}

/**
 * Suggest the cheapest PAID plan that comfortably fits a tenant's current menu
 * size (items/categories/tables). Returns a plan id, or null.
 */
function suggestPlanForTenant(int $tenantId): ?int {
    try {
        $items  = (int)db_val('SELECT COUNT(*) FROM ' . tbl('items') . ' WHERE tenant_id = :t AND status = 1', [':t' => $tenantId]);
        $cats   = (int)db_val('SELECT COUNT(*) FROM ' . tbl('categories') . ' WHERE tenant_id = :t AND status = 1', [':t' => $tenantId]);
        $tables = (int)db_val('SELECT COUNT(*) FROM ' . tbl('tables') . ' WHERE tenant_id = :t', [':t' => $tenantId]);
        $plans  = db_all('SELECT * FROM ' . tbl('plans') . ' WHERE status = 1 AND price > 0 ORDER BY price ASC');
        foreach ($plans as $p) {
            if ((int)$p['max_items'] >= $items && (int)$p['max_categories'] >= $cats && (int)$p['max_tables'] >= $tables) {
                return (int)$p['id'];
            }
        }
        return $plans ? (int)$plans[count($plans) - 1]['id'] : null;
    } catch (Throwable $e) { return null; }
}

// =============================================================================
// REFER & EARN
// =============================================================================

/** Bonus days a referrer earns when a referred restaurant activates a paid plan. */
function referralRewardDays(): int {
    return max(0, (int)getSetting('referral_reward_days', 30));
}

/** Get (or lazily generate + store) a tenant's own shareable referral code. */
function tenantReferralCode(int $tenantId): string {
    if ($tenantId <= 0) return '';
    try {
        $code = db_val('SELECT referral_code FROM ' . tbl('tenants') . ' WHERE id = :id', [':id' => $tenantId]);
        if ($code) return $code;
        // Generate a short, unambiguous code and ensure uniqueness.
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        for ($try = 0; $try < 6; $try++) {
            $c = 'AK';
            for ($i = 0; $i < 5; $i++) { $c .= $alphabet[random_int(0, strlen($alphabet) - 1)]; }
            $exists = db_val('SELECT COUNT(*) FROM ' . tbl('tenants') . ' WHERE referral_code = :c', [':c' => $c]);
            if (!$exists) {
                db_update('tenants', ['referral_code' => $c], ['id' => $tenantId]);
                return $c;
            }
        }
    } catch (Throwable $e) { /* column missing pre-migration */ }
    return '';
}

/** Resolve a referral code to the referrer tenant id (0 if invalid/self). */
function referrerIdFromCode(string $code): int {
    $code = strtoupper(trim($code));
    if ($code === '') return 0;
    try {
        return (int)db_val('SELECT id FROM ' . tbl('tenants') . " WHERE referral_code = :c AND status = 'active' LIMIT 1", [':c' => $code]);
    } catch (Throwable $e) { return 0; }
}

/** Public share link a tenant can send to invite other restaurants. */
function referralLink(int $tenantId): string {
    $code = tenantReferralCode($tenantId);
    return $code ? BASE_URL . '/signup.php?ref=' . rawurlencode($code) : BASE_URL . '/signup.php';
}

/**
 * Credit the referrer when a referred restaurant activates a PAID plan.
 * Idempotent: only rewards a 'pending' referral once. Extends the referrer's
 * expiry by referralRewardDays() and pings them on WhatsApp. Never throws.
 */
function creditReferralOnActivation(int $referredTenantId): void {
    try {
        $ref = db_one('SELECT * FROM ' . tbl('referrals') . " WHERE referred_id = :r AND status = 'pending' LIMIT 1", [':r' => $referredTenantId]);
        if (!$ref) return;
        $days = referralRewardDays();
        $referrerId = (int)$ref['referrer_id'];
        if ($days > 0 && $referrerId > 0) {
            $referrer = db_one('SELECT expiry_date, mobile, whatsapp_no, restaurant_name FROM ' . tbl('tenants') . ' WHERE id = :id', [':id' => $referrerId]);
            if ($referrer) {
                $base = (!empty($referrer['expiry_date']) && $referrer['expiry_date'] >= date('Y-m-d')) ? $referrer['expiry_date'] : date('Y-m-d');
                $newExpiry = date('Y-m-d', strtotime($base . ' +' . $days . ' days'));
                db_update('tenants', ['expiry_date' => $newExpiry], ['id' => $referrerId]);
                $to = $referrer['whatsapp_no'] ?: $referrer['mobile'];
                if ($to) {
                    sendWhatsApp($to, "🎉 Referral reward! You earned $days extra days. Your plan is now valid till $newExpiry. Thanks for spreading the word!", null, $referrerId, 'manual');
                }
            }
        }
        db_update('referrals', ['status' => 'rewarded', 'reward_days' => $days, 'rewarded_at' => date('Y-m-d H:i:s')], ['id' => (int)$ref['id']]);
        logActivity('tenant', $referrerId, 'Earned referral reward (' . $days . ' days)');
    } catch (Throwable $e) {
        error_log('creditReferralOnActivation: ' . $e->getMessage());
    }
}

// =============================================================================
// FILE UPLOADS
// =============================================================================

/**
 * Validate + store an uploaded image, returning the relative path or null.
 * @param array  $file   $_FILES['x'] entry
 * @param string $folder subfolder under /uploads (e.g. 'items', 'logos')
 */
function uploadImage(array $file, string $folder = 'items', int $maxBytes = 4194304): ?string {
    if (empty($file['tmp_name']) || $file['error'] !== UPLOAD_ERR_OK) return null;
    if ($file['size'] > $maxBytes) return null;

    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif', 'application/pdf' => 'pdf'];
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = $finfo->file($file['tmp_name']);
    if (!isset($allowed[$mime])) return null;

    $ext = $allowed[$mime];
    $dir = UPLOAD_PATH . '/' . preg_replace('/[^a-z0-9_]/', '', $folder);
    if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
    $name = bin2hex(random_bytes(16)) . '.' . $ext;
    $dest = $dir . '/' . $name;
    if (!move_uploaded_file($file['tmp_name'], $dest)) return null;

    // Best-effort WebP conversion for raster images to speed public menu.
    if (function_exists('imagewebp') && in_array($ext, ['jpg', 'png']) && getSetting('webp_convert', '1') === '1') {
        $webp = convertToWebp($dest, $ext);
        if ($webp) { @unlink($dest); return 'uploads/' . basename($dir) . '/' . basename($webp); }
    }
    return 'uploads/' . basename($dir) . '/' . $name;
}

/** Convert a JPG/PNG file to WebP; returns new path or null. */
function convertToWebp(string $path, string $ext): ?string {
    $img = $ext === 'png' ? @imagecreatefrompng($path) : @imagecreatefromjpeg($path);
    if (!$img) return null;
    if ($ext === 'png') { imagepalettetotruecolor($img); imagealphablending($img, true); imagesavealpha($img, true); }
    $out = preg_replace('/\.(jpg|png)$/', '.webp', $path);
    imagewebp($img, $out, 82);
    imagedestroy($img);
    return file_exists($out) ? $out : null;
}

// =============================================================================
// ACTIVITY & AI LOGGING
// =============================================================================

/** Record an audit-log entry. */
function logActivity(string $userType, ?int $userId, string $action): void {
    db_insert('activity_logs', [
        'user_type' => $userType, 'user_id' => $userId,
        'action' => $action, 'ip' => clientIp(),
    ]);
}

/** Record a Gemini AI usage row. */
function logAi(?int $tenantId, string $type, int $tokens, string $status): void {
    db_insert('ai_logs', ['tenant_id' => $tenantId, 'type' => $type, 'tokens' => $tokens, 'status' => $status]);
}

/**
 * Apply any pending updates/*.sql not yet recorded in the `migrations` table.
 * Idempotent + best-effort: wrapped so it can NEVER break the page. Runs at most
 * once per request. Called from the admin panel and the client panel so new
 * tables/columns appear as soon as an owner or admin opens their dashboard.
 */
function ak_run_pending_migrations(): void {
    static $ran = false;
    if ($ran) { return; }
    $ran = true;
    global $pdo;
    try {
        if (!isset($pdo)) { return; }
        $dir = (defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__)) . '/updates';
        if (!is_dir($dir)) { return; }
        $prefix = defined('DB_PREFIX') ? DB_PREFIX : '';

        $files = [];
        foreach (glob($dir . '/*.sql') ?: [] as $f) {
            $base = basename($f);
            if (!preg_match('/^(\d+\.\d+\.\d+)\.sql$/', $base, $m)) { continue; }
            $files[] = ['file' => $f, 'base' => $base, 'ver' => $m[1]];
        }
        usort($files, fn($a, $b) => version_compare($a['ver'], $b['ver']));

        foreach ($files as $mig) {
            $done = (int)db_val('SELECT COUNT(*) FROM ' . tbl('migrations') . ' WHERE file_name = :f', [':f' => $mig['base']]);
            if ($done > 0) { continue; }
            $raw = @file_get_contents($mig['file']);
            if ($raw === false) { continue; }
            $raw = str_replace('{PREFIX}', $prefix, $raw);

            $buf = ''; $stmts = [];
            foreach (preg_split('/\r\n|\n|\r/', $raw) as $line) {
                $t = trim($line);
                if ($t === '' || strncmp($t, '--', 2) === 0) { continue; }
                $buf .= $line . "\n";
                if (substr(rtrim($line), -1) === ';') { $stmts[] = rtrim(rtrim($buf), ";\n "); $buf = ''; }
            }
            if (trim($buf) !== '') { $stmts[] = rtrim(trim($buf), ';'); }

            try {
                foreach ($stmts as $stmt) { if (trim($stmt) !== '') { $pdo->exec($stmt); } }
                db_insert('migrations', ['version' => $mig['ver'], 'file_name' => $mig['base']]);
            } catch (Throwable $e) {
                error_log('run_pending_migrations ' . $mig['base'] . ' failed: ' . $e->getMessage());
            }
        }
    } catch (Throwable $e) {
        error_log('ak_run_pending_migrations error: ' . $e->getMessage());
    }
}

// =============================================================================
// LOYALTY POINTS  (1 point = 1 currency unit; append-only ledger, balance = SUM)
// =============================================================================

/** Per-restaurant loyalty configuration with safe defaults (works pre-migration). */
function loyaltyConfig(int $tenantId): array {
    $defaults = ['enabled' => false, 'earn_percent' => 5.0, 'min_redeem' => 50, 'max_redeem_pct' => 20.0];
    try {
        $row = db_one('SELECT * FROM ' . tbl('loyalty_settings') . ' WHERE tenant_id = :t', [':t' => $tenantId]);
    } catch (Throwable $e) { return $defaults; } // table not migrated yet → disabled
    if (!$row) { return $defaults; }
    return [
        'enabled'        => (int)$row['enabled'] === 1 && planHasFeature($tenantId, 'loyalty'),   // plan feature
        'earn_percent'   => (float)$row['earn_percent'],
        'min_redeem'     => max(1, (int)$row['min_redeem']),
        'max_redeem_pct' => min(100, max(0, (float)$row['max_redeem_pct'])),
    ];
}

/** Current point balance for a customer at a restaurant (0 on any error). */
function loyaltyBalance(int $tenantId, string $mobile): int {
    $mobile = preg_replace('/[^0-9]/', '', $mobile);
    if ($mobile === '') { return 0; }
    try {
        return (int)db_val('SELECT COALESCE(SUM(points),0) FROM ' . tbl('loyalty_ledger') . '
                            WHERE tenant_id = :t AND customer_mobile = :m', [':t' => $tenantId, ':m' => $mobile]);
    } catch (Throwable $e) { return 0; }
}

/** Per-restaurant online-payment (Razorpay) config. Defensive; never throws. */
function tenantPaymentConfig(int $tenantId): array {
    $d = ['razorpay_enabled' => false, 'key_id' => '', 'key_secret' => ''];
    try {
        $row = db_one('SELECT * FROM ' . tbl('tenant_payment_settings') . ' WHERE tenant_id = :t', [':t' => $tenantId]);
    } catch (Throwable $e) { return $d; }
    if (!$row) { return $d; }
    $keyId  = trim((string)($row['razorpay_key_id'] ?? ''));
    $secret = trim((string)($row['razorpay_key_secret'] ?? ''));
    return [
        'razorpay_enabled' => (int)$row['razorpay_enabled'] === 1 && $keyId !== '' && $secret !== ''
                              && planHasFeature($tenantId, 'payment_gateway'),   // plan feature
        'key_id'           => $keyId,
        'key_secret'       => $secret,
    ];
}

// =============================================================================
// STAFF APP  (property code + unified login resolution)
// =============================================================================

/** The restaurant's short numeric Property Code for staff login (generated once). */
function propertyCode(int $tenantId): string {
    try {
        $c = db_val('SELECT property_code FROM ' . tbl('tenant_app_codes') . ' WHERE tenant_id = :t', [':t' => $tenantId]);
        if ($c) { return (string)$c; }
        // Generate a unique 4-digit code (fall back to 5 digits if the space fills).
        for ($i = 0; $i < 40; $i++) {
            $code = (string)random_int(1000, 9999);
            if (db_val('SELECT tenant_id FROM ' . tbl('tenant_app_codes') . ' WHERE property_code = :c', [':c' => $code])) { continue; }
            try {
                db_insert('tenant_app_codes', ['tenant_id' => $tenantId, 'property_code' => $code, 'created_at' => date('Y-m-d H:i:s')]);
                return $code;
            } catch (Throwable $e) { /* race → retry */ }
        }
        $code = (string)random_int(10000, 99999);
        db_insert('tenant_app_codes', ['tenant_id' => $tenantId, 'property_code' => $code, 'created_at' => date('Y-m-d H:i:s')]);
        return $code;
    } catch (Throwable $e) { return ''; } // table not migrated yet
}

/** Resolve a tenant from a staff login code: property code → tenant id → slug. */
function tenantByLoginCode(string $code): ?array {
    $code = trim($code);
    if ($code === '') { return null; }
    try {
        $row = db_one('SELECT t.* FROM ' . tbl('tenant_app_codes') . ' c
                       JOIN ' . tbl('tenants') . ' t ON t.id = c.tenant_id
                       WHERE c.property_code = :c', [':c' => $code]);
        if ($row) { return $row; }
    } catch (Throwable $e) { /* table missing pre-migration → fall through */ }
    if (ctype_digit($code)) {
        $row = db_one('SELECT * FROM ' . tbl('tenants') . ' WHERE id = :c', [':c' => $code]);
        if ($row) { return $row; }
    }
    return db_one('SELECT * FROM ' . tbl('tenants') . ' WHERE slug = :c', [':c' => $code]);
}

/** Append a ledger entry (earn: +points, redeem: -points). Never throws. */
function loyaltyAdd(int $tenantId, string $mobile, int $points, string $type, ?int $orderId = null, string $note = ''): void {
    $mobile = preg_replace('/[^0-9]/', '', $mobile);
    if ($mobile === '' || $points === 0) { return; }
    try {
        db_insert('loyalty_ledger', [
            'tenant_id'       => $tenantId,
            'customer_mobile' => $mobile,
            'order_id'        => $orderId,
            'points'          => $points,
            'type'            => in_array($type, ['earn', 'redeem', 'adjust'], true) ? $type : 'adjust',
            'note'            => $note !== '' ? mb_substr($note, 0, 160) : null,
            'created_at'      => date('Y-m-d H:i:s'),
        ]);
    } catch (Throwable $e) { error_log('loyaltyAdd: ' . $e->getMessage()); }
}

// =============================================================================
// JSON API RESPONSES  (contract: {status, message, data})
// =============================================================================

function jsonResponse(string $status, string $message = '', $data = [], int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['status' => $status, 'message' => $message, 'data' => $data], JSON_UNESCAPED_UNICODE);
    exit;
}
function jsonSuccess(string $message = '', $data = []): void { jsonResponse('success', $message, $data); }
function jsonError(string $message = 'Error', int $code = 400, $data = []): void { jsonResponse('error', $message, $data, $code); }

// =============================================================================
// UTILITIES
// =============================================================================

/** Safe redirect helper. */
function redirect(string $url): void { header('Location: ' . $url); exit; }

/** Generate a URL-safe slug, unique within tenants. */
function makeSlug(string $text): string {
    $slug = strtolower(trim($text));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
    $slug = trim($slug, '-');
    if ($slug === '') { $slug = 'r'; }
    $base = $slug; $i = 1;
    while (db_val('SELECT COUNT(*) FROM ' . tbl('tenants') . ' WHERE slug = :s', [':s' => $slug]) > 0) {
        $slug = $base . '-' . (++$i);
    }
    return $slug;
}

/** Random token for QR/table links. */
function randomToken(int $len = 24): string {
    return substr(bin2hex(random_bytes($len)), 0, $len);
}

/** Format currency using the tenant/global currency symbol. */
function money($amount, ?string $symbol = null): string {
    $symbol = $symbol ?? getSetting('currency', DEFAULT_CURRENCY);
    return $symbol . number_format((float)$amount, 2);
}

/** Generate a sequential-ish order number for a tenant. */
function nextOrderNo(int $tenantId): string {
    $count = (int)db_val('SELECT COUNT(*) FROM ' . tbl('orders') . ' WHERE tenant_id = :t AND DATE(created_at) = CURDATE()', [':t' => $tenantId]);
    return date('ymd') . '-' . str_pad((string)($count + 1), 4, '0', STR_PAD_LEFT);
}

/** Whether a restaurant is currently open based on its hours. */
function isRestaurantOpen(array $tenant): bool {
    if (empty($tenant['opening_time']) || empty($tenant['closing_time'])) return true;
    $now = date('H:i:s');
    $o = $tenant['opening_time']; $c = $tenant['closing_time'];
    if ($c > $o) return $now >= $o && $now <= $c;
    return $now >= $o || $now <= $c; // overnight
}

// =============================================================================
// I18N
// =============================================================================

$__lang = null;

/** Load the active language array (en/gu). */
function loadLang(?string $code = null): array {
    global $__lang;
    if ($__lang !== null && $code === null) return $__lang;
    $code = $code ?: ($_SESSION['lang'] ?? getSetting('default_language', 'en'));
    $code = in_array($code, ['en', 'gu', 'hi', 'mr', 'ta'], true) ? $code : 'en';
    $file = LANG_PATH . '/' . $code . '.php';
    $__lang = file_exists($file) ? require $file : [];
    // v1.19 extra menu languages fall back to English for missing words.
    if (!in_array($code, ['en', 'gu'], true)) { $__lang = array_merge(require LANG_PATH . '/en.php', $__lang); }
    return $__lang;
}

/** Translate a key with fallback to the key itself. */
function __(string $key): string {
    $lang = loadLang();
    return $lang[$key] ?? $key;
}

/** Active language code. */
function currentLang(): string {
    return $_SESSION['lang'] ?? getSetting('default_language', 'en');
}

// =============================================================================
// WHATSAPP INTEGRATION  (bulk.akdwk.in gateway)
// =============================================================================

/**
 * Normalise an Indian mobile number to gateway format (91XXXXXXXXXX).
 * Returns null if it cannot be validated.
 */
function formatWaNumber(string $number): ?string {
    // Keep digits only — tolerate spaces, +, -, (), dots, unicode separators, etc.
    $n = preg_replace('/\D+/', '', $number);
    if ($n === '') return null;
    // Drop an international access prefix like 00 (e.g. "0091 98765 43210").
    if (strncmp($n, '00', 2) === 0) { $n = substr($n, 2); }
    // Already country-coded Indian mobile: 91 + 10-digit (6-9) — accept as-is.
    if (preg_match('/^91[6-9]\d{9}$/', $n)) { return $n; }
    // Strip a local trunk "0" prefix (e.g. "0 9876543210").
    $n = ltrim($n, '0');
    if (preg_match('/^91[6-9]\d{9}$/', $n)) { return $n; }
    // Bare 10-digit Indian mobile — add the country code.
    if (preg_match('/^[6-9]\d{9}$/', $n)) { return '91' . $n; }
    // Any other 10-digit number — still route via India's code.
    if (preg_match('/^\d{10}$/', $n)) { return '91' . $n; }
    // Any other plausible international number (11-15 digits) — send as typed.
    if (preg_match('/^\d{11,15}$/', $n)) { return $n; }
    return null;
}

/**
 * Build a working https://wa.me/ link for any stored number (adds the country
 * code, tolerates +91 / spaces / leading 0). Returns '' when the number is unusable.
 */
function waMeUrl(?string $number, string $text = ''): string {
    $n = $number !== null ? formatWaNumber($number) : null;
    if (!$n) return '';
    return 'https://wa.me/' . $n . ($text !== '' ? '?text=' . rawurlencode($text) : '');
}

/**
 * Reduce any typed mobile to the canonical bare 10-digit local number used as the
 * login/lookup key (accepts +91, 0091, leading 0, spaces, dashes).
 */
function normalizeMobile(string $raw): string {
    $n = preg_replace('/\D+/', '', $raw);
    if (strncmp($n, '0091', 4) === 0) { $n = substr($n, 4); }
    if (strlen($n) === 12 && strncmp($n, '91', 2) === 0) { $n = substr($n, 2); }
    return ltrim($n, '0');
}

/**
 * Queue (or immediately send) a WhatsApp message via the gateway.
 * Non-blocking by default: inserts a 'pending' log row for the cron worker.
 *
 * @param bool $immediate send now (used by signup flow) with a short timeout.
 * @return int the whatsapp_logs id
 */
function sendWhatsApp(string $number, string $message, ?string $mediaUrl = null, ?int $tenantId = null, string $triggerKey = 'manual', bool $immediate = false): int {
    // Global kill switch — when WhatsApp is turned off in the admin panel, nothing
    // is queued or sent (orders, notifications, everything). No "pending" pile-up.
    if (getWaSetting('enabled', '1') !== '1') {
        return 0;
    }
    // Restaurant's own business messages (orders, bills, daily summary, bookings,
    // menu links) need the plan's WhatsApp feature. Platform messages to the
    // owner (OTP, welcome, plan & payment notices, support) always go.
    if ($tenantId && in_array($triggerKey, ['new_order', 'order_ready', 'order_completed', 'daily_summary', 'reservation', 'menu_link', 'standee'], true)
        && !planHasFeature((int)$tenantId, 'whatsapp')) {
        return 0;
    }
    $formatted = formatWaNumber($number);
    $logId = db_insert('whatsapp_logs', [
        'tenant_id'  => $tenantId,
        'trigger_key'=> $triggerKey,
        'number'     => $formatted ?: $number,
        'message'    => $message,
        'media_url'  => $mediaUrl,
        'status'     => 'pending',
    ]);
    if (!$formatted) {
        db_update('whatsapp_logs', ['status' => 'failed', 'response' => 'Invalid number'], ['id' => $logId]);
        return $logId;
    }
    if ($immediate) {
        dispatchWhatsAppLog($logId, 10);
    } else {
        // Best-effort: nudge the queue to drain in the background so messages
        // don't sit "pending" forever on hosts without a cron job configured.
        pokeWhatsAppQueue();
    }
    return $logId;
}

/**
 * Send up to $limit pending WhatsApp messages now. Reusable by the cron worker,
 * the "poke" self-request, and the admin "Send pending" button.
 * @return int number actually sent
 */
function processWhatsAppQueue(int $limit = 15, int $timeout = 15, int $delaySeconds = 0): int {
    if (getWaSetting('enabled', '1') !== '1') return 0;
    $rows = db_all('SELECT id FROM ' . tbl('whatsapp_logs') . "
                    WHERE status = 'pending' AND retry_count < 3
                    ORDER BY id ASC LIMIT " . max(1, $limit));
    $sent = 0;
    foreach ($rows as $i => $r) {
        if ($i > 0 && $delaySeconds > 0) { sleep($delaySeconds); }
        if (dispatchWhatsAppLog((int)$r['id'], $timeout)) { $sent++; }
    }
    return $sent;
}

/**
 * Fire-and-forget loopback request that triggers the queue worker in a separate
 * PHP process, so the current request is never blocked. This is the "poor man's
 * cron" that makes queued messages send on shared hosts without a real cron job.
 * A proper 1-minute cron is still recommended for guaranteed delivery.
 */
function pokeWhatsAppQueue(): void {
    if (!function_exists('curl_init')) return;
    $secret = getSetting('cron_secret', '');
    $url = BASE_URL . '/cron/whatsapp_queue.php?key=' . urlencode($secret) . '&poke=1';
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT_MS     => 300,   // don't wait for it to finish
        CURLOPT_NOSIGNAL       => true,
        CURLOPT_CONNECTTIMEOUT_MS => 300,
    ]);
    @curl_exec($ch);
    @curl_close($ch);
}

/** Actually POST a single queued log row to the gateway. */
function dispatchWhatsAppLog(int $logId, int $timeout = 20): bool {
    $log = db_one('SELECT * FROM ' . tbl('whatsapp_logs') . ' WHERE id = :id', [':id' => $logId]);
    if (!$log || $log['status'] === 'sent') return false;
    if (getWaSetting('enabled', '1') !== '1') {
        db_update('whatsapp_logs', ['status' => 'failed', 'response' => 'WhatsApp disabled'], ['id' => $logId]);
        return false;
    }

    // Meta WhatsApp Cloud API path (official). Falls through to the legacy
    // gateway below when the provider is not 'cloud'.
    if (function_exists('waCloudEnabled') && waCloudEnabled()) {
        return waCloudDispatch($log, $logId);
    }

    $payload = [
        'api_key'    => getWaSetting('api_key', ''),
        'number'     => $log['number'],
        'message'    => $log['message'],
        'session_id' => getWaSetting('session_id', ''),
    ];
    if (!empty($log['media_url'])) { $payload['media_url'] = $log['media_url']; }

    $ch = curl_init(getWaSetting('base_url', 'https://bulk.akdwk.in/api.php'));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_TIMEOUT        => $timeout,
    ]);
    $resp = curl_exec($ch);
    $err  = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $ok = ($resp !== false && $httpCode >= 200 && $httpCode < 300 && stripos((string)$resp, 'error') === false);
    db_update('whatsapp_logs', [
        'status'      => $ok ? 'sent' : 'failed',
        'response'    => $err ?: (string)$resp,
        'retry_count' => (int)$log['retry_count'] + 1,
        'sent_at'     => $ok ? date('Y-m-d H:i:s') : null,
    ], ['id' => $logId]);
    return $ok;
}

/**
 * Render a WhatsApp template with placeholder substitution and queue it.
 */
function sendWaTemplate(string $triggerKey, string $number, array $vars = [], ?string $mediaUrl = null, ?int $tenantId = null, bool $immediate = false): ?int {
    $tpl = db_one('SELECT * FROM ' . tbl('whatsapp_templates') . ' WHERE trigger_key = :k AND is_active = 1', [':k' => $triggerKey]);
    if (!$tpl) return null;
    $lang = ($tenantId && ($t = db_one('SELECT language FROM ' . tbl('tenants') . ' WHERE id=:i', [':i'=>$tenantId]))) ? $t['language'] : getSetting('default_language', 'en');
    $body = $lang === 'gu' && !empty($tpl['message_gu']) ? $tpl['message_gu'] : $tpl['message_en'];
    // Footer: branding + "make your own" referral link for customers, team/support for owners.
    $aud = in_array($triggerKey, waCustomerTriggers(), true) ? 'customer'
         : (in_array($triggerKey, waOwnerTriggers(), true) ? 'owner' : '');
    if ($aud !== '') {
        $f = waFooter($aud, $tenantId, $lang);
        if ($f !== '') { $body = rtrim(str_replace('\n', "\n", $body)) . "\n\n" . $f; }
    }
    // Never send a raw "{placeholder}": unfilled tokens are dropped and blank lines tidied.
    $body = waFinalizeBody($body, $vars, $tenantId);
    return sendWhatsApp($number, $body, $mediaUrl, $tenantId, $triggerKey, $immediate);
}

/** Replace {placeholder} tokens; supports \n literal newlines. */
function renderPlaceholders(string $tpl, array $vars): string {
    $tpl = str_replace('\n', "\n", $tpl);
    foreach ($vars as $k => $v) { $tpl = str_replace('{' . $k . '}', (string)$v, $tpl); }
    return $tpl;
}

/**
 * Standard variables every WhatsApp template may use, filled from the
 * restaurant row: restaurant_name, owner_name, menu_url, mobile, plan_name,
 * expiry_date, login_url. Caller-supplied values always win.
 */
function waDefaultVars(?int $tenantId): array {
    $v = [
        'login_url'      => BASE_URL . '/client/login.php',
        'renew_url'      => BASE_URL . '/client/plans.php',
        'site_name'      => getSetting('site_name', 'AK Menu System'),
        'support_number' => (string)getWaSetting('support_number', getSetting('support_whatsapp', '')),
        'signup_url'     => BASE_URL . '/signup.php',
    ];
    $v['referral_link'] = $v['signup_url'];
    if (!$tenantId) return $v;
    try {
        $t = db_one('SELECT * FROM ' . tbl('tenants') . ' WHERE id = :i', [':i' => $tenantId]);
        if (!$t) return $v;
        $plan = tenantPlan($tenantId);
        $v += [
            'restaurant_name' => $t['restaurant_name'],
            'owner_name'      => $t['owner_name'] ?: $t['restaurant_name'],
            'name'            => $t['owner_name'] ?: $t['restaurant_name'],
            'menu_url'        => publicMenuUrl($t['slug']),
            'mobile'          => $t['mobile'],
            'plan_name'       => $plan['name'] ?? '-',
            'expiry_date'     => $t['expiry_date'] ? date('d-m-Y', strtotime($t['expiry_date'])) : '-',
        ];
        // Signup link carrying THIS restaurant's referral code, so a new sign-up
        // from a customer message is credited to the restaurant that sent it.
        $v['referral_link'] = referralLink($tenantId);
    } catch (Throwable $e) { /* best effort */ }
    return $v;
}

/** Templates sent to a restaurant's CUSTOMERS (get the "Powered by / make your own" footer). */
function waCustomerTriggers(): array { return ['order_ready', 'order_completed', 'reservation_customer', 'menu_link']; }
/** Templates sent to restaurant OWNERS that get the team / support footer. */
function waOwnerTriggers(): array { return ['signup_welcome', 'menu_published', 'plan_expiring', 'plan_expired', 'payment_received', 'ticket_reply']; }

/** Default footer texts (editable in Admin → WhatsApp → Settings). */
function waFooterDefaults(): array {
    return [
        'footer_customer_en' => "━━━━━━━━━━━━\n✨ Digital menu & QR ordering by *{site_name}*\nWant one for your restaurant / café? Start free 👉 {referral_link}",
        'footer_customer_gu' => "━━━━━━━━━━━━\n✨ ડિજિટલ મેનુ અને QR ઓર્ડરિંગ: *{site_name}*\nતમારી હોટલ / કાફે માટે પણ બનાવો — ફ્રી શરૂ કરો 👉 {referral_link}",
        'footer_owner_en'    => "━━━━━━━━━━━━\n🙏 Team *{site_name}*\nHelp on WhatsApp: {support_number}",
        'footer_owner_gu'    => "━━━━━━━━━━━━\n🙏 ટીમ *{site_name}*\nમદદ માટે WhatsApp: {support_number}",
    ];
}

/**
 * Footer appended to a WhatsApp message.
 * $audience: 'customer' (diners: branding + referral sign-up link) or 'owner'.
 * Customer branding is skipped for plans with the 'remove_branding' feature.
 */
function waFooter(string $audience, ?int $tenantId, string $lang = 'en'): string {
    try {
        if (getWaSetting('footer_enabled', '1') !== '1') return '';
        if ($audience === 'customer' && $tenantId && planHasFeature($tenantId, 'remove_branding')) return '';
        $key = 'footer_' . ($audience === 'customer' ? 'customer' : 'owner') . '_' . ($lang === 'gu' ? 'gu' : 'en');
        $txt = trim((string)getWaSetting($key, ''));
        if ($txt === '') $txt = waFooterDefaults()[$key];
        return $txt;
    } catch (Throwable $e) { return ''; }
}

/** Fill + clean a message body: vars, standard vars, drop unfilled {tokens}, tidy blank lines. */
function waFinalizeBody(string $body, array $vars, ?int $tenantId): string {
    $body = renderPlaceholders($body, $vars + waDefaultVars($tenantId));
    $body = preg_replace('/\{[a-z_]+\}/i', '', $body);
    $body = preg_replace('/[ \t]+\n/', "\n", $body);
    return preg_replace("/\n{3,}/", "\n\n", trim($body));
}

/** Plain (non-template) message + footer, for messages built in code. */
function waWithFooter(string $body, string $audience, ?int $tenantId): string {
    $lang = 'en';
    try { if ($tenantId) { $lang = (string)db_val('SELECT language FROM ' . tbl('tenants') . ' WHERE id = :i', [':i' => $tenantId]) ?: 'en'; } } catch (Throwable $e) {}
    $f = waFooter($audience, $tenantId, $lang);
    return waFinalizeBody($f !== '' ? rtrim($body) . "\n\n" . $f : $body, [], $tenantId);
}

/** Secret used to sign public bill links (generated once, stored in settings). */
function billLinkSecret(): string {
    $s = (string)getSetting('bill_link_secret', '');
    if ($s === '') { $s = bin2hex(random_bytes(24)); setSetting('bill_link_secret', $s); }
    return $s;
}

/** Signature for one order's public bill link. */
function orderBillToken(array $order): string {
    return substr(hash_hmac('sha256', (int)$order['id'] . '|' . (int)$order['tenant_id'] . '|' . $order['order_no'], billLinkSecret()), 0, 20);
}

/** Public, unguessable link to a diner's bill (sent on WhatsApp as {invoice_url} / {bill_url}). */
function orderBillUrl(array $order): string {
    return rtrim(BASE_URL, '/') . '/r/bill.php?o=' . (int)$order['id'] . '&k=' . orderBillToken($order);
}

// =============================================================================
// OTP
// =============================================================================

/**
 * Seconds since the most recent OTP was issued to this mobile for a purpose,
 * or null if none exists. Used to enforce a resend cooldown (cost control).
 */
function otpSecondsSinceLast(string $mobile, string $purpose = 'login'): ?int {
    $last = db_val('SELECT created_at FROM ' . tbl('otp_verifications') . '
                    WHERE mobile = :m AND purpose = :p ORDER BY id DESC LIMIT 1',
                    [':m' => $mobile, ':p' => $purpose]);
    return $last ? max(0, time() - strtotime($last)) : null;
}

/** Generate + store a 6-digit OTP and send via WhatsApp. */
function generateOtp(string $mobile, string $purpose = 'login'): string {
    $otp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    db_insert('otp_verifications', [
        'mobile' => $mobile, 'otp' => $otp, 'purpose' => $purpose,
        'expires_at' => date('Y-m-d H:i:s', time() + 300),
    ]);
    sendWaTemplate('otp', $mobile, ['otp' => $otp], null, null, true);
    return $otp;
}

/** Verify an OTP; returns true on success and marks it used. */
function verifyOtp(string $mobile, string $otp, string $purpose = 'login'): bool {
    $row = db_one('SELECT * FROM ' . tbl('otp_verifications') . '
                   WHERE mobile = :m AND purpose = :p AND is_used = 0 AND expires_at > NOW()
                   ORDER BY id DESC LIMIT 1', [':m' => $mobile, ':p' => $purpose]);
    if (!$row) return false;
    if ($row['attempts'] >= 3) return false;
    if (hash_equals($row['otp'], $otp)) {
        db_update('otp_verifications', ['is_used' => 1], ['id' => $row['id']]);
        return true;
    }
    db_query('UPDATE ' . tbl('otp_verifications') . ' SET attempts = attempts + 1 WHERE id = :id', [':id' => $row['id']]);
    return false;
}

// =============================================================================
// GEMINI AI (menu OCR extraction)
// =============================================================================

/**
 * Ordered list of Gemini models to try. The configured model is tried first,
 * then known-good fallbacks — so a deprecated/renamed model never fully breaks
 * extraction. Google retires model names over time; this keeps us resilient.
 */
function geminiModelCandidates(): array {
    $configured = trim((string)getSetting('gemini_model', ''));
    $fallbacks = [
        'gemini-2.5-flash',
        'gemini-flash-latest',
        'gemini-2.0-flash-001',
        'gemini-2.5-flash-lite',
        'gemini-1.5-flash',
    ];
    $list = array_values(array_unique(array_filter(array_merge([$configured], $fallbacks))));
    return $list ?: ['gemini-2.5-flash'];
}

/**
 * Low-level Gemini generateContent call for a single model, with 429/503
 * backoff. Returns a normalised result array.
 * @return array{ok:bool, http:int, text:string, apiMsg:string, model:string}
 */
function geminiGenerate(array $parts, string $model, array $genConfig = []): array {
    $apiKey = trim((string)getSetting('gemini_api_key', ''));
    if (!$apiKey) return ['ok' => false, 'http' => 0, 'text' => '', 'apiMsg' => 'No API key configured.', 'model' => $model];

    $body = json_encode([
        'contents' => [['parts' => $parts]],
        'generationConfig' => $genConfig ?: ['temperature' => 0.2],
    ], JSON_UNESCAPED_UNICODE);
    $url = "https://generativelanguage.googleapis.com/v1beta/models/$model:generateContent?key=$apiKey";

    $http = 0; $resp = false; $apiMsg = ''; $curlErr = '';
    $t0 = microtime(true);
    for ($attempt = 1; $attempt <= 3; $attempt++) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_TIMEOUT => 120,
        ]);
        $resp = curl_exec($ch);
        $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);
        if ($http === 200) break;

        $ej = json_decode((string)$resp, true);
        $apiMsg = $ej['error']['message'] ?? '';
        $retryDelay = 0;
        foreach ($ej['error']['details'] ?? [] as $d) {
            if (!empty($d['retryDelay']) && preg_match('/(\d+)/', $d['retryDelay'], $m)) { $retryDelay = (int)$m[1]; }
        }
        if (in_array($http, [429, 503], true) && $attempt < 3) { sleep($retryDelay > 0 ? min($retryDelay, 30) : 2 * $attempt); continue; }
        break;
    }
    $ms = (int)round((microtime(true) - $t0) * 1000);

    if ($http !== 200) {
        // Metering: log the failed call (0 tokens, status error).
        if (function_exists('aiLogUsage')) { aiLogUsage('gemini', $model, null, 'error', $ms, ($apiMsg ?: $curlErr ?: "HTTP $http")); }
        return ['ok' => false, 'http' => $http, 'text' => '', 'apiMsg' => ($apiMsg ?: $curlErr ?: "HTTP $http"), 'model' => $model, 'usage' => null];
    }
    $json  = json_decode((string)$resp, true);
    $text  = $json['candidates'][0]['content']['parts'][0]['text'] ?? '';
    $usage = function_exists('aiUsageFromGemini') ? aiUsageFromGemini($json['usageMetadata'] ?? null) : null;
    // Metering: exact token counts from the provider's usageMetadata.
    if (function_exists('aiLogUsage')) { aiLogUsage('gemini', $model, $usage, 'success', $ms); }
    return ['ok' => true, 'http' => 200, 'text' => $text, 'apiMsg' => '', 'model' => $model, 'usage' => $usage];
}

/** True when an error message/status means "this model does not exist / is retired". */
function geminiIsModelGone(int $http, string $msg): bool {
    return $http === 404 || stripos($msg, 'not found') !== false
        || stripos($msg, 'no longer available') !== false || stripos($msg, 'not supported') !== false
        || stripos($msg, 'is not available') !== false;
}

/**
 * Call Gemini Vision to extract structured menu JSON from image(s).
 * Tries each candidate model until one works; retries 429/503 with backoff.
 * @param array $imagePaths absolute file paths (jpg/png/pdf)
 * @return array{ok:bool, data:array|null, error:string}
 */
function geminiExtractMenu(array $imagePaths): array {
    if (!trim((string)getSetting('gemini_api_key', ''))) {
        return ['ok' => false, 'data' => null, 'error' => 'Gemini API key not configured. Add it in Super Admin → Settings → AI.'];
    }
    $parts = [[
        'text' => "You are a menu OCR engine. Extract ALL menu items from the image(s). "
        . "Return STRICT JSON ONLY, no markdown, matching this schema: "
        . '{"restaurant_name":"","categories":[{"name":"","name_gu":"","items":[{"name":"","name_gu":"","description":"","price":0,"is_veg":true,"variants":[{"label":"","price":0}]}]}]}. '
        . "Translate names to Gujarati in name_gu. If price has half/full, use variants. Numbers only for price.",
    ]];
    foreach ($imagePaths as $p) {
        if (!file_exists($p)) continue;
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($p);
        $parts[] = ['inline_data' => ['mime_type' => $mime, 'data' => base64_encode(file_get_contents($p))]];
    }
    if (count($parts) < 2) return ['ok' => false, 'data' => null, 'error' => 'No readable image was uploaded.'];

    // Metering context + pre-flight runaway guard (never send an unbounded prompt).
    if (function_exists('aiSetContext')) {
        aiSetContext(['source' => 'menu_extract']);
        $est = aiEstimateInputTokens((string)($parts[0]['text'] ?? ''), count($parts) - 1);
        if (aiExceedsInputCap($est)) {
            aiLogUsage('gemini', (string)getSetting('gemini_model', 'gemini-2.5-flash'), null, 'blocked', 0,
                       "Pre-flight blocked: ~$est input tokens exceed the configured cap");
            return ['ok' => false, 'data' => null,
                'error' => 'This upload is too large to process safely. Please upload fewer or smaller images.'];
        }
    }

    $genConfig = ['temperature' => 0.1, 'response_mime_type' => 'application/json'];
    $lastErr = ''; $lastHttp = 0; $usedModel = '';
    foreach (geminiModelCandidates() as $model) {
        $r = geminiGenerate($parts, $model, $genConfig);
        if ($r['ok']) { $usedModel = $model; $lastErr = ''; $rawText = $r['text']; break; }
        $lastErr = $r['apiMsg']; $lastHttp = $r['http'];
        if (geminiIsModelGone($r['http'], $r['apiMsg'])) { continue; }   // try next model
        if (in_array($r['http'], [400, 403], true)) { break; }           // key problem — stop
        // 429/other: try next candidate too (different model may have quota)
    }

    if (empty($usedModel)) {
        if ($lastHttp === 429) {
            return ['ok' => false, 'data' => null,
                'error' => 'Gemini quota reached (HTTP 429). ' . $lastErr
                . ' Wait a minute and press Retry, or use a different API key / enable billing.'];
        }
        if (in_array($lastHttp, [400, 403], true)) {
            return ['ok' => false, 'data' => null, 'error' => 'Gemini rejected the request. ' . ($lastErr ?: 'Check the API key in Settings.')];
        }
        return ['ok' => false, 'data' => null,
            'error' => 'No available Gemini model worked. ' . ($lastErr ?: '') . ' Use the "Test Gemini" tool in Settings to pick a valid model.'];
    }

    // Remember the model that actually worked so future calls use it first.
    if ($usedModel !== trim((string)getSetting('gemini_model', ''))) { setSetting('gemini_model', $usedModel); }

    $text = trim(preg_replace('/^```json|```$/m', '', $rawText));
    $data = json_decode($text, true);
    if (!$data || empty($data['categories'])) {
        return ['ok' => false, 'data' => null, 'error' => 'Could not read a menu from the image. Try a clearer photo or enter items manually.'];
    }
    return ['ok' => true, 'data' => $data, 'error' => ''];
}

/**
 * Send a plain text prompt to Gemini (used by the Settings "Test" tool).
 * @return array{ok:bool, text:string, model:string, error:string}
 */
function geminiTestPrompt(string $prompt): array {
    if (!trim((string)getSetting('gemini_api_key', ''))) {
        return ['ok' => false, 'text' => '', 'model' => '', 'error' => 'No API key configured.'];
    }
    if (function_exists('aiSetContext')) { aiSetContext(['source' => 'ai_test']); }
    $parts = [['text' => $prompt !== '' ? $prompt : 'Reply with a short friendly hello in English and Gujarati.']];
    $lastErr = '';
    foreach (geminiModelCandidates() as $model) {
        $r = geminiGenerate($parts, $model);
        if ($r['ok']) { return ['ok' => true, 'text' => $r['text'], 'model' => $model, 'error' => '']; }
        $lastErr = $r['apiMsg'];
        if (geminiIsModelGone($r['http'], $r['apiMsg'])) continue;
        if (in_array($r['http'], [400, 403], true)) break;
    }
    return ['ok' => false, 'text' => '', 'model' => '', 'error' => $lastErr ?: 'All models failed.'];
}

/**
 * List models the current API key can use for generateContent.
 * @return array{ok:bool, models:array<string>, error:string}
 */
function geminiListModels(): array {
    $apiKey = trim((string)getSetting('gemini_api_key', ''));
    if (!$apiKey) return ['ok' => false, 'models' => [], 'error' => 'No API key configured.'];
    $ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models?key=$apiKey&pageSize=100");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30]);
    $resp = curl_exec($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($http !== 200) {
        $ej = json_decode((string)$resp, true);
        return ['ok' => false, 'models' => [], 'error' => $ej['error']['message'] ?? "HTTP $http"];
    }
    $json = json_decode((string)$resp, true);
    $models = [];
    foreach ($json['models'] ?? [] as $m) {
        if (in_array('generateContent', $m['supportedGenerationMethods'] ?? [], true)) {
            $models[] = str_replace('models/', '', $m['name']);
        }
    }
    return ['ok' => true, 'models' => $models, 'error' => ''];
}

// =============================================================================
// QR CODE + public URLs
// =============================================================================

/**
 * Resolve an image/media path for display.
 * Absolute URLs (http/https, e.g. demo photos) are returned unchanged;
 * local upload paths get BASE_URL prefixed. Empty -> ''.
 */
function mediaUrl(?string $path): string {
    $path = trim((string)$path);
    if ($path === '') return '';
    if (preg_match('#^https?://#i', $path)) return $path;
    return BASE_URL . '/' . ltrim($path, '/');
}

/**
 * URL for a local static asset (CSS/JS/img) with a cache-busting ?v= based on
 * the file's modification time — so browsers always pick up the newest version
 * after an update, despite the long cache headers on static files.
 */
function assetUrl(string $rel): string {
    $rel  = ltrim($rel, '/');
    $full = ROOT_PATH . '/' . $rel;
    $v    = @filemtime($full) ?: (defined('APP_VERSION') ? APP_VERSION : '1');
    return BASE_URL . '/' . $rel . '?v=' . $v;
}

/**
 * Record a public menu open/scan for analytics (aggregated per tenant per day).
 *
 * Counted ONCE PER DEVICE PER DAY per restaurant using a long-lived cookie, so
 * the same phone reopening/refreshing (or fake repeat views) does not inflate
 * the number — 100 opens from 100 different devices = 100. Works even when the
 * QR points straight at the /r/{slug} link. The menu_views table is created
 * on demand, so counting works even before the DB migration has run.
 * Never throws — analytics must not break the menu page.
 */
function recordMenuView(int $tenantId): void {
    if ($tenantId <= 0) return;
    // Don't count the owner previewing their own menu or a super admin.
    if (currentTenantId() === $tenantId || isSuperAdmin()) return;

    // Per-device, per-day dedup via a cookie that resets the next morning.
    $cookie = 'akv' . $tenantId;
    $today  = date('Y-m-d');
    if (($_COOKIE[$cookie] ?? '') === $today) return;
    if (!headers_sent()) {
        @setcookie($cookie, $today, [
            'expires'  => strtotime('tomorrow 04:00'),
            'path'     => '/',
            'samesite' => 'Lax',
        ]);
    }
    $_COOKIE[$cookie] = $today; // guard against a double count in this request

    $sql = 'INSERT INTO ' . tbl('menu_views') . ' (tenant_id, view_date, views) VALUES (:t, CURDATE(), 1)
            ON DUPLICATE KEY UPDATE views = views + 1';
    try {
        db_query($sql, [':t' => $tenantId]);
    } catch (Throwable $e) {
        // Table probably missing on an un-migrated install — create it and retry once.
        try {
            db_query('CREATE TABLE IF NOT EXISTS ' . tbl('menu_views') . ' (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `tenant_id` INT UNSIGNED NOT NULL,
                `view_date` DATE NOT NULL,
                `views` INT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_tenant_date` (`tenant_id`,`view_date`),
                KEY `idx_view_date` (`view_date`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            db_query($sql, [':t' => $tenantId]);
        } catch (Throwable $e2) { /* give up silently */ }
    }
}

/** Total menu views for a tenant between two dates (inclusive). */
function menuViewsTotal(int $tenantId, string $from, string $to): int {
    return (int)db_val('SELECT COALESCE(SUM(views),0) FROM ' . tbl('menu_views') . '
                        WHERE tenant_id = :t AND view_date BETWEEN :a AND :b',
                        [':t' => $tenantId, ':a' => $from, ':b' => $to]);
}

/** Public menu URL for a tenant slug. */
function publicMenuUrl(string $slug): string {
    return BASE_URL . '/r/' . $slug;
}

// =============================================================================
// SITE-WIDE ANALYTICS  (whole platform traffic, deduped per device/day)
// =============================================================================

/**
 * Record one public page view for site analytics.
 * Dedup: a single cookie 'aksv' stores today's date + the set of page hashes the
 * device has already opened today, so the same visitor/refresh is not counted as
 * a new unique. Row path='*' is the site-wide daily aggregate. Never throws; the
 * site_visits table is auto-created so counting works even before the migration.
 */
function recordSiteVisit(string $path): void {
    if ($path === '') return;
    $today   = date('Y-m-d');
    $raw     = (string)($_COOKIE['aksv'] ?? '');
    $sep     = strpos($raw, '|');
    $cDate   = $sep === false ? '' : substr($raw, 0, $sep);
    $seenCsv = $sep === false ? '' : substr($raw, $sep + 1);
    $newDay  = ($cDate !== $today);
    $seen    = ($newDay || $seenCsv === '') ? [] : explode(',', $seenCsv);

    $hash      = substr(hash('crc32b', $path), 0, 6);
    $isNewPath = !in_array($hash, $seen, true);

    $sql = 'INSERT INTO ' . tbl('site_visits') . ' (visit_date, path, views, visitors)
            VALUES (CURDATE(), :p, 1, :u)
            ON DUPLICATE KEY UPDATE views = views + 1, visitors = visitors + :u2';
    $rec = function (string $p, int $u) use ($sql) {
        try {
            db_query($sql, [':p' => $p, ':u' => $u, ':u2' => $u]);
        } catch (Throwable $e) {
            try {
                db_query('CREATE TABLE IF NOT EXISTS ' . tbl('site_visits') . ' (
                    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                    `visit_date` DATE NOT NULL,
                    `path` VARCHAR(190) NOT NULL,
                    `views` INT UNSIGNED NOT NULL DEFAULT 0,
                    `visitors` INT UNSIGNED NOT NULL DEFAULT 0,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `uq_date_path` (`visit_date`,`path`),
                    KEY `idx_sv_date` (`visit_date`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
                db_query($sql, [':p' => $p, ':u' => $u, ':u2' => $u]);
            } catch (Throwable $e2) { /* give up silently */ }
        }
    };
    $rec($path, $isNewPath ? 1 : 0);   // per-page row
    $rec('*',   $newDay ? 1 : 0);      // site-wide daily aggregate

    if ($isNewPath) { $seen[] = $hash; }
    $seen = array_slice($seen, -40);   // keep the cookie small
    $val  = $today . '|' . implode(',', $seen);
    if (!headers_sent()) {
        @setcookie('aksv', $val, ['expires' => strtotime('tomorrow 04:00'), 'path' => '/', 'samesite' => 'Lax']);
    }
    $_COOKIE['aksv'] = $val;
}

/**
 * Called from the bootstrap on every request. Decides whether the current
 * request is a real public page view worth tracking, then records it. Skips
 * internal panels, APIs, assets, bots, XHR and super-admin previews. Public
 * restaurant menus are grouped under '/r/*'. Never throws.
 */
function maybeTrackSiteVisit(): void {
    try {
        if (PHP_SAPI === 'cli') return;
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') return;
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) return;         // AJAX
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
        if ($ua === '' || preg_match('~bot|crawl|spider|slurp|bing|preview|monitor|curl|wget|httrack|python-requests|facebookexternalhit|whatsapp~i', $ua)) return;
        if (isSuperAdmin()) return;                                    // don't count ourselves

        $uri = strtok((string)($_SERVER['REQUEST_URI'] ?? '/'), '?');
        $basePath = parse_url(BASE_URL, PHP_URL_PATH) ?: '';
        if ($basePath && strpos($uri, $basePath) === 0) { $uri = substr($uri, strlen($basePath)); }
        $uri = '/' . ltrim($uri, '/');
        if (strlen($uri) > 1) { $uri = rtrim($uri, '/'); }

        // Skip asset files.
        if (preg_match('~\.(png|jpe?g|gif|webp|svg|ico|css|js|map|woff2?|ttf|xml|txt|json|pdf|zip)$~i', $uri)) return;
        // Skip internal / non-content areas.
        $lower = strtolower($uri);
        foreach (['/admin','/client','/waiter','/kitchen','/api','/cron','/config','/install','/standee','/assets','/uploads','/libs','/vendor'] as $ex) {
            if ($lower === $ex || strncmp($lower, $ex . '/', strlen($ex) + 1) === 0) return;
        }
        foreach (['/invoice.php','/captcha.php','/sitemap','/robots','/favicon'] as $ex) {
            if (strncmp($lower, $ex, strlen($ex)) === 0) return;
        }
        // Group all public restaurant menus together.
        if (strncmp($uri, '/r/', 3) === 0 || strncmp($uri, '/t/', 3) === 0 || $uri === '/r' || $uri === '/t') { $uri = '/r/*'; }
        if (strlen($uri) > 180) { $uri = substr($uri, 0, 180); }

        recordSiteVisit($uri);
        // v1.23: detailed row (source, device, campaign) for marketing pages; menus are recorded in r/index.php.
        if ($uri !== '/r/*' && function_exists('trafficRecord')) { trafficRecord('site', 0, 0, $uri); }
    } catch (Throwable $e) { /* analytics must never break a page */ }
}

/** Friendly label for a tracked path (for the analytics dashboard). */
function siteVisitLabel(string $path): string {
    $map = [
        '/'            => 'Home (landing)',
        '/signup.php'  => 'Sign-up page',
        '/r/*'         => 'Restaurant menus',
        '*'            => 'Whole site',
    ];
    return $map[$path] ?? $path;
}

/**
 * Generate a QR PNG for a URL into /uploads/qr, return relative path.
 * Uses bundled phpqrcode if present; otherwise a Google Chart fallback URL image.
 */
function generateQr(string $data, string $filename): ?string {
    $dir = UPLOAD_PATH . '/qr';
    if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
    $path = $dir . '/' . $filename . '.png';

    $lib = LIB_PATH . '/phpqrcode/qrlib.php';
    if (file_exists($lib)) {
        require_once $lib;
        QRcode::png($data, $path, QR_ECLEVEL_H, 8, 2);
        return file_exists($path) ? 'uploads/qr/' . $filename . '.png' : null;
    }
    // Fallback: fetch from a public QR service (works when allow_url_fopen/cURL available).
    $api = 'https://api.qrserver.com/v1/create-qr-code/?size=400x400&data=' . urlencode($data);
    $img = @file_get_contents($api);
    if ($img) { file_put_contents($path, $img); return 'uploads/qr/' . $filename . '.png'; }
    return null;
}

// =============================================================================
// MAINTENANCE MODE
// =============================================================================

// =============================================================================
// MENU DATA LOADER  (shared by public page, templates, waiter, KOT)
// =============================================================================

/**
 * Item ids a tenant's CURRENT plan lets it show, or null when everything is
 * allowed. When a restaurant has more active items than its plan permits
 * (e.g. it downgraded), only the first N items in menu order (category order,
 * then item order) are shown and orderable. Nothing is deleted: upgrading the
 * plan brings the rest back instantly.
 *
 * @return int[]|null
 */
function planAllowedItemIds(int $tenantId): ?array {
    static $cache = [];
    if (array_key_exists($tenantId, $cache)) return $cache[$tenantId];
    $plan = tenantPlan($tenantId);
    $max  = $plan ? (int)$plan['max_items'] : 0;
    if (!$plan || $max <= 0 || $max >= 100000) { return $cache[$tenantId] = null; }
    $total = (int)db_val('SELECT COUNT(*) FROM ' . tbl('items') . ' WHERE tenant_id = :t AND status = 1', [':t' => $tenantId]);
    if ($total <= $max) { return $cache[$tenantId] = null; }
    $rows = db_all('SELECT i.id FROM ' . tbl('items') . ' i
                    LEFT JOIN ' . tbl('categories') . ' c ON c.id = i.category_id
                    WHERE i.tenant_id = :t AND i.status = 1
                    ORDER BY COALESCE(c.sort_order, 999999), COALESCE(c.id, 999999), i.sort_order, i.id
                    LIMIT ' . $max, [':t' => $tenantId]);
    return $cache[$tenantId] = array_map('intval', array_column($rows, 'id'));
}

/**
 * Build the canonical $menu array for a tenant. This is the SHAPE all menu
 * design templates receive. Templates must only read from this structure.
 *
 * @param bool $timeAware  when true, hide categories outside their time window.
 * @return array{
 *   tenant: array, categories: array<int,array{
 *     id:int,name:string,name_gu:string,image:?string,
 *     items: array<int,array>
 *   }>
 * }
 */
function getTenantMenu(int $tenantId, bool $timeAware = true): array {
    $tenant = db_one('SELECT * FROM ' . tbl('tenants') . ' WHERE id = :id', [':id' => $tenantId]);
    if (!$tenant) return ['tenant' => [], 'categories' => []];

    $now = date('H:i:s');
    $cats = db_all('SELECT * FROM ' . tbl('categories') . '
                    WHERE tenant_id = :t AND status = 1 ORDER BY sort_order, id', [':t' => $tenantId]);

    $items = db_all('SELECT * FROM ' . tbl('items') . '
                     WHERE tenant_id = :t AND status = 1 ORDER BY sort_order, id', [':t' => $tenantId]);
    // Respect the plan's item limit (extra items are hidden, not deleted).
    $allowed = planAllowedItemIds($tenantId);
    if ($allowed !== null) {
        $keep  = array_flip($allowed);
        $items = array_values(array_filter($items, fn($it) => isset($keep[(int)$it['id']])));
    }
    // Attach variants + addons per item.
    $byCat = [];
    foreach ($items as $it) {
        $it['variants'] = db_all('SELECT label, price FROM ' . tbl('item_variants') . ' WHERE item_id = :i', [':i' => $it['id']]);
        $it['addons']   = db_all('SELECT id, name, price FROM ' . tbl('item_addons') . ' WHERE item_id = :i', [':i' => $it['id']]);
        $byCat[$it['category_id']][] = $it;
    }

    $out = [];
    foreach ($cats as $c) {
        if ($timeAware && $c['available_from'] && $c['available_to']) {
            $from = $c['available_from']; $to = $c['available_to'];
            $inWindow = ($to > $from) ? ($now >= $from && $now <= $to) : ($now >= $from || $now <= $to);
            if (!$inWindow) continue;
        }
        $c['items'] = $byCat[$c['id']] ?? [];
        if (!empty($c['items'])) { $out[] = $c; }
    }
    return ['tenant' => $tenant, 'categories' => $out];
}

/** Resolve the template folder for a tenant (falls back to default). */
function tenantTemplateFolder(array $tenant): string {
    if (!empty($tenant['template_id'])) {
        $f = db_val('SELECT folder FROM ' . tbl('templates') . ' WHERE id = :i AND status = 1', [':i' => $tenant['template_id']]);
        if ($f) return $f;
    }
    $def = db_val('SELECT folder FROM ' . tbl('templates') . ' WHERE is_default = 1 AND status = 1 LIMIT 1');
    return $def ?: 'modern';
}

/** Show the maintenance page for public/client during updates. */
function checkMaintenance(): void {
    if (getSetting('maintenance_mode', '0') === '1' && !isSuperAdmin()) {
        http_response_code(503);
        $msg = 'The system is under maintenance. Please check back shortly.';
        if (file_exists(ROOT_PATH . '/maintenance.html')) { readfile(ROOT_PATH . '/maintenance.html'); }
        else { echo "<h1>Under Maintenance</h1><p>$msg</p>"; }
        exit;
    }
}
