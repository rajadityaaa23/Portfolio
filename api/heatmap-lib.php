<?php
/**
 * Universal Coding Heat Map & Projects Archive Library (PHP 7.4+ / 8.x compatible)
 */

function hm_config($override = array()) {
  $defaults = array(
    'timezone' => 'Asia/Kolkata',
    'refresh_ttl_seconds' => 120,
    'lazy_cooldown_seconds' => 120,
    'enable_lazy_refresh' => true,
    'max_lazy_platforms_per_request' => 2,
    'recent_prune_days' => 7,
    'github_project_topic' => 'portfolio',
    'cache_file' => dirname(__DIR__) . '/data/heatmap-cache.json',
    'fallback_file' => dirname(__DIR__) . '/data/heatmap-fallback.json',
    'projects_cache_file' => dirname(__DIR__) . '/data/projects-cache.json',
    'projects_fallback_file' => dirname(__DIR__) . '/data/projects-fallback.json',
    'backup_dir' => dirname(__DIR__) . '/data/backups',
    'lock_file' => dirname(__DIR__) . '/data/.sync.lock',
    'projects_lock_file' => dirname(__DIR__) . '/data/backups/.projects.lock',
    'certs_lock_file' => dirname(__DIR__) . '/data/backups/.certs.lock',
    'certs_cache_file' => dirname(__DIR__) . '/data/certs-cache.json',
    'certs_fallback_file' => dirname(__DIR__) . '/data/certifications-fallback.json',
    'certs_upload_dir' => dirname(__DIR__) . '/certs/',
    'linkedin_certs_profile_url' => 'https://www.linkedin.com/in/rajadityaaa23/details/certifications/',
  );
  $examplePath = __DIR__ . '/heatmap-config.example.php';
  if (is_file($examplePath) && is_readable($examplePath)) {
    $example = include $examplePath;
    if (is_array($example)) {
      $defaults = array_replace_recursive($defaults, $example);
    }
  }
  if (is_array($override) && !empty($override)) {
    $defaults = array_replace_recursive($defaults, $override);
  }
  if ((int) $defaults['max_lazy_platforms_per_request'] < 1) {
    $defaults['max_lazy_platforms_per_request'] = 2;
  }
  if ((int) $defaults['lazy_cooldown_seconds'] < 1) {
    $defaults['lazy_cooldown_seconds'] = 120;
  }
  if ((int) $defaults['refresh_ttl_seconds'] < 60) {
    $defaults['refresh_ttl_seconds'] = 120;
  }
  if (empty($defaults['lock_file'])) {
    $defaults['lock_file'] = dirname(__DIR__) . '/data/.sync.lock';
  }
  if (empty($defaults['projects_lock_file'])) {
    $defaults['projects_lock_file'] = dirname(__DIR__) . '/data/backups/.projects.lock';
  }
  if (empty($defaults['certs_lock_file'])) {
    $defaults['certs_lock_file'] = dirname(__DIR__) . '/data/backups/.certs.lock';
  }
  return $defaults;
}

function hm_load_config() {
  // Priority 1: Outside webroot (/home/<user>/.heatmap-config.php)
  $outside = dirname(__DIR__, 2) . '/.heatmap-config.php';
  // Priority 2: Protected inside /api/.heatmap-config.php (blocked by .htaccess)
  $local = __DIR__ . '/.heatmap-config.php';

  $override = array();
  if (is_file($outside) && is_readable($outside)) {
    $loaded = include $outside;
    if (is_array($loaded)) {
      $override = $loaded;
    }
  } elseif (is_file($local) && is_readable($local)) {
    $loaded = include $local;
    if (is_array($loaded)) {
      $override = $loaded;
    }
  }

  $cfg = hm_config($override);

  $envMap = array(
    'HM_DB_HOST'     => array('db', 'host'),
    'HM_DB_NAME'     => array('db', 'name'),
    'HM_DB_USER'     => array('db', 'user'),
    'HM_DB_PASS'     => array('db', 'pass'),
    'HM_GH_TOKEN'          => array('github_token'),
    'HM_SYNC_SECRET'       => array('sync_secret'),
    'HM_CERTS_ADMIN_HASH'  => array('certs_admin_password_hash'),
    'HM_CERTS_GIST_URL'    => array('certs_gist_raw_url'),
  );
  foreach ($envMap as $envKey => $path) {
    $val = getenv($envKey);
    if ($val !== false && $val !== '') {
      if (count($path) === 2) {
        $cfg[$path[0]][$path[1]] = $val;
      } else {
        $cfg[$path[0]] = $val;
      }
    }
  }

  return $cfg;
}

function hm_db_is_configured($cfg) {
  if (empty($cfg['db']['name']) || empty($cfg['db']['user'])) {
    return false;
  }
  if (strpos((string) $cfg['db']['name'], 'REPLACE_WITH_') === 0) {
    return false;
  }
  if (strpos((string) $cfg['db']['user'], 'REPLACE_WITH_') === 0) {
    return false;
  }
  return true;
}

function hm_pdo($cfg) {
  if (!hm_db_is_configured($cfg) || !class_exists('PDO')) {
    return null;
  }
  $host = isset($cfg['db']['host']) ? $cfg['db']['host'] : '127.0.0.1';
  $port = isset($cfg['db']['port']) ? (int) $cfg['db']['port'] : 3306;
  $name = $cfg['db']['name'];
  $dsn = 'mysql:host=' . $host . ';port=' . $port . ';dbname=' . $name . ';charset=utf8mb4';
  try {
    $pdo = new PDO($dsn, $cfg['db']['user'], (string) $cfg['db']['pass'], array(
      PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
      PDO::ATTR_TIMEOUT            => 4,
    ));
    hm_ensure_schema($pdo);
    return $pdo;
  } catch (\Throwable $e) {
    return null;
  }
}

function hm_baseline_certs($defaultProfile = 'https://www.linkedin.com/in/rajadityaaa23/details/certifications/') {
  return array(
    array(
      'slug' => 'salesforce-ai-data-cloud-master',
      'title' => 'Salesforce AI and Data Cloud Master',
      'issuer' => 'nasscom',
      'issued_label' => 'Nov 2026',
      'issued_date' => '2026-11-01',
      'credential_id' => 'FSP/2026/11/10542463',
      'verify_url' => '',
      'linkedin_post_url' => '',
      'linkedin_embed_urn' => '',
      'linkedin_profile_url' => $defaultProfile,
      'pdf_url' => '',
      'badge_label' => 'Gold · Verified',
      'sort_order' => 10,
    ),
    array(
      'slug' => 'az-900-azure-fundamentals',
      'title' => 'AZ-900: Azure Fundamentals',
      'issuer' => 'Microsoft',
      'issued_label' => 'Nov 25, 2026',
      'issued_date' => '2026-11-25',
      'credential_id' => 'adxr-sF7K',
      'verify_url' => 'https://learn.microsoft.com/en-us/users/rajadityaaa23/',
      'linkedin_post_url' => '',
      'linkedin_embed_urn' => '',
      'linkedin_profile_url' => $defaultProfile,
      'pdf_url' => '/AZ-900_ADITYA_RAJ.pdf',
      'badge_label' => 'Verified',
      'sort_order' => 20,
    ),
    array(
      'slug' => 'enterprise-design-thinking-co-creator',
      'title' => 'Enterprise Design Thinking Co-Creator',
      'issuer' => 'IBM',
      'issued_label' => 'Nov 19, 2026',
      'issued_date' => '2026-11-19',
      'credential_id' => 'c282ae3e-f20b-4e51-8101-33c51ce2389c',
      'verify_url' => 'https://www.credly.com/badges/c282ae3e-f20b-4e51-8101-33c51ce2389c',
      'linkedin_post_url' => '',
      'linkedin_embed_urn' => '',
      'linkedin_profile_url' => $defaultProfile,
      'pdf_url' => '/certs/ibm-enterprise-design-thinking-co-creator.pdf',
      'badge_label' => 'Verified',
      'sort_order' => 30,
    ),
    array(
      'slug' => 'enterprise-design-thinking-practitioner',
      'title' => 'Enterprise Design Thinking Practitioner',
      'issuer' => 'IBM',
      'issued_label' => 'Nov 18, 2026',
      'issued_date' => '2026-11-18',
      'credential_id' => 'ccf7eed9-8bd5-4998-88cc-dc6d1a497e53',
      'verify_url' => 'https://www.credly.com/badges/ccf7eed9-8bd5-4998-88cc-dc6d1a497e53',
      'linkedin_post_url' => '',
      'linkedin_embed_urn' => '',
      'linkedin_profile_url' => $defaultProfile,
      'pdf_url' => '/certs/ibm-enterprise-design-thinking-practitioner.pdf',
      'badge_label' => 'Verified',
      'sort_order' => 40,
    ),
    array(
      'slug' => 'hackerrank-problem-solving-intermediate',
      'title' => 'Problem Solving (Intermediate)',
      'issuer' => 'HackerRank',
      'issued_label' => 'Nov 17, 2026',
      'issued_date' => '2026-11-17',
      'credential_id' => 'A65129533CAC',
      'verify_url' => 'https://www.hackerrank.com/certificates/a65129533cac',
      'linkedin_post_url' => '',
      'linkedin_embed_urn' => '',
      'linkedin_profile_url' => $defaultProfile,
      'pdf_url' => '/certs/hackerrank-problem-solving-intermediate.pdf',
      'badge_label' => 'Verified',
      'sort_order' => 50,
    ),
    array(
      'slug' => 'hackerrank-problem-solving-basic',
      'title' => 'Problem Solving (Basic)',
      'issuer' => 'HackerRank',
      'issued_label' => 'Nov 17, 2026',
      'issued_date' => '2026-11-17',
      'credential_id' => '0983B1D4F9B2',
      'verify_url' => 'https://www.hackerrank.com/certificates/0983b1d4f9b2',
      'linkedin_post_url' => '',
      'linkedin_embed_urn' => '',
      'linkedin_profile_url' => $defaultProfile,
      'pdf_url' => '/certs/hackerrank-problem-solving-basic.pdf',
      'badge_label' => 'Verified',
      'sort_order' => 60,
    ),
    array(
      'slug' => 'how-to-write-and-publish-a-scientific-paper',
      'title' => 'How to Write and Publish a Scientific Paper (Project-Centered Course)',
      'issuer' => 'École Polytechnique',
      'issued_label' => 'Oct 21, 2026',
      'issued_date' => '2026-10-21',
      'credential_id' => 'MFP33RFRMX9R',
      'verify_url' => 'https://www.coursera.org/account/accomplishments/verify/MFP33RFRMX9R',
      'linkedin_post_url' => '',
      'linkedin_embed_urn' => '',
      'linkedin_profile_url' => $defaultProfile,
      'pdf_url' => '',
      'badge_label' => 'Verified',
      'sort_order' => 70,
    ),
  );
}

