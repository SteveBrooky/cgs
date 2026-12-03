ALTER TABLE cgs_purchase_orders MODIFY status ENUM('draft','issued','cancelled','received') NOT NULL DEFAULT 'draft';
CREATE TABLE cgs_goods_receipts (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 purchase_order_id BIGINT UNSIGNED NOT NULL,
 receipt_date DATE NOT NULL,
 supplier_reference VARCHAR(120) NULL,
 notes VARCHAR(2000) NOT NULL DEFAULT '',
 created_by BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(purchase_order_id) REFERENCES cgs_purchase_orders(id),
 FOREIGN KEY(created_by) REFERENCES users(id), KEY(purchase_order_id,id),
 UNIQUE KEY uq_gr_delivery_reference(purchase_order_id,supplier_reference)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE cgs_goods_receipt_lines (
 receipt_id BIGINT UNSIGNED NOT NULL,
 variant_id INT UNSIGNED NOT NULL,
 ordered_qty INT UNSIGNED NOT NULL,
 outstanding_before INT UNSIGNED NOT NULL,
 accepted_qty INT UNSIGNED NOT NULL,
 damaged_qty INT UNSIGNED NOT NULL,
 missing_qty INT UNSIGNED NOT NULL,
 sku VARCHAR(255) NOT NULL,
 description TEXT NOT NULL,
 PRIMARY KEY(receipt_id,variant_id), KEY(variant_id),
 FOREIGN KEY(receipt_id) REFERENCES cgs_goods_receipts(id),
 FOREIGN KEY(variant_id) REFERENCES cgs_variants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
