<?php
/**
 * Client › Menu Report (v1.23).
 * Everything about the restaurant's menu for any period: menu opens, visitors, QR scans
 * (per table), where guests come from, devices, busiest hours / days, what they search,
 * orders and best sellers — Today / Yesterday / This week / Last 7 / Last 30 / This month /
 * This year / All time at a glance, plus custom dates and CSV export.
 */
require_once dirname(__DIR__) . '/config/config.php';
requireClient();
$tid = (int)currentTenantId();

$per = reportPeriod('last_30');
$all = $per['key'] === 'all';
$tr = tbl('traffic'); $mv = tbl('menu_views'); $or = tbl('orders'); $oi = tbl('order_items');
$A = [':a' => $per['from'], ':b' => $per['to'], ':t' => $tid];

$m = [
    'opens'    => fn($a, $b) => reportVal("SELECT COALESCE(SUM(views),0) FROM $mv WHERE tenant_id = :t AND view_date BETWEEN :a AND :b", [':a' => $a, ':b' => $b, ':t' => $tid]),
    'visitors' => fn($a, $b) => reportVal("SELECT COUNT(DISTINCT hit_date, visitor) FROM $tr WHERE kind='menu' AND tenant_id = :t AND hit_date BETWEEN :a AND :b", [':a' => $a, ':b' => $b, ':t' => $tid]),
    'views'    => fn($a, $b) => reportVal("SELECT COALESCE(SUM(views),0) FROM $tr WHERE kind='menu' AND tenant_id = :t AND hit_date BETWEEN :a AND :b", [':a' => $a, ':b' => $b, ':t' => $tid]),
    'qr_table' => fn($a, $b) => reportVal("SELECT COUNT(*) FROM $tr WHERE kind='menu' AND tenant_id = :t AND source='qr_table' AND hit_date BETWEEN :a AND :b", [':a' => $a, ':b' => $b, ':t' => $tid]),
    'qr_main'  => fn($a, $b) => reportVal("SELECT COUNT(*) FROM $tr WHERE kind='menu' AND tenant_id = :t AND source IN ('qr','direct') AND hit_date BETWEEN :a AND :b", [':a' => $a, ':b' => $b, ':t' => $tid]),
    'links'    => fn($a, $b) => reportVal("SELECT COUNT(*) FROM $tr WHERE kind='menu' AND tenant_id = :t AND source NOT IN ('qr_table','qr','direct','internal') AND hit_date BETWEEN :a AND :b", [':a' => $a, ':b' => $b, ':t' => $tid]),
    'orders'   => fn($a, $b) => reportVal("SELECT COUNT(*) FROM $or WHERE tenant_id = :t AND status<>'cancelled' AND DATE(created_at) BETWEEN :a AND :b", [':a' => $a, ':b' => $b, ':t' => $tid]),
    'sales'    => fn($a, $b) => reportVal("SELECT COALESCE(SUM(total),0) FROM $or WHERE tenant_id = :t AND status<>'cancelled' AND DATE(created_at) BETWEEN :a AND :b", [':a' => $a, ':b' => $b, ':t' => $tid]),
    'searches' => fn($a, $b) => reportVal('SELECT COALESCE(SUM(hits),0) FROM ' . tbl('menu_searches') . ' WHERE tenant_id = :t AND search_date BETWEEN :a AND :b', [':a' => $a, ':b' => $b, ':t' => $tid]),
];
$now = []; $prev = [];
foreach ($m as $k => $fn) { $now[$k] = $fn($per['from'], $per['to']); $prev[$k] = $fn($per['prev_from'], $per['prev_to']); }

[$bLabels, $bKeys, $monthly] = reportBuckets($per);
$col = fn($c) => $monthly ? "DATE_FORMAT($c,'%Y-%m')" : $c;
$sOpen = reportSeries($bKeys, reportRows("SELECT {$col('view_date')} k, SUM(views) n FROM $mv WHERE tenant_id = :t AND view_date BETWEEN :a AND :b GROUP BY k", $A));
$sQr   = reportSeries($bKeys, reportRows("SELECT {$col('hit_date')} k, COUNT(*) n FROM $tr WHERE kind='menu' AND tenant_id = :t AND source IN ('qr_table','qr','direct') AND hit_date BETWEEN :a AND :b GROUP BY k", $A));
$sOrd  = reportSeries($bKeys, reportRows("SELECT {$col('DATE(created_at)')} k, COUNT(*) n FROM $or WHERE tenant_id = :t AND status<>'cancelled' AND DATE(created_at) BETWEEN :a AND :b GROUP BY k", $A));

