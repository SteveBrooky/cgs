CREATE TABLE cgs_purchase_orders (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 supplier_id INT UNSIGNED NOT NULL,
 currency CHAR(3) NOT NULL,
 exchange_rate DECIMAL(12,6) NOT NULL,
 status ENUM('draft','cancelled') NOT NULL DEFAULT 'draft',
 row_version INT UNSIGNED NOT NULL DEFAULT 1,
 order_date DATE NOT NULL, expected_date DATE NULL,
 supplier_reference VARCHAR(120) NOT NULL DEFAULT '',
 freight DECIMAL(14,2) NOT NULL DEFAULT 0, other_cost DECIMAL(14,2) NOT NULL DEFAULT 0,
 notes TEXT NOT NULL, supplier_snapshot JSON NOT NULL, `lines` JSON NOT NULL,
 created_by BIGINT UNSIGNED NOT NULL, updated_by BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY(supplier_id) REFERENCES cgs_suppliers(id), FOREIGN KEY(created_by) REFERENCES users(id), FOREIGN KEY(updated_by) REFERENCES users(id), KEY(status,supplier_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
