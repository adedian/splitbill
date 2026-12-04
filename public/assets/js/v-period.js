import { S, html, raw, ic, $, GET, POST, rp, rpS, fdate, today, ymd, uid, avatar, uname, tag, empty, busy, toast, confirmBox, isAdmin, num } from './core.js';
import { reportBlock } from './v-report.js';
import { openPaySheet } from './v-pay.js';

const MODE = { excel: 'Bilateral per pasangan (sesuai Excel)', minimal: 'Transfer minimal' };

export async function periodList() {
  const rows = await GET('periods');
  return {
    title: 'Totalan Hutang', nav: '/period',
    html: html`${rows.length ? rows.map((p) => html`<a class="item" href="#/period/${p.id}"><div class="grow"><div class="t">${p.name}</div><div class="s">${fdate(p.date_from)} – ${fdate(p.date_to)} · ${p.trx_count} transaksi · ${p.type}</div></div>${tag(p.status)}</a>`) : empty('layers', 'Belum ada totalan. Gabungkan beberapa transaksi menjadi satu totalan.')}
      <a class="fab" href="#/period/new" aria-label="Totalan baru">${ic('plus')}</a>`,
  };
}

export async function periodForm({ id }) {
  const cur = id ? await GET('periods/' + id) : null;
  const setg = await GET('settings').catch(() => ({}));
  if (cur && cur.period.status !== 'draft') return { title: 'Ubah totalan', back: '#/period/' + id, live: false, html: html`<div class="card">Hanya totalan berstatus draft yang dapat diubah.</div>` };
  const now = new Date();
  const preset = (t) => { const d = new Date(); if (t === 'harian') return [ymd(d), ymd(d)]; if (t === 'mingguan') { const w = (d.getDay() + 6) % 7, a = new Date(d); a.setDate(d.getDate() - w); const b = new Date(a); b.setDate(a.getDate() + 6); return [ymd(a), ymd(b)]; } return [ymd(new Date(d.getFullYear(), d.getMonth(), 1)), ymd(new Date(d.getFullYear(), d.getMonth() + 1, 0))]; };
  const st = cur ? { name: cur.period.name, type: cur.period.type, from: cur.period.date_from, to: cur.period.date_to, mode: cur.period.mode, sel: new Set(cur.trx.map((t) => t.id)), named: true }
    : { name: '', type: 'bulanan', from: preset('bulanan')[0], to: preset('bulanan')[1], mode: 'excel', sel: new Set(), named: false, first: true };
  if (!cur && setg.default_mode) st.mode = setg.default_mode;
  const idem = uid();
  return {
    title: id ? 'Ubah totalan' : 'Totalan baru', back: id ? '#/period/' + id : '#/period', live: false,
    html: html`<form id="pf" novalidate><div class="card"><label class="field"><span>Nama totalan</span><input name="name" maxlength="120" value="${st.name}" placeholder="mis. Totalan Desember"></label>
      <div class="seg" id="types">${['harian', 'mingguan', 'bulanan', 'custom'].map((t) => html`<button type="button" data-t="${t}" class="${st.type === t ? 'on' : ''}">${t[0].toUpperCase() + t.slice(1)}</button>`)}</div>
      <div class="grid2"><label class="field" style="margin:0"><span>Dari</span><input type="date" name="date_from" value="${st.from}"></label><label class="field" style="margin:0"><span>Sampai</span><input type="date" name="date_to" value="${st.to}"></label></div>
      <div class="seg" id="modes" style="margin-top:12px">${Object.entries(MODE).map(([k, v]) => html`<button type="button" data-m="${k}" class="${st.mode === k ? 'on' : ''}">${v}</button>`)}</div>
      <p class="tiny muted">Bilateral: tiap pasangan dinetto seperti laporan Excel. Minimal: jumlah transfer sesedikit mungkin (hak & kewajiban bersih sama).</p></div>
      <div class="sec">Pilih transaksi <span class="row gap8"><button type="button" class="btn sm" id="all">Semua</button><button type="button" class="btn sm" id="none">Kosongkan</button></span></div>
      <div id="cands"><div class="skel"></div></div>
      <div class="grid2"><a class="btn" href="#/period${id ? '/' + id : ''}">Batal</a><button class="btn peach" type="submit">${id ? 'Simpan draft' : 'Buat draft'}</button></div></form>`,
    bind(r) {
      const f = $('#pf', r); let cands = [];
      const autoName = () => { if (!st.named) f.name.value = `Totalan ${fdate(f.date_from.value)} – ${fdate(f.date_to.value)}`; };
      const draw = () => {
        const extra = (cur ? cur.trx.filter((t) => !cands.some((c) => c.id === t.id)).map((t) => ({ id: t.id, trx_date: t.date, place: t.place, capital_user_id: t.payer, total_paid: t.paid })) : []);
        const list = [...cands, ...extra];
        $('#cands', r).innerHTML = list.length ? list.map((c) => `<label class="item" style="cursor:pointer"><input type="checkbox" data-id="${c.id}" style="width:22px;min-height:22px;flex:none" ${st.sel.has(c.id) ? 'checked' : ''}><div class="grow"><div class="t">${html`${c.place}`.s}</div><div class="s">${fdate(c.trx_date)} · modal ${html`${uname(c.capital_user_id)}`.s}</div></div><b>${rp(c.total_paid)}</b></label>`).join('') : empty('receipt', 'Tidak ada transaksi final yang tersedia pada rentang ini').s;
        $('#cands', r).querySelectorAll('input[data-id]').forEach((c) => (c.onchange = () => (c.checked ? st.sel.add(+c.dataset.id) : st.sel.delete(+c.dataset.id))));
      };
      const load = async () => {
        st.from = f.date_from.value; st.to = f.date_to.value;
        cands = await GET('periods/candidates?' + new URLSearchParams({ from: st.from, to: st.to }));
        if (st.first) { cands.forEach((c) => st.sel.add(c.id)); st.first = false; }
        draw(); autoName();
      };
      $('#types', r).onclick = (e) => { const b = e.target.closest('[data-t]'); if (!b) return; st.type = b.dataset.t; r.querySelectorAll('#types button').forEach((x) => x.classList.toggle('on', x === b)); if (st.type !== 'custom') { [f.date_from.value, f.date_to.value] = preset(st.type); st.first = !cur; st.sel.clear(); st.first = true; } load(); };
      $('#modes', r).onclick = (e) => { const b = e.target.closest('[data-m]'); if (!b) return; st.mode = b.dataset.m; r.querySelectorAll('#modes button').forEach((x) => x.classList.toggle('on', x === b)); };
      ['date_from', 'date_to'].forEach((k) => (f[k].onchange = () => { st.first = false; load(); }));
      f.name.oninput = () => (st.named = true);
      $('#all', r).onclick = () => { [...cands].forEach((c) => st.sel.add(c.id)); draw(); };
      $('#none', r).onclick = () => { st.sel.clear(); draw(); };
      load();
      f.onsubmit = (e) => { e.preventDefault(); busy($('button[type=submit]', f), async () => {
        if (!st.sel.size) throw new Error('Pilih minimal satu transaksi');
        const res = await POST(id ? 'periods/' + id : 'periods', { name: f.name.value, type: st.type, date_from: f.date_from.value, date_to: f.date_to.value, mode: st.mode, trx_ids: [...st.sel] }, { idem });
        toast('Draft totalan disimpan', 'ok'); location.hash = '#/period/' + res.period.id;
      }); };
    },
  };
}

