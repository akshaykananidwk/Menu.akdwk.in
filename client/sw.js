/* Restaurant owner panel — service worker (makes the panel installable).
   Panel pages are private and live, so they are NOT cached — except POS Billing
   (v1.21 offline billing): POS and the files it needs are kept "network first",
   so when the internet is down the last copy opens and bills are saved on the device.
   Other page loads show a small offline notice when the internet is down. */
const POS_CACHE = 'ak-pos-v1';
const isPosPage = url => /\/client\/pos\.php$/.test(url.pathname);
const isAsset = url => (url.origin === self.location.origin && /\/assets\/.+\.(css|js|woff2?|png|svg)$/.test(url.pathname))
  || /^(cdn\.jsdelivr\.net|code\.jquery\.com|cdnjs\.cloudflare\.com|fonts\.googleapis\.com|fonts\.gstatic\.com)$/.test(url.hostname);

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', e => e.waitUntil(
  caches.keys().then(keys => Promise.all(keys.filter(k => k.startsWith('ak-pos-') && k !== POS_CACHE).map(k => caches.delete(k))))
    .then(() => self.clients.claim())));

function offlinePage() {
  return new Response(
    '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">' +
    '<title>Offline</title><body style="font-family:system-ui;text-align:center;padding:60px 20px">' +
    '<h2>No internet connection</h2><p>Please check your internet and try again.</p>' +
    '<p style="color:#666">POS Billing still works offline if it was opened once on this device.</p>' +
    '<button onclick="location.reload()" style="padding:10px 18px;font-size:16px">Retry</button></body>',
    { headers: { 'Content-Type': 'text/html; charset=utf-8' } });
}

/** Network first; keep a copy; use the copy when offline. */
function networkFirst(req, key) {
  return fetch(req).then(res => {
    if (res && (res.ok || res.type === 'opaque')) { const copy = res.clone(); caches.open(POS_CACHE).then(c => c.put(key || req, copy)).catch(() => {}); }
    return res;
  }).catch(() => caches.open(POS_CACHE).then(c => c.match(key || req, { ignoreSearch: !!key })).then(hit => hit || Promise.reject(new Error('offline'))));
}

self.addEventListener('fetch', e => {
  if (e.request.method !== 'GET') return;
  const url = new URL(e.request.url);
  if (e.request.mode === 'navigate') {
    if (isPosPage(url)) { e.respondWith(networkFirst(e.request, url.origin + url.pathname).catch(offlinePage)); return; }
    e.respondWith(fetch(e.request).catch(offlinePage));
    return;
  }
  if (isAsset(url)) { e.respondWith(networkFirst(e.request)); }
});
