# SPEC — Split Bill & Totalan Hutang (PHP Native + MySQL)

> Acuan tunggal proyek. Ringkas tapi lengkap: ganti prompt panjang dengan file ini.
> Sumber: `Aplikasi Totalan Hutang.xlsx` (Sheet1, FORM G:K + REPORT O:R). Status: **DISETUJUI (default Q1–Q10) → DIBANGUN.** Lihat README.md untuk instalasi & operasional.

## 0. Aturan Kerja (tetap)
Stack: PHP Native (tanpa framework), MVC modular, PDO prepared, MySQL/MariaDB, HTML/CSS/JS + Fetch, PWA, TZ Asia/Jakarta, mobile-first, UI Indonesia.
Semua hitungan uang **di backend** (JS hanya preview). Rumus Excel tidak boleh diganti tanpa persetujuan. Tidak ada tombol dummy. Tidak ada hapus histori (soft-delete + audit). Validasi tiap modul selesai. Bila ragu → tanya (lihat §10).

## 1. Hasil Bedah Excel

### 1.1 Struktur
| Blok | Sel | Isi |
|---|---|---|
| FORM #1 | G5:K18 | Tgl, Resto, **Modal**, item (User/Menu/Jumlah/Harga/Harga Diskon), Total, **Total Dibayar** (J17), **% / faktor** (J18) |
| FORM #2 | G25:K42 | sama; faktor di J42 |
| Daftar Modal | G50:I55 | Purwati=`J17`(tgl trx1), Nissa=`J41`(trx2), Ade=0; H55=Σ |
| REPORT Purwati | O7:R20 | tagihan per trx, jenis pembayaran, Total, Potong Modal, Sisa, rincian per orang |
| REPORT Nissa | O27:R40 | idem |
| REPORT Ade | O47:R60 | idem |

### 1.2 Rumus
```
J16 = Σ Harga item            (total harga)
J17 = Total Dibayar (input)   (nominal aktual di resto = modal)
J18 = J17 / J16               (faktor penyesuaian, SATU per transaksi)
K_i = J_i × J18               (Harga Diskon item; tanpa pembulatan)
K16 = Σ K_i  (= J17 bila semua item masuk)

Tagihan(user,trx)   = Σ K_i milik user di trx   (Q10, Q11 = K36+K37, …)
Total tagihan (Q14) = Σ Tagihan user semua trx
Potong Modal (Q15)  = −Total Dibayar trx yang ia modali (hanya tampilan, negatif)
Sisa Uang Diterima  = Modal_user − Total tagihan      (Q17 = H51−Q14; Ade: Q57 = H53−Q54)
Terima/Bayar a↔b    = Σ tagihan b di trx yang dimodali a  −  Σ tagihan a di trx yang dimodali b
   contoh Purwati↔Nissa Q19 = K12 − (K36+K37);   Purwati↔Ade Q20 = K13
   Sisi lawan = tanda dibalik (Ade Q59 = −K13, Q60 = −(K34+K35)); Nissa Q39 = −Q19
```
Tanda: **positif = terima**, **negatif = bayar**.

### 1.3 Verifikasi (dihitung ulang = nilai cache Excel, selisih 0)
| | Trx1 (02/12, modal Purwati) | Trx2 (03/12, modal Nissa) |
|---|---|---|
| Σ harga / dibayar | 115.500 / 128.500 | 224.000 / 150.000 |
| faktor | **1,112554** (>1, bukan diskon) | **0,669643** |
| Nissa / Ade / Purwati | 33.654,76 / 47.422,62 / 47.422,62 | 42.857,14 / 85.714,29 / 21.428,57 |

| User | Total tagihan | Modal | **Sisa diterima** | Rincian |
|---|---|---|---|---|
| Purwati | 68.851,19 | 128.500 | **+59.648,81** | Nissa +12.226,19; Ade +47.422,62 |
| Nissa | 76.511,90 | 150.000 | **+73.488,10** | Purwati −12.226,19; Ade +85.714,29 |
| Ade | 133.136,90 | 0 | **−133.136,90** | Purwati −47.422,62; Nissa −85.714,29 |
Σ sisa = 0 ✔. Σ modal = 278.500 = Σ tagihan ✔.

