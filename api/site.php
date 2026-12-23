<?php
/**
 * Online presence API (v1.21, features 81–90) — restaurant owner session.
 *   site_get, site_save, hero_upload            mini website (81)
 *   gallery_add, gallery_delete                 website photos
 *   domain_get, domain_save, domain_check, domain_remove   custom domain (82)
 *   google_kit, google_items_csv                Google business kit (83)
 *   ai_caption, ai_poster_text                  Instagram post / offer poster text (84, 85)
 *   social_save                                 Wi-Fi + social links on the menu (90)
 *   events, event_save, event_delete            announcements on the menu (88)
 *   directory_save                              show / hide in the directory (87)
 */
require_once dirname(__DIR__) . '/config/config.php';
$action = $_GET['action'] ?? '';
if ($action !== 'google_items_csv') { header('Content-Type: application/json; charset=utf-8'); }
requireClient();
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($isPost) { csrfCheck(); }
$tid = (int)currentTenantId();
$tenant = currentTenant();

function stNeed(int $tid, string $f): void {
    if (!planHasFeature($tid, $f)) { jsonError((planFeatureRegistry()[$f]['label'] ?? 'This feature') . ' is not included in your plan. Please upgrade.', 403); }
}
function stUrl(string $u): string {
    $u = trim($u);
    if ($u === '') return '';
    if (!preg_match('#^https?://#i', $u)) { $u = 'https://' . $u; }
    return filter_var($u, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $u) ? mb_substr($u, 0, 255) : '';
}

