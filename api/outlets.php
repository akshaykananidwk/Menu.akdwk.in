<?php
/**
 * Multi-outlet API (v1.20) — one owner, many branches.
 * The HQ account manages its branches; a branch account sees its HQ, incoming stock and royalty.
 *   GET  overview[&from&to]        group, limits, sales per outlet
 *   POST create / link / unlink / link_save
 *   POST switch {id} / back        open a branch panel from HQ (session swap) and come back
 *   POST menu_push {targets[], prices keep|copy, add_new, hide_missing}
 *   GET  prices / POST price_save  outlet-wise price grid
 *   GET  royalty&month / POST royalty_pay
 *   GET  transfers / POST transfer_send / transfer_receive / transfer_cancel
 */
require_once dirname(__DIR__) . '/config/config.php';
header('Content-Type: application/json; charset=utf-8');
requireClient();
$action = $_GET['action'] ?? '';
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($isPost) { csrfCheck(); }

// "Back to HQ" works even if the branch plan changed.
if ($action === 'back') {
    if (!$isPost) jsonError('POST only.', 405);
    $hq = (int)($_SESSION['hq_tenant_id'] ?? 0);
    if (!$hq) jsonError('You are already in your own account.');
    regenerateSession();
    $_SESSION['tenant_id'] = $hq; unset($_SESSION['hq_tenant_id']);
    jsonSuccess('Back to HQ.', ['redirect' => BASE_URL . '/client/outlets.php']);
}

// Inside a branch opened from HQ, act as that branch; HQ powers are checked on the HQ id.
$tid = (int)currentTenantId();
$hq = outletHq($tid);
$isHq = $hq === $tid;
$featureTid = $hq;
if (!planHasFeature($featureTid, 'multi_outlet')) { jsonError('Multi-outlet is not included in your plan. Please upgrade.', 403); }

function oNeedHq(bool $isHq): void { if (!$isHq) jsonError('Only the head office (HQ) account can do this.', 403); }
function oGroupIds(int $hq): array { return array_map('intval', array_column(outletGroup($hq), 'id')); }
function oBranch(int $hq, int $id): array {
    $r = db_one('SELECT t.*, l.royalty_pct, l.royalty_on, l.own_prices, l.label FROM ' . tbl('outlet_links') . ' l JOIN ' . tbl('tenants') . ' t ON t.id = l.child_id WHERE l.child_id = :c AND l.parent_id = :p', [':c' => $id, ':p' => $hq]);
    if (!$r) jsonError('Outlet not found in your group.', 404);
    return $r;
}
function oDate(?string $d, string $def): string { return preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$d) && strtotime($d) ? $d : $def; }

