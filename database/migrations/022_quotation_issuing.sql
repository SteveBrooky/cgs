CREATE TABLE IF NOT EXISTS cgs_quotation_issues (
 quotation_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 revision INT UNSIGNED NOT NULL,
 issued_by BIGINT UNSIGNED NOT NULL,
 issued_at DATETIME NOT NULL,
 filename VARCHAR(100) NOT NULL,
 pdf_sha256 CHAR(64) NOT NULL,
 pdf_data LONGBLOB NOT NULL,
 commercial_snapshot JSON NOT NULL,
 loss_reason VARCHAR(250) NULL,
 FOREIGN KEY (quotation_id) REFERENCES cgs_quotations(id),
 FOREIGN KEY (issued_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
