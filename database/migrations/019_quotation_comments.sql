ALTER TABLE cgs_quotation_lines MODIFY COLUMN kind ENUM('sku','bundle','service','custom','heading','comment') NOT NULL;
