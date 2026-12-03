CREATE TABLE cgs_release_events (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 order_id BIGINT UNSIGNED NOT NULL,
 actor_id BIGINT UNSIGNED NOT NULL,
 event_type ENUM('payment','authorise','hold','lift_hold') NOT NULL,
 order_key CHAR(64) NOT NULL,
 paid_cents BIGINT UNSIGNED NULL,
 payment_date DATE NULL,
 payment_method VARCHAR(30) NULL,
 reference VARCHAR(120) NOT NULL DEFAULT '',
 notes VARCHAR(2000) NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY(order_id,id),
 FOREIGN KEY(order_id) REFERENCES cgs_sales_orders(id),
 FOREIGN KEY(actor_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
