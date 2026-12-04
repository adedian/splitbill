<?php
/**
 * Web Push murni PHP (tanpa composer): VAPID (RFC 8292) + enkripsi pesan aes128gcm (RFC 8291).
 * Butuh ext openssl (EC prime256v1, ECDH) dan curl. Kunci VAPID dibuat otomatis di storage/vapid.json.
 */
final class WebPush {
  static function b64u(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
  static function unb64u(string $s): string { return (string)base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4)); }

  private static function pem(string $label, string $der): string { return "-----BEGIN $label-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END $label-----\n"; }
  static function pubPem(string $raw65): string { return self::pem('PUBLIC KEY', hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $raw65); }
  static function privPem(string $d32, string $raw65): string { return self::pem('EC PRIVATE KEY', hex2bin('30770201010420') . $d32 . hex2bin('a00a06082a8648ce3d030107a144034200') . $raw65); }

  /** @return array{0:\OpenSSLAsymmetricKey,1:string,2:string} [kunci, publik mentah 65 byte, d 32 byte] */
  private static function newKey(): array {
    $k = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    if (!$k) throw new RuntimeException('Gagal membuat kunci EC');
    $e = openssl_pkey_get_details($k)['ec'];
    return [$k, "\x04" . str_pad($e['x'], 32, "\0", STR_PAD_LEFT) . str_pad($e['y'], 32, "\0", STR_PAD_LEFT), str_pad($e['d'], 32, "\0", STR_PAD_LEFT)];
  }

  /** Kunci VAPID server: ['pub' => base64url 65 byte, 'pem' => kunci privat]. Dibuat sekali. */
  static function keys(): array {
    $f = ROOT . '/storage/vapid.json';
    $read = function () use ($f) { $j = is_file($f) ? json_decode((string)file_get_contents($f), true) : null; return (is_array($j) && !empty($j['pem']) && !empty($j['pub'])) ? $j : null; };
    if ($j = $read()) return $j;
    [$k, $pub] = self::newKey(); openssl_pkey_export($k, $pem);
    $data = ['pub' => self::b64u($pub), 'pem' => $pem, 'created' => date('c')];
    $h = @fopen($f, 'x');                         // 'x' = atomik; request lain yang kalah balapan membaca hasil pemenang
    if ($h) { fwrite($h, json_encode($data)); fclose($h); @chmod($f, 0600); return $data; }
    for ($i = 0; $i < 10; $i++) { if ($j = $read()) return $j; usleep(100000); }
    throw new RuntimeException('Kunci VAPID tidak dapat dibaca');
  }

  private static function derToRaw(string $der): string {
    $o = (ord($der[1]) & 0x80) ? 2 + (ord($der[1]) & 0x7f) : 2;
    $o++; $rl = ord($der[$o++]); $r = substr($der, $o, $rl); $o += $rl;
    $o++; $sl = ord($der[$o++]); $s = substr($der, $o, $sl);
    return str_pad(ltrim($r, "\0"), 32, "\0", STR_PAD_LEFT) . str_pad(ltrim($s, "\0"), 32, "\0", STR_PAD_LEFT);
  }

  static function jwt(string $aud, string $pem, string $sub): string {
    $h = self::b64u(json_encode(['typ' => 'JWT', 'alg' => 'ES256'])); $p = self::b64u(json_encode(['aud' => $aud, 'exp' => time() + 12 * 3600, 'sub' => $sub]));
    if (!openssl_sign("$h.$p", $der, $pem, OPENSSL_ALGO_SHA256)) throw new RuntimeException('Gagal menandatangani VAPID');
    return "$h.$p." . self::b64u(self::derToRaw($der));
  }

  /**
   * Enkripsi payload untuk satu langganan → badan permintaan (header aes128gcm + ciphertext).
   * $opt (hanya untuk tes vektor RFC): as_pem, as_pub (kunci ephemeral tetap), salt.
   */
  static function encrypt(string $payload, string $uaPub, string $auth, array $opt = []): string {
    if (strlen($uaPub) !== 65 || $uaPub[0] !== "\x04" || strlen($auth) < 16) throw new InvalidArgumentException('Kunci langganan tidak valid');
    if (isset($opt['as_pem'])) { $key = openssl_pkey_get_private($opt['as_pem']); $asPub = $opt['as_pub']; }
    else { [$key, $asPub] = self::newKey(); }
    $peer = openssl_pkey_get_public(self::pubPem($uaPub));
    $secret = $peer ? openssl_pkey_derive($peer, $key, 32) : false;
    if ($secret === false) throw new RuntimeException('ECDH gagal');
    $salt = $opt['salt'] ?? random_bytes(16);
    $ikm = hash_hkdf('sha256', $secret, 32, "WebPush: info\0" . $uaPub . $asPub, $auth);
    $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
    $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
    $tag = ''; $ct = openssl_encrypt(substr($payload, 0, 3500) . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
    if ($ct === false) throw new RuntimeException('Enkripsi gagal');
    return $salt . pack('N', 4096) . chr(65) . $asPub . $ct . $tag;
  }

  /** Kebalikan encrypt (hanya untuk tes): pakai kunci privat penerima. */
  static function decrypt(string $body, string $uaPem, string $uaPub, string $auth): string {
    $salt = substr($body, 0, 16); $idl = ord($body[20]); $asPub = substr($body, 21, $idl); $ct = substr($body, 21 + $idl);
    $secret = openssl_pkey_derive(openssl_pkey_get_public(self::pubPem($asPub)), openssl_pkey_get_private($uaPem), 32);
    $ikm = hash_hkdf('sha256', $secret, 32, "WebPush: info\0" . $uaPub . $asPub, $auth);
    $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt); $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
    $plain = openssl_decrypt(substr($ct, 0, -16), 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, substr($ct, -16));
    return $plain === false ? '' : substr($plain, 0, -1);   // buang pembatas 0x02
  }

  /** Pesan galat terakhir per job dari sendMany (untuk diagnosis). @var array<int,string> */
  static array $errs = [];

  private static function fn_ok(string $f): bool { return function_exists($f); }

  /**
   * Kirim banyak pesan. $jobs: [i => ['endpoint','p256dh','auth','payload']].
   * Paralel dengan curl_multi bila tersedia; jika hosting membatasinya, jatuh ke curl biasa berurutan.
   * @return array<int,int> kode HTTP per job (0 = gagal sebelum/saat kirim; alasannya di self::$errs)
   */
  static function sendMany(array $jobs, int $ttl = 86400): array {
    self::$errs = [];
    $k = self::keys(); $sub = 'mailto:' . (cfg('push.contact') ?: 'noreply@' . (parse_url('//' . ($_SERVER['HTTP_HOST'] ?? 'localhost'), PHP_URL_HOST) ?: 'localhost'));
    $hs = []; $res = [];
    foreach ($jobs as $i => $j) {
      try {
        $body = self::encrypt($j['payload'], self::unb64u($j['p256dh']), self::unb64u($j['auth']));
        $u = parse_url($j['endpoint']); $aud = $u['scheme'] . '://' . $u['host'] . (isset($u['port']) ? ':' . $u['port'] : '');
        $c = curl_init($j['endpoint']);
        curl_setopt_array($c, [CURLOPT_POST => 1, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => 1, CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_FOLLOWLOCATION => 0,
          CURLOPT_HTTPHEADER => ['Authorization: vapid t=' . self::jwt($aud, $k['pem'], $sub) . ', k=' . $k['pub'], 'Content-Encoding: aes128gcm', 'Content-Type: application/octet-stream', 'TTL: ' . $ttl, 'Urgency: normal']]);
        $hs[$i] = $c;
      } catch (Throwable $e) { error_log('WebPush: ' . $e->getMessage()); $res[$i] = 0; self::$errs[$i] = $e->getMessage(); }
    }
    $multi = false;
    if ($hs && self::fn_ok('curl_multi_init') && self::fn_ok('curl_multi_exec') && self::fn_ok('curl_multi_add_handle')) {
      try {
        $mh = curl_multi_init();
        if ($mh) {
          foreach ($hs as $c) curl_multi_add_handle($mh, $c);
          do { $st = curl_multi_exec($mh, $run); if ($run && self::fn_ok('curl_multi_select')) curl_multi_select($mh, 1.0); elseif ($run) usleep(50000); } while ($run && $st === CURLM_OK);
          foreach ($hs as $c) curl_multi_remove_handle($mh, $c);
          curl_multi_close($mh); $multi = true;
        }
      } catch (Throwable $e) { error_log('WebPush multi: ' . $e->getMessage()); }
    }
    foreach ($hs as $i => $c) {
      try {
        if (!$multi) curl_exec($c);
        $res[$i] = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE);
        if ($res[$i] === 0 && ($er = curl_error($c)) !== '') self::$errs[$i] = $er;
      } catch (Throwable $e) { $res[$i] = 0; self::$errs[$i] = $e->getMessage(); }
      curl_close($c);
    }
    return $res;
  }
}
