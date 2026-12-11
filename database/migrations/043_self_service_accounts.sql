ALTER TABLE cgs_shop_accounts
 ADD COLUMN email_verified_at DATETIME NULL,
 ADD COLUMN phone VARCHAR(80) NOT NULL DEFAULT '',
 ADD COLUMN verification_hash CHAR(64) NULL,
 ADD COLUMN verification_expires DATETIME NULL,
 ADD COLUMN reset_hash CHAR(64) NULL,
 ADD COLUMN reset_expires DATETIME NULL;
-- NULL actor denotes customer self-service, not impersonation of a staff user.
ALTER TABLE cgs_customers MODIFY created_by BIGINT UNSIGNED NULL, MODIFY updated_by BIGINT UNSIGNED NULL;
CREATE TABLE IF NOT EXISTS cgs_email_events (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 email_type VARCHAR(40) NOT NULL,
 intended_recipient VARCHAR(254) NOT NULL,
 actual_recipient VARCHAR(254) NULL,
 status ENUM('accepted','outbox','failed') NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX(created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
