CREATE TABLE IF NOT EXISTS cgs_supplier_update_events (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 import_id BIGINT UNSIGNED NOT NULL,
 variant_id INT UNSIGNED NOT NULL,
 old_source DECIMAL(16,4) NOT NULL,
 new_source DECIMAL(16,4) NULL,
 old_landed DECIMAL(12,2) NOT NULL,
 new_landed DECIMAL(12,2) NULL,
 decision VARCHAR(255) NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE(import_id,variant_id),
 FOREIGN KEY(import_id) REFERENCES cgs_supplier_imports(id),
 FOREIGN KEY(variant_id) REFERENCES cgs_variants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
