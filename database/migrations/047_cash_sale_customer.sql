ALTER TABLE cgs_customers ADD COLUMN system_key VARCHAR(30) NULL UNIQUE,
 ADD CONSTRAINT ck_cash_sale_customer CHECK (system_key IS NULL OR (system_key='cash_sale' AND name='Cash Sale' AND status='active' AND pricing_entitlement='retail' AND payment_arrangement='prepaid' AND credit_limit IS NULL AND credit_terms IS NULL AND credit_approved_at IS NULL AND credit_approved_by IS NULL AND credit_on_hold=0 AND deposit_percent IS NULL AND email IS NULL AND phone IS NULL));
INSERT IGNORE INTO cgs_customer_types(name) VALUES ('Retail customer');
INSERT INTO cgs_customers(customer_type_id,name,system_key,created_by,updated_by)
 SELECT id,'Cash Sale','cash_sale',NULL,NULL FROM cgs_customer_types WHERE name='Retail customer';
