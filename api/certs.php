<?php
/**
 * LinkedIn Verified Certifications Public Read API (PHP 7.4+ / 8.x compatible)
 * - GET /api/certs.php -> Serves published certifications from MySQL / Gist / fallback snapshot with CORS + atomic cache
 */

require_once __DIR__ . '/heatmap-lib.php';

$cfg = hm_load_config();
hm_send_cors_headers($cfg, 'GET, OPTIONS', 'Content-Type');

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
if (!empty($_GET['refresh']) && !empty($cfg['sync_secret']) && isset($_GET['key'])) {
  if (hash_equals((string) $cfg['sync_secret'], (string) $_GET['key'])) {
    $forceRefresh = true;
  }
}

$cachePath = isset($cfg['certs_cache_file']) ? $cfg['certs_cache_file'] : '';
$payload = null;
if (!$forceRefresh && $cachePath && is_file($cachePath) && is_readable($cachePath)) {
  $decoded = json_decode((string) file_get_contents($cachePath), true);
  if (is_array($decoded) && isset($decoded['certifications']) && !empty($decoded['schemaVersion']) && (int) $decoded['schemaVersion'] >= 2) {
    $payload = $decoded;
  }
}

$now = time();
$ttl = isset($cfg['refresh_ttl_seconds']) ? (int) $cfg['refresh_ttl_seconds'] : 900;
$generatedTs = ($payload && !empty($payload['generatedAt'])) ? strtotime($payload['generatedAt']) : 0;
$age = $generatedTs ? max(0, $now - $generatedTs) : $ttl + 1;

if ($forceRefresh || $payload === null || (!empty($cfg['enable_lazy_refresh']) && $age > $ttl)) {
  $pdo = hm_pdo($cfg);
  $payload = hm_sync_certs_cache($cfg, $pdo);
  $age = 0;
}

$payload['ok'] = true;
$payload['ageSeconds'] = $age;
header('Cache-Control: public, max-age=120, stale-while-revalidate=600');
echo json_encode($payload, JSON_UNESCAPED_SLASHES);
