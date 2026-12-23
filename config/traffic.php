<?php
/**
 * v1.23 Full traffic report.
 *
 * - trafficRecord(): one row per visitor + day + page in `traffic` (views counted on the
 *   row), with the source (Google, WhatsApp, QR …), campaign, device and table QR.
 *   Visitors are a daily-salted hash of IP + browser: no cookie, nothing personal stored,
 *   and the same person is a new visitor the next day.
 * - Menu search terms (`menu_searches`) — what guests look for inside a menu.
 * - Google Search Console (service-account key, server only) for the real Google queries.
 * - Period presets / filters and the "where to focus" insights used by
 *   admin/report.php and client/analytics.php.
 *
 * Everything here is defensive: before the 1.23.0 migration it records nothing and the
 * reports show empty tables. Nothing here may ever break a page.
 */

if (!defined('AK_GSC_TOKEN_URL')) { define('AK_GSC_TOKEN_URL', 'https://oauth2.googleapis.com/token'); }
if (!defined('AK_GSC_API_URL'))   { define('AK_GSC_API_URL', 'https://www.googleapis.com/webmasters/v3'); }

// =============================================================================
// Recording
// =============================================================================

function trafficIsBot(string $ua): bool {
    return $ua === '' || (bool)preg_match('~bot|crawl|spider|slurp|bingpreview|preview|monitor|curl|wget|httrack|python|java/|go-http|okhttp|headless|lighthouse|pagespeed|gtmetrix|pingdom|uptime|facebookexternalhit|whatsapp/|telegrambot|googleother|apis-google|mediapartners~i', $ua);
}

function trafficDevice(string $ua): string {
    if (preg_match('~ipad|tablet|kindle|silk|(android(?!.*mobile))~i', $ua)) return 'tablet';
    if (preg_match('~mobi|iphone|ipod|android|blackberry|opera mini|iemobile~i', $ua)) return 'mobile';
    return 'desktop';
}

/** Same visitor within one day → same 16-char id. Not reversible, changes every day. */
function trafficVisitor(): string {
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    $salt = (defined('DB_PASS') ? DB_PASS : '') . '|' . (defined('DB_NAME') ? DB_NAME : '') . '|ak-traffic';
    return substr(hash('sha256', date('Y-m-d') . '|' . $ip . '|' . $ua . '|' . $salt), 0, 16);
}

/** Labels for every source key (used by both reports). */
function trafficSourceLabels(): array {
    return [
        'google' => 'Google Search', 'google_ads' => 'Google Ads', 'bing' => 'Bing / other search', 'facebook' => 'Facebook',
        'facebook_ads' => 'Facebook / Instagram Ads', 'instagram' => 'Instagram', 'whatsapp' => 'WhatsApp', 'youtube' => 'YouTube',
        'x' => 'X (Twitter)', 'email' => 'E-mail', 'qr_table' => 'Table QR scan', 'qr' => 'Menu QR scan', 'internal' => 'From our own pages',
        'campaign' => 'Other campaign (utm)', 'other_site' => 'Other websites', 'direct' => 'Direct / typed / old QR',
    ];
}

/**
 * Where this visit came from. Campaign tags win, then the ad click IDs, then the referrer.
 * Returns [source, referrer host or null].
 */