function hm_ensure_certs_schema($pdo, $seedDefault = false) {
  static $certsChecked = false;
  if (!$pdo) {
    return;
  }
  if (!$certsChecked) {
    $certsChecked = true;
    try {
      $pdo->exec("CREATE TABLE IF NOT EXISTS linkedin_certifications (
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
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (\Throwable $e) {
      // Non-fatal if DB lacks CREATE TABLE privileges
    }
  }
  if ($seedDefault) {
    try {
      $cnt = (int) $pdo->query('SELECT COUNT(*) FROM linkedin_certifications')->fetchColumn();
      $onlyOldAzSeed = false;
      if ($cnt === 1) {
        $soleSlug = (string) $pdo->query('SELECT slug FROM linkedin_certifications LIMIT 1')->fetchColumn();
        $onlyOldAzSeed = ($soleSlug === 'az-900-azure-fundamentals');
      }
      if ($cnt === 0 || $onlyOldAzSeed) {
        if ($onlyOldAzSeed) {
          $pdo->exec("UPDATE linkedin_certifications SET sort_order = 20 WHERE slug = 'az-900-azure-fundamentals' AND sort_order = 10");
        }
        $stmt = $pdo->prepare(
          'INSERT IGNORE INTO linkedin_certifications
            (slug, title, issuer, issued_label, issued_date, credential_id, verify_url, linkedin_post_url, linkedin_embed_urn, linkedin_profile_url, pdf_url, badge_label, sort_order, is_published)
           VALUES (:slug, :title, :issuer, :ilabel, :idate, :cid, :vurl, :purl, :eurn, :prof, :pdf, :badge, :sord, 1)'
        );
        foreach (hm_baseline_certs() as $seed) {
          $stmt->execute(array(
            ':slug' => $seed['slug'],
            ':title' => $seed['title'],
            ':issuer' => $seed['issuer'],
            ':ilabel' => $seed['issued_label'],
            ':idate' => $seed['issued_date'],
            ':cid' => $seed['credential_id'],
            ':vurl' => $seed['verify_url'],
            ':purl' => $seed['linkedin_post_url'],
            ':eurn' => $seed['linkedin_embed_urn'],
            ':prof' => $seed['linkedin_profile_url'],
            ':pdf' => $seed['pdf_url'],
            ':badge' => $seed['badge_label'],
            ':sord' => $seed['sort_order'],
          ));
        }
      } else {
        $pdo->exec("UPDATE linkedin_certifications SET issued_label = 'Oct 21, 2026', issued_date = '2026-10-21', credential_id = 'MFP33RFRMX9R', verify_url = 'https://www.coursera.org/account/accomplishments/verify/MFP33RFRMX9R' WHERE slug = 'how-to-write-and-publish-a-scientific-paper' AND credential_id = 'MFP33RFRMX6R' AND (verify_url IS NULL OR verify_url = '')");
      }
    } catch (\Throwable $e) {
    }
  }
}

function hm_ensure_schema($pdo) {
  static $checked = false;
  if ($checked) {
    return;
  }
  $checked = true;
  try {
    $colCheck = $pdo->query("SHOW COLUMNS FROM daily_platform_activity LIKE 'source_tier'")->fetch();
    if (!$colCheck) {
      $pdo->exec("ALTER TABLE daily_platform_activity ADD COLUMN source_tier VARCHAR(32) NOT NULL DEFAULT 'public', ADD COLUMN first_recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP");
    }
    $stCheck = $pdo->query("SHOW COLUMNS FROM platform_sync_status LIKE 'last_source_tier'")->fetch();
    if (!$stCheck) {
      $pdo->exec("ALTER TABLE platform_sync_status ADD COLUMN last_source_tier VARCHAR(32) DEFAULT NULL");
    }
  } catch (\Throwable $e) {
  }
  try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS platform_sync_history (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      platform VARCHAR(24) NOT NULL,
      synced_at DATETIME NOT NULL,
      source_tier VARCHAR(32) DEFAULT NULL,
      ok TINYINT(1) NOT NULL DEFAULT 1,
      error_msg VARCHAR(255) DEFAULT NULL,
      days_synced INT UNSIGNED NOT NULL DEFAULT 0,
      total_count INT UNSIGNED NOT NULL DEFAULT 0,
      KEY idx_platform_synced (platform, synced_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS portfolio_projects (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  } catch (\Throwable $e) {
    // Non-fatal if user DB already imported complete schema or lacks DDL privileges
  }
  hm_ensure_certs_schema($pdo, false);
}

function hm_source_rank($tier) {
  $map = array(
    'graphql-private+public' => 30,
    'graphql-public'         => 20,
    'graphql'                => 20,
    'rest-api'               => 20,
    'profile-stats'          => 15,
    'public-contributions'   => 10,
    'public'                 => 10,
  );
  $k = strtolower((string) $tier);
  return isset($map[$k]) ? $map[$k] : 10;
}

function hm_normalize_date($raw) {
  if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', trim((string) $raw), $m)) {
    return sprintf('%04d-%02d-%02d', (int) $m[1], (int) $m[2], (int) $m[3]);
  }
  return null;
}

function hm_is_public_ipv4($ip) {
  $ip = trim((string) $ip);
  if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
    return false;
  }
  $parts = explode('.', $ip);
  if (count($parts) !== 4) {
    return false;
  }
  $a = (int) $parts[0];
  $b = (int) $parts[1];
  // Block 0.0.0.0/8 ("this network"), 127.0.0.0/8 (loopback), 169.254.0.0/16 (link-local),
  // 100.64.0.0/10 (Carrier-Grade NAT RFC 6598), and 224.0.0.0/4+ (multicast/reserved)
  if ($a === 0 || $a === 127 || ($a === 169 && $b === 254) || ($a === 100 && $b >= 64 && $b <= 127) || $a >= 224) {
    return false;
  }
  return true;
}

function hm_resolve_ipv4($host) {
  static $cache = array();
  $host = trim((string) $host);
  if ($host === '' || preg_match('/[\r\n\s]/', $host)) {
    return array();
  }
  $lower = strtolower($host);
  if (isset($cache[$lower])) {
    return $cache[$lower];
  }
  $clean = trim($host, '[]');
  if (filter_var($clean, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
    $cache[$lower] = hm_is_public_ipv4($clean) ? array($clean) : array();
    return $cache[$lower];
  }
  if (filter_var($clean, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
    $cache[$lower] = array();
    return $cache[$lower];
  }

  $ips = array();
  if (function_exists('dns_get_record')) {
    $records = @dns_get_record($host, DNS_A);
    if (is_array($records)) {
      foreach ($records as $rec) {
        if (!empty($rec['ip']) && filter_var($rec['ip'], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
          if (!hm_is_public_ipv4($rec['ip'])) {
            $cache[$lower] = array();
            return array();
          }
          if (!in_array($rec['ip'], $ips, true)) {
            $ips[] = $rec['ip'];
          }
        }
      }
    }
  }
  if (empty($ips) && function_exists('gethostbynamel')) {
    $list = @gethostbynamel($host);
    if (is_array($list)) {
      foreach ($list as $ip) {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
          if (!hm_is_public_ipv4($ip)) {
            $cache[$lower] = array();
            return array();
          }
          if (!in_array($ip, $ips, true)) {
            $ips[] = $ip;
          }
        }
      }
    }
  }
  if (empty($ips) && function_exists('gethostbyname')) {
    $ip = @gethostbyname($host);
    if ($ip !== $host && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
      if (!hm_is_public_ipv4($ip)) {
        $cache[$lower] = array();
        return array();
      }
      $ips[] = $ip;
    }
  }

  $cache[$lower] = $ips;
  return $ips;
}

function hm_resolve_redirect_url($baseUrl, $location) {
  $location = trim(str_replace(array("\r", "\n"), '', (string) $location));
  if ($location === '') {
    return '';
  }
  if (preg_match('#^https?://#i', $location)) {
    return $location;
  }
  $base = @parse_url($baseUrl);
  if (!is_array($base) || empty($base['scheme']) || empty($base['host'])) {
    return '';
  }
  $scheme = strtolower($base['scheme']);
  if (strpos($location, '//') === 0) {
    return $scheme . ':' . $location;
  }
  $portPart = !empty($base['port']) ? (':' . (int) $base['port']) : '';
  $origin = $scheme . '://' . $base['host'] . $portPart;
  if (strpos($location, '/') === 0) {
    return $origin . $location;
  }
  if (strpos($location, '?') === 0) {
    $basePath = !empty($base['path']) ? $base['path'] : '/';
    return $origin . $basePath . $location;
  }
  $basePath = !empty($base['path']) ? $base['path'] : '/';
  if (substr($basePath, -1) === '/') {
    $dir = $basePath;
  } else {
    $dn = str_replace('\\', '/', dirname($basePath));
    $dir = ($dn === '/' || $dn === '.') ? '/' : (rtrim($dn, '/') . '/');
  }
  return $origin . $dir . $location;
}

function hm_decode_chunked($data) {
  $data = (string) $data;
  $out = '';
  $pos = 0;
  $len = strlen($data);
  while ($pos < $len) {
    $eol = strpos($data, "\r\n", $pos);
    $eolLen = 2;
    if ($eol === false) {
      $eol = strpos($data, "\n", $pos);
      $eolLen = 1;
    }
    if ($eol === false) {
      break;
    }
    $hexLine = substr($data, $pos, $eol - $pos);
    $semi = strpos($hexLine, ';');
    if ($semi !== false) {
      $hexLine = substr($hexLine, 0, $semi);
    }
    $hexTrim = trim($hexLine);
    if ($hexTrim === '' || !preg_match('/^[0-9a-fA-F]+$/', $hexTrim)) {
      break;
    }
    $chunkSize = (int) hexdec($hexTrim);
    $pos = $eol + $eolLen;
    if ($chunkSize <= 0) {
      break;
    }
    if ($pos + $chunkSize > $len) {
      $out .= substr($data, $pos);
      break;
    }
    $out .= substr($data, $pos, $chunkSize);
    $pos += $chunkSize;
    if ($pos + 2 <= $len && substr($data, $pos, 2) === "\r\n") {
      $pos += 2;
    } elseif ($pos + 1 <= $len && substr($data, $pos, 1) === "\n") {
      $pos += 1;
    }
  }
  return $out;
}

function hm_curl_single_hop($url, $method, $reqHeaders, $body, $timeout, $pinIp) {
  $parts = @parse_url($url);
  $scheme = (is_array($parts) && !empty($parts['scheme'])) ? strtolower($parts['scheme']) : 'https';
  $host = (is_array($parts) && !empty($parts['host'])) ? $parts['host'] : '';
  $port = (is_array($parts) && !empty($parts['port'])) ? (int) $parts['port'] : ($scheme === 'https' ? 443 : 80);

  $ch = curl_init($url);
  if ($ch === false) {
    return array('res' => false, 'status' => 0, 'err' => 'curl_init failed', 'location' => '');
  }
  $respHeaders = array();
  curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
  curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
  curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 4);
  curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
  curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
  curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
  if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTP') && defined('CURLPROTO_HTTPS')) {
    curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
  }
  if (defined('CURLOPT_REDIR_PROTOCOLS') && defined('CURLPROTO_HTTP') && defined('CURLPROTO_HTTPS')) {
    curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
  }
  if (defined('CURLOPT_MAXFILESIZE')) {
    curl_setopt($ch, CURLOPT_MAXFILESIZE, 5 * 1024 * 1024);
  }
  curl_setopt($ch, CURLOPT_HTTPHEADER, $reqHeaders);
  curl_setopt($ch, CURLOPT_ENCODING, '');
  curl_setopt($ch, CURLOPT_HEADERFUNCTION, function ($chHandle, $headerLine) use (&$respHeaders) {
    $respHeaders[] = $headerLine;
    return strlen($headerLine);
  });
  if (defined('CURLOPT_IPRESOLVE') && defined('CURL_IPRESOLVE_V4')) {
    curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
  }
  if (defined('CURLOPT_DNS_USE_GLOBAL_CACHE')) {
    curl_setopt($ch, CURLOPT_DNS_USE_GLOBAL_CACHE, false);
  }
  if (defined('CURLOPT_NOSIGNAL')) {
    curl_setopt($ch, CURLOPT_NOSIGNAL, 1);
  }
  if ($pinIp !== '' && $host !== '' && defined('CURLOPT_RESOLVE')) {
    curl_setopt($ch, CURLOPT_RESOLVE, array($host . ':' . $port . ':' . $pinIp));
  }
  if (strtoupper($method) === 'POST') {
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, (string) $body);
  }

  $res = curl_exec($ch);
  $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
  $err = curl_error($ch);
  curl_close($ch);

  $location = '';
  foreach ($respHeaders as $hLine) {
    if (preg_match('/^Location:\s*(.+)$/i', trim($hLine), $lm)) {
      $location = trim($lm[1]);
    }
  }
  return array(
    'res' => $res,
    'status' => $status,
    'err' => $err,
    'location' => $location,
  );
}

function hm_http_request($url, $method = 'GET', $headers = array(), $body = null, $timeout = 10) {
  $ua = 'Mozilla/5.0 (compatible; AdityaPortfolioSync/1.0)';
  $timeout = max(2, (int) $timeout);
  $maxBytes = 5 * 1024 * 1024;
  $hasUa = false;
  $cleanHeaders = array();
  if (is_array($headers)) {
    foreach ($headers as $h) {
      $hStr = trim(str_replace(array("\r", "\n"), '', (string) $h));
      if ($hStr === '') {
        continue;
      }
      if (stripos($hStr, 'user-agent:') === 0) {
        $hasUa = true;
      }
      $cleanHeaders[] = $hStr;
    }
  }
  $reqHeaders = $hasUa ? $cleanHeaders : array_merge(array('User-Agent: ' . $ua), $cleanHeaders);
  $lastError = '';

  $url = trim(str_replace(array("\r", "\n"), '', (string) $url));
  $initParts = @parse_url($url);
  $initScheme = (is_array($initParts) && !empty($initParts['scheme'])) ? strtolower($initParts['scheme']) : '';
  $initHost = (is_array($initParts) && !empty($initParts['host'])) ? $initParts['host'] : '';
  if (($initScheme !== 'http' && $initScheme !== 'https') || $initHost === '') {
    return array('ok' => false, 'status' => 0, 'error' => 'Invalid URL', 'body' => '');
  }
  $initIps = hm_resolve_ipv4($initHost);
  if (empty($initIps)) {
    return array('ok' => false, 'status' => 0, 'error' => 'Blocked or unresolvable host', 'body' => '');
  }

  // Layer 1: PHP IPv4 pre-resolution + cURL CURLOPT_RESOLVE with manual up to 3-hop redirects
  if (function_exists('curl_init')) {
    $currentUrl = $url;
    $currentMethod = strtoupper((string) $method);
    $currentBody = $body;

    for ($hop = 0; $hop <= 3; $hop++) {
      $parts = @parse_url($currentUrl);
      $scheme = (is_array($parts) && !empty($parts['scheme'])) ? strtolower($parts['scheme']) : '';
      $host = (is_array($parts) && !empty($parts['host'])) ? $parts['host'] : '';
      if (($scheme !== 'http' && $scheme !== 'https') || $host === '') {
        return array('ok' => false, 'status' => 0, 'error' => 'Invalid URL', 'body' => '');
      }

      $ips = hm_resolve_ipv4($host);
      if (empty($ips)) {
        return array('ok' => false, 'status' => 0, 'error' => 'Blocked or unresolvable host', 'body' => '');
      }
      $firstIp = $ips[0];
      $hopRes = hm_curl_single_hop($currentUrl, $currentMethod, $reqHeaders, $currentBody, $timeout, $firstIp);

      if (($hopRes['res'] === false || $hopRes['status'] === 0) && count($ips) > 1) {
        $hopRes = hm_curl_single_hop($currentUrl, $currentMethod, $reqHeaders, $currentBody, $timeout, $ips[1]);
      }

      if ($hopRes['res'] === false || $hopRes['status'] === 0) {
        $lastError = ($hopRes['err'] !== '') ? $hopRes['err'] : 'cURL failure';
        break;
      }

      if ($hopRes['status'] >= 300 && $hopRes['status'] < 400 && $hopRes['location'] !== '') {
        if ($hop >= 3) {
          return array(
            'ok' => false,
            'status' => $hopRes['status'],
            'error' => 'cURL redirect limit exceeded',
            'body' => (string) $hopRes['res'],
          );
        }
        $nextUrl = hm_resolve_redirect_url($currentUrl, $hopRes['location']);
        $nextParts = @parse_url($nextUrl);
        $nextScheme = (is_array($nextParts) && !empty($nextParts['scheme'])) ? strtolower($nextParts['scheme']) : '';
        $nextHost = (is_array($nextParts) && !empty($nextParts['host'])) ? $nextParts['host'] : '';
        if (($nextScheme !== 'http' && $nextScheme !== 'https') || $nextHost === '') {
          return array(
            'ok' => false,
            'status' => $hopRes['status'],
            'error' => 'Invalid redirect target',
            'body' => '',
          );
        }
        $nextIps = hm_resolve_ipv4($nextHost);
        if (empty($nextIps)) {
          return array(
            'ok' => false,
            'status' => $hopRes['status'],
            'error' => 'Blocked redirect target',
            'body' => '',
          );
        }
        if ($hopRes['status'] === 303 || (($hopRes['status'] === 301 || $hopRes['status'] === 302) && $currentMethod === 'POST')) {
          $currentMethod = 'GET';
          $currentBody = null;
        }
        $currentUrl = $nextUrl;
        continue;
      }

      $bodyStr = (string) $hopRes['res'];
      if (strlen($bodyStr) > $maxBytes) {
        return array('ok' => false, 'status' => $hopRes['status'], 'error' => 'Response exceeds 5 MB limit', 'body' => '');
      }

      return array(
        'ok' => ($hopRes['status'] >= 200 && $hopRes['status'] < 300),
        'status' => $hopRes['status'],
        'error' => '',
        'body' => $bodyStr,
      );
    }
  }

  // Layer 2: PHP file_get_contents() stream context fallback (manual redirects, no automatic follow_location)
  $streamHeaders = $reqHeaders;
  $streamHeaders[] = 'Connection: close';
  $currentUrl = $url;
  $currentMethod = strtoupper((string) $method);
  $currentBody = $body;

  for ($hop = 0; $hop <= 3; $hop++) {
    $parts = @parse_url($currentUrl);
    $scheme = (is_array($parts) && !empty($parts['scheme'])) ? strtolower($parts['scheme']) : '';
    $host = (is_array($parts) && !empty($parts['host'])) ? $parts['host'] : '';
    if (($scheme !== 'http' && $scheme !== 'https') || $host === '') {
      return array('ok' => false, 'status' => 0, 'error' => 'Invalid URL', 'body' => '');
    }
    $ips = hm_resolve_ipv4($host);
    if (empty($ips)) {
      return array('ok' => false, 'status' => 0, 'error' => 'Blocked or unresolvable host', 'body' => '');
    }

    $opts = array(
      'http' => array(
        'method'           => $currentMethod,
        'header'           => implode("\r\n", $streamHeaders) . "\r\n",
        'timeout'          => $timeout,
        'protocol_version' => '1.1',
        'ignore_errors'    => true,
        'follow_location'  => 0,
        'max_redirects'    => 0,
      ),
      'ssl' => array(
        'verify_peer'      => true,
        'verify_peer_name' => true,
        'SNI_enabled'      => true,
      ),
    );
    if ($currentBody !== null && $currentMethod !== 'GET' && $currentMethod !== 'HEAD') {
      $opts['http']['content'] = (string) $currentBody;
    }
    $http_response_header = array();
    $ctx = stream_context_create($opts);
    $res = @file_get_contents($currentUrl, false, $ctx, 0, $maxBytes + 1);
    $status = 0;
    $isGzip = false;
    $location = '';
    if (isset($http_response_header) && is_array($http_response_header)) {
      foreach ($http_response_header as $hLine) {
        if (preg_match('/^HTTP\/\S+\s+(\d{3})/', $hLine, $m)) {
          $status = (int) $m[1];
          $isGzip = false;
          $location = '';
        } elseif (stripos($hLine, 'content-encoding:') === 0 && stripos($hLine, 'gzip') !== false) {
          $isGzip = true;
        } elseif (preg_match('/^Location:\s*(.+)$/i', trim($hLine), $lm)) {
          $location = trim($lm[1]);
        }
      }
    }
    if ($res === false || $status <= 0) {
      break;
    }
    $bodyStr = (string) $res;
    if (strlen($bodyStr) > $maxBytes) {
      return array('ok' => false, 'status' => $status, 'error' => 'Response exceeds 5 MB limit', 'body' => '');
    }
    if (($isGzip || substr($bodyStr, 0, 2) === "\x1f\x8b") && function_exists('gzdecode')) {
      $decoded = @gzdecode($bodyStr);
      if ($decoded !== false) {
        $bodyStr = $decoded;
      }
    }
    if ($status >= 300 && $status < 400 && $location !== '') {
      if ($hop >= 3) {
        return array('ok' => false, 'status' => $status, 'error' => 'Stream redirect limit exceeded', 'body' => '');
      }
      $nextUrl = hm_resolve_redirect_url($currentUrl, $location);
      $nextParts = @parse_url($nextUrl);
      $nextScheme = (is_array($nextParts) && !empty($nextParts['scheme'])) ? strtolower($nextParts['scheme']) : '';
      $nextHost = (is_array($nextParts) && !empty($nextParts['host'])) ? $nextParts['host'] : '';
      if (($nextScheme !== 'http' && $nextScheme !== 'https') || $nextHost === '' || empty(hm_resolve_ipv4($nextHost))) {
        return array('ok' => false, 'status' => $status, 'error' => 'Blocked or invalid redirect target', 'body' => '');
      }
      if ($status === 303 || (($status === 301 || $status === 302) && $currentMethod === 'POST')) {
        $currentMethod = 'GET';
        $currentBody = null;
      }
      $currentUrl = $nextUrl;
      continue;
    }
    return array(
      'ok'     => ($status >= 200 && $status < 300),
      'status' => $status,
      'error'  => '',
      'body'   => $bodyStr,
    );
  }
  if ($lastError === '') {
    $lastError = 'HTTP stream request failed';
  }

  // Layer 3: Direct stream_socket_client() IPv4 fallback with 3-hop redirects, chunked decoding, and gzdecode
  if (function_exists('stream_socket_client')) {
    $currentUrl = $url;
    $currentMethod = strtoupper((string) $method);
    $currentBody = $body;

    for ($hop = 0; $hop <= 3; $hop++) {
      $parts = @parse_url($currentUrl);
      $scheme = (is_array($parts) && !empty($parts['scheme'])) ? strtolower($parts['scheme']) : '';
      $host = (is_array($parts) && !empty($parts['host'])) ? $parts['host'] : '';
      if (($scheme !== 'http' && $scheme !== 'https') || $host === '') {
        return array('ok' => false, 'status' => 0, 'error' => 'Invalid URL', 'body' => '');
      }
      $port = !empty($parts['port']) ? (int) $parts['port'] : ($scheme === 'https' ? 443 : 80);
      $ips = hm_resolve_ipv4($host);
      if (empty($ips)) {
        return array('ok' => false, 'status' => 0, 'error' => 'Blocked or unresolvable host', 'body' => '');
      }

      $sock = false;
      $connectErr = '';
      $maxIps = min(2, count($ips));
      for ($i = 0; $i < $maxIps; $i++) {
        $ip = $ips[$i];
        $remote = ($scheme === 'https' ? 'ssl://' : 'tcp://') . $ip . ':' . $port;
        $sockCtx = stream_context_create(array(
          'ssl' => array(
            'verify_peer'      => true,
            'verify_peer_name' => true,
            'peer_name'        => $host,
            'SNI_enabled'      => true,
          ),
        ));
        $errno = 0;
        $errstr = '';
        $sock = @stream_socket_client($remote, $errno, $errstr, min(4, $timeout), STREAM_CLIENT_CONNECT, $sockCtx);
        if ($sock !== false) {
          break;
        }
        $connectErr = $errstr ? $errstr : ('Socket error ' . $errno);
      }

      if ($sock === false) {
        $lastError = $connectErr ?: 'Socket connect failed';
        break;
      }

      @stream_set_timeout($sock, $timeout);
      $reqPath = (!empty($parts['path']) ? $parts['path'] : '/') . (!empty($parts['query']) ? ('?' . $parts['query']) : '');
      $reqPath = str_replace(array("\r", "\n"), '', $reqPath);
      $isDefaultPort = (($scheme === 'https' && $port === 443) || ($scheme === 'http' && $port === 80));
      $hostHeader = str_replace(array("\r", "\n"), '', $host) . ($isDefaultPort ? '' : (':' . $port));

      $reqLines = array(
        $currentMethod . ' ' . $reqPath . ' HTTP/1.1',
        'Host: ' . $hostHeader,
        'User-Agent: ' . $ua,
        'Accept-Encoding: identity',
        'Connection: close',
      );
      foreach ($cleanHeaders as $h) {
        $lowerH = strtolower($h);
        if (strpos($lowerH, 'host:') === 0 || strpos($lowerH, 'user-agent:') === 0 || strpos($lowerH, 'connection:') === 0 || strpos($lowerH, 'accept-encoding:') === 0 || strpos($lowerH, 'content-length:') === 0) {
          continue;
        }
        $reqLines[] = $h;
      }
      $payloadStr = '';
      if ($currentBody !== null && $currentMethod !== 'GET' && $currentMethod !== 'HEAD') {
        $payloadStr = (string) $currentBody;
        $reqLines[] = 'Content-Length: ' . strlen($payloadStr);
      }
      $rawReq = implode("\r\n", $reqLines) . "\r\n\r\n" . $payloadStr;

      $written = 0;
      $totalLen = strlen($rawReq);
      $writeFailed = false;
      while ($written < $totalLen) {
        $n = @fwrite($sock, substr($rawReq, $written));
        if ($n === false || $n === 0) {
          $writeFailed = true;
          break;
        }
        $written += $n;
      }
      if ($writeFailed) {
        @fclose($sock);
        $lastError = 'Socket write failed';
        break;
      }

      $rawResp = '';
      $timedOut = false;
      $tooLarge = false;
      while (!feof($sock)) {
        $chunk = @fread($sock, 8192);
        if ($chunk === false) {
          break;
        }
        if ($chunk === '') {
          $meta = @stream_get_meta_data($sock);
          if (!empty($meta['timed_out'])) {
            $timedOut = true;
            break;
          }
          continue;
        }
        if (strlen($rawResp) + strlen($chunk) > $maxBytes) {
          $tooLarge = true;
          break;
        }
        $rawResp .= $chunk;
      }
      @fclose($sock);

      if ($tooLarge) {
        return array('ok' => false, 'status' => 0, 'error' => 'Socket response exceeds 5 MB limit', 'body' => '');
      }
      if ($timedOut || $rawResp === '') {
        $lastError = $timedOut ? 'Socket read timed out' : 'Empty socket response';
        break;
      }

      // Strip informational 100 Continue block if present
      $rawResp = preg_replace('/^HTTP\/\d\.\d\s+100\b.*?\r?\n\r?\n/s', '', $rawResp);
      $sepPos = strpos($rawResp, "\r\n\r\n");
      $sepLen = 4;
      if ($sepPos === false) {
        $sepPos = strpos($rawResp, "\n\n");
        $sepLen = 2;
      }
      if ($sepPos === false) {
        $lastError = 'Malformed HTTP socket response';
        break;
      }

      $hdrBlock = substr($rawResp, 0, $sepPos);
      $respBody = substr($rawResp, $sepPos + $sepLen);
      $hdrLines = preg_split('/\r?\n/', $hdrBlock);
      $sockStatus = 0;
      $sockLocation = '';
      $isChunked = false;
      $isRespGzip = false;

      if (is_array($hdrLines)) {
        foreach ($hdrLines as $idx => $line) {
          if ($idx === 0 && preg_match('/^HTTP\/\S+\s+(\d{3})/', trim($line), $sm)) {
            $sockStatus = (int) $sm[1];
            continue;
          }
          if (preg_match('/^Location:\s*(.+)$/i', trim($line), $lm)) {
            $sockLocation = trim($lm[1]);
          } elseif (preg_match('/^Transfer-Encoding:\s*(.+)$/i', trim($line), $tm) && stripos($tm[1], 'chunked') !== false) {
            $isChunked = true;
          } elseif (preg_match('/^Content-Encoding:\s*(.+)$/i', trim($line), $cm) && stripos($cm[1], 'gzip') !== false) {
            $isRespGzip = true;
          }
        }
      }

      if ($sockStatus <= 0) {
        $lastError = 'Missing HTTP status from socket';
        break;
      }

      if ($isChunked) {
        $respBody = hm_decode_chunked($respBody);
      }
      if (($isRespGzip || substr($respBody, 0, 2) === "\x1f\x8b") && function_exists('gzdecode')) {
        $decoded = @gzdecode($respBody);
        if ($decoded !== false) {
          $respBody = $decoded;
        }
      }

      if ($sockStatus >= 300 && $sockStatus < 400 && $sockLocation !== '') {
        if ($hop >= 3) {
          return array('ok' => false, 'status' => $sockStatus, 'error' => 'Socket redirect limit exceeded', 'body' => '');
        }
        $nextUrl = hm_resolve_redirect_url($currentUrl, $sockLocation);
        $nextParts = @parse_url($nextUrl);
        $nextScheme = (is_array($nextParts) && !empty($nextParts['scheme'])) ? strtolower($nextParts['scheme']) : '';
        $nextHost = (is_array($nextParts) && !empty($nextParts['host'])) ? $nextParts['host'] : '';
        if (($nextScheme !== 'http' && $nextScheme !== 'https') || $nextHost === '' || empty(hm_resolve_ipv4($nextHost))) {
          return array('ok' => false, 'status' => $sockStatus, 'error' => 'Blocked or invalid redirect target', 'body' => '');
        }
        if ($sockStatus === 303 || (($sockStatus === 301 || $sockStatus === 302) && $currentMethod === 'POST')) {
          $currentMethod = 'GET';
          $currentBody = null;
        }
        $currentUrl = $nextUrl;
        continue;
      }

      return array(
        'ok'     => ($sockStatus >= 200 && $sockStatus < 300),
        'status' => $sockStatus,
        'error'  => '',
        'body'   => $respBody,
      );
    }
  }

  return array(
    'ok'     => false,
    'status' => 0,
    'error'  => $lastError ?: 'HTTP request failed',
    'body'   => '',
  );
}

function hm_fetch_github($handle, $token, $tzName) {
  $days = array();
  $windowStart = null;
  $windowEnd = null;
  $source = 'public-contributions';

  if (!empty($token)) {
    $tz = new DateTimeZone($tzName);
    $nowDt = new DateTimeImmutable('now', $tz);
    $fromDt = $nowDt->modify('-364 days')->setTime(0, 0, 0);
    $query = 'query($login:String!, $from:DateTime!, $to:DateTime!){
      viewer { login }
      user(login:$login) {
        contributionsCollection(from:$from, to:$to) {
          contributionCalendar {
            weeks {
              contributionDays { date contributionCount }
            }
          }
        }
      }
    }';
    $payload = json_encode(array(
      'query' => $query,
      'variables' => array(
        'login' => $handle,
        'from'  => $fromDt->format('c'),
        'to'    => $nowDt->format('c'),
      ),
    ));
    $res = hm_http_request('https://api.github.com/graphql', 'POST', array(
      'Content-Type: application/json',
      'Authorization: Bearer ' . trim($token),
    ), $payload);

    if ($res['ok']) {
      $json = json_decode($res['body'], true);
      $weeks = isset($json['data']['user']['contributionsCollection']['contributionCalendar']['weeks'])
        ? $json['data']['user']['contributionsCollection']['contributionCalendar']['weeks']
        : null;
      if (is_array($weeks)) {
        foreach ($weeks as $week) {
          if (empty($week['contributionDays'])) {
            continue;
          }
          foreach ($week['contributionDays'] as $cell) {
            $d = hm_normalize_date(isset($cell['date']) ? $cell['date'] : '');
            $c = isset($cell['contributionCount']) ? (int) $cell['contributionCount'] : 0;
            if (!$d) {
              continue;
            }
            if ($windowStart === null || $d < $windowStart) {
              $windowStart = $d;
            }
            if ($windowEnd === null || $d > $windowEnd) {
              $windowEnd = $d;
            }
            if ($c > 0) {
              $days[$d] = $c;
            }
          }
        }
        $viewerLogin = isset($json['data']['viewer']['login']) ? strtolower($json['data']['viewer']['login']) : '';
        $source = ($viewerLogin === strtolower($handle)) ? 'graphql-private+public' : 'graphql-public';
        return array('ok' => true, 'days' => $days, 'windowStart' => $windowStart, 'windowEnd' => $windowEnd, 'source' => $source);
      }
    }
  }

  // Public fallback (zero token required)
  $url = 'https://github.com/users/' . rawurlencode($handle) . '/contributions';
  $res = hm_http_request($url, 'GET');
  if (!$res['ok']) {
    return array('ok' => false, 'error' => 'GitHub HTTP ' . $res['status'] . ' ' . $res['error']);
  }
  $html = $res['body'];
  $idToDate = array();
  if (preg_match_all('/<td\b[^>]*>/', $html, $tdMatches)) {
    foreach ($tdMatches[0] as $tag) {
      if (preg_match('/data-date="(\d{4}-\d{2}-\d{2})"/', $tag, $dm) && preg_match('/id="([^"]+)"/', $tag, $im)) {
        $id = $im[1];
        $d = $dm[1];
        $idToDate[$id] = $d;
        if ($windowStart === null || $d < $windowStart) {
          $windowStart = $d;
        }
        if ($windowEnd === null || $d > $windowEnd) {
          $windowEnd = $d;
        }
      }
    }
  }
  if (preg_match_all('/<tool-tip\b[^>]*for="([^"]+)"[^>]*>([^<]+)<\/tool-tip>/', $html, $tipMatches, PREG_SET_ORDER)) {
    foreach ($tipMatches as $m) {
      $id = $m[1];
      if (!isset($idToDate[$id])) {
        continue;
      }
      if (preg_match('/^(\d+)\s+contribution/', trim($m[2]), $cm)) {
        $count = (int) $cm[1];
        if ($count > 0) {
          $days[$idToDate[$id]] = $count;
        }
      }
    }
  }

  return array('ok' => true, 'days' => $days, 'windowStart' => $windowStart, 'windowEnd' => $windowEnd, 'source' => $source);
}

