<?php
/**
 * CAPTCHA for public account forms (anti-bot / anti-script).
 *
 * Used on: login (password), "Send OTP", forgot password, new account sign-up.
 * NOT used on staff logins (waiter / kitchen / reception PIN screens).
 *
 * Providers (Admin → Settings → Security):
 *   builtin    (default) — a distorted image code made on this server with GD,
 *              no external service, no keys needed.
 *   turnstile  — Cloudflare Turnstile, used only when both keys are saved.
 *   off        — disables the check (emergency switch).
 *
 * Every form posts the answer as `captcha`. The server always decides:
 * captchaCheck() runs BEFORE any other validation and each challenge works
 * only once, so a bot cannot reuse one solved code for many attempts.
 */

/** Allowed challenge names (one per form so two forms on a page don't clash). */
function captchaContexts(): array { return ['login', 'otp', 'forgot', 'signup']; }

/** Active provider: builtin | turnstile | off. */
function captchaProvider(): string {
    try {
        $p = (string)getSetting('captcha_provider', 'builtin');
        if ($p === 'turnstile' && (trim((string)getSetting('turnstile_site_key', '')) === '' || trim((string)getSetting('turnstile_secret', '')) === '')) {
            return 'builtin';   // keys missing → never lock people out
        }
        return in_array($p, ['builtin', 'turnstile', 'off'], true) ? $p : 'builtin';
    } catch (Throwable $e) { return 'builtin'; }
}

/** Create a new built-in challenge for a context and return its code. */
function captchaNewCode(string $ctx): string {
    $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';   // no 0/O, 1/I/L
    $code = '';
    for ($i = 0; $i < 5; $i++) { $code .= $alphabet[random_int(0, strlen($alphabet) - 1)]; }
    $_SESSION['captcha'][$ctx] = ['h' => hash('sha256', $code . '|' . session_id()), 't' => time()];
    return $code;
}

/** Output the PNG for a context (called by /captcha.php). */
function captchaImage(string $ctx): void {
    $code = captchaNewCode($ctx);
    header('Content-Type: image/png');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('X-Robots-Tag: noindex');
    $w = 170; $h = 56;
    $im = imagecreatetruecolor($w, $h);
    $bg = imagecolorallocate($im, random_int(236, 250), random_int(236, 250), random_int(236, 250));
    imagefilledrectangle($im, 0, 0, $w, $h, $bg);
    // Background noise: dots + curved-looking lines.
    for ($i = 0; $i < 260; $i++) {
        $c = imagecolorallocate($im, random_int(150, 220), random_int(150, 220), random_int(150, 220));
        imagesetpixel($im, random_int(0, $w - 1), random_int(0, $h - 1), $c);
    }
    for ($i = 0; $i < 6; $i++) {
        $c = imagecolorallocate($im, random_int(120, 200), random_int(120, 200), random_int(120, 200));
        imagesetthickness($im, random_int(1, 2));
        imageline($im, random_int(0, $w), random_int(0, $h), random_int(0, $w), random_int(0, $h), $c);
    }
    $font = ROOT_PATH . '/libs/fonts/DejaVuSans-Bold.ttf';
    $x = 12;
    for ($i = 0; $i < strlen($code); $i++) {
        $c = imagecolorallocate($im, random_int(20, 110), random_int(20, 90), random_int(40, 130));
        $size = random_int(20, 25);
        $angle = random_int(-25, 25);
        $y = random_int(36, 46);
        if (function_exists('imagettftext') && is_file($font)) {
            imagettftext($im, $size, $angle, $x, $y, $c, $font, $code[$i]);
        } else {
            imagestring($im, 5, $x, random_int(14, 24), $code[$i], $c);
        }
        $x += random_int(28, 32);
    }
    // A couple of lines over the text make OCR harder.
    for ($i = 0; $i < 2; $i++) {
        $c = imagecolorallocate($im, random_int(60, 140), random_int(60, 140), random_int(60, 140));
        imagesetthickness($im, 2);
        imageline($im, 0, random_int(15, $h - 15), $w, random_int(15, $h - 15), $c);
    }
    imagepng($im);
    imagedestroy($im);
}

