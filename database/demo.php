<?php
// Data demo = contoh Excel "Aplikasi Totalan Hutang.xlsx" (3 anggota, 2 transaksi). Dipanggil via install.php --demo
if (!defined('ROOT')) require __DIR__ . '/../core/bootstrap.php';
const DEMO_PASSWORD = 'demo12345'; // hanya untuk lingkungan uji
$ids = [];
foreach ([['Purwati', 'purwati'], ['Nissa', 'nissa'], ['Ade', 'ade']] as [$n, $u]) {
  $ex = Db::val('SELECT id FROM users WHERE username=?', [$u]);
  $ids[$u] = $ex ? (int)$ex : Db::insert("INSERT INTO users(name,username,pass_hash,role) VALUES(?,?,?,'anggota')", [$n, $u, password_hash(DEMO_PASSWORD, PASSWORD_DEFAULT)]);
}
if (!(int)Db::val('SELECT COUNT(*) FROM transactions')) {
  Auth::actAs($ids['purwati']);
  $it = fn($u, $m, $q, $p) => ['user_id' => $ids[$u], 'menu' => $m, 'qty' => $q, 'unit_price' => $p];
  TrxController::save([], ['date' => '2026-12-02', 'place' => 'Grab - Spesial Belut Gwalk', 'capital_user_id' => $ids['purwati'], 'total_paid' => 128500, 'items' => [
    $it('nissa', 'TC - Lele', 1, 30250), $it('ade', 'TC - belut Kering', 1, 42625), $it('purwati', 'TC - belut Kering', 1, 42625)]]);
  Auth::actAs($ids['nissa']);
  TrxController::save([], ['date' => '2026-12-03', 'place' => 'Gojek coba2', 'capital_user_id' => $ids['nissa'], 'total_paid' => 150000, 'items' => [
    $it('nissa', 'MPR Coklat', 2, 16000), $it('nissa', 'Tipker keju', 2, 16000), $it('ade', 'MPR Coklat', 5, 16000), $it('ade', 'Tipker keju', 3, 16000),
    $it('purwati', 'MPR Coklat', 1, 16000), $it('purwati', 'Tipker keju', 1, 16000)]]);
  echo "Demo: 3 anggota (password demo = konstanta DEMO_PASSWORD di database/demo.php) + 2 transaksi contoh Excel\n";
}