export async function periodDetail({ id }) {
  const d = await GET('periods/' + id); const p = d.period, me = S.user.id;
  const place = Object.fromEntries(d.trx.map((t) => [t.id, t.place]));
  const active = ['menunggu_penyelesaian', 'sebagian_selesai'].includes(p.status);
  return {
    title: p.name, back: '#/period', nav: '/period',
    html: html`<div class="card peach"><div class="row sp"><div><div class="small">${fdate(p.date_from)} – ${fdate(p.date_to)}</div><div class="bold" style="font-size:20px">${p.name}</div></div>${tag(p.status)}</div>
        <div class="small" style="margin-top:8px">${MODE[p.mode]} · ${p.trx_count} transaksi${p.status !== 'draft' && p.confirmed_at ? ' · dikonfirmasi ' + fdate(p.confirmed_at) : ''}</div>
        ${p.status !== 'draft' && p.status !== 'dibatalkan' ? html`<div class="tiny" style="margin-top:6px">${ic('lock')} Snapshot perhitungan dibekukan; perubahan transaksi tidak memengaruhi totalan ini.</div>` : ''}
        ${d.can_edit && ['draft', 'menunggu_penyelesaian', 'sebagian_selesai'].includes(p.status) ? html`<div class="row gap8 wrap" style="margin-top:14px">${p.status === 'draft' ? html`<button class="btn dark" id="cf">${ic('check')} Konfirmasi</button><a class="btn dark" href="#/period/${id}/edit">${ic('edit')} Ubah</a>` : ''}<button class="btn danger" id="cc">${ic('x')} Batalkan</button></div>` : ''}</div>
      ${p.status === 'draft' ? html`<div class="card flat small">Draft: hasil di bawah dihitung langsung dari transaksi terpilih. Setelah dikonfirmasi, hasil dibekukan dan transaksi dikunci.</div>` : ''}
      <div class="sec">Transfer antaranggota</div>
      ${d.pairs.length ? d.pairs.map((x) => html`<div class="card"><div class="row">${avatar(x.from, 40)}<span class="muted">${ic('chev')}</span>${avatar(x.to, 40)}<div class="grow"><div class="bold">${uname(x.from)} → ${uname(x.to)}</div>${x.id ? tag(x.status) : ''}</div><b style="font-size:19px">${rp(x.amount_r)}</b></div>
        ${x.id ? html`<div class="bar" style="--c:var(--mint);margin-top:12px"><i style="width:${x.amount_r ? (x.paid / x.amount_r) * 100 : 0}%"></i></div><div class="tiny muted" style="margin-top:4px">Dibayar ${rp(x.paid)} dari ${rp(x.amount_r)}</div>` : ''}
        ${x.payments.length ? html`<details class="acc"><summary>Riwayat pembayaran (${x.payments.length})</summary>${x.payments.map((y) => html`<div class="bd">${fdate(y.paid_at)} · ${rp(y.amount)} · ${tag(y.status)}</div>`)}</details>` : ''}
        ${x.breakdown.length ? html`<details class="acc"><summary>Asal perhitungan</summary>${x.breakdown.map((b) => html`<div class="bd">#${b.trx_id} ${place[b.trx_id] || ''}: ${rpS(+b.amount)}</div>`)}</details>` : ''}
        ${x.id && active && (x.from === me || isAdmin()) && x.status !== 'lunas' ? html`<button class="btn peach block" style="margin-top:12px" data-pay='${JSON.stringify({ id: x.id, to: x.to, amount_r: x.amount_r, paid: x.paid, pending: x.payments.filter((y) => y.status === 'menunggu').reduce((a, y) => a + +y.amount, 0) })}'>${ic('wallet')} Bayar</button>` : ''}</div>`) : empty('check', 'Semua impas — tidak ada transfer.')}
      <div class="sec">Ringkasan per orang</div>
      <div class="card" style="padding:6px 18px">${d.summary.map((s) => html`<div class="row" style="padding:12px 0">${avatar(s.user_id, 38)}<div class="grow"><div class="bold">${uname(s.user_id)}</div><div class="tiny muted">tagihan ${rp(s.bill_r)} · modal ${rp(s.capital_r)}</div></div><b class="${s.net_r >= 0 ? 'pos' : 'neg'}">${rpS(s.net_r)}</b></div>`)}</div>
      <div class="sec">Transaksi dalam totalan</div>
      ${d.trx.map((t) => html`<a class="item" href="#/trx/${t.id}">${avatar(t.payer, 40)}<div class="grow"><div class="t">${t.place}</div><div class="s">${fdate(t.date)} · modal ${uname(t.payer)}</div></div><b>${rp(t.paid_r)}</b></a>`)}
      ${d.report ? html`<div class="sec">Laporan saya</div>${reportBlock(d.report)}` : ''}`,
    bind(r) {
      r.querySelectorAll('[data-pay]').forEach((b) => (b.onclick = () => openPaySheet(JSON.parse(b.dataset.pay))));
      $('#cf', r)?.addEventListener('click', async (e) => { const b = e.currentTarget; if (await confirmBox('Konfirmasi totalan? Hasil dibekukan sebagai snapshot dan transaksi di dalamnya dikunci. Anggota akan menerima notifikasi.', 'Konfirmasi')) busy(b, async () => { await POST(`periods/${id}/confirm`, {}, { idem: uid() }); toast('Totalan dikonfirmasi', 'ok'); dispatchEvent(new HashChangeEvent('hashchange')); }); });
      $('#cc', r)?.addEventListener('click', async (e) => { const b = e.currentTarget; if (await confirmBox('Batalkan totalan ini? Transaksi akan dilepas dari totalan. Tidak bisa jika sudah ada pembayaran.', 'Batalkan totalan', true)) busy(b, async () => { await POST(`periods/${id}/cancel`, {}); toast('Totalan dibatalkan'); dispatchEvent(new HashChangeEvent('hashchange')); }); });
    },
  };
}
