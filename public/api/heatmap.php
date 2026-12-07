<?php
/**
 * Universal Coding Heat Map API Endpoint
 * - GET  /api/heatmap.php        -> Serves normalized multi-platform activity JSON (with CORS + stale cache protection)
 * - POST /api/heatmap.php        -> Optional HMAC/secret-protected ingestion endpoint for external fallback workers
 */

require_once __DIR__ . '/heatmap-lib.php';

$cfg = hm_load_config();

// Dynamic CORS header handling for rajadityaaa23.dev, localhost, and Vercel deployments
$origin = isset($_SERVER['HTTP_ORIGIN']) ? trim((string) $_SERVER['HTTP_ORIGIN']) : '';
$allowedOrigin = '';
if ($origin !== '') {
  if (!empty($cfg['cors_origins']) && in_array($origin, $cfg['cors_origins'], true)) {
    $allowedOrigin = $origin;
  } elseif (!empty($cfg['allow_vercel_previews']) && preg_match('#^https://[a-z0-9.-]+\.vercel\.app$#i', $origin)) {
    $allowedOrigin = $origin;
  }
}
if ($allowedOrigin !== '') {
  header('Access-Control-Allow-Origin: ' . $allowedOrigin);
  header('Vary: Origin');
} else {
  header('Access-Control-Allow-Origin: *');
}
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-Heatmap-Secret');
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
if ($method === 'OPTIONS') {
  http_response_code(204);
  exit;
}

// Optional secret-protected ingest/manual sync push (e.g., if a GitHub Action pushes private/WAF-protected platform counts)
if ($method === 'POST') {
  $secret = isset($cfg['sync_secret']) ? (string) $cfg['sync_secret'] : '';
  $hdr = isset($_SERVER['HTTP_X_HEATMAP_SECRET']) ? (string) $_SERVER['HTTP_X_HEATMAP_SECRET'] : '';
  if ($secret === '' || $hdr === '' || !hash_equals($secret, $hdr)) {
    http_response_code(403);
    echo json_encode(array('ok' => false, 'error' => 'Forbidden'));
    exit;
  }
  $raw = file_get_contents('php://input');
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

// Protected on-demand refresh query
$forceSync = false;
if (!empty($_GET['refresh']) && !empty($cfg['sync_secret']) && isset($_GET['key'])) {
  if (hash_equals((string) $cfg['sync_secret'], (string) $_GET['key'])) {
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

$now = time();
$ttl = isset($cfg['refresh_ttl_seconds']) ? (int) $cfg['refresh_ttl_seconds'] : 900;
$cooldown = isset($cfg['lazy_cooldown_seconds']) ? (int) $cfg['lazy_cooldown_seconds'] : 120;
$generatedTs = ($payload && !empty($payload['generatedAt'])) ? strtotime($payload['generatedAt']) : 0;
$age = $generatedTs ? max(0, $now - $generatedTs) : $ttl + 1;
$lockMtime = is_file($cfg['lock_file']) ? (int) @filemtime($cfg['lock_file']) : 0;

if ($forceSync || ($payload === null) || (!empty($cfg['enable_lazy_refresh']) && $age > $ttl && ($now - $lockMtime) > $cooldown)) {
  $syncRes = hm_sync_all($cfg);
  if (!empty($syncRes['payload'])) {
    $payload = $syncRes['payload'];
    $age = 0;
  }
}

if ($payload === null) {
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
