import { S, html, raw, esc, ic, $, GET, POST, rp, num, fdate, today, uid, factorInfo, avatar, uname, ucolor, tag, empty, userOptions, busy, toast, markErr, confirmBox, isAdmin, fileUrl } from './core.js';

/* ================= DAFTAR ================= */
export async function trxList({ q }) {
  const status = q.get('status') || '', s = q.get('q') || '';
  const rows = await GET('transactions?' + new URLSearchParams({ status, q: s }));
  const seg = [['', 'Semua'], ['final', 'Final'], ['draft', 'Draft'], ['void', 'Batal']];
  return {
    title: 'Transaksi', nav: '/trx',
    html: html`<div class="seg">${seg.map(([v, l]) => html`<button data-st="${v}" class="${status === v ? 'on' : ''}">${l}</button>`)}</div>
      <label class="field"><input id="q" type="search" placeholder="Cari restoran…" value="${s}" enterkeyhint="search"></label>
      ${rows.length ? rows.map((t) => html`<a class="item" href="#/trx/${t.id}">${avatar(t.capital_user_id, 44)}
        <div class="grow"><div class="t">${t.place}${t.locked ? html` <span class="muted">${ic('lock')}</span>` : ''}</div><div class="s">${fdate(t.trx_date)} · modal ${uname(t.capital_user_id)} · ${t.users.length} orang</div></div>
        <div class="right"><div class="bold">${t.total_paid == null ? rp(t.total_price) : rp(t.total_paid)}</div>${t.status === 'final' ? html`<div class="tiny muted">faktor ${num(t.factor, 3)}</div>` : tag(t.status)}</div></a>`) : empty('receipt', 'Tidak ada transaksi')}
      <a class="fab" href="#/trx/new" aria-label="Transaksi baru">${ic('plus')}</a>`,
    bind(r) {
      const go = (st, qq) => { location.hash = '#/trx?' + new URLSearchParams({ status: st, q: qq }); };
      r.querySelectorAll('[data-st]').forEach((b) => (b.onclick = () => go(b.dataset.st, $('#q', r).value)));
      $('#q', r).onkeydown = (e) => { if (e.key === 'Enter') go(status, e.target.value); };
    },
  };
}