function hm_fetch_leetcode($handle) {
  $query = 'query userCalendar($username: String!, $year: Int) {
    matchedUser(username: $username) {
      userCalendar(year: $year) {
        activeYears
        streak
        totalActiveDays
        submissionCalendar
      }
    }
  }';
  $run = function ($year) use ($handle, $query) {
    $vars = array('username' => $handle);
    if ($year !== null) {
      $vars['year'] = (int) $year;
    }
    return hm_http_request('https://leetcode.com/graphql', 'POST', array(
      'Content-Type: application/json',
      'Referer: https://leetcode.com',
    ), json_encode(array('query' => $query, 'variables' => $vars)));
  };

  $res = $run(null);
  if (!$res['ok']) {
    return array('ok' => false, 'error' => 'LeetCode HTTP ' . $res['status'] . ' ' . $res['error']);
  }
  $json = json_decode($res['body'], true);
  $cal = isset($json['data']['matchedUser']['userCalendar']) ? $json['data']['matchedUser']['userCalendar'] : null;
  if (!is_array($cal)) {
    return array('ok' => false, 'error' => 'LeetCode userCalendar missing');
  }

  $days = array();
  $mergeCal = function ($rawJson) use (&$days) {
    $map = json_decode((string) $rawJson, true);
    if (!is_array($map)) {
      return;
    }
    foreach ($map as $ts => $cnt) {
      $d = gmdate('Y-m-d', (int) $ts);
      $n = (int) $cnt;
      if ($n > 0) {
        $days[$d] = isset($days[$d]) ? max($days[$d], $n) : $n;
      }
    }
  };

  $mergeCal(isset($cal['submissionCalendar']) ? $cal['submissionCalendar'] : '{}');
  $curYear = (int) gmdate('Y');
  $years = isset($cal['activeYears']) && is_array($cal['activeYears']) ? $cal['activeYears'] : array();
  foreach ($years as $yr) {
    if ((int) $yr !== $curYear) {
      $yrRes = $run((int) $yr);
      if ($yrRes['ok']) {
        $yrJson = json_decode($yrRes['body'], true);
        $yrCal = isset($yrJson['data']['matchedUser']['userCalendar']['submissionCalendar'])
          ? $yrJson['data']['matchedUser']['userCalendar']['submissionCalendar']
          : '{}';
        $mergeCal($yrCal);
      }
    }
  }

  $windowEnd = gmdate('Y-m-d');
  $windowStart = gmdate('Y-m-d', strtotime('-365 days'));

  return array(
    'ok' => true,
    'days' => $days,
    'windowStart' => $windowStart,
    'windowEnd' => $windowEnd,
    'remoteStreak' => isset($cal['streak']) ? (int) $cal['streak'] : null,
    'remoteActiveDays' => isset($cal['totalActiveDays']) ? (int) $cal['totalActiveDays'] : count($days),
    'source' => 'graphql',
  );
}