### 1.4 Invarian (dasar unit test)
1. Σ alokasi trx = Total Dibayar (±1e-6). 2. Σ sisa semua user = 0. 3. sisa(u) = Σ pair-net yang diterima u. 4. Tagihan pemodal sendiri tetap dihitung (bukan seluruh modal = beban pribadi). 5. Pembayaran sama tak dihitung dua kali.

### 1.5 Keganjilan Excel (JANGAN ditiru, kecuali dinyatakan)
1. **Label tertukar** di REPORT Nissa: R30 "Modal Sendiri" untuk trx1 (modal Purwati) dan R31 "Transfer ke Purwati" untuk trx2 (modal Nissa). Aplikasi: label = f(pemodal trx): pemodal=user → "Modal Sendiri", selain itu "Transfer ke {pemodal}".
2. Kolom **Harga = total baris** (2×16.000 = 32.000), bukan harga satuan; Jumlah hanya informasi.
3. "Harga Diskon" bisa **>1** (ongkir/pajak/fee) → diganti nama "Harga Setelah Penyesuaian"; faktor boleh >1 atau <1.
4. K38 referensi `$J$18` (faktor trx1) di blok trx2 dan `J40=SUM(J32:J38)` ikut baris itu → risiko kontaminasi; app: faktor hanya dari trx sendiri.
5. Nama tidak konsisten ("Nisa/Nissa", "Ade␠") → master `users`, dropdown.
6. Link sel hard-coded per transaksi → digeneralisasi (N trx, N user).
7. Excel tanpa pembulatan (hanya format tampilan) → lihat §10-Q1.
8. Settlement Excel = **netting bilateral per pasangan**, bukan minimisasi global → default app sama (lihat §3).

## 2. Mesin Hitung (`app/Services/`, murni & testable)
`AllocationService::calc(items, totalDibayar)` → `{S, P, f, alloc[item], share[user]}`
- S=0 → error validasi (tidak bagi nol). P kosong/NULL → status `draft`, f=NULL, laporan tak final.
- f = P/S pada `DECIMAL(24,12)`; alokasi `DECIMAL(18,6)`; pakai BCMath (`bcdiv/bcmul`, scale 12).
- Edit item/harga/P → hitung ulang seluruh alokasi dalam 1 DB transaction, `version++`.

`SettlementService::calc(trxList)`:
```
tagihan[u]=Σshare; modal[u]=Σ P_T (payer=u); sisa[u]=modal−tagihan
owe[a][b]=Σ share[a,T] untuk T berpemodal b (a≠b)
pair[a→b]=owe[a][b]−owe[b][a]   (>0: a bayar b)        ← MODE "excel" (default)
mode "minimal": greedy kreditur terbesar ↔ debitur terbesar dari sisa[]  ← opsional
```
Pembulatan hanya di titik transfer/tampil (aturan §10-Q1); simpan nilai penuh di DB.

## 3. Alur FORM → REPORT → Totalan → Bayar
1. **Transaksi (FORM)**: header (tgl, resto, pemodal, catatan, struk) + baris item (user dropdown, menu, qty, harga baris) + Total Dibayar → preview JS → simpan → backend hitung & simpan `transaction_allocations`.
2. **Report per user** (otomatis, live): baris per trx (tgl, resto, tagihan, pembayaran), Total, Potong Modal, Sisa Diterima, rincian terima/bayar per orang.
3. **Totalan Hutang**: pilih periode (harian/mingguan/bulanan/custom) → centang trx → hitung → `draft`. **Konfirmasi** = snapshot (`debt_summaries`+`debt_details`) beku; trx di totalan terkonfirmasi terkunci (edit → wajib buat revisi/batal totalan).
4. **Pembayaran**: tiap `debt_details` pair → kewajiban; bayar sebagian/penuh + bukti → penerima konfirmasi/tolak → status.

Status totalan: draft → menunggu_penyelesaian → sebagian_selesai → lunas | dibatalkan.
Status kewajiban: belum_dibayar → menunggu_konfirmasi → dibayar_sebagian → lunas | ditolak. Sisa = nominal − Σ pembayaran *terkonfirmasi*; histori tak dihapus.

