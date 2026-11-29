<?php
/**
 * ONE login page for everybody (also reachable as /login and /admin/login.php):
 *   - Super Admin e-mail + password → Admin panel
 *   - Restaurant mobile / e-mail + password, or OTP → Restaurant panel
 * The account type is decided only by which credentials match.
 */
require_once dirname(__DIR__) . '/config/config.php';
if (isSuperAdmin() && empty($_SESSION['impersonated_by'])) { redirect(BASE_URL . '/admin/index.php'); }
if (isClient()) { redirect(BASE_URL . '/client/index.php'); }

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    $mode = $_POST['mode'] ?? 'password';
    $login = trim($_POST['login'] ?? '');
    $ident = 'client:' . $login;

    if ($mode !== 'otp' && !captchaCheck('login')) {
        // Bot check first (password logins; OTP logins were checked when the OTP was sent).
        $error = captchaError();
    } elseif (isLoginLocked($ident)) {
        $error = __('account_locked');
    } elseif ($mode === 'otp') {
        $otp = trim($_POST['otp'] ?? '');
        // One field, both channels. The OTP row is keyed by whatever identifier
        // api/auth.php sent the code to: a lowercased e-mail or a 10-digit mobile.
        if (strpos($login, '@') !== false) {
            $login  = strtolower($login);
            $tenant = db_one('SELECT * FROM ' . tbl('tenants') . ' WHERE email = :e', [':e' => $login]);
        } else {
            $login  = normalizeMobile($login); // match how the OTP was sent/stored
            $tenant = db_one('SELECT * FROM ' . tbl('tenants') . ' WHERE mobile = :m', [':m' => $login]);
        }
        if ($tenant && verifyOtp($login, $otp, 'login')) {
            doClientLogin($tenant, $ident);
        } else { recordFailedLogin($ident); $error = 'Invalid or expired OTP.'; }
    } elseif (strpos($login, '@') !== false && !isLoginLocked('admin:' . strtolower($login))
              && ($admin = db_one('SELECT * FROM ' . tbl('super_admins') . ' WHERE email = :e AND status = 1', [':e' => strtolower($login)]))
              && password_verify($_POST['password'] ?? '', $admin['password'])) {
        // Super Admin credentials → Admin panel (same checks as the old admin login).
        clearLoginAttempts($ident);
        clearLoginAttempts('admin:' . strtolower($login));
        regenerateSession();
        $_SESSION['admin_id']   = (int)$admin['id'];
        $_SESSION['admin_name'] = $admin['name'];
        logActivity('super_admin', (int)$admin['id'], 'Logged in');
        redirect(BASE_URL . '/admin/index.php');
    } else {
        // Password mode: match by mobile OR email. Mobile is normalised so
        // "+91 99781 23146", "099781..." and "9978123146" all resolve.
        $asMobile = strpos($login, '@') === false ? normalizeMobile($login) : '';
        $tenant = db_one(
            'SELECT * FROM ' . tbl('tenants') . ' WHERE email = :e OR mobile = :m OR mobile = :n LIMIT 1',
            [':e' => strtolower($login), ':m' => $login, ':n' => $asMobile !== '' ? $asMobile : $login]
        );
        if ($tenant && password_verify($_POST['password'] ?? '', $tenant['password'])) {
            doClientLogin($tenant, $ident);
        } else {
            recordFailedLogin($ident);
            if (strpos($login, '@') !== false) { recordFailedLogin('admin:' . strtolower($login)); } // admin lock-out stays effective
            $error = __('invalid_login');
        }
    }
}

