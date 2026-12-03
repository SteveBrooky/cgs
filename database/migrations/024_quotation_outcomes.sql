ALTER TABLE cgs_quotations MODIFY COLUMN status ENUM('draft','cancelled','issued','accepted','declined','superseded','withdrawn') NOT NULL DEFAULT 'draft';
CREATE TABLE cgs_quotation_outcomes (
 quotation_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 outcome ENUM('accepted','declined','withdrawn') NOT NULL,
 outcome_date DATE NOT NULL,
 recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 recorded_by BIGINT UNSIGNED NOT NULL,
 contact_name VARCHAR(200) NOT NULL DEFAULT '',
 evidence_method ENUM('email','phone','signed','in_person','other','internal') NOT NULL,
 notes TEXT NOT NULL,
 FOREIGN KEY (quotation_id) REFERENCES cgs_quotation_issues(quotation_id),
 FOREIGN KEY (recorded_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