function trafficSource(bool $tableQr = false): array {
    $g = fn($k) => strtolower(trim((string)($_GET[$k] ?? '')));
    $us = $g('utm_source'); $um = $g('utm_medium');
    $ref = (string)($_SERVER['HTTP_REFERER'] ?? '');
    $host = strtolower((string)parse_url($ref, PHP_URL_HOST));
    $host = preg_replace('/^(www|m|l|lm|mobile)\./', '', $host);
    $own = strtolower((string)parse_url(defined('BASE_URL') ? BASE_URL : '', PHP_URL_HOST));
    $own = preg_replace('/^www\./', '', $own);
    $refHost = $host !== '' ? mb_substr($host, 0, 100) : null;

    if ($tableQr) return ['qr_table', $refHost];
    if ($g('src') === 'qr') return ['qr', $refHost];
    if ($us !== '') {
        $paid = (bool)preg_match('/cpc|ppc|paid|ads?$|display|cpm/', $um);
        if (strpos($us, 'google') !== false) return [$paid ? 'google_ads' : 'google', $refHost];
        if (preg_match('/facebook|fb|instagram|ig|meta/', $us)) return [$paid ? 'facebook_ads' : (strpos($us, 'insta') !== false || $us === 'ig' ? 'instagram' : 'facebook'), $refHost];
        if (strpos($us, 'whatsapp') !== false || $us === 'wa') return ['whatsapp', $refHost];
        if (strpos($us, 'mail') !== false || $um === 'email') return ['email', $refHost];
        if (strpos($us, 'youtube') !== false) return ['youtube', $refHost];
        return ['campaign', $refHost];
    }
    if (!empty($_GET['gclid']) || !empty($_GET['gbraid']) || !empty($_GET['wbraid'])) return ['google_ads', $refHost];
    if (!empty($_GET['fbclid']) && $host === '') return ['facebook', $refHost];
    if ($host === '') return ['direct', null];
    if ($own !== '' && ($host === $own || substr($host, -strlen('.' . $own)) === '.' . $own)) return ['internal', $refHost];
    if (preg_match('/(^|\.)google\.[a-z.]+$/', $host)) return ['google', $refHost];
    if (preg_match('/(^|\.)(bing\.com|yahoo\.com|duckduckgo\.com|yandex\.[a-z]+|ecosia\.org|search\.brave\.com)$/', $host)) return ['bing', $refHost];
    if (preg_match('/(^|\.)(facebook\.com|fb\.com|fb\.me|messenger\.com)$/', $host)) return ['facebook', $refHost];
    if (preg_match('/(^|\.)instagram\.com$/', $host)) return ['instagram', $refHost];
    if (preg_match('/(^|\.)(whatsapp\.com|wa\.me)$/', $host)) return ['whatsapp', $refHost];
    if (preg_match('/(^|\.)(youtube\.com|youtu\.be)$/', $host)) return ['youtube', $refHost];
    if (preg_match('/(^|\.)(t\.co|twitter\.com|x\.com)$/', $host)) return ['x', $refHost];
    if (preg_match('/mail\./', $host)) return ['email', $refHost];
    return ['other_site', $refHost];
}

/**
 * Record one page view. $kind 'site' = our marketing pages, 'menu' = a restaurant menu.
 * Same visitor + day + page = one row (views counted). Never throws.
 */
function trafficRecord(string $kind, int $tenantId = 0, int $tableId = 0, string $path = ''): void {
    try {
        if (PHP_SAPI === 'cli') return;
        $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
        if (trafficIsBot($ua)) return;
        if (function_exists('isSuperAdmin') && isSuperAdmin()) return;
        if ($kind === 'menu' && function_exists('currentTenantId') && currentTenantId() === $tenantId) return;  // owner previewing
        [$src, $refHost] = trafficSource($tableId > 0);
        $c = fn($k, $n) => ($v = trim((string)($_GET[$k] ?? ''))) !== '' ? mb_substr(strip_tags($v), 0, $n) : null;
        db_query('INSERT INTO ' . tbl('traffic') . ' (hit_date, hit_hour, kind, tenant_id, table_id, path, visitor, source, ref_host, utm_source, utm_medium, utm_campaign, device, views)
                  VALUES (:dt, :h, :k, :t, :tb, :p, :v, :s, :r, :us, :um, :uc, :d, 1)
                  ON DUPLICATE KEY UPDATE views = views + 1', [
            ':dt' => date('Y-m-d'), ':h' => (int)date('G'), ':k' => $kind === 'menu' ? 'menu' : 'site', ':t' => $tenantId, ':tb' => $tableId,
            ':p' => mb_substr($path, 0, 190), ':v' => trafficVisitor(), ':s' => $src, ':r' => $refHost,
            ':us' => $c('utm_source', 100), ':um' => $c('utm_medium', 100), ':uc' => $c('utm_campaign', 150), ':d' => trafficDevice($ua),
        ]);
    } catch (Throwable $e) { /* not migrated yet / analytics must never break a page */ }
}

