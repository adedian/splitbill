<?php
// Unit test mesin hitung — jalankan: php tests/run.php  (tanpa DB)
require __DIR__ . '/../core/bootstrap.php';
$fail = 0; $n = 0;
function ok(bool $c, string $m): void { global $fail, $n; $n++; if (!$c) { $fail++; echo "  GAGAL: $m\n"; } }
function near(string $a, string $b, string $m, string $tol = '0.000001'): void { ok(bccomp(bcsub($a, $b, 10) [0] === '-' ? bcmul(bcsub($a, $b, 10), '-1', 10) : bcsub($a, $b, 10), $tol, 10) <= 0, "$m (dapat $a, harapan $b)"); }
function t(string $name, callable $f): void { echo "- $name\n"; $f(); }
function items(array $rows): array { $o = []; foreach ($rows as $k => [$u, $line]) $o[] = ['key' => $k, 'user_id' => $u, 'line' => (string)$line]; return $o; }
const P = 1, N = 2, A = 3;

t('Faktor 150.000/224.000 & alokasi Rp80.000/64.000', function () {
  $r = AllocationService::calc(items([[N, 64000], [A, 80000], [P, 32000], [A, 48000]]), '150000');
  near($r['factor'], '0.669642857142', 'faktor', '0.000000000002');
  near(bcmul('80000', $r['factor'], 8), '53571.42857', 'Rp80.000 → 53.571,43', '0.0001');
  ok(Money::round0(bcmul('80000', $r['factor'], 8)) === '53571', 'dibulatkan 53.571');
  near(bcmul('64000', $r['factor'], 8), '42857.14285', 'Rp64.000 → 42.857,14', '0.0001');
  near(array_sum(array_map('floatval', $r['share'])) . '', '150000', 'Σ alokasi = dibayar', '0.0001');
});
t('Pembayaran = total harga → faktor 1', function () {
  $r = AllocationService::calc(items([[P, 1000], [N, 2500]]), '3500');
  ok($r['factor'] === '1.000000000000', 'faktor 1'); ok($r['share'][N] === '2500.00000000', 'alokasi sama dgn harga');
});
t('Faktor > 1 (ongkir/pajak)', function () {
  $r = AllocationService::calc(items([[N, 30250], [A, 42625], [P, 42625]]), '128500');
  near($r['factor'], '1.112554112554', 'faktor 1,1126', '0.000000000002');
});
t('Validasi: total 0, bayar kosong, bayar 0', function () {
  try { AllocationService::calc(items([[P, 0]]), '10'); ok(false, 'harus error total 0'); } catch (ValidationError $e) { ok(true, ''); }
  $r = AllocationService::calc(items([[P, 100]]), null); ok($r['final'] === false && $r['factor'] === null, 'draft tanpa faktor');
  try { AllocationService::calc(items([[P, 100]]), '0'); ok(false, 'harus error bayar 0'); } catch (ValidationError $e) { ok(true, ''); }
});
t('Pembulatan Rupiah', function () {
  ok(Money::round0('0.5') === '1' && Money::round0('0.49999') === '0', 'half-up positif');
  ok(Money::round0('-12226.19') === '-12226' && Money::round0('-0.5') === '-1', 'negatif');
});

