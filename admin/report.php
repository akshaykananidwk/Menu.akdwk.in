<?php
/**
 * Admin › Full Report (v1.23).
 * One page that shows what is happening on the platform: website visitors, menu opens,
 * QR scans, sign-ups, paid plans and orders for Today / Yesterday / This week / Last 7 /
 * Last 30 / This month / This year / All time; then, for the chosen period (or custom
 * dates, optionally one restaurant): trend, sources, campaigns, referring sites, pages,
 * devices, hours, restaurants, table QRs, menu searches, Google Search Console queries
 * and "where to focus" suggestions. CSV export of the daily numbers.
 */
require_once dirname(__DIR__) . '/config/config.php';
requireAdmin();

$per = reportPeriod('last_30');
$all = $per['key'] === 'all';
$T   = max(0, (int)($_GET['t'] ?? 0));                       // optional restaurant filter
$tr  = tbl('traffic'); $mv = tbl('menu_views'); $tn = tbl('tenants'); $iv = tbl('invoices'); $or = tbl('orders');
$tw  = $T ? ' AND tenant_id = ' . $T : '';                   // int, safe
$tenantRow = $T ? db_one('SELECT id, restaurant_name, slug FROM ' . $tn . ' WHERE id = :i', [':i' => $T]) : null;
if ($T && !$tenantRow) { $T = 0; $tw = ''; }

// ---- metric functions (from, to) --------------------------------------------
$m = [
    'site_visitors' => fn($a, $b) => reportVal("SELECT COUNT(DISTINCT hit_date, visitor) FROM $tr WHERE kind='site' AND hit_date BETWEEN :a AND :b", [':a' => $a, ':b' => $b]),
    'site_views'    => fn($a, $b) => reportVal("SELECT COALESCE(SUM(views),0) FROM $tr WHERE kind='site' AND hit_date BETWEEN :a AND :b", [':a' => $a, ':b' => $b]),
    'menu_opens'    => fn($a, $b) => reportVal("SELECT COALESCE(SUM(views),0) FROM $mv WHERE view_date BETWEEN :a AND :b$tw", [':a' => $a, ':b' => $b]),
    'qr_table'      => fn($a, $b) => reportVal("SELECT COUNT(*) FROM $tr WHERE kind='menu' AND source='qr_table' AND hit_date BETWEEN :a AND :b$tw", [':a' => $a, ':b' => $b]),
    'qr_main'       => fn($a, $b) => reportVal("SELECT COUNT(*) FROM $tr WHERE kind='menu' AND source IN ('qr','direct') AND hit_date BETWEEN :a AND :b$tw", [':a' => $a, ':b' => $b]),
    'signups'       => fn($a, $b) => reportVal("SELECT COUNT(*) FROM $tn WHERE DATE(created_at) BETWEEN :a AND :b" . ($T ? " AND id = $T" : ''), [':a' => $a, ':b' => $b]),
    'paid'          => fn($a, $b) => reportVal("SELECT COUNT(*) FROM $iv WHERE status='paid' AND paid_on BETWEEN :a AND :b$tw", [':a' => $a, ':b' => $b]),
    'revenue'       => fn($a, $b) => reportVal("SELECT COALESCE(SUM(amount),0) FROM $iv WHERE status='paid' AND paid_on BETWEEN :a AND :b$tw", [':a' => $a, ':b' => $b]),
    'orders'        => fn($a, $b) => reportVal("SELECT COUNT(*) FROM $or WHERE status<>'cancelled' AND DATE(created_at) BETWEEN :a AND :b$tw", [':a' => $a, ':b' => $b]),
    'sales'         => fn($a, $b) => reportVal("SELECT COALESCE(SUM(total),0) FROM $or WHERE status<>'cancelled' AND DATE(created_at) BETWEEN :a AND :b$tw", [':a' => $a, ':b' => $b]),
];
$A = [':a' => $per['from'], ':b' => $per['to']];
$now = []; $prev = [];
foreach ($m as $k => $fn) { $now[$k] = $fn($per['from'], $per['to']); $prev[$k] = $fn($per['prev_from'], $per['prev_to']); }

