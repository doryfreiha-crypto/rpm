<?php
/**
 * patient_consent.php — Patient-facing consent signing page.
 *
 * Two entry points:
 *   ?token=XXX          email link (no login required)
 *   ?id=N  (+ session)  in-app signing by logged-in patient
 */
require_once __DIR__ . '/../includes/bootstrap.php';

$token     = trim($_GET['token'] ?? '');
$consentId = (int)($_GET['id']   ?? 0);
$consent   = null;
$via       = '';   // 'token' or 'app'

if ($token) {
    $consent = ConsentService::findByToken($token);
    $via     = 'token';
    if (!$consent) {
        $fatalError = 'This consent link is invalid or has already been used.';
    } elseif (strtotime($consent['token_expires_at']) < time()) {
        DB::execute("UPDATE patient_consents SET status='expired' WHERE id=?", [$consent['id']]);
        $fatalError = 'This consent link has expired. Please contact your care provider to send a new one.';
    }
} elseif ($consentId && isLoggedIn()) {
    $consent = DB::queryOne(
        "SELECT pc.*, p.full_name AS patient_name, p.email AS patient_email,
                pp.date_of_birth, pp.gender
           FROM patient_consents pc
           JOIN users p ON p.id = pc.patient_id
           LEFT JOIN patient_profiles pp ON pp.user_id = pc.patient_id
          WHERE pc.id = ? AND pc.status = 'pending'",
        [$consentId]
    );
    $via = 'app';
    // Patients can only sign their own consent
    if ($consent && isLoggedIn() && (int)$consent['patient_id'] !== (int)(currentUser()['id'])) {
        $fatalError = 'Access denied.';
        $consent    = null;
    }
} else {
    if (!isLoggedIn()) redirect('/public/login.php');
    $fatalError = 'No consent request specified.';
}

// ── POST: submit signature ─────────────────────────────────────────────
$signError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $consent && empty($fatalError)) {
    verifyCsrf();
    $sig = trim($_POST['signature'] ?? '');

    $result = ConsentService::sign(
        $via === 'token' ? $token : (int)$consent['id'],
        $sig
    );

    if ($result === true) {
        $signed = true;
    } else {
        $signError = $result;
    }
}

$scope = json_decode($consent['scope_json'] ?? '[]', true) ?: array_keys(ConsentService::SCOPE_OPTIONS);
$allScope = ConsentService::SCOPE_OPTIONS;

