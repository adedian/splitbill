import { S, html, esc, raw, ic, $, boot, POST, GET, toast, busy, avatar, onRealtime, startRealtime, stopRealtime, updateBadge, empty, skeleton, markErr, recoverChallenge } from './core.js';
import { initPushUi, syncPush } from './push.js';
import home from './v-home.js';
import { trxList, trxForm, trxDetail } from './v-trx.js';
import report from './v-report.js';
import { periodList, periodForm, periodDetail } from './v-period.js';
import pay from './v-pay.js';
import { members, profile, notif, logView, settings } from './v-admin.js';

/* Layar pembuka (HTML di index.html) selalu tampil saat aplikasi dibuka. Maskotnya dipakai ulang di halaman login. */
const MASCOT = document.querySelector('#splash .mascot')?.outerHTML || '';
const REDUCED = matchMedia('(prefers-reduced-motion: reduce)').matches;
function hideSplash(slide) {
  const s = document.getElementById('splash'); if (!s) return;
  const wait = Math.max(0, (REDUCED ? 900 : 3000) - performance.now());   // minimal tampil ±3 dtk sejak halaman dibuka
  setTimeout(() => {
    s.classList.add(slide ? 'slide' : 'fade');
    if (slide) { document.body.classList.add('sp-slide'); setTimeout(() => document.body.classList.remove('sp-slide'), 800); }
    setTimeout(() => { s.remove(); $('#lf input')?.focus(); }, REDUCED ? 0 : 750);
  }, wait);
}

const NAV = [['/', 'Beranda', 'home'], ['/trx', 'Transaksi', 'receipt'], ['/report', 'Laporan', 'chart'], ['/period', 'Totalan', 'layers'], ['/pay', 'Bayar', 'wallet']];

async function login() {
  return {
    shell: false, live: false, html: html`<div class="login view-in"><form class="card" id="lf" novalidate>
      <div class="eater">${raw(MASCOT)}</div>
      <h1>${S.appName}</h1><p class="muted" style="margin-bottom:22px">Split bill & totalan hutang, realtime.</p>
      <label class="field"><span>Username atau email</span><input name="username" autocomplete="username" autocapitalize="none" required></label>
      <label class="field"><span>Password</span><input name="password" type="password" autocomplete="current-password" required></label>
      <button class="btn peach block" type="submit">Masuk</button></form></div>`,
    bind(root) {
      const f = $('#lf', root); if (!document.getElementById('splash')) f.username.focus();
      f.onsubmit = (e) => { e.preventDefault(); busy($('button', f), async () => { await POST('login', { username: f.username.value, password: f.password.value }); await boot(); startRealtime(); location.hash = '#/'; }); };
    },
  };
}
const routes = [['/login', login], ['/', home], ['/trx/new', trxForm], ['/trx/:id/edit', trxForm], ['/trx/:id', trxDetail], ['/trx', trxList], ['/report', report],
  ['/period/new', periodForm], ['/period/:id/edit', periodForm], ['/period/:id', periodDetail], ['/period', periodList], ['/pay', pay],
  ['/members', members], ['/profile', profile], ['/notif', notif], ['/log', logView], ['/settings', settings]];
const match = (path) => { for (const [p, fn] of routes) { const m = path.match(new RegExp('^' + p.replace(/:id/g, '(\\d+)') + '$')); if (m) return [fn, { id: m[1] }, p]; } return null; };

let cur = null, token = 0, shellOn = false;
const app = $('#app');

function mountShell() {
  if (shellOn) return; shellOn = true;
  app.innerHTML = `<nav class="tabs" aria-label="Navigasi utama"><div class="brand">${S.appName.replace(/[<>&]/g, '')}</div>${NAV.map(([h, l, i]) => `<a href="#${h}" data-nav="${h}">${ic(i).s}<span>${l}</span></a>`).join('')}</nav>
    <main class="main"><header class="top"></header><section id="view" tabindex="-1"></section></main>`;
}
function unmountShell() { shellOn = false; app.innerHTML = '<div id="view"></div>'; }

