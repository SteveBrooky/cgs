CREATE TABLE cgs_order_amendments (
 order_id BIGINT UNSIGNED NOT NULL,
 amendment_no INT UNSIGNED NOT NULL,
 actor_id BIGINT UNSIGNED NOT NULL,
 amended_at DATETIME NOT NULL,
 before_snapshot JSON NOT NULL,
 after_snapshot JSON NOT NULL,
 reason TEXT NOT NULL,
 pdf_data LONGBLOB NOT NULL,
 pdf_sha256 CHAR(64) NOT NULL,
 PRIMARY KEY(order_id,amendment_no),
 FOREIGN KEY(order_id) REFERENCES cgs_sales_orders(id),
 FOREIGN KEY(actor_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
