<?php
/**
 * Public guest entry point for a teleconsult session.
 * No RPM account required — access is controlled by a one-time guest_token.
 */
define('TELECONSULT_JOIN_PAGE', true);   // sets camera/mic headers + Daily CSP

require_once __DIR__ . '/../includes/bootstrap.php';
// Do NOT call requireLogin() — guests are not RPM users.

$guestToken = trim($_GET['g'] ?? '');

if (!$guestToken) {
    http_response_code(404);
    $pageTitle = 'Invalid Link';
    include __DIR__ . '/../includes/layout_header_guest.php';
    echo '<div class="guest-error">❌ This link is invalid or has expired.</div>';
    include __DIR__ . '/../includes/layout_footer.php';
    exit;
}

$session = TeleconsultService::getByGuestToken($guestToken);

if (!$session) {
    http_response_code(404);
    $pageTitle = 'Invalid Link';
    include __DIR__ . '/../includes/layout_header_guest.php';
    echo '<div class="guest-error">❌ This link is invalid or has expired.</div>';
    include __DIR__ . '/../includes/layout_footer.php';
    exit;
}

if (in_array($session['status'], ['completed', 'cancelled', 'no_show'])) {
    $pageTitle = 'Session Ended';
    include __DIR__ . '/../includes/layout_header_guest.php';
    echo '<div class="guest-error">⚠️ This consultation has already ended.</div>';
    include __DIR__ . '/../includes/layout_footer.php';
    exit;
}

// ── Handle name submission → generate Daily token ──────────────────────────
$dailyUrl   = '';
$dailyError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['join_as_guest'])) {
    $guestName = trim($_POST['guest_name'] ?? 'Guest');
    if (strlen($guestName) < 2) $guestName = 'Guest';

    if (!DailyService::configured()) {
        $dailyError = 'Video service is not configured. Please contact the clinic.';
    } else {
        try {
            $expiry = strtotime($session['scheduled_at'])
                    + ($session['duration_min'] * 60)
                    + 1800;
            $expiry = max($expiry, time() + 3600);

            DailyService::ensureRoom($session['room_token'], $expiry);

            $meetingToken = DailyService::createToken(
                $session['room_token'],
                $guestName,
                false,   // guests are never room owners
                $expiry
            );
            $dailyUrl = DailyService::roomUrl($session['room_token']) . '?t=' . $meetingToken;
        } catch (Throwable $e) {
            $dailyError = 'Could not connect to video service. Please try again or contact the clinic.';
            error_log('[teleconsult_guest] Daily error: ' . $e->getMessage());
        }
    }
}

