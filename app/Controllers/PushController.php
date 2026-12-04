<?php
/** Langganan Web Push per perangkat. */
final class PushController {
  static function key(array $p, array $in): array { Auth::need(); return ['key' => WebPush::keys()['pub'], 'enabled' => Push::enabled()]; }

  static function subscribe(array $p, array $in): array {
    $u = Auth::need(); $ep = (string)($in['endpoint'] ?? ''); $k = $in['keys'] ?? [];
    $p256 = (string)($k['p256dh'] ?? ''); $auth = (string)($k['auth'] ?? '');
    if (!Push::allowedEndpoint($ep)) throw new ValidationError('Layanan notifikasi browser ini tidak didukung', ['endpoint' => 'salah']);
    if (strlen(WebPush::unb64u($p256)) !== 65 || strlen(WebPush::unb64u($auth)) < 16 || strlen($p256) > 120 || strlen($auth) > 40) throw new ValidationError('Kunci langganan tidak valid', ['keys' => 'salah']);
    Db::exec('INSERT INTO push_subscriptions(user_id,endpoint_hash,endpoint,p256dh,auth,ua) VALUES(?,?,?,?,?,?)
      ON DUPLICATE KEY UPDATE user_id=VALUES(user_id), p256dh=VALUES(p256dh), auth=VALUES(auth), ua=VALUES(ua)',
      [$u['id'], hash('sha256', $ep), $ep, $p256, $auth, mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 200)]);
    return ['subscribed' => true, 'devices' => (int)Db::val('SELECT COUNT(*) FROM push_subscriptions WHERE user_id=?', [$u['id']])];
  }

  static function unsubscribe(array $p, array $in): array {
    $u = Auth::need(); $ep = (string)($in['endpoint'] ?? '');
    Db::exec('DELETE FROM push_subscriptions WHERE user_id=? AND endpoint_hash=?', [$u['id'], hash('sha256', $ep)]);
    return ['subscribed' => false];
  }

  /** Kirim notifikasi uji ke semua perangkat milik sendiri; kembalikan hasil per perangkat. */
  static function test(array $p, array $in): array {
    $u = Auth::need();
    if (!Push::enabled()) throw new HttpError(503, 'Notifikasi push tidak tersedia di server ini (butuh ekstensi openssl & curl)');
    ob_start();   // peringatan PHP dari hosting tidak boleh merusak JSON
    try {
      $r = Push::deliver([[(int)$u['id'], Push::payload('Notifikasi aktif 🎉', 'Halo ' . explode(' ', $u['name'])[0] . ', notifikasi Split Bill sudah berfungsi di perangkat ini.', '#/notif')]]);
    } catch (Throwable $e) {
      error_log('Push test: ' . $e->getMessage());
      throw new HttpError(500, 'Gagal mengirim: ' . $e->getMessage());
    } finally { ob_end_clean(); }
    if (!$r) throw new HttpError(404, 'Belum ada perangkat yang berlangganan. Aktifkan notifikasi dulu.');
    return ['sent' => count(array_filter($r, fn($x) => $x['status'] >= 200 && $x['status'] < 300)), 'devices' => count($r), 'status' => array_column($r, 'status'), 'errors' => array_values(array_unique(array_filter(WebPush::$errs)))];
  }
}
