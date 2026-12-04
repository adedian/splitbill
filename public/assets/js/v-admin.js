import { S, html, raw, ic, $, GET, POST, rp, fdate, ftime, avatar, uname, empty, busy, toast, sheet, confirmBox, isAdmin, roleLabel, setUsers, boot, updateBadge, tag, fileUrl, refresh } from './core.js';

const form = (u, me) => html`<form id="uf" novalidate>
  <label class="field"><span>Nama lengkap</span><input name="name" value="${u?.name || ''}" maxlength="100" required></label>
  <div class="grid2"><label class="field"><span>Username</span><input name="username" value="${u?.username || ''}" maxlength="30" autocapitalize="none" ${me ? raw('readonly') : ''}></label>
    <label class="field"><span>Email (opsional)</span><input name="email" type="email" value="${u?.email || ''}"></label></div>
  ${isAdmin() && !me ? html`<div class="grid2"><label class="field"><span>Peran</span><select name="role"><option value="anggota" ${u?.role === 'anggota' ? raw('selected') : ''}>Anggota</option><option value="admin" ${u?.role === 'admin' ? raw('selected') : ''}>Admin</option>${S.user.role === 'super_admin' ? html`<option value="super_admin" ${u?.role === 'super_admin' ? raw('selected') : ''}>Super Admin</option>` : ''}</select></label>
    ${u ? html`<label class="field"><span>Status</span><select name="is_active"><option value="1" ${u.is_active ? raw('selected') : ''}>Aktif</option><option value="0" ${!u.is_active ? raw('selected') : ''}>Nonaktif</option></select></label>` : ''}</div>` : ''}
  ${me ? html`<label class="field"><span>Password saat ini (wajib jika mengganti password)</span><input name="current_password" type="password" autocomplete="current-password"></label>` : ''}
  <label class="field"><span>${u ? 'Password baru (kosongkan jika tidak diubah)' : 'Password (min. 8 karakter)'}</span><input name="password" type="password" autocomplete="new-password"></label>
  <label class="field"><span>Foto profil (opsional)</span><input name="avatar" type="file" accept="image/jpeg,image/png,image/webp"></label>
  <div class="grid2"><button type="button" class="btn" data-close>Batal</button><button class="btn peach" type="submit">Simpan</button></div></form>`;

async function saveUser(f, id, close, selfEdit) {
  const data = {}; for (const el of f.elements) if (el.name && el.type !== 'file' && el.value !== '' && !el.readOnly) data[el.name] = el.name === 'is_active' ? +el.value : el.value;
  if (!data.name) throw Object.assign(new Error('Nama wajib diisi'), { fields: { name: 1 } });
  const fd = new FormData(); fd.append('data', JSON.stringify(data)); if (f.avatar.files[0]) fd.append('avatar', f.avatar.files[0]);
  await POST(id ? 'users/' + id : 'users', fd); toast('Tersimpan', 'ok'); close();
  if (selfEdit) await boot(true); else setUsers(await GET('users')); refresh();
}

