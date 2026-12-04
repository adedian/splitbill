<?php
final class ReportController {
  static function user(array $p, array $in): array {
    $u = Auth::need(); $uid = (int)($_GET['user_id'] ?? $u['id']);
    if ($uid !== (int)$u['id'] && !Auth::isAdmin($u)) throw new HttpError(403, 'Hanya admin yang dapat melihat laporan pengguna lain');
    $w = ["t.status='final'", 't.deleted_at IS NULL']; $a = [$uid];
    $from = $_GET['from'] ?? ''; $to = $_GET['to'] ?? '';
    if ($from !== '') { $w[] = 't.trx_date>=?'; $a[] = $from; } if ($to !== '') { $w[] = 't.trx_date<=?'; $a[] = $to; }
    $ids = array_map('intval', array_column(Db::all('SELECT t.id FROM transactions t JOIN transaction_participants tp ON tp.trx_id=t.id AND tp.user_id=? WHERE ' . implode(' AND ', $w), $a), 'id'));
    $trx = PeriodService::loadTrx($ids);
    $r = ReportService::user($uid, $trx, 'excel');
    $dw = ["t.status='draft'", 't.deleted_at IS NULL']; $da = [$uid];
    if ($from !== '') { $dw[] = 't.trx_date>=?'; $da[] = $from; } if ($to !== '') { $dw[] = 't.trx_date<=?'; $da[] = $to; }
    $r['drafts'] = (int)Db::val('SELECT COUNT(*) FROM transactions t JOIN transaction_participants tp ON tp.trx_id=t.id AND tp.user_id=? WHERE ' . implode(' AND ', $dw), $da);
    return $r;
  }
}
