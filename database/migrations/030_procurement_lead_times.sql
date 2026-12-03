CREATE TABLE cgs_procurement_settings (
 id TINYINT UNSIGNED PRIMARY KEY,
 warehouse_min SMALLINT UNSIGNED NULL, warehouse_max SMALLINT UNSIGNED NULL,
 transit_min SMALLINT UNSIGNED NULL, transit_max SMALLINT UNSIGNED NULL,
 updated_by BIGINT UNSIGNED NULL,
 FOREIGN KEY (updated_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO cgs_procurement_settings(id) VALUES (1);
CREATE TABLE cgs_supplier_lead_times (
 supplier_id INT UNSIGNED PRIMARY KEY,
 lead_min SMALLINT UNSIGNED NULL, lead_max SMALLINT UNSIGNED NULL,
 updated_by BIGINT UNSIGNED NOT NULL,
 FOREIGN KEY (supplier_id) REFERENCES cgs_suppliers(id), FOREIGN KEY (updated_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE cgs_sku_lead_times (
 variant_id INT UNSIGNED PRIMARY KEY,
 lead_min SMALLINT UNSIGNED NULL, lead_max SMALLINT UNSIGNED NULL,
 custom_min SMALLINT UNSIGNED NULL, custom_max SMALLINT UNSIGNED NULL,
 updated_by BIGINT UNSIGNED NOT NULL,
 FOREIGN KEY (variant_id) REFERENCES cgs_variants(id), FOREIGN KEY (updated_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
