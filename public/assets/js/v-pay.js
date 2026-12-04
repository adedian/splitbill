import { S, html, raw, ic, $, GET, POST, rp, fdate, ftime, today, uid, avatar, uname, tag, empty, busy, toast, sheet, confirmBox, isAdmin, fileUrl, refresh } from './core.js';

const METHODS = { transfer: 'Transfer bank', tunai: 'Tunai', ewallet: 'E-wallet', lainnya: 'Lainnya' };
const proofLink = (p) => (p ? html`<a class="tag info" target="_blank" rel="noopener" href="${fileUrl('proofs', p)}">${ic('file')} Bukti</a>` : '');

/** Sheet catat pembayaran. row: {id,to,amount_r,paid,pending} */
export function openPaySheet(row) {
  const room = Math.max(0, row.amount_r - row.paid - (row.pending || 0)); const idem = uid();
  if (room <= 0) return toast('Tidak ada sisa yang dapat dibayar (mungkin ada yang menunggu konfirmasi)', 'bad');
  sheet(html`<h2>Bayar ke ${uname(row.to)}</h2><p class="small muted" style="margin-bottom:12px">Sisa kewajiban <b>${rp(room)}</b>. Pembayaran sebagian diperbolehkan; status lunas hanya setelah dikonfirmasi penerima.</p>
    <form id="pf" novalidate><label class="field"><span>Nominal (Rp)</span><input name="amount" type="number" inputmode="numeric" min="1" max="${room}" step="1" value="${room}" required></label>
      <div class="grid2 stack"><label class="field"><span>Tanggal</span><input name="paid_at" type="date" value="${today()}"></label>
        <label class="field"><span>Metode</span><select name="method">${Object.entries(METHODS).map(([k, v]) => html`<option value="${k}">${v}</option>`)}</select></label></div>
      <label class="field"><span>Catatan</span><input name="note" maxlength="255"></label>
      <label class="field"><span>Bukti transfer (JPG/PNG/WEBP/PDF, maks 4 MB)</span><input type="file" name="proof" accept="image/jpeg,image/png,image/webp,application/pdf"></label>
      <div class="grid2"><button type="button" class="btn" data-close>Batal</button><button class="btn peach" type="submit">Kirim</button></div></form>`,
  (sh, close) => {
    const f = $('#pf', sh);
    f.onsubmit = (e) => { e.preventDefault(); busy($('button[type=submit]', f), async () => {
      const fd = new FormData(); fd.append('data', JSON.stringify({ debt_detail_id: row.id, amount: f.amount.value, paid_at: f.paid_at.value, method: f.method.value, note: f.note.value }));
      if (f.proof.files[0]) fd.append('proof', f.proof.files[0]);
      const r = await POST('pay', fd, { idem }); toast(r.duplicate ? 'Pembayaran sudah tercatat' : 'Pembayaran dikirim, menunggu konfirmasi penerima', 'ok'); close(); refresh();
    }); };
  });
}

function decideSheet(p) {
  sheet(html`<h2>Tolak pembayaran</h2><p class="small muted" style="margin-bottom:10px">${rp(p.amount)} dari ${uname(p.payer_id)}. Pembayaran ditolak tidak mengurangi sisa kewajiban.</p>
    <label class="field"><span>Alasan (opsional)</span><input id="dn" maxlength="255"></label><div class="grid2"><button class="btn" data-close>Batal</button><button class="btn danger" id="dok">Tolak</button></div>`,
  (sh, close) => { $('#dok', sh).onclick = (e) => busy(e.currentTarget, async () => { await POST(`pay/${p.id}/decide`, { decision: 'tolak', note: $('#dn', sh).value }); toast('Pembayaran ditolak'); close(); refresh(); }); });
}

