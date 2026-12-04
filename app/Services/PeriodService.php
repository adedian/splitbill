<?php
final class PeriodService {
  const ACTIVE = "('menunggu_penyelesaian','sebagian_selesai','lunas')";

  static function isLocked(int $trxId): bool {
    return (bool)Db::val('SELECT 1 FROM debt_period_transactions pt JOIN debt_periods d ON d.id=pt.period_id WHERE pt.trx_id=? AND d.status IN ' . self::ACTIVE . ' LIMIT 1', [$trxId]);
  }

  /** Muat transaksi final (struct untuk perhitungan) dari tabel live. */
  static function loadTrx(array $ids): array {
    if (!$ids) return [];
    $in = Db::in($ids);
    $rows = Db::all("SELECT t.id,t.trx_date date,t.place,t.capital_user_id payer,p.total_paid paid,t.version FROM transactions t JOIN transaction_payments p ON p.trx_id=t.id WHERE t.id IN($in) AND t.status='final' AND t.deleted_at IS NULL ORDER BY t.trx_date,t.id", $ids);
    $sh = [];
    foreach (Db::all("SELECT trx_id,user_id,SUM(adjusted) s FROM transaction_allocations WHERE trx_id IN($in) GROUP BY trx_id,user_id", $ids) as $r) $sh[$r['trx_id']][(int)$r['user_id']] = (string)$r['s'];
    foreach ($rows as &$r) { $r['id'] = (int)$r['id']; $r['payer'] = (int)$r['payer']; $r['paid'] = (string)$r['paid']; $r['shares'] = $sh[$r['id']] ?? []; }
    return $rows;
  }

  /** Struct hasil snapshot (periode terkonfirmasi) atau live (draft). */
  static function trxOf(array $period): array {
    $ids = array_map('intval', array_column(Db::all('SELECT trx_id FROM debt_period_transactions WHERE period_id=?', [$period['id']]), 'trx_id'));
    if ($period['status'] === 'draft') return self::loadTrx($ids);
    $out = [];
    foreach (Db::all('SELECT trx_id,snapshot FROM debt_period_transactions WHERE period_id=? ORDER BY trx_id', [$period['id']]) as $r) {
      $s = json_decode($r['snapshot'], true); $s['id'] = (int)$r['trx_id']; $out[] = $s;
    }
    usort($out, fn($a, $b) => [$a['date'], $a['id']] <=> [$b['date'], $b['id']]);
    return $out;
  }

