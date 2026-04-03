<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if (isLoggedIn()) redirect('/public/dashboard.php');

$sent  = false;
$error = '';
$devUrl = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $email  = trim($_POST['email'] ?? '');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        $result = AuthService::forgotPassword($email);
        $sent   = true;   // always show "check your email" — prevents enumeration
        $devUrl = $result['url'] ?? null;  // only set in development mode
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Reset Password — <?= APP_NAME ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= APP_PATH ?>/public/css/app.css?v=2">
</head>
<body class="auth-page">
<div class="auth-card">
  <div class="auth-logo">
    <img src="<?= APP_PATH ?>/public/images/logo.png" alt="MegesHealth"
         style="width:180px;max-width:100%;height:auto;display:block">
    <span class="auth-logo-sub">Remote Patient Monitoring</span>
  </div>

  <?php if ($sent): ?>
    <!-- ── Success state ── -->
    <div style="text-align:center;padding:.5rem 0 1rem">
      <div style="font-size:2.5rem;margin-bottom:.5rem">📧</div>
      <h1 style="font-size:1.05rem;font-weight:700;margin-bottom:.5rem">Check your email</h1>
      <p style="font-size:.85rem;color:var(--clr-muted);line-height:1.6">
        If that email address is registered, you will receive a password reset link
        within a few minutes. The link expires in <strong>1 hour</strong>.
      </p>
      <p style="font-size:.8rem;color:var(--clr-muted);margin-top:.75rem">
        Didn't receive it? Check your spam folder or
        <a href="<?= APP_PATH ?>/public/forgot_password.php">try again</a>.
      </p>
    </div>

    <?php if ($devUrl): ?>
    <!-- DEV MODE: show link directly when email is not configured -->
    <div style="margin-top:.75rem;padding:.75rem 1rem;background:#fef3c7;border:1px solid #fde68a;
                border-radius:.5rem;font-size:.78rem;color:#92400e">
      <strong>⚙️ Dev mode — email not sent.</strong><br>
      Reset link: <a href="<?= htmlspecialchars($devUrl) ?>" style="word-break:break-all">
        <?= htmlspecialchars($devUrl) ?>
      </a>
    </div>
    <?php endif; ?>

    <div style="text-align:center;margin-top:1.25rem">
      <a href="<?= APP_PATH ?>/public/login.php" class="btn btn-secondary" style="width:100%">
        ← Back to Sign In
      </a>
    </div>

  <?php else: ?>
    <!-- ── Request form ── -->
    <h1>Forgot your password?</h1>
    <p style="font-size:.85rem;color:var(--clr-muted);margin-bottom:1.25rem;line-height:1.5">
      Enter your registered email address and we'll send you a secure reset link.
    </p>

    <?php if ($error): ?>
      <div class="alert alert-error">⚠️ <?= e($error) ?></div>
    <?php endif; ?>

    <form method="POST" autocomplete="off">
      <?= csrfField() ?>
      <label>Email Address
        <input type="email" name="email" required autofocus autocomplete="username"
               value="<?= e($_POST['email'] ?? '') ?>">
      </label>
      <button type="submit" class="btn btn-primary btn-block" style="margin-top:1rem">
        Send Reset Link
      </button>
    </form>

    <div style="text-align:center;margin-top:1rem;font-size:.82rem">
      <a href="<?= APP_PATH ?>/public/login.php" style="color:var(--clr-muted)">← Back to Sign In</a>
    </div>

  <?php endif; ?>
</div>
</body>
</html>
