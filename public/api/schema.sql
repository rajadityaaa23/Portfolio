-- Universal Coding Activity Heat Map Database Schema (MySQL 5.7+ / MariaDB 10.3+)
-- Import once inside cPanel phpMyAdmin for your Portfolio Heat Map database.

CREATE TABLE IF NOT EXISTS daily_platform_activity (
  platform VARCHAR(24) NOT NULL,
  activity_date DATE NOT NULL,
  activity_count INT UNSIGNED NOT NULL DEFAULT 0,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (platform, activity_date),
  KEY idx_activity_date (activity_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS platform_sync_status (
  platform VARCHAR(24) NOT NULL PRIMARY KEY,
  handle VARCHAR(80) NOT NULL,
  profile_url VARCHAR(255) NOT NULL,
  last_attempt_at DATETIME DEFAULT NULL,
  last_success_at DATETIME DEFAULT NULL,
  last_error VARCHAR(255) DEFAULT NULL,
  window_start DATE DEFAULT NULL,
  window_end DATE DEFAULT NULL,
  remote_streak INT UNSIGNED DEFAULT NULL,
  remote_active_days INT UNSIGNED DEFAULT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
