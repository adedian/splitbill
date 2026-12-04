import { S, html, raw, ic, $, GET, rp, rpS, fdate, today, ymd, avatar, uname, empty, isAdmin, num } from './core.js';

/** Blok laporan per pengguna (padanan REPORT Excel). r = respons ReportService::user. */
export function reportBlock(r, { audit = true } = {}) {
  const sisa = r.sisa_r;
  return html`<div class="card"><div class="row">${avatar(r.user_id, 46)}<div class="grow"><div class="bold" style="font-size:18px">${uname(r.user_id)}</div><div class="small muted">Laporan tagihan & pembayaran</div></div></div></div>
    ${r.rows.length ? r.rows.map((x) => html`<div class="item" style="cursor:default"><div class="grow"><div class="t">${x.place}</div><div class="s">${fdate(x.date)} · <a href="#/trx/${x.trx_id}" style="text-decoration:underline">detail</a></div></div>
      <div class="right"><div class="bold">${rp(x.bill_r)}</div><span class="tag ${x.pay === 'modal' ? 'ok' : 'info'}">${x.pay === 'modal' ? 'Modal Sendiri' : 'Transfer ke ' + uname(x.payer)}</span></div></div>`) : empty('chart', 'Belum ada transaksi final pada periode ini')}
    <div class="card"><div class="kv"><span>Total tagihan</span><b>${rp(r.total_r)}</b></div>
      <div class="kv"><span>Potong modal</span><b class="${r.potong_modal_r < 0 ? 'neg' : ''}">${rp(r.potong_modal_r)}</b></div>
      <div class="kv" style="font-size:18px"><span class="bold">${sisa >= 0 ? 'Sisa uang diterima' : 'Sisa yang harus dibayar'}</span><b class="${sisa >= 0 ? 'pos' : 'neg'}">${rpS(sisa)}</b></div></div>
    <div class="sec">Rincian terima / bayar</div>
    ${r.details.length ? r.details.map((d) => html`<div class="card" style="padding:14px 18px"><div class="row">${avatar(d.other, 36)}<div class="grow"><div class="bold">${d.amount >= 0 ? 'Terima dari' : 'Bayar ke'} ${uname(d.other)}</div></div><b class="${d.amount >= 0 ? 'pos' : 'neg'}">${rpS(d.amount)}</b></div>
      ${audit && d.breakdown.length ? html`<details class="acc"><summary>Asal perhitungan (${d.breakdown.length} transaksi)</summary>${d.breakdown.map((b) => html`<div class="bd">Trx <a href="#/trx/${b.trx_id}" style="text-decoration:underline">#${b.trx_id}</a>: ${rpS(+b.amount)} <span class="tiny">(${num(+b.amount, 2)})</span></div>`)}</details>` : ''}</div>`) : html`<div class="muted small center">Tidak ada transfer antaranggota.</div>`}`;
}

export default async function report({ q }) {
  const uidSel = q.get('user_id') || String(S.user.id);
  const from = q.get('from') || '', to = q.get('to') || '';
  const r = await GET('report?' + new URLSearchParams({ user_id: uidSel, from, to }));
  const now = new Date(), m1 = ymd(new Date(now.getFullYear(), now.getMonth(), 1)), m2 = ymd(new Date(now.getFullYear(), now.getMonth() + 1, 0));
  return {
    title: 'Laporan', nav: '/report',
    html: html`<form id="rf" class="card flat"><div class="grid2">
        ${isAdmin() ? html`<label class="field" style="grid-column:1/-1"><span>Pengguna</span><select name="user_id">${S.users.map((u) => html`<option value="${u.id}" ${String(u.id) === uidSel ? raw('selected') : ''}>${u.name}</option>`)}</select></label>` : ''}
        <label class="field" style="margin:0"><span>Dari</span><input type="date" name="from" value="${from}"></label><label class="field" style="margin:0"><span>Sampai</span><input type="date" name="to" value="${to}"></label></div>
        <div class="row gap8 wrap" style="margin-top:10px"><button type="button" class="btn sm" data-r="${m1}|${m2}">Bulan ini</button><button type="button" class="btn sm" data-r="|">Semua</button><button class="btn sm peach" type="submit">Terapkan</button></div></form>
      ${r.drafts ? html`<div class="card flat small">${r.drafts} transaksi masih draft (total dibayar belum diisi) dan belum dihitung.</div>` : ''}
      ${reportBlock(r)}
      <div class="card flat tiny muted">Tampilan dibulatkan ke Rupiah; perhitungan memakai presisi penuh. Positif = terima, negatif = bayar. Totalan resmi dibuat di menu Totalan.</div>`,
    bind(root) {
      const f = $('#rf', root); const go = () => { location.hash = '#/report?' + new URLSearchParams({ user_id: f.user_id?.value || S.user.id, from: f.from.value, to: f.to.value }); };
      f.onsubmit = (e) => { e.preventDefault(); go(); }; f.user_id?.addEventListener('change', go);
      root.querySelectorAll('[data-r]').forEach((b) => (b.onclick = () => { const [a, c] = b.dataset.r.split('|'); f.from.value = a; f.to.value = c; go(); }));
    },
  };
}
