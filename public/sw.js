// Service worker: shell dapat dibuka offline; API/SSE tidak pernah di-cache (data keuangan selalu dari server).
const V = 'sb-v8';
const SHELL = ['./', 'index.html', 'manifest.json', 'assets/style.css', 'assets/icons/favicon.svg',
  ...['app', 'core', 'eater', 'push', 'v-home', 'v-trx', 'v-report', 'v-period', 'v-pay', 'v-admin'].map((n) => `assets/js/${n}.js`)];
self.addEventListener('install', (e) => { e.waitUntil(caches.open(V).then((c) => c.addAll(SHELL.map((u) => new Request(u, { cache: 'reload' })))).then(() => self.skipWaiting())); });
self.addEventListener('activate', (e) => { e.waitUntil(caches.keys().then((ks) => Promise.all(ks.filter((k) => k !== V).map((k) => caches.delete(k)))).then(() => self.clients.claim())); });
// ---- Web Push: tampilkan notifikasi sistem walau aplikasi ditutup ----
self.addEventListener('push', (e) => {
  let d = {};
  try { d = e.data ? e.data.json() : {}; } catch { d = { body: e.data ? e.data.text() : '' }; }
  e.waitUntil((async () => {
    const wins = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    if (wins.some((c) => c.visibilityState === 'visible' && c.focused)) return;   // aplikasi sedang dibuka: cukup badge/toast di dalam app
    await self.registration.showNotification(d.title || 'Split Bill', {
      body: d.body || '', icon: 'assets/icons/icon-192.png', badge: 'assets/icons/icon-192.png',
      data: { url: d.url || './#/notif' }, tag: d.tag || undefined, lang: 'id',
    });
  })());
});
self.addEventListener('notificationclick', (e) => {
  e.notification.close();
  const url = new URL((e.notification.data && e.notification.data.url) || './#/notif', self.registration.scope).href;
  e.waitUntil((async () => {
    const wins = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    const w = wins.find((c) => c.url.startsWith(self.registration.scope));
    if (w) { await w.focus(); if ('navigate' in w) { try { await w.navigate(url); } catch { /* abaikan */ } } return; }
    await self.clients.openWindow(url);
  })());
});

self.addEventListener('fetch', (e) => {
  const u = new URL(e.request.url);
  if (e.request.method !== 'GET' || u.origin !== location.origin || /api\.php|stream\.php/.test(u.pathname)) return;
  e.respondWith(fetch(e.request, { cache: 'no-cache' }).then((r) => { if (r.ok) { const c = r.clone(); caches.open(V).then((x) => x.put(e.request, c)); } return r; }).catch(() => caches.match(e.request).then((m) => m || caches.match('index.html'))));
});
