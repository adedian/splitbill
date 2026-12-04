// Service worker: shell dapat dibuka offline; API/SSE tidak pernah di-cache (data keuangan selalu dari server).
const V = 'sb-v6';
const SHELL = ['./', 'index.html', 'manifest.json', 'assets/style.css', 'assets/icons/favicon.svg',
  ...['app', 'core', 'eater', 'v-home','v-trx', 'v-report', 'v-period', 'v-pay', 'v-admin'].map((n) => `assets/js/${n}.js`)];
self.addEventListener('install', (e) => { e.waitUntil(caches.open(V).then((c) => c.addAll(SHELL.map((u) => new Request(u, { cache: 'reload' })))).then(() => self.skipWaiting())); });
self.addEventListener('activate', (e) => { e.waitUntil(caches.keys().then((ks) => Promise.all(ks.filter((k) => k !== V).map((k) => caches.delete(k)))).then(() => self.clients.claim())); });
self.addEventListener('fetch', (e) => {
  const u = new URL(e.request.url);
  if (e.request.method !== 'GET' || u.origin !== location.origin || /api\.php|stream\.php/.test(u.pathname)) return;
  e.respondWith(fetch(e.request, { cache: 'no-cache' }).then((r) => { if (r.ok) { const c = r.clone(); caches.open(V).then((x) => x.put(e.request, c)); } return r; }).catch(() => caches.match(e.request).then((m) => m || caches.match('index.html'))));
});
