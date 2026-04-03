<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireLogin();
requireRole('doctor', 'admin');
$user = currentUser();

$patientId = (int)($_GET['patient_id'] ?? 0);
if (!$patientId) { flash('error','No patient specified.'); redirect('/public/patients.php'); }

// Auth check for doctors
if ($user['role'] === 'doctor') {
    $ok = DB::queryOne(
        'SELECT 1 FROM patient_profiles WHERE user_id=? AND assigned_doctor=?',
        [$patientId, $user['id']]
    );
    if (!$ok) { flash('error','Access denied.'); redirect('/public/patients.php'); }
}

$patient = DB::queryOne(
    'SELECT u.id, u.full_name, u.email, u.phone,
            pp.date_of_birth, pp.gender
       FROM users u
       LEFT JOIN patient_profiles pp ON pp.user_id=u.id
      WHERE u.id=? AND u.role="patient"',
    [$patientId]
);
if (!$patient) { flash('error','Patient not found.'); redirect('/public/patients.php'); }

// ── POST actions ──────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $act = $_POST['action'] ?? '';

    if ($act === 'request_email') {
        $scope      = $_POST['scope']       ?? array_keys(ConsentService::SCOPE_OPTIONS);
        $validUntil = $_POST['valid_until'] ?? null;
        $notes      = trim($_POST['notes']  ?? '');
        $consentType= $_POST['consent_type']?? 'hipaa_authorization';
        $result = ConsentService::requestByEmail($patientId, (int)$user['id'],
            $consentType, $scope, $validUntil ?: null, $notes);
        if ($result['email_sent']) {
            flash('success', 'Consent email sent to ' . $patient['email'] . '.');
        } else {
            flash('success', 'Consent request created. Email could not be sent — share this link manually: ' . $result['url']);
        }
        redirect('/public/patients_consent.php?patient_id=' . $patientId);

    } elseif ($act === 'request_inapp') {
        $scope      = $_POST['scope']       ?? array_keys(ConsentService::SCOPE_OPTIONS);
        $validUntil = $_POST['valid_until'] ?? null;
        $notes      = trim($_POST['notes']  ?? '');
        $consentType= $_POST['consent_type']?? 'hipaa_authorization';
        ConsentService::requestInApp($patientId, (int)$user['id'],
            $consentType, $scope, $validUntil ?: null, $notes);
        flash('success', 'In-app consent request created. Patient will be prompted on next login.');
        redirect('/public/patients_consent.php?patient_id=' . $patientId);

    } elseif ($act === 'upload_paper') {
        $file       = $_FILES['consent_file'] ?? [];
        $validUntil = $_POST['valid_until']   ?? null;
        $notes      = trim($_POST['notes']    ?? '');
        $consentType= $_POST['consent_type']  ?? 'hipaa_authorization';
        $result = ConsentService::uploadPaper($patientId, $file, (int)$user['id'],
            $consentType, $validUntil ?: null, $notes);
        if (is_int($result)) {
            flash('success', 'Paper consent form uploaded and consent recorded.');
        } else {
            flash('error', $result);
        }
        redirect('/public/patients_consent.php?patient_id=' . $patientId);

    } elseif ($act === 'revoke') {
        $cid    = (int)$_POST['consent_id'];
        $reason = trim($_POST['reason'] ?? '');
        ConsentService::revoke($cid, (int)$user['id'], $reason);
        flash('success', 'Consent revoked.');
        redirect('/public/patients_consent.php?patient_id=' . $patientId);

    } elseif ($act === 'serve_doc') {
        $cid = (int)$_POST['consent_id'];
        ConsentService::serveDocument($cid, (int)$user['id']);
    }
}

// ── Serve uploaded document via GET ──────────────────────────────────────
if ($_GET['serve'] ?? false) {
    ConsentService::serveDocument((int)$_GET['serve'], (int)$user['id']);
}