$pageTitle = 'Patient Consent Form';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $pageTitle ?> — <?= APP_NAME ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
*, *::before, *::after { box-sizing:border-box; margin:0; padding:0 }
body { font-family:'Inter',sans-serif; background:#f1f5f9; padding:2rem 1rem; color:#1e293b }

.wrap { max-width:720px; margin:0 auto }

/* Header */
.form-logo { display:flex;flex-direction:column;align-items:center;gap:.35rem;
             justify-content:center;margin-bottom:1.5rem }
.form-logo img { width:160px;max-width:100%;height:auto;display:block }
.form-logo-sub { font-size:.68rem;font-weight:700;letter-spacing:.07em;
                 text-transform:uppercase;color:#5a7a84 }

/* Main card */
.form-card { background:#fff;border:1px solid #e2e8f0;border-radius:.75rem;overflow:hidden;
             box-shadow:0 4px 24px rgba(0,0,0,.07) }
.form-header {
  background:linear-gradient(135deg,#0a2833 0%,#0cbdd6 100%);
  padding:1.5rem 2rem; color:#fff;
}
.form-header h1 { font-size:1.2rem;font-weight:700;margin-bottom:.25rem }
.form-header p  { font-size:.82rem;opacity:.85 }
.form-header .badges { display:flex;gap:.4rem;flex-wrap:wrap;margin-top:.65rem }
.form-header .badge {
  padding:.2rem .6rem;background:rgba(255,255,255,.2);
  border-radius:9999px;font-size:.7rem;font-weight:700
}

/* Sections */
.form-body { padding:1.75rem 2rem }
.section { margin-bottom:1.5rem }
.section-title {
  font-size:.8rem;font-weight:700;text-transform:uppercase;letter-spacing:.06em;
  color:#64748b;margin-bottom:.65rem;padding-bottom:.35rem;
  border-bottom:1px solid #f1f5f9
}

/* Info grid */
.info-grid { display:grid;grid-template-columns:1fr 1fr;gap:.5rem .75rem }
.info-row { font-size:.85rem }
.info-row .lbl { font-size:.72rem;color:#94a3b8;margin-bottom:.1rem }
.info-row .val { font-weight:600;color:#0f172a }

/* Scope list */
.scope-list { display:flex;flex-wrap:wrap;gap:.4rem }
.scope-item {
  padding:.25rem .65rem;background:#eff6ff;border:1px solid #bfdbfe;
  border-radius:9999px;font-size:.78rem;color:#1d4ed8;font-weight:500
}

/* Formal text */
.formal-box {
  background:#f8fafc;border:1px solid #e2e8f0;border-radius:.5rem;
  padding:1rem 1.25rem;font-size:.82rem;line-height:1.75;color:#334155
}
.formal-box p + p { margin-top:.65rem }
.formal-box strong { color:#0f172a }

/* Signature pad */
.sig-wrap { position:relative; border:2px solid #e2e8f0; border-radius:.5rem; overflow:hidden; background:#fff }
.sig-canvas { display:block; width:100%; height:160px; cursor:crosshair; touch-action:none }
.sig-line {
  position:absolute;bottom:36px;left:2rem;right:2rem;
  border-bottom:1px solid #cbd5e1;pointer-events:none
}
.sig-label {
  position:absolute;bottom:12px;left:2rem;
  font-size:.72rem;color:#94a3b8;pointer-events:none
}
.sig-controls { display:flex;gap:.5rem;margin-top:.5rem;justify-content:flex-end }
.sig-btn { padding:.3rem .75rem;font-size:.8rem;border:1px solid #e2e8f0;border-radius:.375rem;
           background:#fff;cursor:pointer;font-family:inherit }
.sig-btn:hover { background:#f1f5f9 }
input[type=hidden]#signature { display:none }

/* Checkbox */
.consent-check {
  display:flex;align-items:flex-start;gap:.65rem;padding:.85rem 1rem;
  background:#f8fafc;border:1px solid #e2e8f0;border-radius:.5rem;
  cursor:pointer;margin-bottom:.5rem
}
.consent-check:has(input:checked) { background:#f0fdf4;border-color:#86efac }
.consent-check input { width:17px;height:17px;flex-shrink:0;margin-top:.1rem;accent-color:#22c55e }
.consent-check .cb-text strong { display:block;font-size:.85rem;font-weight:600;color:#0f172a;margin-bottom:.1rem }
.consent-check .cb-text span   { font-size:.78rem;color:#64748b;line-height:1.5 }

/* Buttons */
.submit-btn {
  width:100%;padding:.75rem;background:#0cbdd6;color:#fff;
  border:none;border-radius:.5rem;font-size:.95rem;font-weight:700;
  cursor:pointer;margin-top:1.25rem;transition:background .2s
}
.submit-btn:disabled { background:#94a3b8;cursor:not-allowed }
.submit-btn:not(:disabled):hover { background:#0284c7 }

/* Success */
.success-card {
  text-align:center;padding:3rem 2rem;
}
.success-icon { font-size:3.5rem;margin-bottom:1rem }
.success-card h2 { font-size:1.25rem;font-weight:700;color:#0f172a;margin-bottom:.5rem }
.success-card p  { font-size:.875rem;color:#64748b;line-height:1.6 }

/* Error */
.err-box { background:#fef2f2;border:1px solid #fecaca;border-radius:.5rem;
           padding:.75rem 1rem;font-size:.83rem;color:#dc2626;margin-bottom:1rem }

/* Fatal */
.fatal-card { text-align:center;padding:3rem 2rem }
.fatal-card .icon { font-size:3rem;margin-bottom:1rem }
.fatal-card h2 { font-size:1.1rem;font-weight:700;color:#dc2626;margin-bottom:.5rem }
.fatal-card p  { font-size:.875rem;color:#64748b }
</style>
</head>
<body>
<div class="wrap">

  <div class="form-logo">
    <img src="<?= APP_PATH ?>/public/images/logo.png" alt="MegesHealth">
    <span class="form-logo-sub">Remote Patient Monitoring</span>
  </div>

  <?php if (!empty($fatalError)): ?>
  <!-- ── Fatal error ── -->
  <div class="form-card">
    <div class="fatal-card">
      <div class="icon">⚠️</div>
      <h2>Unable to Display Consent Form</h2>
      <p><?= htmlspecialchars($fatalError) ?></p>
      <p style="margin-top:1rem;font-size:.78rem;color:#94a3b8">
        Please contact your healthcare provider for assistance.
      </p>
    </div>
  </div>

  <?php elseif (!empty($signed)): ?>
  <!-- ── Success ── -->
  <div class="form-card">
    <div class="success-card">
      <div class="success-icon">✅</div>
      <h2>Consent Form Signed</h2>
      <p>
        Thank you, <strong><?= htmlspecialchars($consent['patient_name']) ?></strong>.
        Your authorization has been recorded on
        <strong><?= date('d F Y \a\t H:i') ?></strong>.
      </p>
      <p style="margin-top:.75rem">
        A copy of your signed authorization has been saved to your patient file.
        You may close this window.
      </p>
      <?php if ($via === 'app'): ?>
        <a href="<?= APP_URL ?>/public/dashboard.php"
           style="display:inline-block;margin-top:1.25rem;padding:.55rem 1.5rem;
                  background:#0cbdd6;color:#fff;border-radius:.4rem;text-decoration:none;
                  font-size:.875rem;font-weight:600">
          Continue to Dashboard →
        </a>
      <?php endif; ?>
    </div>
  </div>

  <?php else: ?>
  <!-- ── Main form ── -->
  <div class="form-card">

    <div class="form-header">
      <h1>HIPAA Authorization — Access to Medical Records</h1>
      <p>Please read this form carefully. Your signature authorizes your care team to
        access and use your health information for remote patient monitoring.</p>
      <div class="badges">
        <span class="badge">HIPAA §164.508</span>
        <span class="badge">GDPR Art.9(2)(h)</span>
        <span class="badge">Version <?= ConsentService::VERSION ?></span>
      </div>
    </div>

    <div class="form-body">

      <?php if ($signError): ?>
        <div class="err-box">⚠️ <?= htmlspecialchars($signError) ?></div>
      <?php endif; ?>

      <!-- 1. Patient information -->
      <div class="section">
        <div class="section-title">1. Patient Information</div>
        <div class="info-grid">
          <div class="info-row">
            <div class="lbl">Full Name</div>
            <div class="val"><?= htmlspecialchars($consent['patient_name']) ?></div>
          </div>
          <div class="info-row">
            <div class="lbl">Date of Birth</div>
            <div class="val"><?= $consent['date_of_birth'] ? date('d M Y', strtotime($consent['date_of_birth'])) : '—' ?></div>
          </div>
          <div class="info-row">
            <div class="lbl">Email</div>
            <div class="val"><?= htmlspecialchars($consent['patient_email']) ?></div>
          </div>
          <div class="info-row">
            <div class="lbl">Authorization Type</div>
            <div class="val"><?= htmlspecialchars(ConsentService::TYPES[$consent['consent_type']] ?? $consent['consent_type']) ?></div>
          </div>
          <?php if ($consent['valid_until']): ?>
          <div class="info-row">
            <div class="lbl">Authorization Valid Until</div>
            <div class="val"><?= date('d F Y', strtotime($consent['valid_until'])) ?></div>
          </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- 2. Scope of authorization -->
      <div class="section">
        <div class="section-title">2. Information Authorized for Access</div>
        <p style="font-size:.83rem;color:#64748b;margin-bottom:.65rem">
          I authorize the following categories of my health information to be accessed
          and used for my remote patient monitoring care:
        </p>
        <div class="scope-list">
          <?php foreach ($scope as $key): ?>
            <?php if (isset($allScope[$key])): ?>
              <span class="scope-item">✓ <?= htmlspecialchars($allScope[$key]) ?></span>
            <?php endif; ?>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- 3. Authorization text -->
      <div class="section">
        <div class="section-title">3. Authorization Statement</div>
        <div class="formal-box">
          <p>
            I, <strong><?= htmlspecialchars($consent['patient_name']) ?></strong>, hereby
            authorize <strong><?= APP_NAME ?></strong> and my assigned care team to access,
            use, and disclose my Protected Health Information (PHI) as described above for
            the purpose of <strong>remote patient monitoring and care coordination</strong>.
          </p>
          <p>
            I understand that this information may be shared among the members of my care
            team (physician, nurses, and allied health professionals) who are directly
            involved in my care.
          </p>
          <p>
            <strong>Right to Revoke:</strong> I understand I have the right to revoke
            this authorization at any time by notifying my care provider in writing.
            Revocation will not affect any actions already taken in reliance on this
            authorization.
          </p>
          <p>
            <strong>Voluntary:</strong> I understand that my treatment is not conditioned
            on signing this form, except where this authorization is required to provide
            the remote monitoring service I have requested.
          </p>
          <p>
            <strong>Re-disclosure:</strong> I understand that once my information is
            disclosed, it may no longer be protected by HIPAA privacy rules if re-disclosed
            by the recipient.
          </p>
        </div>
      </div>

      <!-- 4. Signature -->
      <div class="section">
        <div class="section-title">4. Patient Signature</div>
        <p style="font-size:.83rem;color:#64748b;margin-bottom:.75rem">
          Please sign in the box below using your mouse, trackpad, or finger (touch screens).
        </p>

        <form method="POST" id="consentForm">
          <?= csrfField() ?>
          <input type="hidden" name="signature" id="signatureData">

          <!-- Signature canvas -->
          <div class="sig-wrap" id="sigWrap">
            <canvas id="sigCanvas" class="sig-canvas" width="680" height="160"></canvas>
            <div class="sig-line"></div>
            <div class="sig-label">Sign above this line</div>
          </div>
          <div class="sig-controls">
            <button type="button" class="sig-btn" onclick="clearSig()">✕ Clear</button>
          </div>

          <!-- Confirmation checkboxes -->
          <div style="margin-top:1rem">
            <label class="consent-check">
              <input type="checkbox" name="ck_read" id="ckRead" required>
              <div class="cb-text">
                <strong>I have read and understood this authorization form</strong>
                <span>I confirm I have read the entire form and all information above is accurate.</span>
              </div>
            </label>
            <label class="consent-check">
              <input type="checkbox" name="ck_voluntary" id="ckVol" required>
              <div class="cb-text">
                <strong>I am signing this form voluntarily</strong>
                <span>I understand my rights, including my right to revoke this authorization at any time.</span>
              </div>
            </label>
          </div>

          <!-- Date and time attribution -->
          <div style="margin-top:.75rem;padding:.65rem 1rem;background:#f0fdf4;border:1px solid #86efac;
                      border-radius:.4rem;font-size:.78rem;color:#065f46">
            🖊️ Signature will be recorded as:
            <strong><?= htmlspecialchars($consent['patient_name']) ?></strong>
            · <?= date('d F Y, H:i') ?> · IP: <?= htmlspecialchars(clientIp()) ?>
          </div>

          <button type="submit" class="submit-btn" id="submitBtn" disabled>
            ✅ Submit Signed Consent Form
          </button>
        </form>

      </div><!-- /section 4 -->
    </div><!-- /.form-body -->
  </div><!-- /.form-card -->

  <p style="text-align:center;margin-top:1.25rem;font-size:.75rem;color:#94a3b8">
    This consent form is protected under HIPAA §164.508 and GDPR Art.9(2)(h).
    For questions, contact your care provider.
  </p>

  <?php endif; ?>

</div><!-- /.wrap -->

<script>
/* ── Signature pad ── */
(function () {
  const canvas = document.getElementById('sigCanvas');
  if (!canvas) return;

  const ctx    = canvas.getContext('2d');
  const input  = document.getElementById('signatureData');
  const btn    = document.getElementById('submitBtn');
  const ckRead = document.getElementById('ckRead');
  const ckVol  = document.getElementById('ckVol');

  // Resize canvas to match display size
  function resize() {
    const rect  = canvas.getBoundingClientRect();
    const ratio = window.devicePixelRatio || 1;
    canvas.width  = rect.width  * ratio;
    canvas.height = rect.height * ratio;
    ctx.scale(ratio, ratio);
    ctx.strokeStyle = '#1e293b';
    ctx.lineWidth   = 2.5;
    ctx.lineCap     = 'round';
    ctx.lineJoin    = 'round';
  }
  resize();

  let drawing = false, hasMark = false;

  function getPos(e) {
    const r = canvas.getBoundingClientRect();
    const t = e.touches ? e.touches[0] : e;
    return { x: t.clientX - r.left, y: t.clientY - r.top };
  }

  function start(e) {
    e.preventDefault();
    drawing = true;
    const p = getPos(e);
    ctx.beginPath();
    ctx.moveTo(p.x, p.y);
  }
  function move(e) {
    e.preventDefault();
    if (!drawing) return;
    const p = getPos(e);
    ctx.lineTo(p.x, p.y);
    ctx.stroke();
    hasMark = true;
    updateState();
  }
  function end(e) { e.preventDefault(); drawing = false; }

  canvas.addEventListener('mousedown',  start);
  canvas.addEventListener('mousemove',  move);
  canvas.addEventListener('mouseup',    end);
  canvas.addEventListener('mouseleave', end);
  canvas.addEventListener('touchstart', start, { passive:false });
  canvas.addEventListener('touchmove',  move,  { passive:false });
  canvas.addEventListener('touchend',   end,   { passive:false });

  window.clearSig = function () {
    ctx.clearRect(0, 0, canvas.width, canvas.height);
    hasMark = false;
    input.value = '';
    updateState();
  };

  function updateState() {
    const ready = hasMark && ckRead && ckRead.checked && ckVol && ckVol.checked;
    btn.disabled = !ready;
    if (hasMark) input.value = canvas.toDataURL('image/png');
  }

  document.getElementById('consentForm')?.addEventListener('submit', function(e) {
    if (!hasMark) { e.preventDefault(); alert('Please provide your signature above.'); return; }
    input.value = canvas.toDataURL('image/png');
  });

  [ckRead, ckVol].forEach(el => el?.addEventListener('change', updateState));
})();
</script>
</body>
</html>
