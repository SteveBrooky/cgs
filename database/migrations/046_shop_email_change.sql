ALTER TABLE cgs_shop_accounts
 ADD COLUMN pending_email VARCHAR(254) NULL,
 ADD COLUMN email_change_hash CHAR(64) NULL,
 ADD COLUMN email_change_expires DATETIME NULL,
 ADD UNIQUE INDEX uq_shop_email_change_hash (email_change_hash);
