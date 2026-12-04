<?php
// Backup DB ke storage/backups/*.sql (tanpa mysqldump):  php tools/backup.php   — jadwalkan via Task Scheduler/cron.
require __DIR__ . '/../core/bootstrap.php';
$dir = ROOT . '/storage/backups'; @mkdir($dir, 0775, true);
$f = $dir . '/' . cfg('db.name') . '_' . date('Ymd_His') . '.sql'; $h = fopen($f, 'w');
fwrite($h, "SET FOREIGN_KEY_CHECKS=0;\nSET NAMES utf8mb4;\n");
foreach (Db::all('SHOW FULL TABLES WHERE Table_type="BASE TABLE"') as $t) {
  $n = array_values($t)[0]; $c = Db::one("SHOW CREATE TABLE `$n`");
  fwrite($h, "DROP TABLE IF EXISTS `$n`;\n" . array_values($c)[1] . ";\n");
  $st = Db::pdo()->query("SELECT * FROM `$n`");
  while ($r = $st->fetch(PDO::FETCH_NUM)) fwrite($h, "INSERT INTO `$n` VALUES(" . implode(',', array_map(fn($v) => $v === null ? 'NULL' : Db::pdo()->quote((string)$v), $r)) . ");\n");
}
fwrite($h, "SET FOREIGN_KEY_CHECKS=1;\n"); fclose($h);
foreach (glob($dir . '/*.sql') as $old) if (filemtime($old) < time() - 30 * 86400) unlink($old);
echo "Backup: $f\nUploads (storage/uploads) perlu disalin terpisah.\n";
