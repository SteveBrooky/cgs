ALTER TABLE cgs_sales_orders ADD COLUMN dispatch_started_at DATETIME NULL, ADD COLUMN dispatched_at DATETIME NULL;
CREATE TABLE cgs_production_confirmations (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, order_id BIGINT UNSIGNED NOT NULL, actor_id BIGINT UNSIGNED NOT NULL, order_key CHAR(64) NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY(order_id,order_key), FOREIGN KEY(order_id) REFERENCES cgs_sales_orders(id), FOREIGN KEY(actor_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE cgs_dispatches (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, order_id BIGINT UNSIGNED NOT NULL, actor_id BIGINT UNSIGNED NOT NULL, release_event_id BIGINT UNSIGNED NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, notes VARCHAR(2000) NOT NULL DEFAULT '',
 KEY(order_id,id), FOREIGN KEY(order_id) REFERENCES cgs_sales_orders(id), FOREIGN KEY(actor_id) REFERENCES users(id), FOREIGN KEY(release_event_id) REFERENCES cgs_release_events(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE cgs_dispatch_lines (
 dispatch_id BIGINT UNSIGNED NOT NULL, line_index INT UNSIGNED NOT NULL, quantity INT UNSIGNED NOT NULL, description TEXT NOT NULL,
 PRIMARY KEY(dispatch_id,line_index), FOREIGN KEY(dispatch_id) REFERENCES cgs_dispatches(id), CHECK(quantity>0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
