<?php
final class PaymentController {
  static function overview(array $p, array $in): array {
    $u = Auth::need(); $me = (int)$u['id']; $all = Auth::isAdmin($u) && !empty($_GET['all']);
    $base = "SELECT d.id,d.period_id,pe.name period_name,d.from_user,d.to_user,d.amount_rounded,d.paid,d.status,
      (SELECT COALESCE(SUM(x.amount),0) FROM payment_records x WHERE x.debt_detail_id=d.id AND x.status='menunggu') pending
      FROM debt_details d JOIN debt_periods pe ON pe.id=d.period_id WHERE pe.status IN('menunggu_penyelesaian','sebagian_selesai') AND d.status<>'lunas'";
    $owe = Db::all($base . ($all ? '' : ' AND d.from_user=?') . ' ORDER BY d.id DESC', $all ? [] : [$me]);
    $recv = Db::all($base . ($all ? '' : ' AND d.to_user=?') . ' ORDER BY d.id DESC', $all ? [] : [$me]);
    $conf = Db::all("SELECT pr.id,pr.debt_detail_id,pr.payer_id,pr.receiver_id,pr.amount,pr.method,pr.paid_at,pr.note,pr.proof_img,pr.created_at,pe.name period_name FROM payment_records pr JOIN debt_details d ON d.id=pr.debt_detail_id JOIN debt_periods pe ON pe.id=d.period_id WHERE pr.status='menunggu'" . ($all ? '' : ' AND pr.receiver_id=?') . ' ORDER BY pr.id', $all ? [] : [$me]);
    $hist = Db::all('SELECT pr.id,pr.debt_detail_id,pr.payer_id,pr.receiver_id,pr.amount,pr.method,pr.paid_at,pr.note,pr.proof_img,pr.status,pr.created_at,pe.name period_name,pe.id period_id FROM payment_records pr JOIN debt_details d ON d.id=pr.debt_detail_id JOIN debt_periods pe ON pe.id=d.period_id' . ($all ? '' : ' WHERE pr.payer_id=? OR pr.receiver_id=?') . ' ORDER BY pr.id DESC LIMIT 100', $all ? [] : [$me, $me]);
    return ['owe' => $owe, 'receive' => $recv, 'to_confirm' => $conf, 'history' => $hist];
  }
  static function create(array $p, array $in): array {
    $u = Auth::need(); return PaymentService::create($u, $in, isset($_SERVER['HTTP_IDEMPOTENCY_KEY']) ? substr(preg_replace('/[^a-zA-Z0-9-]/', '', $_SERVER['HTTP_IDEMPOTENCY_KEY']), 0, 64) : null);
  }
  static function decide(array $p, array $in): array { PaymentService::decide(Auth::need(), (int)$p['id'], (string)($in['decision'] ?? ''), $in['note'] ?? null); return ['ok' => true]; }
}