function hm_fetch_codeforces($handle, $tzName) {
  $tz = new DateTimeZone($tzName);
  $days = array();
  $from = 1;
  $batchSize = 10000;
  $maxPages = 20;

  for ($page = 0; $page < $maxPages; $page++) {
    $url = 'https://codeforces.com/api/user.status?handle=' . rawurlencode($handle) . '&from=' . $from . '&count=' . $batchSize;
    $res = hm_http_request($url, 'GET');
    if (!$res['ok']) {
      if ($page === 0) {
        return array('ok' => false, 'error' => 'Codeforces HTTP ' . $res['status'] . ' ' . $res['error']);
      }
      break;
    }
    $json = json_decode($res['body'], true);
    if (!is_array($json) || (isset($json['status']) ? $json['status'] : '') !== 'OK' || !isset($json['result']) || !is_array($json['result'])) {
      if ($page === 0) {
        return array('ok' => false, 'error' => 'Codeforces invalid response');
      }
      break;
    }
    $rows = $json['result'];
    foreach ($rows as $sub) {
      if (!isset($sub['creationTimeSeconds'])) {
        continue;
      }
      $dt = new DateTimeImmutable('@' . (int) $sub['creationTimeSeconds']);
      $d = $dt->setTimezone($tz)->format('Y-m-d');
      $days[$d] = isset($days[$d]) ? $days[$d] + 1 : 1;
    }
    if (count($rows) < $batchSize) {
      break;
    }
    $from += $batchSize;
  }

  $nowTz = new DateTimeImmutable('now', $tz);
  return array(
    'ok' => true,
    'days' => $days,
    'windowStart' => $nowTz->modify('-7 days')->format('Y-m-d'),
    'windowEnd' => $nowTz->format('Y-m-d'),
    'source' => 'rest-api',
  );
}

function hm_fetch_codechef($handle) {
  $url = 'https://www.codechef.com/users/' . rawurlencode($handle);
  $res = hm_http_request($url, 'GET');
  if (!$res['ok']) {
    return array('ok' => false, 'error' => 'CodeChef HTTP ' . $res['status'] . ' ' . $res['error']);
  }
  if (!preg_match('/(?:(?:var|let|const)\s+|window\.)userDailySubmissionsStats\s*=\s*(\[[\s\S]*?\])\s*;?/', $res['body'], $m)) {
    return array('ok' => false, 'error' => 'CodeChef submission stats not found');
  }
  $arr = json_decode($m[1], true);
  if (!is_array($arr)) {
    return array('ok' => false, 'error' => 'CodeChef JSON decode failed');
  }
  $days = array();
  $windowStart = null;
  $windowEnd = null;
  foreach ($arr as $row) {
    $d = hm_normalize_date(isset($row['date']) ? $row['date'] : '');
    $v = isset($row['value']) ? (int) $row['value'] : 0;
    if (!$d) {
      continue;
    }
    if ($windowStart === null || $d < $windowStart) {
      $windowStart = $d;
    }
    if ($windowEnd === null || $d > $windowEnd) {
      $windowEnd = $d;
    }
    if ($v > 0) {
      $days[$d] = $v;
    }
  }
  return array('ok' => true, 'days' => $days, 'windowStart' => $windowStart, 'windowEnd' => $windowEnd, 'source' => 'profile-stats');
}

function hm_fetch_hackerrank($handle) {
  $url = 'https://www.hackerrank.com/rest/hackers/' . rawurlencode($handle) . '/submission_histories';
  $res = hm_http_request($url, 'GET');
  if (!$res['ok']) {
    return array('ok' => false, 'error' => 'HackerRank HTTP ' . $res['status'] . ' ' . $res['error']);
  }
  $map = json_decode($res['body'], true);
  if (!is_array($map)) {
    return array('ok' => false, 'error' => 'HackerRank JSON decode failed');
  }
  $days = array();
  foreach ($map as $rawDate => $rawVal) {
    $d = hm_normalize_date($rawDate);
    $v = (int) $rawVal;
    if ($d && $v > 0) {
      $days[$d] = $v;
    }
  }
  return array('ok' => true, 'days' => $days, 'windowStart' => gmdate('Y-m-d', strtotime('-7 days')), 'windowEnd' => gmdate('Y-m-d'), 'source' => 'rest-api');
}

function hm_platform_meta($handles) {
  return array(
    'github' => array(
      'label' => 'GitHub',
      'unit' => 'contributions',
      'handle' => $handles['github'],
      'url' => 'https://github.com/' . $handles['github'],
    ),
    'leetcode' => array(
      'label' => 'LeetCode',
      'unit' => 'submissions',
      'handle' => $handles['leetcode'],
      'url' => 'https://leetcode.com/u/' . $handles['leetcode'] . '/',
    ),
    'codeforces' => array(
      'label' => 'Codeforces',
      'unit' => 'submissions',
      'handle' => $handles['codeforces'],
      'url' => 'https://codeforces.com/profile/' . $handles['codeforces'],
    ),
    'codechef' => array(
      'label' => 'CodeChef',
      'unit' => 'submissions',
      'handle' => $handles['codechef'],
      'url' => 'https://www.codechef.com/users/' . $handles['codechef'],
    ),
    'hackerrank' => array(
      'label' => 'HackerRank',
      'unit' => 'submissions',
      'handle' => $handles['hackerrank'],
      'url' => 'https://www.hackerrank.com/profile/' . $handles['hackerrank'],
    ),
  );
}

