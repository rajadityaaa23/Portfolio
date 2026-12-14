<?php
/**
 * Universal Coding Heat Map API Endpoint
 * - GET  /api/heatmap.php        -> Serves normalized multi-platform activity JSON (with CORS + stale cache protection)
 * - POST /api/heatmap.php        -> Optional HMAC/secret-protected ingestion endpoint for external fallback workers
 */

require_once __DIR__ . '/heatmap-lib.php';

$cfg = hm_load_config();
hm_send_cors_headers($cfg, 'GET, POST, OPTIONS', 'Content-Type, X-Heatmap-Secret');

$method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
if ($method === 'OPTIONS') {
  http_response_code(204);
  exit;
}

// Optional secret-protected ingest/manual sync push (e.g., if a GitHub Action pushes private/WAF-protected platform counts)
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
  if (!is_array($body) || empty($body['platforms']) || !is_array($body['platforms'])) {
    http_response_code(400);
    echo json_encode(array('ok' => false, 'error' => 'Invalid payload'));
    exit;
  }
  $syncRes = hm_sync_all($cfg, $body['platforms']);
  http_response_code(200);
  echo json_encode(array('ok' => true, 'skipped' => !empty($syncRes['skipped'])));
  exit;
}

if ($method !== 'GET') {
  http_response_code(405);
  echo json_encode(array('ok' => false, 'error' => 'Method not allowed'));
  exit;
}

// Protected on-demand refresh query (secret passed via X-Heatmap-Secret header, never URL query string)
$forceSync = false;
$hdrSecret = isset($_SERVER['HTTP_X_HEATMAP_SECRET']) ? (string) $_SERVER['HTTP_X_HEATMAP_SECRET'] : '';
if (!empty($_GET['refresh']) && !empty($cfg['sync_secret']) && $hdrSecret !== '') {
  if (hash_equals((string) $cfg['sync_secret'], $hdrSecret)) {
    $forceSync = true;
  }
}

$payload = null;
$cachePath = $cfg['cache_file'];
if (!$forceSync && is_file($cachePath) && is_readable($cachePath)) {
  $decoded = json_decode((string) file_get_contents($cachePath), true);
  if (is_array($decoded) && isset($decoded['platforms'])) {
    $payload = $decoded;
  }
}

if (!$forceSync && $payload === null) {
  $pdo = hm_pdo($cfg);
  if ($pdo) {
    $dbPayload = hm_read_mysql_payload($pdo, $cfg);
    $hasAnyDays = false;
    foreach ($dbPayload['platforms'] as $p) {
      if (!empty($p['days'])) {
        $hasAnyDays = true;
        break;
      }
    }
    if ($hasAnyDays) {
      $payload = $dbPayload;
      hm_write_cache_atomic($cachePath, $payload);
    }
  }
}

if (!$forceSync && $payload === null) {
  $payload = hm_load_existing_snapshot($cfg);
}

$now = time();
$ttl = isset($cfg['refresh_ttl_seconds']) ? (int) $cfg['refresh_ttl_seconds'] : 900;
$cooldown = isset($cfg['lazy_cooldown_seconds']) ? (int) $cfg['lazy_cooldown_seconds'] : 120;
$maxLazy = isset($cfg['max_lazy_platforms_per_request']) ? (int) $cfg['max_lazy_platforms_per_request'] : 2;
$generatedTs = ($payload && !empty($payload['generatedAt'])) ? strtotime($payload['generatedAt']) : 0;
$age = $generatedTs ? max(0, $now - $generatedTs) : $ttl + 1;

if ($forceSync || $payload === null) {
  $syncRes = hm_sync_all($cfg, null, $forceSync ? true : false);
  if (!empty($syncRes['payload'])) {
    $payload = $syncRes['payload'];
    $age = 0;
  } elseif ($payload === null) {
    $payload = hm_load_existing_snapshot($cfg);
  }
  if ($payload === null) {
    http_response_code(503);
    echo json_encode(array('ok' => false, 'error' => 'Heatmap data unavailable'));
    exit;
  }
  $payload['ageSeconds'] = $age;
  $payload['stale'] = ($age > $ttl * 2);
  header('Cache-Control: public, max-age=120, stale-while-revalidate=600');
  echo json_encode($payload, JSON_UNESCAPED_SLASHES);
  exit;
}

$payload['ageSeconds'] = $age;
$payload['stale'] = ($age > $ttl * 2);
header('Cache-Control: public, max-age=120, stale-while-revalidate=600');
$jsonBody = json_encode($payload, JSON_UNESCAPED_SLASHES);
if ($jsonBody === false) {
  $jsonBody = '{}';
}

if (!empty($cfg['enable_lazy_refresh']) && $age > $ttl) {
  $lockFp = hm_try_acquire_cooldown_lock($cfg['lock_file'], $cooldown);
  if ($lockFp !== null) {
    hm_finish_client_response($jsonBody);
    @set_time_limit(25);
    hm_sync_all($cfg, null, false, array(
      'lock_fp' => $lockFp,
      'max_platforms' => $maxLazy,
    ));
    exit;
  }
}

echo $jsonBody;