// ---- Dataset Excel: 2 transaksi, 3 pengguna ----
function excelTrx(): array {
  $a = AllocationService::calc(items([[N, 30250], [A, 42625], [P, 42625]]), '128500');
  $b = AllocationService::calc(items([[N, 32000], [N, 32000], [A, 80000], [A, 48000], [P, 16000], [P, 16000]]), '150000');
  return [['id' => 1, 'date' => '2026-12-02', 'place' => 'Grab - Belut', 'payer' => P, 'paid' => $a['total_paid'], 'shares' => $a['share']],
          ['id' => 2, 'date' => '2026-12-03', 'place' => 'Gojek coba2', 'payer' => N, 'paid' => $b['total_paid'], 'shares' => $b['share']]];
}
t('Excel: tagihan, modal, sisa diterima', function () {
  $c = SettlementService::calc(excelTrx());
  near($c['bill'][P], '68851.190476', 'tagihan Purwati', '0.0001'); near($c['bill'][N], '76511.904761', 'tagihan Nissa', '0.0001'); near($c['bill'][A], '133136.904761', 'tagihan Ade', '0.0001');
  near($c['net'][P], '59648.809523', 'sisa Purwati', '0.0001'); near($c['net'][N], '73488.095238', 'sisa Nissa', '0.0001'); near($c['net'][A], '-133136.904761', 'sisa Ade', '0.0001');
  near(bcadd(bcadd($c['net'][P], $c['net'][N], 8), $c['net'][A], 8), '0', 'Σ sisa = 0', '0.0001');
  near(bcadd($c['capital'][P], $c['capital'][N], 8), '278500', 'Σ modal', '0.0001');
});
t('Excel: transfer bilateral (Terima/Bayar dari ...)', function () {
  $c = SettlementService::calc(excelTrx()); $m = [];
  foreach ($c['pairs'] as $p) $m[$p['from'] . '>' . $p['to']] = $p['rounded'];
  ok(($m['2>1'] ?? 0) === 12226, 'Nissa→Purwati 12.226 (Q19)'); ok(($m['3>1'] ?? 0) === 47423, 'Ade→Purwati 47.423 (Q20)'); ok(($m['3>2'] ?? 0) === 85714, 'Ade→Nissa 85.714 (Q40)');
  ok(count($c['pairs']) === 3, '3 transfer');
  $inv = array_filter($c['pairs'], fn($p) => $p['from'] === 1 && $p['to'] === 2); ok(!$inv, 'tidak ada transfer ganda dua arah');
});
t('Laporan per pengguna meniru REPORT Excel', function () {
  $r = ReportService::user(P, excelTrx());
  ok(count($r['rows']) === 2 && $r['rows'][0]['pay'] === 'modal' && $r['rows'][1]['pay'] === 'transfer' && $r['rows'][1]['payer'] === N, 'label pembayaran mengikuti pemodal');
  ok($r['total_r'] === 68851 && $r['potong_modal_r'] === -128500 && $r['sisa_r'] === 59649, 'total/potong modal/sisa');
  $d = []; foreach ($r['details'] as $x) $d[$x['other']] = $x['amount']; ok($d[N] === 12226 && $d[A] === 47423, 'rincian Terima dari Nissa & Ade');
  $a = ReportService::user(A, excelTrx()); $d = []; foreach ($a['details'] as $x) $d[$x['other']] = $x['amount'];
  ok($a['sisa_r'] === -133137 && $d[P] === -47423 && $d[N] === -85714 && $a['potong_modal_r'] === 0, 'Ade: bayar ke Purwati & Nissa');
  $n = ReportService::user(N, excelTrx()); ok($n['rows'][0]['pay'] === 'transfer' && $n['rows'][1]['pay'] === 'modal', 'Nissa: label tidak tertukar seperti Excel R30/R31');
});
t('Pemodal juga punya pesanan pribadi', function () {
  $c = SettlementService::calc(excelTrx()); ok(bccomp($c['bill'][P], '0', 4) > 0 && bccomp($c['capital'][P], '128500', 4) === 0, 'tagihan & modal terpisah');
});
t('Satu pemodal, banyak menu per user, menu sama banyak user', function () {
  $a = AllocationService::calc(items([[P, 10000], [P, 20000], [N, 10000], [A, 10000]]), '45000');
  $c = SettlementService::calc([['id' => 1, 'payer' => P, 'paid' => '45000.00', 'shares' => $a['share']]]);
  near($c['net'][P], bcsub('45000', $a['share'][P], 8), 'sisa pemodal = modal - bagian sendiri', '0.00001');
  ok(count($c['pairs']) === 2 && $c['pairs'][0]['to'] === P, 'yang lain bayar ke pemodal');
});
t('Tiga pemodal & kasus saldo lingkar: mode minimal tak mengubah saldo bersih', function () {
  $t = [['id' => 1, 'payer' => P, 'paid' => '300', 'shares' => [P => '100', N => '100', A => '100']],
        ['id' => 2, 'payer' => N, 'paid' => '300', 'shares' => [P => '100', N => '100', A => '100']],
        ['id' => 3, 'payer' => A, 'paid' => '300', 'shares' => [P => '300']]];
  foreach (['excel', 'minimal'] as $mode) {
    $c = SettlementService::calc($t, $mode); $net = [P => '0', N => '0', A => '0'];
    foreach ($c['pairs'] as $p) { $net[$p['to']] = bcadd($net[$p['to']], (string)$p['rounded']); $net[$p['from']] = bcsub($net[$p['from']], (string)$p['rounded']); }
    foreach ([P, N, A] as $u) ok(Money::round0($c['net'][$u]) === $net[$u], "$mode: saldo user $u terpenuhi");
  }
  ok(count(SettlementService::calc($t, 'minimal')['pairs']) <= count(SettlementService::calc($t, 'excel')['pairs']), 'minimal ≤ excel');
});
t('Perubahan total dibayar memperbarui seluruh alokasi', function () {
  $i = items([[N, 100000], [A, 100000]]);
  $x = AllocationService::calc($i, '200000'); $y = AllocationService::calc($i, '150000');
  ok($x['share'][N] === '200000.00000000' || bccomp($x['share'][N], '100000', 4) === 0, 'sebelum'); ok(bccomp($y['share'][N], '75000', 4) === 0 && bccomp($y['share'][A], '75000', 4) === 0, 'sesudah');
});
echo $fail ? "\n$fail GAGAL dari $n pemeriksaan\n" : "\nSEMUA LULUS ($n pemeriksaan)\n";
exit($fail ? 1 : 0);
