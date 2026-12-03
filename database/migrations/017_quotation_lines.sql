CREATE TABLE cgs_quotation_lines (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 quotation_id BIGINT UNSIGNED NOT NULL,
 kind ENUM('sku','bundle','service','custom','heading') NOT NULL,
 catalogue_id INT UNSIGNED NULL,
 reference VARCHAR(80) NOT NULL DEFAULT '',
 description VARCHAR(500) NOT NULL,
 quantity DECIMAL(10,3) NOT NULL DEFAULT 1,
 unit_cost DECIMAL(12,2) NOT NULL DEFAULT 0,
 unit_price DECIMAL(12,2) NOT NULL DEFAULT 0,
 requirements TEXT NOT NULL,
 catalogue_snapshot JSON NULL,
 position INT UNSIGNED NOT NULL,
 FOREIGN KEY(quotation_id) REFERENCES cgs_quotations(id),
 INDEX(quotation_id,position,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
