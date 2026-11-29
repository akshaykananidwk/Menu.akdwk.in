/* Security-check helper for forms rendered with captchaField() (config/captcha.php).
 * AKCaptcha.value(ctx) → the answer to send as `captcha` in AJAX requests.
 * AKCaptcha.reset(ctx) → show a fresh challenge (call after every AJAX attempt,
 *                         because each challenge works only once). */
(function (w, d) {
  'use strict';
  function box(ctx) { return d.querySelector('.ak-captcha[data-ctx="' + ctx + '"]'); }
  var C = {
    value: function (ctx) { var b = box(ctx), i = b && b.querySelector('input[name="captcha"]'); return i ? i.value.trim() : ''; },
    reset: function (ctx) {
      var b = box(ctx); if (!b) return;
      var i = b.querySelector('input[name="captcha"]'); if (i) i.value = '';
      var img = b.querySelector('.ak-captcha-img');
      if (img) img.src = img.getAttribute('data-src') + '&r=' + Date.now();
      if (w.turnstile && b.querySelector('.cf-turnstile')) { try { w.turnstile.reset(b.querySelector('.cf-turnstile')); } catch (e) {} }
    }
  };
  d.querySelectorAll('.ak-captcha').forEach(function (b) {
    var ctx = b.getAttribute('data-ctx');
    var btn = b.querySelector('.ak-captcha-refresh');
    if (btn) btn.addEventListener('click', function () { C.reset(ctx); var i = b.querySelector('input[name="captcha"]'); if (i) i.focus(); });
    // Cloudflare Turnstile writes its token into the same `captcha` field.
    w['akTs_' + ctx] = function (token) { var i = b.querySelector('input[name="captcha"]'); if (i) i.value = token; };
    w['akTsX_' + ctx] = function () { var i = b.querySelector('input[name="captcha"]'); if (i) i.value = ''; };
  });
  w.AKCaptcha = C;
})(window, document);