function hm_load_existing_snapshot($cfg) {
  foreach (array($cfg['cache_file'], $cfg['fallback_file']) as $path) {
    if ($path && is_file($path) && is_readable($path)) {
      $decoded = json_decode((string) file_get_contents($path), true);
      if (is_array($decoded) && isset($decoded['platforms']) && is_array($decoded['platforms'])) {
        return $decoded;
      }
    }
  }
  return null;
}

function hm_load_existing_projects($cfg) {
  foreach (array($cfg['projects_cache_file'], $cfg['projects_fallback_file']) as $path) {
    if ($path && is_file($path) && is_readable($path)) {
      $decoded = json_decode((string) file_get_contents($path), true);
      if (is_array($decoded) && isset($decoded['projects']) && is_array($decoded['projects'])) {
        return $decoded;
      }
    }
  }
  return array('generatedAt' => gmdate('c'), 'syncMode' => 'baseline-snapshot', 'projects' => array());
}

function hm_upsert_mysql_platform($pdo, $platform, $meta, $res, $cfg) {
  if (!is_array($res) || !empty($res['deferred'])) {
    return;
  }
  $nowSql = gmdate('Y-m-d H:i:s');
  $sourceTier = isset($res['source']) ? (string) $res['source'] : 'public';
  $newRank = hm_source_rank($sourceTier);

  // Check prior source tier so downgraded fallback syncs NEVER erase previously recorded private counts
  $prevRow = $pdo->prepare('SELECT last_source_tier FROM platform_sync_status WHERE platform = :p');
  $prevRow->execute(array(':p' => $platform));
  $prevStatus = $prevRow->fetch();
  $prevRank = ($prevStatus && !empty($prevStatus['last_source_tier'])) ? hm_source_rank($prevStatus['last_source_tier']) : 0;

  $stmtStatus = $pdo->prepare(
    'INSERT INTO platform_sync_status (platform, handle, profile_url, last_attempt_at, last_success_at, last_error, last_source_tier, window_start, window_end, remote_streak, remote_active_days)
     VALUES (:p, :h, :u, :attempt, :succ, :err, :tier, :ws, :we, :rs, :rad)
     ON DUPLICATE KEY UPDATE
       handle = VALUES(handle),
       profile_url = VALUES(profile_url),
       last_attempt_at = VALUES(last_attempt_at),
       last_success_at = COALESCE(VALUES(last_success_at), last_success_at),
       last_error = VALUES(last_error),
       last_source_tier = IF(VALUES(last_success_at) IS NOT NULL, VALUES(last_source_tier), last_source_tier),
       window_start = COALESCE(VALUES(window_start), window_start),
       window_end = COALESCE(VALUES(window_end), window_end),
       remote_streak = COALESCE(VALUES(remote_streak), remote_streak),
       remote_active_days = COALESCE(VALUES(remote_active_days), remote_active_days)'
  );

  $stmtHist = $pdo->prepare(
    'INSERT INTO platform_sync_history (platform, synced_at, source_tier, ok, error_msg, days_synced, total_count)
     VALUES (:p, :dt, :tier, :ok, :err, :dc, :tc)'
  );

  if (empty($res['ok'])) {
    $errMsg = substr(isset($res['error']) ? $res['error'] : 'Sync failed', 0, 250);
    $stmtStatus->execute(array(
      ':p' => $platform, ':h' => $meta['handle'], ':u' => $meta['url'],
      ':attempt' => $nowSql, ':succ' => null, ':err' => $errMsg, ':tier' => null,
      ':ws' => null, ':we' => null, ':rs' => null, ':rad' => null,
    ));
    $stmtHist->execute(array(':p' => $platform, ':dt' => $nowSql, ':tier' => null, ':ok' => 0, ':err' => $errMsg, ':dc' => 0, ':tc' => 0));
    return;
  }

  $pdo->beginTransaction();
  try {
    $days = isset($res['days']) && is_array($res['days']) ? $res['days'] : array();
    $ws = isset($res['windowStart']) ? $res['windowStart'] : null;
    $we = isset($res['windowEnd']) ? $res['windowEnd'] : null;
    $pruneDays = isset($cfg['recent_prune_days']) ? max(1, (int) $cfg['recent_prune_days']) : 7;
    $recentCutoff = gmdate('Y-m-d', strtotime('-' . $pruneDays . ' days'));

    // Two-zone non-destructive retention:
    // - Archive zone (> 7 days old OR downgraded tier): NEVER delete, always GREATEST().
    // - Recent zone (<= 7 days AND same/higher tier AND non-empty window): allows exact sync.
    $allowRecentPrune = ($ws && $we && $newRank >= $prevRank && !empty($days));
    if ($allowRecentPrune) {
      $pruneStart = ($ws > $recentCutoff) ? $ws : $recentCutoff;
      if ($pruneStart <= $we) {
        $del = $pdo->prepare(
          'DELETE FROM daily_platform_activity
           WHERE platform = :p AND activity_date BETWEEN :ws AND :we AND source_tier = :st'
        );
        $del->execute(array(':p' => $platform, ':ws' => $pruneStart, ':we' => $we, ':st' => $sourceTier));
      }
    }

    if (!empty($days)) {
      $sameOrHigherTier = ($newRank >= $prevRank);
      $updateExpr = $sameOrHigherTier
        ? 'IF(activity_date >= :cutoff, VALUES(activity_count), GREATEST(activity_count, VALUES(activity_count)))'
        : 'GREATEST(activity_count, VALUES(activity_count))';
      $ins = $pdo->prepare(
        'INSERT INTO daily_platform_activity (platform, activity_date, activity_count, source_tier)
         VALUES (:p, :d, :c, :st)
         ON DUPLICATE KEY UPDATE
           activity_count = ' . $updateExpr . ',
           source_tier = IF(VALUES(activity_count) >= activity_count, VALUES(source_tier), source_tier)'
      );
      foreach ($days as $date => $count) {
        $cnt = (int) $count;
        if ($cnt > 0) {
          $params = array(
            ':p' => $platform,
            ':d' => $date,
            ':c' => $cnt,
            ':st' => $sourceTier,
          );
          if ($sameOrHigherTier) {
            $params[':cutoff'] = $recentCutoff;
          }
          $ins->execute($params);
        }
      }
    }

    $stmtStatus->execute(array(
      ':p' => $platform, ':h' => $meta['handle'], ':u' => $meta['url'],
      ':attempt' => $nowSql, ':succ' => $nowSql, ':err' => null, ':tier' => $sourceTier,
      ':ws' => $ws, ':we' => $we,
      ':rs' => isset($res['remoteStreak']) ? $res['remoteStreak'] : null,
      ':rad' => isset($res['remoteActiveDays']) ? $res['remoteActiveDays'] : null,
    ));

    $stmtHist->execute(array(
      ':p' => $platform,
      ':dt' => $nowSql,
      ':tier' => $sourceTier,
      ':ok' => 1,
      ':err' => null,
      ':dc' => count($days),
      ':tc' => array_sum($days),
    ));

    // Keep sync history audit log compact (180 days)
    $pdo->exec("DELETE FROM platform_sync_history WHERE synced_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 180 DAY)");

    $pdo->commit();
  } catch (\Throwable $e) {
    if ($pdo->inTransaction()) {
      $pdo->rollBack();
    }
    throw $e;
  }
}

function hm_read_mysql_payload($pdo, $cfg) {
  $metas = hm_platform_meta($cfg['handles']);
  $platforms = array();

  $statusMap = array();
  $rows = $pdo->query('SELECT * FROM platform_sync_status')->fetchAll();
  foreach ($rows as $row) {
    $statusMap[$row['platform']] = $row;
  }

  $actRows = $pdo->query('SELECT platform, activity_date, activity_count FROM daily_platform_activity WHERE activity_count > 0 ORDER BY activity_date ASC')->fetchAll();
  $daysByPlatform = array();
  foreach ($actRows as $row) {
    $p = $row['platform'];
    if (!isset($daysByPlatform[$p])) {
      $daysByPlatform[$p] = array();
    }
    $daysByPlatform[$p][$row['activity_date']] = (int) $row['activity_count'];
  }

  foreach ($metas as $key => $meta) {
    $st = isset($statusMap[$key]) ? $statusMap[$key] : null;
    $syncedAt = ($st && !empty($st['last_success_at']))
      ? gmdate('c', strtotime($st['last_success_at'] . ' UTC'))
      : gmdate('c');
    $ok = $st ? empty($st['last_error']) : false;
    $platforms[$key] = array(
      'label' => $meta['label'],
      'unit' => $meta['unit'],
      'handle' => $meta['handle'],
      'url' => $meta['url'],
      'ok' => $ok,
      'archived' => !empty($daysByPlatform[$key]),
      'source' => ($st && !empty($st['last_source_tier'])) ? $st['last_source_tier'] : 'mysql',
      'syncedAt' => $syncedAt,
      'days' => isset($daysByPlatform[$key]) ? $daysByPlatform[$key] : array(),
    );
    if ($st && !empty($st['last_error'])) {
      $platforms[$key]['error'] = $st['last_error'];
    }
  }

  return array(
    'generatedAt' => gmdate('c'),
    'timezone' => $cfg['timezone'],
    'syncMode' => 'mysql+cron',
    'platforms' => $platforms,
  );
}

function hm_read_mysql_projects($pdo, $cfg) {
  if (!$pdo) {
    return null;
  }
  $projects = array();
  try {
    $rows = $pdo->query('SELECT * FROM portfolio_projects WHERE is_visible = 1 ORDER BY pushed_at DESC, first_seen_at DESC')->fetchAll();
    if (!is_array($rows) || empty($rows)) {
      return null;
    }
    foreach ($rows as $row) {
      $projects[] = array(
        'repoName' => $row['repo_name'],
        'fullName' => $row['full_name'],
        'title' => $row['title'],
        'description' => $row['description'],
        'htmlUrl' => $row['html_url'],
        'homepageUrl' => $row['homepage_url'] ? $row['homepage_url'] : '',
        'language' => $row['primary_language'] ? $row['primary_language'] : '',
        'topics' => json_decode((string) $row['topics_json'], true) ?: array(),
        'stars' => (int) $row['stars'],
        'pushedAt' => $row['pushed_at'] ? gmdate('c', strtotime($row['pushed_at'] . ' UTC')) : gmdate('c'),
      );
    }
    return array(
      'generatedAt' => gmdate('c'),
      'syncMode' => 'mysql+cron',
      'filterMode' => 'pinned',
      'pinnedOnly' => true,
      'ok' => true,
      'projects' => $projects,
    );
  } catch (\Throwable $e) {
    return null;
  }
}

function hm_parse_compact_count($raw) {
  $text = strtolower(trim(str_replace(',', '', (string) $raw)));
  if ($text === '') {
    return 0;
  }
  if (preg_match('/^([0-9]+(?:\.[0-9]+)?)\s*([km])?$/', $text, $m)) {
    $val = (float) $m[1];
    $suffix = isset($m[2]) ? $m[2] : '';
    if ($suffix === 'k') {
      $val *= 1000;
    } elseif ($suffix === 'm') {
      $val *= 1000000;
    }
    return (int) round($val);
  }
  return 0;
}

