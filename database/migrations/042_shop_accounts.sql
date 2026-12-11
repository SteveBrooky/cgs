CREATE TABLE IF NOT EXISTS cgs_shop_accounts (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 email VARCHAR(254) NOT NULL UNIQUE,
 name VARCHAR(150) NOT NULL,
 organisation VARCHAR(200) NOT NULL DEFAULT '',
 trade_requested TINYINT(1) NOT NULL DEFAULT 0,
 customer_id BIGINT UNSIGNED NULL,
 status ENUM('pending','invited','active','disabled') NOT NULL DEFAULT 'pending',
 password_hash VARCHAR(255) NULL,
 activation_hash CHAR(64) NULL,
 activation_expires DATETIME NULL,
 auth_version INT UNSIGNED NOT NULL DEFAULT 1,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY(customer_id) REFERENCES cgs_customers(id),
 INDEX(status,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS cgs_shop_auth_limits (
 attempt_key CHAR(64) PRIMARY KEY,
 attempts INT UNSIGNED NOT NULL,
 window_start DATETIME NOT NULL,
 INDEX(window_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
