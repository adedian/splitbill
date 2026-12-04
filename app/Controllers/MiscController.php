<?php
/** Notifikasi, realtime polling, log aktivitas, pengaturan, file privat. */
final class MiscController {
  static function notifications(array $p, array $in): array {
    $u = Auth::need();
    return Db::all('SELECT id,type,title,body,link,read_at,created_at FROM notifications WHERE user_id=? ORDER BY id DESC LIMIT 60', [$u['id']]);
  }
  static function readNotif(array $p, array $in): array {
    $u = Auth::need();
    if (isset($p['id'])) Db::exec('UPDATE notifications SET read_at=NOW() WHERE id=? AND user_id=? AND read_at IS NULL', [$p['id'], $u['id']]);
    else Db::exec('UPDATE notifications SET read_at=NOW() WHERE user_id=? AND read_at IS NULL', [$u['id']]);
    return ['ok' => true];
  }
  static function events(array $p, array $in): array {
    $u = Auth::need(); $since = (int)($_GET['since'] ?? 0); $ev = Realtime::since((int)$u['id'], $since, 100);
    foreach ($ev as &$e) { $e['id'] = (int)$e['id']; $e['payload'] = json_decode($e['payload'] ?? '{}', true); }
    return ['events' => $ev, 'last' => $ev ? end($ev)['id'] : max($since, Realtime::lastId((int)$u['id']))];
  }
  static function activity(array $p, array $in): array {
    Auth::needAdmin();
    return Db::all('SELECT l.id,l.user_id,u.name user_name,l.action,l.entity,l.entity_id,l.detail,l.ip,l.created_at FROM activity_logs l LEFT JOIN users u ON u.id=l.user_id ORDER BY l.id DESC LIMIT 150');
  }
  static function settings(array $p, array $in): array {
    Auth::need(); $o = []; foreach (Db::all('SELECT skey,svalue FROM application_settings') as $r) $o[$r['skey']] = $r['svalue']; return $o;
  }
  static function saveSettings(array $p, array $in): array {
    Auth::needAdmin();
    $n = trim((string)($in['app_name'] ?? '')); if ($n === '' || mb_strlen($n) > 40) throw new ValidationError('Nama aplikasi 1-40 huruf', ['app_name' => 'salah']);
    $m = $in['default_mode'] ?? 'excel'; if (!in_array($m, ['excel', 'minimal'], true)) throw new ValidationError('Mode tidak valid', ['default_mode' => 'salah']);
    Db::exec("REPLACE INTO application_settings(skey,svalue) VALUES('app_name',?),('default_mode',?)", [$n, $m]);
    Audit::log('settings.save', 'settings', null, ['app_name' => $n, 'default_mode' => $m]);
    return self::settings([], []);
  }
  /** Sajikan file privat dengan pemeriksaan akses. */
  static function file(array $p, array $in): never {
    $u = Auth::need(); $kind = $p['kind']; $name = $p['name'];
    if (!in_array($kind, ['avatars', 'receipts', 'proofs'], true) || !preg_match('/^[a-f0-9]{32}\.(jpg|png|webp|pdf)$/', $name)) throw new HttpError(404, 'File tidak ada');
    if ($kind === 'receipts') { $t = Db::val('SELECT id FROM transactions WHERE receipt_img=?', [$name]); if (!$t || !TrxController::canSee($u, (int)$t)) throw new HttpError(404, 'File tidak ada'); }
    if ($kind === 'proofs' && !Auth::isAdmin($u) && !Db::val('SELECT 1 FROM payment_records WHERE proof_img=? AND (payer_id=? OR receiver_id=?)', [$name, $u['id'], $u['id']])) throw new HttpError(404, 'File tidak ada');
    $f = ROOT . "/storage/uploads/$kind/$name"; if (!is_file($f)) throw new HttpError(404, 'File tidak ada');
    header('Content-Type: ' . (new finfo(FILEINFO_MIME_TYPE))->file($f)); header('Content-Length: ' . filesize($f));
    header('Cache-Control: private, max-age=86400'); header('X-Content-Type-Options: nosniff'); header("Content-Security-Policy: default-src 'none'; img-src 'self'");
    readfile($f); exit;
  }
}
