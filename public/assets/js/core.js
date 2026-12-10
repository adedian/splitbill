// Inti frontend: state, api, template aman-XSS, UI helper, ikon.
export const S = { user: null, csrf: '', users: [], uMap: new Map(), last: 0, unread: 0, appName: 'SplitBill' };

/* ---------- template aman XSS ---------- */
class Raw { constructor(s) { this.s = s; } toString() { return this.s; } }
export const raw = (s) => new Raw(String(s));
export const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const part = (x) => (x instanceof Raw ? x.s : Array.isArray(x) ? x.map(part).join('') : esc(x));
export function html(str, ...v) { let o = str[0]; v.forEach((x, i) => { o += part(x) + str[i + 1]; }); return new Raw(o); }

/* ---------- format ---------- */
export const rp = (n) => { n = Math.round(Number(n) || 0); return (n < 0 ? '−' : '') + 'Rp' + Math.abs(n).toLocaleString('id-ID'); };
export const rpS = (n) => { n = Math.round(Number(n) || 0); return (n > 0 ? '+' : '') + rp(n); };
export const num = (n, d = 0) => (Number(n) || 0).toLocaleString('id-ID', { maximumFractionDigits: d });
export const fdate = (s) => { if (!s) return ''; const d = new Date(String(s).slice(0, 10) + 'T00:00:00'); return d.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' }); };
export const ftime = (s) => { if (!s) return ''; const d = new Date(String(s).replace(' ', 'T')); const diff = (Date.now() - d) / 1000; if (diff < 60) return 'baru saja'; if (diff < 3600) return Math.floor(diff / 60) + ' mnt lalu'; if (diff < 86400) return Math.floor(diff / 3600) + ' jam lalu'; return d.toLocaleDateString('id-ID', { day: '2-digit', month: 'short' }); };
export const today = () => { const d = new Date(); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); };
export const ymd = (d) => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
export const uid = () => (crypto.randomUUID ? crypto.randomUUID() : Date.now() + '-' + Math.random().toString(16).slice(2));
export const factorInfo = (f) => (f == null ? 'Belum final' : f > 1.0000001 ? `Faktor ${num(f, 4)} (ada tambahan ongkir/pajak)` : f < 0.9999999 ? `Faktor ${num(f, 4)} (potongan/diskon)` : 'Faktor 1 (sama dengan harga menu)');

/* ---------- ikon ---------- */
const P = {
  home: 'M3 11 12 3l9 8v9a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z', receipt: 'M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6', chart: 'M4 20V10m6 10V4m6 16v-7m5 7H3',
  layers: 'm12 3 9 5-9 5-9-5zm-9 9 9 5 9-5m-18 4 9 5 9-5', wallet: 'M3 7h16a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2zm0 0V6a2 2 0 0 1 2-2h11M16 14h2', plus: 'M12 5v14M5 12h14',
  back: 'm15 5-7 7 7 7', bell: 'M6 9a6 6 0 1 1 12 0c0 6 2 7 2 7H4s2-1 2-7m4 11h4', users: 'M16 19v-1a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v1m17 0v-1a4 4 0 0 0-3-3.9M13 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0m5 4a3 3 0 1 0-1-5.8',
  out: 'M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4m7 14 5-5-5-5m5 5H9', check: 'm5 12 5 5L20 7', x: 'M6 6l12 12M18 6 6 18', trash: 'M4 7h16M10 11v6m4-6v6M6 7l1 13h10l1-13M9 7V4h6v3',
  edit: 'M4 20h4L19 9l-4-4L4 16zM14 6l4 4', cam: 'M4 8h3l2-3h6l2 3h3v11H4zM12 17a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7', chev: 'm9 5 7 7-7 7', copy: 'M9 9h11v11H9zM5 15V5h10', lock: 'M6 11h12v10H6zM8 11V8a4 4 0 0 1 8 0v3',
  set: 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zm7.4-3a7.4 7.4 0 0 0-.1-1.2l2-1.5-2-3.4-2.3.9a7 7 0 0 0-2-1.2L14.600 3h-4l-.4 2.6a7 7 0 0 0-2 1.200l-2.300-.9-2 3.400 2 1.500a7.400 7.400 0 0 0 0 2.400l-2 1.500 2 3.400 2.300-.9a7 7 0 0 0 2 1.200l.4 2.600h4l.4-2.600a7 7 0 0 0 2-1.200l2.300.9 2-3.400-2-1.500c.1-.4.1-.8.1-1.200z',
  log: 'M5 4h14v16H5zM9 9h6M9 13h6M9 17h3', user: 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zm-8 9a8 8 0 0 1 16 0', file: 'M7 3h8l4 4v14H7zM15 3v4h4', swap: 'M7 7h13l-4-4m4 14H7l4 4',
};
export const ic = (n) => raw(`<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${P[n] || ''}"/></svg>`);

