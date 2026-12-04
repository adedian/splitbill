<?php
final class PeriodController {
  private static function load(int $id, array $u): array {
    $p = Db::one('SELECT * FROM debt_periods WHERE id=?', [$id]);
    $ok = $p && (Auth::isAdmin($u) || (int)$p['created_by'] === (int)$u['id'] || ($p['status'] !== 'draft' && Db::val('SELECT 1 FROM debt_summaries WHERE period_id=? AND user_id=?', [$id, $u['id']])));
    if (!$ok) throw new HttpError(404, 'Totalan tidak ditemukan');
    return $p;
  }
  static function list(array $p, array $in): array {
    $u = Auth::need(); $w = '1'; $a = [];
    if (!Auth::isAdmin($u)) { $w = "(d.created_by=? OR (d.status<>'draft' AND EXISTS(SELECT 1 FROM debt_summaries s WHERE s.period_id=d.id AND s.user_id=?)))"; $a = [$u['id'], $u['id']]; }
    return Db::all("SELECT d.id,d.name,d.type,d.date_from,d.date_to,d.status,d.mode,d.created_by,d.confirmed_at,(SELECT COUNT(*) FROM debt_period_transactions x WHERE x.period_id=d.id) AS trx_count FROM debt_periods d WHERE $w ORDER BY d.id DESC LIMIT 100", $a);
  }
  /** Transaksi final yang boleh dipilih (belum terkunci totalan aktif lain). */
  static function candidates(array $p, array $in): array {
    $u = Auth::need(); $w = ["t.status='final'", 't.deleted_at IS NULL', 'NOT ' . TrxController::LOCK_SQL]; $a = [];
    if (!Auth::isAdmin($u)) { $w[] = 'EXISTS(SELECT 1 FROM transaction_participants tp WHERE tp.trx_id=t.id AND tp.user_id=?)'; $a[] = $u['id']; }
    if (!empty($_GET['from'])) { $w[] = 't.trx_date>=?'; $a[] = $_GET['from']; } if (!empty($_GET['to'])) { $w[] = 't.trx_date<=?'; $a[] = $_GET['to']; }
    return Db::all('SELECT t.id,t.trx_date,t.place,t.capital_user_id,p.total_paid FROM transactions t JOIN transaction_payments p ON p.trx_id=t.id WHERE ' . implode(' AND ', $w) . ' ORDER BY t.trx_date,t.id LIMIT 500', $a);
  }
  private static function body(array $in, array $u, ?int $pid): array {
    $name = trim((string)($in['name'] ?? '')); if ($name === '' || mb_strlen($name) > 120) throw new ValidationError('Nama totalan wajib', ['name' => 'wajib']);
    $type = $in['type'] ?? 'custom'; if (!in_array($type, ['harian', 'mingguan', 'bulanan', 'custom'], true)) throw new ValidationError('Periode tidak valid', ['type' => 'salah']);
    foreach (['date_from', 'date_to'] as $k) { $d = DateTime::createFromFormat('Y-m-d', (string)($in[$k] ?? '')); if (!$d || $d->format('Y-m-d') !== $in[$k]) throw new ValidationError('Tanggal tidak valid', [$k => 'salah']); }
    if ($in['date_from'] > $in['date_to']) throw new ValidationError('Tanggal awal melebihi tanggal akhir', ['date_from' => 'salah']);
    $mode = $in['mode'] ?? 'excel'; if (!in_array($mode, ['excel', 'minimal'], true)) throw new ValidationError('Mode tidak valid', ['mode' => 'salah']);
    $ids = array_values(array_unique(array_map('intval', $in['trx_ids'] ?? []))); if (!$ids) throw new ValidationError('Pilih minimal satu transaksi', ['trx_ids' => 'kosong']);
    $w = ['t.id IN(' . Db::in($ids) . ')', "t.status='final'", 't.deleted_at IS NULL']; $a = $ids;
    if (!Auth::isAdmin($u)) { $w[] = 'EXISTS(SELECT 1 FROM transaction_participants tp WHERE tp.trx_id=t.id AND tp.user_id=?)'; $a[] = $u['id']; }
    $okIds = array_column(Db::all('SELECT t.id FROM transactions t WHERE ' . implode(' AND ', $w), $a), 'id');
    if (count($okIds) !== count($ids)) throw new ValidationError('Ada transaksi yang tidak valid / belum final / bukan hak akses Anda', ['trx_ids' => 'tidak valid']);
    return [$name, $type, $in['date_from'], $in['date_to'], $mode, $ids];
  }
  static function save(array $p, array $in): array {
    $u = Auth::need(); $id = isset($p['id']) ? (int)$p['id'] : null;
    [$name, $type, $f, $t, $mode, $ids] = self::body($in, $u, $id);
    $id = Db::tx(function () use ($u, $id, $name, $type, $f, $t, $mode, $ids) {
      if ($id) {
        $cur = Db::one('SELECT * FROM debt_periods WHERE id=? FOR UPDATE', [$id]);
        if (!$cur) throw new HttpError(404, 'Totalan tidak ditemukan');
        if ($cur['status'] !== 'draft') throw new HttpError(409, 'Hanya draft yang dapat diubah');
        if (!Auth::isAdmin($u) && (int)$cur['created_by'] !== (int)$u['id']) throw new HttpError(403, 'Hanya pembuat atau admin');
        Db::exec('UPDATE debt_periods SET name=?,type=?,date_from=?,date_to=?,mode=? WHERE id=?', [$name, $type, $f, $t, $mode, $id]);
        Db::exec('DELETE FROM debt_period_transactions WHERE period_id=?', [$id]);
      } else $id = Db::insert('INSERT INTO debt_periods(name,type,date_from,date_to,mode,created_by) VALUES(?,?,?,?,?,?)', [$name, $type, $f, $t, $mode, $u['id']]);
      foreach ($ids as $tid) Db::exec('INSERT INTO debt_period_transactions(period_id,trx_id,trx_version) SELECT ?,id,version FROM transactions WHERE id=?', [$id, $tid]);
      Audit::log('period.save', 'period', $id, ['trx' => count($ids)]);
      Realtime::emit('period', ['id' => $id], [(int)$u['id']]);
      return $id;
    });
    return self::view($id, $u);
  }
  static function show(array $p, array $in): array { return self::view((int)$p['id'], Auth::need()); }

