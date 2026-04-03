<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if (isLoggedIn()) redirect('/public/dashboard.php');

$error   = '';
$warning = '';
$reason  = $_GET['reason'] ?? '';

if ($reason === 'timeout') {
    $warning = 'Your session expired due to inactivity. Please sign in again.';
} elseif ($reason === 'security') {
    $warning = 'Your session was terminated for security reasons. Please sign in again.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $result = AuthService::login($email, $password);
    if ($result === true) {
        // Redirect: terms_ack.php will intercept if privacy not yet accepted,
        // or restore any intended URL stored pre-login
        $intended = $_SESSION['_intended'] ?? '/public/dashboard.php';
        unset($_SESSION['_intended']);
        if (!str_starts_with($intended, '/') || str_contains($intended, '//')) {
            $intended = '/public/dashboard.php';
        }
        redirect($intended);
    } else {
        $error = $result;   // string error message from AuthService
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Sign In — MegesHealth RPM</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= APP_PATH ?>/public/css/app.css?v=2">
<style>
.compliance-notice {
  margin-top:1.25rem; padding:.75rem 1rem;
  background:#f0f9ff; border:1px solid #bae6fd;
  border-radius:.5rem; font-size:.78rem; color:#0369a1; line-height:1.5;
}
.compliance-notice strong { display:block; margin-bottom:.25rem; font-size:.8rem }
.lock-info {
  display:flex; align-items:center; gap:.5rem;
  padding:.65rem .9rem; background:#fef3c7; border:1px solid #fde68a;
  border-radius:.4rem; font-size:.82rem; color:#92400e; margin-bottom:.75rem;
}
.pw-rules { font-size:.75rem; color:var(--clr-muted); margin-top:.25rem; line-height:1.6 }
</style>
</head>
<body class="auth-page">
<div class="auth-card">
  <div class="auth-logo">
    <img src="<?= APP_PATH ?>/public/images/logo.png" alt="MegesHealth"
         style="width:180px;max-width:100%;height:auto;display:block">
    <span class="auth-logo-sub">Remote Patient Monitoring</span>
  </div>

  <h1>Authorised Access Only</h1>

  <?php if ($warning): ?>
    <div class="lock-info">⚠️ <?= e($warning) ?></div>
  <?php endif; ?>

  <?php if ($error): ?>
    <div class="alert alert-error">
      <?php if (str_contains($error, 'locked')): ?>🔒 <?php else: ?>⚠️ <?php endif; ?>
      <?= e($error) ?>
    </div>
  <?php endif; ?>

  <form method="POST" autocomplete="off">
    <?= csrfField() ?>
    <label>Email Address
      <input type="email" name="email" required autofocus
             autocomplete="username"
             value="<?= e($_POST['email'] ?? '') ?>">
    </label>
    <label>Password
      <input type="password" name="password" required autocomplete="current-password">
    </label>
    <div style="text-align:right;margin-top:.25rem;font-size:.8rem">
      <a href="<?= APP_PATH ?>/public/forgot_password.php"
         style="color:var(--clr-primary)">Forgot your password?</a>
    </div>

    <button type="submit" class="btn btn-primary btn-block" style="margin-top:1rem">Sign In</button>
    <p style="text-align:center;margin-top:.75rem;font-size:.78rem;color:#94a3b8">
      First-time users will be asked to acknowledge the
      <a href="<?= APP_PATH ?>/public/privacy_notice.php" target="_blank"
         style="color:var(--clr-primary)">Privacy &amp; Security Notice</a> before accessing the system.
    </p>
  </form>

  <div class="compliance-notice">
    <strong>⚠️ Confidential System</strong>
    This system contains Protected Health Information (PHI). Unauthorised access or disclosure
    is prohibited under HIPAA, HITECH, and applicable law. All activity is logged and monitored.
  </div>
</div>
</body>
</html>