$consents   = ConsentService::listForPatient($patientId);
$active     = ConsentService::getActive($patientId);
$scopeOpts  = ConsentService::SCOPE_OPTIONS;
$typeOpts   = ConsentService::TYPES;

$pageTitle  = 'Consent — ' . $patient['full_name'];
$activePage = 'patients';
include __DIR__ . '/../includes/layout_header.php';
?>

<style>
.method-tabs { display:flex;gap:0;border-bottom:2px solid var(--clr-border);margin-bottom:1.5rem }
.method-tab {
  padding:.5rem 1.1rem;font-size:.875rem;font-weight:600;color:var(--clr-muted);
  text-decoration:none;border-bottom:2px solid transparent;margin-bottom:-2px;cursor:pointer;
  background:none;border-top:none;border-left:none;border-right:none;font-family:inherit;
}
.method-tab.active { color:var(--clr-primary);border-bottom-color:var(--clr-primary) }
.method-panel { display:none }
.method-panel.active { display:block }

.consent-card {
  background:var(--clr-surface);border:1px solid var(--clr-border);
  border-radius:var(--radius);overflow:hidden;margin-bottom:.75rem
}
.consent-card-header {
  padding:.85rem 1.1rem;display:flex;align-items:center;
  justify-content:space-between;gap:.5rem;flex-wrap:wrap
}
.consent-card-body { padding:.85rem 1.1rem;border-top:1px solid var(--clr-border);font-size:.83rem }

.ev-badge { display:inline-flex;align-items:center;padding:.15rem .5rem;border-radius:9999px;
            font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.04em }