## 4. Database (utf8mb4, InnoDB; uang `DECIMAL(18,2)` kecuali disebut)
| Tabel | Kolom kunci |
|---|---|
| users | id, name, username UQ, email UQ, pass_hash, role ENUM(super_admin,admin,anggota), avatar, is_active, created_at |
| user_sessions | id, user_id, token_hash, ip, ua, expires_at |
| transactions | id, trx_date, place, capital_user_id, note, receipt_img, status(draft/final/void), version INT, created_by, deleted_at |
| transaction_participants | trx_id, user_id (UQ pair) |
| transaction_items | id, trx_id, user_id, menu, qty INT, line_price DEC(18,2) |
| transaction_payments | trx_id UQ, total_price DEC(18,2), total_paid DEC(18,2) NULL, factor DEC(24,12) NULL |
| transaction_capital | trx_id UQ, user_id, amount (=total_paid) |
| transaction_allocations | trx_id, item_id UQ, user_id, adjusted DEC(18,6) |
| debt_periods | id, name, type, date_from, date_to, status, mode(excel/minimal), confirmed_at, created_by |
| debt_period_transactions | period_id, trx_id, trx_version (UQ pair) |
| debt_summaries | period_id, user_id, bill, capital, net (snapshot) |
| debt_details | id, period_id, from_user, to_user, amount DEC(18,6), amount_rounded DEC(18,2), paid DEC(18,2) |
| settlements | id, period_id, status, closed_at |
| settlement_details | settlement_id, debt_detail_id, status |
| payment_records | id, debt_detail_id, payer_id, amount, method, paid_at, proof_img, note, status, idem_key UQ |
| payment_confirmations | id, payment_id, by_user, decision, note, at |
| notifications | id, user_id, type, payload JSON, read_at |
| activity_logs | id, user_id, action, entity, entity_id, old/new JSON, ip, at |
| application_settings | key PK, value |
| realtime_events | id BIGINT AI, channel(user_id/all), type, payload JSON, created_at (untuk SSE/polling) |
| csrf/idempotency | idempotency_keys(key UQ, response, at) |
Indeks: (trx_date), (capital_user_id), (trx_id,user_id), (period_id), (debt_detail_id). FK semua; tanpa `ON DELETE CASCADE` ke data keuangan.

## 5. Hak Akses
Super Admin: semua. Admin: kelola user (kecuali SA), semua trx/totalan. Anggota: lihat/buat trx yang melibatkan dirinya; report & totalan hanya yang ia ikuti; bayar/konfirmasi miliknya. Cek di `Policy` tiap endpoint **dan** tiap event realtime. Jumlah anggota dinamis.

## 6. Realtime
Default: **SSE** (`/api/stream`, auto-reconnect, `Last-Event-ID`) bersumber tabel `realtime_events`; fallback **polling 3 dtk** `?since=id`. (WebSocket PHP native butuh daemon — tidak kompatibel shared hosting; opsi nanti.) Event: trx.created/updated, allocation.recalculated, period.updated, payment.updated, notification. Filter per user_id sebelum kirim. Konflik edit: optimistic lock `version` (409 → muat ulang).

## 7. Keamanan
password_hash(ARGON2/BCRYPT), session httponly+samesite+regenerate, CSRF token (header), `htmlspecialchars` output, validasi server, upload (MIME/ukuran/rename, di luar eksekusi), rate limit login, audit log, DB transaction + `SELECT … FOR UPDATE`, idempotency-key di bayar/konfirmasi/finalisasi.

## 8. Struktur Proyek
```
public/ (index.php, assets, sw.js, manifest.json, uploads/)
app/ Controllers, Models, Services (Allocation, Settlement, Period, Payment, Realtime), Policies, Views
core/ (Router, DB, Auth, Csrf, Validator, Response)
database/ schema.sql, seed.sql, install.php
tests/ (runner PHPUnit/pure-PHP) config/ docs/
```

## 9. Halaman (mobile-first; bottom-nav 4–5 tab)
Login · **Beranda** (hutang saya, piutang saya, modal, trx terbaru, totalan aktif, notifikasi, aktivitas) · **Transaksi** (list+filter) · **Form Transaksi** (header, kartu item per user — alt. tabel di desktop, ringkasan "receipt", faktor live) · Detail Transaksi · **Report** (per user, pilih periode) · **Totalan Hutang** (list, buat, pilih trx, hasil+audit, konfirmasi) · **Pembayaran** (kewajiban, penerimaan, form bayar+bukti, riwayat, konfirmasi/tolak) · **Anggota** (CRUD, nonaktif, foto) · Profil · Notifikasi · Log Aktivitas (admin) · Pengaturan (admin).