$pageTitle = 'Video Consultation — Guest Access';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle) ?></title>
  <meta name="robots" content="noindex,nofollow">
  <style>
    *, *::before, *::after { box-sizing: border-box; }
    body {
      margin: 0; padding: 0;
      font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
      background: #0f172a;
      color: #f8fafc;
      min-height: 100vh;
      display: flex;
      flex-direction: column;
    }
    .guest-header {
      padding: .875rem 1.5rem;
      background: #1e293b;
      border-bottom: 1px solid #334155;
      display: flex;
      align-items: center;
      gap: .75rem;
    }
    .guest-header .logo {
      font-size: 1.1rem; font-weight: 800; color: #60a5fa; letter-spacing: -.01em;
    }
    .guest-header .badge {
      font-size: .7rem; font-weight: 700; background: #1d4ed8;
      color: #fff; padding: .15rem .55rem; border-radius: 9999px;
    }
    .guest-main {
      flex: 1;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 2rem 1rem;
    }
    .join-card {
      background: #1e293b;
      border: 1px solid #334155;
      border-radius: .75rem;
      padding: 2.5rem 2rem;
      max-width: 460px;
      width: 100%;
      text-align: center;
    }
    .join-card h1 { font-size: 1.35rem; font-weight: 800; margin: 0 0 .3rem; }
    .join-card .subtitle { font-size: .875rem; color: #94a3b8; margin-bottom: 1.75rem; }
    .info-pill {
      display: inline-flex; align-items: center; gap: .45rem;
      background: #0f172a; border: 1px solid #334155;
      border-radius: .5rem; padding: .5rem 1rem;
      font-size: .82rem; color: #94a3b8; margin-bottom: 1.5rem;
    }
    .name-input {
      width: 100%;
      padding: .75rem 1rem;
      background: #0f172a;
      border: 1px solid #334155;
      border-radius: .5rem;
      color: #f8fafc;
      font-size: 1rem;
      text-align: center;
      margin-bottom: 1rem;
      outline: none;
      transition: border-color .2s;
    }
    .name-input:focus { border-color: #3b82f6; }
    .name-input::placeholder { color: #475569; }
    .btn-join {
      width: 100%;
      padding: .8rem;
      background: #2563eb;
      color: #fff;
      border: none;
      border-radius: .5rem;
      font-size: 1rem;
      font-weight: 700;
      cursor: pointer;
      transition: background .2s;
    }
    .btn-join:hover { background: #1d4ed8; }
    .btn-join:disabled { background: #334155; cursor: default; }
    .error-box {
      background: #450a0a; border: 1px solid #7f1d1d;
      border-radius: .5rem; padding: .75rem 1rem;
      font-size: .85rem; color: #fca5a5; margin-bottom: 1rem;
    }
    .privacy-note {
      font-size: .72rem; color: #475569; margin-top: 1.25rem; line-height: 1.6;
    }
    /* Video frame (shown after joining) */
    #video-container {
      display: none;
      position: fixed; inset: 0;
      flex-direction: column;
      background: #0f172a;
    }
    #video-container.visible { display: flex; }
    #video-container iframe {
      flex: 1; border: none; width: 100%;
    }
    .video-bar {
      padding: .5rem 1rem;
      background: #1e293b;
      border-top: 1px solid #334155;
      display: flex;
      align-items: center;
      justify-content: space-between;
      font-size: .78rem;
      color: #94a3b8;
    }
    .guest-footer {
      padding: .75rem 1.5rem;
      background: #1e293b;
      border-top: 1px solid #334155;
      text-align: center;
      font-size: .72rem;
      color: #475569;
    }
  </style>
</head>
<body>

<header class="guest-header">
  <div class="logo">📹 RPM Platform</div>
  <span class="badge">Guest Access</span>
</header>

<main class="guest-main">

<?php if ($dailyUrl): ?>
<!-- Redirect to call immediately -->
<div class="join-card">
  <div style="font-size:3rem;margin-bottom:.75rem">✅</div>
  <h1 style="margin-bottom:.5rem">Joining call…</h1>
  <p class="subtitle">Starting your video consultation. Please allow camera and microphone access when prompted.</p>
  <button class="btn-join" onclick="openCall()">📹 Open Video Call</button>
  <p class="privacy-note">This is a private, encrypted consultation. Your session is not recorded.</p>
</div>

<!-- Full-screen video once opened -->
<div id="video-container">
  <iframe
    src="<?= e($dailyUrl) ?>"
    allow="camera; microphone; fullscreen; display-capture; autoplay; picture-in-picture"
    allowfullscreen
    title="Video Consultation"
  ></iframe>
  <div class="video-bar">
    <span>🔒 Encrypted consultation · Guest access</span>
    <span><?= e($session['doctor_name']) ?> · <?= date('d M Y H:i', strtotime($session['scheduled_at'])) ?></span>
  </div>
</div>

<script>
function openCall() {
  document.getElementById('video-container').classList.add('visible');
  document.querySelector('.guest-main').style.display = 'none';
}
// Auto-open on load
window.addEventListener('DOMContentLoaded', function() {
  setTimeout(openCall, 600);
});
</script>

<?php elseif ($dailyError): ?>
<div class="join-card">
  <div style="font-size:2.5rem;margin-bottom:.75rem">⚠️</div>
  <h1>Unable to Join</h1>
  <div class="error-box"><?= e($dailyError) ?></div>
  <p class="subtitle">Please contact the clinic for assistance.</p>
</div>

<?php else: ?>
<!-- Name entry form -->
<div class="join-card">
  <div style="font-size:3rem;margin-bottom:.75rem">📹</div>
  <h1>Join Video Consultation</h1>
  <p class="subtitle">You have been invited to a secure video consultation.</p>

  <div class="info-pill">
    👨‍⚕️ <?= e($session['doctor_name']) ?>
    &nbsp;·&nbsp;
    <?= date('d M Y H:i', strtotime($session['scheduled_at'])) ?>
    &nbsp;·&nbsp;
    <?= (int)$session['duration_min'] ?> min
  </div>

  <form method="POST">
    <input type="hidden" name="join_as_guest" value="1">
    <input
      type="text"
      name="guest_name"
      class="name-input"
      placeholder="Your name (e.g. Jane Smith)"
      maxlength="80"
      required
      autofocus
      autocomplete="name"
    >
    <button type="submit" class="btn-join">
      📹 Join Call
    </button>
  </form>

  <p class="privacy-note">
    🔒 This is a private, encrypted consultation.<br>
    No account required. Your session is not recorded.<br>
    Make sure your camera and microphone are connected.
  </p>
</div>
<?php endif; ?>

</main>

<footer class="guest-footer">
  RPM Platform · Secure Video Consultation · This link is personal and should not be shared further.
</footer>

</body>
</html>
