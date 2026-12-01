CREATE TABLE IF NOT EXISTS cgs_customer_types (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(100) NOT NULL UNIQUE,
 active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO cgs_customer_types(name) VALUES ('Retail customer'),('Golf club'),('Trade customer'),('Corporate / Event');
CREATE TABLE IF NOT EXISTS cgs_customers (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 customer_type_id INT UNSIGNED NOT NULL,
 name VARCHAR(200) NOT NULL,
 email VARCHAR(254) NULL,
 phone VARCHAR(80) NULL,
 nzbn CHAR(13) NULL,
 status ENUM('active','hold','inactive') NOT NULL DEFAULT 'active',
 pricing_entitlement ENUM('retail','trade') NOT NULL DEFAULT 'retail',
 payment_arrangement ENUM('prepaid','account','deposit') NOT NULL DEFAULT 'prepaid',
 xero_contact_id VARCHAR(100) NULL,
 created_by BIGINT UNSIGNED NOT NULL,
 updated_by BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 row_version INT UNSIGNED NOT NULL DEFAULT 1,
 FOREIGN KEY(customer_type_id) REFERENCES cgs_customer_types(id),
 FOREIGN KEY(created_by) REFERENCES users(id),
 FOREIGN KEY(updated_by) REFERENCES users(id),
 INDEX(name), INDEX(status,customer_type_id), INDEX(nzbn)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