/* ================= FORM ================= */
export async function trxForm({ id }) {
  const d = id ? await GET('transactions/' + id) : null;
  if (d && (d.trx.status === 'void' || d.trx.locked)) return { title: 'Ubah transaksi', back: '#/trx/' + id, live: false, html: html`<div class="card">${d.trx.locked ? 'Transaksi terkunci oleh totalan terkonfirmasi. Batalkan totalan lebih dulu untuk mengubah.' : 'Transaksi sudah dibatalkan.'}</div>` };
  const st = d ? { date: d.trx.trx_date, place: d.trx.place, capital: d.trx.capital_user_id, note: d.trx.note || '', paid: d.trx.total_paid ?? '', version: d.trx.version,
    items: d.items.map((i) => ({ user_id: i.user_id, menu: i.menu, qty: i.qty, unit_price: i.unit_price })) }
    : { date: today(), place: '', capital: S.user.id, note: '', paid: '', version: 0, items: [{ user_id: S.user.id, menu: '', qty: 1, unit_price: '' }] };
  const idem = uid(); let removeReceipt = false;
  const itemHtml = (it, i) => html`<div class="itemcard" data-i="${i}">
    <div class="row"><label class="field grow" style="margin:0"><select data-k="user_id" aria-label="Pemesan">${userOptions(it.user_id)}</select></label>
      <button type="button" class="iconbtn sm" data-dup="${i}" aria-label="Duplikat baris" title="Duplikat untuk pemesan lain">${ic('copy')}</button>
      <button type="button" class="iconbtn sm" data-del="${i}" aria-label="Hapus baris">${ic('trash')}</button></div>
    <input data-k="menu" placeholder="Nama menu" value="${it.menu}" maxlength="150" aria-label="Menu">
    <div class="grid2"><label class="field" style="margin:0"><span>Jumlah</span><input data-k="qty" type="number" inputmode="decimal" min="0" step="any" value="${it.qty}"></label>
      <label class="field" style="margin:0"><span>Harga satuan</span><input data-k="unit_price" type="number" inputmode="decimal" min="0" step="any" placeholder="0" value="${it.unit_price}"></label></div>
    <div class="row sp small"><span class="muted">Subtotal <b class="sub">Rp0</b></span><span class="muted">Setelah penyesuaian <b class="adj" style="color:var(--peach)">—</b></span></div></div>`;
  return {
    title: id ? 'Ubah transaksi' : 'Transaksi baru', back: id ? '#/trx/' + id : '#/trx', live: false,
    html: html`<form id="tf" novalidate>
      <div class="card"><div class="grid2 stack"><label class="field"><span>Tanggal</span><input name="date" type="date" value="${st.date}" required></label>
        <label class="field"><span>Pemodal (yang membayar)</span><select name="capital_user_id">${userOptions(st.capital)}</select></label></div>
        <label class="field"><span>Restoran / tempat</span><input name="place" value="${st.place}" maxlength="150" placeholder="mis. Grab - Spesial Belut" required></label>
        <label class="field" style="margin:0"><span>Catatan (opsional)</span><input name="note" value="${st.note}" maxlength="500"></label></div>
      <div class="sec" style="margin-top:6px">Pesanan <button type="button" class="btn sm" id="add">${ic('plus')} Baris</button></div>
      <div id="items">${st.items.map(itemHtml)}</div>
      <div class="ticket"><div class="center"><span class="stub">Ringkasan</span></div><div class="cut"></div>
        <div class="kv"><span>Total harga menu</span><b id="sS">Rp0</b></div>
        <label class="field" style="margin:8px 0 0"><span style="color:var(--ink)">Total dibayar di restoran (nominal aktual)</span><input name="total_paid" type="number" inputmode="decimal" min="0" step="any" value="${st.paid}" placeholder="Kosongkan = draft"></label>
        <div class="kv"><span>Faktor penyesuaian</span><b id="sF">—</b></div><div class="tiny" id="sH" style="text-align:right"></div>
        <div class="kv"><span>Total setelah penyesuaian</span><b id="sT">—</b></div>
        <div id="shares" class="stack" style="margin-top:12px"></div></div>
      <div class="card"><div class="row sp wrap"><span class="small muted">Foto struk (opsional)</span>${d && d.trx.receipt_img ? html`<label class="small"><input type="checkbox" id="rmr" style="width:auto;min-height:0"> hapus foto lama</label>` : ''}</div>
        ${d && d.trx.receipt_img ? html`<img class="proof" src="${fileUrl('receipts', d.trx.receipt_img)}" alt="Struk">` : ''}
        <input type="file" id="rc" accept="image/jpeg,image/png,image/webp" capture="environment" style="margin-top:8px"><img id="rcp" class="proof" hidden alt="Pratinjau"></div>
      <div class="grid2"><a class="btn" href="#/trx${id ? '/' + id : ''}">Batal</a><button class="btn peach" type="submit">${id ? 'Simpan perubahan' : 'Simpan'}</button></div>
      <p class="tiny muted center" style="margin-top:10px">Perhitungan resmi dilakukan server saat disimpan; angka di sini hanya pratinjau.</p></form>`,
    bind(r) {
      const f = $('#tf', r), box = $('#items', r);
      const grab = () => { st.date = f.date.value; st.place = f.place.value; st.capital = f.capital_user_id.value; st.note = f.note.value; st.paid = f.total_paid.value; };
      const recalc = () => {
        grab(); let tot = 0; const per = {};
        const cards = [...box.querySelectorAll('.itemcard')];
        st.items.forEach((it) => { it.line = Math.round(((+it.qty || 0) * (+it.unit_price || 0)) * 100) / 100; tot += it.line; });
        const P = parseFloat(st.paid), fac = P > 0 && tot > 0 ? P / tot : null;
        cards.forEach((c, i) => { const it = st.items[i]; $('.sub', c).textContent = rp(it.line); $('.adj', c).textContent = fac ? rp(it.line * fac) : '—'; per[it.user_id] = (per[it.user_id] || 0) + it.line; });
        $('#sS', r).textContent = rp(tot); $('#sF', r).textContent = fac ? num(fac, 6) : '—'; $('#sT', r).textContent = fac ? rp(P) : '—';
        $('#sH', r).textContent = fac ? factorInfo(fac) : (tot > 0 ? 'Isi total dibayar untuk menghitung faktor' : '');
        const mx = Math.max(1, ...Object.values(per));
        $('#shares', r).innerHTML = Object.entries(per).map(([u, v]) => `<div><div class="row sp small"><span class="row gap8">${avatar(u, 24).s}${esc(uname(u))}</span><b>${fac ? rp(v * fac) : rp(v)}</b></div><div class="bar" style="--c:${ucolor(u)}"><i style="width:${(v / mx) * 100}%"></i></div></div>`).join('');
      };
      const redraw = (focus) => { box.innerHTML = st.items.map(itemHtml).map((x) => x.s).join(''); recalc(); if (focus != null) box.querySelectorAll('.itemcard')[focus]?.querySelector('[data-k=menu]').focus(); };
      box.addEventListener('input', (e) => { const c = e.target.closest('.itemcard'); if (!c || !e.target.dataset.k) return; st.items[+c.dataset.i][e.target.dataset.k] = e.target.value; recalc(); });
      box.addEventListener('change', (e) => { const c = e.target.closest('.itemcard'); if (c && e.target.dataset.k === 'user_id') { st.items[+c.dataset.i].user_id = +e.target.value; recalc(); } });
      box.addEventListener('click', (e) => {
        const del = e.target.closest('[data-del]'), dup = e.target.closest('[data-dup]');
        if (del) { if (st.items.length === 1) return toast('Minimal satu baris pesanan', 'bad'); st.items.splice(+del.dataset.del, 1); redraw(); }
        if (dup) { const i = +dup.dataset.dup, o = st.items[i]; const others = S.users.filter((u) => u.is_active && u.id !== +o.user_id); st.items.splice(i + 1, 0, { ...o, user_id: others[0]?.id ?? o.user_id }); redraw(i + 1); }
      });
      $('#add', r).onclick = () => { const last = st.items[st.items.length - 1]; st.items.push({ user_id: last?.user_id ?? S.user.id, menu: '', qty: 1, unit_price: '' }); redraw(st.items.length - 1); };
      ['date', 'place', 'note', 'total_paid', 'capital_user_id'].forEach((k) => f[k].addEventListener('input', recalc));
      $('#rmr', r)?.addEventListener('change', (e) => (removeReceipt = e.target.checked));
      $('#rc', r).onchange = (e) => { const file = e.target.files[0], p = $('#rcp', r); if (!file) { p.hidden = true; return; } if (file.size > 4 * 1024 * 1024) { toast('Foto maksimal 4 MB', 'bad'); e.target.value = ''; return; } p.src = URL.createObjectURL(file); p.hidden = false; };
      recalc();
      f.onsubmit = (e) => {
        e.preventDefault(); grab();
        busy($('button[type=submit]', f), async () => {
          if (!st.place.trim()) throw Object.assign(new Error('Nama restoran wajib diisi'), { fields: { place: 1 } });
          const fd = new FormData();
          fd.append('data', JSON.stringify({ date: st.date, place: st.place, capital_user_id: +st.capital, note: st.note, total_paid: st.paid === '' ? null : st.paid, version: st.version, remove_receipt: removeReceipt,
            items: st.items.map((i) => ({ user_id: +i.user_id, menu: i.menu, qty: i.qty === '' ? 0 : i.qty, unit_price: i.unit_price === '' ? 0 : i.unit_price })) }));
          const file = $('#rc', r).files[0]; if (file) fd.append('receipt', file);
          const res = await POST(id ? 'transactions/' + id : 'transactions', fd, { idem });
          toast(res.trx.status === 'final' ? 'Transaksi tersimpan & dihitung' : 'Disimpan sebagai draft', 'ok'); location.hash = '#/trx/' + res.trx.id;
        });
      };
    },
  };
}

