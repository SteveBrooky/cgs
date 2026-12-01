CREATE TABLE IF NOT EXISTS cgs_supplier_promotions (
 variant_id INT UNSIGNED NOT NULL PRIMARY KEY,
 supplier_id INT UNSIGNED NOT NULL,
 supplier_ref VARCHAR(120) NOT NULL,
 row_id BIGINT UNSIGNED NOT NULL,
 purchase_unit VARCHAR(120) NOT NULL,
 promoted_by BIGINT UNSIGNED NOT NULL,
 promoted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE(supplier_id,supplier_ref),
 FOREIGN KEY(variant_id) REFERENCES cgs_variants(id),
 FOREIGN KEY(supplier_id) REFERENCES cgs_suppliers(id),
 FOREIGN KEY(row_id) REFERENCES cgs_supplier_import_rows(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS cgs_variant_supplier_images (
 variant_id INT UNSIGNED NOT NULL,
 image_id BIGINT UNSIGNED NOT NULL,
 display_order INT UNSIGNED NOT NULL DEFAULT 0,
 PRIMARY KEY(variant_id,image_id),
 FOREIGN KEY(variant_id) REFERENCES cgs_variants(id),
 FOREIGN KEY(image_id) REFERENCES cgs_supplier_images(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
