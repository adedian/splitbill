// Notifikasi push di perangkat (Web Push + VAPID). Tombol memakai atribut data-push*, ditangani satu listener global.
import { html, GET, POST, toast, $ } from './core.js';

const b64uToBytes = (s) => { const b = atob((s + '='.repeat((4 - (s.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/')); return Uint8Array.from(b, (c) => c.charCodeAt(0)); };
const sameKey = (buf, bytes) => { if (!buf) return false; const a = new Uint8Array(buf); return a.length === bytes.length && a.every((v, i) => v === bytes[i]); };
const isIOS = () => /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
const isStandalone = () => matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;

/** 'unsupported' | 'ios-install' | 'denied' | 'off' | 'on' */
export async function pushState() {
  if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) return isIOS() && !isStandalone() ? 'ios-install' : 'unsupported';
  if (Notification.permission === 'denied') return 'denied';
  const reg = await navigator.serviceWorker.getRegistration();
  const sub = reg ? await reg.pushManager.getSubscription() : null;
  return sub && Notification.permission === 'granted' ? 'on' : 'off';
}

async function subscribe() {
  const reg = await navigator.serviceWorker.ready; const { key } = await GET('push/key'); const bytes = b64uToBytes(key);
  let sub = await reg.pushManager.getSubscription();
  if (sub && !sameKey(sub.options && sub.options.applicationServerKey, bytes)) { await sub.unsubscribe(); sub = null; }
  if (!sub) sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: bytes });
  await POST('push/subscribe', sub.toJSON());
}

export async function enablePush() {
  if (Notification.permission !== 'granted') { const p = await Notification.requestPermission(); if (p !== 'granted') throw new Error('Izin notifikasi tidak diberikan'); }
  await subscribe();
}
export async function disablePush() {
  const reg = await navigator.serviceWorker.getRegistration(); const sub = reg && await reg.pushManager.getSubscription();
  if (sub) { await POST('push/unsubscribe', { endpoint: sub.endpoint }).catch(() => {}); await sub.unsubscribe(); }
}
/** Sinkronkan langganan ke server sekali per sesi (mis. setelah login di perangkat yang sudah mengizinkan). */
export async function syncPush() {
  try {
    if (!('PushManager' in window) || !('Notification' in window) || Notification.permission !== 'granted' || sessionStorage.getItem('pushsync')) return;
    sessionStorage.setItem('pushsync', '1'); await subscribe();
  } catch { /* abaikan: tidak kritis */ }
}

const MSG = {
  unsupported: 'Browser ini belum mendukung notifikasi push.',
  'ios-install': 'Di iPhone/iPad, pasang dulu aplikasinya: buka di Safari → Bagikan → Tambah ke Layar Utama, lalu buka dari ikon di layar utama dan aktifkan di sini.',
  denied: 'Notifikasi diblokir untuk situs ini. Izinkan lewat pengaturan situs/aplikasi di browser, lalu muat ulang.',
  off: 'Dapat pemberitahuan tagihan, totalan, dan pembayaran di perangkat ini, walau aplikasi sedang ditutup.',
  on: 'Notifikasi aktif di perangkat ini ✓',
};
export function pushBoxHtml(st) {
  return html`<h3 style="margin-bottom:8px">Notifikasi di perangkat ini</h3><p class="muted small" style="margin-bottom:12px">${MSG[st] || MSG.unsupported}</p>
    ${st === 'off' ? html`<button type="button" class="btn peach block" data-pushon>Aktifkan notifikasi</button>` : ''}
    ${st === 'on' ? html`<div class="grid2 stack"><button type="button" class="btn block" data-pushtest style="margin-bottom:10px">Kirim notifikasi uji</button><button type="button" class="btn block" data-pushoff>Matikan</button></div>` : ''}`;
}
export async function refreshPushBox() {
  const box = $('#pushbox'); if (!box) return;
  box.innerHTML = pushBoxHtml(await pushState().catch(() => 'unsupported')).s;
}
export function pushPromoHtml() {
  return html`<div class="card flat row sp" id="pushpromo" style="padding:14px 18px;gap:12px"><div class="grow"><div class="bold">Aktifkan notifikasi</div><div class="small muted">Tahu langsung saat ada tagihan, totalan, atau pembayaran.</div></div><button type="button" class="btn sm peach" data-pushon>Aktifkan</button><button type="button" class="iconbtn" data-pushno aria-label="Tutup">✕</button></div>`;
}
export async function shouldPromo() {
  try { return localStorage.getItem('pushpromo') !== 'no' && Notification.permission === 'default' && (await pushState()) === 'off'; } catch { return false; }
}

export function initPushUi() {
  document.addEventListener('click', async (e) => {
    const b = e.target.closest('[data-pushon],[data-pushoff],[data-pushtest],[data-pushno]'); if (!b) return;
    if (b.hasAttribute('data-pushno')) { try { localStorage.setItem('pushpromo', 'no'); } catch { /* abaikan */ } $('#pushpromo')?.remove(); return; }
    b.disabled = true;
    try {
      if (b.hasAttribute('data-pushon')) { await enablePush(); toast('Notifikasi diaktifkan'); $('#pushpromo')?.remove(); }
      else if (b.hasAttribute('data-pushoff')) { await disablePush(); toast('Notifikasi dimatikan'); }
      else { const r = await POST('push/test', {}); toast(r.sent ? 'Notifikasi uji dikirim — cek bilah notifikasi perangkat' : 'Server tidak berhasil mengirim (kode ' + r.status.join(',') + (r.errors && r.errors.length ? ': ' + r.errors.join('; ') : '') + ')', r.sent ? '' : 'bad'); }
    } catch (err) { toast(err.message || 'Gagal', 'bad'); }
    b.disabled = false; refreshPushBox();
  });
}
