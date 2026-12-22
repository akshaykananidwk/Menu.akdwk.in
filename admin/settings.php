<?php
/**
 * Admin › White-label / Global Settings.
 * Tabbed form (Bootstrap nav-tabs). All values live in the `settings` table
 * and are read via getSetting() / written via setSetting(). Self-POST handler.
 */
require_once dirname(__DIR__) . '/config/config.php';
requireAdmin();

// ---- POST handler (save all settings) ---------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    if (!isSuperAdmin()) { http_response_code(403); die('Forbidden'); }

    // Scalar text/select/color/textarea keys that map 1:1 to POST fields.
    $textKeys = [
        // Branding
        'site_name', 'tagline', 'footer_text', 'powered_by',
        // Appearance
        'primary_color', 'secondary_color', 'accent_color', 'theme_mode', 'font_family',
        // Contact
        'contact_email', 'support_whatsapp', 'support_call_number',
        // SMTP / e-mail
        'smtp_host', 'smtp_port', 'smtp_user', 'smtp_pass', 'smtp_from_name',
        'smtp_from_email', 'smtp_reply_to', 'smtp_secure', 'smtp_enabled',
        // AI
        'gemini_api_key', 'gemini_model', 'gemini_monthly_limit', 'ai_cost_per_call',
        'ai_chatbot_enabled', 'ai_chatbot_daily_cap',
        // Payments
        'razorpay_key_id', 'razorpay_secret', 'razorpay_webhook_secret',
        'upi_id', 'upi_number', 'upi_payee_name',
        // Security (CAPTCHA)
        'captcha_provider', 'turnstile_site_key', 'turnstile_secret',
        // Localization
        'currency', 'timezone', 'date_format', 'default_language',
        // Legal
        'terms_content', 'privacy_content', 'refund_content', 'shipping_content',
        'contact_content', 'legal_business_name', 'business_address',
        // Marketing (v1.19): SMS gateway, WhatsApp bot number, campaign limit
        'sms_enabled', 'sms_api_url', 'sms_method', 'sms_body', 'sms_header', 'sms_sender',
        'wa_bot_number', 'mkt_month_limit',
    ];
    foreach ($textKeys as $k) {
        if (array_key_exists($k, $_POST)) {
            setSetting($k, is_string($_POST[$k]) ? trim($_POST[$k]) : $_POST[$k]);
        }
    }

    // File uploads: only replace when a new file is actually provided.
    if (!empty($_FILES['logo']['name'])) {
        $p = uploadImage($_FILES['logo'], 'logos');
        if ($p) { setSetting('logo', $p); }
    }
    if (!empty($_FILES['favicon']['name'])) {
        $p = uploadImage($_FILES['favicon'], 'logos');
        if ($p) { setSetting('favicon', $p); }
    }

    logActivity('super_admin', $_SESSION['admin_id'] ?? null, 'Updated global settings');
    redirect(BASE_URL . '/admin/settings.php?saved=1');
}

// ---- Load current values ----------------------------------------------------
$saved = isset($_GET['saved']);
$v = function (string $k, $d = '') { return getSetting($k, $d); };
$logo    = getSetting('logo', '');
$favicon = getSetting('favicon', '');

$fonts = ['Poppins', 'Inter', 'Roboto', 'Montserrat', 'Lato', 'Open Sans', 'Nunito', 'Playfair Display'];
$timezones = ['Asia/Kolkata', 'Asia/Dubai', 'UTC', 'America/New_York', 'Europe/London', 'Asia/Singapore'];

