<?php
final class Auth {
  private static ?array $u = null;
  static function start(): void {
    if (PHP_SAPI === 'cli') { $_SESSION ??= []; $_SESSION['csrf'] ??= 'cli'; return; }
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $days = (int)cfg('session_days', 14);
    ini_set('session.gc_maxlifetime', (string)($days * 86400));
    ini_set('session.use_strict_mode', '1');
    @mkdir(ROOT . '/storage/sessions', 0775, true);
    session_save_path(ROOT . '/storage/sessions');
    session_name('SBSESS');
    session_set_cookie_params(['lifetime' => $days * 86400, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
    session_start();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
  }
  static function csrf(): string { return $_SESSION['csrf'] ?? ''; }
  static function checkCsrf(): void {
    $h = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!hash_equals(self::csrf(), (string)$h)) throw new HttpError(403, 'Sesi kedaluwarsa, muat ulang halaman', ['csrf' => true]);
  }
  static function user(): ?array {
    if (self::$u) return self::$u;
    $id = $_SESSION['uid'] ?? null; if (!$id) return null;
    if (PHP_SAPI === 'cli') return self::$u = Db::one('SELECT * FROM users WHERE id=? AND is_active=1', [$id]);
    $u = Db::one('SELECT u.* FROM users u JOIN user_sessions s ON s.user_id=u.id WHERE u.id=? AND u.is_active=1 AND s.token_hash=? AND s.revoked_at IS NULL AND s.expires_at>NOW()', [$id, hash('sha256', session_id())]);
    if (!$u) { unset($_SESSION['uid']); return null; }
    return self::$u = $u;
  }
  static function need(): array { $u = self::user(); if (!$u) throw new HttpError(401, 'Silakan masuk terlebih dahulu'); return $u; }
  static function isAdmin(array $u): bool { return in_array($u['role'], ['admin', 'super_admin'], true); }
  static function needAdmin(): array { $u = self::need(); if (!self::isAdmin($u)) throw new HttpError(403, 'Hanya admin'); return $u; }
  static function login(array $u): void {
    if (PHP_SAPI !== 'cli') session_regenerate_id(true);
    $_SESSION['uid'] = (int)$u['id'];
    self::$u = $u;
    if (PHP_SAPI !== 'cli') {
      Db::exec('INSERT INTO user_sessions(user_id,token_hash,ip,ua,expires_at) VALUES(?,?,?,?,DATE_ADD(NOW(),INTERVAL ? DAY))',
        [$u['id'], hash('sha256', session_id()), $_SERVER['REMOTE_ADDR'] ?? '', mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 250), (int)cfg('session_days', 14)]);
    }
  }
  static function logout(): void {
    if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
      Db::exec('UPDATE user_sessions SET revoked_at=NOW() WHERE token_hash=?', [hash('sha256', session_id())]);
      session_regenerate_id(true);
    }
    unset($_SESSION['uid']); self::$u = null;
  }
  /** Khusus tes CLI: bertindak sebagai user. */
  static function actAs(int $id): void { $_SESSION['uid'] = $id; self::$u = null; }
}
