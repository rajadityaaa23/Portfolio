#!/usr/bin/env php
<?php
/**
 * Scheduled cPanel Cron Job for Universal Coding Heat Map Sync
 * Example cPanel Cron (every 15 minutes — Minute: every-15-minutes preset in cPanel):
 *   php -q /home/<cpanel-user>/rajadityaaa23.dev/cron/sync-heatmap.php >/dev/null 2>&1
 */

if (PHP_SAPI !== 'cli') {
  http_response_code(403);
  header('Content-Type: text/plain; charset=utf-8');
  echo "Forbidden: CLI execution only.\n";
  exit(1);
}

require_once dirname(__DIR__) . '/api/heatmap-lib.php';

$cfg = hm_load_config();
$res = hm_sync_all($cfg);

if (!empty($res['skipped'])) {
  fwrite(STDOUT, "[sync-heatmap] skipped: " . $res['reason'] . "\n");
  exit(0);
}

$payload = isset($res['payload']) ? $res['payload'] : array();
$platforms = isset($payload['platforms']) ? $payload['platforms'] : array();
$summary = array();
foreach ($platforms as $key => $info) {
  $count = isset($info['days']) ? array_sum($info['days']) : 0;
  $okStr = !empty($info['ok']) ? 'OK' : ('ERR:' . (isset($info['error']) ? $info['error'] : 'unknown'));
  $summary[] = $key . '=' . $okStr . '(' . $count . ')';
}
fwrite(STDOUT, '[sync-heatmap] mode=' . (isset($payload['syncMode']) ? $payload['syncMode'] : 'unknown') . ' ' . implode(' ', $summary) . "\n");
