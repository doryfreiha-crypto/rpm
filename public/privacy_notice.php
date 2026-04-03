<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$pageTitle  = 'Privacy & Data Processing Notice';
$activePage = '';
// Page accessible even before login (linked from login form)
$loggedIn = isLoggedIn();
if ($loggedIn) include __DIR__ . '/../includes/layout_header.php';
?>
<?php if (!$loggedIn): ?>
<!DOCTYPE html><html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Privacy Notice — <?= APP_NAME ?></title>
<link rel="stylesheet" href="<?= APP_PATH ?>/public/css/app.css">
</head><body style="max-width:800px;margin:2rem auto;padding:0 1rem;font-family:Inter,sans-serif">
<?php endif; ?>

<div style="max-width:800px;margin:0 auto">

<h1 style="font-size:1.4rem;font-weight:700;margin-bottom:.25rem">
  Privacy &amp; Data Processing Notice
</h1>
<p style="color:#64748b;font-size:.85rem;margin-bottom:2rem">
  Last updated: <?= date('d F Y') ?> · Version 1.0
</p>

<style>
.pn-section { margin-bottom:2rem }
.pn-section h2 { font-size:1rem;font-weight:700;margin-bottom:.6rem;color:#0f172a;
                  padding-bottom:.35rem;border-bottom:1px solid #e2e8f0 }
.pn-section p, .pn-section li { font-size:.875rem;line-height:1.7;color:#334155 }
.pn-section ul { padding-left:1.25rem;margin:.5rem 0 }
.badge-reg { display:inline-flex;align-items:center;gap:.3rem;padding:.15rem .6rem;
             border-radius:9999px;font-size:.72rem;font-weight:700;
             background:#dbeafe;color:#1d4ed8;margin:.1rem }
</style>

<div class="pn-section">
  <h2>1. Identity of the Data Controller</h2>
  <p><?= APP_NAME ?> is operated as a remote patient monitoring platform. The organisation
  deploying this system acts as the Data Controller for all Protected Health Information (PHI)
  collected and processed through this platform.</p>
</div>

<div class="pn-section">
  <h2>2. Legal Basis for Processing</h2>
  <p>We process your health information under the following legal bases:</p>
  <ul>
    <li><strong>HIPAA (45 CFR §164)</strong> — Treatment, Payment, and Healthcare Operations (TPO)</li>
    <li><strong>HITECH Act</strong> — Meaningful Use of electronic health records</li>
    <li><strong>GDPR Art. 6(1)(c)</strong> — Legal obligation</li>
    <li><strong>GDPR Art. 9(2)(h)</strong> — Medical treatment and management of health services</li>
    <li><strong>GDPR Art. 7</strong> — Consent (for data processing beyond direct care)</li>
  </ul>
</div>

<div class="pn-section">
  <h2>3. Data We Collect</h2>
  <ul>
    <li>Identity data: name, date of birth, gender, contact details</li>
    <li>Clinical data: vital signs, diagnoses (ICD-10), medications, allergies</li>
    <li>Behavioural / social history: smoking status, alcohol use, exercise</li>
    <li>Communication records: messages between patients and providers</li>
    <li>Technical data: IP address, browser type, session activity (for security)</li>
  </ul>
</div>

<div class="pn-section">
  <h2>4. How We Use Your Data</h2>
  <ul>
    <li>Remote monitoring of vital signs and automated clinical alerting</li>
    <li>Care coordination between patients and assigned clinicians</li>
    <li>Appointment scheduling and messaging</li>
    <li>Clinical documentation and event logging</li>
    <li>System security, audit, and compliance purposes</li>
  </ul>
</div>

<div class="pn-section">
  <h2>5. Data Retention</h2>
  <p>Medical records are retained for a minimum of <strong>6 years</strong> from the date of last
  treatment (HIPAA minimum) or as required by applicable state/national law. Audit logs are
  retained for <strong>6 years</strong>. You may request deletion of non-medical personal data
  subject to retention obligations.</p>
</div>

<div class="pn-section">
  <h2>6. Your Rights</h2>
  <p>Under GDPR and, where applicable, HIPAA, you have the right to:</p>
  <ul>
    <li><span class="badge-reg">GDPR Art.15 / HIPAA §164.524</span> <strong>Access</strong> — obtain a copy of your personal data</li>
    <li><span class="badge-reg">GDPR Art.16</span> <strong>Rectification</strong> — correct inaccurate data</li>
    <li><span class="badge-reg">GDPR Art.17</span> <strong>Erasure</strong> — request deletion (subject to retention obligations)</li>
    <li><span class="badge-reg">GDPR Art.18</span> <strong>Restriction</strong> — limit processing in certain circumstances</li>
    <li><span class="badge-reg">GDPR Art.20</span> <strong>Portability</strong> — receive your data in a machine-readable format</li>
    <li><span class="badge-reg">GDPR Art.21</span> <strong>Objection</strong> — object to processing based on legitimate interests</li>
  </ul>
  <p>To exercise any right, please submit a request through the <strong>Data Requests</strong>
  section of your patient portal or contact your care coordinator.</p>
</div>

<div class="pn-section">
  <h2>7. Security Measures</h2>
  <p>We implement the following technical safeguards in compliance with
  <strong>HIPAA §164.312</strong> and <strong>GDPR Art.32</strong>:</p>
  <ul>
    <li>Role-based access control — minimum necessary principle</li>
    <li>All sessions are time-limited (automatic logout after inactivity)</li>
    <li>Brute-force protection with account lockout after failed login attempts</li>
    <li>All PHI access, modifications, and exports are recorded in an immutable audit log</li>
    <li>Passwords are hashed using bcrypt (cost factor ≥ 12)</li>
    <li>All data is transmitted over encrypted channels (TLS)</li>
    <li>Security headers prevent clickjacking, XSS, and MIME sniffing</li>
  </ul>
</div>

<div class="pn-section">
  <h2>8. Breach Notification</h2>
  <p>In the event of a data breach involving PHI, affected individuals and the relevant
  supervisory authority will be notified within the timeframes required by HIPAA
  (60 days) and GDPR (72 hours), whichever is sooner.</p>
</div>

<div class="pn-section">
  <h2>9. Contact</h2>
  <p>For privacy enquiries, data subject requests, or to report a suspected breach, please
  contact the system administrator through your assigned healthcare provider.</p>
</div>

<?php if ($loggedIn): ?>
<p style="margin-top:1.5rem">
  <a href="javascript:history.back()" class="btn btn-sm btn-secondary">← Back</a>
</p>
<?php else: ?>
<p style="margin-top:1.5rem">
  <a href="<?= APP_PATH ?>/public/login.php"
     style="color:#0ea5e9;font-size:.875rem">← Return to Sign In</a>
</p>
</body></html>
<?php endif; ?>

</div>

<?php if ($loggedIn) include __DIR__ . '/../includes/layout_footer.php'; ?>