function hm_parse_github_pinned_html($html, $handle) {
  $html = (string) $html;
  $handleLower = strtolower(trim((string) $handle));
  if ($html === '' || $handleLower === '') {
    return array('ok' => false, 'items' => array());
  }

  $section = $html;
  $sectionFound = false;
  if (preg_match('/<ol\b[^>]*\bjs-pinned-items-reorder-list\b[^>]*>(.*?)<\/ol>/is', $html, $olMatch)) {
    $section = $olMatch[1];
    $sectionFound = true;
  } elseif (strpos($html, 'pinned-item-list-item') !== false) {
    $sectionFound = true;
  } elseif (strpos($html, 'vcard-names') !== false || strpos($html, 'data-tab-item="overview"') !== false) {
    // Valid GitHub profile HTML rendered with zero pinned repos
    return array('ok' => true, 'items' => array());
  }

  if (!$sectionFound) {
    return array('ok' => false, 'items' => array());
  }

  $items = array();
  $seen = array();
  if (preg_match_all('/<li\b[^>]*\bpinned-item-list-item\b[^>]*>(.*?)<\/li>/is', $section, $liMatches)) {
    foreach ($liMatches[1] as $block) {
      $owner = '';
      $repo = '';
      if (preg_match_all('/<a\b([^>]*)href="\/([^"\/?#]+)\/([^"\/?#]+)"([^>]*)>(.*?)<\/a>/is', $block, $aMatches, PREG_SET_ORDER)) {
        foreach ($aMatches as $am) {
          $attrs = $am[1] . ' ' . $am[4];
          $inner = $am[5];
          if (strpos($inner, 'class="repo"') !== false || strpos($inner, "class='repo'") !== false || strpos($attrs, 'PINNED_REPO') !== false) {
            $owner = rawurldecode($am[2]);
            $repo = rawurldecode($am[3]);
            break;
          }
        }
      }
      if ($owner === '' || $repo === '' || strtolower($owner) !== $handleLower) {
        continue;
      }
      if (!preg_match('/^[A-Za-z0-9._-]+$/', $repo)) {
        continue;
      }
      $repoKey = strtolower($repo);
      if (isset($seen[$repoKey])) {
        continue;
      }
      $seen[$repoKey] = true;

      $desc = '';
      if (preg_match('/<p\b[^>]*\bpinned-item-desc\b[^>]*>(.*?)<\/p>/is', $block, $dm)) {
        $descRaw = html_entity_decode(strip_tags($dm[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $desc = trim(preg_replace('/\s+/', ' ', $descRaw));
      }
      $lang = '';
      if (preg_match('/<span\b[^>]*itemprop="programmingLanguage"[^>]*>(.*?)<\/span>/is', $block, $lm)) {
        $lang = trim(html_entity_decode(strip_tags($lm[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
      }
      $stars = 0;
      if (preg_match('/<a\b[^>]*href="\/[^"]+\/stargazers"[^>]*>(.*?)<\/a>/is', $block, $sm)) {
        $starsText = html_entity_decode(strip_tags($sm[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $stars = hm_parse_compact_count($starsText);
      }

      $items[] = array(
        'repoName' => $repo,
        'description' => $desc,
        'language' => $lang,
        'stars' => $stars,
      );
      if (count($items) >= 6) {
        break;
      }
    }
  }

  return array('ok' => true, 'items' => $items);
}

function hm_fetch_github_pinned_projects($handle, $token = '') {
  $handle = trim((string) $handle);
  $token = trim((string) $token);
  if ($handle === '') {
    return array('ok' => false, 'source' => 'none', 'projects' => array());
  }

  // Primary: GitHub GraphQL pinnedItems (when token is configured)
  if ($token !== '') {
    $query = 'query($login: String!) {
      user(login: $login) {
        pinnedItems(first: 6, types: REPOSITORY) {
          nodes {
            ... on Repository {
              name
              nameWithOwner
              description
              url
              homepageUrl
              primaryLanguage { name }
              stargazerCount
              pushedAt
              isPrivate
              isArchived
              repositoryTopics(first: 10) {
                nodes { topic { name } }
              }
            }
          }
        }
      }
    }';
    $gqlPayload = json_encode(array(
      'query' => $query,
      'variables' => array('login' => $handle),
    ));
    $res = hm_http_request('https://api.github.com/graphql', 'POST', array(
      'Content-Type: application/json',
      'Authorization: Bearer ' . $token,
    ), $gqlPayload);

    if ($res['ok']) {
      $json = json_decode($res['body'], true);
      $nodes = (is_array($json) && isset($json['data']['user']['pinnedItems']['nodes']) && is_array($json['data']['user']['pinnedItems']['nodes']))
        ? $json['data']['user']['pinnedItems']['nodes']
        : null;
      if ($nodes !== null) {
        $projects = array();
        $seen = array();
        foreach ($nodes as $node) {
          if (!is_array($node) || empty($node['name'])) {
            continue;
          }
          if (!empty($node['isPrivate']) || !empty($node['isArchived'])) {
            continue;
          }
          $name = (string) $node['name'];
          $key = strtolower($name);
          if (isset($seen[$key])) {
            continue;
          }
          $seen[$key] = true;

          $topics = array();
          if (isset($node['repositoryTopics']['nodes']) && is_array($node['repositoryTopics']['nodes'])) {
            foreach ($node['repositoryTopics']['nodes'] as $tNode) {
              if (isset($tNode['topic']['name']) && $tNode['topic']['name'] !== '') {
                $topics[] = strtolower((string) $tNode['topic']['name']);
              }
            }
          }
          $lang = (isset($node['primaryLanguage']['name']) && $node['primaryLanguage']['name'] !== '')
            ? (string) $node['primaryLanguage']['name']
            : '';
          $prettyTitle = ucwords(str_replace(array('-', '_'), ' ', $name));
          $desc = !empty($node['description'])
            ? (string) $node['description']
            : ('Public GitHub repository written in ' . ($lang !== '' ? $lang : 'code') . '.');
          $pushedIso = !empty($node['pushedAt']) ? (string) $node['pushedAt'] : gmdate('c');
          $htmlUrl = !empty($node['url']) ? (string) $node['url'] : ('https://github.com/' . $handle . '/' . $name);
          $homepageUrl = !empty($node['homepageUrl']) ? trim((string) $node['homepageUrl']) : '';

          $projects[] = array(
            'repoName' => $name,
            'fullName' => !empty($node['nameWithOwner']) ? (string) $node['nameWithOwner'] : ($handle . '/' . $name),
            'title' => $prettyTitle,
            'description' => $desc,
            'htmlUrl' => $htmlUrl,
            'homepageUrl' => $homepageUrl,
            'language' => $lang,
            'topics' => $topics,
            'stars' => isset($node['stargazerCount']) ? (int) $node['stargazerCount'] : 0,
            'pushedAt' => $pushedIso,
          );
          if (count($projects) >= 6) {
            break;
          }
        }
        return array('ok' => true, 'source' => 'graphql-pinned', 'projects' => $projects);
      }
    }
  }

  // Tokenless fallback: scrape public profile HTML pinned repos, then enrich via GitHub REST API
  $profileUrl = 'https://github.com/' . rawurlencode($handle);
  $profileRes = hm_http_request($profileUrl, 'GET', array(
    'Accept: text/html,application/xhtml+xml',
  ));
  if (!$profileRes['ok']) {
    return array('ok' => false, 'source' => 'html-pinned', 'projects' => array());
  }

  $parsed = hm_parse_github_pinned_html($profileRes['body'], $handle);
  if (empty($parsed['ok'])) {
    return array('ok' => false, 'source' => 'html-pinned', 'projects' => array());
  }

  $restHeaders = array('Accept: application/vnd.github+json');
  if ($token !== '') {
    $restHeaders[] = 'Authorization: Bearer ' . $token;
  }

  $projects = array();
  foreach ($parsed['items'] as $item) {
    $slug = $item['repoName'];
    $repoUrl = 'https://api.github.com/repos/' . rawurlencode($handle) . '/' . rawurlencode($slug);
    $repoRes = hm_http_request($repoUrl, 'GET', $restHeaders);

    if ($repoRes['ok']) {
      $r = json_decode($repoRes['body'], true);
      if (is_array($r)) {
        if (!empty($r['private']) || !empty($r['archived'])) {
          continue;
        }
        $name = !empty($r['name']) ? (string) $r['name'] : $slug;
        $lang = !empty($r['language']) ? (string) $r['language'] : $item['language'];
        $topics = (isset($r['topics']) && is_array($r['topics'])) ? array_map('strtolower', $r['topics']) : array();
        $prettyTitle = ucwords(str_replace(array('-', '_'), ' ', $name));
        $desc = !empty($r['description'])
          ? (string) $r['description']
          : ($item['description'] !== '' ? $item['description'] : ('Public GitHub repository written in ' . ($lang !== '' ? $lang : 'code') . '.'));
        $pushedIso = !empty($r['pushed_at']) ? (string) $r['pushed_at'] : gmdate('c');

        $projects[] = array(
          'repoName' => $name,
          'fullName' => !empty($r['full_name']) ? (string) $r['full_name'] : ($handle . '/' . $name),
          'title' => $prettyTitle,
          'description' => $desc,
          'htmlUrl' => !empty($r['html_url']) ? (string) $r['html_url'] : ('https://github.com/' . $handle . '/' . $name),
          'homepageUrl' => !empty($r['homepage']) ? trim((string) $r['homepage']) : '',
          'language' => $lang,
          'topics' => $topics,
          'stars' => isset($r['stargazers_count']) ? (int) $r['stargazers_count'] : (int) $item['stars'],
          'pushedAt' => $pushedIso,
        );
        continue;
      }
    }

    // If REST returned 404, repository is deleted or no longer public
    if (isset($repoRes['status']) && (int) $repoRes['status'] === 404) {
      continue;
    }

    // Graceful minimal metadata from HTML when REST rate-limits or errors
    $lang = $item['language'];
    $prettyTitle = ucwords(str_replace(array('-', '_'), ' ', $slug));
    $desc = $item['description'] !== ''
      ? $item['description']
      : ('Public GitHub repository written in ' . ($lang !== '' ? $lang : 'code') . '.');
    $projects[] = array(
      'repoName' => $slug,
      'fullName' => $handle . '/' . $slug,
      'title' => $prettyTitle,
      'description' => $desc,
      'htmlUrl' => 'https://github.com/' . $handle . '/' . $slug,
      'homepageUrl' => '',
      'language' => $lang,
      'topics' => array(),
      'stars' => (int) $item['stars'],
      'pushedAt' => gmdate('c'),
    );
  }

  return array('ok' => true, 'source' => 'html-pinned', 'projects' => $projects);
}

function hm_sync_github_projects($cfg, $pdo = null, $forcedProjects = null) {
  $handle = isset($cfg['handles']['github']) ? $cfg['handles']['github'] : 'rajadityaaa23';

  $fetchedList = null;
  $syncOk = false;

  if (is_array($forcedProjects)) {
    $fetchedList = $forcedProjects;
    $syncOk = true;
  } else {
    $token = isset($cfg['github_token']) ? (string) $cfg['github_token'] : '';
    $res = hm_fetch_github_pinned_projects($handle, $token);
    if (!empty($res['ok']) && isset($res['projects']) && is_array($res['projects'])) {
      $fetchedList = $res['projects'];
      $syncOk = true;
    }
  }

  $cacheFile = !empty($cfg['projects_cache_file']) ? $cfg['projects_cache_file'] : '';
  $existingHealthy = null;
  if ($cacheFile && is_file($cacheFile) && is_readable($cacheFile)) {
    $dec = json_decode((string) file_get_contents($cacheFile), true);
    if (is_array($dec) && !empty($dec['ok']) && !empty($dec['pinnedOnly']) && isset($dec['projects']) && is_array($dec['projects'])) {
      $existingHealthy = $dec;
    }
  }

  $projects = array();
  if ($pdo) {
    if ($syncOk && is_array($fetchedList)) {
      $pdo->beginTransaction();
      try {
        $seen = array();
        $ins = $pdo->prepare(
          'INSERT INTO portfolio_projects (repo_name, full_name, title, description, html_url, homepage_url, primary_language, topics_json, stars, pushed_at, is_visible)
           VALUES (:rn, :fn, :t, :d, :hu, :hp, :lang, :tp, :st, :pa, 1)
           ON DUPLICATE KEY UPDATE
             full_name = VALUES(full_name),
             title = VALUES(title),
             description = VALUES(description),
             html_url = VALUES(html_url),
             homepage_url = VALUES(homepage_url),
             primary_language = VALUES(primary_language),
             topics_json = VALUES(topics_json),
             stars = VALUES(stars),
             pushed_at = VALUES(pushed_at),
             is_visible = 1'
        );
        foreach ($fetchedList as $p) {
          if (!is_array($p) || empty($p['repoName'])) {
            continue;
          }
          $seen[] = $p['repoName'];
          $pushedSql = !empty($p['pushedAt']) ? gmdate('Y-m-d H:i:s', strtotime($p['pushedAt'])) : gmdate('Y-m-d H:i:s');
          $ins->execute(array(
            ':rn' => $p['repoName'],
            ':fn' => isset($p['fullName']) ? $p['fullName'] : ($handle . '/' . $p['repoName']),
            ':t' => isset($p['title']) ? $p['title'] : ucwords(str_replace(array('-', '_'), ' ', $p['repoName'])),
            ':d' => isset($p['description']) ? $p['description'] : '',
            ':hu' => isset($p['htmlUrl']) ? $p['htmlUrl'] : ('https://github.com/' . $handle . '/' . $p['repoName']),
            ':hp' => !empty($p['homepageUrl']) ? $p['homepageUrl'] : null,
            ':lang' => !empty($p['language']) ? $p['language'] : null,
            ':tp' => json_encode(isset($p['topics']) && is_array($p['topics']) ? $p['topics'] : array()),
            ':st' => isset($p['stars']) ? (int) $p['stars'] : 0,
            ':pa' => $pushedSql,
          ));
        }
        if (!empty($seen)) {
          $placeholders = implode(',', array_fill(0, count($seen), '?'));
          $hideStmt = $pdo->prepare("UPDATE portfolio_projects SET is_visible = 0 WHERE repo_name NOT IN ($placeholders)");
          $hideStmt->execute($seen);
        } else {
          $pdo->exec('UPDATE portfolio_projects SET is_visible = 0');
        }
        $pdo->commit();
      } catch (\Throwable $e) {
        if ($pdo->inTransaction()) {
          $pdo->rollBack();
        }
      }
    }

    if (!$syncOk && $existingHealthy !== null) {
      return $existingHealthy;
    }

    if ($syncOk && is_array($fetchedList)) {
      $projects = $fetchedList;
    } else {
      $dbPayload = hm_read_mysql_projects($pdo, $cfg);
      $projects = ($dbPayload !== null) ? $dbPayload['projects'] : array();
    }
    $mode = 'mysql+cron';
  } else {
    if (!$syncOk && $existingHealthy !== null) {
      return $existingHealthy;
    }
    $existing = hm_load_existing_projects($cfg);
    $projects = ($syncOk && is_array($fetchedList)) ? $fetchedList : (isset($existing['projects']) ? $existing['projects'] : array());
    $mode = $syncOk ? 'json-cache' : (isset($existing['syncMode']) ? $existing['syncMode'] : 'fallback');
  }

  $payload = array(
    'generatedAt' => gmdate('c'),
    'syncMode' => $mode,
    'filterMode' => 'pinned',
    'pinnedOnly' => true,
    'ok' => $syncOk,
    'projects' => $projects,
  );
  if ($syncOk && $cacheFile !== '') {
    hm_write_cache_atomic($cacheFile, $payload);
  }
  return $payload;
}

function hm_write_cache_atomic($path, $payload) {
  $dir = dirname($path);
  if (!is_dir($dir)) {
    @mkdir($dir, 0755, true);
  }
  $tmp = @tempnam($dir, 'hm_');
  if ($tmp === false) {
    return @file_put_contents($path, json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX) !== false;
  }
  $written = @file_put_contents($tmp, json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
  if ($written === false) {
    @unlink($tmp);
    return false;
  }
  @chmod($tmp, 0644);
  return @rename($tmp, $path);
}

function hm_write_archive_backup($cfg, $payload) {
  $dir = isset($cfg['backup_dir']) ? $cfg['backup_dir'] : '';
  if (!$dir || empty($payload['platforms'])) {
    return;
  }
  if (!is_dir($dir)) {
    @mkdir($dir, 0755, true);
  }
  $monthly = rtrim($dir, '/') . '/heatmap-' . gmdate('Y-m') . '.json';
  if (!is_file($monthly) || (time() - (int) @filemtime($monthly)) >= 86400) {
    hm_write_cache_atomic($monthly, $payload);
  }
}

function hm_finish_client_response($body = null) {
  @ignore_user_abort(true);
  if (function_exists('litespeed_finish_request')) {
    if ($body !== null) {
      echo $body;
    }
    if (ob_get_level() > 0) {
      @ob_end_flush();
    }
    @flush();
    @litespeed_finish_request();
    return;
  }
  if (function_exists('fastcgi_finish_request')) {
    if ($body !== null) {
      echo $body;
    }
    if (ob_get_level() > 0) {
      @ob_end_flush();
    }
    @flush();
    @fastcgi_finish_request();
    return;
  }

  $payload = $body;
  if ($payload === null) {
    $payload = '';
    if (ob_get_level() > 0) {
      $captured = @ob_get_clean();
      if ($captured !== false) {
        $payload = $captured;
      }
    }
  }
  if (function_exists('apache_setenv')) {
    @apache_setenv('no-gzip', '1');
  }
  @ini_set('zlib.output_compression', '0');
  while (ob_get_level() > 0) {
    @ob_end_clean();
  }
  ob_start();
  echo $payload;
  $size = ob_get_length();
  if (!headers_sent()) {
    header('Content-Length: ' . $size);
    header('Connection: close');
  }
  @ob_end_flush();
  @flush();
}

function hm_read_lock_timestamp($lockPath) {
  if (!$lockPath || !is_file($lockPath) || !is_readable($lockPath)) {
    return 0;
  }
  $raw = @file_get_contents($lockPath);
  if ($raw !== false) {
    $trimmed = trim((string) $raw);
    if ($trimmed !== '' && ctype_digit($trimmed)) {
      return (int) $trimmed;
    }
  }
  clearstatcache(true, $lockPath);
  $mt = @filemtime($lockPath);
  return ($mt !== false) ? (int) $mt : 0;
}

function hm_try_acquire_cooldown_lock($lockPath, $cooldownSeconds = 0) {
  if (!$lockPath) {
    return null;
  }
  $dir = dirname($lockPath);
  if (!is_dir($dir)) {
    @mkdir($dir, 0755, true);
  }
  $cooldownSeconds = (int) $cooldownSeconds;
  $existed = is_file($lockPath);
  if ($cooldownSeconds > 0 && $existed) {
    $lastTs = hm_read_lock_timestamp($lockPath);
    if ($lastTs > 0 && (time() - $lastTs) <= $cooldownSeconds) {
      return null;
    }
  }

  $fp = @fopen($lockPath, 'c+');
  if (!$fp) {
    return null;
  }
  if (!@flock($fp, LOCK_EX | LOCK_NB)) {
    @fclose($fp);
    return null;
  }
  if ($cooldownSeconds > 0 && $existed) {
    @rewind($fp);
    $raw = @stream_get_contents($fp);
    $trimmed = ($raw !== false) ? trim((string) $raw) : '';
    if ($trimmed !== '' && ctype_digit($trimmed)) {
      $lastTs = (int) $trimmed;
    } else {
      clearstatcache(true, $lockPath);
      $mt = @filemtime($lockPath);
      $lastTs = ($mt !== false) ? (int) $mt : 0;
    }
    if ($lastTs > 0 && (time() - $lastTs) <= $cooldownSeconds) {
      @flock($fp, LOCK_UN);
      @fclose($fp);
      return null;
    }
  }

  @ftruncate($fp, 0);
  @rewind($fp);
  @fwrite($fp, (string) time());
  @fflush($fp);
  @touch($lockPath);
  return $fp;
}

function hm_release_cooldown_lock($fp, $lockPath = '') {
  if ($fp && is_resource($fp)) {
    @ftruncate($fp, 0);
    @rewind($fp);
    @fwrite($fp, (string) time());
    @fflush($fp);
    @flock($fp, LOCK_UN);
    @fclose($fp);
  }
  if ($lockPath !== '') {
    @touch($lockPath);
  }
}

function hm_sync_all($cfg, $forcedSourceResults = null, $syncProjects = true, $options = array()) {
  $lockPath = $cfg['lock_file'];
  if (is_array($options) && !empty($options['lock_fp']) && is_resource($options['lock_fp'])) {
    $fp = $options['lock_fp'];
  } else {
    $fp = hm_try_acquire_cooldown_lock($lockPath, 0);
    if (!$fp) {
      return array('skipped' => true, 'reason' => 'Sync already in progress');
    }
  }

  try {
    $handles = $cfg['handles'];
    $tz = $cfg['timezone'];
    $metas = hm_platform_meta($handles);
    $existing = hm_load_existing_snapshot($cfg);
    $existingPlatforms = ($existing && isset($existing['platforms']) && is_array($existing['platforms'])) ? $existing['platforms'] : array();
    $pdo = hm_pdo($cfg);

    $maxPlatforms = (is_array($options) && isset($options['max_platforms'])) ? (int) $options['max_platforms'] : 0;
    $isStaggered = (!is_array($forcedSourceResults) && $maxPlatforms > 0 && $maxPlatforms < count($metas));

    if (is_array($forcedSourceResults)) {
      $results = $forcedSourceResults;
    } else {
      $selectedKeys = array_keys($metas);
      if ($isStaggered) {
        $mysqlStatus = array();
        if ($pdo) {
          try {
            $stRows = $pdo->query('SELECT platform, last_success_at, last_attempt_at FROM platform_sync_status')->fetchAll();
            foreach ($stRows as $stRow) {
              $mysqlStatus[$stRow['platform']] = $stRow;
            }
          } catch (\Throwable $e) {
          }
        }
        $orderList = array();
        $pos = 0;
        foreach ($metas as $k => $_meta) {
          $ts = 0;
          if (isset($mysqlStatus[$k])) {
            $stTime = !empty($mysqlStatus[$k]['last_attempt_at'])
              ? $mysqlStatus[$k]['last_attempt_at']
              : (!empty($mysqlStatus[$k]['last_success_at']) ? $mysqlStatus[$k]['last_success_at'] : '');
            if ($stTime !== '') {
              $parsedTs = strtotime($stTime . ' UTC');
              if ($parsedTs !== false) {
                $ts = (int) $parsedTs;
              }
            }
          } elseif (isset($existingPlatforms[$k]) && !empty($existingPlatforms[$k]['syncedAt'])) {
            $parsedTs = strtotime((string) $existingPlatforms[$k]['syncedAt']);
            if ($parsedTs !== false) {
              $ts = (int) $parsedTs;
            }
          }
          $orderList[] = array('key' => $k, 'ts' => $ts, 'pos' => $pos);
          $pos++;
        }
        usort($orderList, function ($a, $b) {
          if ($a['ts'] !== $b['ts']) {
            return ($a['ts'] < $b['ts']) ? -1 : 1;
          }
          return ($a['pos'] < $b['pos']) ? -1 : 1;
        });
        $selectedKeys = array();
        for ($i = 0; $i < $maxPlatforms && $i < count($orderList); $i++) {
          $selectedKeys[] = $orderList[$i]['key'];
        }
      }

      $selectedMap = array_flip($selectedKeys);
      $results = array();
      if (isset($selectedMap['github'])) {
        $results['github'] = hm_fetch_github($handles['github'], $cfg['github_token'], $tz);
      }
      if (isset($selectedMap['leetcode'])) {
        $results['leetcode'] = hm_fetch_leetcode($handles['leetcode']);
      }
      if (isset($selectedMap['codeforces'])) {
        $results['codeforces'] = hm_fetch_codeforces($handles['codeforces'], $tz);
      }
      if (isset($selectedMap['codechef'])) {
        $results['codechef'] = hm_fetch_codechef($handles['codechef']);
      }
      if (isset($selectedMap['hackerrank'])) {
        $results['hackerrank'] = hm_fetch_hackerrank($handles['hackerrank']);
      }
    }

    if ($pdo) {
      foreach ($results as $key => $res) {
        if (isset($metas[$key])) {
          hm_upsert_mysql_platform($pdo, $key, $metas[$key], $res, $cfg);
        }
      }
      $payload = hm_read_mysql_payload($pdo, $cfg);
    } else {
      $nowIso = gmdate('c');
      $pruneDays = isset($cfg['recent_prune_days']) ? max(1, (int) $cfg['recent_prune_days']) : 7;
      $recentCutoff = gmdate('Y-m-d', strtotime('-' . $pruneDays . ' days'));
      $platforms = array();

      foreach ($metas as $key => $meta) {
        $prevObj = isset($existingPlatforms[$key]) && is_array($existingPlatforms[$key]) ? $existingPlatforms[$key] : array();

        // Deferred / unselected platforms in staggered batches preserve their existing platform object verbatim
        if (!array_key_exists($key, $results)) {
          if (!empty($prevObj)) {
            $platforms[$key] = $prevObj;
          } else {
            $platforms[$key] = array(
              'label' => $meta['label'],
              'unit' => $meta['unit'],
              'handle' => $meta['handle'],
              'url' => $meta['url'],
              'ok' => true,
              'archived' => false,
              'syncedAt' => $nowIso,
              'source' => 'deferred',
              'days' => array(),
            );
          }
          continue;
        }

        $prevDays = (isset($prevObj['days']) && is_array($prevObj['days'])) ? $prevObj['days'] : array();
        $prevTier = isset($prevObj['source']) ? $prevObj['source'] : 'public';
        $prevRank = hm_source_rank($prevTier);
        $res = $results[$key];

        if (!empty($res['ok'])) {
          $merged = $prevDays;
          $ws = isset($res['windowStart']) ? $res['windowStart'] : null;
          $we = isset($res['windowEnd']) ? $res['windowEnd'] : null;
          $newTier = isset($res['source']) ? (string) $res['source'] : 'api';
          $newRank = hm_source_rank($newTier);

          if ($ws && $we && $newRank >= $prevRank && !empty($res['days'])) {
            $pruneStart = ($ws > $recentCutoff) ? $ws : $recentCutoff;
            foreach ($merged as $d => $_) {
              if ($d >= $pruneStart && $d <= $we) {
                unset($merged[$d]);
              }
            }
          }
          foreach ($res['days'] as $d => $c) {
            $cnt = (int) $c;
            if ($cnt <= 0) {
              continue;
            }
            if ($d >= $recentCutoff && $newRank >= $prevRank) {
              $merged[$d] = $cnt;
            } else {
              $merged[$d] = isset($merged[$d]) ? max($merged[$d], $cnt) : $cnt;
            }
          }
          ksort($merged);
          $platforms[$key] = array(
            'label' => $meta['label'],
            'unit' => $meta['unit'],
            'handle' => $meta['handle'],
            'url' => $meta['url'],
            'ok' => true,
            'archived' => !empty($merged),
            'syncedAt' => $nowIso,
            'source' => ($newRank >= $prevRank) ? $newTier : $prevTier,
            'days' => $merged,
          );
        } else {
          $platforms[$key] = array(
            'label' => $meta['label'],
            'unit' => $meta['unit'],
            'handle' => $meta['handle'],
            'url' => $meta['url'],
            'ok' => false,
            'archived' => !empty($prevDays),
            'syncedAt' => isset($prevObj['syncedAt']) ? $prevObj['syncedAt'] : $nowIso,
            'source' => $prevTier,
            'error' => isset($res['error']) ? $res['error'] : 'Sync failed',
            'days' => $prevDays,
          );
        }
      }

      $payload = array(
        'generatedAt' => $nowIso,
        'timezone' => $tz,
        'syncMode' => 'json-cache',
        'platforms' => $platforms,
      );
    }

    hm_write_cache_atomic($cfg['cache_file'], $payload);
    hm_write_archive_backup($cfg, $payload);

    if ($syncProjects && !is_array($forcedSourceResults)) {
      hm_sync_github_projects($cfg, $pdo);
    }

    return array('skipped' => false, 'payload' => $payload);
  } finally {
    hm_release_cooldown_lock($fp, $lockPath);
  }
}

function hm_is_allowed_cors_origin($cfg, $origin = null) {
  if ($origin === null) {
    $origin = isset($_SERVER['HTTP_ORIGIN']) ? trim((string) $_SERVER['HTTP_ORIGIN']) : '';
  }
  if ($origin === '') {
    return true;
  }
  $corsOrigins = (!empty($cfg['cors_origins']) && is_array($cfg['cors_origins'])) ? $cfg['cors_origins'] : array();
  return in_array($origin, $corsOrigins, true);
}

function hm_send_cors_headers($cfg, $methods = 'GET, OPTIONS', $allowHeaders = 'Content-Type') {
  $origin = isset($_SERVER['HTTP_ORIGIN']) ? trim((string) $_SERVER['HTTP_ORIGIN']) : '';
  $corsOrigins = (!empty($cfg['cors_origins']) && is_array($cfg['cors_origins'])) ? $cfg['cors_origins'] : array();
  if ($origin !== '' && in_array($origin, $corsOrigins, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
  }
  header('Vary: Origin');
  header('Access-Control-Allow-Methods: ' . $methods);
  header('Access-Control-Allow-Headers: ' . $allowHeaders);
  header('Content-Type: application/json; charset=utf-8');
  header('X-Content-Type-Options: nosniff');
}

function hm_safe_url($raw, $allowLocalPath = false) {
  $url = trim((string) $raw);
  if ($url === '') {
    return '';
  }
  if ($allowLocalPath && strpos($url, '/') === 0 && strpos($url, '//') !== 0 && strpos($url, '..') === false) {
    if (preg_match('#^/[A-Za-z0-9_./%-]+$#', $url)) {
      return $url;
    }
    return '';
  }
  if (filter_var($url, FILTER_VALIDATE_URL) !== false && preg_match('#^https?://#i', $url)) {
    return $url;
  }
  return '';
}

function hm_extract_linkedin_urn($raw) {
  $str = trim((string) $raw);
  if ($str === '') {
    return '';
  }
  if (preg_match('/urn:li:(activity|share|ugcPost):(\d{10,25})/i', $str, $m)) {
    return 'urn:li:' . strtolower($m[1]) . ':' . $m[2];
  }
  if (preg_match('/-(activity|share|ugcPost)-(\d{10,25})(?:[^0-9]|$)/i', $str, $m)) {
    $kind = strtolower($m[1]);
    if ($kind === 'ugcpost') {
      $kind = 'ugcPost';
    }
    return 'urn:li:' . $kind . ':' . $m[2];
  }
  return '';
}

function hm_sanitize_cert_slug($raw) {
  $s = strtolower(trim((string) $raw));
  $s = preg_replace('/[^a-z0-9]+/', '-', $s);
  $s = trim((string) $s, '-');
  if (strlen($s) > 100) {
    $s = substr($s, 0, 100);
    $s = rtrim($s, '-');
  }
  return $s !== '' ? $s : ('cert-' . substr(md5((string) microtime(true)), 0, 8));
}

function hm_normalize_cert_item($row, $defaultProfile = 'https://www.linkedin.com/in/rajadityaaa23/details/certifications/') {
  if (!is_array($row)) {
    return null;
  }
  $title = trim((string) (isset($row['title']) ? $row['title'] : (isset($row['name']) ? $row['name'] : '')));
  $issuer = trim((string) (isset($row['issuer']) ? $row['issuer'] : (isset($row['authority']) ? $row['authority'] : 'Verified Issuer')));
  if ($title === '') {
    return null;
  }
  $rawSlug = isset($row['slug']) && $row['slug'] !== '' ? $row['slug'] : ($title . '-' . $issuer);
  $postRaw = isset($row['linkedin_post_url']) ? $row['linkedin_post_url'] : (isset($row['linkedinPostUrl']) ? $row['linkedinPostUrl'] : '');
  $urnRaw = isset($row['linkedin_embed_urn']) ? $row['linkedin_embed_urn'] : (isset($row['linkedinEmbedUrn']) ? $row['linkedinEmbedUrn'] : '');
  $urn = hm_extract_linkedin_urn($urnRaw !== '' ? $urnRaw : $postRaw);
  $postUrl = hm_safe_url($postRaw, false);
  if ($postUrl === '' && $urn !== '') {
    $postUrl = 'https://www.linkedin.com/feed/update/' . $urn . '/';
  }
  $issuedDate = trim((string) (isset($row['issued_date']) ? $row['issued_date'] : (isset($row['issuedDate']) ? $row['issuedDate'] : '')));
  $issuedLabel = substr(trim((string) (isset($row['issued_label']) ? $row['issued_label'] : (isset($row['issuedLabel']) ? $row['issuedLabel'] : 'Issued'))), 0, 48);
  if (!preg_match('/(?:19|20)\d{2}/', $issuedLabel) && preg_match('/^((?:19|20)\d{2})(?:-(\d{2})(?:-(\d{2}))?)?/', $issuedDate, $dm)) {
    if ($issuedLabel !== '' && strcasecmp($issuedLabel, 'Issued') !== 0 && strcasecmp($issuedLabel, 'Verified') !== 0) {
      $issuedLabel = substr($issuedLabel . ' ' . $dm[1], 0, 48);
    } else {
      $months = array('Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec');
      $mon = isset($dm[2]) ? $months[max(0, min(11, ((int) $dm[2]) - 1))] : '';
      $day = isset($dm[3]) ? (int) $dm[3] : 0;
      $issuedLabel = ($mon !== '' && $day > 1) ? ($mon . ' ' . $day . ', ' . $dm[1]) : (($mon !== '') ? ($mon . ' ' . $dm[1]) : $dm[1]);
    }
  }
  return array(
    'slug' => hm_sanitize_cert_slug($rawSlug),
    'title' => substr($title, 0, 180),
    'issuer' => substr($issuer !== '' ? $issuer : 'Verified', 0, 120),
    'issuedLabel' => $issuedLabel,
    'issuedDate' => $issuedDate,
    'credentialId' => substr(trim((string) (isset($row['credential_id']) ? $row['credential_id'] : (isset($row['credentialId']) ? $row['credentialId'] : ''))), 0, 80),
    'verifyUrl' => hm_safe_url(isset($row['verify_url']) ? $row['verify_url'] : (isset($row['verifyUrl']) ? $row['verifyUrl'] : ''), false),
    'linkedinPostUrl' => $postUrl,
    'linkedinEmbedUrn' => $urn,
    'linkedinProfileUrl' => hm_safe_url(isset($row['linkedin_profile_url']) ? $row['linkedin_profile_url'] : (isset($row['linkedinProfileUrl']) ? $row['linkedinProfileUrl'] : $defaultProfile), false) ?: $defaultProfile,
    'pdfUrl' => hm_safe_url(isset($row['pdf_url']) ? $row['pdf_url'] : (isset($row['pdfUrl']) ? $row['pdfUrl'] : ''), true),
    'badgeLabel' => substr(trim((string) (isset($row['badge_label']) ? $row['badge_label'] : (isset($row['badgeLabel']) ? $row['badgeLabel'] : 'Verified'))), 0, 48) ?: 'Verified',
    'sortOrder' => isset($row['sort_order']) ? (int) $row['sort_order'] : (isset($row['sortOrder']) ? (int) $row['sortOrder'] : 100),
  );
}

function hm_load_cert_fallback($cfg) {
  $defaultProfile = !empty($cfg['linkedin_certs_profile_url']) ? $cfg['linkedin_certs_profile_url'] : 'https://www.linkedin.com/in/rajadityaaa23/details/certifications/';
  $path = isset($cfg['certs_fallback_file']) ? $cfg['certs_fallback_file'] : '';
  if ($path && is_file($path) && is_readable($path)) {
    $dec = json_decode((string) file_get_contents($path), true);
    if (is_array($dec) && isset($dec['certifications']) && is_array($dec['certifications'])) {
      $dec['schemaVersion'] = (!empty($dec['schemaVersion']) && (int) $dec['schemaVersion'] >= 2) ? (int) $dec['schemaVersion'] : 2;
      $dec['linkedinProfileUrl'] = $defaultProfile;
      return $dec;
    }
  }
  $normalized = array();
  foreach (hm_baseline_certs($defaultProfile) as $row) {
    $item = hm_normalize_cert_item($row, $defaultProfile);
    if ($item) {
      $normalized[] = $item;
    }
  }
  return array(
    'schemaVersion' => 2,
    'generatedAt' => gmdate('c'),
    'syncMode' => 'baseline-snapshot',
    'linkedinProfileUrl' => $defaultProfile,
    'certifications' => $normalized,
  );
}

function hm_read_mysql_certs($cfg, $pdo) {
  if (!$pdo) {
    return null;
  }
  $defaultProfile = !empty($cfg['linkedin_certs_profile_url']) ? $cfg['linkedin_certs_profile_url'] : 'https://www.linkedin.com/in/rajadityaaa23/details/certifications/';
  hm_ensure_certs_schema($pdo, true);
  try {
    $totalRows = (int) $pdo->query('SELECT COUNT(*) FROM linkedin_certifications')->fetchColumn();
    if ($totalRows <= 0) {
      return null;
    }
    $rows = $pdo->query('SELECT * FROM linkedin_certifications WHERE is_published = 1 ORDER BY sort_order ASC, COALESCE(issued_date, "1970-01-01") DESC, id DESC')->fetchAll();
    $bySlug = array();
    foreach ($rows as $row) {
      $item = hm_normalize_cert_item($row, $defaultProfile);
      if ($item) {
        $bySlug[$item['slug']] = $item;
      }
    }
    $certs = array_values($bySlug);
    usort($certs, function ($a, $b) {
      if ($a['sortOrder'] !== $b['sortOrder']) {
        return ($a['sortOrder'] < $b['sortOrder']) ? -1 : 1;
      }
      return strcmp((string) $b['issuedDate'], (string) $a['issuedDate']);
    });
    return array(
      'schemaVersion' => 2,
      'generatedAt' => gmdate('c'),
      'syncMode' => 'mysql+admin',
      'linkedinProfileUrl' => $defaultProfile,
      'certifications' => $certs,
    );
  } catch (\Throwable $e) {
    return null;
  }
}

function hm_build_certs_payload($cfg, $pdo = null) {
  $defaultProfile = !empty($cfg['linkedin_certs_profile_url']) ? $cfg['linkedin_certs_profile_url'] : 'https://www.linkedin.com/in/rajadityaaa23/details/certifications/';
  $bySlug = array();
  $syncMode = 'baseline-snapshot';

  if ($pdo) {
    hm_ensure_certs_schema($pdo, true);
    try {
      $totalRows = (int) $pdo->query('SELECT COUNT(*) FROM linkedin_certifications')->fetchColumn();
      if ($totalRows > 0) {
        $syncMode = 'mysql+admin';
        $rows = $pdo->query('SELECT * FROM linkedin_certifications WHERE is_published = 1 ORDER BY sort_order ASC, COALESCE(issued_date, "1970-01-01") DESC, id DESC')->fetchAll();
        foreach ($rows as $row) {
          $item = hm_normalize_cert_item($row, $defaultProfile);
          if ($item) {
            $bySlug[$item['slug']] = $item;
          }
        }
      }
    } catch (\Throwable $e) {
    }
  }

  if ($syncMode !== 'mysql+admin') {
    $fb = hm_load_cert_fallback($cfg);
    foreach ($fb['certifications'] as $row) {
      $item = hm_normalize_cert_item($row, $defaultProfile);
      if ($item) {
        $bySlug[$item['slug']] = $item;
      }
    }
  }

  $gistUrl = !empty($cfg['certs_gist_raw_url']) ? hm_safe_url($cfg['certs_gist_raw_url'], false) : '';
  if ($gistUrl !== '') {
    $res = hm_http_request($gistUrl, 'GET', array('Accept: application/json'), null, 6);
    if (!empty($res['ok']) && strlen((string) $res['body']) <= 200000) {
      $decoded = json_decode((string) $res['body'], true);
      $list = is_array($decoded) && isset($decoded['certifications']) && is_array($decoded['certifications'])
        ? $decoded['certifications']
        : (is_array($decoded) ? $decoded : array());
      foreach ($list as $row) {
        $item = hm_normalize_cert_item($row, $defaultProfile);
        if ($item && !isset($bySlug[$item['slug']])) {
          $bySlug[$item['slug']] = $item;
        }
      }
      if ($syncMode === 'mysql+admin') {
        $syncMode = 'mysql+gist';
      } elseif (!empty($bySlug)) {
        $syncMode = 'gist-sync';
      }
    }
  }

  $certs = array_values($bySlug);
  usort($certs, function ($a, $b) {
    if ($a['sortOrder'] !== $b['sortOrder']) {
      return ($a['sortOrder'] < $b['sortOrder']) ? -1 : 1;
    }
    return strcmp((string) $b['issuedDate'], (string) $a['issuedDate']);
  });

  return array(
    'schemaVersion' => 2,
    'generatedAt' => gmdate('c'),
    'syncMode' => $syncMode,
    'linkedinProfileUrl' => $defaultProfile,
    'certifications' => $certs,
  );
}

function hm_sync_certs_cache($cfg, $pdo = null) {
  $payload = hm_build_certs_payload($cfg, $pdo);
  if (!empty($cfg['certs_cache_file']) && is_array($payload) && !empty($payload['schemaVersion']) && (int) $payload['schemaVersion'] >= 2) {
    hm_write_cache_atomic($cfg['certs_cache_file'], $payload);
  }
  return $payload;
}
