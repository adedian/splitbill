<?php
// Installer web (hosting tanpa CLI). Butuh config/local.php berisi kredensial DB + 'install_key'. HAPUS file ini setelah sukses.
declare(strict_types=1);
require __DIR__ . '/../core/bootstrap.php';
header('X-Robots-Tag: noindex'); header('Cache-Control: no-store');
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$page = function (string $body) use ($e) { echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Installer</title><style>body{font:16px system-ui;background:#4A4170;color:#F7E5D6;max-width:480px;margin:0 auto;padding:24px}input,button{width:100%;padding:12px;margin:6px 0 14px;border-radius:12px;border:0;font:inherit}button{background:#F2C58C;color:#3A2F55;font-weight:700}.ok{color:#8FD6B5}.bad{color:#F29E97}code{background:#3C3358;padding:2px 6px;border-radius:6px}</style>' . $body; exit; };
$lock = ROOT . '/storage/installed.lock';
if (is_file($lock)) $page('<h2>Sudah terinstal</h2><p>Hapus <code>public/install.php</code> dari server.</p>');
$key = cfg('install_key');
if (!$key) $page('<h2>Installer nonaktif</h2><p>Isi <code>install_key</code> di <code>config/local.php</code>.</p>');
$checks = Installer::checks(); $okAll = !in_array(false, $checks, true); $msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  try {
    if (!hash_equals((string)$key, (string)($_POST['key'] ?? ''))) throw new RuntimeException('Kunci instalasi salah');
    if (!$okAll) throw new RuntimeException('Persyaratan server belum terpenuhi');
    $un = strtolower(trim((string)($_POST['username'] ?? ''))); $pw = (string)($_POST['password'] ?? ''); $nm = trim((string)($_POST['name'] ?? '')) ?: 'Super Admin';
    if (!preg_match('/^[a-z0-9_.-]{3,30}$/', $un)) throw new RuntimeException('Username 3-30 karakter (huruf kecil/angka/._-)');
    if (strlen($pw) < 8) throw new RuntimeException('Password minimal 8 karakter');
    Installer::schema(Db::pdo());
    if ((int)Db::val('SELECT COUNT(*) FROM users') === 0) Db::exec("INSERT INTO users(name,username,pass_hash,role) VALUES(?,?,?,'super_admin')", [$nm, $un, password_hash($pw, PASSWORD_DEFAULT)]);
    else throw new RuntimeException('Database sudah berisi pengguna; installer dihentikan');
    @mkdir(dirname($lock), 0775, true); file_put_contents($lock, date('c'));
    $page('<h2 class="ok">Instalasi selesai</h2><p>Super Admin <b>' . $e($un) . '</b> dibuat. <b>Hapus <code>public/install.php</code> dari server sekarang</b>, lalu <a style="color:#F2C58C" href="./">buka aplikasi</a>.</p>');
  } catch (Throwable $ex) { $msg = '<p class="bad">' . $e($ex instanceof PDOException ? 'Koneksi/skema database gagal: periksa host, nama DB, user, password di config/local.php' : $ex->getMessage()) . '</p>'; }
}
$rows = ''; foreach ($checks as $k => $v) $rows .= '<div class="' . ($v ? 'ok' : 'bad') . '">' . ($v ? '✓ ' : '✗ ') . $e($k) . '</div>';
$page('<h2>Install Split Bill</h2>' . $rows . $msg . '<form method="post" autocomplete="off"><label>Kunci instalasi (dari config/local.php)<input name="key" type="password" required></label><label>Nama lengkap Super Admin<input name="name"></label><label>Username<input name="username" required></label><label>Password (min. 8)<input name="password" type="password" required></label><button ' . ($okAll ? '' : 'disabled') . '>Pasang</button></form>');
