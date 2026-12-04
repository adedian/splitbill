<?php
final class UserController {
  static function list(array $p, array $in): array {
    $u = Auth::need(); $adm = Auth::isAdmin($u);
    $rows = Db::all('SELECT id,name,username,avatar,role,is_active' . ($adm ? ',email,created_at' : '') . ' FROM users ORDER BY is_active DESC,name');
    foreach ($rows as &$r) { $r['id'] = (int)$r['id']; $r['is_active'] = (bool)$r['is_active']; }
    return $rows;
  }
  private static function fields(array $in, ?array $cur, array $actor): array {
    $name = trim((string)($in['name'] ?? $cur['name'] ?? '')); if ($name === '' || mb_strlen($name) > 100) throw new ValidationError('Nama lengkap wajib', ['name' => 'wajib']);
    $un = mb_strtolower(trim((string)($in['username'] ?? $cur['username'] ?? '')));
    if (!preg_match('/^[a-z0-9_.-]{3,30}$/', $un)) throw new ValidationError('Username 3-30 karakter (huruf kecil, angka, . _ -)', ['username' => 'format']);
    $em = trim((string)($in['email'] ?? $cur['email'] ?? '')) ?: null;
    if ($em !== null && !filter_var($em, FILTER_VALIDATE_EMAIL)) throw new ValidationError('Email tidak valid', ['email' => 'format']);
    if (Db::val('SELECT 1 FROM users WHERE username=? AND id<>?', [$un, $cur['id'] ?? 0])) throw new ValidationError('Username sudah dipakai', ['username' => 'dipakai']);
    if ($em && Db::val('SELECT 1 FROM users WHERE email=? AND id<>?', [$em, $cur['id'] ?? 0])) throw new ValidationError('Email sudah dipakai', ['email' => 'dipakai']);
    return [$name, $un, $em];
  }
  private static function checkPass(string $pw): void { if (strlen($pw) < 8) throw new ValidationError('Password minimal 8 karakter', ['password' => 'pendek']); }

  static function create(array $p, array $in): array {
    $a = Auth::needAdmin(); [$name, $un, $em] = self::fields($in, null, $a);
    $role = $in['role'] ?? 'anggota'; if (!in_array($role, ['anggota', 'admin', 'super_admin'], true)) throw new ValidationError('Role tidak valid', ['role' => 'salah']);
    if ($role === 'super_admin' && $a['role'] !== 'super_admin') throw new HttpError(403, 'Hanya Super Admin yang dapat membuat Super Admin');
    $pw = (string)($in['password'] ?? ''); self::checkPass($pw);
    $av = Http::image('avatar', 'avatars');
    $id = Db::insert('INSERT INTO users(name,username,email,pass_hash,role,avatar) VALUES(?,?,?,?,?,?)', [$name, $un, $em, password_hash($pw, PASSWORD_DEFAULT), $role, $av]);
    Audit::log('user.create', 'user', $id, ['username' => $un, 'role' => $role]);
    Realtime::emit('user', ['id' => $id], array_column(Db::all('SELECT id FROM users WHERE is_active=1'), 'id'), false);
    return ['id' => $id];
  }

  static function update(array $p, array $in): array {
    $a = Auth::need(); $id = (int)$p['id']; $self = $id === (int)$a['id'];
    if (!$self && !Auth::isAdmin($a)) throw new HttpError(403, 'Tidak diizinkan');
    $cur = Db::one('SELECT * FROM users WHERE id=?', [$id]); if (!$cur) throw new HttpError(404, 'Pengguna tidak ditemukan');
    if (!$self && $cur['role'] === 'super_admin' && $a['role'] !== 'super_admin') throw new HttpError(403, 'Super Admin hanya dapat diubah Super Admin');
    [$name, $un, $em] = self::fields($in, $cur, $a);
    $role = $cur['role']; $act = (int)$cur['is_active'];
    if (!$self && Auth::isAdmin($a)) {
      if (isset($in['role']) && $in['role'] !== $cur['role']) {
        if (!in_array($in['role'], ['anggota', 'admin', 'super_admin'], true)) throw new ValidationError('Role tidak valid', ['role' => 'salah']);
        if (($in['role'] === 'super_admin' || $cur['role'] === 'super_admin') && $a['role'] !== 'super_admin') throw new HttpError(403, 'Hanya Super Admin');
        $role = $in['role'];
      }
      if (isset($in['is_active'])) $act = $in['is_active'] ? 1 : 0;
    }
    if ($cur['role'] === 'super_admin' && ($role !== 'super_admin' || !$act) && (int)Db::val("SELECT COUNT(*) FROM users WHERE role='super_admin' AND is_active=1 AND id<>?", [$id]) === 0)
      throw new HttpError(409, 'Harus ada minimal satu Super Admin aktif');
    $hash = $cur['pass_hash'];
    if (!empty($in['password'])) {
      self::checkPass((string)$in['password']);
      if ($self && !password_verify((string)($in['current_password'] ?? ''), $cur['pass_hash'])) throw new ValidationError('Password saat ini salah', ['current_password' => 'salah']);
      $hash = password_hash((string)$in['password'], PASSWORD_DEFAULT);
    }
    $av = Http::image('avatar', 'avatars') ?: $cur['avatar'];
    Db::exec('UPDATE users SET name=?,username=?,email=?,role=?,is_active=?,pass_hash=?,avatar=? WHERE id=?', [$name, $un, $em, $role, $act, $hash, $av, $id]);
    if (!$act) Db::exec('UPDATE user_sessions SET revoked_at=NOW() WHERE user_id=? AND revoked_at IS NULL', [$id]);
    Audit::log('user.update', 'user', $id, ['active' => $act, 'role' => $role]);
    Realtime::emit('user', ['id' => $id], [$id], true);
    return ['id' => $id];
  }

  static function history(array $p, array $in): array {
    $a = Auth::need(); $id = (int)$p['id'];
    if ($id !== (int)$a['id'] && !Auth::isAdmin($a)) throw new HttpError(403, 'Tidak diizinkan');
    return [
      'trx' => Db::all("SELECT t.id,t.trx_date,t.place,t.status,t.capital_user_id,pa.total_paid FROM transactions t JOIN transaction_participants tp ON tp.trx_id=t.id AND tp.user_id=? JOIN transaction_payments pa ON pa.trx_id=t.id WHERE t.deleted_at IS NULL ORDER BY t.trx_date DESC,t.id DESC LIMIT 20", [$id]),
      'payments' => Db::all('SELECT id,debt_detail_id,payer_id,receiver_id,amount,status,paid_at,method FROM payment_records WHERE payer_id=? OR receiver_id=? ORDER BY id DESC LIMIT 20', [$id, $id]),
    ];
  }
}
