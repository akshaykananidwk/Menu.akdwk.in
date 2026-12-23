<?php
/**
 * Voice ordering (v1.21, feature 91) — PUBLIC, used by the menu's mic button.
 *   POST ?slug=  {text}  → dishes + quantities to put in the cart (customer confirms).
 * Local matching first; AI (Gemini) only when nothing matched. Rate limited.
 */
require_once dirname(__DIR__) . '/config/config.php';
header('Content-Type: application/json; charset=utf-8');

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { jsonError('POST only.', 405); }
    // Simple limit: 30 requests per 10 minutes per visitor.
    $now = time();
    $_SESSION['ak_voice'] = array_values(array_filter((array)($_SESSION['ak_voice'] ?? []), fn($t) => $t > $now - 600));
    if (count($_SESSION['ak_voice']) >= 30) { jsonError('Too many tries. Please add dishes from the menu.', 429); }
    $_SESSION['ak_voice'][] = $now;

    $tenant = db_one('SELECT * FROM ' . tbl('tenants') . ' WHERE slug = :s', [':s' => (string)($_GET['slug'] ?? '')]);
    if (!$tenant || $tenant['status'] !== 'active') { jsonError('Restaurant not found.', 404); }
    $tid = (int)$tenant['id'];
    if (!planHasFeature($tid, 'voice_order') || tset($tid, 'voice_on', '1') !== '1') { jsonError('Voice ordering is off.', 403); }

    $raw = file_get_contents('php://input');
    $j = $raw ? json_decode($raw, true) : null;
    $text = mb_substr(trim((string)(is_array($j) ? ($j['text'] ?? '') : ($_POST['text'] ?? ''))), 0, 300);
    if ($text === '') { jsonError('Please say or type your order.'); }

    $menu = getTenantMenu($tid, true);
    menuApplyFoodType($tid, $menu);
    $items = [];
    foreach ($menu['categories'] as $c) { foreach ($c['items'] as $it) { if ((int)$it['is_available'] === 1) $items[(int)$it['id']] = $it; } }
    if (!$items) { jsonError('The menu is empty right now.'); }

    // Translated names (Hindi etc.) help matching too.
    try {
        foreach (db_all('SELECT ref_id, name FROM ' . tbl('menu_translations') . " WHERE tenant_id = :t AND kind = 'item' AND name <> ''", [':t' => $tid]) as $r) {
            if (isset($items[(int)$r['ref_id']])) { $items[(int)$r['ref_id']]['alt_names'][] = $r['name']; }
        }
    } catch (Throwable $e) { }
    $pool = [];
    foreach ($items as $it) {
        $pool[] = $it;
        foreach ($it['alt_names'] ?? [] as $alt) { $pool[] = ['id' => $it['id'], 'name' => $alt, 'name_gu' => '']; }
    }
    $found = voiceMatchLocal($text, $pool);
    $via = 'local';
    if (!$found) {
        $list = [];
        foreach (array_slice($items, 0, 200, true) as $it) { $list[] = $it['id'] . ': ' . $it['name'] . ($it['name_gu'] ? ' / ' . $it['name_gu'] : ''); }
        $ans = bizAiJson(bizAi($tid, "A restaurant customer said (may be English, Hindi or Gujarati): \"$text\". Menu (id: name):\n" . implode("\n", $list)
            . "\nWhich dishes and how many? Return STRICT JSON only: [{\"id\": number, \"qty\": number}]. Use only ids from the menu. Empty array if nothing matches.", 'voice_order', 0.1));
        if (is_array($ans)) {
            foreach ($ans as $a) {
                $iid = (int)($a['id'] ?? 0);
                if (isset($items[$iid])) { $found[$iid] = ($found[$iid] ?? 0) + max(1, min(20, (int)($a['qty'] ?? 1))); }
            }
            $via = 'ai';
        }
    }
    if (!$found) { jsonError('Sorry, we could not find those dishes. Please try again or add from the menu.'); }
    $cur = $tenant['currency'] ?: '₹';
    $out = [];
    foreach ($found as $iid => $qty) {
        $it = $items[$iid];
        $unit = ($it['discount_price'] !== null && (float)$it['discount_price'] > 0) ? (float)$it['discount_price'] : (float)$it['price'];
        if (function_exists('growthLineUnit')) { $unit = growthLineUnit($tid, $it, $unit); }
        $out[] = ['id' => $iid, 'name' => $it['name'], 'qty' => min(20, (int)$qty), 'price' => round($unit, 2), 'price_text' => money($unit * min(20, (int)$qty), $cur),
                  'has_options' => !empty($it['variants']) || !empty($it['addons'])];
    }
    jsonSuccess('', ['items' => $out, 'via' => $via, 'heard' => $text]);
} catch (Throwable $e) {
    error_log('api/voice.php: ' . $e->getMessage());
    jsonError('Something went wrong. Please try again.', 500);
}