.ev-badge.success   { background:#d1fae5;color:#059669 }
.ev-badge.warning   { background:#fef3c7;color:#d97706 }
.ev-badge.danger    { background:#fee2e2;color:#dc2626 }
.ev-badge.secondary { background:#f1f5f9;color:#64748b }
.ev-badge.info      { background:#dbeafe;color:#2563eb }

.form-field { margin-bottom:.75rem }
.form-field label { font-size:.78rem;font-weight:600;color:var(--clr-muted);display:block;margin-bottom:.2rem }
.form-field input, .form-field select, .form-field textarea {
  width:100%;padding:.4rem .65rem;font-size:.875rem;border:1px solid var(--clr-border);
  border-radius:.375rem;background:#fff;color:var(--clr-text)
}
.form-field textarea { min-height:65px;resize:vertical }
.form-row { display:flex;gap:.75rem;flex-wrap:wrap }
.form-col { flex:1;min-width:160px }

.scope-checks { display:flex;flex-wrap:wrap;gap:.4rem }
.scope-check { display:inline-flex;align-items:center;gap:.35rem;padding:.3rem .7rem;
               background:#f8fafc;border:1px solid var(--clr-border);border-radius:.375rem;
               cursor:pointer;font-size:.8rem }
.scope-check:has(input:checked) { background:#eff6ff;border-color:#93c5fd;color:#1d4ed8 }
.scope-check input { accent-color:#2563eb }

.consent-status-banner {
  padding:1rem 1.25rem;border-radius:var(--radius);margin-bottom:1.25rem;
  display:flex;align-items:center;gap:.75rem;flex-wrap:wrap
}
.consent-status-banner.active  { background:#f0fdf4;border:1px solid #86efac }
.consent-status-banner.missing { background:#fef2f2;border:1px solid #fecaca }
.consent-status-banner.pending { background:#fffbeb;border:1px solid #fde68a }

.sig-preview { max-width:220px;border:1px solid var(--clr-border);border-radius:.375rem;
               background:#f8fafc;padding:.3rem }
</style>

<!-- Page header -->
<div style="margin-bottom:1rem">
  <div class="text-muted" style="font-size:.8rem;margin-bottom:.25rem">
    <a href="<?= APP_PATH ?>/public/patients.php?id=<?= $patientId ?>">← <?= e($patient['full_name']) ?>'s Profile</a>
  </div>
  <h2 style="font-size:1.1rem;font-weight:700">Consent Management</h2>
  <p class="text-muted"><?= e($patient['full_name']) ?> · <?= e($patient['email']) ?></p>
</div>

<!-- Consent status banner -->
<?php if ($active): ?>
<div class="consent-status-banner active">
  <span style="font-size:1.5rem">✅</span>
  <div>
    <div style="font-weight:700;font-size:.9rem;color:#065f46">Active Consent on File</div>
    <div style="font-size:.78rem;color:#047857">
      <?= htmlspecialchars(ConsentService::TYPES[$active['consent_type']] ?? $active['consent_type']) ?>
      · <?= htmlspecialchars(ConsentService::methodLabel($active['method'])) ?>
      · Signed <?= date('d M Y H:i', strtotime($active['signed_at'])) ?>
      <?= $active['valid_until'] ? '· Valid until ' . date('d M Y', strtotime($active['valid_until'])) : '· No expiry set' ?>
      · by <?= e($active['created_by_name'] ?? 'System') ?>
    </div>
  </div>
</div>
<?php else: ?>
<div class="consent-status-banner missing">
  <span style="font-size:1.5rem">🚫</span>
  <div>
    <div style="font-weight:700;font-size:.9rem;color:#dc2626">No Valid Consent on File</div>
    <div style="font-size:.78rem;color:#b91c1c">
      Patient authorization is required before accessing or processing medical records.
      Use the form below to request or upload a consent.
    </div>
  </div>
</div>
<?php endif; ?>

<!-- ══ Request new consent ══ -->
<div class="consent-card" style="margin-bottom:1.5rem">
  <div class="consent-card-header">
    <div style="font-weight:700">📝 Request / Record New Consent</div>
  </div>
  <div class="consent-card-body">

    <!-- Method tabs -->
    <div class="method-tabs">
      <button type="button" class="method-tab active" onclick="switchMethod('email',this)">📧 Send by Email</button>
      <button type="button" class="method-tab"        onclick="switchMethod('inapp',this)">🖥️ In-App (Patient Portal)</button>
      <button type="button" class="method-tab"        onclick="switchMethod('paper',this)">📄 Upload Paper / Scan</button>
    </div>

    <!-- Shared fields (scope + expiry + notes) rendered inside each panel -->

    <!-- EMAIL -->
    <div class="method-panel active" id="panel-email">
      <form method="POST" enctype="multipart/form-data">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="request_email">
        <?php include __DIR__ . '/../includes/_consent_shared_fields.php'; ?>
        <p style="font-size:.8rem;color:var(--clr-muted);margin-bottom:.75rem">
          A secure link will be sent to <strong><?= e($patient['email']) ?></strong>.
          The patient clicks the link, reads the form, signs electronically.
          No login required. Link expires in 7 days.
        </p>
        <button class="btn btn-primary">📧 Send Consent Email</button>
      </form>
    </div>

    <!-- IN-APP -->
    <div class="method-panel" id="panel-inapp">
      <form method="POST">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="request_inapp">
        <?php include __DIR__ . '/../includes/_consent_shared_fields.php'; ?>
        <p style="font-size:.8rem;color:var(--clr-muted);margin-bottom:.75rem">
          The patient will be prompted to sign the consent form the next time they log in to their portal.
        </p>
        <button class="btn btn-primary">🖥️ Create In-App Request</button>
      </form>
    </div>

    <!-- PAPER UPLOAD -->
    <div class="method-panel" id="panel-paper">
      <form method="POST" enctype="multipart/form-data">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="upload_paper">
        <?php include __DIR__ . '/../includes/_consent_shared_fields.php'; ?>

        <div class="form-field">
          <label>Upload Signed Document <span style="color:#ef4444">*</span></label>
          <input type="file" name="consent_file" accept=".pdf,.jpg,.jpeg,.png,.webp" required
                 id="paperFile" onchange="previewFile(this)">
          <div style="font-size:.72rem;color:var(--clr-muted);margin-top:.2rem">
            Accepted: PDF, JPEG, PNG, WebP · Max 20 MB
          </div>
        </div>
        <div id="filePreview" style="display:none;margin-bottom:.75rem">
          <img id="previewImg" style="max-height:160px;border:1px solid var(--clr-border);
               border-radius:.375rem;display:none">
          <div id="previewPdf" style="display:none;padding:.5rem .75rem;background:#f1f5f9;
               border-radius:.375rem;font-size:.82rem">📄 PDF selected</div>
        </div>
        <button class="btn btn-primary">📤 Upload Consent</button>
      </form>
    </div>

  </div>
</div>

<!-- ══ Consent history ══ -->
<div style="font-size:.9rem;font-weight:700;margin-bottom:.75rem">
  📋 Consent History (<?= count($consents) ?>)
</div>

<?php if (empty($consents)): ?>
  <div class="alert alert-info">No consent records for this patient yet.</div>
<?php else: foreach ($consents as $c):
  $cls = ConsentService::statusBadgeClass($c['status']);
?>
<div class="consent-card">
  <div class="consent-card-header">
    <div>
      <div style="display:flex;align-items:center;gap:.5rem;flex-wrap:wrap">
        <span class="ev-badge <?= $cls ?>"><?= ConsentService::statusLabel($c['status']) ?></span>
        <span style="font-weight:600;font-size:.875rem">
          <?= htmlspecialchars(ConsentService::TYPES[$c['consent_type']] ?? $c['consent_type']) ?>
        </span>
        <span style="font-size:.78rem;color:var(--clr-muted)">
          <?= ConsentService::methodLabel($c['method']) ?>
        </span>
      </div>
      <div style="font-size:.75rem;color:var(--clr-muted);margin-top:.25rem">
        Requested <?= date('d M Y H:i', strtotime($c['created_at'])) ?>
        by <?= e($c['created_by_name'] ?? 'System') ?>
        <?php if ($c['signed_at']): ?>
          · Signed <?= date('d M Y H:i', strtotime($c['signed_at'])) ?>
        <?php endif; ?>
        <?php if ($c['valid_until']): ?>
          · Valid until <?= date('d M Y', strtotime($c['valid_until'])) ?>
        <?php endif; ?>
      </div>
    </div>
    <div style="display:flex;gap:.4rem;flex-wrap:wrap">
      <?php if ($c['method'] === 'electronic_email' && $c['status'] === 'pending' && !empty($c['token'])): ?>
        <?php $link = APP_URL . '/public/patient_consent.php?token=' . $c['token'] ?>
        <button type="button" class="btn btn-sm btn-secondary"
                onclick="copyLink('<?= htmlspecialchars($link, ENT_QUOTES) ?>')">
          🔗 Copy Link
        </button>
      <?php endif; ?>
      <?php if ($c['method'] === 'electronic_app' && $c['status'] === 'pending'): ?>
        <a href="<?= APP_PATH ?>/public/patient_consent.php?id=<?= $c['id'] ?>"
           class="btn btn-sm btn-secondary" target="_blank">🔗 View Form</a>
      <?php endif; ?>
      <?php if ($c['document_path']): ?>
        <a href="<?= APP_PATH ?>/public/patients_consent.php?patient_id=<?= $patientId ?>&serve=<?= $c['id'] ?>"
           target="_blank" class="btn btn-sm btn-secondary">📄 View Document</a>
      <?php endif; ?>
      <?php if ($c['status'] === 'signed'): ?>
        <button type="button" class="btn btn-sm"
                style="background:#fef2f2;color:#dc2626;border-color:#fecaca"
                onclick="showRevoke(<?= $c['id'] ?>)">🚫 Revoke</button>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($c['patient_signature'] || $c['notes'] || $c['signed_ip']): ?>
  <div class="consent-card-body" style="display:flex;gap:1.25rem;flex-wrap:wrap">
    <?php if ($c['patient_signature'] && str_starts_with($c['patient_signature'],'data:image/')): ?>
      <div>
        <div class="text-muted" style="font-size:.72rem;margin-bottom:.25rem">SIGNATURE</div>
        <img src="<?= htmlspecialchars($c['patient_signature']) ?>" class="sig-preview">
      </div>
    <?php endif; ?>
    <div style="flex:1;min-width:200px">
      <?php if ($c['signed_ip']): ?>
        <div class="text-muted" style="font-size:.72rem">Signed IP</div>
        <div style="font-family:monospace;font-size:.8rem"><?= e($c['signed_ip']) ?></div>
      <?php endif; ?>
      <?php if ($c['notes']): ?>
        <div class="text-muted" style="font-size:.72rem;margin-top:.4rem">Notes</div>
        <div style="font-size:.82rem"><?= nl2br(e($c['notes'])) ?></div>
      <?php endif; ?>
      <?php if ($c['status']==='revoked' && $c['revoked_by_name']): ?>
        <div style="font-size:.78rem;color:#dc2626;margin-top:.35rem">
          Revoked by <?= e($c['revoked_by_name']) ?> on <?= date('d M Y', strtotime($c['revoked_at'])) ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
  <?php endif; ?>
</div>

<!-- Inline revoke form (hidden by default) -->
<div id="revoke-<?= $c['id'] ?>" style="display:none;background:#fef2f2;border:1px solid #fecaca;
     border-radius:var(--radius);padding:.85rem 1rem;margin-top:-.6rem;margin-bottom:.75rem">
  <form method="POST">
    <?= csrfField() ?>
    <input type="hidden" name="action"     value="revoke">
    <input type="hidden" name="consent_id" value="<?= $c['id'] ?>">
    <div style="font-size:.85rem;font-weight:600;color:#dc2626;margin-bottom:.5rem">
      Confirm Revocation
    </div>
    <div class="form-field">
      <label>Reason for Revocation</label>
      <input type="text" name="reason" placeholder="Patient request, duplicate, expired…">
    </div>
    <div style="display:flex;gap:.5rem">
      <button class="btn btn-sm" style="background:#dc2626;color:#fff;border-color:#dc2626">
        Confirm Revoke
      </button>
      <button type="button" class="btn btn-sm btn-secondary"
              onclick="hideRevoke(<?= $c['id'] ?>)">Cancel</button>
    </div>
  </form>
</div>

<?php endforeach; endif; ?>

<script>
/* ── Method tabs ── */
function switchMethod(id, btn) {
  document.querySelectorAll('.method-panel').forEach(p => p.classList.remove('active'));
  document.querySelectorAll('.method-tab').forEach(b  => b.classList.remove('active'));
  document.getElementById('panel-' + id).classList.add('active');
  btn.classList.add('active');
}

/* ── Revoke inline ── */
function showRevoke(id) { document.getElementById('revoke-' + id).style.display = 'block' }
function hideRevoke(id) { document.getElementById('revoke-' + id).style.display = 'none'  }

/* ── Copy link ── */
function copyLink(url) {
  navigator.clipboard.writeText(url).then(() => alert('Link copied to clipboard:\n\n' + url));
}

/* ── File preview ── */
function previewFile(input) {
  const preview = document.getElementById('filePreview');
  const img     = document.getElementById('previewImg');
  const pdf     = document.getElementById('previewPdf');
  if (!input.files[0]) { preview.style.display='none'; return; }
  preview.style.display = 'block';
  if (input.files[0].type === 'application/pdf') {
    img.style.display = 'none'; pdf.style.display = 'block';
    pdf.textContent = '📄 ' + input.files[0].name;
  } else {
    pdf.style.display = 'none'; img.style.display = 'block';
    img.src = URL.createObjectURL(input.files[0]);
  }
}
</script>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
