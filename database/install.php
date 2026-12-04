<?php
// Installer CLI:  php database/install.php [--admin-user=admin] [--admin-pass=...] [--demo] [--reset]
require __DIR__ . '/../core/bootstrap.php';
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Jalankan dari CLI'); }
$o = []; foreach (array_slice($argv, 1) as $a) { if (preg_match('/^--([a-z-]+)(?:=(.*))?$/', $a, $m)) $o[$m[1]] = $m[2] ?? true; }
$c = cfg('db');
$pdo = new PDO("mysql:host={$c['host']};charset=utf8mb4", $c['user'], $c['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if (isset($o['reset'])) $pdo->exec("DROP DATABASE IF EXISTS `{$c['name']}`");
$pdo->exec("CREATE DATABASE IF NOT EXISTS `{$c['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec("USE `{$c['name']}`");
$sql = preg_replace('/^\s*--.*$/m', '', file_get_contents(__DIR__ . '/schema.sql'));
$sql = preg_replace('/\s--[^\n]*/', '', $sql);
foreach (array_filter(array_map('trim', explode(";\n", $sql))) as $st) $pdo->exec($st);
echo "Skema siap di database `{$c['name']}`\n";
if (!(int)Db::val('SELECT COUNT(*) FROM users')) {
  $user = $o['admin-user'] ?? 'admin'; $pass = is_string($o['admin-pass'] ?? null) ? $o['admin-pass'] : (isset($o['demo']) ? 'admin12345' /* hanya mode demo/uji */ : bin2hex(random_bytes(6)));
  Db::exec("INSERT INTO users(name,username,pass_hash,role) VALUES('Super Admin',?,?,'super_admin')", [$user, password_hash($pass, PASSWORD_DEFAULT)]);
  echo "Super Admin dibuat: username=$user" . (is_string($o['admin-pass'] ?? null) || isset($o['demo']) ? '' : " password=$pass (catat, hanya tampil sekali)") . "\n";
}
if (isset($o['demo'])) require __DIR__ . '/demo.php';
