CREATE TABLE IF NOT EXISTS cgs_shop_delivery_settings (
 id TINYINT UNSIGNED PRIMARY KEY,
 courier_enabled TINYINT(1) NOT NULL DEFAULT 0,
 collection_enabled TINYINT(1) NOT NULL DEFAULT 0,
 split_enabled TINYINT(1) NOT NULL DEFAULT 0,
 flat_ex_cents INT UNSIGNED NULL,
 free_ex_cents INT UNSIGNED NULL,
 postcode_rates TEXT NOT NULL,
 row_version INT UNSIGNED NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO cgs_shop_delivery_settings(id,postcode_rates) VALUES(1,'');