$pageTitle = 'Settings';
$activeNav = 'settings';
require __DIR__ . '/_header.php';
?>
<?php if ($saved): ?>
  <div class="alert alert-success alert-dismissible fade show" role="alert">
    <i class="bi bi-check-circle"></i> Settings saved successfully.
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
  </div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" class="card border-0 shadow-sm">
  <?= csrfField() ?>
  <div class="card-body">
    <ul class="nav nav-tabs mb-3" role="tablist">
      <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-branding" type="button">Branding</button></li>
      <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-appearance" type="button">Appearance</button></li>
      <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-contact" type="button">Contact</button></li>
      <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-smtp" type="button">SMTP</button></li>
      <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-ai" type="button">AI</button></li>
      <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-payments" type="button">Payments</button></li>
      <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-localization" type="button">Localization</button></li>
      <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-legal" type="button">Legal</button></li>
      <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-security" type="button">Security</button></li>
      <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-marketing" type="button">Marketing</button></li>
    </ul>

    <div class="tab-content">
      <!-- Branding -->
      <div class="tab-pane fade show active" id="tab-branding">
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label">Site Name</label>
            <input name="site_name" class="form-control" value="<?= e($v('site_name')) ?>">
          </div>
          <div class="col-md-6">
            <label class="form-label">Tagline</label>
            <input name="tagline" class="form-control" value="<?= e($v('tagline')) ?>">
          </div>
          <div class="col-md-6">
            <label class="form-label">Logo</label>
            <?php if ($logo): ?><div class="mb-2"><img src="<?= e(BASE_URL . '/' . $logo) ?>" alt="logo" style="max-height:48px"></div><?php endif; ?>
            <input type="file" name="logo" accept="image/*" class="form-control">
          </div>
          <div class="col-md-6">
            <label class="form-label">Favicon</label>
            <?php if ($favicon): ?><div class="mb-2"><img src="<?= e(BASE_URL . '/' . $favicon) ?>" alt="favicon" style="max-height:32px"></div><?php endif; ?>
            <input type="file" name="favicon" accept="image/*" class="form-control">
          </div>
          <div class="col-md-6">
            <label class="form-label">Footer Text</label>
            <input name="footer_text" class="form-control" value="<?= e($v('footer_text')) ?>">
          </div>
          <div class="col-md-6">
            <label class="form-label">Powered By</label>
            <input name="powered_by" class="form-control" value="<?= e($v('powered_by')) ?>">
          </div>
        </div>
      </div>

      <!-- Appearance -->
      <div class="tab-pane fade" id="tab-appearance">
        <div class="row g-3">
          <div class="col-md-4">
            <label class="form-label">Primary Color</label>
            <input type="color" name="primary_color" class="form-control form-control-color" value="<?= e($v('primary_color', '#e63946')) ?>">
          </div>
          <div class="col-md-4">
            <label class="form-label">Secondary Color</label>
            <input type="color" name="secondary_color" class="form-control form-control-color" value="<?= e($v('secondary_color', '#1d3557')) ?>">
          </div>
          <div class="col-md-4">
            <label class="form-label">Accent Color</label>
            <input type="color" name="accent_color" class="form-control form-control-color" value="<?= e($v('accent_color', '#f1a208')) ?>">
          </div>
          <div class="col-md-6">
            <label class="form-label">Theme Mode</label>
            <select name="theme_mode" class="form-select">
              <?php foreach (['light', 'dark', 'auto'] as $tm): ?>
                <option value="<?= e($tm) ?>" <?= $v('theme_mode', 'light') === $tm ? 'selected' : '' ?>><?= ucfirst($tm) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label">Font Family</label>
            <select name="font_family" class="form-select">
              <?php foreach ($fonts as $f): ?>
                <option value="<?= e($f) ?>" <?= $v('font_family', 'Poppins') === $f ? 'selected' : '' ?>><?= e($f) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
      </div>

      <!-- Contact -->
      <div class="tab-pane fade" id="tab-contact">
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label">Contact Email</label>
            <input type="email" name="contact_email" class="form-control" value="<?= e($v('contact_email')) ?>">
          </div>
          <div class="col-md-6">
            <label class="form-label">Support WhatsApp</label>
            <input name="support_whatsapp" class="form-control" value="<?= e($v('support_whatsapp')) ?>">
          </div>
          <div class="col-md-6">
            <label class="form-label">Support call number <span class="text-muted small">(optional)</span></label>
            <input name="support_call_number" class="form-control" value="<?= e($v('support_call_number')) ?>" placeholder="+91 98xxxxxxxx">
            <div class="form-text">Shows a "Call us" button on the home page, landing pages and Contact page. Leave empty to hide it.</div>
          </div>
        </div>
      </div>

      <!-- SMTP / E-mail -->
      <div class="tab-pane fade" id="tab-smtp">
        <div class="alert alert-light border small">
          <strong><i class="bi bi-envelope-check"></i> What e-mail powers:</strong>
          the welcome mail after signup, “Forgot password” reset links, login OTPs by e-mail,
          and the “password was changed” security notice.
          <br>Current transport: <strong><?= e(mailerTransportLabel()) ?></strong>
          <?php if (!mailerHasSmtp()): ?>
            <span class="text-warning-emphasis">— fill in the host below for reliable delivery.</span>
          <?php endif; ?>
        </div>

        <div class="row g-3">
          <div class="col-12">
            <div class="form-check form-switch">
              <input type="hidden" name="smtp_enabled" value="0">
              <input class="form-check-input" type="checkbox" role="switch" id="smtpEnabled"
                     name="smtp_enabled" value="1" <?= $v('smtp_enabled','1') !== '0' ? 'checked' : '' ?>>
              <label class="form-check-label" for="smtpEnabled">
                <strong>E-mail sending is ON</strong>
                <span class="text-muted small d-block">Turn this off to stop every outgoing e-mail without losing your settings.</span>
              </label>
            </div>
          </div>

          <div class="col-md-6">
            <label class="form-label">SMTP Host <span class="text-muted small">e.g. smtp.gmail.com, mail.yourdomain.com</span></label>
            <input name="smtp_host" class="form-control" value="<?= e($v('smtp_host')) ?>" placeholder="smtp.gmail.com">
          </div>
          <div class="col-md-3">
            <label class="form-label">Port</label>
            <input name="smtp_port" class="form-control" value="<?= e($v('smtp_port', '587')) ?>" placeholder="587">
          </div>
          <div class="col-md-3">
            <label class="form-label">Encryption</label>
            <?php $sec = $v('smtp_secure', ''); ?>
            <select name="smtp_secure" class="form-select">
              <option value="tls"  <?= $sec === 'tls'  ? 'selected' : '' ?>>STARTTLS (port 587)</option>
              <option value="ssl"  <?= $sec === 'ssl'  ? 'selected' : '' ?>>SSL / TLS (port 465)</option>
              <option value="none" <?= $sec === 'none' ? 'selected' : '' ?>>None (port 25)</option>
            </select>
          </div>

          <div class="col-md-6">
            <label class="form-label">SMTP Username</label>
            <input name="smtp_user" class="form-control" value="<?= e($v('smtp_user')) ?>" autocomplete="off" placeholder="Usually the full e-mail address">
          </div>
          <div class="col-md-6">
            <label class="form-label">SMTP Password <span class="text-muted small">(Gmail: use an App Password)</span></label>
            <input type="password" name="smtp_pass" class="form-control" value="<?= e($v('smtp_pass')) ?>" autocomplete="new-password">
          </div>

          <div class="col-md-6">
            <label class="form-label">From E-mail <span class="text-danger">*</span></label>
            <input type="email" name="smtp_from_email" class="form-control" value="<?= e($v('smtp_from_email')) ?>" placeholder="noreply@yourdomain.com">
            <div class="form-text">Must be an address this SMTP account is allowed to send as, or the relay will reject it.</div>
          </div>
          <div class="col-md-6">
            <label class="form-label">From Name</label>
            <input name="smtp_from_name" class="form-control" value="<?= e($v('smtp_from_name')) ?>" placeholder="<?= e($v('site_name','AK Menu System')) ?>">
          </div>
          <div class="col-md-6">
            <label class="form-label">Reply-To <span class="text-muted small">(optional)</span></label>
            <input type="email" name="smtp_reply_to" class="form-control" value="<?= e($v('smtp_reply_to')) ?>" placeholder="support@yourdomain.com">
          </div>

          <div class="col-12">
            <hr>
            <label class="form-label fw-semibold">Send a test e-mail</label>
            <div class="input-group" style="max-width:520px">
              <input type="email" id="testMailTo" class="form-control" placeholder="your@email.com"
                     value="<?= e($v('contact_email')) ?>">
              <button type="button" class="btn btn-outline-primary" id="testMailBtn" onclick="sendTestMail()">
                <i class="bi bi-send"></i> Send test
              </button>
            </div>
            <div class="form-text">Save your settings first — the test uses the saved values, not what is on screen.</div>
            <div id="testMailResult" class="mt-2 small" style="display:none"></div>
            <a href="<?= e(BASE_URL) ?>/admin/emails.php" class="small d-inline-block mt-2">
              <i class="bi bi-list-ul"></i> Open the e-mail log (every message, with the exact server reply)
            </a>
          </div>
        </div>
      </div>

      <!-- AI -->
      <div class="tab-pane fade" id="tab-ai">
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label">Gemini API Key</label>
            <input type="password" name="gemini_api_key" class="form-control" value="<?= e($v('gemini_api_key')) ?>" autocomplete="new-password">
          </div>
          <div class="col-md-6">
            <label class="form-label">Gemini Model</label>
            <input name="gemini_model" id="geminiModel" class="form-control" list="geminiModelList" value="<?= e($v('gemini_model', 'gemini-2.5-flash')) ?>">
            <datalist id="geminiModelList"></datalist>
            <div class="form-text">Google retires model names over time. If a model stops working the system auto-falls back to a working one. Use “Load models” to see what your key supports.</div>
          </div>
          <div class="col-md-6">
            <label class="form-label">Monthly Limit (calls)</label>
            <input type="number" name="gemini_monthly_limit" class="form-control" value="<?= e($v('gemini_monthly_limit', '1000')) ?>">
          </div>
          <div class="col-md-6">
            <label class="form-label">AI Cost Per Call</label>
            <input type="number" step="0.01" name="ai_cost_per_call" class="form-control" value="<?= e($v('ai_cost_per_call', '0.50')) ?>">
          </div>
        </div>

        <hr class="my-4">
        <h6 class="fw-semibold"><i class="bi bi-robot"></i> Menu Chatbot (customer-facing)</h6>
        <p class="text-muted small mb-2">A floating assistant on every restaurant menu that answers diners' questions (“what's Jain?”, “anything under ₹200?”) from that restaurant's own menu. Runs on <strong>your</strong> Gemini key, so its cost shows in AI Usage. Off by default — turn on when you're ready to pay for it.</p>
        <div class="row g-3">
          <div class="col-md-6">
            <div class="form-check form-switch mt-2">
              <input type="hidden" name="ai_chatbot_enabled" value="0">
              <input class="form-check-input" type="checkbox" role="switch" id="aiChatbot" name="ai_chatbot_enabled" value="1" <?= $v('ai_chatbot_enabled')==='1' ? 'checked' : '' ?>>
              <label class="form-check-label" for="aiChatbot">Enable the menu chatbot on all restaurant menus</label>
            </div>
          </div>
          <div class="col-md-6">
            <label class="form-label">Daily question cap per restaurant</label>
            <input type="number" min="10" name="ai_chatbot_daily_cap" class="form-control" value="<?= e($v('ai_chatbot_daily_cap', '300')) ?>">
            <div class="form-text">Hard limit to protect against runaway cost. Beyond this the chatbot politely asks the diner to try later.</div>
          </div>
        </div>

        <!-- ===== Live Gemini test tool ===== -->
        <hr class="my-4">
        <h6 class="fw-semibold"><i class="bi bi-magic"></i> Test Gemini API</h6>
        <p class="text-muted small mb-2">Save your key first, then send a test message below to check the API really works and see the reply. Buttons here do not submit the settings form.</p>
        <div class="d-flex gap-2 mb-2 flex-wrap">
          <button type="button" class="btn btn-sm btn-outline-secondary" id="btnLoadModels"><i class="bi bi-list-ul"></i> Load available models</button>
        </div>
        <div class="mb-2">
          <textarea id="geminiTestPrompt" class="form-control" rows="2" placeholder="Type a test message, e.g. Say hello in Gujarati">Say hello in English and Gujarati.</textarea>
        </div>
        <button type="button" class="btn btn-primary btn-sm" id="btnGeminiTest"><i class="bi bi-send"></i> Send Test</button>
        <div id="geminiTestResult" class="mt-3"></div>
      </div>

      <!-- Payments -->
      <div class="tab-pane fade" id="tab-payments">
        <h6 class="fw-semibold mb-2"><i class="bi bi-phone"></i> Manual / UPI (offline) — used for subscription payments</h6>
        <p class="text-muted small mb-3">Clients who pay by GPay/UPI see this. If you leave Razorpay blank, only this offline option is shown on the client Plans page.</p>
        <div class="row g-3">
          <div class="col-md-4">
            <label class="form-label">UPI Number (GPay/PhonePe)</label>
            <input name="upi_number" class="form-control" value="<?= e($v('upi_number', '9978123146')) ?>" placeholder="9978123146">
            <div class="form-text">Clients GPay here &amp; send the screenshot on WhatsApp.</div>
          </div>
          <div class="col-md-4">
            <label class="form-label">UPI ID / VPA (optional)</label>
            <input name="upi_id" class="form-control" value="<?= e($v('upi_id')) ?>" placeholder="name@okhdfcbank">
            <div class="form-text">Enables a scan-to-pay UPI QR with the exact amount.</div>
          </div>
          <div class="col-md-4">
            <label class="form-label">Payee Name</label>
            <input name="upi_payee_name" class="form-control" value="<?= e($v('upi_payee_name', $v('site_name'))) ?>">
          </div>
        </div>
        <hr class="my-4">
        <h6 class="fw-semibold mb-2"><i class="bi bi-credit-card"></i> Razorpay (online) — optional</h6>
        <p class="text-muted small mb-3">Fill both fields to let clients pay online and get activated instantly.</p>
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label">Razorpay Key ID</label>
            <input name="razorpay_key_id" class="form-control" value="<?= e($v('razorpay_key_id')) ?>">
          </div>
          <div class="col-md-6">
            <label class="form-label">Razorpay Secret</label>
            <input type="password" name="razorpay_secret" class="form-control" value="<?= e($v('razorpay_secret')) ?>" autocomplete="new-password">
          </div>
          <div class="col-12">
            <label class="form-label">Webhook URL <span class="text-muted small">(paste this in Razorpay → Settings → Webhooks)</span></label>
            <div class="input-group">
              <input class="form-control" id="rzpWebhookUrl" readonly value="<?= e(rtrim(BASE_URL, '/')) ?>/api/razorpay_webhook.php">
              <button class="btn btn-outline-secondary" type="button" onclick="navigator.clipboard.writeText(document.getElementById('rzpWebhookUrl').value);AK.toast('success','Copied')"><i class="bi bi-clipboard"></i> Copy</button>
            </div>
            <div class="form-text">Active events: <b>payment.captured</b> and <b>order.paid</b>. If the client closes the page right after paying, the webhook still activates their plan.</div>
          </div>
          <div class="col-md-6">
            <label class="form-label">Webhook Secret</label>
            <input type="password" name="razorpay_webhook_secret" class="form-control" value="<?= e($v('razorpay_webhook_secret')) ?>" autocomplete="new-password" placeholder="Same secret you type in Razorpay">
          </div>
        </div>
      </div>

      <!-- Localization -->
      <div class="tab-pane fade" id="tab-localization">
        <div class="row g-3">
          <div class="col-md-3">
            <label class="form-label">Currency Symbol</label>
            <input name="currency" class="form-control" value="<?= e($v('currency', '₹')) ?>">
          </div>
          <div class="col-md-3">
            <label class="form-label">Timezone</label>
            <select name="timezone" class="form-select">
              <?php foreach ($timezones as $tz): ?>
                <option value="<?= e($tz) ?>" <?= $v('timezone', 'Asia/Kolkata') === $tz ? 'selected' : '' ?>><?= e($tz) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label">Date Format</label>
            <input name="date_format" class="form-control" value="<?= e($v('date_format', 'd-m-Y')) ?>">
          </div>
          <div class="col-md-3">
            <label class="form-label">Default Language</label>
            <select name="default_language" class="form-select">
              <option value="en" <?= $v('default_language', 'en') === 'en' ? 'selected' : '' ?>>English</option>
              <option value="gu" <?= $v('default_language', 'en') === 'gu' ? 'selected' : '' ?>>ગુજરાતી</option>
            </select>
          </div>
        </div>
      </div>

      <!-- Security -->
      <div class="tab-pane fade" id="tab-security">
        <h6 class="fw-semibold mb-2"><i class="bi bi-shield-check"></i> Bot protection (CAPTCHA)</h6>
        <p class="text-muted small">Shown on login, "Send OTP", forgot password and new sign-up, so scripts and bots cannot log in, create accounts or spend your WhatsApp/e-mail OTP credits. Staff PIN logins (waiter / kitchen / reception) never show it.</p>
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label">CAPTCHA type</label>
            <?php $cp = $v('captcha_provider') ?: 'builtin'; ?>
            <select name="captcha_provider" class="form-select">
              <option value="builtin" <?= $cp === 'builtin' ? 'selected' : '' ?>>Built-in picture code (recommended, no setup)</option>
              <option value="turnstile" <?= $cp === 'turnstile' ? 'selected' : '' ?>>Cloudflare Turnstile (needs the 2 keys below)</option>
              <option value="off" <?= $cp === 'off' ? 'selected' : '' ?>>Off (not recommended)</option>
            </select>
            <div class="form-text">If Turnstile is chosen but a key is missing, the built-in code is used automatically.</div>
          </div>
          <div class="col-md-6"></div>
          <div class="col-md-6">
            <label class="form-label">Turnstile Site Key</label>
            <input name="turnstile_site_key" class="form-control" value="<?= e($v('turnstile_site_key')) ?>" autocomplete="off">
          </div>
          <div class="col-md-6">
            <label class="form-label">Turnstile Secret Key</label>
            <input type="password" name="turnstile_secret" class="form-control" value="<?= e($v('turnstile_secret')) ?>" autocomplete="new-password">
          </div>
          <div class="col-12"><div class="form-text">Free keys: dash.cloudflare.com → Turnstile → Add site → domain <code>menu.akdwk.in</code>.</div></div>
        </div>
      </div>

      <!-- Marketing (v1.19) -->
      <div class="tab-pane fade" id="tab-marketing">
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label">WhatsApp bot number</label>
            <input name="wa_bot_number" class="form-control" placeholder="919876543210" value="<?= e($v('wa_bot_number')) ?>">
            <div class="form-text">The number connected to your WhatsApp gateway (with country code). Restaurants get a "send MENU &lt;their-slug&gt;" link for it; replies come from the webhook.</div>
          </div>
          <div class="col-md-6">
            <label class="form-label">Campaign messages per restaurant / month</label>
            <input type="number" min="0" name="mkt_month_limit" class="form-control" value="<?= e($v('mkt_month_limit') !== '' ? $v('mkt_month_limit') : '1000') ?>">
            <div class="form-text">WhatsApp + SMS campaign messages.</div>
          </div>
          <div class="col-12"><hr class="my-1"><h6 class="mb-0">SMS gateway (optional)</h6>
            <div class="form-text">Any HTTP SMS API (MSG91, Fast2SMS, Textlocal, your local provider…). In India promotional SMS needs a DLT-registered sender and template — get them from your provider.</div></div>
          <div class="col-md-3">
            <label class="form-label">SMS</label>
            <select name="sms_enabled" class="form-select"><option value="0">Off</option><option value="1" <?= $v('sms_enabled') === '1' ? 'selected' : '' ?>>On</option></select>
          </div>
          <div class="col-md-3">
            <label class="form-label">Method</label>
            <select name="sms_method" class="form-select"><option>GET</option><option <?= $v('sms_method') === 'POST' ? 'selected' : '' ?>>POST</option></select>
          </div>
          <div class="col-md-6">
            <label class="form-label">Sender ID</label>
            <input name="sms_sender" class="form-control" value="<?= e($v('sms_sender')) ?>">
          </div>
          <div class="col-12">
            <label class="form-label">API URL</label>
            <input name="sms_api_url" class="form-control font-monospace" placeholder="https://api.provider.com/send?apikey=XXXX&to={mobile91}&sender={sender}&text={message}" value="<?= e($v('sms_api_url')) ?>">
            <div class="form-text">Placeholders: <code>{mobile}</code> <code>{mobile91}</code> <code>{sender}</code> <code>{message}</code> (URL-encoded automatically).</div>
          </div>
          <div class="col-md-8">
            <label class="form-label">POST body (for POST)</label>
            <textarea name="sms_body" rows="3" class="form-control font-monospace" placeholder='{"to":"{mobile91}","sender":"{sender}","message":"{message}"}'><?= e($v('sms_body')) ?></textarea>
          </div>
          <div class="col-md-4">
            <label class="form-label">Extra header</label>
            <input name="sms_header" class="form-control font-monospace" placeholder="authkey: XXXX" value="<?= e($v('sms_header')) ?>">
          </div>
        </div>
      </div>

      <!-- Legal -->
      <div class="tab-pane fade" id="tab-legal">
        <div class="row g-3">
          <div class="col-12">
            <div class="alert alert-info small mb-0">These pages are public at <b>/terms</b>, <b>/privacy</b>, <b>/refund</b>, <b>/shipping</b> and <b>/contact</b>, and are linked in the website footer. Razorpay checks them before activating your account. Leave a box empty to use the ready-made default text.</div>
          </div>
          <div class="col-md-6">
            <label class="form-label">Legal business name (as on PAN / GST)</label>
            <input name="legal_business_name" class="form-control" value="<?= e($v('legal_business_name')) ?>" placeholder="e.g. AK Digital Works">
          </div>
          <div class="col-md-6">
            <label class="form-label">Business address</label>
            <textarea name="business_address" class="form-control" rows="2"><?= e($v('business_address')) ?></textarea>
          </div>
          <div class="col-12">
            <label class="form-label">Terms &amp; Conditions</label>
            <textarea name="terms_content" class="form-control" rows="8"><?= e($v('terms_content')) ?></textarea>
          </div>
          <div class="col-12">
            <label class="form-label">Privacy Policy</label>
            <textarea name="privacy_content" class="form-control" rows="8"><?= e($v('privacy_content')) ?></textarea>
          </div>
          <div class="col-12">
            <label class="form-label">Cancellation &amp; Refund Policy</label>
            <textarea name="refund_content" class="form-control" rows="6"><?= e($v('refund_content')) ?></textarea>
          </div>
          <div class="col-12">
            <label class="form-label">Shipping &amp; Delivery Policy</label>
            <textarea name="shipping_content" class="form-control" rows="4"><?= e($v('shipping_content')) ?></textarea>
          </div>
          <div class="col-12">
            <label class="form-label">Contact Us — extra text (optional)</label>
            <textarea name="contact_content" class="form-control" rows="3"><?= e($v('contact_content')) ?></textarea>
          </div>
        </div>
      </div>
    </div>
  </div>
  <div class="card-footer bg-white text-end">
    <button class="btn btn-primary"><i class="bi bi-save"></i> Save Settings</button>
  </div>
