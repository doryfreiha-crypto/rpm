<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireLogin();
$user    = currentUser();
$forced   = !empty($user['must_change_password']);
$expired  = !empty($_SESSION['_pw_expired']);
$done    = false;
$errors  = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $current = $_POST['current_password']  ?? '';
    $new     = $_POST['new_password']      ?? '';
    $confirm = $_POST['confirm_password']  ?? '';

    if ($new !== $confirm) {
        $errors[] = 'New passwords do not match.';
    } else {
        $result = AuthService::changePassword((int)$user['id'], $current, $new);
        if ($result === true) {
            // Update session so the forced-change gate is cleared
            $_SESSION['user']['must_change_password'] = 0;
            unset($_SESSION['_pw_expired']);
            $done = true;
            flash('success', 'Password changed successfully.');
        } else {
            $errors = is_array($result) ? $result : [$result];
        }
    }
}

$minLen     = PASSWORD_MIN_LENGTH;
$pageTitle  = 'Change Password';
$activePage = '';
include __DIR__ . '/../includes/layout_header.php';
?>

<style>
.pw-strength { height:5px;border-radius:9999px;background:#e2e8f0;margin:.4rem 0 .25rem;overflow:hidden }
.pw-strength-bar { height:100%;width:0;border-radius:9999px;transition:width .3s,background .3s }
.pw-rules { font-size:.75rem;color:var(--clr-muted);margin-top:.2rem;line-height:1.75 }
.pw-rule  { display:flex;align-items:center;gap:.35rem }
.pw-rule .dot { width:6px;height:6px;border-radius:50%;background:#cbd5e1;transition:background .2s }
.pw-rule.met .dot { background:#22c55e }
.pw-rule.met { color:#166534 }
.pw-card {
  background:var(--clr-surface);border:1px solid var(--clr-border);
  border-radius:var(--radius);padding:1.75rem 2rem;max-width:500px
}
.pw-card label { font-size:.82rem;font-weight:600;color:var(--clr-muted);display:block;margin-bottom:.2rem }
.pw-card input[type=password] {
  width:100%;padding:.45rem .65rem;font-size:.9rem;
  border:1px solid var(--clr-border);border-radius:.375rem;
  background:#fff;color:var(--clr-text)
}
.pw-card input[type=password]:focus { outline:2px solid var(--clr-primary);outline-offset:2px }
.field { margin-bottom:.85rem }
</style>

<?php if ($expired): ?>
<div style="background:#fef2f2;border:1px solid #fecaca;border-radius:var(--radius);
            padding:.85rem 1.1rem;margin-bottom:1.25rem;display:flex;align-items:flex-start;gap:.65rem">
  <span style="font-size:1.25rem">⏰</span>
  <div>
    <div style="font-weight:700;font-size:.9rem;color:#991b1b">Password Expired</div>
    <div style="font-size:.82rem;color:#7f1d1d;margin-top:.2rem">
      Your password has expired after <?= PASSWORD_MAX_AGE_DAYS ?> days (HIPAA §164.308(a)(5)(ii)(D)).
      Please set a new password to continue.
    </div>
  </div>
</div>
<?php elseif ($forced): ?>
<div style="background:#fef3c7;border:1px solid #fde68a;border-radius:var(--radius);
            padding:.85rem 1.1rem;margin-bottom:1.25rem;display:flex;align-items:flex-start;gap:.65rem">
  <span style="font-size:1.25rem">🔒</span>
  <div>
    <div style="font-weight:700;font-size:.9rem;color:#92400e">Password Change Required</div>
    <div style="font-size:.82rem;color:#78350f;margin-top:.2rem">
      Your account requires you to set a new password before continuing.
      This may be because an administrator reset your password or this is a new account.
    </div>
  </div>
</div>
<?php endif; ?>

<?php if ($done): ?>
<div class="pw-card">
  <div style="text-align:center;padding:.5rem 0 .75rem">
    <div style="font-size:2.5rem;margin-bottom:.5rem">✅</div>
    <h2 style="font-size:1rem;font-weight:700;margin-bottom:.5rem">Password Changed</h2>
    <p style="font-size:.85rem;color:var(--clr-muted);line-height:1.6">
      Your password has been updated successfully.
    </p>
    <a href="<?= APP_PATH ?>/public/dashboard.php" class="btn btn-primary"
       style="margin-top:1rem;display:inline-block">Continue to Dashboard →</a>
  </div>
</div>

<?php else: ?>
<div class="pw-card">
  <h2 style="font-size:1rem;font-weight:700;margin-bottom:1.25rem">
    🔑 <?= $forced ? 'Set a New Password' : 'Change Your Password' ?>
  </h2>

  <?php if ($errors): ?>
    <div class="alert alert-error" style="margin-bottom:1rem">
      <?php foreach ($errors as $e): ?><div>⚠️ <?= htmlspecialchars($e) ?></div><?php endforeach; ?>
    </div>
  <?php endif; ?>

  <form method="POST" autocomplete="off" id="pwForm">
    <?= csrfField() ?>

    <!-- Current password — required to verify identity even on forced changes -->
    <div class="field">
      <label for="cur">Current Password
        <?php if ($forced): ?>
          <span style="font-weight:400;color:var(--clr-muted)">(required to confirm your identity)</span>
        <?php endif; ?>
      </label>
      <input type="password" name="current_password" id="cur" required
             autocomplete="current-password">
    </div>

    <div class="field">
      <label for="newpw">New Password</label>
      <input type="password" name="new_password" id="newpw" required
             autocomplete="new-password" oninput="checkStrength(this.value)">
      <div class="pw-strength"><div class="pw-strength-bar" id="pwBar"></div></div>
      <div class="pw-rules">
        <div class="pw-rule" id="r-len">  <span class="dot"></span> At least <?= $minLen ?> characters</div>
        <div class="pw-rule" id="r-upper"><span class="dot"></span> One uppercase letter (A–Z)</div>
        <div class="pw-rule" id="r-lower"><span class="dot"></span> One lowercase letter (a–z)</div>
        <div class="pw-rule" id="r-num">  <span class="dot"></span> One number (0–9)</div>
        <div class="pw-rule" id="r-sym">  <span class="dot"></span> One special character (!@#$…)</div>
      </div>
    </div>

    <div class="field">
      <label for="cpw">Confirm New Password</label>
      <input type="password" name="confirm_password" id="cpw" required
             autocomplete="new-password" oninput="checkMatch()">
      <div id="matchMsg" style="font-size:.75rem;margin-top:.25rem"></div>
    </div>

    <div style="display:flex;gap:.5rem;margin-top:1.25rem;flex-wrap:wrap">
      <button type="submit" class="btn btn-primary" id="submitBtn" disabled>
        🔑 <?= $forced ? 'Set New Password' : 'Update Password' ?>
      </button>
      <?php if (!$forced): ?>
        <a href="<?= APP_PATH ?>/public/dashboard.php" class="btn btn-secondary">Cancel</a>
      <?php endif; ?>
    </div>
  </form>
</div>

<div style="max-width:500px;margin-top:1rem;padding:.75rem 1rem;background:#f0f9ff;
            border:1px solid #bae6fd;border-radius:var(--radius);font-size:.78rem;color:#0369a1">
  <strong>Password Policy (HIPAA §164.312(d)):</strong>
  Minimum <?= $minLen ?> characters · uppercase · lowercase · number · special character.
  Passwords are stored using bcrypt encryption and are never visible to staff.
</div>
<?php endif; ?>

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
  Object.entries(rules).forEach(([id, ok]) =>
    document.getElementById(id)?.classList.toggle('met', ok));

  const bar   = document.getElementById('pwBar');
  const color = met <= 2 ? '#ef4444' : met <= 3 ? '#f59e0b' : met === 4 ? '#3b82f6' : '#22c55e';
  bar.style.width      = (met / 5 * 100) + '%';
  bar.style.background = color;
  strengthOk = met === 5;
  checkBtn(); checkMatch();
}

function checkMatch() {
  const pw  = document.getElementById('newpw').value;
  const cn  = document.getElementById('cpw').value;
  const msg = document.getElementById('matchMsg');
  if (!cn) { msg.textContent = ''; matchOk = false; checkBtn(); return; }
  if (pw === cn) {
    msg.style.color = '#166534'; msg.textContent = '✓ Passwords match'; matchOk = true;
  } else {
    msg.style.color = '#dc2626'; msg.textContent = '✗ Does not match'; matchOk = false;
  }
  checkBtn();
}

function checkBtn() {
  document.getElementById('submitBtn').disabled = !(strengthOk && matchOk);
}
</script>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
