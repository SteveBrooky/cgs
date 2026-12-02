CREATE TABLE IF NOT EXISTS cgs_customer_activity (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 customer_id BIGINT UNSIGNED NOT NULL,
 actor_id BIGINT UNSIGNED NOT NULL,
 completed_by BIGINT UNSIGNED NULL,
 activity_type ENUM('note','call','email','meeting','followup') NOT NULL,
 subject VARCHAR(200) NOT NULL,
 body TEXT NOT NULL,
 due_date DATE NULL,
 completed_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(customer_id) REFERENCES cgs_customers(id),
 FOREIGN KEY(actor_id) REFERENCES users(id),
 FOREIGN KEY(completed_by) REFERENCES users(id),
 INDEX(customer_id,id), INDEX(due_date,completed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
