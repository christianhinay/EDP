CREATE DATABASE IF NOT EXISTS fixtrack CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE fixtrack;
CREATE TABLE IF NOT EXISTS users (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 full_name VARCHAR(150) NOT NULL,
 username VARCHAR(50) NOT NULL UNIQUE,
 password_hash VARCHAR(255) NOT NULL,
 role ENUM('admin','client') NOT NULL DEFAULT 'client',
 status ENUM('active','inactive') NOT NULL DEFAULT 'active',
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS clients (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL UNIQUE,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_client_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS repair_requests (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 client_id INT UNSIGNED NOT NULL,
 gadget_type VARCHAR(60) NOT NULL,
 brand VARCHAR(100) NOT NULL,
 model VARCHAR(120) NOT NULL,
 issue TEXT NOT NULL,
 issue_category VARCHAR(80) NOT NULL DEFAULT 'Other',
 issue_image VARCHAR(255) NULL,
 contact_number VARCHAR(25) NULL,
 assessment TEXT NULL,
 estimated_price DECIMAL(10,2) NULL,
 estimated_duration VARCHAR(120) NULL,
 quotation_status ENUM('not_quoted','waiting_client','approved','rejected') NOT NULL DEFAULT 'not_quoted',
 service_date DATE NULL,
 service_time TIME NULL,
 service_address TEXT NULL,
 latitude DECIMAL(10,7) NULL,
 longitude DECIMAL(10,7) NULL,
 schedule_notes TEXT NULL,
 schedule_status ENUM('not_scheduled','requested','confirmed','completed','cancelled') NOT NULL DEFAULT 'not_scheduled',
 status ENUM('pending','accepted','rejected','in_progress','completed','on_hold') NOT NULL DEFAULT 'pending',
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_request_client FOREIGN KEY(client_id) REFERENCES clients(id) ON DELETE CASCADE,
 INDEX idx_request_status(status), INDEX idx_request_created(created_at)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS activity_logs (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL,
 action VARCHAR(80) NOT NULL,
 description VARCHAR(500) NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_log_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS notifications (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL,
 repair_request_id INT UNSIGNED NULL,
 title VARCHAR(160) NOT NULL,
 message VARCHAR(500) NOT NULL,
 is_read TINYINT(1) NOT NULL DEFAULT 0,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_notification_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
 CONSTRAINT fk_notification_request FOREIGN KEY(repair_request_id) REFERENCES repair_requests(id) ON DELETE SET NULL,
 INDEX idx_notification_user_read(user_id,is_read,created_at)
) ENGINE=InnoDB;

-- ============================================================
-- Default admin account, created automatically when this file is imported.
-- This is username and password: admin / admin123
-- IMPORTANT: log in once, then change this password from the Profile page.
-- ============================================================
-- This is username and password: admin / admin123
INSERT INTO users (full_name, username, password_hash, role, status)
VALUES (
    'System Administrator',
    'admin',
    '$2y$10$DSnUsDyhZokz1acSVRL3puhwrBQ0FzzoCI28CrySAs9YP7c.k7/zO',
    'admin',
    'active'
)
ON DUPLICATE KEY UPDATE
    password_hash = '$2y$10$DSnUsDyhZokz1acSVRL3puhwrBQ0FzzoCI28CrySAs9YP7c.k7/zO',
    role = 'admin',
    status = 'active';