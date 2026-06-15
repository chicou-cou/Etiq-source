-- Suivi connexions (base truc_top / utilisateurs)
-- Executer une fois dans phpMyAdmin ou via migrate_user_tracking.php

SET NAMES utf8mb4;

ALTER TABLE users
  ADD COLUMN last_login_ip VARCHAR(45) NULL AFTER last_login_at,
  ADD COLUMN last_login_user_agent VARCHAR(500) NULL AFTER last_login_ip,
  ADD COLUMN last_login_device VARCHAR(120) NULL AFTER last_login_user_agent,
  ADD COLUMN last_login_country VARCHAR(80) NULL AFTER last_login_device,
  ADD COLUMN last_login_region VARCHAR(80) NULL AFTER last_login_country,
  ADD COLUMN last_login_city VARCHAR(80) NULL AFTER last_login_region,
  ADD COLUMN last_login_latitude DECIMAL(9,6) NULL AFTER last_login_city,
  ADD COLUMN last_login_longitude DECIMAL(9,6) NULL AFTER last_login_latitude;

CREATE TABLE IF NOT EXISTS user_login_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  ip_address VARCHAR(45) NULL,
  user_agent VARCHAR(500) NULL,
  device_label VARCHAR(120) NULL,
  country VARCHAR(80) NULL,
  region VARCHAR(80) NULL,
  city VARCHAR(80) NULL,
  latitude DECIMAL(9,6) NULL,
  longitude DECIMAL(9,6) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_login_events_user_created (user_id, created_at),
  CONSTRAINT fk_login_events_user
    FOREIGN KEY (user_id) REFERENCES users(id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE user_sessions
  ADD COLUMN device_label VARCHAR(120) NULL AFTER user_agent,
  ADD COLUMN country VARCHAR(80) NULL AFTER device_label,
  ADD COLUMN region VARCHAR(80) NULL AFTER country,
  ADD COLUMN city VARCHAR(80) NULL AFTER region,
  ADD COLUMN latitude DECIMAL(9,6) NULL AFTER city,
  ADD COLUMN longitude DECIMAL(9,6) NULL AFTER latitude,
  ADD COLUMN last_seen_at DATETIME NULL AFTER expires_at;
