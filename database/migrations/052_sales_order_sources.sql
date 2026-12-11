ALTER TABLE cgs_sales_orders
 MODIFY COLUMN quotation_id BIGINT UNSIGNED NULL,
 MODIFY COLUMN created_by BIGINT UNSIGNED NULL,
 ADD COLUMN sales_source ENUM('quotation','online','direct') NOT NULL DEFAULT 'quotation',
 ADD COLUMN payment_id BIGINT UNSIGNED NULL,
 ADD UNIQUE KEY uq_sales_order_payment (payment_id),
 ADD CONSTRAINT fk_sales_order_payment FOREIGN KEY (payment_id) REFERENCES cgs_payment_requests(id),
 ADD CONSTRAINT chk_sales_order_source CHECK (
 (sales_source='quotation' AND quotation_id IS NOT NULL AND created_by IS NOT NULL)
 OR (sales_source='online' AND quotation_id IS NULL AND created_by IS NULL AND payment_id IS NOT NULL)
 OR (sales_source='direct' AND quotation_id IS NULL AND created_by IS NOT NULL)
 );
