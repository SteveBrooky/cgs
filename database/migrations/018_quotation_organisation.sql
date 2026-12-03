ALTER TABLE cgs_services ADD COLUMN classification ENUM('service','extra') NOT NULL DEFAULT 'service';
