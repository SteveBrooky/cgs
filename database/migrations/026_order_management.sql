ALTER TABLE cgs_sales_orders ADD COLUMN status ENUM('recorded','confirmed','cancelled') NOT NULL DEFAULT 'recorded', ADD COLUMN row_version INT UNSIGNED NOT NULL DEFAULT 1;
CREATE TABLE cgs_order_events (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 order_id BIGINT UNSIGNED NOT NULL,
 event_type ENUM('amend','confirm','cancel') NOT NULL,
 actor_id BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 details JSON NOT NULL,
 KEY (order_id,id), FOREIGN KEY (order_id) REFERENCES cgs_sales_orders(id), FOREIGN KEY (actor_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE cgs_order_confirmations (
 order_id BIGINT UNSIGNED PRIMARY KEY,
 confirmed_by BIGINT UNSIGNED NOT NULL,
 confirmed_at DATETIME NOT NULL,
 pdf_data LONGBLOB NOT NULL,
 pdf_sha256 CHAR(64) NOT NULL,
 FOREIGN KEY (order_id) REFERENCES cgs_sales_orders(id), FOREIGN KEY (confirmed_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
