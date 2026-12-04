<?php
final class Installer {
  /** Jalankan database/schema.sql pada koneksi PDO (database harus sudah ada). */
  static function schema(PDO $pdo): void {
    $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents(ROOT . '/database/schema.sql'));
    $sql = preg_replace('/\s--[^\n]*/', '', $sql);
    foreach (array_filter(array_map('trim', explode(";\n", $sql))) as $st) $pdo->exec($st);
  }
  static function checks(): array {
    $c = ['PHP >= 8.1' => version_compare(PHP_VERSION, '8.1', '>=')];
    foreach (['pdo_mysql', 'bcmath', 'fileinfo', 'mbstring', 'json', 'session'] as $e) $c["ext $e"] = extension_loaded($e);
    return $c;
  }
}
