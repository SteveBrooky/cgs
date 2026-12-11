CREATE TABLE IF NOT EXISTS cgs_payment_checkout_snapshots (
 payment_id BIGINT UNSIGNED PRIMARY KEY,
 snapshot_json JSON NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(payment_id) REFERENCES cgs_payment_requests(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
