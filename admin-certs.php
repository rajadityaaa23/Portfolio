<?php
/**
 * Self-Hosted LinkedIn Certifications Admin & PDF Upload Portal (PHP 7.4+ / 8.x compatible)
 * Protected by password_verify() against `certs_admin_password_hash` in .heatmap-config.php + Strict CSRF session.
 */

require_once __DIR__ . '/api/heatmap-lib.php';

$cfg = hm_load_config();
$isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
  || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');

if (PHP_VERSION_ID >= 70300) {
  session_set_cookie_params(array(
    'lifetime' => 0,
    'path' => '/',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Strict',
  ));
} else {
  session_set_cookie_params(0, '/; samesite=Strict', '', $isHttps, true);
}
session_start();

header('Cache-Control: no-store, no-cache, must-revalidate, private');
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Content-Type: text/html; charset=utf-8');

function esc($s) {
  return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

function parse_linkedin_csv_date($raw) {
  $txt = trim((string) $raw);
  if ($txt === '') {
    return array('label' => '', 'sql' => null);
  }
  if (preg_match('/^[A-Za-z]{3,9}\s+\d{4}$/', $txt)) {
    $ts = strtotime('1 ' . $txt);
  } else {
    $ts = strtotime($txt);
  }
  return array(
    'label' => substr($txt, 0, 48),
    'sql' => $ts !== false ? gmdate('Y-m-d', $ts) : null,
  );
}

function handle_pdf_upload($fileKey, $slug, $uploadDir) {
  if (!isset($_FILES[$fileKey]) || !is_array($_FILES[$fileKey])) {
    return array('ok' => true, 'url' => '');
  }
  $err = isset($_FILES[$fileKey]['error']) ? (int) $_FILES[$fileKey]['error'] : UPLOAD_ERR_NO_FILE;
  if ($err === UPLOAD_ERR_NO_FILE) {
    return array('ok' => true, 'url' => '');
  }
  if ($err !== UPLOAD_ERR_OK) {
    return array('ok' => false, 'error' => 'Upload failed with PHP error code ' . $err);
  }
  $tmp = isset($_FILES[$fileKey]['tmp_name']) ? (string) $_FILES[$fileKey]['tmp_name'] : '';
  $size = isset($_FILES[$fileKey]['size']) ? (int) $_FILES[$fileKey]['size'] : 0;
  $orig = isset($_FILES[$fileKey]['name']) ? (string) $_FILES[$fileKey]['name'] : '';
  if (!is_uploaded_file($tmp) || $size <= 0 || $size > 10 * 1024 * 1024) {
    return array('ok' => false, 'error' => 'Certificate PDF must be non-empty and under 10 MB.');
  }
  if (!preg_match('/\.pdf$/i', $orig)) {
    return array('ok' => false, 'error' => 'Only .pdf files are accepted.');
  }
  $fp = @fopen($tmp, 'rb');
  $hdr = $fp ? @fread($fp, 5) : '';
  if ($fp) {
    @fclose($fp);
  }
  if ($hdr !== '%PDF-') {
    return array('ok' => false, 'error' => 'Uploaded file failed strict %PDF- magic header verification.');
  }
  if (function_exists('finfo_open')) {
    $fi = @finfo_open(FILEINFO_MIME_TYPE);
    $mime = $fi ? @finfo_file($fi, $tmp) : '';
    if ($fi) {
      @finfo_close($fi);
    }
    if ($mime !== '' && !in_array($mime, array('application/pdf', 'application/x-pdf', 'application/octet-stream'), true)) {
      return array('ok' => false, 'error' => 'Invalid MIME type detected: ' . $mime);
    }
  }
  $dir = rtrim((string) $uploadDir, '/');
  if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
    return array('ok' => false, 'error' => 'Unable to create /certs upload directory.');
  }
  $filename = hm_sanitize_cert_slug($slug) . '-' . substr(bin2hex(random_bytes(4)), 0, 8) . '.pdf';
  $dest = $dir . '/' . $filename;
  if (!@move_uploaded_file($tmp, $dest)) {
    return array('ok' => false, 'error' => 'Failed moving uploaded PDF into /certs/. Check directory permissions.');
  }
  @chmod($dest, 0644);
  return array('ok' => true, 'url' => '/certs/' . $filename);
}

