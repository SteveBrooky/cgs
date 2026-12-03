CREATE TABLE IF NOT EXISTS cgs_supplier_imports (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 supplier_id INT UNSIGNED NOT NULL,
 filename VARCHAR(255) NOT NULL,
 file_sha256 CHAR(64) NOT NULL,
 currency CHAR(3) NOT NULL,
 status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 reviewed_at DATETIME NULL,
 reviewed_by BIGINT UNSIGNED NULL,
 FOREIGN KEY(supplier_id) REFERENCES cgs_suppliers(id),
 INDEX(supplier_id,status,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS cgs_supplier_import_rows (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 import_id BIGINT UNSIGNED NOT NULL,
 source_row INT UNSIGNED NOT NULL,
 page_label VARCHAR(40) NOT NULL,
 section_name VARCHAR(255) NOT NULL,
 supplier_ref VARCHAR(120) NOT NULL,
 description TEXT NOT NULL,
 purchase_unit VARCHAR(120) NOT NULL,
 source_price DECIMAL(16,4) NULL,
 price_status ENUM('numeric','quote','missing','invalid') NOT NULL,
 price_cell VARCHAR(20) NOT NULL,
 unit_cell VARCHAR(20) NOT NULL,
 issue VARCHAR(255) NOT NULL DEFAULT '',
 FOREIGN KEY(import_id) REFERENCES cgs_supplier_imports(id),
 UNIQUE(import_id,source_row),
 INDEX(import_id,supplier_ref)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
