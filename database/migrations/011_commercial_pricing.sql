CREATE TABLE IF NOT EXISTS cgs_margin_targets (
 scope ENUM('business','category','product') NOT NULL,
 scope_id INT UNSIGNED NOT NULL,
 retail_target DECIMAL(5,2) NULL,
 trade_target DECIMAL(5,2) NULL,
 PRIMARY KEY(scope,scope_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS cgs_commercial_price_history (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 kind ENUM('sku','bundle') NOT NULL,
 item_id INT UNSIGNED NOT NULL,
 sku VARCHAR(80) NOT NULL,
 event_id BIGINT UNSIGNED NULL,
 reviewed_by BIGINT UNSIGNED NOT NULL,
 cost DECIMAL(16,2) NOT NULL,
 old_retail DECIMAL(12,2) NOT NULL,
 old_trade DECIMAL(12,2) NULL,
 new_retail DECIMAL(12,2) NOT NULL,
 new_trade DECIMAL(12,2) NULL,
 reason VARCHAR(250) NOT NULL,
 reviewed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(reviewed_by) REFERENCES users(id),
 FOREIGN KEY(event_id) REFERENCES cgs_supplier_update_events(id),
 INDEX(kind,item_id), INDEX(reviewed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