export async function members() {
  const list = await GET('users'); setUsers(list);
  return {
    title: 'Anggota', back: '#/profile', nav: '/profile',
    html: html`${isAdmin() ? html`<button class="btn peach block" id="add" style="margin-bottom:16px">${ic('plus')} Tambah anggota</button>` : ''}
      ${list.map((u) => html`<div class="item" data-u="${u.id}">${avatar(u, 48)}<div class="grow"><div class="t">${u.name}</div><div class="s">@${u.username}${u.email ? ' · ' + u.email : ''}</div></div><div class="right"><span class="tag ${u.role === 'anggota' ? '' : 'warn'}">${roleLabel(u.role)}</span>${u.is_active ? '' : html`<div><span class="tag bad">Nonaktif</span></div>`}</div></div>`)}`,
    bind(r) {
      $('#add', r)?.addEventListener('click', () => sheet(html`<h2>Anggota baru</h2>${form(null, false)}`, (sh, close) => { const f = $('#uf', sh); f.onsubmit = (e) => { e.preventDefault(); busy($('button[type=submit]', f), () => saveUser(f, null, close, false)); }; }));
      r.querySelectorAll('[data-u]').forEach((el) => (el.onclick = () => {
        const u = list.find((x) => x.id === +el.dataset.u);
        if (!isAdmin()) return;
        sheet(html`<h2>${u.name}</h2><div class="row gap8" style="margin-bottom:12px"><button class="btn sm" id="hist">Riwayat</button></div>${form(u, u.id === S.user.id)}`, (sh, close) => {
          const f = $('#uf', sh); f.onsubmit = (e) => { e.preventDefault(); busy($('button[type=submit]', f), () => saveUser(f, u.id, close, u.id === S.user.id)); };
          $('#hist', sh).onclick = async () => { const h = await GET(`users/${u.id}/history`); close(); sheet(html`<h2>Riwayat ${u.name}</h2><div class="sec" style="margin-top:0">Transaksi</div>${h.trx.map((t) => html`<a class="item" href="#/trx/${t.id}" data-close><div class="grow"><div class="t">${t.place}</div><div class="s">${fdate(t.trx_date)}</div></div>${tag(t.status)}</a>`)}<div class="sec">Pembayaran</div>${h.payments.length ? h.payments.map((p) => html`<div class="item" style="cursor:default"><div class="grow"><div class="t">${uname(p.payer_id)} → ${uname(p.receiver_id)}</div><div class="s">${fdate(p.paid_at)}</div></div><b>${rp(p.amount)}</b>${tag(p.status)}</div>`) : html`<div class="muted small">Belum ada</div>`}<button class="btn block" data-close style="margin-top:12px">Tutup</button>`); };
        });
      }));
    },
  };
}

import { refreshPushBox } from './push.js';
const isStandalone = () => matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
const isIOS = () => /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
// Tombol selalu bisa ditekan: pakai prompt bawaan bila browser menyediakannya, jika tidak tampilkan petunjuk manual.
async function installApp() {
  const ev = window.__install;
  if (ev) {
    window.__install = null;
    try { ev.prompt(); const c = await ev.userChoice; if (c?.outcome === 'accepted') { toast('Aplikasi sedang dipasang'); return; } } catch { /* jatuh ke petunjuk manual */ }
    return;
  }
  const steps = isIOS()
    ? html`<li>Buka halaman ini di <b>Safari</b>.</li><li>Ketuk ikon <b>Bagikan</b> (kotak dengan panah ke atas) di bawah layar.</li><li>Pilih <b>Tambah ke Layar Utama</b>, lalu ketuk <b>Tambah</b>.</li>`
    : html`<li>Ketuk menu <b>⋮</b> (tiga titik) di pojok kanan atas Chrome.</li><li>Pilih <b>Instal aplikasi</b> atau <b>Tambahkan ke layar utama</b>.</li><li>Ketuk <b>Instal</b> untuk mengonfirmasi.</li>`;
  sheet(html`<h2>Pasang aplikasi</h2><p class="muted" style="margin-bottom:10px">Browser belum menawarkan pemasangan otomatis. Pasang lewat langkah berikut:</p><ol class="steps">${steps}</ol><button type="button" class="btn peach block" data-close style="margin-top:16px">Mengerti</button>`);
}

