<?php
declare(strict_types=1);
define('ROOT', dirname(__DIR__));
$GLOBALS['cfg'] = require ROOT . '/config/config.php';
if (is_file(ROOT . '/config/local.php')) $GLOBALS['cfg'] = array_replace_recursive($GLOBALS['cfg'], require ROOT . '/config/local.php');
date_default_timezone_set($GLOBALS['cfg']['app']['tz']);
mb_internal_encoding('UTF-8');
spl_autoload_register(function (string $c) {
  foreach (['core', 'app/Controllers', 'app/Services'] as $d) {
    $f = ROOT . "/$d/$c.php";
    if (is_file($f)) { require $f; return; }
  }
});
function cfg(string $path, $default = null) {
  $v = $GLOBALS['cfg'];
  foreach (explode('.', $path) as $k) { if (!is_array($v) || !array_key_exists($k, $v)) return $default; $v = $v[$k]; }
  return $v;
}
