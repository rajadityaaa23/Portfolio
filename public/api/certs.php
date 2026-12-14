<?php
/**
 * LinkedIn Verified Certifications Public Read API (PHP 7.4+ / 8.x compatible)
 * - GET /api/certs.php -> Serves published certifications from MySQL / Gist / fallback snapshot with CORS + atomic cache
 */

require_once __DIR__ . '/heatmap-lib.php';

$cfg = hm_load_config();
hm_send_cors_headers($cfg, 'GET, OPTIONS', 'Content-Type, X-Heatmap-Secret');

$method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
if ($method === 'OPTIONS') {
  http_response_code(204);
  exit;
}

if ($method !== 'GET') {
  http_response_code(405);
  echo json_encode(array('ok' => false, 'error' => 'Method not allowed'));
  exit;
}

$forceRefresh = false;
$hdrSecret = isset($_SERVER['HTTP_X_HEATMAP_SECRET']) ? (string) $_SERVER['HTTP_X_HEATMAP_SECRET'] : '';
if (!empty($_GET['refresh']) && !empty($cfg['sync_secret']) && $hdrSecret !== '') {
  if (hash_equals((string) $cfg['sync_secret'], $hdrSecret)) {
    $forceRefresh = true;
  }
}

$cachePath = isset($cfg['certs_cache_file']) ? $cfg['certs_cache_file'] : '';
$certsLock = !empty($cfg['certs_lock_file']) ? $cfg['certs_lock_file'] : (dirname(__DIR__) . '/data/backups/.certs.lock');
$payload = null;
if (!$forceRefresh && $cachePath && is_file($cachePath) && is_readable($cachePath)) {
  $decoded = json_decode((string) file_get_contents($cachePath), true);
  if (is_array($decoded) && isset($decoded['certifications']) && !empty($decoded['schemaVersion']) && (int) $decoded['schemaVersion'] >= 2) {
    $payload = $decoded;
  }
}

if (!$forceRefresh && $payload === null) {
  $pdo = hm_pdo($cfg);
  if ($pdo) {
    $dbPayload = hm_read_mysql_certs($cfg, $pdo);
    if ($dbPayload !== null) {
      $payload = $dbPayload;
      if ($cachePath !== '' && !empty($payload['schemaVersion']) && (int) $payload['schemaVersion'] >= 2) {
        hm_write_cache_atomic($cachePath, $payload);
      }
    }
  }
}

if (!$forceRefresh && $payload === null) {
  $payload = hm_load_cert_fallback($cfg);
  if (is_array($payload)) {
    $payload['schemaVersion'] = (!empty($payload['schemaVersion']) && (int) $payload['schemaVersion'] >= 2) ? (int) $payload['schemaVersion'] : 2;
  }
}

$now = time();
$ttl = isset($cfg['refresh_ttl_seconds']) ? (int) $cfg['refresh_ttl_seconds'] : 900;
$cooldown = isset($cfg['lazy_cooldown_seconds']) ? (int) $cfg['lazy_cooldown_seconds'] : 120;
$generatedTs = ($payload && !empty($payload['generatedAt'])) ? strtotime($payload['generatedAt']) : 0;
$age = $generatedTs ? max(0, $now - $generatedTs) : $ttl + 1;

if ($forceRefresh || $payload === null) {
  $pdo = hm_pdo($cfg);
  $payload = hm_sync_certs_cache($cfg, $pdo);
  $age = 0;
}

if (!is_array($payload)) {
  $payload = hm_load_cert_fallback($cfg);
}

$payload['schemaVersion'] = (!empty($payload['schemaVersion']) && (int) $payload['schemaVersion'] >= 2) ? (int) $payload['schemaVersion'] : 2;
$payload['ok'] = true;
$payload['ageSeconds'] = $age;
header('Cache-Control: public, max-age=120, stale-while-revalidate=600');
$jsonBody = json_encode($payload, JSON_UNESCAPED_SLASHES);
if ($jsonBody === false) {
  $jsonBody = '{}';
}

if (!$forceRefresh && !empty($cfg['enable_lazy_refresh']) && $age > $ttl) {
  $lockFp = hm_try_acquire_cooldown_lock($certsLock, $cooldown);
  if ($lockFp !== null) {
    hm_finish_client_response($jsonBody);
    @set_time_limit(20);
    try {
      $pdo = hm_pdo($cfg);
      hm_sync_certs_cache($cfg, $pdo);
    } finally {
      hm_release_cooldown_lock($lockFp, $certsLock);
    }
    exit;
  }
}

echo $jsonBody;
