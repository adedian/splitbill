# SplitBill — Totalan Hutang

PHP Native 8+ · MySQL/MariaDB · JS (ES module, tanpa build) · PWA · realtime SSE (fallback polling).
Spesifikasi & bedah Excel: [SPEC.md](SPEC.md). Rumus bisnis mengikuti `Aplikasi Totalan Hutang.xlsx`.

## Instalasi (XAMPP / hosting)
1. Salin folder ke `htdocs/splitbill`. Butuh PHP ≥ 8.1 dengan `pdo_mysql`, `bcmath`, `fileinfo`, `mbstring`, `gd`(opsional ikon).
2. (Opsional) buat `config/local.php` untuk kredensial DB, mis. `<?php return ['db'=>['name'=>'splitbill','user'=>'root','pass'=>'']];`
3. Buat DB + tabel + Super Admin:
   ```
   php database/install.php --admin-user=admin --admin-pass=GantiIni123
   ```
   Tanpa `--admin-pass` password acak dicetak sekali. Hosting tanpa CLI: impor `database/schema.sql` via phpMyAdmin lalu tambah user super_admin manual (hash `password_hash`).
4. Buka `http://localhost/splitbill/public/` (arahkan document root ke folder `public/` bila memakai domain sendiri). Folder `config/ core/ app/ database/ storage/ tests/ tools/` diblokir `.htaccess`.
5. Data demo (contoh Excel: Purwati, Nissa, Ade + 2 transaksi): `php database/install.php --demo --reset` (**menghapus DB**; akun demo di `database/demo.php`).

## Pakai
Transaksi → isi pesanan & total dibayar (faktor = dibayar/total harga, satu per transaksi) → Totalan (pilih transaksi, konfirmasi = snapshot beku & transaksi terkunci) → Bayar (sebagian/penuh, bukti, konfirmasi penerima). Laporan per pengguna meniru REPORT Excel. Pasang sebagai aplikasi lewat menu browser "Install/Add to Home screen" (HTTPS atau localhost).

## Keputusan desain (default yang disetujui)
Pembulatan hanya di titik transfer/tampil (Rp1, half-up), data tersimpan presisi penuh · settlement default bilateral seperti Excel (opsi "transfer minimal") · input harga satuan × jumlah · faktor > 1 diizinkan (ongkir/pajak) · pembuat/admin yang boleh ubah trx · trx di totalan terkonfirmasi terkunci · pembayaran dikonfirmasi penerima/admin.

## Tes
```
php tests/run.php          # unit mesin hitung (tanpa DB), cocok dengan Excel
php tests/integration.php  # alur lengkap + akses data (DB uji splitbill_test, dibuat ulang)
```
## Operasional
- Backup: `php tools/backup.php` (jadwalkan harian) + salin `storage/uploads/`. Restore: impor file .sql.
- Realtime: `stream.php` (SSE, 25 dtk per koneksi). Jika proxy/hosting mem-buffer SSE, klien otomatis jatuh ke polling 3 dtk (`api.php?r=events`).
- Ikon PWA: `php tools/make_icons.php`. Produksi: set HTTPS agar cookie `secure` & PWA aktif; `cfg app.debug=false`.
- Keamanan: PDO prepared, password_hash, CSRF header, escape output, upload tervalidasi & disimpan di luar web root, file privat lewat `api.php?r=file/…` dengan cek akses, audit log, idempotency-key, kontrol versi (409), rate-limit login.

## Deploy ke InfinityFree (subdomain)
Prasyarat di panel InfinityFree: buat database MySQL (catat host `sqlXXX…`, nama DB, user, password) dan akun FTP.
```
powershell -ExecutionPolicy Bypass -File tools\deploy-infinityfree.ps1 -Domain splitbill.contoh.com
```
Skrip meminta data koneksi & password langsung di terminal (tidak disimpan/dikomit), membuat `config/local.php` (mode realtime `poll`, kunci installer acak), mengunggah via FTP, lalu menampilkan kunci instalasi. Buka `https://<domain>/install.php`, isi Super Admin, lalu skrip menghapus `install.php` dari server. Uji dulu tanpa FTP: tambahkan `-DryRun`.
Catatan hosting gratis: InfinityFree memasang "pemeriksaan keamanan" (halaman HTML + cookie `__test` yang kedaluwarsa 6 jam) yang kadang menggantikan respons `api.php`/file `.js`. Aplikasi mengenalinya (`isChallenge` di `core.js`), memuat ulang otomatis maks. 2×, lalu menampilkan pesan + tombol; service worker memakai cache bila file JS ditantang. Penyelesaian tuntas: hosting tanpa tantangan JavaScript. SSE tidak dipakai (polling 8 dtk, berhenti saat tab tersembunyi); batas hit harian berlaku; PWA butuh HTTPS (aktifkan SSL gratis di panel).
