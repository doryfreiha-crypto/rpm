<?php
/**
 * terms_ack.php
 *
 * First-login acknowledgment gate.
 * Shown once per user when privacy_accepted_at IS NULL.
 * Intentionally does NOT call requireLogin() (would loop) — uses isLoggedIn() directly.
 */
require_once __DIR__ . '/../includes/bootstrap.php';

// Must be logged in to see this page
if (!isLoggedIn()) {
    redirect('/public/login.php');
}

// If already accepted, skip straight to the intended destination
$user = currentUser();
if (!empty($user['privacy_accepted_at'])) {
    $intended = $_SESSION['_intended'] ?? '/public/dashboard.php';
    unset($_SESSION['_intended']);
    // Safety: only allow relative paths within the app
    if (!str_starts_with($intended, '/') || str_contains($intended, '//')) {
        $intended = '/public/dashboard.php';
    }
    redirect($intended);
}

// ── POST: record acknowledgment ───────────────────────────────────────────
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $checks = [
        'ack_read'    => 'You must confirm you have read the notice.',
        'ack_hipaa'   => 'You must acknowledge PHI / HIPAA obligations.',
        'ack_consent' => 'You must consent to data processing.',
    ];
    foreach ($checks as $field => $msg) {
        if (empty($_POST[$field])) $errors[] = $msg;
    }

    if (!$errors) {
        $uid = (int)$user['id'];

        // Record all three consent types
        AuthService::recordConsent($uid, 'privacy_policy');
        AuthService::recordConsent($uid, 'data_processing');
        AuthService::recordConsent($uid, 'terms_of_use');

        // Update session so requireLogin() clears on next request
        $_SESSION['user']['privacy_accepted_at'] = date('Y-m-d H:i:s');

        auditLog('terms_acknowledged', 'users', $uid, [
            'version'   => '1.0',
            'timestamp' => date(DATE_ATOM),
        ]);

        $intended = $_SESSION['_intended'] ?? '/public/dashboard.php';
        unset($_SESSION['_intended']);
        if (!str_starts_with($intended, '/') || str_contains($intended, '//')) {
            $intended = '/public/dashboard.php';
        }
        redirect($intended);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Security & Privacy Acknowledgment — <?= APP_NAME ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= APP_PATH ?>/public/css/app.css">
<style>
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0 }

body {
  font-family: 'Inter', sans-serif;
  background: #f1f5f9;
  min-height: 100vh;
  display: flex;
  align-items: flex-start;
  justify-content: center;
  padding: 2rem 1rem;
}

.gate-wrap {
  width: 100%;
  max-width: 780px;
}

