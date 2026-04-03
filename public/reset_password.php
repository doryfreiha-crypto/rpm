<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if (isLoggedIn()) redirect('/public/dashboard.php');

$token = trim($_GET['token'] ?? '');
$error = '';
$done  = false;

// Validate token exists and is not expired (pre-check before form render)
if (!$token) {
    $fatalError = 'No reset token provided.';
} else {
    $resetRow = DB::queryOne(
        'SELECT pr.*, u.full_name FROM password_resets pr
           JOIN users u ON u.id = pr.user_id
          WHERE pr.token=? AND pr.used_at IS NULL LIMIT 1',
        [$token]
    );
    if (!$resetRow) {
        $fatalError = 'This reset link is invalid or has already been used.';
    } elseif (strtotime($resetRow['expires_at']) < time()) {
        $fatalError = 'This reset link has expired. Please <a href="'
            . APP_PATH . '/public/forgot_password.php">request a new one</a>.';
    }
}

// ── POST: set new password ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($fatalError)) {
    verifyCsrf();
    $new     = $_POST['password']         ?? '';
    $confirm = $_POST['password_confirm'] ?? '';

    if ($new !== $confirm) {
        $error = 'Passwords do not match.';
    } else {
        $result = AuthService::resetPassword($token, $new);
        if ($result === true) {
            $done = true;
        } else {
            $error = $result;
        }
    }
}

$minLen = PASSWORD_MIN_LENGTH;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Set New Password — <?= APP_NAME ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= APP_PATH ?>/public/css/app.css?v=2">
<style>
.pw-strength { height:5px;border-radius:9999px;background:#e2e8f0;margin:.4rem 0 .25rem;overflow:hidden }
.pw-strength-bar { height:100%;width:0;border-radius:9999px;transition:width .3s,background .3s }
.pw-rules { font-size:.75rem;color:var(--clr-muted);margin-top:.25rem;line-height:1.75 }
.pw-rule  { display:flex;align-items:center;gap:.35rem }
.pw-rule .dot { width:6px;height:6px;border-radius:50%;background:#cbd5e1;transition:background .2s }
.pw-rule.met .dot { background:#22c55e }
.pw-rule.met { color:#166534 }
</style>
</head>
<body class="auth-page">
<div class="auth-card">
  <div class="auth-logo">
    <img src="<?= APP_PATH ?>/public/images/logo.png" alt="MegesHealth"
         style="width:180px;max-width:100%;height:auto;display:block">
    <span class="auth-logo-sub">Remote Patient Monitoring</span>
  </div>

  <?php if (!empty($fatalError)): ?>
    <div style="text-align:center;padding:.5rem 0 1rem">
      <div style="font-size:2.5rem;margin-bottom:.5rem">⛔</div>
      <h1 style="font-size:1rem;font-weight:700;color:#dc2626;margin-bottom:.5rem">Link Unavailable</h1>
      <p style="font-size:.85rem;color:var(--clr-muted);line-height:1.6">
        <?= $fatalError ?>
      </p>
    </div>
    <a href="<?= APP_PATH ?>/public/login.php" class="btn btn-secondary btn-block"
       style="margin-top:1rem">← Back to Sign In</a>

  <?php elseif ($done): ?>
    <div style="text-align:center;padding:.5rem 0 1rem">
      <div style="font-size:2.5rem;margin-bottom:.5rem">✅</div>
      <h1 style="font-size:1.05rem;font-weight:700;margin-bottom:.5rem">Password Updated</h1>
      <p style="font-size:.85rem;color:var(--clr-muted);line-height:1.6">
        Your password has been changed successfully. You can now sign in with your new password.
      </p>
    </div>
    <a href="<?= APP_PATH ?>/public/login.php" class="btn btn-primary btn-block"
       style="margin-top:1rem">Sign In →</a>

  <?php else: ?>
    <h1>Set a new password</h1>
    <p style="font-size:.82rem;color:var(--clr-muted);margin-bottom:1.25rem">
      Hello, <strong><?= e($resetRow['full_name']) ?></strong>.
      Choose a strong new password for your account.
    </p>

    <?php if ($error): ?>
      <div class="alert alert-error">⚠️ <?= e($error) ?></div>
    <?php endif; ?>

    <form method="POST" autocomplete="off" id="resetForm">
      <?= csrfField() ?>
      <input type="hidden" name="token" value="<?= e($token) ?>">

      <label>New Password
        <input type="password" name="password" id="pwNew" required
               autocomplete="new-password" oninput="checkStrength(this.value)">
      </label>
      <div class="pw-strength"><div class="pw-strength-bar" id="pwBar"></div></div>
      <div class="pw-rules" id="pwRules">
        <div class="pw-rule" id="r-len">  <span class="dot"></span> At least <?= $minLen ?> characters</div>
        <div class="pw-rule" id="r-upper"><span class="dot"></span> Uppercase letter (A–Z)</div>
        <div class="pw-rule" id="r-lower"><span class="dot"></span> Lowercase letter (a–z)</div>
        <div class="pw-rule" id="r-num">  <span class="dot"></span> Number (0–9)</div>
        <div class="pw-rule" id="r-sym">  <span class="dot"></span> Special character (!@#$…)</div>
      </div>

      <label style="margin-top:.75rem">Confirm New Password
        <input type="password" name="password_confirm" id="pwConfirm" required
               autocomplete="new-password" oninput="checkMatch()">
      </label>
      <div id="matchMsg" style="font-size:.75rem;margin-top:.2rem"></div>

      <button type="submit" class="btn btn-primary btn-block" id="submitBtn"
              style="margin-top:1.25rem" disabled>
        Set New Password
      </button>
    </form>

  <?php endif; ?>
</div>

<script>
const MIN = <?= $minLen ?>;
let strengthOk = false, matchOk = false;

function checkStrength(val) {
  const rules = {
    'r-len':   val.length >= MIN,
    'r-upper': /[A-Z]/.test(val),
    'r-lower': /[a-z]/.test(val),
    'r-num':   /[0-9]/.test(val),
    'r-sym':   /[\W_]/.test(val),
  };
  let met = Object.values(rules).filter(Boolean).length;

  Object.entries(rules).forEach(([id, ok]) => {
    document.getElementById(id)?.classList.toggle('met', ok);
  });

  const bar   = document.getElementById('pwBar');
  const pct   = (met / 5) * 100;
  const color = met <= 2 ? '#ef4444' : met <= 3 ? '#f59e0b' : met === 4 ? '#3b82f6' : '#22c55e';
  bar.style.width      = pct + '%';
  bar.style.background = color;

  strengthOk = met === 5;
  checkBtn();
  checkMatch();
}

function checkMatch() {
  const pw  = document.getElementById('pwNew').value;
  const cn  = document.getElementById('pwConfirm').value;
  const msg = document.getElementById('matchMsg');
  if (!cn) { msg.textContent = ''; matchOk = false; checkBtn(); return; }
  if (pw === cn) {
    msg.style.color = '#166534'; msg.textContent = '✓ Passwords match';  matchOk = true;
  } else {
    msg.style.color = '#dc2626'; msg.textContent = '✗ Passwords do not match'; matchOk = false;
  }
  checkBtn();
}

function checkBtn() {
  document.getElementById('submitBtn').disabled = !(strengthOk && matchOk);
}
</script>
</body>
</html>