export async function profile() {
  const u = S.user;
  return {
    title: 'Profil', nav: '/profile', live: false,
    html: html`<div class="card center">${avatar(u, 84)}<div class="bold" style="font-size:22px;margin-top:10px">${u.name}</div><div class="muted small">@${u.username} · ${roleLabel(u.role)}</div></div>
      <div class="card"><h3 style="margin-bottom:12px">Ubah profil</h3>${form(u, true)}</div>
      <div class="card" id="pushbox"><p class="muted small">Memeriksa notifikasi…</p></div>
      <a class="item" href="#/members">${ic('users')}<div class="grow t">Anggota</div>${ic('chev')}</a>
      ${isAdmin() ? html`<a class="item" href="#/log">${ic('log')}<div class="grow t">Log aktivitas</div>${ic('chev')}</a><a class="item" href="#/settings">${ic('set')}<div class="grow t">Pengaturan aplikasi</div>${ic('chev')}</a>` : ''}
      <button type="button" class="btn block" id="inst" ${isStandalone() ? raw('hidden') : ''} style="margin-bottom:12px">${ic('plus')} Pasang aplikasi di perangkat</button>
      <button class="btn danger block" data-logout>${ic('out')} Keluar</button>`,
    bind(r) {
      const f = $('#uf', r); f.onsubmit = (e) => { e.preventDefault(); busy($('button[type=submit]', f), () => saveUser(f, u.id, () => {}, true)); };
      $('#inst', r).onclick = installApp; refreshPushBox();
    },
  };
}

export async function notif() {
  const list = await GET('notifications'); S.unread = list.filter((n) => !n.read_at).length; updateBadge();
  return {
    title: 'Notifikasi', back: '#/', nav: '/',
    html: html`${S.unread ? html`<button class="btn block" id="ra" style="margin-bottom:14px">Tandai semua dibaca</button>` : ''}
      ${list.length ? list.map((n) => html`<a class="item" href="${n.link || '#/notif'}" data-n="${n.id}"><div class="grow"><div class="t">${n.title}${n.read_at ? '' : raw(' <span class="tag info">baru</span>')}</div><div class="s">${n.body || ''}</div></div><span class="tiny muted">${ftime(n.created_at)}</span></a>`) : empty('bell', 'Belum ada notifikasi')}`,
    bind(r) {
      $('#ra', r)?.addEventListener('click', async () => { await POST('notifications/read', {}); S.unread = 0; refresh(); });
      r.querySelectorAll('[data-n]').forEach((a) => a.addEventListener('click', () => POST(`notifications/${a.dataset.n}/read`, {}).catch(() => {})));
    },
  };
}

export async function logView() {
  const rows = await GET('activity');
  return {
    title: 'Log aktivitas', back: '#/profile', nav: '/profile',
    html: html`${rows.map((l) => html`<div class="card" style="padding:12px 16px"><div class="row sp"><b class="small">${l.action}</b><span class="tiny muted">${ftime(l.created_at)}</span></div><div class="tiny muted">${l.user_name || 'sistem'} · ${l.entity || ''}${l.entity_id ? ' #' + l.entity_id : ''} · ${l.ip || ''}</div>${l.detail ? html`<div class="tiny" style="word-break:break-all">${l.detail}</div>` : ''}</div>`)}`,
  };
}

export async function settings() {
  const s = await GET('settings');
  return {
    title: 'Pengaturan', back: '#/profile', nav: '/profile', live: false,
    html: html`<form id="sf" class="card"><label class="field"><span>Nama aplikasi</span><input name="app_name" value="${s.app_name}" maxlength="40"></label>
      <label class="field"><span>Mode totalan default</span><select name="default_mode"><option value="excel" ${s.default_mode === 'excel' ? raw('selected') : ''}>Bilateral per pasangan (sesuai Excel)</option><option value="minimal" ${s.default_mode === 'minimal' ? raw('selected') : ''}>Transfer minimal</option></select></label>
      <button class="btn peach block" type="submit">Simpan</button></form>`,
    bind(r) { const f = $('#sf', r); f.onsubmit = (e) => { e.preventDefault(); busy($('button', f), async () => { await POST('settings', { app_name: f.app_name.value, default_mode: f.default_mode.value }); S.appName = f.app_name.value; toast('Pengaturan tersimpan', 'ok'); }); }; },
  };
}
