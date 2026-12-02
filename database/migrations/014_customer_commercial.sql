CREATE TABLE IF NOT EXISTS cgs_customer_commercial_history (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 customer_id BIGINT UNSIGNED NOT NULL,
 actor_id BIGINT UNSIGNED NOT NULL,
 event_type VARCHAR(30) NOT NULL,
 previous_values JSON NOT NULL,
 new_values JSON NOT NULL,
 reason VARCHAR(250) NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(customer_id) REFERENCES cgs_customers(id),
 FOREIGN KEY(actor_id) REFERENCES users(id),
 INDEX(customer_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE cgs_customers
 ADD COLUMN credit_limit DECIMAL(12,2) NULL,
 ADD COLUMN credit_terms ENUM('7','14','30','20th') NULL,
 ADD COLUMN credit_on_hold TINYINT(1) NOT NULL DEFAULT 0,
 ADD COLUMN credit_approved_by BIGINT UNSIGNED NULL,
 ADD COLUMN credit_approved_at DATETIME NULL,
 ADD COLUMN deposit_percent DECIMAL(5,2) NULL,
 ADD FOREIGN KEY (credit_approved_by) REFERENCES users(id);
