<?php
// Tes integrasi (DB uji `splitbill_test`, dibuat ulang): php tests/integration.php
putenv('SB_DB_NAME=splitbill_test');
$GLOBALS['argv'] = ['x', '--reset', '--admin-pass=Test-Admin-1']; $argv = $GLOBALS['argv'];
ob_start(); require __DIR__ . '/../database/install.php'; ob_end_clean();
$fail = 0; $n = 0;
function ok($c, string $m): void { global $fail, $n; $n++; if (!$c) { $fail++; echo "  GAGAL: $m\n"; } }
function err(callable $f, int $code, string $m): void { try { $f(); ok(false, "$m (harus error $code)"); } catch (HttpError $e) { ok($e->status === $code, "$m (dapat {$e->status}: {$e->getMessage()}, harapan $code)"); } }
function t(string $s, callable $f): void { echo "- $s\n"; $f(); }
function act(int $id): void { Auth::actAs($id); }
function mk(string $un, string $role = 'anggota'): int { return Db::insert('INSERT INTO users(name,username,pass_hash,role) VALUES(?,?,?,?)', [ucfirst($un), $un, password_hash('x', PASSWORD_DEFAULT), $role]); }
$adm = (int)Db::val("SELECT id FROM users WHERE username='admin'"); $P = mk('purwati'); $N = mk('nissa'); $A = mk('ade'); $Z = mk('zaki');
define('ADM', $adm);
$it = fn($u, $m, $q, $p) => ['user_id' => $u, 'menu' => $m, 'qty' => $q, 'unit_price' => $p];
$trx1 = ['date' => '2026-12-02', 'place' => 'Resto A', 'capital_user_id' => $P, 'total_paid' => 128500, 'items' => [$it($N, 'Lele', 1, 30250), $it($A, 'Belut', 1, 42625), $it($P, 'Belut', 1, 42625)]];
$trx2 = ['date' => '2026-12-03', 'place' => 'Resto B', 'capital_user_id' => $N, 'total_paid' => 150000, 'items' => [$it($N, 'MPR', 2, 16000), $it($N, 'Tipker', 2, 16000), $it($A, 'MPR', 5, 16000), $it($A, 'Tipker', 3, 16000), $it($P, 'MPR', 1, 16000), $it($P, 'Tipker', 1, 16000)]];
$ids = [];
t('Simpan transaksi & alokasi di backend', function () use (&$ids, $trx1, $trx2, $P, $N, $A) {
  act($P); $r = TrxController::save([], $trx1); $ids[1] = $r['trx']['id'];
  ok(abs((float)$r['trx']['factor'] - 1.112554112554) < 1e-9 && $r['trx']['status'] === 'final', 'faktor trx1 & final');
  act($N); $r = TrxController::save([], $trx2); $ids[2] = $r['trx']['id'];
  ok(abs((float)$r['trx']['factor'] - 0.669642857142) < 1e-9, 'faktor trx2');
  $s = []; foreach ($r['shares'] as $x) $s[$x['user_id']] = (float)$x['adjusted'];
  ok(abs($s[$A] - 85714.2857) < 0.001 && abs($s[$N] - 42857.1428) < 0.001 && abs($s[$P] - 21428.5714) < 0.001, 'alokasi per user');
  ok(abs(array_sum($s) - 150000) < 1e-5, 'Σ alokasi = dibayar');
});
t('Validasi input', function () use ($trx1, $P) {
  act($P); err(fn() => TrxController::save([], ['items' => []] + $trx1), 422, 'item kosong');
  err(fn() => TrxController::save([], ['date' => '2026-13-40'] + $trx1), 422, 'tanggal salah');
  err(fn() => TrxController::save([], ['total_paid' => '-5'] + $trx1), 422, 'bayar negatif');
  err(fn() => TrxController::save([], ['items' => [['user_id' => $P, 'menu' => 'x', 'qty' => 1, 'unit_price' => 0]]] + $trx1), 422, 'total harga 0');
});
t('Akses data: anggota hanya melihat transaksi miliknya', function () use ($ids, $trx1, $P, $N, $A, $Z) {
  act($P); $r = TrxController::save([], ['place' => 'Resto C', 'capital_user_id' => $P, 'items' => [$GLOBALS['it']($P, 'a', 1, 1000), $GLOBALS['it']($N, 'b', 1, 2000)], 'total_paid' => 3000] + $trx1); $c = $r['trx']['id'];
  act($A); err(fn() => TrxController::show(['id' => $c], []), 404, 'Ade tak boleh lihat trx C');
  ok(count(TrxController::list([], [])) === 2, 'Ade hanya melihat 2 trx miliknya');
  act($Z); ok(count(TrxController::list([], [])) === 0, 'Zaki tak melihat apa pun');
  err(fn() => TrxController::save([], ['items' => [$GLOBALS['it']($P, 'a', 1, 1000)], 'capital_user_id' => $P] + $trx1), 403, 'anggota tak boleh catat trx yg tak melibatkan dirinya');
  act($N); err(fn() => TrxController::save(['id' => $c], ['version' => 1] + $trx1), 403, 'bukan pembuat tak boleh edit');
  act(ADM); ok(count(TrxController::list([], [])) === 3, 'admin melihat semua');
  TrxController::void(['id' => $c], []); ok(count(TrxController::list([], [])) === 2, 'void tersembunyi dari daftar');
});
t('Draft (total dibayar kosong) tidak final & tak ada alokasi', function () use ($trx1, $P) {
  act($P); $r = TrxController::save([], ['total_paid' => null, 'place' => 'Draft'] + $trx1);
  ok($r['trx']['status'] === 'draft' && $r['trx']['factor'] === null && (int)Db::val('SELECT COUNT(*) FROM transaction_allocations WHERE trx_id=?', [$r['trx']['id']]) === 0, 'draft tanpa faktor/alokasi');
  $GLOBALS['draftId'] = $r['trx']['id'];
  $_GET = []; ok(!in_array($GLOBALS['draftId'], array_column(PeriodController::candidates([], []), 'id')), 'draft bukan kandidat totalan');
  err(fn() => PeriodController::save([], ['name' => 'x', 'date_from' => '2026-12-01', 'date_to' => '2026-12-31', 'trx_ids' => [$GLOBALS['draftId']]]), 422, 'draft tak boleh masuk totalan');
});
t('Edit total dibayar memperbarui seluruh alokasi + kontrol versi', function () use ($ids, $trx2, $N) {
  act($N); $v = TrxController::show(['id' => $ids[2]], [])['trx']['version'];
  $r = TrxController::save(['id' => $ids[2]], ['total_paid' => 224000, 'version' => $v] + $trx2);
  ok(abs((float)$r['trx']['factor'] - 1.0) < 1e-12, 'faktor 1 saat dibayar = total harga');
  $x = 0; foreach ($r['shares'] as $s) $x += (float)$s['adjusted']; ok(abs($x - 224000) < 1e-5, 'Σ alokasi baru');
  err(fn() => TrxController::save(['id' => $ids[2]], ['total_paid' => 150000, 'version' => $v] + $trx2), 409, 'versi lama → konflik');
  $r = TrxController::save(['id' => $ids[2]], ['total_paid' => 150000, 'version' => $r['trx']['version']] + $trx2);
  ok(abs((float)$r['trx']['factor'] - 0.669642857142) < 1e-9, 'kembali ke 150.000');
});
t('Laporan per pengguna = Excel', function () use ($P, $N, $A, $Z) {
  act($P); $r = ReportController::user([], []);
  ok($r['total_r'] === 68851 && $r['sisa_r'] === 59649 && $r['potong_modal_r'] === -128500, 'Purwati: 68.851 / modal 128.500 / sisa 59.649');
  $_GET = ['user_id' => $A]; err(fn() => ReportController::user([], []), 403, 'anggota tak boleh lihat laporan orang lain');
  act(ADM); $r = ReportController::user([], []); ok($r['sisa_r'] === -133137, 'admin melihat Ade: -133.137'); $_GET = [];
});
$per = null;
t('Totalan: buat, hitung, konfirmasi (snapshot) & kunci', function () use (&$per, $ids, $P, $N, $A) {
  act($P); $r = PeriodController::save([], ['name' => 'Des 2026', 'type' => 'bulanan', 'date_from' => '2026-12-01', 'date_to' => '2026-12-31', 'trx_ids' => [$ids[1], $ids[2]]]);
  $per = $r['period']['id']; ok($r['period']['status'] === 'draft' && count($r['pairs']) === 2, 'draft: Purwati hanya melihat 2 transfer miliknya');
  $net = 0; foreach (PeriodController::show(['id' => $per], [])['report']['details'] as $d) $net += $d['amount']; ok($net === 59649, 'rincian Purwati = sisa');
  $r2 = PeriodController::save([], ['name' => 'Dobel', 'date_from' => '2026-12-01', 'date_to' => '2026-12-31', 'trx_ids' => [$ids[1]]]);
  $r = PeriodController::confirm(['id' => $per], []); ok($r['period']['status'] === 'menunggu_penyelesaian', 'terkonfirmasi');
  err(fn() => PeriodController::confirm(['id' => $r2['period']['id']], []), 409, 'cegah hitung ganda trx yang sama');
  err(fn() => TrxController::save(['id' => $ids[1]], ['version' => 99] + $GLOBALS['trx1']), 409, 'trx terkunci (setelah konfirmasi)');
  ok(!in_array($ids[1], array_column(PeriodController::candidates([], []), 'id')), 'trx terkunci bukan kandidat');
  Db::exec('UPDATE transaction_allocations SET adjusted=adjusted*2 WHERE trx_id=?', [$ids[1]]);
  $v = PeriodController::show(['id' => $per], []); ok($v['report']['sisa_r'] === 59649, 'snapshot tidak berubah walau data live diubah');
  Db::exec('UPDATE transaction_allocations SET adjusted=adjusted/2 WHERE trx_id=?', [$ids[1]]);
  act($GLOBALS['Z']); err(fn() => PeriodController::show(['id' => $per], []), 404, 'non-peserta tak bisa lihat totalan');
  act($A); $v = PeriodController::show(['id' => $per], []); ok(count($v['summary']) === 1 && count($v['pairs']) === 2, 'Ade hanya melihat ringkasan & transfer miliknya');
});
$det = [];
t('Pembayaran sebagian, ditolak, lunas, idempotensi', function () use (&$det, $per, $P, $N, $A) {
  act($A); foreach (PeriodController::show(['id' => $per], [])['pairs'] as $p) $det[$p['to']] = $p;
  $toP = $det[$P]['id']; $toN = $det[$N]['id'];
  ok($det[$P]['amount_r'] === 47423 && $det[$N]['amount_r'] === 85714, 'kewajiban Ade: 47.423 & 85.714');
  $_SERVER['HTTP_IDEMPOTENCY_KEY'] = 'k-1'; $a = PaymentController::create([], ['debt_detail_id' => $toP, 'amount' => 20000]); $b = PaymentController::create([], ['debt_detail_id' => $toP, 'amount' => 20000]);
  unset($_SERVER['HTTP_IDEMPOTENCY_KEY']); ok($a['id'] === $b['id'] && !empty($b['duplicate']), 'idempotency: tak dobel');
  err(fn() => PaymentController::create([], ['debt_detail_id' => $toP, 'amount' => 30000]), 422, 'melebihi sisa (termasuk yg menunggu)');
  err(fn() => PaymentController::create([], ['debt_detail_id' => $toP, 'amount' => 0]), 422, 'nominal 0');
  ok(Db::val('SELECT status FROM debt_details WHERE id=?', [$toP]) === 'menunggu_konfirmasi', 'status menunggu konfirmasi (belum dianggap lunas)');
  act($N); err(fn() => PaymentController::decide(['id' => $a['id']], ['decision' => 'terima']), 403, 'bukan penerima');
  act($P); PaymentController::decide(['id' => $a['id']], ['decision' => 'terima']); ok(Db::val('SELECT status FROM debt_details WHERE id=?', [$toP]) === 'dibayar_sebagian', 'dibayar sebagian');
  err(fn() => PaymentController::decide(['id' => $a['id']], ['decision' => 'tolak']), 409, 'tak bisa diputuskan dua kali');
  act($A); $r = PaymentController::create([], ['debt_detail_id' => $toP, 'amount' => 10000]); act($P); PaymentController::decide(['id' => $r['id']], ['decision' => 'tolak', 'note' => 'belum masuk']);
  ok((int)Db::val('SELECT paid FROM debt_details WHERE id=?', [$toP]) === 20000, 'ditolak tidak mengurangi sisa; histori tetap');
  act($A); $r = PaymentController::create([], ['debt_detail_id' => $toP, 'amount' => 27423]); act($P); PaymentController::decide(['id' => $r['id']], ['decision' => 'terima']);
  ok(Db::val('SELECT status FROM debt_details WHERE id=?', [$toP]) === 'lunas', 'lunas');
  ok(Db::val('SELECT status FROM debt_periods WHERE id=?', [$per]) === 'sebagian_selesai', 'periode sebagian selesai');
  err(fn() => (function () use ($toP) { act($GLOBALS['A']); PaymentController::create([], ['debt_detail_id' => $toP, 'amount' => 1]); })(), 422, 'sudah lunas → tak ada sisa');
  act($A); $r = PaymentController::create([], ['debt_detail_id' => $toN, 'amount' => 85714]); act($N); PaymentController::decide(['id' => $r['id']], ['decision' => 'terima']);
  $r = Db::one('SELECT d.status FROM debt_details d WHERE d.id=?', [$toN]); ok($r['status'] === 'lunas', 'Ade → Nissa lunas');
  $d3 = Db::all("SELECT id,status FROM debt_details WHERE period_id=?", [$per]);
  foreach ($d3 as $d) if ($d['status'] !== 'lunas') { act($N); $x = PaymentController::create([], ['debt_detail_id' => $d['id'], 'amount' => 12226]); act($P); PaymentController::decide(['id' => $x['id']], ['decision' => 'terima']); }
  ok(Db::val('SELECT status FROM debt_periods WHERE id=?', [$per]) === 'lunas', 'periode lunas setelah semua lunas');
  err(fn() => PeriodController::cancel(['id' => $per], []), 409, 'totalan lunas tak bisa dibatalkan');
});
t('Pembatalan totalan tanpa pembayaran melepas kunci', function () use ($ids, $P) {
  $A = $GLOBALS['A']; act($P); Db::exec("UPDATE debt_periods SET status='dibatalkan' WHERE name='Des 2026'");
  $r = PeriodController::save([], ['name' => 'Ulang', 'date_from' => '2026-12-01', 'date_to' => '2026-12-31', 'trx_ids' => [$ids[1]]]); PeriodController::confirm(['id' => $r['period']['id']], []);
  $c = PeriodController::cancel(['id' => $r['period']['id']], []); ok($c['period']['status'] === 'dibatalkan', 'dibatalkan');
  ok(!TrxController::show(['id' => $ids[1]], [])['trx']['locked'], 'trx tidak terkunci lagi');
});
t('Pengguna & peran', function () use ($adm, $P, $N) {
  act(ADM); UserController::update(['id' => $adm], ['is_active' => 0, 'role' => 'anggota']); $u0 = Db::one('SELECT is_active,role FROM users WHERE id=?', [$adm]); ok($u0['is_active'] == 1 && $u0['role'] === 'super_admin', 'self tak bisa menonaktifkan/menurunkan diri');
  act(ADM); ok(count(PeriodController::save([], ['name' => 'Adm', 'date_from' => '2026-12-01', 'date_to' => '2026-12-31', 'trx_ids' => [$GLOBALS['ids'][1], $GLOBALS['ids'][2]]])['pairs']) === 3, 'admin melihat 3 transfer');
  act($P); err(fn() => UserController::create([], ['name' => 'x', 'username' => 'xxx', 'password' => 'abcdefgh']), 403, 'anggota tak boleh tambah user');
  act(ADM); $r = UserController::create([], ['name' => 'Baru', 'username' => 'baru', 'password' => 'abcdefgh']); UserController::update(['id' => $r['id']], ['is_active' => 0]);
  err(fn() => UserController::create([], ['name' => 'x', 'username' => 'baru', 'password' => 'abcdefgh']), 422, 'username unik');
  err(fn() => UserController::create([], ['name' => 'x', 'username' => 'yy', 'password' => 'abcdefgh']), 422, 'username min 3');
  err(fn() => UserController::create([], ['name' => 'x', 'username' => 'valid1', 'password' => 'abc']), 422, 'password min 8');
  act($P); err(fn() => PaymentController::decide(['id' => 99999], ['decision' => 'terima']), 404, 'pembayaran tak ada');
});
t('Event realtime hanya untuk penerima berhak', function () use ($Z, $A) {
  ok((int)Db::val("SELECT COUNT(*) FROM realtime_events WHERE user_id=? AND type IN('trx','payment','period')", [$Z]) === 0, 'Zaki (non-peserta) tak menerima event keuangan');
  ok((int)Db::val("SELECT COUNT(*) FROM realtime_events WHERE user_id=? AND type='trx'", [$A]) > 0, 'Ade menerima event trx');
});
t('Web Push: langganan per perangkat, validasi endpoint, privasi antar pengguna', function () use ($A, $N) {
  $k = fn() => WebPush::b64u("\x04" . random_bytes(64));
  $sub = ['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc123', 'keys' => ['p256dh' => $k(), 'auth' => WebPush::b64u(random_bytes(16))]];
  act($A); ok(strlen(WebPush::unb64u(PushController::key([], [])['key'])) === 65, 'kunci publik VAPID 65 byte');
  ok(PushController::subscribe([], $sub)['devices'] === 1, 'Ade berlangganan');
  PushController::subscribe([], $sub); ok((int)Db::val('SELECT COUNT(*) FROM push_subscriptions') === 1, 'endpoint sama tidak diduplikasi');
  err(fn() => PushController::subscribe([], ['endpoint' => 'https://evil.example.com/x'] + $sub), 422, 'endpoint di luar layanan push ditolak');
  err(fn() => PushController::subscribe([], ['keys' => ['p256dh' => 'abc', 'auth' => 'x']] + $sub), 422, 'kunci tidak valid ditolak');
  act($N); PushController::unsubscribe([], ['endpoint' => $sub['endpoint']]); ok((int)Db::val('SELECT COUNT(*) FROM push_subscriptions') === 1, 'Nissa tak bisa menghapus langganan Ade');
  err(fn() => PushController::test([], []), 404, 'uji tanpa perangkat → 404');
  act($A); PushController::unsubscribe([], ['endpoint' => $sub['endpoint']]); ok((int)Db::val('SELECT COUNT(*) FROM push_subscriptions') === 0, 'Ade berhenti berlangganan');
  Notify::push($A, 'trx', 'Uji', 'tanpa langganan', '#/notif'); Push::flush(); ok(true, 'Notify tanpa langganan tidak error');
});
echo $fail ? "\n$fail GAGAL dari $n pemeriksaan\n" : "\nSEMUA LULUS ($n pemeriksaan)\n"; exit($fail ? 1 : 0);
