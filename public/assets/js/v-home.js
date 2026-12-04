import { S, html, raw, ic, GET, rp, fdate, ftime, avatar, uname, user, tag, empty, isAdmin } from './core.js';

import { shouldPromo, pushPromoHtml } from './push.js';

export default async function home() {
  const [d, promo] = await Promise.all([GET('dashboard'), shouldPromo()]);
  const members = S.users.filter((u) => u.is_active && u.id !== S.user.id).slice(0, 4);
  const first = S.user.name.split(' ')[0];
  const net = d.receive - d.owe;
  return {
    title: `Halo, ${first}`, nav: '/',
    html: html`
    ${promo ? pushPromoHtml() : ''}
    <div class="card peach row sp" style="align-items:stretch">
      <div class="grow stack" style="display:flex;flex-direction:column;justify-content:space-between;gap:14px">
        <div><div class="small">Hutang saya</div><div class="big">${rp(d.owe)}</div>
          ${d.owe_pending ? html`<div class="tiny" style="margin-top:4px">termasuk ${rp(d.owe_pending)} belum ditotal</div>` : ''}</div>
        <div class="row gap8 wrap"><a class="btn dark" href="#/trx/new">${ic('plus')} Split Now</a>
          <span class="small">Saldo <b class="${net >= 0 ? 'pos' : 'neg'}">${net >= 0 ? '+' : ''}${rp(net)}</b></span></div>
      </div>
      <a href="#/members" class="pillstack" aria-label="Anggota">${members.map((u) => avatar(u, 34))}<span class="plus">+</span></a>
    </div>
    <div class="grid2" style="margin-bottom:16px">
      <div class="card flat" style="margin:0"><div class="small muted">Harus saya terima</div><div class="bold pos" style="font-size:20px">${rp(d.receive)}</div></div>
      <div class="card flat" style="margin:0"><div class="small muted">Modal dikeluarkan</div><div class="bold" style="font-size:20px">${rp(d.capital)}</div></div>
    </div>
    <div class="card flat row sp" style="padding:14px 18px"><span class="small muted">Transaksi</span><b>${d.trx_count}</b><span class="small muted">Totalan aktif</span><b>${d.active_periods.length}</b><span class="small muted">Bayar tertunda</span><b>${d.open_payments}</b></div>
    ${d.to_confirm ? html`<a class="item" href="#/pay"><span class="tag warn">${d.to_confirm}</span><div class="grow"><div class="t">Pembayaran menunggu konfirmasi Anda</div><div class="s">Ketuk untuk memeriksa</div></div>${ic('chev')}</a>` : ''}
    <div class="sec">Totalan aktif <a href="#/period">Lihat semua</a></div>
    ${d.active_periods.length ? d.active_periods.map((p) => html`<a class="item" href="#/period/${p.id}"><div class="grow"><div class="t">${p.name}</div><div class="s">${fdate(p.date_from)} – ${fdate(p.date_to)}</div></div>${tag(p.status)}</a>`) : empty('layers', 'Belum ada totalan aktif')}
    <div class="sec">Transaksi terbaru <a href="#/trx">Lihat semua</a></div>
    ${d.recent.length ? d.recent.map((t) => html`<a class="item" href="#/trx/${t.id}">${avatar(t.capital_user_id, 42)}<div class="grow"><div class="t">${t.place}</div><div class="s">${fdate(t.trx_date)} · modal ${uname(t.capital_user_id)}</div></div><div class="right"><div class="bold">${t.total_paid == null ? '—' : rp(t.total_paid)}</div>${t.status !== 'final' ? tag(t.status) : ''}</div></a>`) : empty('receipt', 'Belum ada transaksi. Mulai dengan Split Now!')}
    <div class="sec">Aktivitas anggota</div>
    ${d.activity.length ? html`<div class="card" style="padding:6px 16px">${d.activity.map((a) => html`<a class="row" style="padding:10px 0" href="${a.link}">${avatar(a.user, 34)}<div class="grow small"><b>${uname(a.user)}</b> ${a.text}</div><span class="tiny muted">${ftime(a.at)}</span></a>`)}</div>` : empty('users', 'Belum ada aktivitas')}
    <div class="sec">Notifikasi <a href="#/notif">Semua</a></div>
    ${d.notifications.length ? d.notifications.map((n) => html`<a class="item" href="${n.link || '#/notif'}"><div class="grow"><div class="t">${n.title}${n.read_at ? '' : raw(' <span class="tag info">baru</span>')}</div><div class="s">${n.body || ''}</div></div><span class="tiny muted">${ftime(n.created_at)}</span></a>`) : ''}
    `,
  };
}
