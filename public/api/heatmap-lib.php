<?php
/**
 * Universal Coding Heat Map Aggregation Library (PHP 7.4+ / 8.x compatible)
 */

function hm_load_config() {
  $defaults = require __DIR__ . '/heatmap-config.example.php';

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

  $cfg = array_replace_recursive($defaults, $override);

  $envMap = array(
    'HM_DB_HOST'     => array('db', 'host'),
    'HM_DB_NAME'     => array('db', 'name'),
    'HM_DB_USER'     => array('db', 'user'),
    'HM_DB_PASS'     => array('db', 'pass'),
    'HM_GH_TOKEN'    => array('github_token'),
    'HM_SYNC_SECRET' => array('sync_secret'),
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
    return new PDO($dsn, $cfg['db']['user'], (string) $cfg['db']['pass'], array(
      PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
      PDO::ATTR_TIMEOUT            => 4,
    ));
  } catch (\Throwable $e) {
    return null;
  }
}

function hm_normalize_date($raw) {
  if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', trim((string) $raw), $m)) {
    return sprintf('%04d-%02d-%02d', (int) $m[1], (int) $m[2], (int) $m[3]);
  }
  return null;
}

function hm_http_request($url, $method = 'GET', $headers = array(), $body = null, $timeout = 12) {
  $ua = 'Mozilla/5.0 (compatible; AdityaPortfolioSync/1.0)';
  if (function_exists('curl_init')) {
    $ch = curl_init($url);
    $reqHeaders = array_merge(array('User-Agent: ' . $ua), $headers);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_MAXREDIRS, 3);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 6);
    curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $reqHeaders);
    curl_setopt($ch, CURLOPT_ENCODING, '');
    if (strtoupper($method) === 'POST') {
      curl_setopt($ch, CURLOPT_POST, true);
      curl_setopt($ch, CURLOPT_POSTFIELDS, (string) $body);
    }
    $res = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($res === false) {
      return array('ok' => false, 'status' => $status, 'error' => $err ?: 'cURL failure', 'body' => '');
    }
    return array('ok' => ($status >= 200 && $status < 300), 'status' => $status, 'error' => '', 'body' => $res);
  }

  $hdrText = "User-Agent: " . $ua . "\r\n";
  foreach ($headers as $h) {
    $hdrText .= $h . "\r\n";
  }
  $opts = array(
    'http' => array(
      'method'  => strtoupper($method),
      'header'  => $hdrText,
      'timeout' => $timeout,
      'ignore_errors' => true,
    ),
  );
  if ($body !== null) {
    $opts['http']['content'] = (string) $body;
  }
  $ctx = stream_context_create($opts);
  $res = @file_get_contents($url, false, $ctx);
  $status = 0;
  if (isset($http_response_header[0]) && preg_match('/HTTP\/\S+\s+(\d{3})/', $http_response_header[0], $m)) {
    $status = (int) $m[1];
  }
  return array(
    'ok'     => ($res !== false && $status >= 200 && $status < 300),
    'status' => $status,
    'error'  => ($res === false ? 'HTTP stream request failed' : ''),
    'body'   => ($res === false ? '' : $res),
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
  $url = 'https://codeforces.com/api/user.status?handle=' . rawurlencode($handle) . '&from=1&count=10000';
  $res = hm_http_request($url, 'GET');
  if (!$res['ok']) {
    return array('ok' => false, 'error' => 'Codeforces HTTP ' . $res['status'] . ' ' . $res['error']);
  }
  $json = json_decode($res['body'], true);
  if (!is_array($json) || (isset($json['status']) ? $json['status'] : '') !== 'OK' || !isset($json['result']) || !is_array($json['result'])) {
    return array('ok' => false, 'error' => 'Codeforces invalid response');
  }
  $tz = new DateTimeZone($tzName);
  $days = array();
  foreach ($json['result'] as $sub) {
    if (!isset($sub['creationTimeSeconds'])) {
      continue;
    }
    $dt = new DateTimeImmutable('@' . (int) $sub['creationTimeSeconds']);
    $d = $dt->setTimezone($tz)->format('Y-m-d');
    $days[$d] = isset($days[$d]) ? $days[$d] + 1 : 1;
  }
  return array('ok' => true, 'days' => $days, 'windowStart' => '2010-01-01', 'windowEnd' => gmdate('Y-m-d'), 'source' => 'rest-api');
}