function doClientLogin(array $tenant, string $ident): void {
    clearLoginAttempts($ident);
    regenerateSession();
    $_SESSION['tenant_id'] = (int)$tenant['id'];
    $_SESSION['lang'] = $tenant['language'] ?: 'en';
    logActivity('tenant', (int)$tenant['id'], 'Client logged in');
    // First login -> onboarding wizard.
    redirect(BASE_URL . ($tenant['onboarded'] ? '/client/index.php' : '/client/onboarding.php'));
}
$siteName = getSetting('site_name', 'AK Menu System');
?>
<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow">
<meta name="csrf-token" content="<?= e(csrfToken()) ?>"><meta name="base-url" content="<?= e(BASE_URL) ?>">
<title>Login · <?= e($siteName) ?></title>
<link rel="manifest" href="<?= e(BASE_URL) ?>/client/manifest.php">
<link rel="icon" href="<?= e(BASE_URL) ?>/assets/img/icon-192.png">
<link rel="apple-touch-icon" href="<?= e(BASE_URL) ?>/assets/img/icon-192.png">
<script>if('serviceWorker' in navigator){navigator.serviceWorker.register('<?= e(BASE_URL) ?>/client/sw.js',{scope:'<?= e(BASE_URL) ?>/client/'}).catch(function(){});}</script>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<style>body{background:linear-gradient(135deg,#e63946,#f1a208);min-height:100vh;display:flex;align-items:center;font-family:system-ui}
.login-card{max-width:400px;margin:auto;border-radius:16px;border:0;box-shadow:0 20px 60px rgba(0,0,0,.3)}</style>
</head><body>
<div class="container"><div class="card login-card p-4">
  <div class="text-center mb-3"><i class="bi bi-shop text-danger" style="font-size:2.5rem"></i>
    <h5 class="mt-2 mb-0"><?= e($siteName) ?> Login</h5><small class="text-muted">Restaurant owners &amp; admin — one login</small></div>
  <?php if ($error): ?><div class="alert alert-danger py-2 small"><?= e($error) ?></div><?php endif; ?>
  <ul class="nav nav-pills nav-justified mb-3" role="tablist">
    <li class="nav-item"><button class="nav-link active" data-bs-toggle="pill" data-bs-target="#pw">Password</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#otp">OTP</button></li>
  </ul>
  <div class="tab-content">
    <div class="tab-pane fade show active" id="pw">
      <form method="post"><?= csrfField() ?><input type="hidden" name="mode" value="password">
        <div class="mb-3"><label class="form-label">Mobile / Email</label><input name="login" class="form-control" required autocomplete="username"></div>
        <div class="mb-1"><label class="form-label">Password</label><input name="password" type="password" class="form-control" required></div>
        <div class="mb-3 text-end">
          <a href="<?= e(BASE_URL) ?>/client/forgot_password.php" class="small text-decoration-none">Forgot password?</a>
        </div>
        <?= captchaField('login') ?>
        <button class="btn btn-danger w-100">Login</button></form>
    </div>
    <div class="tab-pane fade" id="otp">
      <form method="post" novalidate onsubmit="return this.login.value.trim() !== '' && this.otp.value.trim() !== ''"><?= csrfField() ?><input type="hidden" name="mode" value="otp">
        <div class="mb-2"><label class="form-label">Registered Mobile or Email</label>
          <div class="input-group"><input name="login" id="otpMobile" class="form-control" placeholder="Mobile or email" required>
            <button type="button" class="btn btn-outline-danger" id="sendOtpBtn" onclick="sendOtp()">Send OTP</button></div></div>
        <?= captchaField('otp', 'Security check (needed to send the OTP)') ?>
        <div id="otpMsg" class="small mb-2" style="display:none"></div>
        <div class="mb-3"><label class="form-label">Enter OTP</label>
          <input name="otp" class="form-control text-center" inputmode="numeric" maxlength="6" placeholder="6-digit code" autocomplete="one-time-code" required></div>
        <button class="btn btn-danger w-100">Verify &amp; Login</button></form>
    </div>
  </div>
  <div class="text-center mt-3 pt-2 border-top">
    <span class="text-muted small">New restaurant?</span>
    <a href="<?= e(BASE_URL) ?>/signup.php" class="fw-semibold text-decoration-none">Sign up free →</a>
  </div>
</div></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(assetUrl('assets/js/app.js')) ?>"></script>
<?= captchaScripts() ?>
<script>
const otpBtn = document.getElementById('sendOtpBtn');
const otpMsg = document.getElementById('otpMsg');
let otpTimer = null;

function showOtpMsg(text, ok){
  otpMsg.style.display = 'block';
  otpMsg.className = 'small mb-2 alert py-2 ' + (ok ? 'alert-success' : 'alert-danger');
  otpMsg.innerHTML = (ok ? '<i class="bi bi-check-circle"></i> ' : '<i class="bi bi-exclamation-circle"></i> ') + text;
}
function startCooldown(sec){
  let left = sec;
  otpBtn.disabled = true;
  const tick = () => {
    otpBtn.textContent = 'Resend in ' + left + 's';
    if(left-- <= 0){ clearInterval(otpTimer); otpBtn.disabled = false; otpBtn.textContent = 'Resend OTP'; }
  };
  tick(); otpTimer = setInterval(tick, 1000);
}
function sendOtp(){
  const m = (document.getElementById('otpMobile').value || '').trim();
  if(!m){ showOtpMsg('Please enter your registered mobile number or e-mail address.', false); return; }
  otpBtn.disabled = true; otpBtn.textContent = 'Sending…';
  // `login` carries either channel; `mobile` kept so older cached pages still work.
  AK.post('<?= e(BASE_URL) ?>/api/auth.php?action=send_otp', {login:m, mobile:m, captcha: AKCaptcha.value('otp')}).then(r=>{
    AKCaptcha.reset('otp'); // each security code works once
    if(r && r.status === 'success'){
      showOtpMsg((r.message || 'OTP sent.'), true);
      startCooldown((r.data && r.data.cooldown) ? r.data.cooldown : 30);
    } else {
      showOtpMsg((r && r.message) || 'Could not send OTP. Please try again.', false);
      // If the server returned a cooldown (429), respect it; else re-enable.
      if(r && r.data && r.data.cooldown){ startCooldown(r.data.cooldown); }
      else { otpBtn.disabled = false; otpBtn.textContent = 'Send OTP'; }
    }
  }).catch(()=>{ AKCaptcha.reset('otp'); showOtpMsg('Network error. Please try again.', false); otpBtn.disabled = false; otpBtn.textContent = 'Send OTP'; });
}
</script>
<?= akEarnScriptTag() ?>
</body></html>
