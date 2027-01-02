<?php
/**
 * Permanent GitHub Portfolio Projects API Endpoint
 * - GET  /api/projects.php -> Serves archived pinned GitHub repositories (CORS + lazy refresh)
 * - POST /api/projects.php -> Optional HMAC/secret-protected ingestion endpoint
 */

require_once __DIR__ . '/heatmap-lib.php';

$cfg = hm_load_config();
hm_send_cors_headers($cfg, 'GET, POST, OPTIONS', 'Content-Type, X-Heatmap-Secret');

$method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
if ($method === 'OPTIONS') {
  http_response_code(204);
  exit;
}

if ($method === 'POST') {
  if (!hm_is_allowed_cors_origin($cfg)) {
    http_response_code(403);
    echo json_encode(array('ok' => false, 'error' => 'Forbidden origin'));
    exit;
  }
  $secret = isset($cfg['sync_secret']) ? (string) $cfg['sync_secret'] : '';
  $hdr = isset($_SERVER['HTTP_X_HEATMAP_SECRET']) ? (string) $_SERVER['HTTP_X_HEATMAP_SECRET'] : '';
  if ($secret === '' || $hdr === '' || !hash_equals($secret, $hdr)) {
    http_response_code(403);
    echo json_encode(array('ok' => false, 'error' => 'Forbidden'));
    exit;
  }
  $maxBytes = 1048576;
  $contentLength = isset($_SERVER['CONTENT_LENGTH']) ? (int) $_SERVER['CONTENT_LENGTH'] : 0;
  if ($contentLength > $maxBytes) {
    http_response_code(413);
    echo json_encode(array('ok' => false, 'error' => 'Payload too large'));
    exit;
  }
  $inFp = @fopen('php://input', 'rb');
  $raw = $inFp ? @stream_get_contents($inFp, $maxBytes + 1) : false;
  if ($inFp) {
    @fclose($inFp);
  }
  if ($raw === false || strlen($raw) > $maxBytes) {
    http_response_code(413);
    echo json_encode(array('ok' => false, 'error' => 'Payload too large'));
    exit;
  }
  $body = json_decode((string) $raw, true);
  if (!is_array($body) || !isset($body['projects']) || !is_array($body['projects'])) {
    http_response_code(400);
    echo json_encode(array('ok' => false, 'error' => 'Invalid payload'));
    exit;
  }
  $pdo = hm_pdo($cfg);
  $payload = hm_sync_github_projects($cfg, $pdo, $body['projects']);
  http_response_code(200);
  echo json_encode($payload, JSON_UNESCAPED_SLASHES);
  exit;
}

if ($method !== 'GET') {
  http_response_code(405);
  echo json_encode(array('ok' => false, 'error' => 'Method not allowed'));
  exit;
}

$forceSync = false;
$hdrSecret = isset($_SERVER['HTTP_X_HEATMAP_SECRET']) ? (string) $_SERVER['HTTP_X_HEATMAP_SECRET'] : '';
if (!empty($_GET['refresh']) && !empty($cfg['sync_secret']) && $hdrSecret !== '') {
  if (hash_equals((string) $cfg['sync_secret'], $hdrSecret)) {
    $forceSync = true;
  }
}

$cachePath = isset($cfg['projects_cache_file']) ? $cfg['projects_cache_file'] : '';
$projectsLock = !empty($cfg['projects_lock_file']) ? $cfg['projects_lock_file'] : (dirname(__DIR__) . '/data/backups/.projects.lock');
$payload = null;
if (!$forceSync && $cachePath && is_file($cachePath) && is_readable($cachePath)) {
  $decoded = json_decode((string) file_get_contents($cachePath), true);
  if (is_array($decoded) && !empty($decoded['pinnedOnly']) && isset($decoded['projects']) && is_array($decoded['projects'])) {
    $payload = $decoded;
  }
}

if (!$forceSync && $payload === null) {
  $pdo = hm_pdo($cfg);
  if ($pdo) {
    $dbPayload = hm_read_mysql_projects($pdo, $cfg);
    if ($dbPayload !== null) {
      $payload = $dbPayload;
      if ($cachePath !== '') {
        hm_write_cache_atomic($cachePath, $payload);
      }
    }
  }
}

if (!$forceSync && $payload === null) {
  $payload = hm_load_existing_projects($cfg);
}

$now = time();
$ttl = isset($cfg['refresh_ttl_seconds']) ? (int) $cfg['refresh_ttl_seconds'] : 900;
$cooldown = isset($cfg['lazy_cooldown_seconds']) ? (int) $cfg['lazy_cooldown_seconds'] : 120;
$generatedTs = ($payload && !empty($payload['generatedAt'])) ? strtotime($payload['generatedAt']) : 0;
$age = $generatedTs ? max(0, $now - $generatedTs) : $ttl + 1;

if ($forceSync || $payload === null) {
  $pdo = hm_pdo($cfg);
  $payload = hm_sync_github_projects($cfg, $pdo);
  if ($payload === null) {
    $payload = hm_load_existing_projects($cfg);
  }
  if ($payload === null) {
    http_response_code(503);
    echo json_encode(array('ok' => false, 'error' => 'Projects data unavailable'));
    exit;
  }
  $newTs = !empty($payload['generatedAt']) ? strtotime($payload['generatedAt']) : 0;
  $payload['ageSeconds'] = $newTs ? max(0, $now - $newTs) : 0;
  header('Cache-Control: no-cache, must-revalidate');
  echo json_encode($payload, JSON_UNESCAPED_SLASHES);
  exit;
}

$payload['ageSeconds'] = $age;
header('Cache-Control: no-cache, must-revalidate');
$jsonBody = json_encode($payload, JSON_UNESCAPED_SLASHES);
if ($jsonBody === false) {
  $jsonBody = '{}';
}

if (!empty($cfg['enable_lazy_refresh']) && ($age > $ttl || empty($payload['pinnedOnly']))) {
  $lockFp = hm_try_acquire_cooldown_lock($projectsLock, $cooldown);
  if ($lockFp !== null) {
    hm_finish_client_response($jsonBody);
    @set_time_limit(20);
    try {
      $pdo = hm_pdo($cfg);
      hm_sync_github_projects($cfg, $pdo);
    } finally {
      hm_release_cooldown_lock($lockFp, $projectsLock);
    }
    exit;
  }
}

echo $jsonBody;
