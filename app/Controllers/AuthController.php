<?php
final class AuthController {
  static function pub(array $u): array { return ['id' => (int)$u['id'], 'name' => $u['name'], 'username' => $u['username'], 'email' => $u['email'], 'role' => $u['role'], 'avatar' => $u['avatar']]; }
  static function me(array $p, array $in): array {
    $u = Auth::user();
    return ['user' => $u ? self::pub($u) : null, 'csrf' => Auth::csrf(), 'realtime' => cfg('realtime', 'sse'), 'poll_ms' => (int)cfg('poll_ms', 8000), 'last_event' => $u ? Realtime::lastId((int)$u['id']) : 0,
      'unread' => $u ? (int)Db::val('SELECT COUNT(*) FROM notifications WHERE user_id=? AND read_at IS NULL', [$u['id']]) : 0,
      'app_name' => self::appName()];
  }
  // Nama lama "Split Bill" (tersimpan di instalasi lama) otomatis tampil sebagai "SplitBill".
  static function appName(): string {
    $n = (string)Db::val("SELECT svalue FROM application_settings WHERE skey='app_name'");
    return ($n === '' || strcasecmp($n, 'Split Bill') === 0) ? 'SplitBill' : $n;
  }
  static function login(array $p, array $in): array {
    $name = mb_strtolower(trim((string)($in['username'] ?? ''))); $pass = (string)($in['password'] ?? '');
    $u = Db::one('SELECT * FROM users WHERE username=? OR email=?', [$name, $name]);
    $hash = $u['pass_hash'] ?? '$2y$10$abcdefghijklmnopqrstuuWZ3Z0o3fS4b0k1b1P8r4mYw1qk9m1e2';
    if ($u && $u['locked_until'] && strtotime($u['locked_until']) > time()) throw new HttpError(429, 'Akun terkunci sementara. Coba lagi beberapa menit.');
    $ok = password_verify($pass, $hash);
    if (!$u || !$ok || !$u['is_active']) {
      if ($u) Db::exec('UPDATE users SET failed_logins=failed_logins+1,locked_until=IF(failed_logins+1>=5,DATE_ADD(NOW(),INTERVAL 10 MINUTE),locked_until) WHERE id=?', [$u['id']]);
      throw new HttpError(401, 'Username atau password salah');
    }
    Db::exec('UPDATE users SET failed_logins=0,locked_until=NULL WHERE id=?', [$u['id']]);
    if (password_needs_rehash($u['pass_hash'], PASSWORD_DEFAULT)) Db::exec('UPDATE users SET pass_hash=? WHERE id=?', [password_hash($pass, PASSWORD_DEFAULT), $u['id']]);
    Auth::login($u); Audit::log('auth.login', 'user', (int)$u['id']);
    return self::me([], []);
  }
  static function logout(array $p, array $in): array { Auth::logout(); return ['ok' => true]; }
}
