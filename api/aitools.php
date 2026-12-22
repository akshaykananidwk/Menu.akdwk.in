<?php
/**
 * AI & modern tools API (v1.21, features 92–100) — restaurant owner session.
 *   forecast                       demand forecast + stock needed (92)
 *   price_tips                     price suggestions (93)
 *   reviews, review_reply, review_send   review reply writer (94)
 *   langs                          translation status per language (95; translating uses api/menuplus.php tr_ai)
 *   photos, photo_preview, photo_apply, photo_undo   food photo enhancer (96)
 *   modern_get, modern_save, kiosk_reset   kitchen voice (97), kiosk (99), voice order (91)
 */
require_once dirname(__DIR__) . '/config/config.php';
$action = $_GET['action'] ?? '';
if ($action !== 'photo_preview') { header('Content-Type: application/json; charset=utf-8'); }
requireClient();
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($isPost) { csrfCheck(); }
$tid = (int)currentTenantId();
$tenant = currentTenant();

function atNeed(int $tid, string $f): void {
    if (!planHasFeature($tid, $f)) { jsonError((planFeatureRegistry()[$f]['label'] ?? 'This feature') . ' is not included in your plan. Please upgrade.', 403); }
}

try {
    // ---------------------------------------------------------------- 92 forecast
    if ($action === 'forecast') {
        atNeed($tid, 'ai_forecast');
        $days = in_array((int)($_GET['days'] ?? 7), [3, 7, 14], true) ? (int)$_GET['days'] : 7;
        $f = aiForecast($tid, $days);
        $f['ai_note'] = '';
        if (!empty($_GET['ai']) && $f['history_days'] >= 7) {
            $brief = [];
            foreach ($f['days'] as $d) { $brief[] = $d['dow'] . ' ' . $d['date'] . ($d['festival'] ? ' (' . $d['festival'] . ')' : '') . ': ~' . $d['orders'] . ' orders, top ' . implode(', ', array_map(fn($i) => $i['name'] . ' ' . $i['qty'], array_slice($d['items'], 0, 4))); }
            $short = array_slice(array_filter($f['materials'], fn($m) => $m['short'] > 0), 0, 6);
            $f['ai_note'] = bizAi($tid, "You advise an Indian restaurant owner. Based on this forecast, write 4 short bullet points (simple English, practical: staff, stock to buy, dishes to prep, an offer idea). Forecast:\n"
                . implode("\n", $brief) . ($short ? "\nStock short: " . implode(', ', array_map(fn($m) => $m['name'] . ' ' . $m['short'] . ' ' . $m['unit'], $short)) : '')
                . ($f['trend_pct'] !== null ? "\nSales trend last 4 weeks vs earlier: " . $f['trend_pct'] . '%' : ''), 'forecast_note', 0.4);
        }
        jsonSuccess('', $f);
    }

    // ---------------------------------------------------------------- 93 price tips
    if ($action === 'price_tips') {
        atNeed($tid, 'ai_pricing');
        $t = aiPriceTips($tid);
        $t['ai_note'] = '';
        if (!empty($_GET['ai']) && $t['tips']) {
            $t['ai_note'] = bizAi($tid, "An Indian restaurant got these menu price ideas from its last 30 days of sales:\n" . implode("\n", array_map(fn($x) => '- ' . $x['item'] . ': ' . $x['title'] . ' — ' . $x['detail'], array_slice($t['tips'], 0, 15)))
                . "\nPick the 3 most useful actions for this week and explain each in one simple sentence. Plain text, numbered.", 'price_note', 0.4);
        }
        jsonSuccess('', $t);
    }

    // ---------------------------------------------------------------- 94 review replies
    if ($action === 'reviews') {
        atNeed($tid, 'ai_review_reply');
        $fb = db_all('SELECT id, customer_name name, mobile, rating, comment, created_at, \'feedback\' src FROM ' . tbl('feedback') . ' WHERE tenant_id = :t ORDER BY id DESC LIMIT 30', [':t' => $tid]);
        $ir = [];
        try { $ir = db_all('SELECT r.id, r.name, NULL mobile, r.rating, r.comment, r.created_at, \'dish\' src, i.name dish FROM ' . tbl('item_reviews') . ' r LEFT JOIN ' . tbl('items') . " i ON i.id = r.item_id WHERE r.tenant_id = :t AND r.comment IS NOT NULL AND r.comment <> '' ORDER BY r.id DESC LIMIT 20", [':t' => $tid]); } catch (Throwable $e) { }
        jsonSuccess('', ['rows' => array_merge($fb, $ir), 'review_url' => (string)$tenant['google_review_url']]);
    }
    if ($action === 'review_reply' && $isPost) {
        atNeed($tid, 'ai_review_reply');
        $text = mb_substr(trim((string)($_POST['text'] ?? '')), 0, 2000);
        $rating = max(0, min(5, (int)($_POST['rating'] ?? 0)));
        $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 80);
        if ($text === '' && !$rating) { jsonError('Paste the review text (and choose the stars).'); }
        $lang = in_array($_POST['lang'] ?? '', ['en', 'gu', 'hi', 'same'], true) ? $_POST['lang'] : 'same';
        $tone = in_array($_POST['tone'] ?? '', ['warm', 'formal', 'short'], true) ? $_POST['tone'] : 'warm';
        $langTxt = ['en' => 'English', 'gu' => 'Gujarati (Gujarati script)', 'hi' => 'Hindi (Devanagari script)', 'same' => 'the same language as the review'][$lang];
        $owner = trim((string)$tenant['owner_name']) ?: 'Team ' . $tenant['restaurant_name'];
        $ai = bizAi($tid, "Write a reply from the owner of the restaurant \"{$tenant['restaurant_name']}\" to this customer review" . ($rating ? " ($rating out of 5 stars)" : '') . ($name ? " by $name" : '') . ":\n\"\"\"$text\"\"\"\n"
            . "Rules: reply in $langTxt; tone $tone; 2–4 sentences; thank them by name if given; if the review is negative, apologise sincerely, do not argue, offer to make it right and invite them to contact us; "
            . "never promise refunds or discounts; no hashtags; end with \"— $owner\". Plain text only.", 'review_reply', 0.6);
        if ($ai === '') {
            $first = $name !== '' ? 'Dear ' . $name . ', t' : 'T';
            $ai = $rating && $rating <= 3
                ? $first . 'hank you for your honest feedback. We are sorry your experience was not up to the mark. We have shared this with our team and would love another chance to serve you better. Please contact us directly so we can make it right. — ' . $owner
                : $first . 'hank you so much for your kind words and for choosing ' . $tenant['restaurant_name'] . '! We are happy you enjoyed it and look forward to serving you again soon. — ' . $owner;
            jsonSuccess('', ['reply' => $ai, 'ai' => false]);
        }
        jsonSuccess('', ['reply' => $ai, 'ai' => true]);
    }
    if ($action === 'review_send' && $isPost) {
        atNeed($tid, 'ai_review_reply');
        $fb = db_one('SELECT * FROM ' . tbl('feedback') . ' WHERE id = :i AND tenant_id = :t', [':i' => (int)($_POST['id'] ?? 0), ':t' => $tid]);
        if (!$fb || !$fb['mobile']) { jsonError('This feedback has no mobile number.'); }
        $reply = mb_substr(trim((string)($_POST['reply'] ?? '')), 0, 1500);
        if ($reply === '') { jsonError('Write the reply first.'); }
        $id = sendWhatsApp($fb['mobile'], $reply, null, $tid, 'review_reply', true);
        $id ? jsonSuccess('Reply sent on WhatsApp.') : jsonError('WhatsApp is not set up / not in your plan.');
    }

    // ---------------------------------------------------------------- 95 translation status
    if ($action === 'langs') {
        $sel = array_filter(array_map('trim', explode(',', (string)tset($tid, 'menu_langs', ''))));
        $total = (int)db_val('SELECT COUNT(*) FROM ' . tbl('items') . ' WHERE tenant_id = :t AND status = 1', [':t' => $tid]) + (int)db_val('SELECT COUNT(*) FROM ' . tbl('categories') . ' WHERE tenant_id = :t AND status = 1', [':t' => $tid]);
        $done = [];
        foreach (db_all('SELECT lang, COUNT(*) n FROM ' . tbl('menu_translations') . " WHERE tenant_id = :t AND name IS NOT NULL AND name <> '' GROUP BY lang", [':t' => $tid]) as $r) { $done[$r['lang']] = (int)$r['n']; }
        $out = [];
        foreach (menuExtraLangs() as $k => $label) { $out[] = ['code' => $k, 'label' => $label, 'on' => in_array($k, $sel, true), 'done' => min($total, $done[$k] ?? 0), 'total' => $total]; }
        jsonSuccess('', ['langs' => $out, 'multi_language' => planHasFeature($tid, 'multi_language'), 'ai' => trim((string)getSetting('gemini_api_key', '')) !== '']);
    }

    // ---------------------------------------------------------------- 96 photo enhancer
    if ($action === 'photos') {
        atNeed($tid, 'ai_photo_enhance');
        $rows = db_all('SELECT i.id, i.name, i.image, (SELECT 1 FROM ' . tbl('photo_backups') . ' b WHERE b.item_id = i.id) has_backup FROM ' . tbl('items') . " i WHERE i.tenant_id = :t AND i.status = 1 AND i.image IS NOT NULL AND i.image <> '' ORDER BY i.name", [':t' => $tid]);
        foreach ($rows as &$r) { $r['url'] = mediaUrl($r['image']); $r['has_backup'] = (bool)$r['has_backup']; }
        unset($r);
        jsonSuccess('', ['rows' => $rows]);
    }
    if ($action === 'photo_preview' || ($action === 'photo_apply' && $isPost)) {
        atNeed($tid, 'ai_photo_enhance');
        $src = $isPost ? $_POST : $_GET;
        $it = db_one('SELECT id, name, image FROM ' . tbl('items') . ' WHERE id = :i AND tenant_id = :t', [':i' => (int)($src['item_id'] ?? 0), ':t' => $tid]);
        if (!$it || !$it['image'] || !str_starts_with($it['image'], 'uploads/')) {
            if ($action === 'photo_preview') { http_response_code(404); exit; }
            jsonError('This dish has no uploaded photo.');
        }
        $img = photoLoad($it['image']);
        if (!$img) { if ($action === 'photo_preview') { http_response_code(404); exit; } jsonError('Could not open this photo.'); }
        $out = photoEnhance($img, ['strength' => (float)($src['strength'] ?? 0.8), 'square' => !empty($src['square'])]);
        if ($action === 'photo_preview') {
            header('Content-Type: image/jpeg'); header('Cache-Control: no-store');
            imagejpeg($out, null, 86); exit;
        }
        $dir = UPLOAD_PATH . '/items';
        if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
        $name = bin2hex(random_bytes(16)) . (function_exists('imagewebp') ? '.webp' : '.jpg');
        $ok = function_exists('imagewebp') ? imagewebp($out, $dir . '/' . $name, 84) : imagejpeg($out, $dir . '/' . $name, 86);
        if (!$ok) { jsonError('Could not save the photo.'); }
        if (!db_val('SELECT item_id FROM ' . tbl('photo_backups') . ' WHERE item_id = :i', [':i' => $it['id']])) {
            db_insert('photo_backups', ['item_id' => $it['id'], 'tenant_id' => $tid, 'original' => $it['image']]);
        }
        db_update('items', ['image' => 'uploads/items/' . $name], ['id' => $it['id']]);
        jsonSuccess('Photo of ' . $it['name'] . ' improved. You can undo it any time.', ['url' => mediaUrl('uploads/items/' . $name)]);
    }
    if ($action === 'photo_undo' && $isPost) {
        atNeed($tid, 'ai_photo_enhance');
        $b = db_one('SELECT b.*, i.image cur FROM ' . tbl('photo_backups') . ' b JOIN ' . tbl('items') . ' i ON i.id = b.item_id WHERE b.item_id = :i AND b.tenant_id = :t', [':i' => (int)($_POST['item_id'] ?? 0), ':t' => $tid]);
        if (!$b) { jsonError('No original photo saved for this dish.'); }
        db_update('items', ['image' => $b['original']], ['id' => $b['item_id']]);
        db_query('DELETE FROM ' . tbl('photo_backups') . ' WHERE item_id = :i', [':i' => $b['item_id']]);
        if ($b['cur'] !== $b['original'] && str_starts_with((string)$b['cur'], 'uploads/items/') && is_file(ROOT_PATH . '/' . $b['cur'])) { @unlink(ROOT_PATH . '/' . $b['cur']); }
        jsonSuccess('Original photo is back.', ['url' => mediaUrl($b['original'])]);
    }

    // ---------------------------------------------------------------- 91 / 97 / 99 settings
    if ($action === 'modern_get') {
        $f = fn($k) => planHasFeature($tid, $k);
        jsonSuccess('', [
            'kds_voice' => $f('kds_voice'), 'kds_on' => tset($tid, 'kds_voice_on', '1') === '1', 'kds_late' => (int)tset($tid, 'kds_late_min', '20'), 'kds_lang' => (string)tset($tid, 'kds_voice_lang', 'en-IN'),
            'kiosk' => $f('kiosk'), 'kiosk_on' => tset($tid, 'kiosk_on', '0') === '1', 'kiosk_url' => $f('kiosk') ? BASE_URL . '/kiosk/?k=' . kioskKey($tid) : '',
            'kiosk_pay' => (string)tset($tid, 'kiosk_pay', 'counter'), 'kiosk_title' => (string)tset($tid, 'kiosk_title', ''),
            'voice' => $f('voice_order'), 'voice_on' => tset($tid, 'voice_on', '1') === '1', 'ordering_mode' => $tenant['ordering_mode'],
            'offline' => $f('offline_pos'), 'guest' => $f('guest_recognition'),
        ]);
    }
    if ($action === 'modern_save' && $isPost) {
        if (planHasFeature($tid, 'kds_voice')) {
            tsetSave($tid, 'kds_voice_on', !empty($_POST['kds_on']) ? '1' : '0');
            tsetSave($tid, 'kds_late_min', (string)max(5, min(120, (int)($_POST['kds_late'] ?? 20))));
            tsetSave($tid, 'kds_voice_lang', in_array($_POST['kds_lang'] ?? '', ['en-IN', 'hi-IN', 'gu-IN'], true) ? $_POST['kds_lang'] : 'en-IN');
        }
        if (planHasFeature($tid, 'kiosk')) {
            tsetSave($tid, 'kiosk_on', !empty($_POST['kiosk_on']) ? '1' : '0');
            tsetSave($tid, 'kiosk_pay', in_array($_POST['kiosk_pay'] ?? '', ['counter', 'upi'], true) ? $_POST['kiosk_pay'] : 'counter');
            tsetSave($tid, 'kiosk_title', mb_substr(trim((string)($_POST['kiosk_title'] ?? '')), 0, 80));
            kioskKey($tid);
        }
        if (planHasFeature($tid, 'voice_order')) { tsetSave($tid, 'voice_on', !empty($_POST['voice_on']) ? '1' : '0'); }
        jsonSuccess('Saved.');
    }
    if ($action === 'kiosk_reset' && $isPost) {
        atNeed($tid, 'kiosk');
        $k = kioskKey($tid, true);
        jsonSuccess('New kiosk link made. Open it again on the tablet.', ['kiosk_url' => BASE_URL . '/kiosk/?k=' . $k]);
    }

    jsonError('Unknown action.', 404);
} catch (Throwable $e) {
    error_log('api/aitools.php: ' . $e->getMessage());
    if ($action === 'photo_preview') { http_response_code(500); exit; }
    jsonError('Something went wrong. Please try again.', 500);
}
