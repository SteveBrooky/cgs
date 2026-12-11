ALTER TABLE cgs_order_events MODIFY COLUMN actor_id BIGINT UNSIGNED NULL;
ALTER TABLE cgs_order_confirmations MODIFY COLUMN confirmed_by BIGINT UNSIGNED NULL;
ALTER TABLE cgs_stock_allocations MODIFY COLUMN updated_by BIGINT UNSIGNED NULL;
ALTER TABLE cgs_stock_allocation_events MODIFY COLUMN actor_id BIGINT UNSIGNED NULL;