</form>

<script>
// ---- Gemini live test tool (Settings → AI) ----
(function () {
  const base = '<?= e(BASE_URL) ?>';
  const resultBox = document.getElementById('geminiTestResult');
  const setResult = (html) => { if (resultBox) resultBox.innerHTML = html; };

  // Send a test prompt and show the reply (or the real error).
  document.getElementById('btnGeminiTest')?.addEventListener('click', function () {
    const btn = this; const prompt = document.getElementById('geminiTestPrompt').value;
    btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Testing...';
    setResult('<div class="text-muted small">Contacting Gemini…</div>');
    AK.post(base + '/api/gemini_test.php?action=test', { prompt })
      .then(res => {
        if (res.status === 'success') {
          setResult('<div class="alert alert-success"><div class="small text-muted mb-1">✅ Working · model: <b>' +
            (res.data.model || '') + '</b></div><div style="white-space:pre-wrap">' +
            (res.data.reply ? res.data.reply.replace(/[<>&]/g, c => ({'<':'&lt;','>':'&gt;','&':'&amp;'}[c])) : '') + '</div></div>');
        } else {
          setResult('<div class="alert alert-danger"><b>Failed:</b> ' +
            (res.message || 'Unknown error').replace(/[<>]/g, '') + '</div>');
        }
      })
      .catch(() => setResult('<div class="alert alert-danger">Request failed.</div>'))
      .finally(() => { btn.disabled = false; btn.innerHTML = '<i class="bi bi-send"></i> Send Test'; });
  });

  // Load the models the key can actually use into the datalist.
  document.getElementById('btnLoadModels')?.addEventListener('click', function () {
    const btn = this; btn.disabled = true;
    AK.post(base + '/api/gemini_test.php?action=models', {})
      .then(res => {
        if (res.status === 'success' && res.data.models) {
          const dl = document.getElementById('geminiModelList');
          dl.innerHTML = res.data.models.map(m => '<option value="' + m + '">').join('');
          AK.toast('success', res.data.models.length + ' models loaded — click the Model box to choose.');
        } else { AK.toast('error', res.message || 'Could not load models'); }
      })
      .catch(() => AK.toast('error', 'Request failed'))
      .finally(() => { btn.disabled = false; });
  });
})();

