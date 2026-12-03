CREATE TABLE cgs_stock_levels (
 variant_id INT UNSIGNED PRIMARY KEY,
 supply_mode ENUM('warehouse','supplier','custom') NOT NULL,
 on_hand INT UNSIGNED NOT NULL,
 row_version INT UNSIGNED NOT NULL DEFAULT 1,
 updated_by BIGINT UNSIGNED NOT NULL,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY (variant_id) REFERENCES cgs_variants(id), FOREIGN KEY (updated_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE cgs_stock_events (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 variant_id INT UNSIGNED NOT NULL,
 actor_id BIGINT UNSIGNED NOT NULL,
 previous_count INT UNSIGNED NULL,
 new_count INT UNSIGNED NOT NULL,
 previous_mode ENUM('warehouse','supplier','custom') NULL,
 new_mode ENUM('warehouse','supplier','custom') NOT NULL,
 reason VARCHAR(500) NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY (variant_id,id), FOREIGN KEY (variant_id) REFERENCES cgs_variants(id), FOREIGN KEY (actor_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
