<?php
/** Lapisan aplikasi untuk Web Push: antrian kirim (setelah respons), pembersihan langganan mati. */
final class Push {
  private static array $q = []; private static bool $hooked = false;

  static function enabled(): bool { return cfg('push.enabled', true) !== false && extension_loaded('openssl') && extension_loaded('curl'); }

  /** Endpoint hanya dari layanan push browser resmi (cegah SSRF lewat endpoint buatan). */
  static function allowedEndpoint(string $ep): bool {
    if (strlen($ep) > 700) return false;
    $p = parse_url($ep);
    if (!$p || ($p['scheme'] ?? '') !== 'https' || empty($p['host']) || isset($p['port']) || isset($p['user'])) return false;
    return (bool)preg_match('/(^|\.)(googleapis\.com|push\.services\.mozilla\.com|push\.apple\.com|notify\.windows\.com)$/i', $p['host']);
  }

  static function payload(string $title, ?string $body, ?string $link): string {
    return json_encode(['title' => $title, 'body' => $body ?? '', 'url' => './' . ltrim((string)$link, '/')], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  }

  /** Antrikan push; dikirim di akhir request supaya tidak memperlambat/mengganggu transaksi. */
  static function queue(int $uid, string $title, ?string $body, ?string $link): void {
    if (!self::enabled()) return;
    self::$q[] = [$uid, self::payload($title, $body, $link)];
    if (!self::$hooked) { self::$hooked = true; register_shutdown_function([self::class, 'flush']); }
  }

  static function flush(): void {
    $q = self::$q; self::$q = []; if (!$q) return;
    try { self::deliver($q); } catch (Throwable $e) { error_log('Push: ' . $e->getMessage()); }
  }

  /** @param array<int,array{0:int,1:string}> $q @return array<int,array{id:int,user_id:int,status:int}> */
  static function deliver(array $q): array {
    $uids = array_values(array_unique(array_column($q, 0)));
    $subs = Db::all('SELECT id,user_id,endpoint,p256dh,auth FROM push_subscriptions WHERE user_id IN (' . implode(',', array_fill(0, count($uids), '?')) . ')', $uids);
    $jobs = []; $meta = [];
    foreach ($q as [$uid, $payload]) foreach ($subs as $s) if ((int)$s['user_id'] === $uid && self::allowedEndpoint($s['endpoint'])) { $jobs[] = ['endpoint' => $s['endpoint'], 'p256dh' => $s['p256dh'], 'auth' => $s['auth'], 'payload' => $payload]; $meta[] = $s; }
    if (!$jobs) return [];
    $res = WebPush::sendMany($jobs); $out = [];
    foreach ($meta as $i => $s) {
      $code = $res[$i] ?? 0; $out[] = ['id' => (int)$s['id'], 'user_id' => (int)$s['user_id'], 'status' => $code];
      if ($code === 404 || $code === 410) Db::exec('DELETE FROM push_subscriptions WHERE id=?', [$s['id']]);
      elseif ($code >= 200 && $code < 300) Db::exec('UPDATE push_subscriptions SET last_ok_at=NOW() WHERE id=?', [$s['id']]);
    }
    return $out;
  }
}
