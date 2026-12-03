CREATE TABLE IF NOT EXISTS cgs_supplier_image_preferences (
 row_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 primary_image_id BIGINT UNSIGNED NULL,
 FOREIGN KEY(row_id) REFERENCES cgs_supplier_import_rows(id),
 FOREIGN KEY(primary_image_id) REFERENCES cgs_supplier_images(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS cgs_supplier_image_hidden (
 row_id BIGINT UNSIGNED NOT NULL,
 image_id BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY(row_id,image_id),
 FOREIGN KEY(row_id,image_id) REFERENCES cgs_supplier_row_images(row_id,image_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
