ALTER TABLE cgs_quotations ADD COLUMN discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00;
ALTER TABLE cgs_quotation_lines ADD COLUMN discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00;
