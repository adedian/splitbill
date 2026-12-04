<?php
// Server-Sent Events: sinkronisasi realtime per pengguna (kontrol akses = events milik user_id sesi).
declare(strict_types=1);
require __DIR__ . '/../core/bootstrap.php';
Auth::start(); $u = Auth::user();
if (!$u) { http_response_code(401); exit; }
session_write_close();
$uid = (int)$u['id'];
$last = isset($_SERVER['HTTP_LAST_EVENT_ID']) ? (int)$_SERVER['HTTP_LAST_EVENT_ID'] : (int)($_GET['since'] ?? 0);
if ($last <= 0) $last = Realtime::lastId($uid);
header('Content-Type: text/event-stream'); header('Cache-Control: no-cache'); header('X-Accel-Buffering: no');
while (ob_get_level()) ob_end_flush();
ignore_user_abort(false); set_time_limit(40);
echo "retry: 2000\n\n"; flush();
$end = time() + 25;
while (time() < $end && !connection_aborted()) {
  $rows = Realtime::since($uid, $last, 50);
  foreach ($rows as $r) { $last = (int)$r['id']; echo 'id: ' . $last . "\nevent: msg\ndata: " . json_encode(['type' => $r['type'], 'payload' => json_decode($r['payload'] ?? '{}', true)]) . "\n\n"; }
  if (!$rows) echo ": ping\n\n";
  flush(); sleep(1);
}