export default async function pay({ q }) {
  const tab = q.get('tab') || 'owe', all = q.get('all') ? '&all=1' : '';
  const d = await GET('pay?' + (all ? 'all=1' : ''));
  const tabs = [['owe', 'Hutang', d.owe.length], ['recv', 'Piutang', d.receive.length], ['conf', 'Konfirmasi', d.to_confirm.length], ['hist', 'Riwayat', 0]];
  const card = (x, mine) => {
    const rem = x.amount_rounded - x.paid, pend = +x.pending;
    return html`<div class="card"><div class="row">${avatar(mine ? x.to_user : x.from_user, 44)}<div class="grow"><div class="bold">${mine ? 'Bayar ke ' + uname(x.to_user) : 'Terima dari ' + uname(x.from_user)}</div><a class="small muted" href="#/period/${x.period_id}" style="text-decoration:underline">${x.period_name}</a></div>${tag(x.status)}</div>
      <div class="row sp" style="margin:12px 0 6px"><span class="muted small">Sisa</span><b class="big ${mine ? 'neg' : 'pos'}" style="font-size:26px">${rp(rem)}</b></div>
      <div class="bar" style="--c:var(--mint)"><i style="width:${x.amount_rounded ? (x.paid / x.amount_rounded) * 100 : 0}%"></i></div>
      <div class="row sp tiny muted" style="margin-top:6px"><span>Dibayar ${rp(x.paid)} dari ${rp(x.amount_rounded)}</span>${pend ? html`<span>menunggu konfirmasi ${rp(pend)}</span>` : ''}</div>
      ${mine || isAdmin() ? html`<button class="btn peach block" style="margin-top:12px" data-pay='${JSON.stringify({ id: x.id, to: x.to_user, amount_r: +x.amount_rounded, paid: +x.paid, pending: pend })}'>${ic('wallet')} Bayar</button>` : ''}</div>`;
  };
  let body;
  if (tab === 'owe') body = d.owe.length ? d.owe.map((x) => card(x, true)) : empty('check', 'Tidak ada hutang yang perlu dibayar');
  else if (tab === 'recv') body = d.receive.length ? d.receive.map((x) => card(x, false)) : empty('wallet', 'Tidak ada piutang');
  else if (tab === 'conf') body = d.to_confirm.length ? d.to_confirm.map((p) => html`<div class="card"><div class="row">${avatar(p.payer_id, 44)}<div class="grow"><div class="bold">${uname(p.payer_id)} membayar ${rp(p.amount)}</div><div class="small muted">${p.period_name} · ${METHODS[p.method]} · ${fdate(p.paid_at)}</div></div></div>
      ${p.note ? html`<p class="small" style="margin-top:8px">${p.note}</p>` : ''}<div style="margin-top:8px">${proofLink(p.proof_img)}</div>
      <div class="grid2" style="margin-top:12px"><button class="btn danger" data-no='${JSON.stringify({ id: p.id, amount: +p.amount, payer_id: p.payer_id })}'>${ic('x')} Tolak</button><button class="btn peach" data-ok="${p.id}">${ic('check')} Terima</button></div></div>`) : empty('check', 'Tidak ada pembayaran yang menunggu konfirmasi')
  else body = d.history.length ? d.history.map((p) => html`<div class="item" style="cursor:default">${avatar(p.payer_id, 40)}<div class="grow"><div class="t">${uname(p.payer_id)} → ${uname(p.receiver_id)}</div><div class="s">${p.period_name} · ${METHODS[p.method]} · ${fdate(p.paid_at)} ${proofLink(p.proof_img)}</div></div><div class="right"><div class="bold">${rp(p.amount)}</div>${tag(p.status)}</div></div>`) : empty('file', 'Belum ada riwayat pembayaran');
  return {
    title: 'Pembayaran', nav: '/pay',
    html: html`<div class="seg">${tabs.map(([k, l, n]) => html`<button data-tab="${k}" class="${tab === k ? 'on' : ''}">${l}${n ? ' (' + n + ')' : ''}</button>`)}</div>
      ${isAdmin() ? html`<label class="small muted row gap8" style="margin:0 4px 12px"><input type="checkbox" id="all" style="width:auto;min-height:0" ${all ? raw('checked') : ''}> Tampilkan semua anggota (admin)</label>` : ''}${body}`,
    bind(r) {
      const go = (t, a) => { location.hash = '#/pay?tab=' + t + (a ? '&all=1' : ''); };
      r.querySelectorAll('[data-tab]').forEach((b) => (b.onclick = () => go(b.dataset.tab, $('#all', r)?.checked)));
      $('#all', r)?.addEventListener('change', (e) => go(tab, e.target.checked));
      r.querySelectorAll('[data-pay]').forEach((b) => (b.onclick = () => openPaySheet(JSON.parse(b.dataset.pay))));
      r.querySelectorAll('[data-no]').forEach((b) => (b.onclick = () => decideSheet(JSON.parse(b.dataset.no))));
      r.querySelectorAll('[data-ok]').forEach((b) => (b.onclick = async () => { if (await confirmBox('Terima pembayaran ini? Pastikan uang sudah masuk.', 'Terima')) busy(b, async () => { await POST(`pay/${b.dataset.ok}/decide`, { decision: 'terima' }); toast('Pembayaran dikonfirmasi', 'ok'); refresh(); }); }));
    },
  };
}
