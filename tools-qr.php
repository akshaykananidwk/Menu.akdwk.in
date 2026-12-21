<?php
/**
 * Free tool: QR code generator (URL / PDF link / text / WhatsApp).  /free-qr-code-generator
 * The code is drawn in the visitor's browser (qrcodejs) — nothing is sent to or
 * stored on the server, there is no sign-up and the QR never expires.
 * A useful free page that people search for, with a soft link to the full product.
 */
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/seo.php';
checkMaintenance();

$site      = getSetting('site_name', 'AK Menu System');
$primary   = getSetting('primary_color', '#e63946');
$secondary = getSetting('secondary_color', '#1d3557');
$e         = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$canon     = absUrl('free-qr-code-generator');

$faq = [
    ['Is this QR code generator really free?',
     'Yes. It is completely free, with no sign-up and no watermark. You can download the QR code as a PNG image and print it anywhere.'],
    ['Do the QR codes expire?',
     'No. These are static QR codes: the link is stored inside the code itself, so it works for as long as the link you entered keeps working.'],
    ['How do I make a QR code for my restaurant menu PDF?',
     'Upload your menu PDF or photo to Google Drive (or any site), set sharing to "Anyone with the link", copy the link, paste it above and press Generate. Print the QR and keep it on your tables.'],
    ['What size should I print the QR code?',
     'At least 3 to 4 cm wide for table standees, and larger for posters that are scanned from a distance. Use dark colour on a light background and leave a white margin around it.'],
    ['What is the difference between a QR for a PDF and a digital QR menu?',
     'A PDF QR only opens a file — you must make a new PDF whenever prices change and it is hard to read on a phone. A digital QR menu is a mobile page with photos and categories that you can edit any time, and guests can order from it.'],
    ['Is my data stored?',
     'No. The QR code is created inside your own browser. The text or link you type is not sent to our server.'],
];

$ld = [
    ['@context' => 'https://schema.org', '@type' => 'WebApplication',
     'name' => 'Free QR Code Generator', 'url' => $canon,
     'applicationCategory' => 'UtilitiesApplication', 'operatingSystem' => 'Any',
     'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'INR'],
     'provider' => ['@type' => 'Organization', 'name' => $site, 'url' => absUrl('')]],
    jsonldFaq($faq),
    jsonldBreadcrumb([['Home', absUrl('')], ['Free QR Code Generator', $canon]]),
];

