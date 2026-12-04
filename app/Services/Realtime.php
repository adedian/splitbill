<?php
final class Realtime {
  static function adminIds(): array { return array_map('intval', array_column(Db::all("SELECT id FROM users WHERE role IN ('admin','super_admin') AND is_active=1"), 'id')); }
  /** Kirim event ke daftar user (+ semua admin). Kontrol akses = daftar penerima. */
  static function emit(string $type, array $payload, array $userIds, bool $withAdmins = true): void {
    $ids = array_unique(array_map('intval', $withAdmins ? array_merge($userIds, self::adminIds()) : $userIds));
    foreach ($ids as $id) Db::exec('INSERT INTO realtime_events(user_id,type,payload) VALUES(?,?,?)', [$id, $type, json_encode($payload)]);
  }
  static function since(int $uid, int $last, int $limit = 50): array {
    return Db::all('SELECT id,type,payload FROM realtime_events WHERE user_id=? AND id>? ORDER BY id LIMIT ' . (int)$limit, [$uid, $last]);
  }
  static function lastId(int $uid): int { return (int)Db::val('SELECT COALESCE(MAX(id),0) FROM realtime_events WHERE user_id=?', [$uid]); }
  static function gc(): void { Db::exec('DELETE FROM realtime_events WHERE created_at < DATE_SUB(NOW(), INTERVAL 2 DAY)'); Db::exec('DELETE FROM idempotency_keys WHERE created_at < DATE_SUB(NOW(), INTERVAL 2 DAY)'); }
}
