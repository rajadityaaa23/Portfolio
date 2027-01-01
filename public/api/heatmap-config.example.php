<?php
/**
 * Universal Heat Map & Projects Archive Configuration Template
 *
 * RECOMMENDED FOR cPANEL SECURITY:
 * Save your live copy ABOVE the public document root at:
 *   /home/<cpanel-user>/.heatmap-config.php
 * (e.g., dirname(__DIR__, 2) . '/.heatmap-config.php' relative to /api/heatmap.php).
 * Never commit live DB passwords or tokens into Git.
 */

return array(
  'timezone' => 'Asia/Kolkata',
  'refresh_ttl_seconds' => 900, // 15 minutes
  'lazy_cooldown_seconds' => 120,
  'enable_lazy_refresh' => true,
  'max_lazy_platforms_per_request' => 2,

  // Only allow recent day corrections inside this window; anything older is permanently locked with GREATEST()
  'recent_prune_days' => 7,

  // MySQL credentials (create database + user in cPanel MySQL Databases and import public/api/schema.sql)
  'db' => array(
    'host' => '127.0.0.1',
    'port' => 3306,
    'name' => 'REPLACE_WITH_CPANEL_DB_NAME',
    'user' => 'REPLACE_WITH_CPANEL_DB_USER',
    'pass' => 'REPLACE_WITH_CPANEL_DB_PASSWORD',
  ),

  // Platform handles to aggregate
  'handles' => array(
    'github'     => 'rajadityaaa23',
    'leetcode'   => 'rajadityaaa23',
    'codeforces' => 'rajadityaaa23',
    'codechef'   => 'rajadityaaa23',
    'hackerrank' => 'rajadityaaa23',
  ),

  // Optional: Read-only GitHub Personal Access Token (scope: `read:user`)
  // Enables private + public repository contribution counts via GitHub GraphQL API.
  // Make sure "Include private contributions on my profile" is turned on in GitHub Profile settings.
  // Leave empty '' to track public GitHub contributions without any token.
  'github_token' => '',

  // GitHub project auto-sync filter (only repos tagged with this topic appear alongside curated tracks)
  'github_project_topic' => 'portfolio',
  'curated_repo_excludes' => array(
    'galaxy-green',
    'aiccm',
    'india-weather-app',
    'hospital-pharmacy-stock-system',
    'atm-program',
    'area-calculator',
    'portfolio',
    'rajadityaaa23',
  ),

  // Optional secret for protected remote cron trigger or signed fallback ingest (POST /api/heatmap.php)
  'sync_secret' => '',

  // Cache & immutable backup file paths inside public/data/
  'cache_file' => dirname(__DIR__) . '/data/heatmap-cache.json',
  'fallback_file' => dirname(__DIR__) . '/data/heatmap-fallback.json',
  'projects_cache_file' => dirname(__DIR__) . '/data/projects-cache.json',
  'projects_fallback_file' => dirname(__DIR__) . '/data/projects-fallback.json',
  'backup_dir' => dirname(__DIR__) . '/data/backups',
  'lock_file' => dirname(__DIR__) . '/data/.sync.lock',
  'projects_lock_file' => dirname(__DIR__) . '/data/backups/.projects.lock',
  'certs_lock_file' => dirname(__DIR__) . '/data/backups/.certs.lock',

  // LinkedIn Verified Certifications & Self-Hosted Admin Portal settings
  // Generate bcrypt hash via: php -r "echo password_hash('your-strong-password', PASSWORD_BCRYPT);"
  'certs_admin_password_hash' => '',
  'certs_gist_raw_url' => '',
  'certs_cache_file' => dirname(__DIR__) . '/data/certs-cache.json',
  'certs_fallback_file' => dirname(__DIR__) . '/data/certifications-fallback.json',
  'certs_upload_dir' => dirname(__DIR__) . '/certs/',
  'linkedin_certs_profile_url' => 'https://www.linkedin.com/in/rajadityaaa23/details/certifications/',

  // Allowed origins for cross-origin reads
  'cors_origins' => array(
    'https://rajadityaaa23.dev',
    'https://www.rajadityaaa23.dev',
    'http://localhost:3000',
    'http://127.0.0.1:3000',
  ),
);
