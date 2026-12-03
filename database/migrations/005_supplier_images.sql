CREATE TABLE IF NOT EXISTS cgs_supplier_images (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 import_id BIGINT UNSIGNED NOT NULL,
 file_hash CHAR(64) NOT NULL,
 extension VARCHAR(5) NOT NULL,
 anchor_cell VARCHAR(20) NOT NULL,
 merge_range VARCHAR(40) NOT NULL,
 UNIQUE(import_id,anchor_cell,file_hash),
 FOREIGN KEY(import_id) REFERENCES cgs_supplier_imports(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS cgs_supplier_row_images (
 row_id BIGINT UNSIGNED NOT NULL,
 image_id BIGINT UNSIGNED NOT NULL,
 association ENUM('direct','shared','manual') NOT NULL,
 PRIMARY KEY(row_id,image_id),
 FOREIGN KEY(row_id) REFERENCES cgs_supplier_import_rows(id),
 FOREIGN KEY(image_id) REFERENCES cgs_supplier_images(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
