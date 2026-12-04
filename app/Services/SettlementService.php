<?php
/**
 * Hitung tagihan, modal, sisa dan transfer antaranggota.
 * trx: ['id','payer','paid'(string),'shares'=>[uid=>string]]
 * mode 'excel'  : netting bilateral per pasangan (REPORT Excel: Terima/Bayar dari X)
 * mode 'minimal': jumlah transfer minimal dari saldo bersih (greedy)
 */
final class SettlementService {
  static function calc(array $trxs, string $mode = 'excel'): array {
    $bill = $cap = $owe = $bd = [];
    foreach ($trxs as $t) {
      $p = (int)$t['payer'];
      $cap[$p] = bcadd($cap[$p] ?? '0', $t['paid'], 8);
      $bill[$p] ??= '0';
      foreach ($t['shares'] as $u => $amt) {
        $u = (int)$u;
        $bill[$u] = bcadd($bill[$u] ?? '0', $amt, 8);
        $cap[$u] ??= '0';
        if ($u !== $p) {
          $owe[$u][$p] = bcadd($owe[$u][$p] ?? '0', $amt, 8);
          $bd[$u][$p][] = [$t['id'], $amt];
        }
      }
    }
    $net = [];
    foreach ($bill as $u => $b) $net[$u] = bcsub($cap[$u] ?? '0', $b, 8);
    $pairs = [];
    if ($mode === 'minimal') {
      $cr = $db = [];
      foreach ($net as $u => $n) { $c = bccomp($n, '0', 8); if ($c > 0) $cr[$u] = $n; elseif ($c < 0) $db[$u] = bcmul($n, '-1', 8); }
      while ($cr && $db) {
        arsort($cr); arsort($db);
        $c = array_key_first($cr); $d = array_key_first($db);
        $x = bccomp($cr[$c], $db[$d], 8) <= 0 ? $cr[$c] : $db[$d];
        $cr[$c] = bcsub($cr[$c], $x, 8); $db[$d] = bcsub($db[$d], $x, 8);
        if (bccomp($cr[$c], '0', 8) <= 0) unset($cr[$c]);
        if (bccomp($db[$d], '0', 8) <= 0) unset($db[$d]);
        $r = Money::round0($x);
        if ($r !== '0') $pairs[] = ['from' => $d, 'to' => $c, 'amount' => $x, 'rounded' => (int)$r, 'breakdown' => []];
      }
    } else {
      $keys = [];
      foreach ($owe as $a => $row) foreach ($row as $b => $_) { $x = min($a, $b); $y = max($a, $b); $keys["$x-$y"] = [$x, $y]; }
      ksort($keys);
      foreach ($keys as [$x, $y]) {
        $d = bcsub($owe[$x][$y] ?? '0', $owe[$y][$x] ?? '0', 8);
        $c = bccomp($d, '0', 8); if ($c === 0) continue;
        [$from, $to, $amt] = $c > 0 ? [$x, $y, $d] : [$y, $x, bcmul($d, '-1', 8)];
        $r = Money::round0($amt); if ($r === '0') continue;
        $b = [];
        foreach ($bd[$from][$to] ?? [] as [$tid, $a]) $b[] = ['trx_id' => $tid, 'amount' => $a];
        foreach ($bd[$to][$from] ?? [] as [$tid, $a]) $b[] = ['trx_id' => $tid, 'amount' => bcmul($a, '-1', 8)];
        usort($b, fn($p, $q) => $p['trx_id'] <=> $q['trx_id']);
        $pairs[] = ['from' => $from, 'to' => $to, 'amount' => $amt, 'rounded' => (int)$r, 'breakdown' => $b];
      }
    }
    return ['bill' => $bill, 'capital' => $cap, 'net' => $net, 'pairs' => $pairs];
  }
}
