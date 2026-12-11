CREATE TABLE cgs_purchase_order_sales_links (
 purchase_order_id BIGINT UNSIGNED NOT NULL,
 sales_order_id BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY (purchase_order_id,sales_order_id),
 KEY idx_posl_sales (sales_order_id),
 FOREIGN KEY (purchase_order_id) REFERENCES cgs_purchase_orders(id),
 FOREIGN KEY (sales_order_id) REFERENCES cgs_sales_orders(id)
) ENGINE=InnoDB;