if (($_GET['export'] ?? '') === 'csv' && planHasFeature($tid, 'analytics')) {
    $sVis = reportSeries($bKeys, reportRows("SELECT {$col('hit_date')} k, COUNT(DISTINCT hit_date, visitor) n FROM $tr WHERE kind='menu' AND tenant_id = :t AND hit_date BETWEEN :a AND :b GROUP BY k", $A));
    $sSale = reportSeries($bKeys, reportRows("SELECT {$col('DATE(created_at)')} k, SUM(total) n FROM $or WHERE tenant_id = :t AND status<>'cancelled' AND DATE(created_at) BETWEEN :a AND :b GROUP BY k", $A));
    $rows = [[$monthly ? 'Month' : 'Date', 'Menu opens', 'Visitors', 'QR scans + direct opens', 'Orders', 'Sales']];
    foreach ($bKeys as $i => $k) { $rows[] = [$k, $sOpen[$i], $sVis[$i], $sQr[$i], $sOrd[$i], $sSale[$i]]; }
    reportCsv('menu-report-' . $per['from'] . '-to-' . $per['to'] . '.csv', $rows);
}

$labelsSrc = trafficSourceLabels();
$labelsSrc['direct'] = 'Main menu QR / direct link';
$src = array_map(fn($r) => [htmlspecialchars($labelsSrc[$r['source']] ?? $r['source']), (int)$r['u'], number_format((int)$r['v'])],
    reportRows("SELECT source, COUNT(DISTINCT hit_date, visitor) u, SUM(views) v FROM $tr WHERE kind='menu' AND tenant_id = :t AND source<>'internal' AND hit_date BETWEEN :a AND :b GROUP BY source ORDER BY u DESC", $A));