/** One menu search term (from the guest's menu). $noResult = nothing matched. */
function trafficSearchRecord(int $tenantId, string $term, bool $noResult): void {
    $term = mb_strtolower(trim(preg_replace('/\s+/u', ' ', strip_tags($term))));
    if ($tenantId <= 0 || mb_strlen($term) < 2) return;
    $term = mb_substr($term, 0, 60);
    try {
        db_query('INSERT INTO ' . tbl('menu_searches') . ' (tenant_id, search_date, term, hits, no_result) VALUES (:t, :dt, :q, 1, :n)
                  ON DUPLICATE KEY UPDATE hits = hits + 1, no_result = no_result + :n2', [':t' => $tenantId, ':dt' => date('Y-m-d'), ':q' => $term, ':n' => $noResult ? 1 : 0, ':n2' => $noResult ? 1 : 0]);
    } catch (Throwable $e) { /* not migrated yet */ }
}

/** Script added to every guest menu: sends what the guest typed in the search box (debounced). */
function trafficSearchScript(int $tenantId): string {
    $url = json_encode(BASE_URL . '/api/menu_search.php');
    return '<script>(function(){var s=document.getElementById("search");if(!s||!navigator.sendBeacon)return;var t,last="",n=0;'
        . 's.addEventListener("input",function(){clearTimeout(t);t=setTimeout(function(){var q=(s.value||"").trim().toLowerCase();'
        . 'if(q.length<2||q===last||n>=15||last.indexOf(q)===0)return;last=q;n++;'
        . 'var vis=0,all=document.querySelectorAll(".item");for(var i=0;i<all.length;i++){if(all[i].offsetParent!==null)vis++;}'
        . 'var f=new FormData();f.append("t",' . (int)$tenantId . ');f.append("q",q);f.append("none",all.length&&!vis?"1":"0");navigator.sendBeacon(' . $url . ',f);},1800);});})();</script>';
}

// =============================================================================
// Periods & filters
// =============================================================================

/** Preset periods: key => [label, from, to]. Week starts on Monday. */
function reportPresets(): array {
    $d = fn($s) => date('Y-m-d', strtotime($s));
    $today = date('Y-m-d');
    return [
        'today'      => ['Today', $today, $today],
        'yesterday'  => ['Yesterday', $d('-1 day'), $d('-1 day')],
        'this_week'  => ['This week', $d('monday this week'), $today],
        'last_7'     => ['Last 7 days', $d('-6 days'), $today],
        'last_30'    => ['Last 30 days', $d('-29 days'), $today],
        'this_month' => ['This month', date('Y-m-01'), $today],
        'last_month' => ['Last month', $d('first day of last month'), $d('last day of last month')],
        'this_year'  => ['This year', date('Y-01-01'), $today],
        'all'        => ['All time', '2020-01-01', $today],
    ];
}

/** The period chosen in the URL (?period=… or ?from=…&to=…) plus the one just before it. */
function reportPeriod(string $default = 'last_30'): array {
    $p = reportPresets();
    $key = (string)($_GET['period'] ?? $default);
    $from = (string)($_GET['from'] ?? ''); $to = (string)($_GET['to'] ?? '');
    $ok = fn($s) => (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) && strtotime($s);
    if ($key === 'custom' && $ok($from) && $ok($to)) {
        if ($from > $to) { [$from, $to] = [$to, $from]; }
        if ($to > date('Y-m-d')) { $to = date('Y-m-d'); }
        $label = date('d M Y', strtotime($from)) . ' – ' . date('d M Y', strtotime($to));
    } else {
        if (!isset($p[$key])) { $key = $default; }
        [$label, $from, $to] = $p[$key];
    }
    $days = (int)round((strtotime($to) - strtotime($from)) / 86400) + 1;
    $prevTo = date('Y-m-d', strtotime($from . ' -1 day'));
    $prevFrom = date('Y-m-d', strtotime($prevTo . ' -' . ($days - 1) . ' days'));
    return ['key' => $key, 'label' => $label, 'from' => $from, 'to' => $to, 'days' => $days, 'prev_from' => $prevFrom, 'prev_to' => $prevTo];
}

/** "+12%" / "−5%" badge comparing with the previous period ('' when not comparable). */
function reportDelta($now, $prev, bool $all = false): string {
    if ($all) return '';
    $now = (float)$now; $prev = (float)$prev;
    if ($prev <= 0) return $now > 0 ? '<span class="badge bg-success-subtle text-success">new</span>' : '';
    $pc = round(($now - $prev) / $prev * 100);
    if ($pc == 0) return '<span class="badge bg-light text-muted border">0%</span>';
    return $pc > 0 ? '<span class="badge bg-success-subtle text-success">▲ ' . $pc . '%</span>' : '<span class="badge bg-danger-subtle text-danger">▼ ' . abs($pc) . '%</span>';
}

/** Safe single number. */
function reportVal(string $sql, array $p = []): float {
    try { return (float)db_val($sql, $p); } catch (Throwable $e) { return 0.0; }
}
/** Safe rows. */
function reportRows(string $sql, array $p = []): array {
    try { return db_all($sql, $p); } catch (Throwable $e) { return []; }
}

/** First day with detailed (source / device / QR) data, or null. */
function trafficSince(int $tenantId = 0): ?string {
    try {
        $v = $tenantId ? db_val('SELECT MIN(hit_date) FROM ' . tbl('traffic') . ' WHERE tenant_id = :t', [':t' => $tenantId])
                       : db_val('SELECT MIN(hit_date) FROM ' . tbl('traffic'));
        return $v ?: null;
    } catch (Throwable $e) { return null; }
}

/** Friendly name for a marketing page path. */
function trafficPageLabel(string $path): string {
    if (function_exists('siteVisitLabel')) {
        $l = siteVisitLabel($path);
        if ($l !== '' && $l !== $path) return $l;
    }
    if (preg_match('~^/qr-menu-for-restaurants-in-([a-z0-9-]+)~', $path, $m)) return 'Town page: ' . ucwords(str_replace('-', ' ', $m[1]));
    if (preg_match('~^/digital-menu-([a-z0-9-]+)~', $path, $m)) return 'City page: ' . ucwords(str_replace('-', ' ', $m[1]));
    if (preg_match('~^/qr-menu-for-([a-z0-9-]+)~', $path, $m)) return 'Business type: ' . ucwords(str_replace('-', ' ', $m[1]));
    return $path;
}

/** CSV download (rows of arrays; first row = header). Ends the request. */
function reportCsv(string $name, array $rows): void {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^a-z0-9_.-]/i', '-', $name) . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");   // Excel: UTF-8 (Gujarati) opens correctly
    foreach ($rows as $r) { fputcsv($out, $r); }
    fclose($out);
    exit;
}

