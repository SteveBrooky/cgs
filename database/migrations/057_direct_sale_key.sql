ALTER TABLE cgs_sales_orders ADD COLUMN direct_key CHAR(64) NULL, ADD UNIQUE KEY uq_direct_sale_key (direct_key);