$tables = reportRows("SELECT tb.table_no, COALESCE(tb.section,'') sec, COUNT(x.id) scans, COALESCE(SUM(x.views),0) v,
        (SELECT COUNT(*) FROM $or o WHERE o.table_id = tb.id AND o.status<>'cancelled' AND DATE(o.created_at) BETWEEN :a2 AND :b2) ords
      FROM " . tbl('tables') . " tb LEFT JOIN $tr x ON x.table_id = tb.id AND x.kind='menu' AND x.hit_date BETWEEN :a AND :b
      WHERE tb.tenant_id = :t GROUP BY tb.id ORDER BY scans DESC, tb.table_no", $A + [':a2' => $per['from'], ':b2' => $per['to']]);
$devices = reportRows("SELECT device d, COUNT(DISTINCT hit_date, visitor) u FROM $tr WHERE kind='menu' AND tenant_id = :t AND hit_date BETWEEN :a AND :b GROUP BY device ORDER BY u DESC", $A);
$hours = array_fill(0, 24, 0);
foreach (reportRows("SELECT hit_hour h, COUNT(*) n FROM $tr WHERE kind='menu' AND tenant_id = :t AND hit_date BETWEEN :a AND :b GROUP BY hit_hour", $A) as $r) { $hours[(int)$r['h']] = (int)$r['n']; }
$ordHours = array_fill(0, 24, 0);
foreach (reportRows("SELECT HOUR(created_at) h, COUNT(*) n FROM $or WHERE tenant_id = :t AND status<>'cancelled' AND DATE(created_at) BETWEEN :a AND :b GROUP BY h", $A) as $r) { $ordHours[(int)$r['h']] = (int)$r['n']; }
$dowNames = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
$dow = array_fill(0, 7, 0);
foreach (reportRows("SELECT WEEKDAY(view_date) d, SUM(views) n FROM $mv WHERE tenant_id = :t AND view_date BETWEEN :a AND :b GROUP BY d", $A) as $r) { $dow[(int)$r['d']] = (int)$r['n']; }
$searches = reportRows('SELECT term, SUM(hits) n, SUM(no_result) z FROM ' . tbl('menu_searches') . ' WHERE tenant_id = :t AND search_date BETWEEN :a AND :b GROUP BY term ORDER BY n DESC LIMIT 30', $A);
$topItems = reportRows("SELECT oi.item_name, SUM(oi.qty) q, SUM(oi.total) s FROM $oi oi JOIN $or o ON o.id = oi.order_id
        WHERE o.tenant_id = :t AND o.status<>'cancelled' AND DATE(o.created_at) BETWEEN :a AND :b GROUP BY oi.item_name ORDER BY q DESC LIMIT 10", $A);

// ---- suggestions --------------------------------------------------------------
$ins = [];
$opens = (float)$now['opens'];
if ($opens > 0 && $now['orders'] > 0) $ins[] = ['bi-funnel', 'About <b>' . round(min(100, $now['orders'] / $opens * 100)) . '%</b> of menu opens became an order (' . (int)$now['orders'] . ' orders from ' . number_format($opens) . ' opens).'];
if (!$all && $prev['opens'] > 0) {
    $pc = round(($opens - $prev['opens']) / $prev['opens'] * 100);
    $ins[] = [$pc >= 0 ? 'bi-graph-up-arrow' : 'bi-graph-down-arrow', 'Menu opens are <b>' . ($pc >= 0 ? 'up ' : 'down ') . abs($pc) . '%</b> compared with the previous ' . (int)$per['days'] . ' days.' . ($pc < -10 ? ' Check that every table still has its QR and share the menu link on WhatsApp status.' : '')];
}
$unused = array_filter($tables, fn($r) => (int)$r['scans'] === 0);
if ($tables && $unused && count($unused) < count($tables)) $ins[] = ['bi-qr-code', '<b>' . count($unused) . '</b> table QR(s) were never scanned in this period (' . implode(', ', array_map(fn($r) => e($r['table_no']), array_slice(array_values($unused), 0, 6))) . '). Check the standee is on the table and easy to see.'];
$nf = array_filter($searches, fn($r) => (int)$r['z'] > 0);
if ($nf) $ins[] = ['bi-emoji-frown', 'Guests searched for dishes you do not show: ' . implode(', ', array_map(fn($r) => '<b>' . e($r['term']) . '</b>', array_slice(array_values($nf), 0, 6))) . '. Add them, or add these words to a dish name / description.'];
if (array_sum($hours) > 0) { $bh = array_search(max($hours), $hours, true); $ins[] = ['bi-clock', 'Busiest time: <b>' . date('g A', mktime($bh, 0, 0)) . '–' . date('g A', mktime($bh + 1, 0, 0)) . '</b>. Send WhatsApp offers about an hour before and keep extra staff then.']; }
if (array_sum($dow) > 0) { $bd = array_search(max($dow), $dow, true); $ins[] = ['bi-calendar-week', 'Busiest day: <b>' . $dowNames[$bd] . '</b>; quietest: <b>' . $dowNames[array_search(min($dow), $dow, true)] . '</b> — a good day for a special offer.']; }
if ($topItems) $ins[] = ['bi-star', 'Best seller: <b>' . e($topItems[0]['item_name']) . '</b>. Mark it as Bestseller and put it at the top of its category.'];
$linkOpens = (int)$now['links'];
if ($opens > 20 && $linkOpens / max(1, $opens) < 0.05) $ins[] = ['bi-whatsapp', 'Almost nobody opens the menu from a shared link. Share it on WhatsApp status, Instagram bio and Google Business Profile.'];

$since = trafficSince($tid);
$pageTitle = 'Menu Report';
$activeNav = 'menu_report';
require __DIR__ . '/_header.php';
if (!planHasFeature($tid, 'analytics')) { echo clientUpgradeCard('analytics'); require __DIR__ . '/_footer.php'; exit; } // plan feature, like Reports
echo reportCss();
$fmt = fn($n) => number_format((float)$n);
?>
<div class="d-flex flex-wrap align-items-center justify-content-between mb-2 gap-2">
  <div><h4 class="mb-0"><i class="bi bi-clipboard-data"></i> Menu Report <span class="text-muted fs-6">· મેનુ રિપોર્ટ</span></h4>
    <div class="small text-muted">How many people open your menu, which QR they scan, where they come from and what they look for.</div></div>
  <a class="btn btn-sm btn-outline-success" href="?<?= e(http_build_query(['period' => $per['key'], 'from' => $per['from'], 'to' => $per['to'], 'export' => 'csv'])) ?>"><i class="bi bi-filetype-csv"></i> Download CSV</a>
</div>

<?= reportFilterBar($per) ?>

<?php if (!$since): ?><div class="alert alert-info small py-2"><i class="bi bi-info-circle"></i> Detailed counting (QR per table, sources, devices, searches) starts now. Menu opens and orders already include older data.</div>
<?php elseif ($since > $per['from']): ?><div class="alert alert-light border small py-2"><i class="bi bi-info-circle"></i> Details (visitors, QR per table, sources, devices) are available from <b><?= e(date('d M Y', strtotime($since))) ?></b>; menu opens and orders go further back.</div><?php endif; ?>

<div class="row g-2 mb-3">
  <?= reportKpi('Menu opens', $now['opens'], $prev['opens'], 'bi-phone', $all, false, 'One per phone per day') ?>
  <?= reportKpi('Table QR scans', $now['qr_table'], $prev['qr_table'], 'bi-grid-3x3-gap', $all) ?>
  <?= reportKpi('Main QR / direct', $now['qr_main'], $prev['qr_main'], 'bi-qr-code-scan', $all) ?>
  <?= reportKpi('From shared links', $now['links'], $prev['links'], 'bi-share', $all, false, 'WhatsApp, Google, Instagram, Facebook, other websites') ?>
  <?= reportKpi('Orders', $now['orders'], $prev['orders'], 'bi-receipt', $all) ?>
  <?= reportKpi('Sales', $now['sales'], $prev['sales'], 'bi-currency-rupee', $all, true) ?>
</div>

<div class="card mb-3"><div class="card-body">
  <div class="rep-h"><i class="bi bi-calendar3"></i> At a glance — every period</div>
  <?= reportMatrix(['Menu opens' => $m['opens'], 'Visitors' => $m['visitors'], 'Page views' => $m['views'], 'Table QR scans' => $m['qr_table'],
      'Main QR / direct opens' => $m['qr_main'], 'From shared links' => $m['links'], 'Menu searches' => $m['searches'], 'Orders' => $m['orders'], '₹ Sales' => $m['sales']]) ?>
  <div class="small text-muted mt-2">Week starts on Monday. Your own visits (logged in) are not counted.</div>
</div></div>

<div class="card mb-3 border-warning"><div class="card-body">
  <div class="rep-h"><i class="bi bi-lightbulb"></i> Tips for you — <?= e($per['label']) ?></div>
  <?php if ($ins): ?><ul class="rep-ins mb-0 ps-3"><?php foreach ($ins as $i): ?><li><i class="bi <?= e($i[0]) ?> text-warning"></i> <?= $i[1] ?></li><?php endforeach; ?></ul>
  <?php else: ?><p class="text-muted small mb-0">Tips appear once guests start opening your menu in this period.</p><?php endif; ?>
</div></div>

<div class="card mb-3"><div class="card-body">
  <div class="rep-h"><i class="bi bi-graph-up"></i> Trend — <?= e($per['label']) ?><?= $monthly ? ' (by month)' : '' ?></div>
  <canvas id="repTrend" height="90"></canvas>
</div></div>

<div class="row g-3 mb-3">
  <div class="col-lg-6"><div class="card h-100"><div class="card-body">
    <div class="rep-h"><i class="bi bi-grid-3x3-gap"></i> Scans per table QR</div>
    <?= reportBarTable(array_map(fn($r) => ['Table ' . e($r['table_no']) . ($r['sec'] !== '' ? ' <span class="text-muted">· ' . e($r['sec']) . '</span>' : ''), (int)$r['scans'], $fmt($r['ords'])], $tables), ['Table', 'Scans', 'Orders'], 'No tables yet — add tables in Tables to get one QR per table.') ?>
    <div class="small text-muted mt-2">Main menu QR scans are in “Where guests come from”.</div>
  </div></div></div>
  <div class="col-lg-6"><div class="card h-100"><div class="card-body">
    <div class="rep-h"><i class="bi bi-signpost-split"></i> Where guests come from</div>
    <?= reportBarTable($src, ['Source', 'Visitors', 'Views']) ?>
    <div class="rep-h mt-3"><i class="bi bi-phone"></i> Devices</div>
    <?= reportBarTable(array_map(fn($r) => [e(ucfirst($r['d'])), (int)$r['u']], $devices), ['Device', 'Visitors']) ?>
  </div></div></div>
</div>

<div class="row g-3 mb-3">
  <div class="col-lg-8"><div class="card h-100"><div class="card-body">
    <div class="rep-h"><i class="bi bi-clock"></i> Busiest hours</div>
    <canvas id="repHours" height="110"></canvas>
  </div></div></div>
  <div class="col-lg-4"><div class="card h-100"><div class="card-body">
    <div class="rep-h"><i class="bi bi-calendar-week"></i> Menu opens by day</div>
    <canvas id="repDow" height="200"></canvas>
  </div></div></div>
</div>

<div class="row g-3 mb-3">
  <div class="col-lg-6"><div class="card h-100"><div class="card-body">
    <div class="rep-h"><i class="bi bi-search"></i> What guests search in your menu</div>
    <?php if ($searches): ?><table class="table table-sm mb-0"><thead><tr><th>Search</th><th class="text-end">Times</th><th class="text-end">Not found</th></tr></thead><tbody>
      <?php foreach ($searches as $r): ?><tr><td><?= e($r['term']) ?></td><td class="text-end"><?= (int)$r['n'] ?></td><td class="text-end<?= $r['z'] ? ' text-danger fw-semibold' : '' ?>"><?= (int)$r['z'] ?></td></tr><?php endforeach; ?>
    </tbody></table>
    <?php else: ?><p class="text-muted small mb-0">No searches in this period yet.</p><?php endif; ?>
  </div></div></div>
  <div class="col-lg-6"><div class="card h-100"><div class="card-body">
    <div class="rep-h"><i class="bi bi-trophy"></i> Best-selling dishes</div>
    <?php if ($topItems): ?><table class="table table-sm mb-0"><thead><tr><th>Dish</th><th class="text-end">Qty</th><th class="text-end">Sales</th></tr></thead><tbody>
      <?php foreach ($topItems as $r): ?><tr><td><?= e($r['item_name']) ?></td><td class="text-end"><?= $fmt($r['q']) ?></td><td class="text-end">₹<?= $fmt($r['s']) ?></td></tr><?php endforeach; ?>
    </tbody></table>
    <?php else: ?><p class="text-muted small mb-0">No orders in this period.</p><?php endif; ?>
  </div></div></div>
</div>

<p class="small text-muted"><i class="bi bi-shield-check"></i> Guests are counted once per day per phone with an anonymous code that changes every day (no cookie, no phone number or IP stored).</p>
<?php
$J = fn($v) => json_encode($v, JSON_UNESCAPED_UNICODE);
$pageScript = '<script>
new Chart(document.getElementById("repTrend"),{type:"line",data:{labels:' . $J($bLabels) . ',datasets:[
 {label:"Menu opens",data:' . $J($sOpen) . ',borderColor:"#e63946",backgroundColor:"rgba(230,57,70,.08)",fill:true,tension:.3,borderWidth:2,pointRadius:' . (count($bKeys) > 40 ? 0 : 2) . '},
 {label:"QR scans + direct",data:' . $J($sQr) . ',borderColor:"#16a34a",borderDash:[5,4],tension:.3,borderWidth:1.5,pointRadius:0},
 {label:"Orders",data:' . $J($sOrd) . ',borderColor:"#2563eb",backgroundColor:"rgba(37,99,235,.6)",type:"bar",barThickness:6}
]},options:{responsive:true,interaction:{mode:"index",intersect:false},plugins:{legend:{position:"bottom"}},scales:{y:{beginAtZero:true,ticks:{precision:0}}}}});
new Chart(document.getElementById("repHours"),{type:"bar",data:{labels:' . $J(array_map(fn($h) => date('ga', mktime($h, 0, 0)), range(0, 23))) . ',datasets:[
 {label:"Menu opens",data:' . $J($hours) . ',backgroundColor:"rgba(230,57,70,.7)"},{label:"Orders",data:' . $J($ordHours) . ',backgroundColor:"rgba(37,99,235,.6)"}]},
 options:{responsive:true,plugins:{legend:{position:"bottom"}},scales:{y:{beginAtZero:true,ticks:{precision:0}}}}});
new Chart(document.getElementById("repDow"),{type:"bar",data:{labels:' . $J($dowNames) . ',datasets:[{label:"Menu opens",data:' . $J($dow) . ',backgroundColor:"rgba(22,163,74,.6)"}]},
 options:{indexAxis:"y",responsive:true,plugins:{legend:{display:false}},scales:{x:{beginAtZero:true,ticks:{precision:0}}}}});
</script>';
require __DIR__ . '/_footer.php';