function setTop(v, path) {
  const top = $('.top'); if (!top) return;
  if (v.top === false) { top.hidden = true; return; } top.hidden = false;
  top.innerHTML = (v.back ? `<a class="iconbtn" href="${v.back}" aria-label="Kembali">${ic('back').s}</a>` : '') + `<h1>${html`${v.title || ''}`.s}</h1>` + (v.actions ? v.actions.s : '') +
    `<a class="iconbtn" href="#/notif" aria-label="Notifikasi">${ic('bell').s}<span class="badge" data-badge hidden></span></a><a href="#/profile" aria-label="Profil" style="display:grid">${avatar(S.user, 44).s}</a>`;
  updateBadge();
  const key = v.nav || '/' + (path.split('/')[1] || '');
  document.querySelectorAll('.tabs a').forEach((a) => a.classList.toggle('on', a.dataset.nav === key));
}

async function render(soft = false) {
  const [path, query = ''] = (location.hash.slice(1) || '/').split('?');
  if (!S.user && path !== '/login') { location.hash = '#/login'; return; }
  if (S.user && path === '/login') { location.hash = '#/'; return; }
  const m = match(path) || [home, {}, '/']; const my = ++token;
  const [fn, params] = m; params.q = new URLSearchParams(query); params.soft = soft;
  if (path === '/login') { stopRealtime(); unmountShell(); } else mountShell();
  const view = $('#view'); const y = scrollY;
  if (!soft && path !== '/login') view.innerHTML = skeleton().s;
  let v;
  try { v = await fn(params); } catch (e) {
    if (my !== token) return;
    if (e.status === 401) return;
    v = { title: 'Ups', back: '#/', html: e.status === 404 ? empty('file', 'Data tidak ditemukan atau Anda tidak punya akses.') : html`<div class="card"><p>${e.message}</p><button class="btn peach" style="margin-top:12px" id="retry">Coba lagi</button></div>`, bind(r) { $('#retry', r)?.addEventListener('click', () => render()); }, live: false };
  }
  if (my !== token) return; cur = v;
  if (v.shell !== false) setTop(v, path);
  view.innerHTML = v.html.s; view.classList.remove('view-in'); void view.offsetWidth; if (!soft) view.classList.add('view-in');
  document.title = (v.title ? String(v.title).replace(/<[^>]+>/g, '') + ' · ' : '') + S.appName;
  v.bind && v.bind(view);
  if (soft) scrollTo(0, y); else { scrollTo(0, 0); }
}
addEventListener('hashchange', () => render());

let rt = null;
onRealtime(() => {
  clearTimeout(rt);
  rt = setTimeout(() => {
    const a = document.activeElement;
    if (!cur || cur.live === false || document.querySelector('.sheetbg') || (a && /INPUT|TEXTAREA|SELECT/.test(a.tagName))) return;
    render(true);
  }, 400);
});
document.addEventListener('click', async (e) => {
  const b = e.target.closest('[data-logout]'); if (!b) return;
  await POST('logout', {}).catch(() => {}); stopRealtime(); S.user = null; location.hash = '#/login'; await boot(true);
});

/* PWA */
addEventListener('beforeinstallprompt', (e) => { e.preventDefault(); window.__install = e; });
addEventListener('appinstalled', () => { window.__install = null; document.getElementById('inst')?.setAttribute('hidden', ''); });
if ('serviceWorker' in navigator) addEventListener('load', () => navigator.serviceWorker.register('sw.css').catch(() => {}));

(async () => {
  try { await boot(); } catch (e) {
    if (e.challenge && recoverChallenge()) return;   // pemeriksaan keamanan hosting: muat ulang otomatis (maks. 2×), splash tetap tampil
    window.__sbOk?.(); hideSplash(false);
    app.innerHTML = `<div class="login"><div class="card"><h1>Tidak dapat terhubung</h1><p class="muted" style="margin-bottom:16px">${esc(e.offline ? 'Server tidak merespons.' : e.message)}</p><button class="btn peach block" id="reload" type="button">Coba lagi</button></div></div>`;
    $('#reload')?.addEventListener('click', () => { if (e.challenge) recoverChallenge(true); else location.reload(); });
    return;
  }
  try { sessionStorage.removeItem('sbch'); } catch { /* abaikan */ }
  initPushUi();
  if (S.user) { startRealtime(); syncPush(); }
  try { await render(); } finally { window.__sbOk?.(); hideSplash(!!S.user); try { sessionStorage.removeItem('sbreset'); } catch { /* abaikan */ } }
})();
