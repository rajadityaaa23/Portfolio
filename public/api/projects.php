<?php
/**
 * Permanent GitHub Portfolio Projects API Endpoint
 * - GET  /api/projects.php -> Serves archived GitHub `portfolio`-topic repositories (CORS + lazy refresh)
 * - POST /api/projects.php -> Optional HMAC/secret-protected ingestion endpoint
 */

require_once __DIR__ . '/heatmap-lib.php';

$cfg = hm_load_config();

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

if ($method === 'POST') {
  $secret = isset($cfg['sync_secret']) ? (string) $cfg['sync_secret'] : '';
  $hdr = isset($_SERVER['HTTP_X_HEATMAP_SECRET']) ? (string) $_SERVER['HTTP_X_HEATMAP_SECRET'] : '';
  if ($secret === '' || $hdr === '' || !hash_equals($secret, $hdr)) {
    http_response_code(403);
    echo json_encode(array('ok' => false, 'error' => 'Forbidden'));
    exit;
  }
  $body = json_decode((string) file_get_contents('php://input'), true);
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

$forceSync = false;
if (!empty($_GET['refresh']) && !empty($cfg['sync_secret']) && isset($_GET['key'])) {
  if (hash_equals((string) $cfg['sync_secret'], (string) $_GET['key'])) {
    $forceSync = true;
  }
}

$cachePath = isset($cfg['projects_cache_file']) ? $cfg['projects_cache_file'] : '';
$payload = null;
if (!$forceSync && $cachePath && is_file($cachePath) && is_readable($cachePath)) {
  $decoded = json_decode((string) file_get_contents($cachePath), true);
  if (is_array($decoded) && isset($decoded['projects'])) {
    $payload = $decoded;
  }
}

$now = time();
$ttl = isset($cfg['refresh_ttl_seconds']) ? (int) $cfg['refresh_ttl_seconds'] : 900;
$generatedTs = ($payload && !empty($payload['generatedAt'])) ? strtotime($payload['generatedAt']) : 0;
$age = $generatedTs ? max(0, $now - $generatedTs) : $ttl + 1;

if ($forceSync || $payload === null || (!empty($cfg['enable_lazy_refresh']) && $age > $ttl)) {
  $pdo = hm_pdo($cfg);
  $payload = hm_sync_github_projects($cfg, $pdo);
  $age = 0;
}

if ($payload === null) {
  $payload = hm_load_existing_projects($cfg);
}

$payload['ageSeconds'] = $age;
header('Cache-Control: public, max-age=120, stale-while-revalidate=600');
echo json_encode($payload, JSON_UNESCAPED_SLASHES);