  static function confirm(int $id, array $u): void {
    Db::tx(function () use ($id, $u) {
      $p = Db::one('SELECT * FROM debt_periods WHERE id=? FOR UPDATE', [$id]);
      if (!$p) throw new HttpError(404, 'Totalan tidak ditemukan');
      if ($p['status'] !== 'draft') throw new HttpError(409, 'Totalan bukan draft');
      if (!Auth::isAdmin($u) && (int)$p['created_by'] !== (int)$u['id']) throw new HttpError(403, 'Hanya pembuat atau admin');
      $ids = array_map('intval', array_column(Db::all('SELECT trx_id FROM debt_period_transactions WHERE period_id=?', [$id]), 'trx_id'));
      if (!$ids) throw new ValidationError('Pilih minimal satu transaksi', ['trx' => 'kosong']);
      Db::all('SELECT id FROM transactions WHERE id IN(' . Db::in($ids) . ') FOR UPDATE', $ids);
      $trx = self::loadTrx($ids);
      if (count($trx) !== count($ids)) throw new ValidationError('Ada transaksi yang belum final / dibatalkan. Keluarkan dari totalan.', ['trx' => 'tidak final']);
      $dup = Db::all('SELECT DISTINCT pt.trx_id FROM debt_period_transactions pt JOIN debt_periods d ON d.id=pt.period_id WHERE pt.trx_id IN(' . Db::in($ids) . ') AND d.id<>? AND d.status IN ' . self::ACTIVE, array_merge($ids, [$id]));
      if ($dup) throw new HttpError(409, 'Transaksi #' . implode(', #', array_column($dup, 'trx_id')) . ' sudah ada di totalan terkonfirmasi lain (cegah hitung ganda)');
      $c = SettlementService::calc($trx, $p['mode']);
      foreach ($trx as $t) Db::exec('UPDATE debt_period_transactions SET trx_version=?,snapshot=? WHERE period_id=? AND trx_id=?',
        [$t['version'], json_encode(['date' => $t['date'], 'place' => $t['place'], 'payer' => $t['payer'], 'paid' => $t['paid'], 'shares' => $t['shares']]), $id, $t['id']]);
      Db::exec('DELETE FROM debt_summaries WHERE period_id=?', [$id]);
      foreach ($c['bill'] as $uid => $b) Db::exec('INSERT INTO debt_summaries(period_id,user_id,bill,capital,net) VALUES(?,?,?,?,?)', [$id, $uid, $b, $c['capital'][$uid], $c['net'][$uid]]);
      $sid = Db::insert('INSERT INTO settlements(period_id) VALUES(?)', [$id]);
      $owe = $recv = [];
      foreach ($c['pairs'] as $pr) {
        $did = Db::insert('INSERT INTO debt_details(period_id,from_user,to_user,amount,amount_rounded,breakdown) VALUES(?,?,?,?,?,?)', [$id, $pr['from'], $pr['to'], $pr['amount'], $pr['rounded'], json_encode($pr['breakdown'])]);
        Db::exec('INSERT INTO settlement_details(settlement_id,debt_detail_id) VALUES(?,?)', [$sid, $did]);
        $owe[$pr['from']] = ($owe[$pr['from']] ?? 0) + $pr['rounded']; $recv[$pr['to']] = ($recv[$pr['to']] ?? 0) + $pr['rounded'];
      }
      foreach (array_unique(array_merge(array_keys($owe), array_keys($recv))) as $nu) {
        $parts = [];
        if (!empty($owe[$nu])) $parts[] = 'perlu membayar Rp' . number_format($owe[$nu], 0, ',', '.');
        if (!empty($recv[$nu])) $parts[] = 'akan menerima Rp' . number_format($recv[$nu], 0, ',', '.');
        Notify::push((int)$nu, 'debt', 'Totalan: ' . $p['name'], 'Anda ' . implode(' dan ', $parts), '#/period/' . $id);
      }
      $st = $c['pairs'] ? 'menunggu_penyelesaian' : 'lunas';
      Db::exec('UPDATE debt_periods SET status=?,confirmed_at=NOW() WHERE id=?', [$st, $id]);
      if ($st === 'lunas') Db::exec("UPDATE settlements SET status='selesai',closed_at=NOW() WHERE id=?", [$sid]);
      Audit::log('period.confirm', 'period', $id, ['trx' => count($trx), 'pairs' => count($c['pairs'])]);
      Realtime::emit('period', ['id' => $id], array_keys($c['bill']));
    });
  }

  /** Sinkron status debt_detail, settlement dan periode setelah ada pembayaran. */
  static function sync(int $periodId): void {
    $d = Db::all('SELECT id,status,paid FROM debt_details WHERE period_id=?', [$periodId]);
    $all = $d && count(array_filter($d, fn($x) => $x['status'] === 'lunas')) === count($d);
    $any = (bool)array_filter($d, fn($x) => (float)$x['paid'] > 0);
    $st = (!$d || $all) ? 'lunas' : ($any ? 'sebagian_selesai' : 'menunggu_penyelesaian');
    Db::exec("UPDATE debt_periods SET status=? WHERE id=? AND status<>'dibatalkan' AND status<>'draft'", [$st, $periodId]);
    Db::exec('UPDATE settlements SET status=?,closed_at=? WHERE period_id=?', [$st === 'lunas' ? 'selesai' : 'berjalan', $st === 'lunas' ? date('Y-m-d H:i:s') : null, $periodId]);
    Db::exec('UPDATE settlement_details sd JOIN debt_details d ON d.id=sd.debt_detail_id SET sd.status=d.status WHERE d.period_id=?', [$periodId]);
  }
}