try {
    switch ($action) {

    case 'overview': {
        $to = oDate($_GET['to'] ?? null, date('Y-m-d')); $from = oDate($_GET['from'] ?? null, date('Y-m-d'));
        if ($from > $to) { [$from, $to] = [$to, $from]; }
        $group = outletGroup($hq);
        $ids = array_map('intval', array_column($group, 'id'));
        $sales = $isHq ? outletSales($ids, $from, $to) : [];
        $hqRow = db_one('SELECT id, restaurant_name, slug, city FROM ' . tbl('tenants') . ' WHERE id = :h', [':h' => $hq]);
        $tot = ['orders' => 0, 'sales' => 0.0];
        foreach ($group as &$g) {
            $g['id'] = (int)$g['id']; $g['is_hq'] = $g['id'] === $hq; $g['menu_url'] = publicMenuUrl($g['slug']);
            $g['stats'] = $sales[$g['id']] ?? ['orders' => 0, 'sales' => 0, 'net' => 0];
            $tot['orders'] += $g['stats']['orders']; $tot['sales'] += $g['stats']['sales'];
            if (!$isHq && !$g['is_hq'] && $g['id'] !== $tid) { unset($g['expiry_date']); }
        }
        unset($g);
        $incoming = (int)db_val("SELECT COUNT(*) FROM " . tbl('stock_transfers') . " WHERE to_id = :t AND status = 'sent'", [':t' => $tid]);
        jsonSuccess('', ['is_hq' => $isHq, 'me' => $tid, 'hq' => $hqRow, 'group' => $isHq ? $group : array_values(array_filter($group, fn($g) => $g['is_hq'] || $g['id'] === $tid)),
            'limit' => outletLimit($hq), 'used' => count($group), 'from' => $from, 'to' => $to, 'total' => ['orders' => $tot['orders'], 'sales' => round($tot['sales'], 2)],
            'incoming' => $incoming, 'switched' => !empty($_SESSION['hq_tenant_id']), 'has_inventory' => planHasFeature($tid, 'inventory')]);
    }

    case 'create': {
        if (!$isPost) jsonError('POST only.', 405);
        oNeedHq($isHq);
        if (!empty($_SESSION['hq_tenant_id'])) jsonError('Go back to HQ first.');
        if (count(outletGroup($hq)) >= outletLimit($hq)) jsonError('Your plan allows ' . outletLimit($hq) . ' outlet(s) including HQ. Please upgrade for more branches.');
        $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 150);
        if (mb_strlen($name) < 2) jsonError('Enter the branch name.');
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $pass = (string)($_POST['password'] ?? '');
        $mobile = preg_replace('/\D/', '', (string)($_POST['mobile'] ?? ''));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) jsonError('Invalid e-mail.');
        if ($email !== '' && db_val('SELECT id FROM ' . tbl('tenants') . ' WHERE email = :e', [':e' => $email])) jsonError('This e-mail is already used by another account.');
        if ($mobile !== '' && !preg_match('/^[6-9]\d{9}$/', $mobile)) jsonError('Enter a valid 10-digit mobile or leave it empty.');
        if ($mobile !== '' && db_val('SELECT id FROM ' . tbl('tenants') . ' WHERE mobile = :m', [':m' => $mobile])) jsonError('This mobile is already used by another account.');
        if ($email !== '' && strlen($pass) < 6) jsonError('Manager password must be at least 6 characters.');
        $h = db_one('SELECT * FROM ' . tbl('tenants') . ' WHERE id = :h', [':h' => $hq]);
        $copy = ['plan_id', 'start_date', 'expiry_date', 'ordering_mode', 'template_id', 'language', 'currency', 'cgst', 'sgst', 'service_charge', 'gst_no',
                 'logo', 'primary_color', 'secondary_color', 'font_family', 'show_prices', 'show_images', 'show_veg_marker', 'show_descriptions', 'owner_name'];
        $data = ['restaurant_name' => $name, 'slug' => makeSlug($name . ' ' . trim((string)($_POST['city'] ?? ''))), 'email' => $email ?: null, 'mobile' => $mobile ?: null,
            'password' => password_hash($pass !== '' ? $pass : bin2hex(random_bytes(12)), PASSWORD_DEFAULT), 'city' => mb_substr(trim((string)($_POST['city'] ?? '')), 0, 80) ?: null,
            'onboarded' => 1, 'status' => 'active'];
        foreach ($copy as $c) { if (array_key_exists($c, $h)) $data[$c] = $h[$c]; }
        $cid = (int)db_insert('tenants', $data);
        db_insert('outlet_links', ['child_id' => $cid, 'parent_id' => $hq, 'label' => mb_substr(trim((string)($_POST['label'] ?? '')), 0, 80) ?: null,
            'royalty_pct' => max(0, min(50, (float)($_POST['royalty_pct'] ?? 0))), 'own_prices' => 1]);
        $stat = null;
        if (!empty($_POST['copy_menu'])) { $stat = outletMenuPush($hq, $cid, 'copy', true, false); }
        logActivity('tenant', $hq, 'Created branch ' . $name . ' (#' . $cid . ')');
        jsonSuccess('Branch created' . ($stat ? ' with ' . $stat['added'] . ' dishes' : '') . '.', ['id' => $cid]);
    }

    case 'link': {
        if (!$isPost) jsonError('POST only.', 405);
        oNeedHq($isHq);
        $ident = 'outletlink:' . $hq;
        if (isLoginLocked($ident)) jsonError('Too many wrong tries. Please wait and try again.', 429);
        if (count(outletGroup($hq)) >= outletLimit($hq)) jsonError('Your plan allows ' . outletLimit($hq) . ' outlet(s) including HQ. Please upgrade for more branches.');
        $login = strtolower(trim((string)($_POST['login'] ?? '')));
        $t = $login !== '' ? db_one('SELECT * FROM ' . tbl('tenants') . ' WHERE email = :e OR mobile = :m LIMIT 1', [':e' => $login, ':m' => preg_replace('/\D/', '', $login) ?: '-']) : null;
        if (!$t || !password_verify((string)($_POST['password'] ?? ''), $t['password'])) { recordFailedLogin($ident); jsonError('Wrong login or password of that restaurant.'); }
        clearLoginAttempts($ident);
        $cid = (int)$t['id'];
        if ($cid === $hq) jsonError('That is your own account.');
        if (db_val('SELECT child_id FROM ' . tbl('outlet_links') . ' WHERE child_id = :c', [':c' => $cid])) jsonError('That restaurant already belongs to a group.');
        if (db_val('SELECT child_id FROM ' . tbl('outlet_links') . ' WHERE parent_id = :c LIMIT 1', [':c' => $cid])) jsonError('That restaurant is itself an HQ with branches.');
        db_insert('outlet_links', ['child_id' => $cid, 'parent_id' => $hq, 'royalty_pct' => max(0, min(50, (float)($_POST['royalty_pct'] ?? 0))), 'own_prices' => 1]);
        outletSyncPlan($hq);
        logActivity('tenant', $hq, 'Linked branch ' . $t['restaurant_name'] . ' (#' . $cid . ')');
        jsonSuccess($t['restaurant_name'] . ' is now a branch. It uses your plan from now on.');
    }

    case 'unlink': {
        if (!$isPost) jsonError('POST only.', 405);
        oNeedHq($isHq);
        $b = oBranch($hq, (int)($_POST['id'] ?? 0));
        db_query('DELETE FROM ' . tbl('outlet_links') . ' WHERE child_id = :c AND parent_id = :p', [':c' => $b['id'], ':p' => $hq]);
        logActivity('tenant', $hq, 'Removed branch #' . $b['id']);
        jsonSuccess($b['restaurant_name'] . ' removed from the group. Its account and data are kept.');
    }

    case 'link_save': {
        if (!$isPost) jsonError('POST only.', 405);
        oNeedHq($isHq);
        $b = oBranch($hq, (int)($_POST['id'] ?? 0));
        db_update('outlet_links', ['label' => mb_substr(trim((string)($_POST['label'] ?? '')), 0, 80) ?: null, 'royalty_pct' => max(0, min(50, round((float)($_POST['royalty_pct'] ?? 0), 2))),
            'royalty_on' => ($_POST['royalty_on'] ?? '') === 'gross' ? 'gross' : 'net', 'own_prices' => !empty($_POST['own_prices']) ? 1 : 0], ['child_id' => $b['id']]);
        jsonSuccess('Saved.');
    }

    case 'switch': {
        if (!$isPost) jsonError('POST only.', 405);
        oNeedHq($isHq);
        if (!empty($_SESSION['impersonated_by'])) jsonError('Not available while the admin is viewing this account.');
        $b = oBranch($hq, (int)($_POST['id'] ?? 0));
        regenerateSession();
        $_SESSION['hq_tenant_id'] = $hq; $_SESSION['tenant_id'] = (int)$b['id'];
        logActivity('tenant', $hq, 'Opened branch panel #' . $b['id']);
        jsonSuccess('Opening ' . $b['restaurant_name'] . '…', ['redirect' => BASE_URL . '/client/index.php']);
    }

    case 'menu_push': {
        if (!$isPost) jsonError('POST only.', 405);
        oNeedHq($isHq);
        $targets = array_map('intval', (array)json_decode((string)($_POST['targets'] ?? '[]'), true));
        if (!$targets) jsonError('Choose at least one branch.');
        $prices = ($_POST['prices'] ?? '') === 'copy' ? 'copy' : 'keep';
        $out = [];
        foreach ($targets as $cid) {
            $b = oBranch($hq, $cid);
            $s = outletMenuPush($hq, $cid, $prices, !empty($_POST['add_new']), !empty($_POST['hide_missing']));
            $out[] = $b['restaurant_name'] . ': +' . $s['added'] . ' new, ' . $s['updated'] . ' updated' . ($s['hidden'] ? ', ' . $s['hidden'] . ' hidden' : '');
        }
        if (function_exists('clearMenuCache')) { foreach ($targets as $cid) clearMenuCache($cid); }
        logActivity('tenant', $hq, 'Central menu pushed to ' . count($targets) . ' branch(es)');
        jsonSuccess('Menu sent. ' . implode(' · ', $out), ['result' => $out]);
    }

    case 'prices': {
        oNeedHq($isHq);
        $group = outletGroup($hq);
        $items = db_all('SELECT i.id, i.name, i.price, c.name cat FROM ' . tbl('items') . ' i LEFT JOIN ' . tbl('categories') . ' c ON c.id = i.category_id WHERE i.tenant_id = :t AND i.status = 1 ORDER BY c.sort_order, c.name, i.sort_order, i.name', [':t' => $hq]);
        $grid = [];
        foreach ($group as $g) {
            if ((int)$g['id'] === $hq) continue;
            foreach (db_all('SELECT name, price, is_available FROM ' . tbl('items') . ' WHERE tenant_id = :t AND status = 1', [':t' => $g['id']]) as $i) { $grid[(int)$g['id']][mb_strtolower(trim($i['name']))] = (float)$i['price']; }
        }
        $outlets = array_values(array_map(fn($g) => ['id' => (int)$g['id'], 'name' => $g['restaurant_name']], array_filter($group, fn($g) => (int)$g['id'] !== $hq)));
        foreach ($items as &$it) { $it['prices'] = []; foreach ($outlets as $o) { $it['prices'][$o['id']] = $grid[$o['id']][mb_strtolower(trim($it['name']))] ?? null; } } unset($it);
        jsonSuccess('', ['outlets' => $outlets, 'items' => $items]);
    }
    case 'price_save': {
        if (!$isPost) jsonError('POST only.', 405);
        oNeedHq($isHq);
        $changes = (array)json_decode((string)($_POST['changes'] ?? '[]'), true);
        $n = 0; $missing = 0;
        $valid = oGroupIds($hq);
        foreach (array_slice($changes, 0, 2000) as $c) {
            $cid = (int)($c['outlet'] ?? 0); $price = round((float)($c['price'] ?? -1), 2); $name = trim((string)($c['name'] ?? ''));
            if ($price < 0 || $price > 1000000 || $name === '') continue;
            if ($cid === $hq) { $n += db_query('UPDATE ' . tbl('items') . ' SET price = :p WHERE tenant_id = :t AND LOWER(TRIM(name)) = :n AND status = 1', [':p' => $price, ':t' => $hq, ':n' => mb_strtolower($name)])->rowCount(); continue; }
            if (!in_array($cid, $valid, true)) continue;
            $r = db_query('UPDATE ' . tbl('items') . ' SET price = :p WHERE tenant_id = :t AND LOWER(TRIM(name)) = :n AND status = 1', [':p' => $price, ':t' => $cid, ':n' => mb_strtolower($name)])->rowCount();
            if ($r) $n++; else $missing++;
        }
        jsonSuccess('Prices saved (' . $n . ')' . ($missing ? ' — ' . $missing . ' dish(es) are not on that branch menu yet; send the menu first.' : '.'));
    }

    case 'royalty': {
        $m = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string)($_GET['month'] ?? '')) ? $_GET['month'] : date('Y-m');
        $a = $m . '-01'; $b = date('Y-m-t', strtotime($a));
        $links = $isHq ? db_all('SELECT l.*, t.restaurant_name FROM ' . tbl('outlet_links') . ' l JOIN ' . tbl('tenants') . ' t ON t.id = l.child_id WHERE l.parent_id = :p ORDER BY t.restaurant_name', [':p' => $hq])
                       : db_all('SELECT l.*, t.restaurant_name FROM ' . tbl('outlet_links') . ' l JOIN ' . tbl('tenants') . ' t ON t.id = l.child_id WHERE l.child_id = :c', [':c' => $tid]);
        $sales = outletSales(array_map(fn($l) => (int)$l['child_id'], $links), $a, $b);
        $rows = [];
        foreach ($links as $l) {
            $cid = (int)$l['child_id']; $s = $sales[$cid] ?? ['orders' => 0, 'sales' => 0, 'net' => 0];
            $base = $l['royalty_on'] === 'gross' ? $s['sales'] : $s['net'];
            $amt = round($base * (float)$l['royalty_pct'] / 100, 2);
            $paid = db_one('SELECT paid_amount, paid_on, note FROM ' . tbl('royalty_payments') . ' WHERE child_id = :c AND month = :m', [':c' => $cid, ':m' => $m]);
            $rows[] = ['child_id' => $cid, 'name' => $l['restaurant_name'], 'orders' => $s['orders'], 'base' => $base, 'royalty_on' => $l['royalty_on'], 'pct' => (float)$l['royalty_pct'],
                       'amount' => $amt, 'paid' => $paid ? (float)$paid['paid_amount'] : 0, 'paid_on' => $paid['paid_on'] ?? null, 'due' => round($amt - ($paid ? (float)$paid['paid_amount'] : 0), 2)];
        }
        if (($_GET['format'] ?? '') === 'csv') {
            csvDownload('royalty-' . $m . '.csv', ['Outlet', 'Orders', 'Sales base', 'On', 'Royalty %', 'Royalty', 'Paid', 'Paid on', 'Due'],
                array_map(fn($r) => [$r['name'], $r['orders'], $r['base'], $r['royalty_on'], $r['pct'], $r['amount'], $r['paid'], $r['paid_on'], $r['due']], $rows));
        }
        jsonSuccess('', ['month' => $m, 'rows' => $rows, 'is_hq' => $isHq]);
    }
    case 'royalty_pay': {
        if (!$isPost) jsonError('POST only.', 405);
        oNeedHq($isHq);
        $b = oBranch($hq, (int)($_POST['id'] ?? 0));
        $m = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string)($_POST['month'] ?? '')) ? $_POST['month'] : jsonError('Invalid month.');
        $amt = round((float)($_POST['amount'] ?? 0), 2);
        if ($amt < 0) jsonError('Invalid amount.');
        $s = outletSales([(int)$b['id']], $m . '-01', date('Y-m-t', strtotime($m . '-01')))[(int)$b['id']] ?? ['sales' => 0, 'net' => 0];
        $base = $b['royalty_on'] === 'gross' ? $s['sales'] : $s['net'];
        db_query('INSERT INTO ' . tbl('royalty_payments') . ' (parent_id, child_id, month, sales, pct, amount, paid_amount, paid_on, note) VALUES (:p, :c, :m, :s, :pc, :a, :pa, :d, :n)
                  ON DUPLICATE KEY UPDATE sales = VALUES(sales), pct = VALUES(pct), amount = VALUES(amount), paid_amount = VALUES(paid_amount), paid_on = VALUES(paid_on), note = VALUES(note)',
            [':p' => $hq, ':c' => $b['id'], ':m' => $m, ':s' => $base, ':pc' => $b['royalty_pct'], ':a' => round($base * (float)$b['royalty_pct'] / 100, 2), ':pa' => $amt,
             ':d' => $amt > 0 ? date('Y-m-d') : null, ':n' => mb_substr(trim((string)($_POST['note'] ?? '')), 0, 255) ?: null]);
        jsonSuccess('Royalty payment saved.');
    }

    case 'transfers': {
        $ids = oGroupIds($hq);
        $names = array_column(outletGroup($hq), 'restaurant_name', 'id');
        $rows = db_all('SELECT * FROM ' . tbl('stock_transfers') . ' WHERE group_id = :g AND (from_id = :t OR to_id = :t2' . ($isHq ? ' OR 1 = 1' : '') . ') ORDER BY id DESC LIMIT 100', [':g' => $hq, ':t' => $tid, ':t2' => $tid]);
        foreach ($rows as &$r) {
            $r['from_name'] = $names[$r['from_id']] ?? ('#' . $r['from_id']); $r['to_name'] = $names[$r['to_id']] ?? ('#' . $r['to_id']);
            $r['lines'] = db_all('SELECT name, unit, qty, cost, recv_qty FROM ' . tbl('stock_transfer_lines') . ' WHERE transfer_id = :i', [':i' => $r['id']]);
            $r['can_receive'] = $r['status'] === 'sent' && (int)$r['to_id'] === $tid;
            $r['can_cancel'] = $r['status'] === 'sent' && (int)$r['from_id'] === $tid;
        }
        unset($r);
        $mats = [];
        try { $mats = db_all('SELECT id, name, unit, stock, cost_per_unit FROM ' . tbl('inv_materials') . ' WHERE tenant_id = :t ORDER BY name', [':t' => $tid]); } catch (Throwable $e) { }
        $dest = array_values(array_map(fn($id) => ['id' => $id, 'name' => $names[$id] ?? ''], array_filter($ids, fn($id) => $id !== $tid)));
        jsonSuccess('', ['rows' => $rows, 'materials' => $mats, 'destinations' => $dest]);
    }
    case 'transfer_send': {
        if (!$isPost) jsonError('POST only.', 405);
        if (!planHasFeature($tid, 'inventory')) jsonError('Inventory must be on to send stock.', 403);
        $to = (int)($_POST['to_id'] ?? 0);
        if ($to === $tid || !in_array($to, oGroupIds($hq), true)) jsonError('Choose an outlet of your group.');
        $lines = (array)json_decode((string)($_POST['lines'] ?? '[]'), true);
        $clean = [];
        foreach (array_slice($lines, 0, 100) as $l) {
            $q = round((float)($l['qty'] ?? 0), 3); if ($q <= 0) continue;
            $m = db_one('SELECT * FROM ' . tbl('inv_materials') . ' WHERE id = :i AND tenant_id = :t', [':i' => (int)($l['material_id'] ?? 0), ':t' => $tid]);
            if (!$m) jsonError('Material not found.');
            if ((float)$m['stock'] + 0.0005 < $q) jsonError($m['name'] . ': only ' . rtrim(rtrim(number_format((float)$m['stock'], 3, '.', ''), '0'), '.') . ' ' . $m['unit'] . ' in stock.');
            $clean[] = [$m, $q];
        }
        if (!$clean) jsonError('Add at least one material with quantity.');
        $value = 0.0;
        foreach ($clean as [$m, $q]) $value += $q * (float)$m['cost_per_unit'];
        $id = (int)db_insert('stock_transfers', ['group_id' => $hq, 'from_id' => $tid, 'to_id' => $to, 'status' => 'sent', 'value' => round($value, 2), 'note' => mb_substr(trim((string)($_POST['note'] ?? '')), 0, 255) ?: null]);
        $mids = [];
        foreach ($clean as [$m, $q]) {
            db_insert('stock_transfer_lines', ['transfer_id' => $id, 'material_id' => $m['id'], 'name' => $m['name'], 'unit' => $m['unit'], 'qty' => $q, 'cost' => $m['cost_per_unit']]);
            db_query('UPDATE ' . tbl('inv_materials') . ' SET stock = stock - :q WHERE id = :i', [':q' => $q, ':i' => $m['id']]);
            db_insert('inv_transactions', ['tenant_id' => $tid, 'material_id' => $m['id'], 'type' => 'adjust', 'qty' => -$q, 'cost' => round($q * (float)$m['cost_per_unit'], 2), 'ref_type' => 'transfer', 'ref_id' => $id, 'note' => 'Sent to outlet #' . $to]);
            $mids[] = (int)$m['id'];
        }
        invAfterStockChange($tid, $mids);
        jsonSuccess('Stock sent (transfer #' . $id . ', value ' . money($value) . '). The outlet must confirm receipt.', ['id' => $id]);
    }
    case 'transfer_receive': {
        if (!$isPost) jsonError('POST only.', 405);
        $t = db_one("SELECT * FROM " . tbl('stock_transfers') . " WHERE id = :i AND to_id = :t AND status = 'sent'", [':i' => (int)($_POST['id'] ?? 0), ':t' => $tid]);
        if (!$t) jsonError('Transfer not found or already received.', 404);
        if (!planHasFeature($tid, 'inventory')) jsonError('Turn on Inventory in your plan to receive stock.', 403);
        $recv = (array)json_decode((string)($_POST['recv'] ?? '{}'), true);
        $mids = [];
        foreach (db_all('SELECT * FROM ' . tbl('stock_transfer_lines') . ' WHERE transfer_id = :i', [':i' => $t['id']]) as $l) {
            $q = isset($recv[$l['id']]) ? max(0, round((float)$recv[$l['id']], 3)) : (float)$l['qty'];
            $mid = (int)db_val('SELECT id FROM ' . tbl('inv_materials') . ' WHERE tenant_id = :t AND LOWER(TRIM(name)) = :n AND unit = :u', [':t' => $tid, ':n' => mb_strtolower(trim($l['name'])), ':u' => $l['unit']]);
            if (!$mid) { $mid = (int)db_insert('inv_materials', ['tenant_id' => $tid, 'name' => $l['name'], 'unit' => $l['unit'], 'stock' => 0, 'min_stock' => 0, 'cost_per_unit' => $l['cost']]); }
            db_query('UPDATE ' . tbl('inv_materials') . ' SET stock = stock + :q WHERE id = :i', [':q' => $q, ':i' => $mid]);
            db_insert('inv_transactions', ['tenant_id' => $tid, 'material_id' => $mid, 'type' => 'adjust', 'qty' => $q, 'cost' => round($q * (float)$l['cost'], 2), 'ref_type' => 'transfer', 'ref_id' => $t['id'], 'note' => 'Received from outlet #' . $t['from_id']]);
            db_update('stock_transfer_lines', ['recv_qty' => $q], ['id' => $l['id']]);
            $mids[] = $mid;
        }
        db_update('stock_transfers', ['status' => 'received', 'received_at' => date('Y-m-d H:i:s')], ['id' => $t['id']]);
        invAfterStockChange($tid, $mids);
        jsonSuccess('Stock received and added to your inventory.');
    }
    case 'transfer_cancel': {
        if (!$isPost) jsonError('POST only.', 405);
        $t = db_one("SELECT * FROM " . tbl('stock_transfers') . " WHERE id = :i AND from_id = :t AND status = 'sent'", [':i' => (int)($_POST['id'] ?? 0), ':t' => $tid]);
        if (!$t) jsonError('Transfer not found or already received.', 404);
        $mids = [];
        foreach (db_all('SELECT * FROM ' . tbl('stock_transfer_lines') . ' WHERE transfer_id = :i', [':i' => $t['id']]) as $l) {
            db_query('UPDATE ' . tbl('inv_materials') . ' SET stock = stock + :q WHERE id = :i AND tenant_id = :t', [':q' => $l['qty'], ':i' => $l['material_id'], ':t' => $tid]);
            db_insert('inv_transactions', ['tenant_id' => $tid, 'material_id' => $l['material_id'], 'type' => 'adjust', 'qty' => $l['qty'], 'ref_type' => 'transfer', 'ref_id' => $t['id'], 'note' => 'Transfer cancelled']);
            $mids[] = (int)$l['material_id'];
        }
        db_update('stock_transfers', ['status' => 'cancelled'], ['id' => $t['id']]);
        invAfterStockChange($tid, $mids);
        jsonSuccess('Transfer cancelled. Stock returned.');
    }

    default: jsonError('Unknown action.', 404);
    }
} catch (Throwable $e) {
    error_log('api/outlets.php: ' . $e->getMessage());
    jsonError('Server error. Please try again.', 500);
}