function hm_fetch_codechef($handle) {
  $url = 'https://www.codechef.com/users/' . rawurlencode($handle);
  $res = hm_http_request($url, 'GET');
  if (!$res['ok']) {
    return array('ok' => false, 'error' => 'CodeChef HTTP ' . $res['status'] . ' ' . $res['error']);
  }
  if (!preg_match('/var\s+userDailySubmissionsStats\s*=\s*(\[[^;]+\]);/', $res['body'], $m)) {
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
  return array('ok' => true, 'days' => $days, 'windowStart' => '2012-01-01', 'windowEnd' => gmdate('Y-m-d'), 'source' => 'rest-api');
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

function hm_upsert_mysql_platform($pdo, $platform, $meta, $res) {
  $nowSql = gmdate('Y-m-d H:i:s');
  $stmtStatus = $pdo->prepare(
    'INSERT INTO platform_sync_status (platform, handle, profile_url, last_attempt_at, last_success_at, last_error, window_start, window_end, remote_streak, remote_active_days)
     VALUES (:p, :h, :u, :attempt, :succ, :err, :ws, :we, :rs, :rad)
     ON DUPLICATE KEY UPDATE
       handle = VALUES(handle),
       profile_url = VALUES(profile_url),
       last_attempt_at = VALUES(last_attempt_at),
       last_success_at = COALESCE(VALUES(last_success_at), last_success_at),
       last_error = VALUES(last_error),
       window_start = COALESCE(VALUES(window_start), window_start),
       window_end = COALESCE(VALUES(window_end), window_end),
       remote_streak = COALESCE(VALUES(remote_streak), remote_streak),
       remote_active_days = COALESCE(VALUES(remote_active_days), remote_active_days)'
  );

  if (empty($res['ok'])) {
    $stmtStatus->execute(array(
      ':p' => $platform,
      ':h' => $meta['handle'],
      ':u' => $meta['url'],
      ':attempt' => $nowSql,
      ':succ' => null,
      ':err' => substr(isset($res['error']) ? $res['error'] : 'Sync failed', 0, 250),
      ':ws' => null,
      ':we' => null,
      ':rs' => null,
      ':rad' => null,
    ));
    return;
  }

  $pdo->beginTransaction();
  try {
    $days = isset($res['days']) && is_array($res['days']) ? $res['days'] : array();
    $ws = isset($res['windowStart']) ? $res['windowStart'] : null;
    $we = isset($res['windowEnd']) ? $res['windowEnd'] : null;

    // Clear 0-count days only inside the freshly returned upstream window so old years remain preserved forever.
    if ($ws && $we) {
      $del = $pdo->prepare('DELETE FROM daily_platform_activity WHERE platform = :p AND activity_date BETWEEN :ws AND :we');
      $del->execute(array(':p' => $platform, ':ws' => $ws, ':we' => $we));
    }

    if (!empty($days)) {
      $ins = $pdo->prepare(
        'INSERT INTO daily_platform_activity (platform, activity_date, activity_count)
         VALUES (:p, :d, :c)
         ON DUPLICATE KEY UPDATE activity_count = VALUES(activity_count)'
      );
      foreach ($days as $date => $count) {
        if ((int) $count > 0) {
          $ins->execute(array(':p' => $platform, ':d' => $date, ':c' => (int) $count));
        }
      }
    }

    $stmtStatus->execute(array(
      ':p' => $platform,
      ':h' => $meta['handle'],
      ':u' => $meta['url'],
      ':attempt' => $nowSql,
      ':succ' => $nowSql,
      ':err' => null,
      ':ws' => $ws,
      ':we' => $we,
      ':rs' => isset($res['remoteStreak']) ? $res['remoteStreak'] : null,
      ':rad' => isset($res['remoteActiveDays']) ? $res['remoteActiveDays'] : null,
    ));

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

function hm_sync_all($cfg, $forcedSourceResults = null) {
  $lockPath = $cfg['lock_file'];
  $lockDir = dirname($lockPath);
  if (!is_dir($lockDir)) {
    @mkdir($lockDir, 0755, true);
  }
  $fp = @fopen($lockPath, 'c+');
  if ($fp && !flock($fp, LOCK_EX | LOCK_NB)) {
    fclose($fp);
    return array('skipped' => true, 'reason' => 'Sync already in progress');
  }
  if ($fp) {
    @touch($lockPath);
  }

  try {
    $handles = $cfg['handles'];
    $tz = $cfg['timezone'];
    $metas = hm_platform_meta($handles);

    if (is_array($forcedSourceResults)) {
      $results = $forcedSourceResults;
    } else {
      $results = array(
        'github'     => hm_fetch_github($handles['github'], $cfg['github_token'], $tz),
        'leetcode'   => hm_fetch_leetcode($handles['leetcode']),
        'codeforces' => hm_fetch_codeforces($handles['codeforces'], $tz),
        'codechef'   => hm_fetch_codechef($handles['codechef']),
        'hackerrank' => hm_fetch_hackerrank($handles['hackerrank']),
      );
    }

    $pdo = hm_pdo($cfg);
    if ($pdo) {
      foreach ($results as $key => $res) {
        if (isset($metas[$key])) {
          hm_upsert_mysql_platform($pdo, $key, $metas[$key], $res);
        }
      }
      $payload = hm_read_mysql_payload($pdo, $cfg);
    } else {
      $existing = hm_load_existing_snapshot($cfg);
      $existingPlatforms = ($existing && isset($existing['platforms'])) ? $existing['platforms'] : array();
      $nowIso = gmdate('c');
      $platforms = array();

      foreach ($metas as $key => $meta) {
        $prevDays = isset($existingPlatforms[$key]['days']) && is_array($existingPlatforms[$key]['days'])
          ? $existingPlatforms[$key]['days']
          : array();
        $res = isset($results[$key]) ? $results[$key] : array('ok' => false, 'error' => 'Not fetched');

        if (!empty($res['ok'])) {
          $merged = $prevDays;
          $ws = isset($res['windowStart']) ? $res['windowStart'] : null;
          $we = isset($res['windowEnd']) ? $res['windowEnd'] : null;
          if ($ws && $we) {
            foreach ($merged as $d => $_) {
              if ($d >= $ws && $d <= $we) {
                unset($merged[$d]);
              }
            }
          }
          foreach ($res['days'] as $d => $c) {
            if ((int) $c > 0) {
              $merged[$d] = (int) $c;
            }
          }
          ksort($merged);
          $platforms[$key] = array(
            'label' => $meta['label'],
            'unit' => $meta['unit'],
            'handle' => $meta['handle'],
            'url' => $meta['url'],
            'ok' => true,
            'syncedAt' => $nowIso,
            'source' => isset($res['source']) ? $res['source'] : 'api',
            'days' => $merged,
          );
        } else {
          $platforms[$key] = array(
            'label' => $meta['label'],
            'unit' => $meta['unit'],
            'handle' => $meta['handle'],
            'url' => $meta['url'],
            'ok' => !empty($prevDays),
            'syncedAt' => isset($existingPlatforms[$key]['syncedAt']) ? $existingPlatforms[$key]['syncedAt'] : $nowIso,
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
    return array('skipped' => false, 'payload' => $payload);
  } finally {
    if ($fp) {
      flock($fp, LOCK_UN);
      fclose($fp);
    }
  }
}
