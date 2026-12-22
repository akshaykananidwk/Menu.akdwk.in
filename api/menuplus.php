<?php
/**
 * Menu Boost API (restaurant owner) — v1.19: combos, upsell, happy hours,
 * dish info (calories / allergens / spice / video), dish reviews, languages.
 *   GET  boot                        everything for the page
 *   GET  translations&lang=          categories + dishes with their translation
 *   POST combo_save, combo_delete, upsell_save, upsell_settings,
 *        hh_save, hh_delete, extras_save, video_upload,
 *        review_toggle, review_settings, langs_save, tr_save, tr_ai
 */
require_once dirname(__DIR__) . '/config/config.php';
header('Content-Type: application/json; charset=utf-8');
requireClient();
$tid = (int)currentTenantId();
$action = $_GET['action'] ?? '';

function mpNeed(int $tid, string $f, string $label): void {
    if (!planHasFeature($tid, $f)) { jsonError($label . ' is not included in your plan. Please upgrade.', 403); }
}
/** Keep only ids of this restaurant's dishes / categories. */
function mpIds(int $tid, $ids, string $table = 'items'): array {
    $ids = array_values(array_unique(array_filter(array_map('intval', is_array($ids) ? $ids : explode(',', (string)$ids)))));
    if (!$ids) return [];
    return array_map('intval', array_column(db_all('SELECT id FROM ' . tbl($table) . ' WHERE tenant_id = :t AND id IN (' . implode(',', $ids) . ')', [':t' => $tid]), 'id'));
}

