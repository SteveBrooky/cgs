ALTER TABLE cgs_quotations
 ADD COLUMN quote_root_id BIGINT UNSIGNED NULL,
 ADD COLUMN previous_issue_id BIGINT UNSIGNED NULL,
 ADD UNIQUE KEY uq_quote_revision (quote_root_id, revision),
 ADD CONSTRAINT fk_quote_root FOREIGN KEY (quote_root_id) REFERENCES cgs_quotations(id),
 ADD CONSTRAINT fk_quote_previous FOREIGN KEY (previous_issue_id) REFERENCES cgs_quotations(id);
