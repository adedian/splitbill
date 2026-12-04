<?php
/** Faktor = TotalDibayar/TotalHarga; HargaDiskon_i = Harga_i × Faktor (satu faktor per transaksi). */
final class AllocationService {
  /** @param array $items [['key'=>mixed,'user_id'=>int,'line'=>string]] */
  static function calc(array $items, ?string $paid): array {
    $S = '0';
    foreach ($items as $i) $S = bcadd($S, $i['line'], 6);
    if (bccomp($S, '0', 6) <= 0) throw new ValidationError('Total harga harus lebih dari 0', ['items' => 'total 0']);
    if ($paid === null) return ['total_price' => bcadd($S, '0', 2), 'total_paid' => null, 'factor' => null, 'alloc' => [], 'share' => [], 'final' => false];
    if (bccomp($paid, '0', 2) <= 0) throw new ValidationError('Total dibayar harus lebih dari 0', ['total_paid' => 'harus > 0']);
    $f = bcdiv($paid, $S, 20);
    $alloc = []; $share = [];
    foreach ($items as $i) {
      $a = bcmul($i['line'], $f, 8);
      $alloc[$i['key']] = $a;
      $share[$i['user_id']] = bcadd($share[$i['user_id']] ?? '0', $a, 8);
    }
    return ['total_price' => bcadd($S, '0', 2), 'total_paid' => bcadd($paid, '0', 2), 'factor' => bcadd($f, '0', 12), 'alloc' => $alloc, 'share' => $share, 'final' => true];
  }
}
