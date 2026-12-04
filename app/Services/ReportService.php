<?php
/** Laporan per pengguna (padanan REPORT di Excel). */
final class ReportService {
  /** $trxs: struct dengan 'date','place' selain field calc. */
  static function user(int $uid, array $trxs, string $mode = 'excel'): array {
    $calc = SettlementService::calc($trxs, $mode);
    $rows = []; $potong = '0';
    foreach ($trxs as $t) {
      $mine = $t['shares'][$uid] ?? null; $isPayer = (int)$t['payer'] === $uid;
      if ($mine === null && !$isPayer) continue;
      $b = $mine ?? '0';
      if ($isPayer) $potong = bcadd($potong, $t['paid'], 8);
      $rows[] = ['trx_id' => $t['id'], 'date' => $t['date'], 'place' => $t['place'], 'bill' => $b, 'bill_r' => Money::r($b),
        'pay' => $isPayer ? 'modal' : 'transfer', 'payer' => (int)$t['payer'], 'capital' => $isPayer ? $t['paid'] : '0'];
    }
    $bill = $calc['bill'][$uid] ?? '0'; $cap = $calc['capital'][$uid] ?? '0'; $net = $calc['net'][$uid] ?? '0';
    $details = [];
    foreach ($calc['pairs'] as $p) {
      if ($p['to'] === $uid) $details[] = ['other' => $p['from'], 'amount' => $p['rounded'], 'raw' => $p['amount'], 'breakdown' => $p['breakdown']];
      elseif ($p['from'] === $uid) $details[] = ['other' => $p['to'], 'amount' => -$p['rounded'], 'raw' => bcmul($p['amount'], '-1', 8), 'breakdown' => array_map(fn($x) => ['trx_id' => $x['trx_id'], 'amount' => bcmul($x['amount'], '-1', 8)], $p['breakdown'])];
    }
    return ['user_id' => $uid, 'rows' => $rows, 'total' => $bill, 'total_r' => Money::r($bill),
      'potong_modal' => bcmul($potong, '-1', 8), 'potong_modal_r' => -Money::r($potong),
      'sisa' => $net, 'sisa_r' => Money::r($net), 'details' => $details];
  }
}
