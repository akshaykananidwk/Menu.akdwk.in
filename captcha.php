<?php
/** Security-code image for the public account forms (see config/captcha.php). */
require_once __DIR__ . '/config/config.php';
$ctx = (string)($_GET['c'] ?? '');
if (!in_array($ctx, captchaContexts(), true)) { http_response_code(404); exit; }
captchaImage($ctx);