/* ================= DETAIL ================= */
export async function trxDetail({ id }) {
  const d = await GET('transactions/' + id); const t = d.trx;
  const canEdit = (isAdmin() || t.created_by === S.user.id) && t.status !== 'void' && !t.locked;
  const byUser = {}; d.items.forEach((i) => (byUser[i.user_id] = byUser[i.user_id] || []).push(i));
  const sh = Object.fromEntries(d.shares.map((s) => [s.user_id, s])); const mx = Math.max(1, ...d.shares.map((s) => +(s.adjusted ?? s.line)));
  const f = t.factor == null ? null : +t.factor;
  return {
    title: t.place, back: '#/trx', nav: '/trx',
    html: html`<div class="ticket"><div class="center"><span class="stub">Struk</span></div><div class="cut"></div>
        <div class="row sp"><div><div class="tiny">Tanggal</div><b>${fdate(t.trx_date)}</b></div><div class="right"><div class="tiny">Pemodal</div><b>${uname(t.capital_user_id)}</b></div></div>
        <div class="kv" style="margin-top:8px"><span>Total harga menu</span><b>${rp(t.total_price)}</b></div>
        <div class="kv"><span>Total dibayar</span><b>${t.total_paid == null ? 'belum diisi' : rp(t.total_paid)}</b></div>
        <div class="kv"><span>Faktor penyesuaian</span><b>${f == null ? '—' : num(f, 6)}</b></div><div class="tiny" style="text-align:right">${factorInfo(f)}</div>
        <div class="row gap8 wrap" style="margin-top:10px">${tag(t.status)}${t.locked ? html`<span class="tag">${ic('lock')} Terkunci totalan</span>` : ''}${d.periods.map((p) => html`<a class="tag info" href="#/period/${p.id}">${p.name}</a>`)}</div>
        ${t.note ? html`<p class="small" style="margin-top:10px">${t.note}</p>` : ''}</div>
      ${t.status === 'draft' ? html`<div class="card flat small">Draft: total dibayar belum diisi, sehingga tagihan belum final dan belum bisa masuk totalan. Ubah transaksi lalu isi nominal yang dibayar.</div>` : ''}
      <div class="sec">Tagihan per orang</div>
      ${Object.keys(byUser).map((u) => html`<div class="card"><div class="row sp">${avatar(u, 40)}<div class="grow bold">${uname(u)}</div><div class="right"><div class="bold">${sh[u].adjusted == null ? rp(sh[u].line) : rp(sh[u].adjusted)}</div>${sh[u].adjusted != null ? html`<div class="tiny muted">menu ${rp(sh[u].line)}</div>` : ''}</div></div>
        <div class="bar" style="--c:${ucolor(u)};margin:10px 0"><i style="width:${((+(sh[u].adjusted ?? sh[u].line)) / mx) * 100}%"></i></div>
        ${byUser[u].map((i) => html`<div class="kv small"><span>${i.menu} <span class="muted">×${num(i.qty, 2)}</span></span><span>${rp(i.line_price)}${i.adjusted == null ? '' : html` <span class="muted">→</span> <b>${rp(i.adjusted)}</b>`}</span></div>`)}</div>`)}
      ${t.receipt_img ? html`<div class="sec">Foto struk</div><img class="proof" src="${fileUrl('receipts', t.receipt_img)}" alt="Foto struk">` : ''}
      <div class="row gap8 wrap" style="margin-top:18px">${canEdit ? html`<a class="btn peach grow" href="#/trx/${id}/edit">${ic('edit')} Ubah</a><button class="btn danger" id="vd">${ic('trash')} Batalkan</button>` : ''}<a class="btn grow" href="#/report">${ic('chart')} Laporan</a></div>`,
    bind(r) {
      $('#vd', r)?.addEventListener('click', async (e) => { const b = e.currentTarget; if (await confirmBox('Batalkan transaksi ini? Data tetap tersimpan sebagai riwayat tetapi tidak dihitung.', 'Batalkan transaksi', true)) busy(b, async () => { await POST(`transactions/${id}/void`, {}); toast('Transaksi dibatalkan', 'ok'); location.hash = '#/trx'; }); });
    },
  };
}
