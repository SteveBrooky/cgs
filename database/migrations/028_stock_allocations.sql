CREATE TABLE cgs_stock_allocations (
 order_id BIGINT UNSIGNED NOT NULL,
 variant_id INT UNSIGNED NOT NULL,
 quantity INT UNSIGNED NOT NULL,
 updated_by BIGINT UNSIGNED NOT NULL,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(order_id,variant_id), KEY(variant_id,order_id),
 FOREIGN KEY(order_id) REFERENCES cgs_sales_orders(id),
 FOREIGN KEY(variant_id) REFERENCES cgs_variants(id),
 FOREIGN KEY(updated_by) REFERENCES users(id), CHECK(quantity > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE cgs_stock_allocation_events (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 order_id BIGINT UNSIGNED NOT NULL, variant_id INT UNSIGNED NOT NULL,
 previous_qty INT UNSIGNED NOT NULL, new_qty INT UNSIGNED NOT NULL,
 actor_id BIGINT UNSIGNED NOT NULL, reason VARCHAR(500) NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY(variant_id,id), FOREIGN KEY(order_id) REFERENCES cgs_sales_orders(id),
 FOREIGN KEY(variant_id) REFERENCES cgs_variants(id), FOREIGN KEY(actor_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
