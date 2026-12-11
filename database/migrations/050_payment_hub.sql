CREATE TABLE IF NOT EXISTS cgs_payment_requests (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 reference CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
 checkout_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
 quote_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 amount_cents INT UNSIGNED NOT NULL,
 currency CHAR(3) NOT NULL DEFAULT 'NZD',
 method ENUM('harness','account','stripe') NOT NULL,
 status ENUM('pending','simulated_authorised','account_authorised','declined','cancelled') NOT NULL DEFAULT 'pending',
 provider_reference VARCHAR(255) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS cgs_payment_events (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 payment_id BIGINT UNSIGNED NOT NULL,
 status VARCHAR(32) NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(payment_id) REFERENCES cgs_payment_requests(id),
 INDEX(payment_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
