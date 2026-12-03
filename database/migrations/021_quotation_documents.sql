CREATE TABLE IF NOT EXISTS cgs_company_settings (
 id TINYINT UNSIGNED PRIMARY KEY,
 legal_name VARCHAR(200) NOT NULL,
 trading_name VARCHAR(200) NOT NULL,
 gst_number VARCHAR(40) NOT NULL DEFAULT '',
 nzbn VARCHAR(40) NOT NULL DEFAULT '',
 email VARCHAR(190) NOT NULL DEFAULT '',
 phone VARCHAR(80) NOT NULL DEFAULT '',
 website VARCHAR(200) NOT NULL DEFAULT '',
 address TEXT NOT NULL,
 quotation_terms TEXT NOT NULL,
 row_version INT UNSIGNED NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO cgs_company_settings (id,legal_name,trading_name,address,quotation_terms)
VALUES (1,'Coherent Golf Services Limited','Coherent Golf Supplies','','')
ON DUPLICATE KEY UPDATE id=id;
ALTER TABLE cgs_quotations ADD COLUMN show_line_prices TINYINT NOT NULL DEFAULT 1,
 ADD COLUMN show_acceptance TINYINT NOT NULL DEFAULT 0;
