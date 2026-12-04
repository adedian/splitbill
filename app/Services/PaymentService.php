<?php
final class PaymentService {
  const METHODS = ['transfer', 'tunai', 'ewallet', 'lainnya'];

  static function recalc(int $detailId): void {
    $d = Db::one('SELECT * FROM debt_details WHERE id=?', [$detailId]);
    $paid = (string)Db::val("SELECT COALESCE(SUM(amount),0) FROM payment_records WHERE debt_detail_id=? AND status='dikonfirmasi'", [$detailId]);
    $pend = (int)Db::val("SELECT COUNT(*) FROM payment_records WHERE debt_detail_id=? AND status='menunggu'", [$detailId]);
    $last = Db::val('SELECT status FROM payment_records WHERE debt_detail_id=? ORDER BY id DESC LIMIT 1', [$detailId]);
    $st = bccomp($paid, (string)$d['amount_rounded'], 0) >= 0 ? 'lunas' : (bccomp($paid, '0', 0) > 0 ? 'dibayar_sebagian' : ($pend > 0 ? 'menunggu_konfirmasi' : ($last === 'ditolak' ? 'ditolak' : 'belum_dibayar')));
    Db::exec('UPDATE debt_details SET paid=?,status=? WHERE id=?', [$paid, $st, $detailId]);
    PeriodService::sync((int)$d['period_id']);
  }

  static function create(array $u, array $in, ?string $idem): array {
    $id = (int)($in['debt_detail_id'] ?? 0);
    $amt = Money::num($in['amount'] ?? null, 'amount', 0);
    if (bccomp($amt, '0', 0) <= 0) throw new ValidationError('Nominal harus lebih dari 0', ['amount' => 'harus > 0']);
    $m = $in['method'] ?? 'transfer'; if (!in_array($m, self::METHODS, true)) throw new ValidationError('Metode tidak valid', ['method' => 'salah']);
    $dt = DateTime::createFromFormat('Y-m-d', (string)($in['paid_at'] ?? date('Y-m-d'))); if (!$dt) throw new ValidationError('Tanggal tidak valid', ['paid_at' => 'salah']);
    $note = mb_substr(trim((string)($in['note'] ?? '')), 0, 255) ?: null;
    $proof = Http::image('proof', 'proofs', true);
    try {
      return Db::tx(function () use ($u, $id, $amt, $m, $dt, $note, $proof, $idem) {
        $d = Db::one('SELECT d.*,p.status pstatus,p.name pname FROM debt_details d JOIN debt_periods p ON p.id=d.period_id WHERE d.id=? FOR UPDATE', [$id]);
        if (!$d) throw new HttpError(404, 'Kewajiban tidak ditemukan');
        if (!Auth::isAdmin($u) && (int)$d['from_user'] !== (int)$u['id']) throw new HttpError(403, 'Hanya pihak yang berhutang (atau admin) yang dapat mencatat pembayaran');
        if (!in_array($d['pstatus'], ['menunggu_penyelesaian', 'sebagian_selesai'], true)) throw new HttpError(409, 'Totalan tidak aktif');
        if ($idem && ($x = Db::one('SELECT id FROM payment_records WHERE idem_key=?', [$idem]))) return ['id' => (int)$x['id'], 'duplicate' => true];
        $pend = (string)Db::val("SELECT COALESCE(SUM(amount),0) FROM payment_records WHERE debt_detail_id=? AND status='menunggu'", [$id]);
        $room = bcsub(bcsub((string)$d['amount_rounded'], (string)$d['paid'], 0), $pend, 0);
        if (bccomp($amt, $room, 0) > 0) throw new ValidationError('Nominal melebihi sisa kewajiban (sisa Rp' . number_format((int)$room, 0, ',', '.') . ', termasuk yang menunggu konfirmasi)', ['amount' => 'melebihi sisa']);
        $pid = Db::insert('INSERT INTO payment_records(debt_detail_id,payer_id,receiver_id,amount,method,paid_at,proof_img,note,idem_key) VALUES(?,?,?,?,?,?,?,?,?)',
          [$id, $d['from_user'], $d['to_user'], $amt, $m, $dt->format('Y-m-d'), $proof, $note, $idem]);
        self::recalc($id);
        Audit::log('payment.create', 'payment', $pid, ['detail' => $id, 'amount' => $amt]);
        Notify::push((int)$d['to_user'], 'payment', 'Pembayaran perlu konfirmasi', 'Rp' . number_format((int)$amt, 0, ',', '.') . ' dari ' . ($u['name']) . ' · ' . $d['pname'], '#/pay');
        Realtime::emit('payment', ['id' => $pid, 'period' => (int)$d['period_id']], [(int)$d['from_user'], (int)$d['to_user']]);
        return ['id' => $pid];
      });
    } catch (Throwable $e) { if ($proof) @unlink(ROOT . '/storage/uploads/proofs/' . $proof); throw $e; }
  }

  static function decide(array $u, int $pid, string $decision, ?string $note): void {
    if (!in_array($decision, ['terima', 'tolak'], true)) throw new ValidationError('Keputusan tidak valid', ['decision' => 'salah']);
    Db::tx(function () use ($u, $pid, $decision, $note) {
      $r = Db::one('SELECT pr.*,d.period_id FROM payment_records pr JOIN debt_details d ON d.id=pr.debt_detail_id WHERE pr.id=? FOR UPDATE', [$pid]);
      if (!$r) throw new HttpError(404, 'Pembayaran tidak ditemukan');
      if (!Auth::isAdmin($u) && (int)$r['receiver_id'] !== (int)$u['id']) throw new HttpError(403, 'Hanya penerima (atau admin) yang dapat mengonfirmasi');
      if ($r['status'] !== 'menunggu') throw new HttpError(409, 'Pembayaran sudah diputuskan');
      Db::exec('UPDATE payment_records SET status=? WHERE id=?', [$decision === 'terima' ? 'dikonfirmasi' : 'ditolak', $pid]);
      Db::exec('INSERT INTO payment_confirmations(payment_id,by_user,decision,note) VALUES(?,?,?,?)', [$pid, $u['id'], $decision, $note ? mb_substr($note, 0, 255) : null]);
      self::recalc((int)$r['debt_detail_id']);
      Audit::log('payment.' . $decision, 'payment', $pid, ['amount' => $r['amount']]);
      Notify::push((int)$r['payer_id'], 'payment', $decision === 'terima' ? 'Pembayaran dikonfirmasi' : 'Pembayaran ditolak', 'Rp' . number_format((int)$r['amount'], 0, ',', '.') . ($note ? ' · ' . $note : ''), '#/pay');
      Realtime::emit('payment', ['id' => $pid, 'period' => (int)$r['period_id']], [(int)$r['payer_id'], (int)$r['receiver_id']]);
    });
  }
}
