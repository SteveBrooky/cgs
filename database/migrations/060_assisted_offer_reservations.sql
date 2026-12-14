CREATE TABLE cgs_assisted_offer_reservations (
 draft_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 variant_id INT UNSIGNED NOT NULL,
 ordered_quantity INT UNSIGNED NOT NULL,
 quantity INT UNSIGNED NOT NULL,
 expires_at DATETIME NOT NULL COMMENT 'UTC, identical to issued review access expiry',
 PRIMARY KEY (draft_key,variant_id),
 KEY idx_offer_stock (variant_id,expires_at,draft_key),
 CONSTRAINT fk_offer_review_access FOREIGN KEY (draft_key) REFERENCES cgs_assisted_sale_review_access(draft_key) ON DELETE CASCADE,
 CONSTRAINT fk_offer_variant FOREIGN KEY (variant_id) REFERENCES cgs_variants(id),
 CONSTRAINT chk_offer_quantity CHECK (ordered_quantity > 0 AND quantity <= ordered_quantity)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