$adminHash = isset($cfg['certs_admin_password_hash']) ? trim((string) $cfg['certs_admin_password_hash']) : '';
$hashConfigured = ($adminHash !== '' && strpos($adminHash, '$2') === 0) || ($adminHash !== '' && strpos($adminHash, '$argon2') === 0);

if (empty($_SESSION['certs_csrf'])) {
  $_SESSION['certs_csrf'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['certs_csrf'];

$notice = '';
$errorMsg = '';
$method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';

if ($method === 'POST') {
  $postedCsrf = isset($_POST['csrf']) ? (string) $_POST['csrf'] : '';
  if (!hash_equals($csrfToken, $postedCsrf)) {
    $errorMsg = 'Security token mismatch. Reload the page and retry.';
  } else {
    $action = isset($_POST['action']) ? (string) $_POST['action'] : '';
    if ($action === 'logout') {
      $_SESSION = array();
      session_destroy();
      header('Location: admin-certs.php');
      exit;
    }

    if ($action === 'login') {
      if (!$hashConfigured) {
        $errorMsg = 'Admin password hash is not configured yet in .heatmap-config.php.';
      } else {
        $nowTs = time();
        $lockUntil = isset($_SESSION['certs_lock_until']) ? (int) $_SESSION['certs_lock_until'] : 0;
        if ($lockUntil > $nowTs) {
          $waitSec = $lockUntil - $nowTs;
          $errorMsg = 'Too many failed login attempts. Try again in ' . $waitSec . ' second(s).';
        } else {
          $pass = isset($_POST['password']) ? (string) $_POST['password'] : '';
          if ($pass !== '' && password_verify($pass, $adminHash)) {
            $_SESSION['certs_login_fails'] = 0;
            unset($_SESSION['certs_lock_until']);
            session_regenerate_id(true);
            $_SESSION['certs_authed'] = true;
            $_SESSION['certs_csrf'] = bin2hex(random_bytes(32));
            header('Location: admin-certs.php');
            exit;
          }
          $fails = (isset($_SESSION['certs_login_fails']) ? (int) $_SESSION['certs_login_fails'] : 0) + 1;
          $_SESSION['certs_login_fails'] = $fails;
          sleep(1);
          if ($fails >= 5) {
            $lockSeconds = min(900, (int) pow(2, min(10, $fails - 5)) * 15);
            $_SESSION['certs_lock_until'] = time() + $lockSeconds;
            $errorMsg = 'Too many failed login attempts. Locked out for ' . $lockSeconds . ' second(s).';
          } else {
            $errorMsg = 'Invalid password.';
          }
        }
      }
    }
  }
}

$isAuthed = !empty($_SESSION['certs_authed']) && $hashConfigured;
$pdo = $isAuthed ? hm_pdo($cfg) : null;
if ($pdo) {
  hm_ensure_certs_schema($pdo, true);
}

if ($isAuthed && $method === 'POST' && $errorMsg === '') {
  $action = isset($_POST['action']) ? (string) $_POST['action'] : '';

  if (!$pdo) {
    $errorMsg = 'MySQL database connection unavailable. Check db credentials in .heatmap-config.php.';
  } elseif ($action === 'save') {
    $title = substr(trim((string) (isset($_POST['title']) ? $_POST['title'] : '')), 0, 180);
    $issuer = substr(trim((string) (isset($_POST['issuer']) ? $_POST['issuer'] : '')), 0, 120);
    $issuedLabel = substr(trim((string) (isset($_POST['issued_label']) ? $_POST['issued_label'] : '')), 0, 48);
    $issuedDateRaw = trim((string) (isset($_POST['issued_date']) ? $_POST['issued_date'] : ''));
    $issuedDate = hm_normalize_date($issuedDateRaw);
    if ($issuedLabel === '' && $issuedDate) {
      $ts = strtotime($issuedDate);
      $issuedLabel = $ts ? gmdate('M j, Y', $ts) : $issuedDate;
    }
    if ($issuedLabel === '') {
      $issuedLabel = gmdate('M j, Y');
    }
    $slugInput = trim((string) (isset($_POST['slug']) ? $_POST['slug'] : ''));
    $slug = hm_sanitize_cert_slug($slugInput !== '' ? $slugInput : ($title . '-' . $issuer));
    $credId = substr(trim((string) (isset($_POST['credential_id']) ? $_POST['credential_id'] : '')), 0, 80);
    $verifyUrl = hm_safe_url(isset($_POST['verify_url']) ? $_POST['verify_url'] : '', false);
    $postUrl = hm_safe_url(isset($_POST['linkedin_post_url']) ? $_POST['linkedin_post_url'] : '', false);
    $urn = hm_extract_linkedin_urn(
      !empty($_POST['linkedin_embed_urn']) ? $_POST['linkedin_embed_urn'] : $postUrl
    );
    if ($postUrl === '' && $urn !== '') {
      $postUrl = 'https://www.linkedin.com/feed/update/' . $urn . '/';
    }
    $badgeLabel = substr(trim((string) (isset($_POST['badge_label']) ? $_POST['badge_label'] : 'Verified')), 0, 48) ?: 'Verified';
    $sortOrder = isset($_POST['sort_order']) ? (int) $_POST['sort_order'] : 100;
    $isPublished = !empty($_POST['is_published']) ? 1 : 0;
    $existingPdfUrl = hm_safe_url(isset($_POST['pdf_url']) ? $_POST['pdf_url'] : '', true);
    $defaultProfile = !empty($cfg['linkedin_certs_profile_url']) ? $cfg['linkedin_certs_profile_url'] : 'https://www.linkedin.com/in/rajadityaaa23/details/certifications/';
    $profileUrl = hm_safe_url(isset($_POST['linkedin_profile_url']) ? $_POST['linkedin_profile_url'] : $defaultProfile, false) ?: $defaultProfile;

    if ($title === '' || $issuer === '') {
      $errorMsg = 'Title and Issuer are required.';
    } else {
      $up = handle_pdf_upload('pdf_file', $slug, isset($cfg['certs_upload_dir']) ? $cfg['certs_upload_dir'] : (__DIR__ . '/certs'));
      if (empty($up['ok'])) {
        $errorMsg = $up['error'];
      } else {
        $pdfUrl = !empty($up['url']) ? $up['url'] : $existingPdfUrl;
        $stmt = $pdo->prepare(
          'INSERT INTO linkedin_certifications
            (slug, title, issuer, issued_label, issued_date, credential_id, verify_url, linkedin_post_url, linkedin_embed_urn, linkedin_profile_url, pdf_url, badge_label, sort_order, is_published)
           VALUES (:slug, :title, :issuer, :ilabel, :idate, :cid, :vurl, :purl, :eurn, :prof, :pdf, :badge, :sord, :pub)
           ON DUPLICATE KEY UPDATE
            title = VALUES(title),
            issuer = VALUES(issuer),
            issued_label = VALUES(issued_label),
            issued_date = VALUES(issued_date),
            credential_id = VALUES(credential_id),
            verify_url = VALUES(verify_url),
            linkedin_post_url = VALUES(linkedin_post_url),
            linkedin_embed_urn = VALUES(linkedin_embed_urn),
            linkedin_profile_url = VALUES(linkedin_profile_url),
            pdf_url = VALUES(pdf_url),
            badge_label = VALUES(badge_label),
            sort_order = VALUES(sort_order),
            is_published = VALUES(is_published)'
        );
        $stmt->execute(array(
          ':slug' => $slug,
          ':title' => $title,
          ':issuer' => $issuer,
          ':ilabel' => $issuedLabel,
          ':idate' => $issuedDate,
          ':cid' => $credId,
          ':vurl' => $verifyUrl,
          ':purl' => $postUrl,
          ':eurn' => $urn,
          ':prof' => $profileUrl,
          ':pdf' => $pdfUrl,
          ':badge' => $badgeLabel,
          ':sord' => $sortOrder,
          ':pub' => $isPublished,
        ));
        hm_sync_certs_cache($cfg, $pdo);
        $notice = 'Saved certification "' . $title . '" and refreshed live cache.';
      }
    }
  } elseif ($action === 'toggle_publish') {
    $slug = hm_sanitize_cert_slug(isset($_POST['slug']) ? $_POST['slug'] : '');
    $targetPub = !empty($_POST['target_pub']) ? 1 : 0;
    $stmt = $pdo->prepare('UPDATE linkedin_certifications SET is_published = :p WHERE slug = :s');
    $stmt->execute(array(':p' => $targetPub, ':s' => $slug));
    hm_sync_certs_cache($cfg, $pdo);
    $notice = ($targetPub ? 'Published' : 'Archived') . ' "' . $slug . '".';
  } elseif ($action === 'delete') {
    $slug = hm_sanitize_cert_slug(isset($_POST['slug']) ? $_POST['slug'] : '');
    $stmt = $pdo->prepare('DELETE FROM linkedin_certifications WHERE slug = :s');
    $stmt->execute(array(':s' => $slug));
    hm_sync_certs_cache($cfg, $pdo);
    $notice = 'Deleted "' . $slug . '" from database and refreshed live cache.';
  } elseif ($action === 'import_csv') {
    if (!isset($_FILES['csv_file']) || !is_array($_FILES['csv_file']) || (int) $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
      $errorMsg = 'Please choose a valid LinkedIn Certifications.csv file.';
    } elseif ((int) $_FILES['csv_file']['size'] > 2 * 1024 * 1024 || !is_uploaded_file($_FILES['csv_file']['tmp_name'])) {
      $errorMsg = 'CSV file must be under 2 MB.';
    } else {
      $fp = fopen($_FILES['csv_file']['tmp_name'], 'rb');
      $colMap = null;
      $imported = 0;
      while ($fp && ($row = fgetcsv($fp, 0, ',', '"', '\\')) !== false) {
        if (!is_array($row) || count(array_filter($row, 'strlen')) === 0) {
          continue;
        }
        if ($colMap === null) {
          $lower = array();
          foreach ($row as $idx => $hdr) {
            $cleanHdr = preg_replace('/^\xEF\xBB\xBF/', '', strtolower(trim((string) $hdr)));
            $lower[$cleanHdr] = $idx;
          }
          if (isset($lower['name']) || isset($lower['title'])) {
            $colMap = $lower;
          }
          continue;
        }
        $getCol = function ($keys) use ($row, $colMap) {
          foreach ($keys as $k) {
            if (isset($colMap[$k]) && isset($row[$colMap[$k]])) {
              return trim((string) $row[$colMap[$k]]);
            }
          }
          return '';
        };
        $cTitle = substr($getCol(array('name', 'title')), 0, 180);
        $cIssuer = substr($getCol(array('authority', 'issuer', 'organization')), 0, 120) ?: 'LinkedIn';
        if ($cTitle === '') {
          continue;
        }
        $cUrl = hm_safe_url($getCol(array('url', 'verify_url')), false);
        $cId = substr($getCol(array('license number', 'credential id', 'credential_id')), 0, 80);
        $parsedDate = parse_linkedin_csv_date($getCol(array('started on', 'issued on', 'date')));
        $cSlug = '';
        if ($cId !== '') {
          $findByCid = $pdo->prepare('SELECT slug FROM linkedin_certifications WHERE credential_id = :cid LIMIT 1');
          $findByCid->execute(array(':cid' => $cId));
          $matchedCidSlug = $findByCid->fetchColumn();
          if (is_string($matchedCidSlug) && $matchedCidSlug !== '') {
            $cSlug = $matchedCidSlug;
          }
        }
        if ($cSlug === '') {
          $findByTitle = $pdo->prepare('SELECT slug FROM linkedin_certifications WHERE LOWER(title) = LOWER(:title) LIMIT 1');
          $findByTitle->execute(array(':title' => $cTitle));
          $matchedTitleSlug = $findByTitle->fetchColumn();
          if (is_string($matchedTitleSlug) && $matchedTitleSlug !== '') {
            $cSlug = $matchedTitleSlug;
          }
        }
        if ($cSlug === '') {
          $titleSlugOnly = hm_sanitize_cert_slug($cTitle);
          $knownTitleSlugs = array(
            'salesforce-ai-and-data-cloud-master' => 'salesforce-ai-data-cloud-master',
            'az-900-azure-fundamentals' => 'az-900-azure-fundamentals',
            'microsoft-certified-azure-fundamentals' => 'az-900-azure-fundamentals',
            'microsoft-certified-azure-ai-fundamentals' => 'az-900-azure-fundamentals',
            'enterprise-design-thinking-co-creator' => 'enterprise-design-thinking-co-creator',
            'enterprise-design-thinking-practitioner' => 'enterprise-design-thinking-practitioner',
            'problem-solving-intermediate' => 'hackerrank-problem-solving-intermediate',
            'problem-solving-basic' => 'hackerrank-problem-solving-basic',
            'how-to-write-and-publish-a-scientific-paper-project-centered-course' => 'how-to-write-and-publish-a-scientific-paper',
          );
          $cSlug = isset($knownTitleSlugs[$titleSlugOnly]) ? $knownTitleSlugs[$titleSlugOnly] : hm_sanitize_cert_slug($cTitle . '-' . $cIssuer);
        }
        $defaultProfile = !empty($cfg['linkedin_certs_profile_url']) ? $cfg['linkedin_certs_profile_url'] : 'https://www.linkedin.com/in/rajadityaaa23/details/certifications/';
        $ins = $pdo->prepare(
          'INSERT INTO linkedin_certifications
            (slug, title, issuer, issued_label, issued_date, credential_id, verify_url, linkedin_profile_url, badge_label, sort_order, is_published)
           VALUES (:slug, :title, :issuer, :ilabel, :idate, :cid, :vurl, :prof, "Verified", 80, 1)
           ON DUPLICATE KEY UPDATE
            issued_label = COALESCE(NULLIF(VALUES(issued_label), ""), issued_label),
            issued_date = COALESCE(VALUES(issued_date), issued_date),
            credential_id = COALESCE(NULLIF(VALUES(credential_id), ""), credential_id),
            verify_url = COALESCE(NULLIF(VALUES(verify_url), ""), verify_url)'
        );
        $ins->execute(array(
          ':slug' => $cSlug,
          ':title' => $cTitle,
          ':issuer' => $cIssuer,
          ':ilabel' => $parsedDate['label'] !== '' ? $parsedDate['label'] : 'Verified',
          ':idate' => $parsedDate['sql'],
          ':cid' => $cId,
          ':vurl' => $cUrl,
          ':prof' => $defaultProfile,
        ));
        $imported++;
      }
      if ($fp) {
        fclose($fp);
      }
      hm_sync_certs_cache($cfg, $pdo);
      $notice = 'Imported/updated ' . $imported . ' certification(s) from CSV without overwriting existing PDFs or post embeds.';
    }
  }
}

$certsList = array();
$editRow = array(
  'slug' => '',
  'title' => '',
  'issuer' => 'Microsoft',
  'issued_label' => '',
  'issued_date' => gmdate('Y-m-d'),
  'credential_id' => '',
  'verify_url' => '',
  'linkedin_post_url' => '',
  'linkedin_embed_urn' => '',
  'pdf_url' => '',
  'badge_label' => 'Verified',
  'sort_order' => 20,
  'is_published' => 1,
);

if ($isAuthed && $pdo) {
  $certsList = $pdo->query('SELECT * FROM linkedin_certifications ORDER BY sort_order ASC, COALESCE(issued_date, "1970-01-01") DESC, id DESC')->fetchAll();
  if (!empty($_GET['edit'])) {
    $editSlug = hm_sanitize_cert_slug($_GET['edit']);
    foreach ($certsList as $row) {
      if ($row['slug'] === $editSlug) {
        $editRow = $row;
        break;
      }
    }
  }
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Certifications Admin — Aditya Raj</title>
<link rel="icon" href="/favicon.ico" sizes="48x48">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="icon" href="/favicon-32x32.png" type="image/png" sizes="32x32">
<link rel="apple-touch-icon" href="/apple-touch-icon.png" sizes="180x180">
<style>
  :root{--bg:#05070a;--panel:rgba(12,16,22,.94);--line:rgba(223,231,224,.14);--text:#dfe7e0;--muted:#8e9992;--accent:#e0231c;--gold:#fef08a;--ok:#7edca8}
  *{box-sizing:border-box}
  body{margin:0;padding:24px 16px 64px;background:radial-gradient(circle at 20% 0%,#160b0c,#05070a 52%);color:var(--text);font:400 14px/1.55 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;min-height:100vh}
  .wrap{max-width:980px;margin:0 auto;display:grid;gap:20px}
  .card{background:var(--panel);border:1px solid var(--line);border-radius:16px;padding:22px;box-shadow:0 16px 40px rgba(0,0,0,.45)}
  .top{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}
  h1,h2{margin:0;font-weight:500;letter-spacing:-.01em}
  h1{font-size:22px} h2{font-size:16px;margin-bottom:14px;color:var(--gold)}
  .sub{font-size:12px;color:var(--muted);margin:4px 0 0}
  .alert{padding:12px 14px;border-radius:10px;font-size:13px}
  .alert.ok{background:rgba(16,185,129,.12);border:1px solid rgba(16,185,129,.38);color:#a7f3d0}
  .alert.err{background:rgba(224,35,28,.14);border:1px solid rgba(224,35,28,.45);color:#fca5a5}
  .grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
  .full{grid-column:1 / -1}
  label{display:block;font-size:11px;font-weight:600;letter-spacing:.12em;text-transform:uppercase;color:var(--muted);margin-bottom:6px}
  input[type=text],input[type=url],input[type=date],input[type=number],input[type=password],input[type=file]{
    width:100%;padding:10px 12px;border-radius:10px;border:1px solid var(--line);background:#080c12;color:var(--text);font:inherit;outline:none
  }
  input:focus{border-color:#ff7a59}
  .row-actions{display:flex;gap:10px;flex-wrap:wrap;align-items:center}
  button,.btn{display:inline-flex;align-items:center;gap:6px;padding:10px 16px;border-radius:999px;border:1px solid var(--line);background:rgba(223,231,224,.06);color:var(--text);font:500 12px/1 inherit;letter-spacing:.08em;text-transform:uppercase;cursor:pointer;text-decoration:none}
  button.primary{background:linear-gradient(135deg,#e0231c,#ff5a3c);border-color:rgba(255,120,90,.6);color:#fff}
  button.danger{border-color:rgba(224,35,28,.45);color:#fca5a5}
  .list{display:grid;gap:10px}
  .item{display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap;padding:14px;border-radius:12px;border:1px solid rgba(223,231,224,.09);background:rgba(255,255,255,.02)}
  .meta{font-size:12px;color:var(--muted);margin-top:4px}
  .pill{display:inline-block;padding:2px 8px;border-radius:999px;font-size:10px;letter-spacing:.1em;text-transform:uppercase;border:1px solid var(--line);margin-left:6px}
  .pill.live{border-color:rgba(126,220,168,.4);color:var(--ok)}
  .pill.arch{border-color:rgba(148,163,184,.3);color:var(--muted)}
  @media (max-width:720px){.grid{grid-template-columns:1fr}}
</style>
</head>
<body>
<div class="wrap">
  <div class="card top">
    <div>
      <h1>LinkedIn Certifications Admin</h1>
      <p class="sub">Upload PDF certificates &amp; LinkedIn achievement posts directly into your cPanel MySQL archive.</p>
    </div>
    <div class="row-actions">
      <a class="btn" href="/#lessons">View Live Site ↗</a>
      <?php if ($isAuthed): ?>
        <form method="post" style="margin:0;">
          <input type="hidden" name="csrf" value="<?php echo esc($csrfToken); ?>">
          <input type="hidden" name="action" value="logout">
          <button type="submit">Log Out</button>
        </form>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($notice !== ''): ?><div class="alert ok"><?php echo esc($notice); ?></div><?php endif; ?>
  <?php if ($errorMsg !== ''): ?><div class="alert err"><?php echo esc($errorMsg); ?></div><?php endif; ?>

  <?php if (!$hashConfigured): ?>
    <div class="card">
      <h2>One-Time Setup Required</h2>
      <p>Set <code>'certs_admin_password_hash'</code> inside your outside-webroot <code>.heatmap-config.php</code> before signing in:</p>
      <pre style="background:#080c12;padding:12px;border-radius:10px;overflow:auto;font-size:12px;">php -r "echo password_hash('YourStrongPassword', PASSWORD_BCRYPT) . PHP_EOL;"</pre>
      <p class="sub">Login remains locked until a valid bcrypt/argon2 hash is configured.</p>
    </div>
  <?php elseif (!$isAuthed): ?>
    <form class="card" method="post" autocomplete="off">
      <h2>Sign In</h2>
      <input type="hidden" name="csrf" value="<?php echo esc($csrfToken); ?>">
      <input type="hidden" name="action" value="login">
      <div style="max-width:380px;">
        <label for="pass">Admin Password</label>
        <input id="pass" name="password" type="password" required autofocus>
      </div>
      <div style="margin-top:14px;">
        <button class="primary" type="submit">Unlock Portal</button>
      </div>
    </form>
  <?php else: ?>
    <form class="card" method="post" enctype="multipart/form-data">
      <h2><?php echo $editRow['slug'] !== '' ? 'Edit Certification' : 'Add New Certification'; ?></h2>
      <input type="hidden" name="csrf" value="<?php echo esc($csrfToken); ?>">
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="slug" value="<?php echo esc($editRow['slug']); ?>">
      <div class="grid">
        <div>
          <label for="title">Certification Title *</label>
          <input id="title" name="title" type="text" required value="<?php echo esc($editRow['title']); ?>" placeholder="AI-900: Azure AI Fundamentals">
        </div>
        <div>
          <label for="issuer">Issuer / Organization *</label>
          <input id="issuer" name="issuer" type="text" required value="<?php echo esc($editRow['issuer']); ?>" placeholder="Microsoft">
        </div>
        <div>
          <label for="issued_date">Issued Date</label>
          <input id="issued_date" name="issued_date" type="date" value="<?php echo esc($editRow['issued_date']); ?>">
        </div>
        <div>
          <label for="issued_label">Display Date Label</label>
          <input id="issued_label" name="issued_label" type="text" value="<?php echo esc($editRow['issued_label']); ?>" placeholder="Dec 2026 (auto if blank)">
        </div>
        <div>
          <label for="credential_id">Credential ID</label>
          <input id="credential_id" name="credential_id" type="text" value="<?php echo esc($editRow['credential_id']); ?>" placeholder="adxr-sF7K">
        </div>
        <div>
          <label for="verify_url">Official Verification URL</label>
          <input id="verify_url" name="verify_url" type="url" value="<?php echo esc($editRow['verify_url']); ?>" placeholder="https://learn.microsoft.com/...">
        </div>
        <div class="full">
          <label for="linkedin_post_url">LinkedIn Achievement Post URL (Optional — Embedded Live in Popup Modal)</label>
          <input id="linkedin_post_url" name="linkedin_post_url" type="url" value="<?php echo esc($editRow['linkedin_post_url']); ?>" placeholder="https://www.linkedin.com/posts/...-activity-7123456789012345678-xxxx">
          <p class="sub">Paste any public LinkedIn post URL containing your certificate announcement; URN is extracted automatically.</p>
        </div>
        <div>
          <label for="pdf_file">Upload Certificate PDF (Max 10 MB)</label>
          <input id="pdf_file" name="pdf_file" type="file" accept="application/pdf,.pdf">
        </div>
        <div>
          <label for="pdf_url">Or Existing PDF Path / URL</label>
          <input id="pdf_url" name="pdf_url" type="text" value="<?php echo esc($editRow['pdf_url']); ?>" placeholder="/certs/... or /AZ-900_ADITYA_RAJ.pdf">
        </div>
        <div>
          <label for="badge_label">Badge Label</label>
          <input id="badge_label" name="badge_label" type="text" value="<?php echo esc($editRow['badge_label']); ?>">
        </div>
        <div>
          <label for="sort_order">Sort Priority (Lower = First)</label>
          <input id="sort_order" name="sort_order" type="number" value="<?php echo (int) $editRow['sort_order']; ?>">
        </div>
        <div class="full">
          <label style="display:inline-flex;align-items:center;gap:8px;cursor:pointer;text-transform:none;letter-spacing:0;font-size:13px;color:var(--text);">
            <input type="checkbox" name="is_published" value="1" <?php echo !empty($editRow['is_published']) ? 'checked' : ''; ?>>
            Published on live portfolio
          </label>
        </div>
      </div>
      <div class="row-actions" style="margin-top:18px;">
        <button class="primary" type="submit">Save Certification</button>
        <?php if ($editRow['slug'] !== ''): ?>
          <a class="btn" href="admin-certs.php">Cancel Edit</a>
        <?php endif; ?>
      </div>
    </form>

    <form class="card" method="post" enctype="multipart/form-data">
      <h2>Bulk Import LinkedIn Export (Certifications.csv)</h2>
      <input type="hidden" name="csrf" value="<?php echo esc($csrfToken); ?>">
      <input type="hidden" name="action" value="import_csv">
      <div class="row-actions">
        <input name="csv_file" type="file" accept=".csv,text/csv" required style="max-width:360px;">
        <button type="submit">Import CSV</button>
      </div>
      <p class="sub">Exported from LinkedIn -&gt; Settings -&gt; Data Privacy -&gt; Get a copy of your data (`Certifications.csv`). Existing PDFs &amp; post embeds are preserved.</p>
    </form>

    <div class="card">
      <h2>Stored Certifications (<?php echo count($certsList); ?>)</h2>
      <div class="list">
        <?php if (empty($certsList)): ?>
          <p class="sub">No certifications saved in MySQL yet.</p>
        <?php endif; ?>
        <?php foreach ($certsList as $c): ?>
          <div class="item">
            <div>
              <strong><?php echo esc($c['title']); ?></strong>
              <span class="pill <?php echo !empty($c['is_published']) ? 'live' : 'arch'; ?>">
                <?php echo !empty($c['is_published']) ? 'Published' : 'Archived'; ?>
              </span>
              <div class="meta">
                <?php echo esc($c['issuer']); ?> · <?php echo esc($c['issued_label']); ?>
                <?php if (!empty($c['credential_id'])): ?> · ID: <?php echo esc($c['credential_id']); ?><?php endif; ?>
                <?php if (!empty($c['linkedin_embed_urn'])): ?> · Post Embedded<?php endif; ?>
                <?php if (!empty($c['pdf_url'])): ?> · PDF Attached<?php endif; ?>
              </div>
            </div>
            <div class="row-actions">
              <a class="btn" href="?edit=<?php echo urlencode($c['slug']); ?>">Edit</a>
              <form method="post" style="margin:0;">
                <input type="hidden" name="csrf" value="<?php echo esc($csrfToken); ?>">
                <input type="hidden" name="action" value="toggle_publish">
                <input type="hidden" name="slug" value="<?php echo esc($c['slug']); ?>">
                <input type="hidden" name="target_pub" value="<?php echo !empty($c['is_published']) ? '0' : '1'; ?>">
                <button type="submit"><?php echo !empty($c['is_published']) ? 'Archive' : 'Publish'; ?></button>
              </form>
              <form method="post" style="margin:0;" onsubmit="return confirm('Delete this certification permanently?');">
                <input type="hidden" name="csrf" value="<?php echo esc($csrfToken); ?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="slug" value="<?php echo esc($c['slug']); ?>">
                <button class="danger" type="submit">Delete</button>
              </form>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>
</div>
</body>
</html>