try {
    // ---------------------------------------------------------------- 81 website
    if ($action === 'site_get') {
        $cfg = siteConfig($tid);
        $gal = [];
        try { $gal = db_all('SELECT id, image, caption FROM ' . tbl('site_gallery') . ' WHERE tenant_id = :t ORDER BY sort_order, id', [':t' => $tid]); } catch (Throwable $e) { }
        foreach ($gal as &$g) { $g['url'] = mediaUrl($g['image']); }
        unset($g);
        jsonSuccess('', ['cfg' => $cfg, 'hours' => siteHours($tenant, $cfg), 'gallery' => $gal, 'site_url' => siteUrl($tenant),
            'hero_url' => $cfg['site_hero'] !== '' ? mediaUrl($cfg['site_hero']) : '', 'tenant' => [
                'instagram_url' => $tenant['instagram_url'], 'facebook_url' => $tenant['facebook_url'], 'google_review_url' => $tenant['google_review_url'], 'maps_url' => $tenant['maps_url']],
            'features' => array_map(fn($f) => planHasFeature($tid, $f), ['site' => 'mini_website', 'domain' => 'custom_domain', 'google' => 'google_profile', 'social' => 'social_wifi', 'events' => 'announcements', 'dir' => 'directory_listing', 'pdf' => 'menu_pdf', 'post' => 'social_post', 'poster' => 'poster_maker'])]);
    }
    if ($action === 'site_save' && $isPost) {
        stNeed($tid, 'mini_website');
        tsetSave($tid, 'site_on', !empty($_POST['site_on']) ? '1' : '0');
        tsetSave($tid, 'site_about', mb_substr(trim((string)($_POST['about'] ?? '')), 0, 3000));
        tsetSave($tid, 'site_tagline', mb_substr(trim((string)($_POST['tagline'] ?? '')), 0, 160));
        tsetSave($tid, 'site_cuisine', mb_substr(trim((string)($_POST['cuisine'] ?? '')), 0, 160));
        tsetSave($tid, 'site_price', in_array($_POST['price'] ?? '', ['', '₹', '₹₹', '₹₹₹', '₹₹₹₹'], true) ? $_POST['price'] : '');
        $email = trim((string)($_POST['email'] ?? ''));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) { jsonError('E-mail looks wrong.'); }
        tsetSave($tid, 'site_email', $email);
        $lat = trim((string)($_POST['lat'] ?? '')); $lng = trim((string)($_POST['lng'] ?? ''));
        if (($lat !== '' || $lng !== '') && (!is_numeric($lat) || !is_numeric($lng) || abs((float)$lat) > 90 || abs((float)$lng) > 180)) { jsonError('Location must be latitude, longitude (e.g. 22.2394, 68.9678).'); }
        tsetSave($tid, 'site_lat', $lat); tsetSave($tid, 'site_lng', $lng);
        $hours = [];
        $in = json_decode((string)($_POST['hours'] ?? '[]'), true);
        foreach (siteDays() as $d => $label) {
            $h = is_array($in) ? ($in[$d] ?? []) : [];
            $o = (string)($h['open'] ?? ''); $c = (string)($h['close'] ?? '');
            if (($o !== '' && !preg_match('/^\d{2}:\d{2}$/', $o)) || ($c !== '' && !preg_match('/^\d{2}:\d{2}$/', $c))) { jsonError('Check the time for ' . $label . '.'); }
            $hours[$d] = ['open' => $o, 'close' => $c, 'closed' => !empty($h['closed'])];
        }
        tsetSave($tid, 'site_hours', json_encode($hours));
        jsonSuccess('Website saved.', ['site_url' => siteUrl($tenant)]);
    }
    if ($action === 'hero_upload' && $isPost) {
        stNeed($tid, 'mini_website');
        $p = !empty($_FILES['photo']['tmp_name']) ? uploadImage($_FILES['photo'], 'site', 5 * 1024 * 1024) : null;
        if (!$p || str_ends_with($p, '.pdf')) { jsonError('Choose a JPG / PNG / WebP photo under 5 MB.'); }
        tsetSave($tid, 'site_hero', $p);
        jsonSuccess('Cover photo saved.', ['url' => mediaUrl($p)]);
    }
    if ($action === 'gallery_add' && $isPost) {
        stNeed($tid, 'mini_website');
        if ((int)db_val('SELECT COUNT(*) FROM ' . tbl('site_gallery') . ' WHERE tenant_id = :t', [':t' => $tid]) >= 30) { jsonError('You can keep up to 30 photos. Delete some first.'); }
        $p = !empty($_FILES['photo']['tmp_name']) ? uploadImage($_FILES['photo'], 'site', 5 * 1024 * 1024) : null;
        if (!$p || str_ends_with($p, '.pdf')) { jsonError('Choose a JPG / PNG / WebP photo under 5 MB.'); }
        $id = (int)db_insert('site_gallery', ['tenant_id' => $tid, 'image' => $p, 'caption' => mb_substr(trim((string)($_POST['caption'] ?? '')), 0, 160) ?: null,
            'sort_order' => (int)db_val('SELECT COALESCE(MAX(sort_order),0)+1 FROM ' . tbl('site_gallery') . ' WHERE tenant_id = :t', [':t' => $tid])]);
        jsonSuccess('Photo added.', ['id' => $id, 'url' => mediaUrl($p)]);
    }
    if ($action === 'gallery_delete' && $isPost) {
        $g = db_one('SELECT * FROM ' . tbl('site_gallery') . ' WHERE id = :i AND tenant_id = :t', [':i' => (int)($_POST['id'] ?? 0), ':t' => $tid]);
        if (!$g) { jsonError('Photo not found.', 404); }
        db_query('DELETE FROM ' . tbl('site_gallery') . ' WHERE id = :i', [':i' => $g['id']]);
        $abs = ROOT_PATH . '/' . $g['image'];
        if (str_starts_with($g['image'], 'uploads/site/') && is_file($abs)) { @unlink($abs); }
        jsonSuccess('Photo deleted.');
    }

    // ---------------------------------------------------------------- 82 custom domain
    if ($action === 'domain_get') {
        stNeed($tid, 'custom_domain');
        // Remember the platform's own host (owners use the panel on it) so DNS checks know where domains must point.
        $cur = strtolower((string)parse_url(BASE_URL, PHP_URL_HOST));
        if ((string)getSetting('main_host', '') === '' && $cur !== '' && !db_val('SELECT id FROM ' . tbl('custom_domains') . ' WHERE domain = :d', [':d' => $cur])) { setSetting('main_host', $cur); }
        $d = siteDomain($tid);
        jsonSuccess('', ['domain' => $d, 'host' => siteMainHost(), 'ip' => (string)getSetting('custom_domain_ip', '')]);
    }
    if ($action === 'domain_save' && $isPost) {
        stNeed($tid, 'custom_domain');
        $dom = siteCleanDomain((string)($_POST['domain'] ?? ''));
        if ($dom === '') { jsonError('Enter a domain like www.myrestaurant.com'); }
        $main = siteMainHost();
        if ($dom === $main || str_ends_with($dom, '.' . $main)) { jsonError('Please use your own domain.'); }
        $other = db_val('SELECT tenant_id FROM ' . tbl('custom_domains') . ' WHERE domain = :d AND tenant_id <> :t', [':d' => $dom, ':t' => $tid]);
        if ($other) { jsonError('This domain is already connected to another restaurant.'); }
        $cur = siteDomain($tid);
        if ($cur) {
            if ($cur['domain'] !== $dom) { db_update('custom_domains', ['domain' => $dom, 'status' => 'pending', 'checked_at' => null, 'check_note' => null], ['id' => $cur['id']]); }
        } else {
            db_insert('custom_domains', ['tenant_id' => $tid, 'domain' => $dom, 'verify_token' => bin2hex(random_bytes(12))]);
        }
        logActivity('client', $tid, 'Custom domain requested: ' . $dom);
        jsonSuccess('Domain saved. Now add the DNS records shown below, then press Check.', ['domain' => siteDomain($tid)]);
    }
    if ($action === 'domain_check' && $isPost) {
        stNeed($tid, 'custom_domain');
        $d = siteDomain($tid);
        if (!$d) { jsonError('Add your domain first.'); }
        $r = siteCheckDomain($d);
        // DNS ok → "verified". The server admin then adds the domain to the web server + SSL and marks it active.
        $status = $d['status'] === 'active' ? 'active' : ($r['ok'] ? 'verified' : 'pending');
        db_update('custom_domains', ['status' => $status, 'checked_at' => date('Y-m-d H:i:s'), 'check_note' => mb_substr($r['note'], 0, 255)], ['id' => $d['id']]);
        if ($r['ok'] && $d['status'] === 'pending') {
            try {
                $adminMob = (string)getSetting('support_whatsapp', '');
                if ($adminMob !== '') { sendWhatsApp($adminMob, "🌐 Custom domain ready to switch on\n" . $tenant['restaurant_name'] . ': ' . $d['domain'] . "\nAdd it to the web server + SSL, then Admin → Clients → Custom domains → Activate.", null, null, 'admin_domain', true); }
            } catch (Throwable $e) { }
        }
        jsonSuccess($r['ok'] ? ($status === 'active' ? 'Your domain is live.' : 'DNS is correct. We are switching on SSL — your domain will go live soon (usually within 24 hours).') : 'Not ready yet: ' . $r['note'] . '. DNS changes can take a few hours.', ['check' => $r, 'domain' => siteDomain($tid)]);
    }
    if ($action === 'domain_remove' && $isPost) {
        stNeed($tid, 'custom_domain');
        db_query('DELETE FROM ' . tbl('custom_domains') . ' WHERE tenant_id = :t', [':t' => $tid]);
        jsonSuccess('Domain removed.');
    }

    // ---------------------------------------------------------------- 83 Google business kit
    if ($action === 'google_kit') {
        stNeed($tid, 'google_profile');
        $cfg = siteConfig($tid);
        $hoursTxt = [];
        foreach (siteHours($tenant, $cfg) as $h) { $hoursTxt[] = $h['label'] . ': ' . ($h['closed'] ? 'Closed' : (($h['open'] && $h['close']) ? date('g:i A', strtotime($h['open'])) . ' – ' . date('g:i A', strtotime($h['close'])) : 'not set')); }
        $menu = getTenantMenu($tid, false);
        menuApplyFoodType($tid, $menu);
        $cats = array_map(fn($c) => $c['name'], $menu['categories']);
        $desc = $cfg['site_about'] !== '' ? mb_substr($cfg['site_about'], 0, 750) : ($tenant['restaurant_name'] . ' in ' . ($tenant['city'] ?: 'your city') . ' serves ' . implode(', ', array_slice($cats, 0, 6)) . '. See our full menu with prices and order online: ' . publicMenuUrl($tenant['slug']));
        if (!empty($_GET['ai']) && ($ai = bizAi($tid, "Write a Google Business Profile description (max 700 characters, plain text, no hashtags, no emojis) for this Indian restaurant. Name: {$tenant['restaurant_name']}. City: {$tenant['city']}. Menu categories: " . implode(', ', array_slice($cats, 0, 12)) . '. About: ' . mb_substr($cfg['site_about'], 0, 600), 'google_desc', 0.5)) !== '') {
            $desc = mb_substr($ai, 0, 750);
        }
        $checks = [
            ['ok' => (bool)$tenant['address'], 'text' => 'Address filled in Settings'],
            ['ok' => $cfg['site_lat'] !== '', 'text' => 'Map location (latitude, longitude) on the Website tab'],
            ['ok' => (bool)array_filter(siteHours($tenant, $cfg), fn($h) => $h['open'] !== ''), 'text' => 'Opening hours'],
            ['ok' => (bool)$tenant['google_review_url'], 'text' => 'Google review link in Settings'],
            ['ok' => (bool)$tenant['logo'], 'text' => 'Logo uploaded'],
            ['ok' => count($cats) > 0, 'text' => 'Menu with prices'],
        ];
        jsonSuccess('', ['menu_url' => publicMenuUrl($tenant['slug']), 'site_url' => siteUrl($tenant), 'description' => $desc, 'hours' => implode("\n", $hoursTxt),
            'jsonld' => siteJsonLd($tenant, $menu), 'checks' => $checks, 'review_url' => (string)$tenant['google_review_url']]);
    }
    if ($action === 'google_items_csv') {
        stNeed($tid, 'google_profile');
        $menu = getTenantMenu($tid, false);
        menuApplyFoodType($tid, $menu);
        $rows = [];
        foreach ($menu['categories'] as $c) { foreach ($c['items'] as $it) { $rows[] = [$c['name'], $it['name'], number_format((float)$it['price'], 2, '.', ''), mb_substr(strip_tags((string)$it['description']), 0, 250), (int)$it['is_veg'] ? 'Vegetarian' : '']; } }
        csvDownload('google-menu-' . $tenant['slug'] . '.csv', ['Section', 'Item name', 'Price (INR)', 'Description', 'Dietary'], $rows);
    }

    // ---------------------------------------------------------------- 84 / 85 AI text for posts & posters
    if ($action === 'ai_caption' && $isPost) {
        stNeed($tid, 'social_post');
        $it = db_one('SELECT name, description, price, is_veg FROM ' . tbl('items') . ' WHERE id = :i AND tenant_id = :t', [':i' => (int)($_POST['item_id'] ?? 0), ':t' => $tid]);
        if (!$it) { jsonError('Choose a dish.'); }
        $lang = in_array($_POST['lang'] ?? '', ['en', 'gu', 'hi'], true) ? $_POST['lang'] : 'en';
        $tone = in_array($_POST['tone'] ?? '', ['fun', 'premium', 'offer'], true) ? $_POST['tone'] : 'fun';
        $city = (string)$tenant['city'];
        $tag = '#' . preg_replace('/[^A-Za-z0-9]/', '', ucwords((string)$tenant['restaurant_name']));
        $tags = $tag . ' #' . preg_replace('/[^A-Za-z0-9]/', '', ucwords($it['name'])) . ($city !== '' ? ' #' . preg_replace('/[^A-Za-z0-9]/', '', $city) . 'Food' : '') . ' #Foodie #InstaFood #' . ((int)$it['is_veg'] ? 'VegFood' : 'FoodLover');
        $fallback = ['fun' => 'Craving something delicious? 😋 Our ' . $it['name'] . ' is calling your name! Come try it today at ' . $tenant['restaurant_name'] . '.',
                     'premium' => 'Crafted with care: ' . $it['name'] . '. A taste you will remember, only at ' . $tenant['restaurant_name'] . '.',
                     'offer' => 'Today\'s special: ' . $it['name'] . ' at just ' . money($it['price']) . '! Order now from our menu 👉 ' . publicMenuUrl($tenant['slug'])][$tone];
        $langName = ['en' => 'English', 'gu' => 'Gujarati (Gujarati script)', 'hi' => 'Hindi (Devanagari script)'][$lang];
        $ai = bizAi($tid, "Write an Instagram caption in $langName for a restaurant post. Restaurant: {$tenant['restaurant_name']}" . ($city ? " in $city" : '') . ". Dish: {$it['name']} (price " . money($it['price']) . "). "
            . ($it['description'] ? 'About the dish: ' . mb_substr($it['description'], 0, 200) . '. ' : '') . "Tone: $tone. 2–3 short lines, a few emojis, a call to action. Then a line with 8 relevant hashtags. Plain text only.", 'insta_caption', 0.8);
        jsonSuccess('', ['caption' => $ai !== '' ? $ai : $fallback . "\n\n" . $tags, 'ai' => $ai !== '', 'menu_url' => publicMenuUrl($tenant['slug'])]);
    }
    if ($action === 'ai_poster_text' && $isPost) {
        stNeed($tid, 'poster_maker');
        $occ = mb_substr(trim((string)($_POST['occasion'] ?? '')), 0, 60);
        $offer = mb_substr(trim((string)($_POST['offer'] ?? '')), 0, 120);
        $lang = in_array($_POST['lang'] ?? '', ['en', 'gu', 'hi'], true) ? $_POST['lang'] : 'en';
        $langName = ['en' => 'English', 'gu' => 'Gujarati (Gujarati script)', 'hi' => 'Hindi (Devanagari script)'][$lang];
        $j = bizAiJson(bizAi($tid, "Create text for a restaurant offer poster in $langName. Restaurant: {$tenant['restaurant_name']}. Occasion: " . ($occ ?: 'special offer') . ". Offer: " . ($offer ?: 'special menu') . ". "
            . 'Return STRICT JSON only: {"headline": max 4 words, "sub": max 9 words, "cta": max 4 words}.', 'poster_text', 0.8));
        $out = is_array($j) && !empty($j['headline']) ? ['headline' => mb_substr((string)$j['headline'], 0, 40), 'sub' => mb_substr((string)($j['sub'] ?? ''), 0, 80), 'cta' => mb_substr((string)($j['cta'] ?? ''), 0, 40), 'ai' => true]
             : ['headline' => $occ !== '' ? 'Happy ' . $occ . '!' : 'Special Offer!', 'sub' => $offer !== '' ? $offer : 'Celebrate with your favourite food', 'cta' => 'Order now', 'ai' => false];
        jsonSuccess('', $out);
    }

    // ---------------------------------------------------------------- 90 Wi-Fi & social
    if ($action === 'social_save' && $isPost) {
        stNeed($tid, 'social_wifi');
        $upd = [];
        foreach (['instagram_url', 'facebook_url', 'google_review_url', 'maps_url'] as $k) {
            if (!isset($_POST[$k])) continue;
            $raw = trim((string)$_POST[$k]); $u = stUrl($raw);
            if ($raw !== '' && $u === '') { jsonError('Check the link: ' . $raw); }
            $upd[$k] = $u ?: null;
        }
        if ($upd) { db_update('tenants', $upd, ['id' => $tid]); }
        $yt = stUrl((string)($_POST['youtube_url'] ?? ''));
        tsetSave($tid, 'youtube_url', $yt);
        tsetSave($tid, 'social_on', !empty($_POST['social_on']) ? '1' : '0');
        tsetSave($tid, 'wifi_on', !empty($_POST['wifi_on']) ? '1' : '0');
        tsetSave($tid, 'wifi_name', mb_substr(trim((string)($_POST['wifi_name'] ?? '')), 0, 64));
        tsetSave($tid, 'wifi_pass', mb_substr((string)($_POST['wifi_pass'] ?? ''), 0, 64));
        if (planHasFeature($tid, 'voice_order')) { tsetSave($tid, 'voice_on', !empty($_POST['voice_on']) ? '1' : '0'); }
        jsonSuccess('Saved. It shows on your menu now.');
    }

    // ---------------------------------------------------------------- 88 announcements
    if ($action === 'events') {
        stNeed($tid, 'announcements');
        $rows = db_all('SELECT * FROM ' . tbl('site_events') . ' WHERE tenant_id = :t ORDER BY event_date DESC, id DESC LIMIT 60', [':t' => $tid]);
        foreach ($rows as &$r) { $r['image_url'] = $r['image'] ? mediaUrl($r['image']) : ''; $r['when'] = siteEventWhen($r); $r['past'] = ($r['end_date'] ?: $r['event_date']) < date('Y-m-d'); }
        unset($r);
        jsonSuccess('', ['rows' => $rows]);
    }
    if ($action === 'event_save' && $isPost) {
        stNeed($tid, 'announcements');
        $id = (int)($_POST['id'] ?? 0);
        $title = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 160);
        $d = (string)($_POST['event_date'] ?? ''); $end = (string)($_POST['end_date'] ?? ''); $st = (string)($_POST['start_time'] ?? '');
        if ($title === '') { jsonError('Enter a title, e.g. "Live music night".'); }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || !strtotime($d)) { jsonError('Choose the date.'); }
        if ($end !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $end) || $end < $d)) { jsonError('End date must be after the start date.'); }
        $row = ['title' => $title, 'details' => mb_substr(trim((string)($_POST['details'] ?? '')), 0, 500) ?: null, 'event_date' => $d, 'end_date' => $end ?: null,
                'start_time' => preg_match('/^\d{2}:\d{2}$/', $st) ? $st . ':00' : null, 'show_days' => max(0, min(60, (int)($_POST['show_days'] ?? 7))), 'active' => isset($_POST['active']) ? (!empty($_POST['active']) ? 1 : 0) : 1];
        if (!empty($_FILES['image']['tmp_name'])) {
            $p = uploadImage($_FILES['image'], 'site', 4 * 1024 * 1024);
            if (!$p || str_ends_with($p, '.pdf')) { jsonError('Photo must be JPG / PNG / WebP under 4 MB.'); }
            $row['image'] = $p;
        }
        if ($id) {
            if (!db_val('SELECT id FROM ' . tbl('site_events') . ' WHERE id = :i AND tenant_id = :t', [':i' => $id, ':t' => $tid])) { jsonError('Not found.', 404); }
            db_update('site_events', $row, ['id' => $id]);
        } else { $id = (int)db_insert('site_events', $row + ['tenant_id' => $tid]); }
        jsonSuccess('Saved. It shows on your menu ' . ($row['show_days'] ? $row['show_days'] . ' days before.' : 'on the day.'), ['id' => $id]);
    }
    if ($action === 'event_delete' && $isPost) {
        $n = db_query('DELETE FROM ' . tbl('site_events') . ' WHERE id = :i AND tenant_id = :t', [':i' => (int)($_POST['id'] ?? 0), ':t' => $tid])->rowCount();
        $n ? jsonSuccess('Deleted.') : jsonError('Not found.', 404);
    }

    // ---------------------------------------------------------------- 87 directory
    if ($action === 'directory_save' && $isPost) {
        stNeed($tid, 'directory_listing');
        tsetSave($tid, 'dir_hide', !empty($_POST['hide']) ? '1' : '0');
        jsonSuccess(!empty($_POST['hide']) ? 'Hidden from the directory.' : 'Listed in the directory.');
    }

    jsonError('Unknown action.', 404);
} catch (Throwable $e) {
    error_log('api/site.php: ' . $e->getMessage());
    jsonError('Something went wrong. Please try again.', 500);
}
