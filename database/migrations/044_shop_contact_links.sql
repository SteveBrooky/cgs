ALTER TABLE cgs_customer_contacts ADD UNIQUE KEY uq_shop_contact_customer (id,customer_id);
ALTER TABLE cgs_shop_accounts
 ADD COLUMN contact_id BIGINT UNSIGNED NULL,
 ADD COLUMN contact_credit_allowed TINYINT(1) NOT NULL DEFAULT 0,
 ADD UNIQUE KEY uq_shop_contact (contact_id),
 ADD CONSTRAINT fk_shop_contact_customer FOREIGN KEY (contact_id,customer_id) REFERENCES cgs_customer_contacts(id,customer_id),
 ADD CONSTRAINT ck_shop_contact_customer CHECK (contact_id IS NULL OR customer_id IS NOT NULL);
UPDATE cgs_shop_accounts a
JOIN (SELECT s.id AS account_id, MIN(t.id) AS contact_id
 FROM cgs_shop_accounts s JOIN cgs_customer_contacts t
 ON t.customer_id=s.customer_id AND t.active=1 AND t.email=s.email
 WHERE s.customer_id IS NOT NULL
 GROUP BY s.id HAVING COUNT(*)=1) m ON m.account_id=a.id
SET a.contact_id=m.contact_id;