// =============================================================================
// Google Search Console (what people search on Google before clicking our pages)
// =============================================================================

function gscConfigured(): bool {
    return trim((string)getSetting('gsc_property', '')) !== '' && trim((string)getSetting('gsc_sa_json', '')) !== '';
}

/** Service-account key (decoded) or null. Never leaves the server. */
function gscKey(): ?array {
    $j = json_decode((string)getSetting('gsc_sa_json', ''), true);
    return (is_array($j) && !empty($j['client_email']) && !empty($j['private_key'])) ? $j : null;
}

function gscHttp(string $url, string $body, array $headers): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 15]);
    $res = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    return [$code, $res, $err];
}

function gscCacheGet(string $key, int $maxAge) {
    try {
        $r = db_one('SELECT payload, fetched_at FROM ' . tbl('gsc_cache') . ' WHERE cache_key = :k', [':k' => $key]);
        if ($r && strtotime($r['fetched_at']) > time() - $maxAge) return json_decode((string)$r['payload'], true);
    } catch (Throwable $e) { }
    return null;
}
function gscCacheSet(string $key, $val): void {
    try {
        db_query('INSERT INTO ' . tbl('gsc_cache') . ' (cache_key, payload, fetched_at) VALUES (:k, :p, NOW())
                  ON DUPLICATE KEY UPDATE payload = VALUES(payload), fetched_at = VALUES(fetched_at)', [':k' => $key, ':p' => json_encode($val, JSON_UNESCAPED_UNICODE)]);
    } catch (Throwable $e) { }
}

/** OAuth access token from the service-account key (signed JWT, RS256). Throws on failure. */
function gscToken(): string {
    $key = gscKey();
    if (!$key) throw new RuntimeException('The service-account key is not valid JSON.');
    $ck = 'token_' . substr(hash('sha256', $key['client_email']), 0, 16);
    $cached = gscCacheGet($ck, 3000);
    if (is_string($cached) && $cached !== '') return $cached;
    $b64 = fn($s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    $now = time();
    $jwt = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])) . '.' . $b64(json_encode([
        'iss' => $key['client_email'], 'scope' => 'https://www.googleapis.com/auth/webmasters.readonly',
        'aud' => AK_GSC_TOKEN_URL, 'iat' => $now, 'exp' => $now + 3600]));
    $pk = openssl_pkey_get_private((string)$key['private_key']);
    if (!$pk || !openssl_sign($jwt, $sig, $pk, OPENSSL_ALGO_SHA256)) throw new RuntimeException('Could not sign with the private key in the JSON file.');
    $jwt .= '.' . $b64($sig);
    [$code, $res, $err] = gscHttp(AK_GSC_TOKEN_URL, http_build_query(['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $jwt]),
        ['Content-Type: application/x-www-form-urlencoded']);
    $j = json_decode($res, true) ?: [];
    if ($code !== 200 || empty($j['access_token'])) throw new RuntimeException('Google sign-in failed (HTTP ' . $code . ')' . (!empty($j['error_description']) ? ': ' . $j['error_description'] : ($err ? ': ' . $err : '')));
    gscCacheSet($ck, $j['access_token']);
    return $j['access_token'];
}

/**
 * Search Console rows for a date range, by 'query' or 'page' (cached 6 hours).
 * Returns ['rows' => [[key, clicks, impressions, ctr, position]], 'error' => string|null].
 */
function gscQuery(string $from, string $to, string $dim = 'query', int $limit = 50): array {
    if (!gscConfigured()) return ['rows' => [], 'error' => null];
    $prop = trim((string)getSetting('gsc_property', ''));
    $ck = 'q_' . substr(hash('sha256', $prop . "|$from|$to|$dim|$limit"), 0, 40);
    $c = gscCacheGet($ck, 6 * 3600);
    if (is_array($c)) return ['rows' => $c, 'error' => null];
    try {
        $tok = gscToken();
        [$code, $res, $err] = gscHttp(AK_GSC_API_URL . '/sites/' . rawurlencode($prop) . '/searchAnalytics/query',
            json_encode(['startDate' => $from, 'endDate' => $to, 'dimensions' => [$dim], 'rowLimit' => $limit, 'dataState' => 'all']),
            ['Content-Type: application/json', 'Authorization: Bearer ' . $tok]);
        $j = json_decode($res, true) ?: [];
        if ($code !== 200) {
            $msg = $j['error']['message'] ?? ($err ?: 'HTTP ' . $code);
            if ($code === 403) $msg .= ' — add the service-account e-mail as a user of this property in Search Console.';
            return ['rows' => [], 'error' => 'Search Console: ' . $msg];
        }
        $rows = [];
        foreach ($j['rows'] ?? [] as $r) {
            $rows[] = [(string)($r['keys'][0] ?? ''), (int)($r['clicks'] ?? 0), (int)($r['impressions'] ?? 0), (float)($r['ctr'] ?? 0), (float)($r['position'] ?? 0)];
        }
        gscCacheSet($ck, $rows);
        return ['rows' => $rows, 'error' => null];
    } catch (Throwable $e) {
        return ['rows' => [], 'error' => 'Search Console: ' . $e->getMessage()];
    }
}

// =============================================================================
// Shared report UI pieces
// =============================================================================

/** Filter bar: period pills, custom dates, optional extra controls (e.g. restaurant select). */
function reportFilterBar(array $per, string $extraHtml = '', array $keep = []): string {
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $qs = function (array $set) use ($keep) { return '?' . http_build_query(array_filter(array_merge($keep, $set), fn($v) => $v !== '' && $v !== null)); };
    $h = '<div class="card mb-3"><div class="card-body py-2"><div class="d-flex flex-wrap gap-1 mb-2">';
    foreach (reportPresets() as $k => $p) {
        $h .= '<a class="btn btn-sm ' . ($per['key'] === $k ? 'btn-primary' : 'btn-outline-secondary') . '" href="' . $e($qs(['period' => $k])) . '">' . $e($p[0]) . '</a>';
    }
    $h .= '</div><form method="get" class="row g-2 align-items-end"><input type="hidden" name="period" value="custom">';
    foreach ($keep as $k => $v) { if ($v !== '' && $v !== null) $h .= '<input type="hidden" name="' . $e($k) . '" value="' . $e($v) . '">'; }
    $h .= '<div class="col-auto"><label class="form-label small mb-0">From</label><input type="date" name="from" class="form-control form-control-sm" value="' . $e($per['from']) . '" max="' . date('Y-m-d') . '"></div>'
        . '<div class="col-auto"><label class="form-label small mb-0">To</label><input type="date" name="to" class="form-control form-control-sm" value="' . $e($per['to']) . '" max="' . date('Y-m-d') . '"></div>'
        . $extraHtml
        . '<div class="col-auto"><button class="btn btn-sm btn-dark"><i class="bi bi-funnel"></i> Apply</button></div>'
        . '<div class="col-auto ms-auto small text-muted">Showing <b>' . $e($per['label']) . '</b> (' . (int)$per['days'] . ' day' . ($per['days'] > 1 ? 's' : '') . ') · compared with the ' . (int)$per['days'] . ' days before</div>'
        . '</form></div></div>';
    return $h;
}

/**
 * Period table: rows = metrics, columns = Today / Yesterday / This week / Last 7 / Last 30 /
 * This month / This year / All time. $metrics = [label => fn(from, to): number, ...]
 * (a label starting with "₹" is shown as money).
 */
function reportMatrix(array $metrics): string {
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $cols = ['today', 'yesterday', 'this_week', 'last_7', 'last_30', 'this_month', 'this_year', 'all'];
    $p = reportPresets();
    $h = '<div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0 rep-matrix"><thead><tr><th></th>';
    foreach ($cols as $c) { $h .= '<th class="text-end">' . $e($p[$c][0]) . '</th>'; }
    $h .= '</tr></thead><tbody>';
    foreach ($metrics as $label => $fn) {
        $money = strpos($label, '₹') === 0;
        $h .= '<tr><td class="fw-semibold">' . $e($money ? trim(substr($label, strlen('₹'))) : $label) . '</td>';
        foreach ($cols as $c) {
            $v = (float)$fn($p[$c][1], $p[$c][2]);
            $h .= '<td class="text-end' . ($c === 'today' ? ' fw-bold' : '') . '">' . ($money ? '₹' . number_format($v) : number_format($v)) . '</td>';
        }
        $h .= '</tr>';
    }
    return $h . '</tbody></table></div>';
}

/** Daily (or monthly for long ranges) buckets: returns [labels[], keys[], groupSql]. */
function reportBuckets(array $per): array {
    $monthly = $per['days'] > 92;
    $labels = []; $keys = [];
    if ($monthly) {
        $d = strtotime(date('Y-m-01', strtotime($per['from'])));
        while ($d <= strtotime($per['to'])) { $keys[] = date('Y-m', $d); $labels[] = date('M Y', $d); $d = strtotime('+1 month', $d); }
    } else {
        for ($d = strtotime($per['from']); $d <= strtotime($per['to']); $d += 86400) { $keys[] = date('Y-m-d', $d); $labels[] = date('d M', $d); }
    }
    return [$labels, $keys, $monthly];
}

/** Fill a series from rows [k => n] for the bucket keys. */
function reportSeries(array $keys, array $rows, string $kCol = 'k', string $vCol = 'n'): array {
    $m = [];
    foreach ($rows as $r) { $m[(string)$r[$kCol]] = (float)$r[$vCol]; }
    return array_map(fn($k) => $m[$k] ?? 0, $keys);
}

/** Small horizontal-bar table: rows of [label, value, extra cells…]. */
function reportBarTable(array $rows, array $heads, string $empty = 'No data for this period yet.'): string {
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    if (!$rows) return '<p class="text-muted small mb-0">' . $e($empty) . '</p>';
    $max = max(1, max(array_map(fn($r) => (float)$r[1], $rows)));
    $tot = array_sum(array_map(fn($r) => (float)$r[1], $rows));
    $h = '<table class="table table-sm align-middle mb-0"><thead><tr>';
    foreach ($heads as $i => $hd) { $h .= '<th' . ($i ? ' class="text-end"' : '') . '>' . $e($hd) . '</th>'; }
    $h .= '</tr></thead><tbody>';
    foreach ($rows as $r) {
        $h .= '<tr><td style="min-width:160px"><div class="small">' . $r[0] . '</div><div class="rep-bar"><i style="width:' . round((float)$r[1] / $max * 100) . '%"></i></div></td>'
            . '<td class="text-end">' . number_format((float)$r[1]) . ' <span class="text-muted small">' . ($tot > 0 ? round((float)$r[1] / $tot * 100) : 0) . '%</span></td>';
        for ($i = 2; $i < count($r); $i++) { $h .= '<td class="text-end">' . $r[$i] . '</td>'; }
        $h .= '</tr>';
    }
    return $h . '</tbody></table>';
}

function reportCss(): string {
    return '<style>.rep-kpi{border:1px solid #eef0f5;border-radius:14px;padding:.85rem 1rem;height:100%;background:#fff}.rep-kpi .n{font-size:1.6rem;font-weight:800;line-height:1.1}'
        . '.rep-kpi .l{color:#64748b;font-size:.8rem}.rep-bar{height:6px;border-radius:5px;background:#eef2ff;overflow:hidden;margin-top:3px}'
        . '.rep-bar>i{display:block;height:100%;background:linear-gradient(90deg,var(--primary,#e63946),var(--accent,#f4a261))}'
        . '.rep-matrix td,.rep-matrix th{white-space:nowrap}.rep-ins li{margin-bottom:.45rem}.rep-h{font-weight:700;font-size:1rem;margin:0 0 .6rem}</style>';
}

/** KPI card. */
function reportKpi(string $label, $now, $prev, string $icon, bool $all = false, bool $money = false, string $hint = ''): string {
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    return '<div class="col-6 col-md-4 col-xl-2"><div class="rep-kpi"' . ($hint ? ' title="' . $e($hint) . '"' : '') . '><div class="l"><i class="bi ' . $e($icon) . '"></i> ' . $e($label) . '</div>'
        . '<div class="n">' . ($money ? '₹' : '') . number_format((float)$now) . '</div><div class="small">' . reportDelta($now, $prev, $all) . ($all ? '' : ' <span class="text-muted">vs ' . ($money ? '₹' : '') . number_format((float)$prev) . '</span>') . '</div></div></div>';
}
