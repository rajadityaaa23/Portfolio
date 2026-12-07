-- Universal Coding Activity Heat Map & GitHub Projects Archive Schema (MySQL 5.7+ / MariaDB 10.3+)
-- Import once inside cPanel phpMyAdmin for your Portfolio database.

CREATE TABLE IF NOT EXISTS daily_platform_activity (
  platform VARCHAR(24) NOT NULL,
  activity_date DATE NOT NULL,
  activity_count INT UNSIGNED NOT NULL DEFAULT 0,
  source_tier VARCHAR(32) NOT NULL DEFAULT 'public',
  first_recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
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
  last_source_tier VARCHAR(32) DEFAULT NULL,
  window_start DATE DEFAULT NULL,
  window_end DATE DEFAULT NULL,
  remote_streak INT UNSIGNED DEFAULT NULL,
  remote_active_days INT UNSIGNED DEFAULT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS platform_sync_history (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  platform VARCHAR(24) NOT NULL,
  synced_at DATETIME NOT NULL,
  source_tier VARCHAR(32) DEFAULT NULL,
  ok TINYINT(1) NOT NULL DEFAULT 1,
  error_msg VARCHAR(255) DEFAULT NULL,
  days_synced INT UNSIGNED NOT NULL DEFAULT 0,
  total_count INT UNSIGNED NOT NULL DEFAULT 0,
  KEY idx_platform_synced (platform, synced_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS portfolio_projects (
  repo_name VARCHAR(120) NOT NULL PRIMARY KEY,
  full_name VARCHAR(160) NOT NULL,
  title VARCHAR(180) NOT NULL,
  description TEXT,
  html_url VARCHAR(255) NOT NULL,
  homepage_url VARCHAR(255) DEFAULT NULL,
  primary_language VARCHAR(60) DEFAULT NULL,
  topics_json TEXT,
  stars INT UNSIGNED NOT NULL DEFAULT 0,
  pushed_at DATETIME DEFAULT NULL,
  is_visible TINYINT(1) NOT NULL DEFAULT 1,
  first_seen_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_synced_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_visible_pushed (is_visible, pushed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS linkedin_certifications (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(120) NOT NULL UNIQUE,
  title VARCHAR(180) NOT NULL,
  issuer VARCHAR(120) NOT NULL,
  issued_label VARCHAR(48) NOT NULL,
  issued_date DATE DEFAULT NULL,
  credential_id VARCHAR(80) DEFAULT NULL,
  verify_url VARCHAR(255) DEFAULT NULL,
  linkedin_post_url VARCHAR(255) DEFAULT NULL,
  linkedin_embed_urn VARCHAR(120) DEFAULT NULL,
  linkedin_profile_url VARCHAR(255) DEFAULT 'https://www.linkedin.com/in/rajadityaaa23/details/certifications/',
  pdf_url VARCHAR(255) DEFAULT NULL,
  badge_label VARCHAR(48) DEFAULT 'Verified',
  sort_order INT NOT NULL DEFAULT 100,
  is_published TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_published_order (is_published, sort_order, issued_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