/* ---------- pengguna & avatar ---------- */
export function setUsers(list) { S.users = list; S.uMap = new Map(list.map((u) => [Number(u.id), u])); }
export const user = (id) => S.uMap.get(Number(id)) || { id, name: 'Pengguna #' + id };
export const uname = (id) => user(id).name;
const COLORS = ['#B39DF2', '#86B6F5', '#F29E97', '#F2C58C', '#8FD6B5', '#E7A8D8'];
export const ucolor = (id) => COLORS[Number(id) % COLORS.length];
export function avatar(u, size = 40) {
  u = typeof u === 'object' ? u : user(u);
  const col = COLORS[Number(u.id) % COLORS.length];
  const inner = u.avatar ? html`<img src="api.php?r=file/avatars/${u.avatar}" alt="" loading="lazy">` : (u.name || '?').trim().slice(0, 1).toUpperCase();
  return html`<span class="av" style="--s:${Number(size)}px;--c:${col}" title="${u.name}">${inner}</span>`;
}
export const isAdmin = () => S.user && ['admin', 'super_admin'].includes(S.user.role);
export const roleLabel = (r) => ({ super_admin: 'Super Admin', admin: 'Admin', anggota: 'Anggota' }[r] || r);
export const STATUS = {
  draft: ['Draft', 'warn'], final: ['Final', 'ok'], void: ['Dibatalkan', 'bad'], menunggu_penyelesaian: ['Menunggu penyelesaian', 'warn'], sebagian_selesai: ['Sebagian selesai', 'info'], lunas: ['Lunas', 'ok'], dibatalkan: ['Dibatalkan', 'bad'],
  belum_dibayar: ['Belum dibayar', 'warn'], menunggu_konfirmasi: ['Menunggu konfirmasi', 'info'], dibayar_sebagian: ['Dibayar sebagian', 'info'], ditolak: ['Ditolak', 'bad'], menunggu: ['Menunggu', 'info'], dikonfirmasi: ['Dikonfirmasi', 'ok'],
};
export const tag = (s) => { const [t, c] = STATUS[s] || [s, '']; return html`<span class="tag ${c}">${t}</span>`; };