// ---- trend -------------------------------------------------------------------
[$bLabels, $bKeys, $monthly] = reportBuckets($per);
$g = $monthly ? "DATE_FORMAT(%s,'%%Y-%%m')" : '%s';
$col = fn($c) => sprintf($g, $c);
$sVis  = reportSeries($bKeys, reportRows("SELECT {$col('hit_date')} k, COUNT(DISTINCT hit_date, visitor) n FROM $tr WHERE kind='site' AND hit_date BETWEEN :a AND :b GROUP BY k", $A));
$sMenu = reportSeries($bKeys, reportRows("SELECT {$col('view_date')} k, SUM(views) n FROM $mv WHERE view_date BETWEEN :a AND :b$tw GROUP BY k", $A));
$sQr   = reportSeries($bKeys, reportRows("SELECT {$col('hit_date')} k, COUNT(*) n FROM $tr WHERE kind='menu' AND source IN ('qr_table','qr','direct') AND hit_date BETWEEN :a AND :b$tw GROUP BY k", $A));
$sSign = reportSeries($bKeys, reportRows("SELECT {$col('DATE(created_at)')} k, COUNT(*) n FROM $tn WHERE DATE(created_at) BETWEEN :a AND :b GROUP BY k", $A));

// ---- CSV export --------------------------------------------------------------
if (($_GET['export'] ?? '') === 'csv') {
    $sOrd = reportSeries($bKeys, reportRows("SELECT {$col('DATE(created_at)')} k, COUNT(*) n FROM $or WHERE status<>'cancelled' AND DATE(created_at) BETWEEN :a AND :b$tw GROUP BY k", $A));
    $sPaid = reportSeries($bKeys, reportRows("SELECT {$col('paid_on')} k, COUNT(*) n FROM $iv WHERE status='paid' AND paid_on BETWEEN :a AND :b$tw GROUP BY k", $A));
    $rows = [[$monthly ? 'Month' : 'Date', 'Website visitors', 'Menu opens', 'QR scans + direct menu opens', 'Sign-ups', 'Paid plans', 'Orders']];
    foreach ($bKeys as $i => $k) { $rows[] = [$k, $sVis[$i], $sMenu[$i], $sQr[$i], $sSign[$i], $sPaid[$i], $sOrd[$i]]; }
    reportCsv('report-' . $per['from'] . '-to-' . $per['to'] . '.csv', $rows);
}

// ---- sources -----------------------------------------------------------------
$labelsSrc = trafficSourceLabels();
$srcRows = function (string $kind) use ($tr, $A, $tw, $labelsSrc) {
    $out = [];
    foreach (reportRows("SELECT source, COUNT(DISTINCT hit_date, visitor) u, SUM(views) v FROM $tr WHERE kind='$kind' AND source<>'internal' AND hit_date BETWEEN :a AND :b" . ($kind === 'menu' ? $tw : '') . " GROUP BY source ORDER BY u DESC", $A) as $r) {
        $out[] = [htmlspecialchars($labelsSrc[$r['source']] ?? $r['source']), (int)$r['u'], number_format((int)$r['v'])];
    }
    return $out;
};
$siteSrc = $srcRows('site');
$menuSrc = $srcRows('menu');
$prevSrc = [];
foreach (reportRows("SELECT source, COUNT(DISTINCT hit_date, visitor) u FROM $tr WHERE kind='site' AND source<>'internal' AND hit_date BETWEEN :a AND :b GROUP BY source", [':a' => $per['prev_from'], ':b' => $per['prev_to']]) as $r) { $prevSrc[$r['source']] = (int)$r['u']; }

