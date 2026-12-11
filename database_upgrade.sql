-- Concep FixTrack feature upgrade. Import after selecting the fixtrack database.
USE fixtrack;
ALTER TABLE repair_requests
 ADD COLUMN IF NOT EXISTS issue_category VARCHAR(80) NOT NULL DEFAULT 'Other',
 ADD COLUMN IF NOT EXISTS issue_image VARCHAR(255) NULL,
 ADD COLUMN IF NOT EXISTS contact_number VARCHAR(25) NULL,
 ADD COLUMN IF NOT EXISTS assessment TEXT NULL,
 ADD COLUMN IF NOT EXISTS estimated_price DECIMAL(10,2) NULL,
 ADD COLUMN IF NOT EXISTS estimated_duration VARCHAR(120) NULL,
 ADD COLUMN IF NOT EXISTS quotation_status ENUM('not_quoted','waiting_client','approved','rejected') NOT NULL DEFAULT 'not_quoted',
 ADD COLUMN IF NOT EXISTS service_date DATE NULL,
 ADD COLUMN IF NOT EXISTS service_time TIME NULL,
 ADD COLUMN IF NOT EXISTS service_address TEXT NULL,
 ADD COLUMN IF NOT EXISTS latitude DECIMAL(10,7) NULL,
 ADD COLUMN IF NOT EXISTS longitude DECIMAL(10,7) NULL,
 ADD COLUMN IF NOT EXISTS schedule_notes TEXT NULL,
 ADD COLUMN IF NOT EXISTS schedule_status ENUM('not_scheduled','requested','confirmed','completed','cancelled') NOT NULL DEFAULT 'not_scheduled';
CREATE TABLE IF NOT EXISTS notifications (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL,
 repair_request_id INT UNSIGNED NULL, title VARCHAR(160) NOT NULL, message VARCHAR(500) NOT NULL,
 is_read TINYINT(1) NOT NULL DEFAULT 0, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_notification_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
 CONSTRAINT fk_notification_request FOREIGN KEY(repair_request_id) REFERENCES repair_requests(id) ON DELETE SET NULL,
 INDEX idx_notification_user_read(user_id,is_read,created_at)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS activity_logs (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL,
 action VARCHAR(80) NOT NULL, description VARCHAR(500) NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_log_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