/**
 * Verify the answer for a context. One-time: the challenge is destroyed
 * whether the answer is right or wrong. Valid for 10 minutes.
 */
function captchaCheck(string $ctx, ?string $answer = null): bool {
    $prov = captchaProvider();
    if ($prov === 'off') return true;
    $answer = trim((string)($answer ?? ($_POST['captcha'] ?? '')));
    if ($prov === 'turnstile') {
        if ($answer === '') return false;
        try {
            $ch = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
            curl_setopt_array($ch, [
                CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8,
                CURLOPT_POSTFIELDS => http_build_query([
                    'secret' => trim((string)getSetting('turnstile_secret', '')),
                    'response' => $answer, 'remoteip' => $_SERVER['REMOTE_ADDR'] ?? '',
                ]),
            ]);
            $r = json_decode((string)curl_exec($ch), true);
            return !empty($r['success']);
        } catch (Throwable $e) {
            error_log('turnstile verify: ' . $e->getMessage());
            return false;
        }
    }
    $c = $_SESSION['captcha'][$ctx] ?? null;
    unset($_SESSION['captcha'][$ctx]);
    if (!$c || $answer === '' || time() - (int)$c['t'] > 600) return false;
    return hash_equals($c['h'], hash('sha256', strtoupper($answer) . '|' . session_id()));
}

/** Standard message when the check fails. */
function captchaError(): string {
    return captchaProvider() === 'turnstile'
        ? 'Please complete the security check and try again.'
        : 'The security code was wrong or expired. Please type the new code shown in the picture.';
}

/** For JSON endpoints: stop with an error (and a refresh hint) if the check fails. */
function captchaRequireJson(string $ctx): void {
    if (!captchaCheck($ctx)) { jsonError(captchaError(), 400, ['captcha' => 'refresh']); }
}

/**
 * HTML for the challenge inside a form. Always yields a field named `captcha`.
 * Include assets/js/captcha.js on the page (captchaScripts()).
 */
function captchaField(string $ctx, string $label = 'Security check'): string {
    $prov = captchaProvider();
    if ($prov === 'off') return '';
    $id = 'cap_' . preg_replace('/[^a-z]/', '', $ctx);
    if ($prov === 'turnstile') {
        return '<div class="mb-3 ak-captcha" data-ctx="' . e($ctx) . '">'
             . '<div class="cf-turnstile" data-sitekey="' . e((string)getSetting('turnstile_site_key', '')) . '" data-callback="akTs_' . e($ctx) . '" data-expired-callback="akTsX_' . e($ctx) . '"></div>'
             . '<input type="hidden" name="captcha" id="' . $id . '"></div>';
    }
    $src = e(BASE_URL) . '/captcha.php?c=' . e($ctx);
    return '<div class="mb-3 ak-captcha" data-ctx="' . e($ctx) . '">'
         . '<label class="form-label small mb-1" for="' . $id . '"><i class="bi bi-shield-check"></i> ' . e($label) . '</label>'
         . '<div class="d-flex gap-2 align-items-center">'
         . '<img src="' . $src . '&amp;r=' . bin2hex(random_bytes(4)) . '" data-src="' . $src . '" alt="Security code" width="170" height="56" style="border-radius:8px;border:1px solid #e3e6ee;flex:0 0 auto" class="ak-captcha-img">'
         . '<button type="button" class="btn btn-outline-secondary btn-sm ak-captcha-refresh" title="New code" aria-label="Show a new code"><i class="bi bi-arrow-clockwise"></i></button>'
         . '</div>'
         . '<input type="text" name="captcha" id="' . $id . '" class="form-control mt-2 text-uppercase" maxlength="6" placeholder="Type the 5 characters" autocomplete="off" autocapitalize="characters" spellcheck="false" required>'
         . '</div>';
}

/** Script tags the page needs for captchaField(). */
function captchaScripts(): string {
    $out = '<script src="' . e(assetUrl('assets/js/captcha.js')) . '"></script>' . "\n";
    if (captchaProvider() === 'turnstile') {
        $out .= '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>' . "\n";
    }
    return $out;
}