/* ---------- API ---------- */
/** Halaman tantangan anti-bot hosting (berisi aes.js) — bukan respons aplikasi. */
export const isChallenge = (t) => /^\s*<html><body><script[^>]*src=["']\/?aes\.js["']/i.test(String(t || ''));
/** Muat ulang halaman supaya browser menjalankan sendiri pemeriksaan hosting. Otomatis maksimal 2×/sesi; force=true dari tombol. */
export function recoverChallenge(force = false) {
  let n = 0; try { n = Number(sessionStorage.getItem('sbch') || 0); } catch { /* abaikan */ }
  if (!force && n >= 2) return false;
  try { sessionStorage.setItem('sbch', String(n + 1)); } catch { /* abaikan */ }
  location.replace(location.pathname + '?r=' + Date.now() + location.hash);
  return true;
}
export async function api(method, route, body, opt = {}) {
  const [r, q] = route.split('?');
  const url = 'api.php?r=' + r + (q ? '&' + q : '');
  const h = { 'X-CSRF-Token': S.csrf, Accept: 'application/json' };
  let b;
  if (body instanceof FormData) b = body; else if (body !== undefined) { h['Content-Type'] = 'application/json'; b = JSON.stringify(body); }
  if (opt.idem) h['Idempotency-Key'] = opt.idem;
  let res, j;
  // Batas waktu: server/jaringan yang menggantung tidak boleh membuat layar "memuat" selamanya (unggahan foto diberi waktu lebih longgar).
  const ac = new AbortController(); const to = setTimeout(() => ac.abort(), body instanceof FormData ? 120000 : 25000);
  try { res = await fetch(url, { method, headers: h, body: b, credentials: 'same-origin', signal: ac.signal }); } catch (e) { clearTimeout(to); const er = new Error(e.name === 'AbortError' ? 'Server terlalu lama merespons' : 'Tidak ada koneksi ke server'); er.offline = true; throw er; }
  let txt = '';
  try { txt = await res.text(); } catch { /* dianggap tidak valid */ } finally { clearTimeout(to); }
  try { j = JSON.parse(txt); } catch { j = null; }
  if (!j || typeof j !== 'object') {
    // Hosting gratis kadang membalas halaman "pemeriksaan keamanan" (HTML) alih-alih JSON saat cookie-nya habis/tidak cocok.
    if (isChallenge(txt)) { const er = new Error('Pemeriksaan keamanan hosting menghalangi sambungan. Muat ulang halaman.'); er.challenge = true; er.status = res.status; throw er; }
    j = { ok: false, error: 'Respon server tidak valid' };
  }
  if (!j.ok) {
    const e = new Error(j.error || 'Gagal'); e.status = res.status; e.fields = j.fields || {}; e.data = j;
    if (res.status === 401 && !opt.quiet) { S.user = null; if (!location.hash.startsWith('#/login')) location.hash = '#/login'; }
    if (res.status === 403 && j.csrf) await boot(true);
    throw e;
  }
  return j.data;
}
export const GET = (r) => api('GET', r);
export const POST = (r, b, o) => api('POST', r, b, o);
export async function boot(quiet = false) {
  const d = await api('GET', 'me', undefined, { quiet: true });
  S.csrf = d.csrf; S.user = d.user; S.last = d.last_event; S.unread = d.unread; S.appName = d.app_name; S.rt = d.realtime; S.pollMs = d.poll_ms || 8000;
  if (S.user) { try { setUsers(await GET('users')); } catch {} }
  return d;
}

/* ---------- UI helper ---------- */
const $ = (s, r = document) => r.querySelector(s);
export { $ };
export function toast(msg, kind = '') {
  let box = $('.toasts'); if (!box) { box = document.createElement('div'); box.className = 'toasts'; box.setAttribute('role', 'status'); document.body.append(box); }
  const t = document.createElement('div'); t.className = 'toast ' + kind; t.textContent = msg; box.append(t); setTimeout(() => t.remove(), kind === 'bad' ? 5000 : 2800);
}
export function sheet(content, bind, onClose) {
  const bg = document.createElement('div'); bg.className = 'sheetbg';
  const sh = document.createElement('div'); sh.className = 'sheet'; sh.setAttribute('role', 'dialog'); sh.setAttribute('aria-modal', 'true');
  sh.innerHTML = content.s; bg.append(sh); document.body.append(bg);
  let closed = false;
  const close = () => { if (closed) return; closed = true; bg.remove(); document.removeEventListener('keydown', esc_); onClose && onClose(); };
  const esc_ = (e) => { if (e.key === 'Escape') close(); };
  document.addEventListener('keydown', esc_);
  bg.addEventListener('mousedown', (e) => { if (e.target === bg) close(); });
  sh.querySelectorAll('[data-close]').forEach((b) => b.addEventListener('click', close));
  bind && bind(sh, close);
  return close;
}
export function confirmBox(msg, okLabel = 'Ya', danger = false) {
  return new Promise((res) => {
    let done = false; const fin = (v) => { if (!done) { done = true; res(v); } };
    sheet(html`<h2>Konfirmasi</h2><p class="muted" style="margin-bottom:18px">${msg}</p><div class="grid2"><button class="btn" data-close>Batal</button><button class="btn ${danger ? 'danger' : 'peach'}" id="cb-ok">${okLabel}</button></div>`,
      (sh, c) => { sh.querySelector('#cb-ok').onclick = () => { fin(true); c(); }; }, () => fin(false));
  });
}
/** Jalankan aksi async pada tombol: cegah klik ganda, tampilkan error sebagai toast. */
export async function busy(btn, fn) {
  if (btn.disabled) return; btn.disabled = true; const old = btn.innerHTML;
  try { return await fn(); } catch (e) { toast(e.message, 'bad'); markErr(btn.closest('form,.sheet,.view') || document, e.fields); } finally { btn.disabled = false; if (document.body.contains(btn)) btn.innerHTML = old; }
}
export function markErr(root, fields) {
  root.querySelectorAll('.field.err').forEach((f) => f.classList.remove('err'));
  Object.keys(fields || {}).forEach((k) => root.querySelector(`[name="${k}"]`)?.closest('.field')?.classList.add('err'));
}
export const empty = (icon, text) => html`<div class="empty">${ic(icon)}<div>${text}</div></div>`;
export const skeleton = () => raw('<div class="skel"></div>'.repeat(3));
export const userOptions = (sel, includeInactiveId) => html`${S.users.filter((u) => u.is_active || Number(u.id) === Number(includeInactiveId) || Number(u.id) === Number(sel)).map((u) => html`<option value="${u.id}" ${Number(u.id) === Number(sel) ? raw('selected') : ''}>${u.name}</option>`)}`;
export const fileUrl = (kind, name) => `api.php?r=file/${kind}/${name}`;

/* ---------- realtime (SSE → fallback polling) ---------- */
let es = null, pollT = null, errs = 0, bt = null;
const bus = new EventTarget();
export const onRealtime = (fn) => bus.addEventListener('rt', (e) => fn(e.detail));
function handle(type, payload) {
  if (type === 'notification') { S.unread++; toast(payload.title || 'Notifikasi baru'); updateBadge(); }
  bus.dispatchEvent(new CustomEvent('rt', { detail: { type, payload } }));
}
export function updateBadge() { document.querySelectorAll('[data-badge]').forEach((b) => { b.textContent = S.unread > 9 ? '9+' : S.unread; b.hidden = !S.unread; }); }
export function startRealtime() {
  stopRealtime(); if (!S.user) return;
  const mark = (on) => { const c = $('.conn'); if (on) c?.remove(); else if (!c) { const d = document.createElement('div'); d.className = 'conn'; d.textContent = 'Menyambung ulang…'; document.body.append(d); } };
  if (S.rt !== 'poll' && window.EventSource && errs < 6) {
    es = new EventSource('stream.php?since=' + S.last);
    es.onopen = () => { errs = 0; clearTimeout(bt); mark(true); };
    es.onmessage = null;
    es.addEventListener('msg', (e) => { S.last = Number(e.lastEventId) || S.last; const d = JSON.parse(e.data); handle(d.type, d.payload); });
    es.onerror = () => { clearTimeout(bt); bt = setTimeout(() => mark(false), 6000); if (!document.hidden && ++errs >= 6) { es.close(); startRealtime(); } };
  } else {
    const tick = async () => { if (document.hidden) return; try { const d = await api('GET', 'events?since=' + S.last, undefined, { quiet: true }); mark(true); S.last = d.last; d.events.forEach((e) => handle(e.type, e.payload)); } catch (e) {
      mark(false); const c = $('.conn');
      if (e.challenge && c) { c.textContent = 'Sesi keamanan hosting habis — ketuk untuk memuat ulang'; c.style.cursor = 'pointer'; c.onclick = () => recoverChallenge(true); }
    } };
    pollT = setInterval(tick, S.pollMs || 8000);
  }
}
export function stopRealtime() { es?.close(); es = null; clearInterval(pollT); pollT = null; }
document.addEventListener('visibilitychange', () => { if (!document.hidden && S.user) { errs = 0; startRealtime(); bus.dispatchEvent(new CustomEvent('rt', { detail: { type: 'visible', payload: {} } })); } });
export const refresh = () => dispatchEvent(new HashChangeEvent('hashchange'));