$campaigns = reportRows("SELECT COALESCE(utm_campaign,'(no name)') c, COALESCE(utm_source,'') s, COALESCE(utm_medium,'') md, COUNT(DISTINCT hit_date, visitor) u FROM $tr
                         WHERE kind='site' AND (utm_campaign IS NOT NULL OR utm_source IS NOT NULL) AND hit_date BETWEEN :a AND :b GROUP BY c, s, md ORDER BY u DESC LIMIT 15", $A);
$refSites  = reportRows("SELECT ref_host h, COUNT(DISTINCT hit_date, visitor) u FROM $tr WHERE ref_host IS NOT NULL AND source<>'internal' AND hit_date BETWEEN :a AND :b$tw GROUP BY ref_host ORDER BY u DESC LIMIT 15", $A);

// Sign-ups and paid plans by where the restaurant came from (saved at sign-up, v1.22.1).
$attrCase = "CASE WHEN COALESCE(t.utm_source,'')<>'' THEN LOWER(t.utm_source) WHEN COALESCE(t.gclid,'')<>'' THEN 'google ads' WHEN COALESCE(t.fbclid,'')<>'' THEN 'facebook / instagram' ELSE 'direct / unknown' END";
$signSrc = reportRows("SELECT $attrCase s, COUNT(*) n,
                         SUM(EXISTS(SELECT 1 FROM $iv i WHERE i.tenant_id = t.id AND i.status='paid')) p
                       FROM $tn t WHERE DATE(t.created_at) BETWEEN :a AND :b GROUP BY s ORDER BY n DESC", $A);

// ---- pages ---------------------------------------------------------------------
$pages = reportRows("SELECT path, COUNT(DISTINCT hit_date, visitor) u, SUM(views) v,
                       SUM(source<>'internal') entries FROM $tr WHERE kind='site' AND hit_date BETWEEN :a AND :b GROUP BY path ORDER BY u DESC LIMIT 25", $A);

// ---- devices & hours --------------------------------------------------------------
$devices = reportRows("SELECT device d, COUNT(DISTINCT hit_date, visitor) u FROM $tr WHERE hit_date BETWEEN :a AND :b" . ($T ? " AND kind='menu'$tw" : '') . " GROUP BY device ORDER BY u DESC", $A);
$hoursRaw = reportRows("SELECT hit_hour h, COUNT(*) n FROM $tr WHERE kind='menu' AND hit_date BETWEEN :a AND :b$tw GROUP BY hit_hour", $A);
$hours = array_fill(0, 24, 0); foreach ($hoursRaw as $r) { $hours[(int)$r['h']] = (int)$r['n']; }
$siteHoursRaw = reportRows("SELECT hit_hour h, COUNT(*) n FROM $tr WHERE kind='site' AND hit_date BETWEEN :a AND :b GROUP BY hit_hour", $A);
$siteHours = array_fill(0, 24, 0); foreach ($siteHoursRaw as $r) { $siteHours[(int)$r['h']] = (int)$r['n']; }

// ---- restaurants ---------------------------------------------------------------
$restos = $T ? [] : reportRows("SELECT t.id, t.restaurant_name, t.slug, t.status,
        (SELECT COALESCE(SUM(views),0) FROM $mv WHERE tenant_id = t.id AND view_date BETWEEN :a AND :b) opens,
        (SELECT COUNT(*) FROM $tr WHERE tenant_id = t.id AND kind='menu' AND source='qr_table' AND hit_date BETWEEN :a2 AND :b2) tqr,
        (SELECT COUNT(*) FROM $or WHERE tenant_id = t.id AND status<>'cancelled' AND DATE(created_at) BETWEEN :a3 AND :b3) ords
      FROM $tn t ORDER BY opens DESC, ords DESC LIMIT 30", [':a' => $per['from'], ':b' => $per['to'], ':a2' => $per['from'], ':b2' => $per['to'], ':a3' => $per['from'], ':b3' => $per['to']]);
$inactive = reportRows("SELECT t.id, t.restaurant_name FROM $tn t WHERE t.status='active'
        AND NOT EXISTS (SELECT 1 FROM $mv v WHERE v.tenant_id = t.id AND v.view_date >= :d) ORDER BY t.id DESC LIMIT 50", [':d' => date('Y-m-d', strtotime('-6 days'))]);
$tableQr = $T ? reportRows("SELECT tb.table_no, COALESCE(tb.section,'') sec, COUNT(x.id) scans, COALESCE(SUM(x.views),0) v FROM " . tbl('tables') . " tb
        LEFT JOIN $tr x ON x.table_id = tb.id AND x.kind='menu' AND x.hit_date BETWEEN :a AND :b WHERE tb.tenant_id = $T GROUP BY tb.id ORDER BY scans DESC, tb.table_no", $A) : [];

// ---- menu searches ------------------------------------------------------------------
$searches = reportRows("SELECT term, SUM(hits) n, SUM(no_result) z FROM " . tbl('menu_searches') . " WHERE search_date BETWEEN :a AND :b$tw GROUP BY term ORDER BY n DESC LIMIT 25", $A);

// ---- Google Search Console ------------------------------------------------------------
$gscOn = gscConfigured();
$gq = $gscOn ? gscQuery($per['from'], $per['to'], 'query', 50) : ['rows' => [], 'error' => null];
$gp = $gscOn ? gscQuery($per['from'], $per['to'], 'page', 25) : ['rows' => [], 'error' => null];

// ---- where to focus (rule-based) --------------------------------------------------------
$ins = [];
$siteTotal = array_sum(array_map(fn($r) => $r[1], $siteSrc));
if ($siteTotal > 0) {
    $topS = $siteSrc[0];
    $ins[] = ['bi-signpost-split', "<b>{$topS[0]}</b> brings the most website visitors (" . round($topS[1] / $siteTotal * 100) . '%).'];
    $gShare = 0; foreach (reportRows("SELECT COUNT(DISTINCT hit_date, visitor) u FROM $tr WHERE kind='site' AND source='google' AND hit_date BETWEEN :a AND :b", $A) as $r) { $gShare = (int)$r['u']; }
    if ($gShare / $siteTotal < 0.2) $ins[] = ['bi-google', 'Google Search brings only <b>' . round($gShare / $siteTotal * 100) . '%</b> of visitors. More town / business-type pages, Google Business Profile posts and backlinks from restaurant websites will help most.'];
    $best = null; $bestGain = 0;
    foreach ($siteSrc as $r) { $key = array_search(html_entity_decode($r[0]), $labelsSrc, true); $gain = $r[1] - ($prevSrc[$key] ?? 0); if ($gain > $bestGain) { $bestGain = $gain; $best = $r[0]; } }
    if ($best && !$all) $ins[] = ['bi-graph-up-arrow', "Fastest growing source: <b>$best</b> (+$bestGain visitors vs the previous period) — put more effort there."];
}
if ($now['site_visitors'] > 0) {
    $cr = $now['signups'] / $now['site_visitors'] * 100;
    $ins[] = ['bi-funnel', 'Website → sign-up conversion: <b>' . number_format($cr, 1) . '%</b> (' . (int)$now['signups'] . ' sign-ups from ' . number_format($now['site_visitors']) . ' visitors).' . ($cr < 2 ? ' Below 2% — test a clearer offer, the demo menu link and the WhatsApp button on the busiest pages.' : '')];
}
if ($now['signups'] > 0) {
    $trialPaid = (int)reportVal("SELECT COUNT(DISTINCT t.id) FROM $tn t JOIN $iv i ON i.tenant_id = t.id AND i.status='paid' WHERE DATE(t.created_at) BETWEEN :a AND :b", $A);
    $ins[] = ['bi-cash-coin', 'Of the <b>' . (int)$now['signups'] . '</b> restaurant(s) that signed up in this period, <b>' . $trialPaid . '</b> have paid so far (' . round($trialPaid / $now['signups'] * 100) . '%). Call or WhatsApp trial restaurants on day 2 and day 5.'];
}
if ($signSrc) {
    usort($signSrc, fn($x, $y) => $y['n'] <=> $x['n']);
    $ins[] = ['bi-people', 'Most sign-ups came from <b>' . htmlspecialchars($signSrc[0]['s']) . '</b> (' . (int)$signSrc[0]['n'] . ').' . (count($signSrc) > 1 ? ' Next: ' . htmlspecialchars($signSrc[1]['s']) . ' (' . (int)$signSrc[1]['n'] . ').' : '')];
}
$near = array_filter($gq['rows'], fn($r) => $r[2] >= 10 && $r[4] >= 4 && $r[4] <= 15);
usort($near, fn($x, $y) => $y[2] <=> $x[2]);
if ($near) $ins[] = ['bi-search', 'Almost on page 1 of Google (improve these pages first): ' . implode(', ', array_map(fn($r) => '<b>' . htmlspecialchars($r[0]) . '</b> (pos ' . number_format($r[4], 1) . ', ' . $r[2] . ' views)', array_slice($near, 0, 4))) . '.'];
$lowCtr = array_filter($gq['rows'], fn($r) => $r[2] >= 50 && $r[3] < 0.02);
if ($lowCtr) $ins[] = ['bi-cursor', 'Seen on Google but rarely clicked — rewrite the title / description for: ' . implode(', ', array_map(fn($r) => '<b>' . htmlspecialchars($r[0]) . '</b>', array_slice(array_values($lowCtr), 0, 4))) . '.'];
if ($inactive && !$T) $ins[] = ['bi-exclamation-triangle', '<b>' . count($inactive) . '</b> active restaurant(s) had no menu opens in the last 7 days — help them put the QR on tables.'];
$nf = array_filter($searches, fn($r) => (int)$r['z'] > 0);
if ($nf) $ins[] = ['bi-emoji-frown', 'Guests searched menus for dishes that were not found: ' . implode(', ', array_map(fn($r) => '<b>' . htmlspecialchars($r['term']) . '</b>', array_slice(array_values($nf), 0, 6))) . '.'];
if (array_sum($hours) > 0) { $bh = array_search(max($hours), $hours, true); $ins[] = ['bi-clock', 'Busiest menu hour: <b>' . date('g A', mktime($bh, 0, 0)) . '–' . date('g A', mktime($bh + 1, 0, 0)) . '</b>. Best time for WhatsApp offers is about an hour before.']; }
$mob = 0; $devTot = 0; foreach ($devices as $d) { $devTot += (int)$d['u']; if ($d['d'] === 'mobile') $mob = (int)$d['u']; }
if ($devTot > 0) $ins[] = ['bi-phone', '<b>' . round($mob / $devTot * 100) . '%</b> of visitors use a mobile phone — check every new page on a phone first.'];

$since = trafficSince($T);
$restOpts = reportRows("SELECT id, restaurant_name FROM $tn ORDER BY restaurant_name LIMIT 500");

$pageTitle = 'Full Report';
$activeNav = 'report';
require __DIR__ . '/_header.php';
echo reportCss();
$sel = '<div class="col-auto"><label class="form-label small mb-0">Restaurant</label><select name="t" class="form-select form-select-sm"><option value="">All restaurants</option>';
foreach ($restOpts as $r) { $sel .= '<option value="' . (int)$r['id'] . '"' . ((int)$r['id'] === $T ? ' selected' : '') . '>' . e($r['restaurant_name']) . '</option>'; }
$sel .= '</select></div>';
$keep = ['t' => $T ?: ''];
$fmt = fn($n) => number_format((float)$n);
?>
<div class="d-flex flex-wrap align-items-center justify-content-between mb-2 gap-2">
  <div><h4 class="mb-0"><i class="bi bi-clipboard-data"></i> Full Report<?= $tenantRow ? ' · ' . e($tenantRow['restaurant_name']) : '' ?></h4>
    <div class="small text-muted">Website, menus, QR scans, sign-ups, sales and Google — everything in one place.</div></div>
  <a class="btn btn-sm btn-outline-success" href="?<?= e(http_build_query(array_filter(['period' => $per['key'], 'from' => $per['from'], 'to' => $per['to'], 't' => $T ?: null, 'export' => 'csv']))) ?>"><i class="bi bi-filetype-csv"></i> Download CSV</a>
</div>

<?= reportFilterBar($per, $sel, $keep) ?>

<?php if (!$since): ?><div class="alert alert-info small py-2"><i class="bi bi-info-circle"></i> Detailed counting (sources, devices, QR scans, campaigns) starts now. Menu opens, sign-ups, plans and orders already include older data.</div>
<?php elseif ($since > $per['from']): ?><div class="alert alert-light border small py-2"><i class="bi bi-info-circle"></i> Detailed data (website visitors, sources, devices, QR scans) is available from <b><?= e(date('d M Y', strtotime($since))) ?></b>. Menu opens, sign-ups, plans and orders go further back.</div><?php endif; ?>

<!-- KPIs for the selected period -->
<div class="row g-2 mb-3">
  <?= reportKpi('Website visitors', $now['site_visitors'], $prev['site_visitors'], 'bi-people', $all, false, 'Unique visitors per day on our marketing pages (bots and admins excluded)') ?>
  <?= reportKpi('Menu opens', $now['menu_opens'], $prev['menu_opens'], 'bi-phone', $all, false, 'Restaurant menus opened (one per device per day)') ?>
  <?= reportKpi('QR scans', $now['qr_table'] + $now['qr_main'], $prev['qr_table'] + $prev['qr_main'], 'bi-qr-code-scan', $all, false, 'Table QR scans + menu QR / direct opens') ?>
  <?= reportKpi('New sign-ups', $now['signups'], $prev['signups'], 'bi-person-plus', $all) ?>
  <?= reportKpi('Paid plans', $now['paid'], $prev['paid'], 'bi-patch-check', $all) ?>
  <?= reportKpi('Plan revenue (ex GST)', $now['revenue'], $prev['revenue'], 'bi-currency-rupee', $all, true) ?>
</div>

<!-- Period table -->
<div class="card mb-3"><div class="card-body">
  <div class="rep-h"><i class="bi bi-calendar3"></i> At a glance — every period</div>
  <?= reportMatrix([
      'Website visitors' => $m['site_visitors'], 'Website page views' => $m['site_views'], 'Menu opens' => $m['menu_opens'],
      'Table QR scans' => $m['qr_table'], 'Menu QR / direct opens' => $m['qr_main'], 'New sign-ups' => $m['signups'],
      'Paid plans' => $m['paid'], '₹ Plan revenue (ex GST)' => $m['revenue'], 'Orders (all restaurants)' => $m['orders'], '₹ Order sales' => $m['sales'],
  ]) ?>
  <div class="small text-muted mt-2">Week starts on Monday. <?= $T ? 'Website rows are for the whole site; the rest are for this restaurant.' : '' ?></div>
</div></div>

<!-- Where to focus -->
<div class="card mb-3 border-warning"><div class="card-body">
  <div class="rep-h"><i class="bi bi-lightbulb"></i> Where to focus — <?= e($per['label']) ?></div>
  <?php if ($ins): ?><ul class="rep-ins mb-0 ps-3"><?php foreach ($ins as $i): ?><li><i class="bi <?= e($i[0]) ?> text-warning"></i> <?= $i[1] ?></li><?php endforeach; ?></ul>
  <?php else: ?><p class="text-muted small mb-0">Suggestions appear once there is some traffic in this period.</p><?php endif; ?>
</div></div>

<!-- Trend -->
<div class="card mb-3"><div class="card-body">
  <div class="rep-h"><i class="bi bi-graph-up"></i> Trend — <?= e($per['label']) ?><?= $monthly ? ' (by month)' : '' ?></div>
  <canvas id="repTrend" height="90"></canvas>
</div></div>

<div class="row g-3 mb-3">
  <div class="col-lg-6"><div class="card h-100"><div class="card-body">
    <div class="rep-h"><i class="bi bi-signpost-split"></i> Where website visitors come from</div>
    <?= reportBarTable($siteSrc, ['Source', 'Visitors', 'Views']) ?>
  </div></div></div>
  <div class="col-lg-6"><div class="card h-100"><div class="card-body">
    <div class="rep-h"><i class="bi bi-qr-code"></i> How menus are opened<?= $tenantRow ? '' : ' (all restaurants)' ?></div>
    <?= reportBarTable($menuSrc, ['Source', 'Opens', 'Views']) ?>
    <div class="small text-muted mt-2">“Direct / typed / old QR” = opened with no link before it: mostly the restaurant's main QR (QRs made from now on are counted as “Menu QR scan”).</div>
  </div></div></div>
</div>

<div class="row g-3 mb-3">
  <div class="col-lg-6"><div class="card h-100"><div class="card-body">
    <div class="rep-h"><i class="bi bi-person-plus"></i> Sign-ups &amp; paid plans by source</div>
    <?php if ($signSrc): ?><table class="table table-sm mb-0"><thead><tr><th>Came from</th><th class="text-end">Sign-ups</th><th class="text-end">Paid so far</th><th class="text-end">Paid %</th></tr></thead><tbody>
      <?php foreach ($signSrc as $r): ?><tr><td><?= e($r['s']) ?></td><td class="text-end"><?= (int)$r['n'] ?></td><td class="text-end"><?= (int)$r['p'] ?></td><td class="text-end"><?= $r['n'] ? round($r['p'] / $r['n'] * 100) : 0 ?>%</td></tr><?php endforeach; ?>
    </tbody></table><div class="small text-muted mt-1">From the campaign saved at sign-up (utm / Google or Meta ad click).</div>
    <?php else: ?><p class="text-muted small mb-0">No sign-ups in this period.</p><?php endif; ?>
  </div></div></div>
  <div class="col-lg-6"><div class="card h-100"><div class="card-body">
    <div class="rep-h"><i class="bi bi-megaphone"></i> Campaigns (utm)</div>
    <?php if ($campaigns): ?><table class="table table-sm mb-0"><thead><tr><th>Campaign</th><th>Source / medium</th><th class="text-end">Visitors</th></tr></thead><tbody>
      <?php foreach ($campaigns as $r): ?><tr><td><?= e($r['c']) ?></td><td class="small"><?= e(trim($r['s'] . ' / ' . $r['md'], ' /')) ?></td><td class="text-end"><?= $fmt($r['u']) ?></td></tr><?php endforeach; ?>
    </tbody></table>
    <?php else: ?><p class="text-muted small mb-0">No campaign links used in this period. Add <code>?utm_source=…&amp;utm_campaign=…</code> to links you share in ads, WhatsApp and posts.</p><?php endif; ?>
  </div></div></div>
</div>

<div class="row g-3 mb-3">
  <div class="col-lg-8"><div class="card h-100"><div class="card-body">
    <div class="rep-h"><i class="bi bi-file-earmark-text"></i> Website pages</div>
    <?php if ($pages): ?><div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Page</th><th class="text-end">Visitors</th><th class="text-end">Views</th><th class="text-end" title="Visitors who arrived on this page from outside">Landed here</th></tr></thead><tbody>
      <?php foreach ($pages as $r): ?><tr><td><div class="small fw-semibold"><?= e(trafficPageLabel($r['path'])) ?></div><a class="small text-muted" href="<?= e(BASE_URL . $r['path']) ?>" target="_blank" rel="noopener"><?= e($r['path']) ?></a></td>
        <td class="text-end"><?= $fmt($r['u']) ?></td><td class="text-end"><?= $fmt($r['v']) ?></td><td class="text-end"><?= $fmt($r['entries']) ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <?php else: ?><p class="text-muted small mb-0">No website visits in this period yet.</p><?php endif; ?>
  </div></div></div>
  <div class="col-lg-4"><div class="card h-100"><div class="card-body">
    <div class="rep-h"><i class="bi bi-link-45deg"></i> Referring websites</div>
    <?= reportBarTable(array_map(fn($r) => [e($r['h']), (int)$r['u']], $refSites), ['Website', 'Visitors'], 'No visits from other websites in this period.') ?>
    <div class="rep-h mt-3"><i class="bi bi-phone"></i> Devices</div>
    <?= reportBarTable(array_map(fn($r) => [e(ucfirst($r['d'])), (int)$r['u']], $devices), ['Device', 'Visitors']) ?>
  </div></div></div>
</div>

<!-- Google -->
<div class="card mb-3"><div class="card-body">
  <div class="rep-h"><i class="bi bi-google"></i> What people search on Google (Search Console)</div>
  <?php if (!$gscOn): ?>
    <p class="small mb-1">Connect Google Search Console to see the real search words (clicks, impressions, position) — <a href="<?= e(BASE_URL) ?>/admin/seo.php#gsc">Admin → SEO Manager → Google Search Console</a>.</p>
    <p class="small text-muted mb-0">Google does not pass search words to websites, so this is the only reliable source.</p>
  <?php else: ?>
    <?php if ($gq['error']): ?><div class="alert alert-warning small py-2"><?= e($gq['error']) ?></div><?php endif; ?>
    <div class="row g-3">
      <div class="col-lg-7"><div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Search words</th><th class="text-end">Clicks</th><th class="text-end">Seen</th><th class="text-end">CTR</th><th class="text-end">Position</th></tr></thead><tbody>
        <?php foreach ($gq['rows'] as $r): ?><tr><td><?= e($r[0]) ?></td><td class="text-end"><?= $fmt($r[1]) ?></td><td class="text-end"><?= $fmt($r[2]) ?></td><td class="text-end"><?= number_format($r[3] * 100, 1) ?>%</td><td class="text-end"><?= number_format($r[4], 1) ?></td></tr><?php endforeach; ?>
        <?php if (!$gq['rows'] && !$gq['error']): ?><tr><td colspan="5" class="text-muted small">No Google data for these dates yet (Search Console is usually 2–3 days behind).</td></tr><?php endif; ?>
      </tbody></table></div></div>
      <div class="col-lg-5"><div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Page on Google</th><th class="text-end">Clicks</th><th class="text-end">Seen</th></tr></thead><tbody>
        <?php foreach ($gp['rows'] as $r): $pp = parse_url($r[0], PHP_URL_PATH) ?: '/'; ?><tr><td class="small"><?= e(trafficPageLabel($pp)) ?></td><td class="text-end"><?= $fmt($r[1]) ?></td><td class="text-end"><?= $fmt($r[2]) ?></td></tr><?php endforeach; ?>
      </tbody></table></div></div>
    </div>
    <div class="small text-muted mt-1">Updated every 6 hours. Position = average rank on Google (1 = top).</div>
  <?php endif; ?>
</div></div>

<div class="row g-3 mb-3">
  <div class="col-lg-6"><div class="card h-100"><div class="card-body">
    <div class="rep-h"><i class="bi bi-clock"></i> Busiest hours</div>
    <canvas id="repHours" height="140"></canvas>
  </div></div></div>
  <div class="col-lg-6"><div class="card h-100"><div class="card-body">
    <div class="rep-h"><i class="bi bi-search"></i> What guests search inside menus</div>
    <?php if ($searches): ?><table class="table table-sm mb-0"><thead><tr><th>Search</th><th class="text-end">Times</th><th class="text-end">Not found</th></tr></thead><tbody>
      <?php foreach ($searches as $r): ?><tr><td><?= e($r['term']) ?></td><td class="text-end"><?= (int)$r['n'] ?></td><td class="text-end<?= $r['z'] ? ' text-danger fw-semibold' : '' ?>"><?= (int)$r['z'] ?></td></tr><?php endforeach; ?>
    </tbody></table>
    <?php else: ?><p class="text-muted small mb-0">No menu searches in this period yet.</p><?php endif; ?>
  </div></div></div>
</div>

<?php if ($T): ?>
<div class="card mb-3"><div class="card-body">
  <div class="rep-h"><i class="bi bi-grid-3x3-gap"></i> Scans per table QR — <?= e($tenantRow['restaurant_name']) ?></div>
  <?= reportBarTable(array_map(fn($r) => ['Table ' . e($r['table_no']) . ($r['sec'] !== '' ? ' <span class="text-muted">· ' . e($r['sec']) . '</span>' : ''), (int)$r['scans'], $fmt($r['v'])], $tableQr), ['Table', 'Scans', 'Views'], 'This restaurant has no tables / table QRs yet.') ?>
</div></div>
<?php else: ?>
<div class="row g-3 mb-3">
  <div class="col-lg-8"><div class="card h-100"><div class="card-body">
    <div class="rep-h"><i class="bi bi-shop"></i> Restaurants — menu opens, table QR scans, orders</div>
    <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Restaurant</th><th class="text-end">Menu opens</th><th class="text-end">Table QR</th><th class="text-end">Orders</th><th></th></tr></thead><tbody>
      <?php foreach ($restos as $r): ?><tr><td><?= e($r['restaurant_name']) ?> <?= $r['status'] !== 'active' ? '<span class="badge bg-secondary">' . e($r['status']) . '</span>' : '' ?></td>
        <td class="text-end"><?= $fmt($r['opens']) ?></td><td class="text-end"><?= $fmt($r['tqr']) ?></td><td class="text-end"><?= $fmt($r['ords']) ?></td>
        <td class="text-end"><a class="small" href="?<?= e(http_build_query(['period' => $per['key'], 'from' => $per['from'], 'to' => $per['to'], 't' => $r['id']])) ?>">details</a></td></tr><?php endforeach; ?>
    </tbody></table></div>
  </div></div></div>
  <div class="col-lg-4"><div class="card h-100"><div class="card-body">
    <div class="rep-h"><i class="bi bi-moon"></i> No menu opens in 7 days</div>
    <?php if ($inactive): ?><ul class="small mb-0 ps-3"><?php foreach (array_slice($inactive, 0, 20) as $r): ?><li><?= e($r['restaurant_name']) ?></li><?php endforeach; ?></ul>
    <?php if (count($inactive) > 20): ?><div class="small text-muted">…and <?= count($inactive) - 20 ?> more</div><?php endif; ?>
    <?php else: ?><p class="text-muted small mb-0">Every active restaurant had menu opens. 👍</p><?php endif; ?>
  </div></div></div>
</div>
<?php endif; ?>

<p class="small text-muted"><i class="bi bi-shield-check"></i> Visitors are counted once per day per device with an anonymous code that changes every day (no cookie, no IP address stored). Bots, link previews and admin visits are not counted.</p>

<?php
$J = fn($v) => json_encode($v, JSON_UNESCAPED_UNICODE);
$pageScript = '<script>
new Chart(document.getElementById("repTrend"),{type:"line",data:{labels:' . $J($bLabels) . ',datasets:[
 {label:"Website visitors",data:' . $J($sVis) . ',borderColor:"#2563eb",backgroundColor:"rgba(37,99,235,.08)",fill:true,tension:.3,borderWidth:2,pointRadius:' . (count($bKeys) > 40 ? 0 : 2) . '},
 {label:"Menu opens",data:' . $J($sMenu) . ',borderColor:"#e63946",tension:.3,borderWidth:2,pointRadius:' . (count($bKeys) > 40 ? 0 : 2) . '},
 {label:"QR scans + direct opens",data:' . $J($sQr) . ',borderColor:"#16a34a",borderDash:[5,4],tension:.3,borderWidth:1.5,pointRadius:0},
 {label:"Sign-ups",data:' . $J($sSign) . ',borderColor:"#f59e0b",backgroundColor:"#f59e0b",type:"bar",yAxisID:"y2",barThickness:6}
]},options:{responsive:true,interaction:{mode:"index",intersect:false},plugins:{legend:{position:"bottom"}},scales:{y:{beginAtZero:true,ticks:{precision:0}},y2:{beginAtZero:true,position:"right",grid:{display:false},ticks:{precision:0}}}}});
new Chart(document.getElementById("repHours"),{type:"bar",data:{labels:' . $J(array_map(fn($h) => date('ga', mktime($h, 0, 0)), range(0, 23))) . ',datasets:[
 {label:"Menu opens",data:' . $J($hours) . ',backgroundColor:"rgba(230,57,70,.7)"},{label:"Website visits",data:' . $J($siteHours) . ',backgroundColor:"rgba(37,99,235,.5)"}]},
 options:{responsive:true,plugins:{legend:{position:"bottom"}},scales:{y:{beginAtZero:true,ticks:{precision:0}}}}});
</script>';
require __DIR__ . '/_footer.php';