try {
    if ($action === 'boot') {
        $items = db_all('SELECT i.id, i.name, i.price, i.discount_price, i.is_veg, i.category_id, c.name cat FROM ' . tbl('items') . ' i
                         LEFT JOIN ' . tbl('categories') . ' c ON c.id = i.category_id WHERE i.tenant_id = :t AND i.status = 1 ORDER BY c.sort_order, i.sort_order, i.id', [':t' => $tid]);
        $combos = db_all('SELECT * FROM ' . tbl('combos') . ' WHERE tenant_id = :t ORDER BY sort_order, id', [':t' => $tid]);
        foreach ($combos as &$c) {
            $c['slots'] = array_map(fn($s) => ['title' => $s['title'], 'item_ids' => array_map('intval', array_filter(explode(',', $s['item_ids'])))],
                db_all('SELECT * FROM ' . tbl('combo_slots') . ' WHERE combo_id = :c ORDER BY sort_order, id', [':c' => $c['id']]));
            $c['image_url'] = $c['image'] ? mediaUrl($c['image']) : '';
        }
        unset($c);
        $up = [];
        foreach (db_all('SELECT item_id, suggest_id FROM ' . tbl('item_upsells') . ' WHERE tenant_id = :t', [':t' => $tid]) as $u) { $up[(int)$u['item_id']][] = (int)$u['suggest_id']; }
        $ex = [];
        foreach (db_all('SELECT * FROM ' . tbl('item_extras') . ' WHERE tenant_id = :t', [':t' => $tid]) as $e) { $ex[(int)$e['item_id']] = $e; }
        $reviews = db_all('SELECT r.*, i.name item_name FROM ' . tbl('item_reviews') . ' r LEFT JOIN ' . tbl('items') . ' i ON i.id = r.item_id WHERE r.tenant_id = :t ORDER BY r.id DESC LIMIT 300', [':t' => $tid]);
        $stats = db_all('SELECT r.item_id, i.name, ROUND(AVG(r.rating),1) avg, COUNT(*) n FROM ' . tbl('item_reviews') . ' r JOIN ' . tbl('items') . ' i ON i.id = r.item_id
                         WHERE r.tenant_id = :t GROUP BY r.item_id, i.name ORDER BY avg DESC, n DESC', [':t' => $tid]);
        $sel = array_values(array_filter(array_map('trim', explode(',', (string)tset($tid, 'menu_langs', '')))));
        jsonSuccess('', [
            'items' => $items, 'categories' => db_all('SELECT id, name FROM ' . tbl('categories') . ' WHERE tenant_id = :t AND status = 1 ORDER BY sort_order, id', [':t' => $tid]),
            'combos' => $combos, 'upsell' => $up, 'hh' => db_all('SELECT * FROM ' . tbl('happy_hours') . ' WHERE tenant_id = :t ORDER BY id', [':t' => $tid]),
            'hh_now' => happyHourBanner($tid), 'extras' => $ex, 'reviews' => $reviews, 'review_stats' => $stats,
            'langs' => menuExtraLangs(), 'langs_on' => $sel, 'multi_language' => planHasFeature($tid, 'multi_language'),
            'ai' => trim((string)getSetting('gemini_api_key', '')) !== '',
            'settings' => ['upsell_auto' => tset($tid, 'upsell_auto', '1') === '1', 'rv_auto_show' => tset($tid, 'rv_auto_show', '1') === '1',
                           'rv_min_count' => (int)tset($tid, 'rv_min_count', '1')],
            'features' => array_combine($fs = ['combos', 'upsell', 'happy_hours', 'dish_info', 'item_reviews', 'smart_search', 'my_orders'], array_map(fn($f) => planHasFeature($tid, $f), $fs)),
        ]);
    }

    if ($action === 'translations') {
        $lang = (string)($_GET['lang'] ?? '');
        if (!isset(menuExtraLangs()[$lang])) { jsonError('Choose a language.'); }
        $tr = [];
        foreach (db_all('SELECT kind, ref_id, name, description FROM ' . tbl('menu_translations') . ' WHERE tenant_id = :t AND lang = :l', [':t' => $tid, ':l' => $lang]) as $r) { $tr[$r['kind'] . $r['ref_id']] = $r; }
        $rows = [];
        foreach (db_all('SELECT id, name FROM ' . tbl('categories') . ' WHERE tenant_id = :t AND status = 1 ORDER BY sort_order, id', [':t' => $tid]) as $c) {
            $rows[] = ['kind' => 'cat', 'ref_id' => (int)$c['id'], 'en' => $c['name'], 'en_desc' => '', 'name' => $tr['cat' . $c['id']]['name'] ?? '', 'description' => ''];
        }
        foreach (db_all('SELECT id, name, description FROM ' . tbl('items') . ' WHERE tenant_id = :t AND status = 1 ORDER BY category_id, sort_order, id', [':t' => $tid]) as $i) {
            $rows[] = ['kind' => 'item', 'ref_id' => (int)$i['id'], 'en' => $i['name'], 'en_desc' => (string)$i['description'],
                       'name' => $tr['item' . $i['id']]['name'] ?? '', 'description' => $tr['item' . $i['id']]['description'] ?? ''];
        }
        jsonSuccess('', ['rows' => $rows]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { jsonError('POST required.', 405); }
    csrfCheck();
    $b = $_POST;
    $raw = file_get_contents('php://input');
    if (isset($_POST['json'])) { $b = array_merge($b, (array)json_decode((string)$_POST['json'], true)); }

    // ---------------------------------------------------------------- combos
    if ($action === 'combo_save') {
        mpNeed($tid, 'combos', 'Combos');
        $id = (int)($b['id'] ?? 0);
        $name = mb_substr(trim((string)($b['name'] ?? '')), 0, 120);
        if ($name === '') { jsonError('Give the combo a name.'); }
        $price = round(max(0, (float)($b['price'] ?? 0)), 2);
        if ($price <= 0) { jsonError('Enter the combo price.'); }
        $slots = [];
        foreach ((array)($b['slots'] ?? []) as $s) {
            $ids = mpIds($tid, $s['item_ids'] ?? []);
            $title = mb_substr(trim((string)($s['title'] ?? '')), 0, 120);
            if ($ids && $title !== '') { $slots[] = ['title' => $title, 'ids' => $ids]; }
        }
        if (!$slots) { jsonError('Add at least one choice, e.g. "Choose a burger" with the dishes allowed.'); }
        $row = ['name' => $name, 'description' => mb_substr(trim((string)($b['description'] ?? '')), 0, 255) ?: null, 'price' => $price,
                'sort_order' => (int)($b['sort_order'] ?? 0), 'status' => !empty($b['status']) ? 1 : 0];
        if (!empty($_FILES['image']['name'])) { $img = uploadImage($_FILES['image'], 'items'); if ($img) { $row['image'] = $img; } }
        if ($id) {
            if (!db_val('SELECT id FROM ' . tbl('combos') . ' WHERE id = :i AND tenant_id = :t', [':i' => $id, ':t' => $tid])) { jsonError('Not found.', 404); }
            db_update('combos', $row, ['id' => $id]);
            db_query('DELETE FROM ' . tbl('combo_slots') . ' WHERE combo_id = :c', [':c' => $id]);
        } else { $id = (int)db_insert('combos', $row + ['tenant_id' => $tid]); }
        foreach ($slots as $k => $s) { db_insert('combo_slots', ['combo_id' => $id, 'title' => $s['title'], 'item_ids' => implode(',', $s['ids']), 'sort_order' => $k]); }
        jsonSuccess('Combo saved.', ['id' => $id]);
    }
    if ($action === 'combo_delete') {
        $id = (int)($b['id'] ?? 0);
        if (db_val('SELECT id FROM ' . tbl('combos') . ' WHERE id = :i AND tenant_id = :t', [':i' => $id, ':t' => $tid])) {
            db_query('DELETE FROM ' . tbl('combo_slots') . ' WHERE combo_id = :c', [':c' => $id]);
            db_query('DELETE FROM ' . tbl('combos') . ' WHERE id = :i', [':i' => $id]);
        }
        jsonSuccess('Deleted.');
    }

    // ---------------------------------------------------------------- upsell
    if ($action === 'upsell_save') {
        mpNeed($tid, 'upsell', 'Upsell suggestions');
        $item = mpIds($tid, [(int)($b['item_id'] ?? 0)]);
        if (!$item) { jsonError('Choose a dish.'); }
        db_query('DELETE FROM ' . tbl('item_upsells') . ' WHERE tenant_id = :t AND item_id = :i', [':t' => $tid, ':i' => $item[0]]);
        foreach (array_slice(array_diff(mpIds($tid, $b['suggest_ids'] ?? []), $item), 0, 4) as $sid) {
            db_insert('item_upsells', ['tenant_id' => $tid, 'item_id' => $item[0], 'suggest_id' => $sid]);
        }
        jsonSuccess('Saved.');
    }
    if ($action === 'upsell_settings') {
        tsetSave($tid, 'upsell_auto', !empty($b['upsell_auto']) ? '1' : '0');
        jsonSuccess('Saved.');
    }

    // ---------------------------------------------------------------- happy hours
    if ($action === 'hh_save') {
        mpNeed($tid, 'happy_hours', 'Happy hours');
        $id = (int)($b['id'] ?? 0);
        $days = array_values(array_intersect(array_map('strval', (array)($b['days'] ?? [])), ['0', '1', '2', '3', '4', '5', '6']));
        if (!$days) { jsonError('Choose the days.'); }
        $st = (string)($b['start_time'] ?? ''); $en = (string)($b['end_time'] ?? '');
        if (!preg_match('/^\d{2}:\d{2}$/', $st) || !preg_match('/^\d{2}:\d{2}$/', $en) || $st === $en) { jsonError('Enter the start and end time.'); }
        $type = ($b['type'] ?? 'percent') === 'flat' ? 'flat' : 'percent';
        $val = round(max(0, (float)($b['value'] ?? 0)), 2);
        if ($val <= 0 || ($type === 'percent' && $val > 90)) { jsonError('Enter the discount (1–90%).'); }
        $scope = in_array($b['scope'] ?? 'all', ['all', 'cats', 'items'], true) ? $b['scope'] : 'all';
        $ids = $scope === 'cats' ? mpIds($tid, $b['ref_ids'] ?? [], 'categories') : ($scope === 'items' ? mpIds($tid, $b['ref_ids'] ?? []) : []);
        if ($scope !== 'all' && !$ids) { jsonError('Choose the ' . ($scope === 'cats' ? 'categories' : 'dishes') . '.'); }
        $row = ['name' => mb_substr(trim((string)($b['name'] ?? '')), 0, 120) ?: 'Happy Hours', 'days' => implode(',', $days),
                'start_time' => $st . ':00', 'end_time' => $en . ':00', 'type' => $type, 'value' => $val, 'scope' => $scope,
                'ref_ids' => $ids ? implode(',', $ids) : null, 'status' => !empty($b['status']) ? 1 : 0];
        if ($id) {
            if (!db_val('SELECT id FROM ' . tbl('happy_hours') . ' WHERE id = :i AND tenant_id = :t', [':i' => $id, ':t' => $tid])) { jsonError('Not found.', 404); }
            db_update('happy_hours', $row, ['id' => $id]);
        } else { db_insert('happy_hours', $row + ['tenant_id' => $tid]); }
        jsonSuccess('Happy hours saved.');
    }
    if ($action === 'hh_delete') {
        db_query('DELETE FROM ' . tbl('happy_hours') . ' WHERE id = :i AND tenant_id = :t', [':i' => (int)($b['id'] ?? 0), ':t' => $tid]);
        jsonSuccess('Deleted.');
    }

    // ---------------------------------------------------------------- dish info
    if ($action === 'extras_save') {
        mpNeed($tid, 'dish_info', 'Dish info');
        $ok = array_flip(mpIds($tid, array_map(fn($r) => (int)($r['item_id'] ?? 0), (array)($b['rows'] ?? []))));
        $n = 0;
        foreach ((array)($b['rows'] ?? []) as $r) {
            $iid = (int)($r['item_id'] ?? 0);
            if (!isset($ok[$iid])) continue;
            $video = trim((string)($r['video_url'] ?? ''));
            if ($video !== '' && !preg_match('~^(https?://|/uploads/videos/)~i', $video)) { $video = ''; }
            $data = ['calories' => ($r['calories'] ?? '') === '' ? null : max(0, min(5000, (int)$r['calories'])),
                     'allergens' => mb_substr(implode(', ', array_filter(array_map('trim', explode(',', (string)($r['allergens'] ?? ''))))), 0, 255) ?: null,
                     'video_url' => mb_substr($video, 0, 255) ?: null, 'spice_choice' => !empty($r['spice_choice']) ? 1 : 0,
                     'serves' => mb_substr(trim((string)($r['serves'] ?? '')), 0, 40) ?: null];
            if (db_val('SELECT item_id FROM ' . tbl('item_extras') . ' WHERE item_id = :i', [':i' => $iid])) { db_update('item_extras', $data, ['item_id' => $iid]); }
            else { db_insert('item_extras', $data + ['item_id' => $iid, 'tenant_id' => $tid]); }
            $n++;
        }
        jsonSuccess($n . ' dish(es) saved.');
    }
    if ($action === 'video_upload') {
        mpNeed($tid, 'dish_info', 'Dish info');
        $iid = mpIds($tid, [(int)($b['item_id'] ?? 0)]);
        if (!$iid) { jsonError('Choose a dish.'); }
        $f = $_FILES['video'] ?? null;
        if (!$f || $f['error'] !== UPLOAD_ERR_OK) { jsonError('Upload failed. The video must be under ' . ini_get('upload_max_filesize') . '.'); }
        if ($f['size'] > 20 * 1024 * 1024) { jsonError('Please keep the video under 20 MB (10–20 seconds is perfect).'); }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
        $ext = ['video/mp4' => 'mp4', 'video/webm' => 'webm', 'video/quicktime' => 'mov'][$mime] ?? null;
        if (!$ext) { jsonError('Use an MP4 or WebM video.'); }
        $dir = ROOT_PATH . '/uploads/videos';
        if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
        $name = 't' . $tid . '_' . $iid[0] . '_' . bin2hex(random_bytes(5)) . '.' . $ext;
        if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) { jsonError('Could not save the video.'); }
        $url = '/uploads/videos/' . $name;
        if (db_val('SELECT item_id FROM ' . tbl('item_extras') . ' WHERE item_id = :i', [':i' => $iid[0]])) { db_update('item_extras', ['video_url' => $url], ['item_id' => $iid[0]]); }
        else { db_insert('item_extras', ['item_id' => $iid[0], 'tenant_id' => $tid, 'video_url' => $url]); }
        jsonSuccess('Video uploaded.', ['url' => $url]);
    }

    // ---------------------------------------------------------------- reviews
    if ($action === 'review_toggle') {
        db_query('UPDATE ' . tbl('item_reviews') . ' SET is_visible = :v WHERE id = :i AND tenant_id = :t', [':v' => !empty($b['visible']) ? 1 : 0, ':i' => (int)($b['id'] ?? 0), ':t' => $tid]);
        jsonSuccess('Saved.');
    }
    if ($action === 'review_settings') {
        tsetSave($tid, 'rv_auto_show', !empty($b['rv_auto_show']) ? '1' : '0');
        tsetSave($tid, 'rv_min_count', (string)max(1, min(20, (int)($b['rv_min_count'] ?? 1))));
        jsonSuccess('Saved.');
    }

    // ---------------------------------------------------------------- languages
    if ($action === 'langs_save') {
        mpNeed($tid, 'multi_language', 'Multi-language menu');
        $sel = array_values(array_intersect((array)($b['langs'] ?? []), array_keys(menuExtraLangs())));
        tsetSave($tid, 'menu_langs', implode(',', $sel));
        jsonSuccess('Languages saved.');
    }
    if ($action === 'tr_save') {
        mpNeed($tid, 'multi_language', 'Multi-language menu');
        $lang = (string)($b['lang'] ?? '');
        if (!isset(menuExtraLangs()[$lang])) { jsonError('Choose a language.'); }
        $n = mpSaveTranslations($tid, $lang, (array)($b['rows'] ?? []));
        jsonSuccess($n . ' saved.');
    }
    if ($action === 'tr_ai') {
        mpNeed($tid, 'multi_language', 'Multi-language menu');
        $lang = (string)($b['lang'] ?? '');
        $langs = function_exists('menuLangAiNames') ? menuLangAiNames() : ['hi' => 'Hindi (Devanagari script)', 'mr' => 'Marathi (Devanagari script)', 'ta' => 'Tamil (Tamil script)'];
        if (!isset($langs[$lang])) { jsonError('Choose a language.'); }
        if (!trim((string)getSetting('gemini_api_key', ''))) { jsonError('AI is not set up yet. You can type the translations yourself.', 503); }
        // Only what is still missing, 40 at a time.
        $have = [];
        foreach (db_all('SELECT kind, ref_id FROM ' . tbl('menu_translations') . " WHERE tenant_id = :t AND lang = :l AND name IS NOT NULL AND name <> ''", [':t' => $tid, ':l' => $lang]) as $r) { $have[$r['kind'] . $r['ref_id']] = 1; }
        $todo = [];
        foreach (db_all('SELECT id, name FROM ' . tbl('categories') . ' WHERE tenant_id = :t AND status = 1', [':t' => $tid]) as $c) { if (!isset($have['cat' . $c['id']])) $todo[] = ['k' => 'cat' . $c['id'], 'n' => $c['name'], 'd' => '']; }
        foreach (db_all('SELECT id, name, description FROM ' . tbl('items') . ' WHERE tenant_id = :t AND status = 1', [':t' => $tid]) as $i) { if (!isset($have['item' . $i['id']])) $todo[] = ['k' => 'item' . $i['id'], 'n' => $i['name'], 'd' => mb_substr((string)$i['description'], 0, 200)]; }
        $batch = array_slice($todo, 0, 40);
        if (!$batch) { jsonSuccess('Everything is already translated.', ['done' => 0, 'left' => 0]); }
        $prompt = "Translate these Indian restaurant menu entries into " . $langs[$lang] . ". Keep dish names natural: transliterate well-known dish names "
            . "(e.g. Paneer Tikka → पनीर टिक्का) rather than translating word by word. Keep it short. Return STRICT JSON only, no markdown: "
            . "an object whose keys are the given ids and values are {\"n\": name, \"d\": description or empty}.\n" . json_encode(array_column(array_map(fn($x) => [$x['k'], ['n' => $x['n'], 'd' => $x['d']]], $batch), 1, 0), JSON_UNESCAPED_UNICODE);
        aiSetContext(['user_id' => $tid, 'source' => 'menu_translate', 'key_owner' => 'platform']);
        $text = ''; $ok = false;
        foreach (geminiModelCandidates() as $model) {
            $r = geminiGenerate([['text' => $prompt]], $model, ['temperature' => 0.2]);
            if ($r['ok']) { $text = $r['text']; $ok = true; break; }
            if (geminiIsModelGone($r['http'], $r['apiMsg'])) continue;
            if (in_array($r['http'], [400, 403], true)) break;
        }
        if (!$ok) { jsonError('AI could not translate right now. Please try again.', 502); }
        $j = preg_match('/\{.*\}/s', $text, $m) ? json_decode($m[0], true) : null;
        if (!is_array($j)) { jsonError('AI gave an unexpected answer. Please try again.', 502); }
        $rows = [];
        foreach ($batch as $x) {
            $t = $j[$x['k']] ?? null;
            if (!is_array($t) || trim((string)($t['n'] ?? '')) === '') continue;
            $rows[] = ['kind' => str_starts_with($x['k'], 'cat') ? 'cat' : 'item', 'ref_id' => (int)preg_replace('/\D/', '', $x['k']), 'name' => $t['n'], 'description' => $t['d'] ?? ''];
        }
        $n = mpSaveTranslations($tid, $lang, $rows);
        jsonSuccess($n . ' translated.', ['done' => $n, 'left' => max(0, count($todo) - count($batch))]);
    }

    jsonError('Unknown action.', 404);
} catch (Throwable $e) {
    error_log('api/menuplus.php: ' . $e->getMessage());
    jsonError('Something went wrong. Please try again.', 500);
}

/** Save translations (only for this restaurant's own dishes / categories). */
function mpSaveTranslations(int $tid, string $lang, array $rows): int {
    $n = 0;
    foreach ($rows as $r) {
        $kind = ($r['kind'] ?? '') === 'cat' ? 'cat' : 'item';
        $id = (int)($r['ref_id'] ?? 0);
        if (!$id || !db_val('SELECT id FROM ' . tbl($kind === 'cat' ? 'categories' : 'items') . ' WHERE id = :i AND tenant_id = :t', [':i' => $id, ':t' => $tid])) continue;
        $name = mb_substr(trim((string)($r['name'] ?? '')), 0, 200);
        $desc = mb_substr(trim((string)($r['description'] ?? '')), 0, 1000);
        db_query('DELETE FROM ' . tbl('menu_translations') . ' WHERE kind = :k AND ref_id = :r AND lang = :l', [':k' => $kind, ':r' => $id, ':l' => $lang]);
        if ($name === '' && $desc === '') continue;
        db_insert('menu_translations', ['tenant_id' => $tid, 'kind' => $kind, 'ref_id' => $id, 'lang' => $lang, 'name' => $name ?: null, 'description' => $desc ?: null]);
        $n++;
    }
    return $n;
}
