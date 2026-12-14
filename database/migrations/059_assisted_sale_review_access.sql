CREATE TABLE cgs_assisted_sale_review_access (
 draft_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
 draft_revision BIGINT UNSIGNED NOT NULL,
 token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 account_id BIGINT UNSIGNED NOT NULL,
 customer_id BIGINT UNSIGNED NOT NULL,
 contact_id BIGINT UNSIGNED NOT NULL,
 public_snapshot JSON NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 expires_at DATETIME NOT NULL,
 UNIQUE KEY uq_assisted_review_token (token_hash),
 KEY idx_assisted_review_expiry (expires_at),
 FOREIGN KEY (draft_key) REFERENCES cgs_direct_sale_drafts(draft_key) ON DELETE CASCADE,
 FOREIGN KEY (account_id) REFERENCES cgs_shop_accounts(id),
 FOREIGN KEY (contact_id, customer_id) REFERENCES cgs_customer_contacts(id,customer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