  static function view(int $id, array $u): array {
    $per = self::load($id, $u); $adm = Auth::isAdmin($u); $me = (int)$u['id'];
    $trx = PeriodService::trxOf($per);
    $calc = SettlementService::calc($trx, $per['mode']);
    $seeTrx = fn($t) => $adm || (int)$t['payer'] === $me || isset($t['shares'][$me]);
    $trxOut = [];
    foreach ($trx as $t) if ($seeTrx($t)) $trxOut[] = ['id' => $t['id'], 'date' => $t['date'], 'place' => $t['place'], 'payer' => $t['payer'], 'paid' => $t['paid'], 'paid_r' => Money::r($t['paid']), 'shares' => array_map('Money::r', $t['shares'])];
    $sum = [];
    foreach ($calc['bill'] as $uid => $b) if ($adm || $uid === $me) $sum[] = ['user_id' => $uid, 'bill' => $b, 'bill_r' => Money::r($b), 'capital_r' => Money::r($calc['capital'][$uid]), 'net' => $calc['net'][$uid], 'net_r' => Money::r($calc['net'][$uid])];
    $pairs = [];
    if ($per['status'] === 'draft') {
      foreach ($calc['pairs'] as $pr) if ($adm || $pr['from'] === $me || $pr['to'] === $me) $pairs[] = ['id' => null, 'from' => $pr['from'], 'to' => $pr['to'], 'amount_r' => $pr['rounded'], 'paid' => 0, 'status' => 'belum_dibayar', 'breakdown' => $pr['breakdown'], 'payments' => []];
    } else {
      $w = $adm ? '' : ' AND (from_user=? OR to_user=?)';
      foreach (Db::all("SELECT * FROM debt_details WHERE period_id=?$w ORDER BY id", $adm ? [$id] : [$id, $me, $me]) as $d) {
        $pay = Db::all('SELECT id,payer_id,amount,method,paid_at,status,note,proof_img FROM payment_records WHERE debt_detail_id=? ORDER BY id', [$d['id']]);
        $pairs[] = ['id' => (int)$d['id'], 'from' => (int)$d['from_user'], 'to' => (int)$d['to_user'], 'amount_r' => (int)$d['amount_rounded'], 'paid' => (int)$d['paid'], 'status' => $d['status'], 'breakdown' => json_decode($d['breakdown'] ?? '[]', true), 'payments' => $pay];
      }
    }
    $mine = null;
    if (isset($calc['bill'][$me])) $mine = ReportService::user($me, $trx, $per['mode']);
    $per['trx_count'] = count($trx);
    return ['period' => $per, 'trx' => $trxOut, 'summary' => $sum, 'pairs' => $pairs, 'report' => $mine, 'can_edit' => $adm || (int)$per['created_by'] === $me];
  }

  static function confirm(array $p, array $in): array { $u = Auth::need(); self::load((int)$p['id'], $u); PeriodService::confirm((int)$p['id'], $u); return self::view((int)$p['id'], $u); }

  static function cancel(array $p, array $in): array {
    $u = Auth::need(); $id = (int)$p['id'];
    Db::tx(function () use ($u, $id) {
      $per = Db::one('SELECT * FROM debt_periods WHERE id=? FOR UPDATE', [$id]); self::load($id, $u);
      if (!Auth::isAdmin($u) && (int)$per['created_by'] !== (int)$u['id']) throw new HttpError(403, 'Hanya pembuat atau admin');
      if ($per['status'] === 'dibatalkan') throw new HttpError(409, 'Sudah dibatalkan');
      if ($per['status'] === 'lunas') throw new HttpError(409, 'Totalan lunas tidak dapat dibatalkan');
      if (Db::val("SELECT 1 FROM payment_records pr JOIN debt_details d ON d.id=pr.debt_detail_id WHERE d.period_id=? AND pr.status<>'ditolak' LIMIT 1", [$id]))
        throw new HttpError(409, 'Sudah ada pembayaran. Tolak/selesaikan pembayaran terlebih dahulu.');
      Db::exec("UPDATE debt_periods SET status='dibatalkan' WHERE id=?", [$id]);
      Db::exec("UPDATE settlements SET status='dibatalkan' WHERE period_id=?", [$id]);
      Audit::log('period.cancel', 'period', $id, ['from' => $per['status']]);
      Realtime::emit('period', ['id' => $id], array_column(Db::all('SELECT user_id FROM debt_summaries WHERE period_id=?', [$id]), 'user_id'));
    });
    return self::view($id, $u);
  }
}