/* ── Header ── */
.gate-header {
  text-align: center;
  margin-bottom: 1.75rem;
}
.gate-logo {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: .4rem;
  font-size: .72rem;
  font-weight: 700;
  letter-spacing: .07em;
  text-transform: uppercase;
  color: var(--clr-muted, #5a7a84);
  margin-bottom: 1rem;
}
.gate-header h1 {
  font-size: 1.35rem;
  font-weight: 700;
  color: #0f172a;
  margin-bottom: .35rem;
}
.gate-header p {
  font-size: .875rem;
  color: #64748b;
}
.step-badges {
  display: flex;
  justify-content: center;
  gap: .5rem;
  margin-top: .85rem;
  flex-wrap: wrap;
}
.step-badge {
  display: inline-flex;
  align-items: center;
  gap: .3rem;
  padding: .25rem .7rem;
  border-radius: 9999px;
  font-size: .72rem;
  font-weight: 700;
  background: #dbeafe;
  color: #1e40af;
}

/* ── Card ── */
.gate-card {
  background: #fff;
  border: 1px solid #e2e8f0;
  border-radius: .75rem;
  overflow: hidden;
  box-shadow: 0 4px 24px rgba(0,0,0,.06);
}

/* ── Progress bar ── */
.scroll-progress-bar {
  height: 4px;
  background: #e2e8f0;
  position: sticky;
  top: 0;
  z-index: 10;
}
.scroll-progress-fill {
  height: 100%;
  width: 0%;
  background: linear-gradient(90deg, #0cbdd6, #f7a823);
  transition: width .1s linear;
}
.scroll-hint {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: .6rem 1.25rem;
  background: #f8fafc;
  border-bottom: 1px solid #e2e8f0;
  font-size: .78rem;
  color: #64748b;
}
#scrollPercent { font-weight: 700; color: #0cbdd6 }

/* ── Terms body ── */
.terms-scroll {
  max-height: 380px;
  overflow-y: auto;
  padding: 1.5rem 1.75rem;
  font-size: .855rem;
  line-height: 1.75;
  color: #334155;
  scroll-behavior: smooth;
}
.terms-scroll::-webkit-scrollbar { width: 6px }
.terms-scroll::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 3px }

.terms-scroll h2 {
  font-size: .95rem;
  font-weight: 700;
  color: #0f172a;
  margin: 1.25rem 0 .4rem;
  padding-bottom: .3rem;
  border-bottom: 1px solid #f1f5f9;
}
.terms-scroll h2:first-child { margin-top: 0 }
.terms-scroll ul { padding-left: 1.25rem; margin: .4rem 0 }
.terms-scroll li { margin-bottom: .3rem }
.terms-scroll strong { color: #0f172a }
.reg-tag {
  display: inline-flex;
  padding: .05rem .45rem;
  border-radius: 9999px;
  font-size: .68rem;
  font-weight: 700;
  background: #dbeafe;
  color: #1e40af;
  vertical-align: middle;
}

/* ── Acknowledgment section ── */
.ack-section {
  padding: 1.5rem 1.75rem;
  border-top: 2px solid #e2e8f0;
  background: #f8fafc;
}
.ack-section h3 {
  font-size: .9rem;
  font-weight: 700;
  color: #0f172a;
  margin-bottom: 1rem;
}

.ack-check {
  display: flex;
  align-items: flex-start;
  gap: .75rem;
  padding: .85rem 1rem;
  border: 1px solid #e2e8f0;
  border-radius: .5rem;
  background: #fff;
  margin-bottom: .65rem;
  transition: border-color .2s, background .2s;
  cursor: pointer;
}
.ack-check:has(input:checked) {
  border-color: #86efac;
  background: #f0fdf4;
}
.ack-check input[type=checkbox] {
  width: 18px;
  height: 18px;
  flex-shrink: 0;
  margin-top: .1rem;
  accent-color: #22c55e;
  cursor: pointer;
}
.ack-check.locked {
  opacity: .45;
  cursor: not-allowed;
  pointer-events: none;
}
.ack-check-body strong {
  display: block;
  font-size: .85rem;
  font-weight: 600;
  color: #0f172a;
  margin-bottom: .15rem;
}
.ack-check-body span {
  font-size: .775rem;
  color: #64748b;
  line-height: 1.5;
}

/* ── User attribution ── */
.attribution {
  margin-top: 1rem;
  padding: .75rem 1rem;
  background: #eff6ff;
  border: 1px solid #bfdbfe;
  border-radius: .5rem;
  font-size: .78rem;
  color: #1e40af;
  display: flex;
  align-items: center;
  gap: .5rem;
}

/* ── Submit ── */
.submit-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-top: 1.25rem;
  flex-wrap: wrap;
  gap: .75rem;
}
.submit-btn {
  padding: .65rem 1.75rem;
  background: #0cbdd6;
  color: #fff;
  border: none;
  border-radius: .5rem;
  font-size: .9rem;
  font-weight: 700;
  cursor: pointer;
  transition: background .2s, opacity .2s;
}
.submit-btn:disabled {
  background: #94a3b8;
  cursor: not-allowed;
  opacity: .7;
}
.submit-btn:not(:disabled):hover { background: #0284c7 }

.scroll-required-msg {
  font-size: .78rem;
  color: #f59e0b;
  font-weight: 600;
  display: none;
}
.scroll-required-msg.show { display: block }

/* ── Error list ── */
.error-box {
  background: #fef2f2;
  border: 1px solid #fecaca;
  border-radius: .5rem;
  padding: .75rem 1rem;
  margin-bottom: 1rem;
  font-size: .83rem;
  color: #dc2626;
}
.error-box ul { padding-left: 1rem; margin-top: .25rem }
</style>
</head>
<body>
<div class="gate-wrap">

  <!-- Header -->
  <div class="gate-header">
    <div class="gate-logo">
      <img src="<?= APP_PATH ?>/public/images/logo.png" alt="MegesHealth"
           style="width:150px;max-width:100%;height:auto;display:block">
      <span>Remote Patient Monitoring</span>
    </div>
    <h1>Security &amp; Privacy Acknowledgment</h1>
    <p>Please read the notice below carefully before accessing the system for the first time.</p>
    <div class="step-badges">
      <span class="step-badge">🔒 HIPAA §164.312</span>
      <span class="step-badge">🇪🇺 GDPR Art.7 / Art.9</span>
      <span class="step-badge">⚕️ HITECH Act</span>
    </div>
  </div>

  <?php if ($errors): ?>
  <div class="error-box">
    <strong>Please complete all acknowledgments:</strong>
    <ul><?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?></ul>
  </div>
  <?php endif; ?>

  <form method="POST" id="ackForm">
    <?= csrfField() ?>

    <div class="gate-card">

      <!-- Scroll progress bar -->
      <div class="scroll-progress-bar">
        <div class="scroll-progress-fill" id="progressFill"></div>
      </div>
      <div class="scroll-hint">
        <span>📜 Read the full notice to unlock the acknowledgment checkboxes</span>
        <span><span id="scrollPercent">0</span>% read</span>
      </div>

      <!-- Terms content -->
      <div class="terms-scroll" id="termsScroll">

        <h2>1. Who We Are &amp; What This System Does</h2>
        <p><?= APP_NAME ?> is a Remote Patient Monitoring platform used by authorised healthcare
        providers to track patient vital signs, manage clinical alerts, and coordinate care.
        This system stores and processes <strong>Protected Health Information (PHI)</strong>.</p>

        <h2>2. Legal Framework</h2>
        <p>This system operates under:</p>
        <ul>
          <li><strong>HIPAA (45 CFR §164)</strong> <span class="reg-tag">HIPAA</span> — Health Insurance Portability and Accountability Act</li>
          <li><strong>HITECH Act</strong> <span class="reg-tag">HITECH</span> — Health Information Technology for Economic and Clinical Health Act</li>
          <li><strong>GDPR</strong> <span class="reg-tag">GDPR</span> — General Data Protection Regulation (EU) 2016/679</li>
        </ul>

        <h2>3. Your Obligations as an Authorised User <span class="reg-tag">HIPAA</span></h2>
        <ul>
          <li>Access only the PHI necessary for your role (Minimum Necessary Rule — HIPAA §164.514(d))</li>
          <li>Never share your login credentials with any other person</li>
          <li>Never access patient data out of personal curiosity or without clinical justification</li>
          <li>Immediately report suspected unauthorised access or data breaches to your supervisor</li>
          <li>Log out when leaving your workstation unattended</li>
          <li>Only access this system from authorised and secure devices/networks</li>
        </ul>

        <h2>4. What Is Monitored &amp; Logged <span class="reg-tag">HIPAA §164.312(b)</span></h2>
        <p>All activity on this system is <strong>recorded in a tamper-evident audit log</strong>, including:</p>
        <ul>
          <li>Every login attempt (successful and failed)</li>
          <li>Every patient record accessed, viewed, created, or modified</li>
          <li>Every document downloaded or exported</li>
          <li>Every alert acknowledged and every clinical event documented</li>
          <li>Your IP address and browser details on each request</li>
          <li>Session start time, activity, and termination</li>
        </ul>
        <p>Audit logs are retained for a minimum of <strong>6 years</strong> and are available for
        regulatory inspection.</p>

        <h2>5. Session Security <span class="reg-tag">HIPAA §164.312(a)(2)(iii)</span></h2>
        <ul>
          <li>Your session will automatically time out after <strong><?= INACTIVITY_LOGOUT_SECS / 60 ?> minutes</strong> of inactivity</li>
          <li>A warning will appear <?= (INACTIVITY_LOGOUT_SECS - INACTIVITY_WARN_SECS) / 60 ?> minute(s) before logout</li>
          <li>Your session is bound to your IP address and browser; sharing sessions is not possible</li>
          <li>Account lockout occurs after <strong><?= MAX_LOGIN_ATTEMPTS ?> failed login attempts</strong>
          (<?= LOCKOUT_DURATION_SECS / 60 ?>-minute lockout)</li>
        </ul>

        <h2>6. Password Policy <span class="reg-tag">HIPAA §164.312(d)</span></h2>
        <ul>
          <li>Minimum <strong><?= PASSWORD_MIN_LENGTH ?> characters</strong> required</li>
          <li>Must contain uppercase letters, lowercase letters, a number, and a special character</li>
          <li>Passwords must not be shared or written down in unsecured locations</li>
          <li>Contact your administrator if you suspect your password has been compromised</li>
        </ul>

        <h2>7. Confidentiality of PHI <span class="reg-tag">HIPAA §164.502</span></h2>
        <p>All patient information accessed through this system is strictly confidential.
        You are legally prohibited from:</p>
        <ul>
          <li>Disclosing PHI to unauthorised persons</li>
          <li>Copying or transmitting PHI outside of authorised workflows</li>
          <li>Accessing your own medical records through staff-level access</li>
          <li>Accessing records of family members, friends, or colleagues without authorisation</li>
        </ul>
        <p>Violations may result in disciplinary action, civil liability, and criminal prosecution
        under HIPAA (fines up to $1.9M per violation category) and GDPR
        (fines up to 4% of global annual turnover).</p>

        <h2>8. Data Subject Rights <span class="reg-tag">GDPR Art.15–21</span></h2>
        <p>Patients have the right to access, correct, export, restrict, or request deletion of their
        personal data. As an authorised user, you must support these requests through the proper
        administrative channels and must not obstruct or delay data subject rights.</p>

        <h2>9. Breach Notification <span class="reg-tag">HIPAA §164.410</span> <span class="reg-tag">GDPR Art.33</span></h2>
        <p>If you become aware of or suspect a data breach involving PHI or personal data,
        you <strong>must</strong> report it to your Privacy Officer or system administrator
        <strong>immediately</strong>. Regulatory deadlines are 60 days (HIPAA) and 72 hours (GDPR)
        from discovery.</p>

        <h2>10. Consent to Monitoring</h2>
        <p>By continuing, you consent to the monitoring of your activity on this system as
        described above. This monitoring is a legal requirement under HIPAA §164.312(b) and
        GDPR Art.32, and is necessary to protect the privacy and security of patient information.</p>

        <p style="margin-top:1.25rem;padding:.75rem;background:#f1f5f9;border-radius:.4rem;font-size:.8rem;color:#475569">
          <strong>Document version:</strong> 1.0 &nbsp;·&nbsp;
          <strong>Effective date:</strong> <?= date('d F Y') ?> &nbsp;·&nbsp;
          <strong>Next review:</strong> <?= date('d F Y', strtotime('+1 year')) ?>
        </p>

      </div><!-- /.terms-scroll -->

      <!-- Acknowledgment checkboxes -->
      <div class="ack-section">
        <h3>✍️ Your Acknowledgment</h3>

        <label class="ack-check locked" id="ack-row-1">
          <input type="checkbox" name="ack_read" id="ack_read" disabled>
          <div class="ack-check-body">
            <strong>I have read and understand the Privacy &amp; Security Notice</strong>
            <span>I confirm I have read the complete notice above and understand my obligations
            as an authorised user of this system.</span>
          </div>
        </label>

        <label class="ack-check locked" id="ack-row-2">
          <input type="checkbox" name="ack_hipaa" id="ack_hipaa" disabled>
          <div class="ack-check-body">
            <strong>I acknowledge PHI / HIPAA &amp; HITECH obligations</strong>
            <span>I understand this system contains Protected Health Information (PHI) subject
            to HIPAA and HITECH. I will access only the minimum necessary information
            and will immediately report any suspected breach.</span>
          </div>
        </label>

        <label class="ack-check locked" id="ack-row-3">
          <input type="checkbox" name="ack_consent" id="ack_consent" disabled>
          <div class="ack-check-body">
            <strong>I consent to activity monitoring on this system</strong>
            <span>I understand that all my activity on this system is logged and may be
            reviewed for security, compliance, and audit purposes (HIPAA §164.312(b),
            GDPR Art.32).</span>
          </div>
        </label>

        <!-- Attribution line -->
        <div class="attribution">
          🖊️ Acknowledging as <strong style="margin:0 .25rem"><?= e($user['full_name']) ?></strong>
          (<?= e(ucfirst($user['role'])) ?>) &nbsp;·&nbsp;
          <?= date('d F Y, H:i') ?> &nbsp;·&nbsp;
          IP: <?= htmlspecialchars(clientIp()) ?>
        </div>

        <div class="submit-row">
          <span class="scroll-required-msg" id="scrollMsg">
            ⬇️ Please scroll to the bottom of the notice first
          </span>
          <div style="margin-left:auto;display:flex;gap:.75rem;align-items:center">
            <a href="<?= APP_PATH ?>/public/logout.php"
               style="font-size:.82rem;color:#64748b;text-decoration:none">
              Sign out instead
            </a>
            <button type="submit" class="submit-btn" id="submitBtn" disabled>
              ✅ I Acknowledge — Continue to Application
            </button>
          </div>
        </div>
      </div>

    </div><!-- /.gate-card -->
  </form>

</div><!-- /.gate-wrap -->

<script>
(function () {
  const scroll    = document.getElementById('termsScroll');
  const fill      = document.getElementById('progressFill');
  const pct       = document.getElementById('scrollPercent');
  const scrollMsg = document.getElementById('scrollMsg');
  const submitBtn = document.getElementById('submitBtn');

  const rows  = [
    document.getElementById('ack-row-1'),
    document.getElementById('ack-row-2'),
    document.getElementById('ack-row-3'),
  ];
  const boxes = [
    document.getElementById('ack_read'),
    document.getElementById('ack_hipaa'),
    document.getElementById('ack_consent'),
  ];

  let scrollComplete = false;

  function pctRead() {
    const max = scroll.scrollHeight - scroll.clientHeight;
    return max <= 0 ? 100 : Math.round((scroll.scrollTop / max) * 100);
  }

  function updateUI() {
    const p = pctRead();
    fill.style.width   = p + '%';
    pct.textContent    = p;

    if (p >= 98) {
      scrollComplete = true;
      rows.forEach((r, i) => {
        r.classList.remove('locked');
        boxes[i].disabled = false;
      });
      scrollMsg.classList.remove('show');
    }

    const allChecked = boxes.every(b => b.checked);
    submitBtn.disabled = !(scrollComplete && allChecked);
  }

  scroll.addEventListener('scroll', updateUI);
  boxes.forEach(b => b.addEventListener('change', updateUI));

  // Show hint if user tries to submit without scrolling
  document.getElementById('ackForm').addEventListener('submit', function(e) {
    if (!scrollComplete) {
      e.preventDefault();
      scrollMsg.classList.add('show');
      scroll.scrollTo({ top: scroll.scrollHeight, behavior: 'smooth' });
    }
  });

  updateUI();   // handle case where content fits without scrolling
})();
</script>
</body>
</html>
