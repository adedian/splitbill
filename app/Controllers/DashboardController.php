<?php
final class DashboardController {
  static function get(array $p, array $in): array {
    $u = Auth::need(); $me = (int)$u['id']; $adm = Auth::isAdmin($u);
    $act = "pe.status IN('menunggu_penyelesaian','sebagian_selesai')";
    $oweC = (int)Db::val("SELECT COALESCE(SUM(d.amount_rounded-d.paid),0) FROM debt_details d JOIN debt_periods pe ON pe.id=d.period_id WHERE d.from_user=? AND $act", [$me]);
    $recvC = (int)Db::val("SELECT COALESCE(SUM(d.amount_rounded-d.paid),0) FROM debt_details d JOIN debt_periods pe ON pe.id=d.period_id WHERE d.to_user=? AND $act", [$me]);
    $ids = array_column(Db::all("SELECT t.id FROM transactions t JOIN transaction_participants tp ON tp.trx_id=t.id AND tp.user_id=? WHERE t.status='final' AND t.deleted_at IS NULL AND NOT " . TrxController::LOCK_SQL, [$me]), 'id');
    $oweP = $recvP = 0;
    foreach (SettlementService::calc(PeriodService::loadTrx(array_map('intval', $ids)))['pairs'] as $pr) { if ($pr['from'] === $me) $oweP += $pr['rounded']; if ($pr['to'] === $me) $recvP += $pr['rounded']; }
    $vis = $adm ? '1' : 'EXISTS(SELECT 1 FROM transaction_participants tp WHERE tp.trx_id=t.id AND tp.user_id=' . $me . ')';
    $recent = Db::all("SELECT t.id,t.trx_date,t.place,t.status,t.capital_user_id,pa.total_paid FROM transactions t JOIN transaction_payments pa ON pa.trx_id=t.id WHERE t.deleted_at IS NULL AND t.status<>'void' AND $vis ORDER BY t.id DESC LIMIT 5");
    $activity = [];
    foreach (Db::all("SELECT t.id,t.place,t.created_at,t.created_by FROM transactions t WHERE t.deleted_at IS NULL AND $vis ORDER BY t.id DESC LIMIT 6") as $r) $activity[] = ['type' => 'trx', 'at' => $r['created_at'], 'user' => (int)$r['created_by'], 'text' => 'mencatat transaksi ' . $r['place'], 'link' => '#/trx/' . $r['id']];
    $pv = $adm ? '' : ' WHERE pr.payer_id=? OR pr.receiver_id=?';
    foreach (Db::all('SELECT pr.id,pr.payer_id,pr.receiver_id,pr.amount,pr.status,pr.created_at FROM payment_records pr' . $pv . ' ORDER BY pr.id DESC LIMIT 6', $adm ? [] : [$me, $me]) as $r) $activity[] = ['type' => 'pay', 'at' => $r['created_at'], 'user' => (int)$r['payer_id'], 'text' => 'membayar Rp' . number_format((int)$r['amount'], 0, ',', '.') . ' (' . $r['status'] . ')', 'link' => '#/pay'];
    usort($activity, fn($a, $b) => strcmp($b['at'], $a['at']));
    $periodW = $adm ? '1' : "(pe.created_by=$me OR EXISTS(SELECT 1 FROM debt_summaries s WHERE s.period_id=pe.id AND s.user_id=$me))";
    return [
      'owe' => $oweC + $oweP, 'receive' => $recvC + $recvP, 'owe_confirmed' => $oweC, 'receive_confirmed' => $recvC, 'owe_pending' => $oweP, 'receive_pending' => $recvP,
      'capital' => (float)Db::val("SELECT COALESCE(SUM(p.total_paid),0) FROM transactions t JOIN transaction_payments p ON p.trx_id=t.id WHERE t.capital_user_id=? AND t.status='final' AND t.deleted_at IS NULL", [$me]),
      'trx_count' => (int)Db::val("SELECT COUNT(*) FROM transactions t WHERE t.deleted_at IS NULL AND t.status<>'void' AND $vis"),
      'active_periods' => Db::all("SELECT pe.id,pe.name,pe.status,pe.date_from,pe.date_to FROM debt_periods pe WHERE $act AND $periodW ORDER BY pe.id DESC LIMIT 5"),
      'open_payments' => (int)Db::val("SELECT COUNT(*) FROM payment_records WHERE status='menunggu' AND (payer_id=? OR receiver_id=?)", [$me, $me]),
      'to_confirm' => (int)Db::val("SELECT COUNT(*) FROM payment_records WHERE status='menunggu' AND receiver_id=?", [$me]),
      'recent' => $recent, 'activity' => array_slice($activity, 0, 8),
      'notifications' => Db::all('SELECT id,type,title,body,link,read_at,created_at FROM notifications WHERE user_id=? ORDER BY id DESC LIMIT 5', [$me]),
    ];
  }
}