render_landing_head([
    'title'       => seoTitleWithSite('Free QR Code Generator – No Sign-up, No Watermark', $site),
    'description' => '✓ 100% free QR code generator — no sign-up, no watermark, never expires. Make a QR for your restaurant menu, PDF, website, WhatsApp or UPI link and download PNG.',
    'canonical'   => $canon,
], $primary, $secondary, $site, $ld);
?>
<style>
.qr-tool{display:grid;grid-template-columns:1.2fr .8fr;gap:22px;background:#fff;border:1px solid var(--line);border-radius:18px;padding:22px;box-shadow:0 14px 40px -24px rgba(15,23,42,.35);margin-top:-46px;position:relative;z-index:2}
@media(max-width:760px){.qr-tool{grid-template-columns:1fr}}
.qr-tool label{font-weight:600;font-size:.9rem;display:block;margin:.7rem 0 .25rem}
.qr-tool input[type=text],.qr-tool textarea,.qr-tool select{width:100%;padding:.65rem .8rem;border:1px solid #d7dce6;border-radius:10px;font:inherit}
.qr-tool textarea{min-height:84px;resize:vertical}
.qr-tabs{display:flex;gap:6px;flex-wrap:wrap}
.qr-tabs button{border:1px solid #d7dce6;background:#fff;border-radius:999px;padding:.4rem .9rem;font:inherit;font-weight:600;font-size:.88rem;cursor:pointer;color:var(--ink)}
.qr-tabs button.on{background:var(--p);border-color:var(--p);color:#fff}
.qr-row{display:flex;gap:10px;flex-wrap:wrap}.qr-row>div{flex:1;min-width:120px}
.qr-btn{border:0;border-radius:12px;padding:.75rem 1.2rem;font:inherit;font-weight:700;cursor:pointer}
.qr-go{background:var(--p);color:#fff;width:100%;margin-top:1rem}
.qr-dl{background:var(--s);color:#fff;width:100%;margin-top:.8rem;display:none}
.qr-out{display:flex;flex-direction:column;align-items:center;justify-content:center;background:var(--soft);border-radius:14px;padding:16px;min-height:290px;text-align:center}
#qrBox img,#qrBox canvas{max-width:100%;height:auto;background:#fff;padding:10px;border-radius:10px}
.qr-hint{color:var(--muted);font-size:.85rem}
.qr-err{color:#b91c1c;font-size:.88rem;margin-top:.5rem;display:none}
</style>

<header class="lp-hero"><div class="wrap">
    <div class="eyebrow">✓ Free tool · No sign-up</div>
    <h1>Free QR Code Generator</h1>
    <p class="lead">Make a QR code for your restaurant menu, PDF, website, WhatsApp or any link. Download it as PNG — free, no watermark, never expires.</p>
</div></header>

<main class="wrap lp-main" style="padding-top:0">
  <section class="qr-tool" aria-label="QR code generator">
    <div>
      <div class="qr-tabs" role="tablist">
        <button type="button" class="on" data-mode="url">Link / Menu PDF</button>
        <button type="button" data-mode="wa">WhatsApp</button>
        <button type="button" data-mode="text">Text</button>
      </div>

      <div id="mode-url">
        <label for="qrUrl">Paste your link (menu PDF, website, Google Maps, Instagram…)</label>
        <input type="text" id="qrUrl" placeholder="https://…" autocomplete="off" inputmode="url">
      </div>
      <div id="mode-wa" style="display:none">
        <label for="qrWa">WhatsApp number (with country code)</label>
        <input type="text" id="qrWa" placeholder="919876543210" inputmode="numeric" autocomplete="off">
        <label for="qrWaMsg">Message (optional)</label>
        <input type="text" id="qrWaMsg" placeholder="Hi, I want to order" autocomplete="off">
      </div>
      <div id="mode-text" style="display:none">
        <label for="qrText">Text</label>
        <textarea id="qrText" placeholder="Any text, Wi-Fi password, address…" maxlength="600"></textarea>
      </div>

      <div class="qr-row">
        <div><label for="qrSize">Size</label>
          <select id="qrSize"><option value="300">Small (300 px)</option><option value="600" selected>Medium (600 px)</option><option value="1000">Large – for print (1000 px)</option></select></div>
        <div><label for="qrColor">Colour</label>
          <input type="color" id="qrColor" value="#000000" style="width:100%;height:42px;border:1px solid #d7dce6;border-radius:10px;padding:3px"></div>
      </div>
      <button type="button" class="qr-btn qr-go" id="qrGo">Generate QR Code</button>
      <div class="qr-err" id="qrErr"></div>
    </div>

    <div class="qr-out">
      <div id="qrBox"><div class="qr-hint">Your QR code will appear here.</div></div>
      <button type="button" class="qr-btn qr-dl" id="qrDl">⬇ Download PNG</button>
      <div class="qr-hint" style="margin-top:.6rem">Test it with your phone camera before printing.</div>
    </div>
  </section>

  <div class="lp-cta-band">
    <h2 style="margin:.2rem 0">Want more than a PDF behind your QR?</h2>
    <p style="color:var(--muted);max-width:620px;margin:.4rem auto 1rem">Get a real digital menu: photos, categories, live price changes, table-wise QR codes, online ordering and kitchen KOT — built from a photo of your menu by AI.</p>
    <a href="<?= $e(absUrl('signup.php')) ?>" class="btn-cta">Create my digital menu — free trial</a>
  </div>

  <article class="lp-content">
    <h2>How to make a QR code (3 steps)</h2>
    <ol>
      <li><strong>Paste your link</strong> — your menu PDF, website, Google review page, Instagram, or choose WhatsApp / Text.</li>
      <li><strong>Press Generate</strong> — pick the size and colour you want.</li>
      <li><strong>Download and print</strong> — save the PNG and put it on a table standee, sticker, bill or visiting card.</li>
    </ol>

    <h2>What can you use a QR code for?</h2>
    <ul>
      <li><strong>Restaurant menu</strong> — guests scan and read the menu on their phone.</li>
      <li><strong>WhatsApp ordering</strong> — one scan opens a chat with your number.</li>
      <li><strong>Google reviews</strong> — put your review link on the bill.</li>
      <li><strong>Wi-Fi details, address or offers</strong> — as plain text.</li>
      <li><strong>Instagram, website or Google Maps location.</strong></li>
    </ul>

    <h2>Tips for a QR code that always scans</h2>
    <ul>
      <li>Print it at least 3–4 cm wide; bigger for posters.</li>
      <li>Use a dark colour on a white or light background.</li>
      <li>Keep a white margin around the code and avoid glossy lamination that reflects light.</li>
      <li>Short links scan faster than very long ones.</li>
    </ul>

    <h2>Read next</h2>
    <ul>
      <li><a href="<?= $e(absUrl('blog/how-to-create-qr-code-menu-for-restaurant')) ?>">How to create a QR code menu for your restaurant</a></li>
      <li><a href="<?= $e(absUrl('blog/digital-menu-vs-printed-menu')) ?>">Digital menu vs printed menu</a></li>
      <li><a href="<?= $e(absUrl('blog/kot-full-form-in-restaurant')) ?>">KOT full form and meaning</a></li>
    </ul>
  </article>

  <h2>Frequently asked questions</h2>
  <div class="faq">
    <?php foreach ($faq as $f): ?>
      <details><summary><?= $e($f[0]) ?></summary><p><?= $e($f[1]) ?></p></details>
    <?php endforeach; ?>
  </div>
</main>

<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
(function(){
  var mode = 'url', box = document.getElementById('qrBox'), err = document.getElementById('qrErr'), dl = document.getElementById('qrDl');
  document.querySelectorAll('.qr-tabs button').forEach(function(b){
    b.addEventListener('click', function(){
      mode = b.dataset.mode;
      document.querySelectorAll('.qr-tabs button').forEach(function(x){ x.classList.toggle('on', x === b); });
      ['url','wa','text'].forEach(function(m){ document.getElementById('mode-' + m).style.display = m === mode ? '' : 'none'; });
    });
  });
  function fail(msg){ err.textContent = msg; err.style.display = 'block'; }
  function content(){
    if (mode === 'url') {
      var u = document.getElementById('qrUrl').value.trim();
      if (!u) return fail('Please paste a link.'), '';
      if (!/^[a-z][a-z0-9+.-]*:/i.test(u)) u = 'https://' + u;   // "example.com" → https://example.com
      return u;
    }
    if (mode === 'wa') {
      var n = document.getElementById('qrWa').value.replace(/\D/g, '');
      if (n.length === 10) n = '91' + n;                           // Indian number without country code
      if (n.length < 11) return fail('Enter the WhatsApp number with country code, e.g. 919876543210.'), '';
      var m = document.getElementById('qrWaMsg').value.trim();
      return 'https://wa.me/' + n + (m ? '?text=' + encodeURIComponent(m) : '');
    }
    var t = document.getElementById('qrText').value.trim();
    if (!t) return fail('Please type some text.'), '';
    return t;
  }
  document.getElementById('qrGo').addEventListener('click', function(){
    err.style.display = 'none';
    var text = content(); if (!text) return;
    if (typeof QRCode === 'undefined') return fail('Could not load the QR library. Please check your internet and reload the page.');
    var size = parseInt(document.getElementById('qrSize').value, 10) || 600;
    box.innerHTML = '';
    try {
      new QRCode(box, { text: text, width: size, height: size, colorDark: document.getElementById('qrColor').value,
                        colorLight: '#ffffff', correctLevel: QRCode.CorrectLevel.M });
      dl.style.display = 'block';
    } catch (e) { fail('That is too long for one QR code. Please use a shorter link or text.'); dl.style.display = 'none'; }
  });
  dl.addEventListener('click', function(){
    var c = box.querySelector('canvas'), img = box.querySelector('img');
    var srcEl = c || img; if (!srcEl) return;
    // Add a white "quiet zone" margin so the code scans even on a coloured background.
    var size = c ? c.width : img.naturalWidth, pad = Math.round(size * 0.08);
    var out = document.createElement('canvas'); out.width = out.height = size + pad * 2;
    var g = out.getContext('2d'); g.fillStyle = '#ffffff'; g.fillRect(0, 0, out.width, out.height);
    g.drawImage(srcEl, pad, pad, size, size);
    var src = out.toDataURL('image/png');
    var a = document.createElement('a'); a.href = src; a.download = 'qr-code.png';
    document.body.appendChild(a); a.click(); a.remove();
  });
})();
</script>
<?php
render_landing_foot($site);
