CREATE TABLE cgs_dispatch_tracking_events (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 dispatch_id BIGINT UNSIGNED NOT NULL,
 actor_id BIGINT UNSIGNED NOT NULL,
 event_type ENUM('tracking','notified','received') NOT NULL,
 courier VARCHAR(120) NOT NULL DEFAULT '',
 tracking_number VARCHAR(150) NOT NULL DEFAULT '',
 tracking_url VARCHAR(1000) NOT NULL DEFAULT '',
 notes VARCHAR(1000) NOT NULL DEFAULT '',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY(dispatch_id,id), FOREIGN KEY(dispatch_id) REFERENCES cgs_dispatches(id), FOREIGN KEY(actor_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