## 10. Gaya UI (dari referensi gambar — dikunci setelah disetujui)
- Tema: ungu gelap `#4A3F6B` (latar), ungu lebih gelap `#3B3258` (panel), **peach `#F0C48A`** (kartu utama/aksen), putih untuk pill avatar, aksen lavender `#B9A2F0`, biru `#8FB8F5`, pink `#F2A09A`, teks krem `#F7E3D3`.
- Bentuk: radius besar 24–32px, tombol/pill penuh, bayangan lembut ala neumorphism, kartu "tiket receipt" bergerigi, avatar bulat (memoji) bergaris warna.
- Tipografi: sans geometris (Outfit/Poppins), judul tebal, label ringan.
- Pola: kartu Total Bill + "Split Now", stack avatar "Split with", "Nearby/Recently" → "Anggota sering", slider per orang → dipakai sebagai **visual proporsi tagihan** (read-only; nilai tetap dari rumus Excel, bukan diatur manual), tombol "Confirm / Cancel" pill ganda.
- Tabel panjang → kartu bertumpuk di mobile; tanpa overflow horizontal; animasi halus 150–250 ms; dark-only atau dark+light (lihat Q9).

## 11. Rencana Uji (otomatis + manual)
Unit: factor 150.000/224.000=0,6696428571; 80.000→53.571,43; 64.000→42.857,14; kasus dataset Excel di §1.3 (semua angka); P=S (faktor 1); S=0; P NULL; faktor>1; banyak user/menu sama; qty beda; pemodal punya pesanan; ≥2 pemodal; Σ sisa=0; invarian §1.4; mode minimal vs excel (net sisa sama); pembayaran sebagian/lunas/ditolak/duplikat (idempotent); pembulatan. Integrasi: akses data antar user, 409 konflik versi, snapshot tak berubah saat trx diedit. E2E manual: 2 browser realtime, viewport 360/768/1280.

## 12. Tahap Berikutnya
T2 arsitektur final → T3 UI → T4 backend (auth, user, trx, alokasi) → T5 totalan+settlement+bayar → T6 realtime → T7 uji vs Excel → T8 deploy (install.php, PWA, backup, docs). Tiap tahap: tes hijau sebelum lanjut.

## 13. Perlu Konfirmasi (default usulan di kurung)
| # | Pertanyaan |
|---|---|
| Q1 | **Pembulatan**: simpan penuh, bulatkan ke Rp1 *per transfer pasangan* (half-up). Contoh di prompt: 68.852 (jumlah item yang dibulatkan satu per satu) vs Excel 68.851,19 (tampil 68.851). Pakai yang mana? (usul: bulat di transfer; total tampil = Σ penuh, dibulatkan) |
| Q2 | **Settlement**: default netting bilateral seperti Excel; sediakan toggle "minimal transfer"? (ya, default Excel) |
| Q3 | **Input harga**: tetap "harga baris" seperti Excel, atau input harga satuan × qty (hasil sama)? (usul: satuan×qty, subtotal = kolom Harga Excel) |
| Q4 | Faktor >1 (ongkir/pajak) diizinkan & tetap pro-rata? (ya) |
| Q5 | **Realtime**: hosting target? XAMPP/shared → SSE+polling (default) atau VPS+WebSocket? |
| Q6 | Siapa boleh input trx: semua anggota yang terlibat, atau admin saja? (anggota terlibat; edit = pembuat/admin) |
| Q7 | Pemodal boleh bukan peserta pesanan? (ya, tagihan 0) |
| Q8 | Trx yang sudah di totalan terkonfirmasi: terkunci penuh, perubahan lewat batal+revisi? (ya) |
| Q9 | Tema: hanya gelap ungu seperti referensi, atau tambah mode terang? (gelap saja dulu) |
| Q10 | Pembayaran dikonfirmasi oleh penerima saja, atau admin juga? (penerima + admin) |
