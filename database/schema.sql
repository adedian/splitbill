-- Split Bill & Totalan Hutang — skema MySQL/MariaDB (InnoDB, utf8mb4)
CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  username VARCHAR(50) NOT NULL UNIQUE,
  email VARCHAR(150) NULL UNIQUE,
  pass_hash VARCHAR(255) NOT NULL,
  role ENUM('super_admin','admin','anggota') NOT NULL DEFAULT 'anggota',
  avatar VARCHAR(255) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  failed_logins INT NOT NULL DEFAULT 0,
  locked_until DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS user_sessions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL UNIQUE,
  ip VARCHAR(45) NULL, ua VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at DATETIME NOT NULL,
  revoked_at DATETIME NULL,
  KEY (user_id),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS transactions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  trx_date DATE NOT NULL,
  place VARCHAR(150) NOT NULL,
  capital_user_id INT UNSIGNED NOT NULL,
  note TEXT NULL,
  receipt_img VARCHAR(255) NULL,
  status ENUM('draft','final','void') NOT NULL DEFAULT 'draft',
  version INT UNSIGNED NOT NULL DEFAULT 1,
  created_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  KEY (trx_date), KEY (capital_user_id), KEY (status),
  FOREIGN KEY (capital_user_id) REFERENCES users(id),
  FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS transaction_participants (
  trx_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (trx_id, user_id), KEY (user_id),
  FOREIGN KEY (trx_id) REFERENCES transactions(id), FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS transaction_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  trx_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NOT NULL,
  menu VARCHAR(150) NOT NULL,
  qty DECIMAL(10,2) NOT NULL DEFAULT 1,
  unit_price DECIMAL(18,2) NOT NULL,
  line_price DECIMAL(18,2) NOT NULL,            -- = kolom "Harga" pada Excel (qty x harga satuan)
  sort INT NOT NULL DEFAULT 0,
  KEY (trx_id), KEY (user_id),
  FOREIGN KEY (trx_id) REFERENCES transactions(id), FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS transaction_payments (
  trx_id INT UNSIGNED PRIMARY KEY,
  total_price DECIMAL(18,2) NOT NULL,           -- Σ harga (Excel J16)
  total_paid DECIMAL(18,2) NULL,                -- Total Dibayar (Excel J17); NULL = belum final
  factor DECIMAL(24,12) NULL,                   -- faktor penyesuaian (Excel J18)
  FOREIGN KEY (trx_id) REFERENCES transactions(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS transaction_capital (
  trx_id INT UNSIGNED PRIMARY KEY, user_id INT UNSIGNED NOT NULL, amount DECIMAL(18,2) NULL,
  KEY (user_id),
  FOREIGN KEY (trx_id) REFERENCES transactions(id), FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS transaction_allocations (
  item_id INT UNSIGNED PRIMARY KEY, trx_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NOT NULL,
  adjusted DECIMAL(24,8) NOT NULL,              -- harga setelah penyesuaian (Excel kolom K), tanpa pembulatan
  KEY (trx_id), KEY (user_id),
  FOREIGN KEY (trx_id) REFERENCES transactions(id), FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS debt_periods (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  type ENUM('harian','mingguan','bulanan','custom') NOT NULL DEFAULT 'custom',
  date_from DATE NOT NULL, date_to DATE NOT NULL,
  status ENUM('draft','menunggu_penyelesaian','sebagian_selesai','lunas','dibatalkan') NOT NULL DEFAULT 'draft',
  mode ENUM('excel','minimal') NOT NULL DEFAULT 'excel',
  created_by INT UNSIGNED NOT NULL,
  confirmed_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY (status),
  FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS debt_period_transactions (
  period_id INT UNSIGNED NOT NULL, trx_id INT UNSIGNED NOT NULL,
  trx_version INT UNSIGNED NOT NULL,
  snapshot JSON NULL,                           -- beku saat konfirmasi: tanggal, tempat, pemodal, paid, shares
  PRIMARY KEY (period_id, trx_id), KEY (trx_id),
  FOREIGN KEY (period_id) REFERENCES debt_periods(id), FOREIGN KEY (trx_id) REFERENCES transactions(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS debt_summaries (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  period_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NOT NULL,
  bill DECIMAL(24,8) NOT NULL, capital DECIMAL(24,8) NOT NULL, net DECIMAL(24,8) NOT NULL,
  UNIQUE KEY (period_id, user_id),
  FOREIGN KEY (period_id) REFERENCES debt_periods(id), FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS debt_details (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  period_id INT UNSIGNED NOT NULL,
  from_user INT UNSIGNED NOT NULL, to_user INT UNSIGNED NOT NULL,
  amount DECIMAL(24,8) NOT NULL,
  amount_rounded DECIMAL(18,0) NOT NULL,
  paid DECIMAL(18,0) NOT NULL DEFAULT 0,        -- Σ pembayaran terkonfirmasi
  status ENUM('belum_dibayar','menunggu_konfirmasi','dibayar_sebagian','lunas','ditolak') NOT NULL DEFAULT 'belum_dibayar',
  breakdown JSON NULL,
  KEY (period_id), KEY (from_user), KEY (to_user),
  FOREIGN KEY (period_id) REFERENCES debt_periods(id),
  FOREIGN KEY (from_user) REFERENCES users(id), FOREIGN KEY (to_user) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS settlements (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  period_id INT UNSIGNED NOT NULL UNIQUE,
  status ENUM('berjalan','selesai','dibatalkan') NOT NULL DEFAULT 'berjalan',
  closed_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (period_id) REFERENCES debt_periods(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS settlement_details (
  settlement_id INT UNSIGNED NOT NULL, debt_detail_id INT UNSIGNED NOT NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'belum_dibayar',
  PRIMARY KEY (settlement_id, debt_detail_id),
  FOREIGN KEY (settlement_id) REFERENCES settlements(id), FOREIGN KEY (debt_detail_id) REFERENCES debt_details(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS payment_records (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  debt_detail_id INT UNSIGNED NOT NULL,
  payer_id INT UNSIGNED NOT NULL, receiver_id INT UNSIGNED NOT NULL,
  amount DECIMAL(18,0) NOT NULL,
  method VARCHAR(30) NOT NULL DEFAULT 'transfer',
  paid_at DATE NOT NULL,
  proof_img VARCHAR(255) NULL, note VARCHAR(255) NULL,
  status ENUM('menunggu','dikonfirmasi','ditolak') NOT NULL DEFAULT 'menunggu',
  idem_key VARCHAR(64) NULL UNIQUE,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (debt_detail_id), KEY (payer_id), KEY (receiver_id),
  FOREIGN KEY (debt_detail_id) REFERENCES debt_details(id),
  FOREIGN KEY (payer_id) REFERENCES users(id), FOREIGN KEY (receiver_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS payment_confirmations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  payment_id INT UNSIGNED NOT NULL, by_user INT UNSIGNED NOT NULL,
  decision ENUM('terima','tolak') NOT NULL, note VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (payment_id) REFERENCES payment_records(id), FOREIGN KEY (by_user) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS notifications (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  type VARCHAR(40) NOT NULL, title VARCHAR(150) NOT NULL, body VARCHAR(255) NULL, link VARCHAR(120) NULL,
  read_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (user_id, read_at),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS activity_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL, action VARCHAR(50) NOT NULL,
  entity VARCHAR(40) NULL, entity_id INT UNSIGNED NULL,
  detail JSON NULL, ip VARCHAR(45) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (entity, entity_id), KEY (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS application_settings (
  skey VARCHAR(60) PRIMARY KEY, svalue TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS realtime_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL, type VARCHAR(40) NOT NULL, payload JSON NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (user_id, id), KEY (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS idempotency_keys (
  ikey VARCHAR(64) NOT NULL, user_id INT UNSIGNED NOT NULL,
  status_code SMALLINT NULL, response MEDIUMTEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (ikey, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Langganan Web Push (satu baris per perangkat/browser)
CREATE TABLE IF NOT EXISTS push_subscriptions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  endpoint_hash CHAR(64) NOT NULL,
  endpoint TEXT NOT NULL, p256dh VARCHAR(120) NOT NULL, auth VARCHAR(40) NOT NULL, ua VARCHAR(200) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, last_ok_at DATETIME NULL,
  UNIQUE KEY (endpoint_hash), KEY (user_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO application_settings(skey,svalue) VALUES ('app_name','Split Bill'),('default_mode','excel');
