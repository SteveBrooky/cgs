CREATE TABLE IF NOT EXISTS cgs_price_reviews (
 event_id BIGINT UNSIGNED PRIMARY KEY,
 variant_id INT UNSIGNED NOT NULL,
 reviewed_by BIGINT UNSIGNED NOT NULL,
 cost DECIMAL(12,2) NOT NULL,
 old_retail DECIMAL(12,2) NOT NULL,
 old_trade DECIMAL(12,2) NULL,
 new_retail DECIMAL(12,2) NOT NULL,
 new_trade DECIMAL(12,2) NULL,
 reviewed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(event_id) REFERENCES cgs_supplier_update_events(id),
 FOREIGN KEY(variant_id) REFERENCES cgs_variants(id),
 FOREIGN KEY(reviewed_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
