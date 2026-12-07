-- LinkedIn Verified Licenses & Certifications Schema (MySQL 5.7+ / MariaDB 10.3+)
-- Import once inside cPanel phpMyAdmin for your Portfolio database (already safe alongside schema.sql).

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

INSERT IGNORE INTO linkedin_certifications (
  slug, title, issuer, issued_label, issued_date, credential_id, verify_url,
  linkedin_post_url, linkedin_embed_urn, linkedin_profile_url, pdf_url,
  badge_label, sort_order, is_published
) VALUES (
  'az-900-azure-fundamentals',
  'AZ-900: Azure Fundamentals',
  'Microsoft',
  'Nov 25, 2026',
  '2026-11-25',
  'adxr-sF7K',
  'https://learn.microsoft.com/en-us/users/rajadityaaa23/',
  '',
  '',
  'https://www.linkedin.com/in/rajadityaaa23/details/certifications/',
  '/AZ-900_ADITYA_RAJ.pdf',
  'Verified',
  10,
  1
);
