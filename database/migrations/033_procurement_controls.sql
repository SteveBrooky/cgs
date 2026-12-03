CREATE TABLE cgs_sku_purchasing_controls (
 variant_id INT UNSIGNED PRIMARY KEY,
 reorder_point INT UNSIGNED NULL,
 target_stock INT UNSIGNED NULL,
 maximum_stock INT UNSIGNED NULL,
 minimum_qty INT UNSIGNED NULL,
 pack_size INT UNSIGNED NULL,
 updated_by BIGINT UNSIGNED NOT NULL,
 FOREIGN KEY (variant_id) REFERENCES cgs_variants(id), FOREIGN KEY (updated_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE cgs_supplier_purchasing_controls (
 supplier_id INT UNSIGNED PRIMARY KEY,
 currency CHAR(3) NOT NULL,
 minimum_value DECIMAL(14,2) NULL,
 free_freight_value DECIMAL(14,2) NULL,
 minimum_qty INT UNSIGNED NULL,
 pack_size INT UNSIGNED NULL,
 updated_by BIGINT UNSIGNED NOT NULL,
 FOREIGN KEY (supplier_id) REFERENCES cgs_suppliers(id), FOREIGN KEY (updated_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