// ---- SMTP test e-mail -------------------------------------------------------
function sendTestMail(){
  const base = document.querySelector('meta[name="base-url"]').content;
  const box  = document.getElementById('testMailResult');
  const btn  = document.getElementById('testMailBtn');
  const to   = (document.getElementById('testMailTo').value || '').trim();
  if(!to){ AK.toast('error', 'Enter an e-mail address to send the test to.'); return; }

  // The SMTP trace is server output — escape it before it touches innerHTML.
  const esc = s => String(s == null ? '' : s)
    .replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');

  btn.disabled = true; btn.innerHTML = '<i class="bi bi-hourglass-split"></i> Sending…';
  box.style.display = 'none';

  AK.post(base + '/api/mail.php?action=test', {to: to})
    .then(res => {
      const d  = res.data || {};
      const ok = res.status === 'success';
      box.style.display = 'block';
      box.className = 'mt-2 small alert ' + (ok ? 'alert-success' : 'alert-danger');
      box.innerHTML =
        '<div class="fw-semibold">' + (ok
          ? '<i class="bi bi-check-circle"></i> Sent — check the inbox (and the spam folder).'
          : '<i class="bi bi-exclamation-triangle"></i> Could not send.') + '</div>' +
        '<div class="mt-1"><span class="text-muted">Transport:</span> ' + esc(d.transport || '-') + '</div>' +
        '<div class="mt-1" style="word-break:break-word"><span class="text-muted">Server said:</span> ' +
          esc(d.detail || res.message || '-') + '</div>';
    })
    .catch(() => {
      box.style.display = 'block';
      box.className = 'mt-2 small alert alert-danger';
      box.textContent = 'Request failed.';
    })
    .finally(() => { btn.disabled = false; btn.innerHTML = '<i class="bi bi-send"></i> Send test'; });
}
</script>
<?php require __DIR__ . '/_footer.php'; ?>
