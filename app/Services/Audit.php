<?php
final class Audit {
  static function log(string $action, ?string $entity = null, ?int $id = null, array $detail = []): void {
    $u = Auth::user();
    Db::exec('INSERT INTO activity_logs(user_id,action,entity,entity_id,detail,ip) VALUES(?,?,?,?,?,?)',
      [$u['id'] ?? null, $action, $entity, $id, $detail ? json_encode($detail, JSON_UNESCAPED_UNICODE) : null, $_SERVER['REMOTE_ADDR'] ?? null]);
  }
}
