<?php
/**
 * v1.23: guest menu search terms (sendBeacon from the public menu). Public, no output.
 * Limited per session so a single guest cannot flood the report.
 */
require_once dirname(__DIR__) . '/config/config.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); exit; }
$tid = (int)($_POST['t'] ?? 0);
$q   = (string)($_POST['q'] ?? '');
$n   = (int)($_SESSION['ak_msearch_n'] ?? 0);
if ($tid > 0 && $n < 40 && !trafficIsBot((string)($_SERVER['HTTP_USER_AGENT'] ?? ''))
    && db_val('SELECT id FROM ' . tbl('tenants') . " WHERE id = :t AND status = 'active'", [':t' => $tid])) {
    $_SESSION['ak_msearch_n'] = $n + 1;
    trafficSearchRecord($tid, $q, ($_POST['none'] ?? '0') === '1');
}
http_response_code(204);
