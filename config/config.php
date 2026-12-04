<?php
// Konfigurasi default. Override di config/local.php (tidak ikut repo).
return [
  'db' => [
    'host' => getenv('SB_DB_HOST') ?: '127.0.0.1',
    'name' => getenv('SB_DB_NAME') ?: 'splitbill',
    'user' => getenv('SB_DB_USER') ?: 'root',
    'pass' => getenv('SB_DB_PASS') ?: '',
  ],
  'app' => ['name' => 'Split Bill', 'tz' => 'Asia/Jakarta', 'debug' => false],
  'realtime' => 'sse',   // 'sse' | 'poll' (hosting gratis: gunakan 'poll')
  'poll_ms' => 8000,
  'install_key' => null, // kunci installer web (isi di config/local.php)
  'session_days' => 14,
  'upload_max' => 4 * 1024 * 1024,
];
