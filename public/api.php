<?php
declare(strict_types=1);
require __DIR__ . '/../core/bootstrap.php';
$debug = cfg('app.debug');
set_exception_handler(function (Throwable $e) use ($debug) {
  if ($e instanceof HttpError) Http::json(['ok' => false, 'error' => $e->getMessage()] + $e->extra, $e->status);
  error_log($e);
  Http::json(['ok' => false, 'error' => $debug ? $e->getMessage() : 'Terjadi kesalahan server'], 500);
});
header('X-Content-Type-Options: nosniff'); header('X-Frame-Options: DENY'); header('Referrer-Policy: same-origin');

$routes = [
  'GET me' => 'AuthController@me', 'POST login' => 'AuthController@login', 'POST logout' => 'AuthController@logout',
  'GET users' => 'UserController@list', 'POST users' => 'UserController@create', 'POST users/:id' => 'UserController@update', 'GET users/:id/history' => 'UserController@history',
  'GET transactions' => 'TrxController@list', 'POST transactions' => 'TrxController@save', 'GET transactions/:id' => 'TrxController@show',
  'POST transactions/:id' => 'TrxController@save', 'POST transactions/:id/void' => 'TrxController@void',
  'GET report' => 'ReportController@user',
  'GET periods' => 'PeriodController@list', 'GET periods/candidates' => 'PeriodController@candidates', 'POST periods' => 'PeriodController@save',
  'GET periods/:id' => 'PeriodController@show', 'POST periods/:id' => 'PeriodController@save', 'POST periods/:id/confirm' => 'PeriodController@confirm', 'POST periods/:id/cancel' => 'PeriodController@cancel',
  'GET pay' => 'PaymentController@overview', 'POST pay' => 'PaymentController@create', 'POST pay/:id/decide' => 'PaymentController@decide',
  'GET dashboard' => 'DashboardController@get',
  'GET notifications' => 'MiscController@notifications', 'POST notifications/read' => 'MiscController@readNotif', 'POST notifications/:id/read' => 'MiscController@readNotif',
  'GET events' => 'MiscController@events', 'GET activity' => 'MiscController@activity', 'GET settings' => 'MiscController@settings', 'POST settings' => 'MiscController@saveSettings',
  'GET file/:kind/:name' => 'MiscController@file',
  'GET push/key' => 'PushController@key', 'POST push/subscribe' => 'PushController@subscribe', 'POST push/unsubscribe' => 'PushController@unsubscribe', 'POST push/test' => 'PushController@test',
];
$method = $_SERVER['REQUEST_METHOD']; $path = trim((string)($_GET['r'] ?? ''), '/');
$handler = null; $params = [];
foreach ($routes as $k => $h) {
  [$m, $pat] = explode(' ', $k, 2);
  if ($m !== $method) continue;
  $re = '#^' . preg_replace(['#:id#', '#:kind#', '#:name#'], ['(?P<id>\d+)', '(?P<kind>[a-z]+)', '(?P<name>[A-Za-z0-9._-]+)'], $pat) . '$#';
  if (preg_match($re, $path, $mm)) { $handler = $h; $params = array_filter($mm, 'is_string', ARRAY_FILTER_USE_KEY); break; }
}
if (!$handler) Http::json(['ok' => false, 'error' => 'Endpoint tidak ditemukan'], 404);
Auth::start();
if ($method !== 'GET') Auth::checkCsrf();
[$cls, $fn] = explode('@', $handler);

// Idempotency untuk mutasi penting (header Idempotency-Key)
$ik = null; $uid = (int)($_SESSION['uid'] ?? 0);
if ($method === 'POST' && !empty($_SERVER['HTTP_IDEMPOTENCY_KEY']) && $uid && !in_array($path, ['login', 'logout'], true)) {
  $ik = substr(preg_replace('/[^a-zA-Z0-9-]/', '', $_SERVER['HTTP_IDEMPOTENCY_KEY']), 0, 64);
  try { Db::exec('INSERT INTO idempotency_keys(ikey,user_id) VALUES(?,?)', [$ik, $uid]); }
  catch (PDOException $e) {
    $r = Db::one('SELECT status_code,response FROM idempotency_keys WHERE ikey=? AND user_id=?', [$ik, $uid]);
    if ($r && $r['response'] !== null) { http_response_code((int)$r['status_code']); header('Content-Type: application/json; charset=utf-8'); header('X-Idempotent-Replay: 1'); echo $r['response']; exit; }
    Http::json(['ok' => false, 'error' => 'Permintaan yang sama sedang diproses'], 409);
  }
}
try {
  $data = $cls::$fn($params, Http::input());
} catch (Throwable $e) {
  if ($ik) Db::exec('DELETE FROM idempotency_keys WHERE ikey=? AND user_id=?', [$ik, $uid]);
  throw $e;
}
$body = json_encode(['ok' => true, 'data' => $data], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
if ($ik) Db::exec('UPDATE idempotency_keys SET status_code=200,response=? WHERE ikey=? AND user_id=?', [$body, $ik, $uid]);
if (random_int(1, 100) === 1) Realtime::gc();
http_response_code(200); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); echo $body;
