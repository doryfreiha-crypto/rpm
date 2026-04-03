<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
requireRole('admin');
$user = currentUser();

// ── Actions ───────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $act = $_POST['action'] ?? '';

    if ($act === 'new_request') {
        $pid   = (int)$_POST['patient_id'];
        $type  = $_POST['request_type'] ?? '';
        $notes = trim($_POST['notes'] ?? '');
        $allowed = ['export','erasure','rectification','restriction'];
        if ($pid && in_array($type, $allowed, true)) {
            ComplianceService::createRequest($pid, $type, (int)$user['id'], $notes);
            flash('success', 'Data request created.');
        }
        redirect('/public/admin/compliance.php');

    } elseif ($act === 'update_request') {
        $rid    = (int)$_POST['request_id'];
        $status = $_POST['status'] ?? '';
        $notes  = trim($_POST['notes'] ?? '');
        ComplianceService::updateRequestStatus($rid, $status, $notes);
        flash('success', 'Request status updated.');
        redirect('/public/admin/compliance.php');

    } elseif ($act === 'export_data') {
        $pid  = (int)$_POST['patient_id'];
        $data = ComplianceService::exportPatientData($pid);
        if ($data) {
            auditLog('gdpr_export', 'patients', $pid,
                ['by' => $user['id'], 'regulation' => 'GDPR Art.20']);
            // Mark any pending export requests as completed
            DB::execute(
                'UPDATE data_requests SET status="completed", completed_at=NOW()
                  WHERE patient_id=? AND request_type="export" AND status IN ("pending","in_progress")',
                [$pid]
            );
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="patient_data_' . $pid . '_' . date('Ymd') . '.json"');
            header('Cache-Control: no-store');
            echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            exit;
        }
        flash('error', 'Patient not found.');
        redirect('/public/admin/compliance.php');

    } elseif ($act === 'anonymise') {
        $pid = (int)$_POST['patient_id'];
        $confirm = trim($_POST['confirm_text'] ?? '');
        if ($confirm !== 'CONFIRM ERASURE') {
            flash('error', 'Please type the confirmation phrase exactly.');
            redirect('/public/admin/compliance.php');
        }
        if (ComplianceService::anonymisePatient($pid, (int)$user['id'])) {
            flash('success', 'Patient data anonymised (GDPR erasure completed).');
        } else {
            flash('error', 'Anonymisation failed. Check error log.');
        }
        redirect('/public/admin/compliance.php');

    } elseif ($act === 'unlock_user') {
        $uid = (int)$_POST['user_id'];
        AuthService::unlockAccount($uid);
        flash('success', 'Account unlocked.');
        redirect('/public/admin/compliance.php?tab=security');

    } elseif ($act === 'save_incident') {
        $incId   = (int)($_POST['incident_id'] ?? 0);
        $title   = trim($_POST['title']        ?? '');
        $type    = $_POST['incident_type']     ?? 'other';
        $severity= $_POST['severity']          ?? 'medium';
        $status  = $_POST['inc_status']        ?? 'open';
        $desc    = trim($_POST['description']  ?? '');
        $affected= trim($_POST['affected_patients'] ?? '');
        $estCount= (int)($_POST['estimated_count'] ?? 0) ?: null;
        $resNotes= trim($_POST['resolution_notes']  ?? '');
        $notified= ($_POST['notified_at'] ?? '') ?: null;

        $validTypes    = ['unauthorised_access','lost_device','phishing','data_breach','malware','insider_threat','other'];
        $validSeverity = ['low','medium','high','critical'];
        $validStatuses = ['open','investigating','resolved','reported_hhs','closed'];

        if (!$title) { flash('error', 'Incident title is required.'); redirect('/public/admin/compliance.php?tab=incidents'); }

        $type     = in_array($type, $validTypes, true)     ? $type     : 'other';
        $severity = in_array($severity, $validSeverity, true) ? $severity : 'medium';
        $status   = in_array($status, $validStatuses, true) ? $status   : 'open';

        // 60-day HHS notification deadline (HITECH §13402)
        $detectedAt = ($incId ? null : date('Y-m-d H:i:s'));
        $hhsDeadline = $detectedAt ? date('Y-m-d', strtotime($detectedAt . ' +60 days')) : null;

        if ($incId) {
            DB::execute(
                'UPDATE security_incidents SET incident_type=?, title=?, severity=?, status=?,
                  description=?, affected_patients=?, estimated_count=?, resolution_notes=?,
                  notified_at=? WHERE id=?',
                [$type, $title, $severity, $status, $desc ?: null, $affected ?: null,
                 $estCount, $resNotes ?: null, $notified, $incId]
            );
            auditLog('update_incident', 'security_incidents', $incId, ['title' => $title]);
            flash('success', 'Incident updated.');
        } else {
            $newId = (int)DB::insert(
                'INSERT INTO security_incidents
                   (incident_type, title, severity, status, description, affected_patients,
                    estimated_count, reported_by, hhs_deadline)
                 VALUES (?,?,?,?,?,?,?,?,?)',
                [$type, $title, $severity, $status, $desc ?: null, $affected ?: null,
                 $estCount, (int)$user['id'], $hhsDeadline]
            );
            auditLog('create_incident', 'security_incidents', $newId, ['title' => $title, 'type' => $type]);
            flash('success', 'Incident logged.');
        }
        redirect('/public/admin/compliance.php?tab=incidents');

    } elseif ($act === 'delete_incident') {
        $incId = (int)($_POST['incident_id'] ?? 0);
        if ($incId) {
            DB::execute('DELETE FROM security_incidents WHERE id = ?', [$incId]);
            auditLog('delete_incident', 'security_incidents', $incId);
            flash('success', 'Incident removed.');
        }
        redirect('/public/admin/compliance.php?tab=incidents');
    }
}

// ── Data ──────────────────────────────────────────────────────────────────
$tab = $_GET['tab'] ?? 'requests';
$validTabs = ['requests','export','security','consent','incidents'];
if (!in_array($tab, $validTabs, true)) $tab = 'requests';

$pendingRequests  = ComplianceService::listRequests('pending');
$allRequests      = ComplianceService::listRequests('', 50);
$consentSummary   = ComplianceService::getConsentSummary();
$securityEvents   = ComplianceService::getSecurityEvents(30);
$failedLogins     = ComplianceService::getFailedLogins(7);

// Locked accounts
$lockedUsers = DB::query(
    "SELECT id, full_name, email, role, failed_login_count, locked_until
       FROM users
      WHERE locked_until IS NOT NULL AND locked_until > NOW()
      ORDER BY locked_until DESC"
);

// Patients for dropdowns
$patients = DB::query(
    "SELECT u.id, u.full_name, u.email FROM users u WHERE u.role='patient' AND u.is_active=1 ORDER BY u.full_name"
);

// ── HIPAA Checklist ────────────────────────────────────────────────────────
function hipaaChecklistItem(string $label, bool $ok, string $detail, string $ref = ''): array {
    return ['label' => $label, 'ok' => $ok, 'detail' => $detail, 'ref' => $ref];
}

$baaPending  = BAAService::pendingOrExpiringCount(30);
$openIncCount = (int)(DB::queryOne("SELECT COUNT(*) n FROM security_incidents WHERE status IN ('open','investigating')", [])['n'] ?? 0);
$encEnabled  = class_exists('StorageCrypto');
$hasRetention= RetentionService::getRetentionDays() > 0;
$auditHashRows = (int)(DB::queryOne("SELECT COUNT(*) n FROM audit_log WHERE row_hash IS NOT NULL LIMIT 1", [])['n'] ?? 0);
$pwExpiry    = defined('PASSWORD_MAX_AGE_DAYS') && PASSWORD_MAX_AGE_DAYS > 0;
$samesite    = (ini_get('session.cookie_samesite') === 'Strict');

$hipaaChecklist = [
    hipaaChecklistItem('Encryption at rest (AES-256-GCM)', $encEnabled,
        $encEnabled ? 'StorageCrypto active for file storage' : 'StorageCrypto not loaded',
        'HIPAA §164.312(a)(2)(iv)'),
    hipaaChecklistItem('SSN field-level encryption', class_exists('PHICrypto'),
        class_exists('PHICrypto') ? 'PHICrypto active — SSN fields encrypted in DB' : 'PHICrypto not loaded',
        'HIPAA §164.312(a)(2)(iv)'),
    hipaaChecklistItem('Audit log enabled with row hashing', $auditHashRows > 0,
        $auditHashRows > 0 ? "Row hashes present ({$auditHashRows} rows)" : 'No hashed rows found — run migration',
        'HIPAA §164.312(b)'),
    hipaaChecklistItem('Password expiry enforcement', $pwExpiry,
        $pwExpiry ? 'Passwords expire after ' . PASSWORD_MAX_AGE_DAYS . ' days' : 'PASSWORD_MAX_AGE_DAYS not configured',
        'HIPAA §164.308(a)(5)(ii)(D)'),
    hipaaChecklistItem('Session cookie SameSite=Strict', $samesite,
        $samesite ? 'SameSite=Strict in effect' : 'SameSite cookie attribute not set to Strict',
        'HIPAA §164.312(c)'),
    hipaaChecklistItem('Business Associate Agreements', $baaPending === 0,
        $baaPending === 0 ? 'All BAAs signed and current' : "{$baaPending} BAA(s) pending signature or expiring within 30 days",
        'HIPAA §164.308(b)'),
    hipaaChecklistItem('Data retention policy configured', $hasRetention,
        $hasRetention ? RetentionService::getRetentionDays() . '-day retention policy active' : 'No retention policy set',
        'HIPAA §164.316'),
    hipaaChecklistItem('No open security incidents', $openIncCount === 0,
        $openIncCount === 0 ? 'No unresolved incidents' : "{$openIncCount} incident(s) open or under investigation",
        'HITECH §13402'),
];

// ── Security incidents ─────────────────────────────────────────────────────
$incidents = DB::query(
    'SELECT si.*, u.full_name AS reporter_name
       FROM security_incidents si
       LEFT JOIN users u ON u.id = si.reported_by
      ORDER BY si.detected_at DESC
      LIMIT 100',
    []
);
$openIncidents = array_filter($incidents, fn($r) => in_array($r['status'], ['open','investigating'], true));

$pageTitle  = 'Compliance Centre';
$activePage = 'compliance';
include __DIR__ . '/../../includes/layout_header.php';
?>

<style>
.comp-tabs { display:flex;gap:0;border-bottom:2px solid var(--clr-border);margin-bottom:1.5rem }
.comp-tab {
  padding:.55rem 1.1rem;font-size:.875rem;font-weight:600;
  color:var(--clr-muted);text-decoration:none;border-bottom:2px solid transparent;
  margin-bottom:-2px;
}
.comp-tab:hover { color:var(--clr-text) }
.comp-tab.active { color:var(--clr-primary);border-bottom-color:var(--clr-primary) }

.comp-card {
  background:var(--clr-surface);border:1px solid var(--clr-border);
  border-radius:var(--radius);padding:1.1rem 1.25rem;margin-bottom:1.25rem
}
.comp-card h3 { font-size:.9rem;font-weight:700;margin-bottom:.85rem;
                display:flex;align-items:center;gap:.4rem }

.req-table { width:100%;border-collapse:collapse;font-size:.83rem }
.req-table th { text-align:left;padding:.45rem .65rem;background:#f8fafc;
                font-size:.72rem;font-weight:700;text-transform:uppercase;
                letter-spacing:.04em;color:var(--clr-muted);
                border-bottom:1px solid var(--clr-border) }
.req-table td { padding:.5rem .65rem;border-bottom:1px solid var(--clr-border);vertical-align:middle }
.req-table tr:hover td { background:#f8fafc }

.ev-badge { display:inline-flex;align-items:center;padding:.12rem .5rem;border-radius:9999px;
            font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.04em }
.ev-badge.danger    { background:#fee2e2;color:#dc2626 }
.ev-badge.success   { background:#d1fae5;color:#059669 }
.ev-badge.info      { background:#dbeafe;color:#2563eb }
.ev-badge.warning   { background:#fef3c7;color:#d97706 }
.ev-badge.primary   { background:#ede9fe;color:#7c3aed }
.ev-badge.secondary { background:#f1f5f9;color:#64748b }

.stat-row { display:flex;gap:.75rem;flex-wrap:wrap;margin-bottom:1.25rem }
.stat-box {
  flex:1;min-width:130px;padding:.75rem 1rem;
  background:var(--clr-surface);border:1px solid var(--clr-border);
  border-radius:var(--radius);
}
.stat-box .val { font-size:1.6rem;font-weight:700;line-height:1 }
.stat-box .lbl { font-size:.72rem;color:var(--clr-muted);margin-top:.2rem }

.danger-zone {
  border:2px solid #fecaca;border-radius:var(--radius);
  padding:1.1rem 1.25rem;background:#fff5f5;
}
.danger-zone h3 { color:#dc2626;margin-bottom:.75rem }
</style>

<div style="margin-bottom:1rem;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.5rem">
  <div>
    <h2 style="font-size:1.1rem;font-weight:700">Compliance Centre</h2>
    <p class="text-muted">HIPAA · HITECH · GDPR</p>
  </div>
  <a href="<?= APP_PATH ?>/public/admin/audit_log.php" class="btn btn-sm btn-secondary">
    📋 Full Audit Log
  </a>
</div>

<!-- HIPAA Compliance Checklist (always visible) -->
<?php
$allGreen  = !in_array(false, array_column($hipaaChecklist, 'ok'), true);
$failCount = count(array_filter($hipaaChecklist, fn($i) => !$i['ok']));
?>
<div style="background:<?= $allGreen ? '#f0fdf4' : '#fffbeb' ?>;
            border:1px solid <?= $allGreen ? '#86efac' : '#fde68a' ?>;
            border-radius:var(--radius);padding:1rem 1.25rem;margin-bottom:1.25rem">
  <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.5rem;margin-bottom:.75rem">
    <div style="font-weight:700;font-size:.95rem;color:<?= $allGreen ? '#166534' : '#92400e' ?>">
      <?= $allGreen ? '✅ HIPAA / HITECH Compliance — All Controls Passing' : "⚠️ HIPAA / HITECH — {$failCount} Control(s) Need Attention" ?>
    </div>
    <span style="font-size:.73rem;color:var(--clr-muted)">
      <?= count(array_filter($hipaaChecklist, fn($i) => $i['ok'])) ?>/<?= count($hipaaChecklist) ?> passing
    </span>
  </div>
  <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:.45rem">
    <?php foreach ($hipaaChecklist as $item): ?>
    <div style="display:flex;align-items:flex-start;gap:.5rem;background:<?= $item['ok'] ? 'rgba(255,255,255,.6)' : '#fef2f2' ?>;
                border-radius:.375rem;padding:.4rem .65rem;border:1px solid <?= $item['ok'] ? 'rgba(134,239,172,.4)' : '#fecaca' ?>">
      <span style="font-size:1rem;margin-top:.05rem"><?= $item['ok'] ? '✅' : '❌' ?></span>
      <div>
        <div style="font-size:.8rem;font-weight:600;color:<?= $item['ok'] ? '#166534' : '#991b1b' ?>"><?= e($item['label']) ?></div>
        <div style="font-size:.72rem;color:var(--clr-muted)"><?= e($item['detail']) ?></div>
        <?php if ($item['ref']): ?>
          <div style="font-size:.68rem;color:#94a3b8"><?= e($item['ref']) ?></div>
        <?php endif; ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
</div>

<!-- Tabs -->
<div class="comp-tabs">
  <a href="?tab=requests" class="comp-tab <?= $tab==='requests'?'active':'' ?>">📬 Data Requests <?php if($pendingRequests): ?><span style="background:#ef4444;color:#fff;border-radius:9999px;padding:.05em .4em;font-size:.7rem;margin-left:.25rem"><?= count($pendingRequests) ?></span><?php endif; ?></a>
  <a href="?tab=export"   class="comp-tab <?= $tab==='export'  ?'active':'' ?>">📤 Export / Erasure</a>
  <a href="?tab=incidents" class="comp-tab <?= $tab==='incidents'?'active':'' ?>">🚨 Incidents
    <?php if($openIncidents): ?><span style="background:#ef4444;color:#fff;border-radius:9999px;padding:.05em .4em;font-size:.7rem;margin-left:.25rem"><?= count($openIncidents) ?></span><?php endif; ?>
  </a>
  <a href="?tab=security" class="comp-tab <?= $tab==='security'?'active':'' ?>">🔒 Security Events</a>
  <a href="?tab=consent"  class="comp-tab <?= $tab==='consent' ?'active':'' ?>">✅ Consent Log</a>
</div>


<?php /* ═══ DATA REQUESTS ═══ */ ?>
<?php if ($tab === 'requests'): ?>

<!-- New request form -->
<div class="comp-card">
  <h3>📬 New Data Subject Request</h3>
  <form method="POST">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="new_request">
    <div style="display:flex;gap:.75rem;flex-wrap:wrap;margin-bottom:.75rem">
      <div style="flex:2;min-width:200px">
        <label style="font-size:.78rem;font-weight:600;color:var(--clr-muted);display:block;margin-bottom:.2rem">Patient</label>
        <select name="patient_id" required style="width:100%;padding:.4rem .6rem;font-size:.85rem;border:1px solid var(--clr-border);border-radius:.375rem">
          <option value="">— Select patient —</option>
          <?php foreach ($patients as $p): ?>
            <option value="<?= $p['id'] ?>"><?= e($p['full_name']) ?> (<?= e($p['email']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div style="flex:1;min-width:160px">
        <label style="font-size:.78rem;font-weight:600;color:var(--clr-muted);display:block;margin-bottom:.2rem">Request Type</label>
        <select name="request_type" required style="width:100%;padding:.4rem .6rem;font-size:.85rem;border:1px solid var(--clr-border);border-radius:.375rem">
          <option value="">— Type —</option>
          <option value="export">📤 Data Export (Art.20)</option>
          <option value="erasure">🗑️ Erasure (Art.17)</option>
          <option value="rectification">✏️ Rectification (Art.16)</option>
          <option value="restriction">⛔ Restriction (Art.18)</option>
        </select>
      </div>
      <div style="flex:3;min-width:200px">
        <label style="font-size:.78rem;font-weight:600;color:var(--clr-muted);display:block;margin-bottom:.2rem">Notes</label>
        <input type="text" name="notes" placeholder="Optional — reason, reference number…"
               style="width:100%;padding:.4rem .6rem;font-size:.85rem;border:1px solid var(--clr-border);border-radius:.375rem">
      </div>
      <div style="align-self:flex-end">
        <button class="btn btn-sm btn-primary">Create Request</button>
      </div>
    </div>
  </form>
</div>

<!-- All requests table -->
<div style="background:var(--clr-surface);border:1px solid var(--clr-border);border-radius:var(--radius);overflow:hidden">
  <table class="req-table">
    <thead><tr>
      <th>#</th><th>Patient</th><th>Type</th><th>Status</th>
      <th>Requested</th><th>Notes</th><th>Actions</th>
    </tr></thead>
    <tbody>
    <?php if (empty($allRequests)): ?>
      <tr><td colspan="7" style="text-align:center;color:var(--clr-muted);padding:2rem">No requests yet.</td></tr>
    <?php else: foreach ($allRequests as $r):
      $sCls = match($r['status']) {
        'pending'     => 'warning', 'in_progress' => 'info',
        'completed'   => 'success', 'rejected'    => 'danger', default => 'secondary'
      };
    ?>
      <tr>
        <td class="text-muted"><?= $r['id'] ?></td>
        <td>
          <a href="<?= APP_PATH ?>/public/patients.php?id=<?= $r['patient_id'] ?>"
             style="font-weight:500"><?= e($r['patient_name']) ?></a>
          <div class="text-muted" style="font-size:.72rem"><?= e($r['patient_email']) ?></div>
        </td>
        <td><span class="ev-badge info"><?= ucfirst($r['request_type']) ?></span></td>
        <td><span class="ev-badge <?= $sCls ?>"><?= ucfirst(str_replace('_',' ',$r['status'])) ?></span></td>
        <td style="font-size:.75rem;color:var(--clr-muted);white-space:nowrap">
          <?= date('d M Y', strtotime($r['created_at'])) ?>
          <?php if ($r['requested_by_name']): ?>
            <br>by <?= e($r['requested_by_name']) ?>
          <?php endif; ?>
        </td>
        <td style="font-size:.75rem;max-width:180px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
          <?= e($r['notes'] ?? '—') ?>
        </td>
        <td>
          <form method="POST" style="display:flex;gap:.3rem;align-items:center">
            <?= csrfField() ?>
            <input type="hidden" name="action"     value="update_request">
            <input type="hidden" name="request_id" value="<?= $r['id'] ?>">
            <select name="status" style="font-size:.75rem;padding:.25rem .4rem;border:1px solid var(--clr-border);border-radius:.3rem">
              <option value="pending"     <?= $r['status']==='pending'     ?'selected':'' ?>>Pending</option>
              <option value="in_progress" <?= $r['status']==='in_progress' ?'selected':'' ?>>In Progress</option>
              <option value="completed"   <?= $r['status']==='completed'   ?'selected':'' ?>>Completed</option>
              <option value="rejected"    <?= $r['status']==='rejected'    ?'selected':'' ?>>Rejected</option>
            </select>
            <button class="btn btn-sm btn-secondary" style="padding:.25rem .5rem">✓</button>
          </form>
        </td>
      </tr>
    <?php endforeach; endif; ?>
    </tbody>
  </table>
</div>


<?php /* ═══ EXPORT / ERASURE ═══ */ ?>
<?php elseif ($tab === 'export'): ?>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:1.25rem;align-items:start">

  <!-- Data Export -->
  <div class="comp-card">
    <h3>📤 Data Export <span style="font-size:.72rem;font-weight:400;color:var(--clr-muted)">GDPR Art.20 / HIPAA §164.524</span></h3>
    <p style="font-size:.82rem;color:var(--clr-muted);margin-bottom:.85rem">
      Generate a complete JSON export of all data held for a patient, suitable for
      portability requests or handing to the patient's representative.
    </p>
    <form method="POST">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="export_data">
      <label style="font-size:.78rem;font-weight:600;color:var(--clr-muted);display:block;margin-bottom:.3rem">Patient</label>
      <select name="patient_id" required
              style="width:100%;padding:.45rem .65rem;font-size:.875rem;border:1px solid var(--clr-border);border-radius:.375rem;margin-bottom:.75rem">
        <option value="">— Select patient —</option>
        <?php foreach ($patients as $p): ?>
          <option value="<?= $p['id'] ?>"><?= e($p['full_name']) ?> (<?= e($p['email']) ?>)</option>
        <?php endforeach; ?>
      </select>
      <button class="btn btn-primary" style="width:100%">⬇️ Download Patient Data (JSON)</button>
    </form>
  </div>

  <!-- Erasure / Anonymisation -->
  <div class="danger-zone">
    <h3>🗑️ Right to Erasure <span style="font-size:.72rem;font-weight:400;color:#dc2626">GDPR Art.17</span></h3>
    <p style="font-size:.82rem;color:#7f1d1d;margin-bottom:.85rem">
      <strong>Irreversible.</strong> This will anonymise all personal identifiers for the selected patient.
      Clinical data is retained to comply with HIPAA 6-year retention requirements. Messages will
      be redacted. The account will be deactivated.
    </p>
    <form method="POST" onsubmit="return confirm('This cannot be undone. Are you absolutely sure?')">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="anonymise">
      <label style="font-size:.78rem;font-weight:600;color:#dc2626;display:block;margin-bottom:.3rem">Patient</label>
      <select name="patient_id" required
              style="width:100%;padding:.45rem .65rem;font-size:.875rem;border:1px solid #fecaca;border-radius:.375rem;margin-bottom:.65rem;background:#fff5f5">
        <option value="">— Select patient —</option>
        <?php foreach ($patients as $p): ?>
          <option value="<?= $p['id'] ?>"><?= e($p['full_name']) ?> (<?= e($p['email']) ?>)</option>
        <?php endforeach; ?>
      </select>
      <label style="font-size:.78rem;font-weight:600;color:#dc2626;display:block;margin-bottom:.3rem">
        Type <code>CONFIRM ERASURE</code> to proceed
      </label>
      <input type="text" name="confirm_text" required pattern="CONFIRM ERASURE"
             placeholder="CONFIRM ERASURE"
             style="width:100%;padding:.45rem .65rem;font-size:.875rem;border:1px solid #fecaca;border-radius:.375rem;background:#fff5f5;margin-bottom:.75rem">
      <button class="btn" style="width:100%;background:#dc2626;color:#fff;border-color:#dc2626">
        🗑️ Anonymise Patient
      </button>
    </form>
  </div>

</div>


<?php /* ═══ SECURITY EVENTS ═══ */ ?>
<?php elseif ($tab === 'security'): ?>

<!-- Stats -->
<div class="stat-row">
  <?php
  $statMap = [];
  foreach ($securityEvents as $se) $statMap[$se['action']] = ($statMap[$se['action']] ?? 0) + $se['cnt'];
  $statItems = [
    ['label' => 'Successful Logins (30d)',    'key' => 'login',                  'colour' => '#22c55e'],
    ['label' => 'Failed Logins (30d)',        'key' => 'login_failure',           'colour' => '#ef4444'],
    ['label' => 'Lockouts (30d)',             'key' => 'login_lockout',           'colour' => '#f59e0b'],
    ['label' => 'PHI Access Events (30d)',    'key' => 'phi_access',              'colour' => '#3b82f6'],
    ['label' => 'Session Timeouts (30d)',     'key' => 'session_timeout',         'colour' => '#8b5cf6'],
  ];
  foreach ($statItems as $si): ?>
  <div class="stat-box">
    <div class="val" style="color:<?= $si['colour'] ?>"><?= number_format($statMap[$si['key']] ?? 0) ?></div>
    <div class="lbl"><?= $si['label'] ?></div>
  </div>
  <?php endforeach; ?>
</div>

<?php if ($lockedUsers): ?>
<div class="comp-card" style="border-color:#fecaca">
  <h3 style="color:#dc2626">🔒 Currently Locked Accounts</h3>
  <table class="req-table">
    <thead><tr><th>User</th><th>Role</th><th>Failed Attempts</th><th>Locked Until</th><th>Action</th></tr></thead>
    <tbody>
    <?php foreach ($lockedUsers as $lu): ?>
      <tr>
        <td><strong><?= e($lu['full_name']) ?></strong><br><span class="text-muted" style="font-size:.72rem"><?= e($lu['email']) ?></span></td>
        <td><?= ucfirst($lu['role']) ?></td>
        <td style="text-align:center"><?= $lu['failed_login_count'] ?></td>
        <td style="font-size:.78rem"><?= date('d M Y H:i', strtotime($lu['locked_until'])) ?></td>
        <td>
          <form method="POST" style="display:inline">
            <?= csrfField() ?>
            <input type="hidden" name="action"  value="unlock_user">
            <input type="hidden" name="user_id" value="<?= $lu['id'] ?>">
            <button class="btn btn-sm btn-secondary">🔓 Unlock</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>

<!-- Failed login attempts -->
<div class="comp-card">
  <h3>❌ Top Failed Login Sources (Last 7 days)</h3>
  <?php if (empty($failedLogins)): ?>
    <p class="text-muted" style="font-size:.85rem">No failed attempts recorded.</p>
  <?php else: ?>
  <table class="req-table">
    <thead><tr><th>Email / Identifier</th><th>IP Address</th><th>Attempts</th><th>Last Seen</th></tr></thead>
    <tbody>
    <?php foreach ($failedLogins as $fl): ?>
      <tr>
        <td><?= e($fl['identifier']) ?></td>
        <td style="font-family:monospace;font-size:.78rem"><?= e($fl['ip_address']) ?></td>
        <td style="text-align:center">
          <span class="ev-badge <?= $fl['attempts'] >= 5 ? 'danger' : 'warning' ?>"><?= $fl['attempts'] ?></span>
        </td>
        <td style="font-size:.75rem;color:var(--clr-muted)"><?= date('d M Y H:i', strtotime($fl['last_attempt'])) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>


<?php /* ═══ CONSENT LOG ═══ */ ?>
<?php elseif ($tab === 'consent'): ?>

<div class="comp-card">
  <h3>✅ Consent Summary <span style="font-size:.72rem;font-weight:400;color:var(--clr-muted)">GDPR Art.7</span></h3>
  <table class="req-table">
    <thead><tr><th>Consent Type</th><th>Total Records</th><th>Accepted</th><th>Last Recorded</th></tr></thead>
    <tbody>
    <?php foreach ($consentSummary as $cs): ?>
      <tr>
        <td><strong><?= e(ucwords(str_replace('_',' ',$cs['consent_type']))) ?></strong></td>
        <td><?= $cs['total'] ?></td>
        <td>
          <span class="ev-badge success"><?= $cs['accepted'] ?></span>
          <?php if ($cs['total'] > $cs['accepted']): ?>
            <span class="ev-badge danger"><?= $cs['total'] - $cs['accepted'] ?> declined</span>
          <?php endif; ?>
        </td>
        <td style="font-size:.78rem;color:var(--clr-muted)"><?= date('d M Y H:i', strtotime($cs['latest'])) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (empty($consentSummary)): ?>
      <tr><td colspan="4" style="text-align:center;color:var(--clr-muted);padding:1.5rem">No consent records yet.</td></tr>
    <?php endif; ?>
    </tbody>
  </table>
</div>

<div class="comp-card">
  <h3>📜 Individual Consent Records</h3>
  <?php
  $recentConsents = DB::query(
    "SELECT uc.*, u.full_name, u.email, u.role
       FROM user_consents uc
       JOIN users u ON u.id = uc.user_id
      ORDER BY uc.created_at DESC LIMIT 100"
  ); ?>
  <table class="req-table">
    <thead><tr><th>User</th><th>Role</th><th>Consent Type</th><th>Status</th><th>IP</th><th>Recorded</th></tr></thead>
    <tbody>
    <?php foreach ($recentConsents as $c): ?>
      <tr>
        <td>
          <div style="font-weight:500"><?= e($c['full_name']) ?></div>
          <div class="text-muted" style="font-size:.72rem"><?= e($c['email']) ?></div>
        </td>
        <td><?= ucfirst($c['role']) ?></td>
        <td><?= e(ucwords(str_replace('_',' ',$c['consent_type']))) ?></td>
        <td>
          <span class="ev-badge <?= $c['consented'] ? 'success' : 'danger' ?>">
            <?= $c['consented'] ? '✓ Accepted' : '✗ Declined' ?>
          </span>
        </td>
        <td style="font-size:.72rem;font-family:monospace"><?= e($c['ip_address'] ?? '—') ?></td>
        <td style="font-size:.75rem;color:var(--clr-muted);white-space:nowrap">
          <?= date('d M Y H:i', strtotime($c['created_at'])) ?>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (empty($recentConsents)): ?>
      <tr><td colspan="6" style="text-align:center;color:var(--clr-muted);padding:1.5rem">No records.</td></tr>
    <?php endif; ?>
    </tbody>
  </table>
</div>

<?php /* ═══ SECURITY INCIDENTS ═══ */ ?>
<?php elseif ($tab === 'incidents'): ?>

<!-- Log new / edit incident form -->
<?php
$editInc = null;
if (isset($_GET['edit_inc'])) $editInc = DB::queryOne('SELECT * FROM security_incidents WHERE id=?', [(int)$_GET['edit_inc']]);
?>

<div class="comp-card">
  <h3>🚨 <?= $editInc ? 'Edit Incident' : 'Log New Security Incident' ?></h3>
  <p style="font-size:.82rem;color:var(--clr-muted);margin-bottom:.85rem">
    Under HITECH §13402, breaches affecting 500+ individuals must be reported to HHS within 60 days of discovery.
    All incidents must be documented regardless of size.
  </p>
  <form method="POST" style="display:grid;grid-template-columns:1fr 1fr;gap:.75rem">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="save_incident">
    <?php if ($editInc): ?>
      <input type="hidden" name="incident_id" value="<?= $editInc['id'] ?>">
    <?php endif; ?>

    <div style="grid-column:1/-1">
      <label style="font-size:.78rem;font-weight:600;display:block;margin-bottom:.25rem">Incident Title *</label>
      <input type="text" name="title" required value="<?= e($editInc['title'] ?? '') ?>"
             placeholder="Brief descriptive title" style="width:100%">
    </div>
    <div>
      <label style="font-size:.78rem;font-weight:600;display:block;margin-bottom:.25rem">Incident Type</label>
      <select name="incident_type" style="width:100%">
        <?php foreach(['unauthorised_access'=>'Unauthorised Access','lost_device'=>'Lost Device',
                       'phishing'=>'Phishing','data_breach'=>'Data Breach','malware'=>'Malware',
                       'insider_threat'=>'Insider Threat','other'=>'Other'] as $v=>$l): ?>
          <option value="<?= $v ?>" <?= ($editInc['incident_type'] ?? 'other') === $v ? 'selected' : '' ?>><?= $l ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label style="font-size:.78rem;font-weight:600;display:block;margin-bottom:.25rem">Severity</label>
      <select name="severity" style="width:100%">
        <?php foreach(['low'=>'Low','medium'=>'Medium','high'=>'High','critical'=>'Critical'] as $v=>$l): ?>
          <option value="<?= $v ?>" <?= ($editInc['severity'] ?? 'medium') === $v ? 'selected' : '' ?>><?= $l ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label style="font-size:.78rem;font-weight:600;display:block;margin-bottom:.25rem">Status</label>
      <select name="inc_status" style="width:100%">
        <?php foreach(['open'=>'Open','investigating'=>'Investigating','resolved'=>'Resolved',
                       'reported_hhs'=>'Reported to HHS','closed'=>'Closed'] as $v=>$l): ?>
          <option value="<?= $v ?>" <?= ($editInc['status'] ?? 'open') === $v ? 'selected' : '' ?>><?= $l ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label style="font-size:.78rem;font-weight:600;display:block;margin-bottom:.25rem">Estimated Individuals Affected</label>
      <input type="number" name="estimated_count" min="0" value="<?= $editInc['estimated_count'] ?? '' ?>" style="width:100%">
    </div>
    <div style="grid-column:1/-1">
      <label style="font-size:.78rem;font-weight:600;display:block;margin-bottom:.25rem">Description</label>
      <textarea name="description" rows="3" style="width:100%"><?= e($editInc['description'] ?? '') ?></textarea>
    </div>
    <div style="grid-column:1/-1">
      <label style="font-size:.78rem;font-weight:600;display:block;margin-bottom:.25rem">Affected Patients / Data</label>
      <input type="text" name="affected_patients" value="<?= e($editInc['affected_patients'] ?? '') ?>"
             placeholder="IDs, categories, or description of affected data" style="width:100%">
    </div>
    <div>
      <label style="font-size:.78rem;font-weight:600;display:block;margin-bottom:.25rem">Resolution Notes</label>
      <textarea name="resolution_notes" rows="2" style="width:100%"><?= e($editInc['resolution_notes'] ?? '') ?></textarea>
    </div>
    <div>
      <label style="font-size:.78rem;font-weight:600;display:block;margin-bottom:.25rem">Date Notified (HHS/Individuals)</label>
      <input type="datetime-local" name="notified_at"
             value="<?= $editInc['notified_at'] ? date('Y-m-d\TH:i', strtotime($editInc['notified_at'])) : '' ?>"
             style="width:100%">
    </div>

    <div style="grid-column:1/-1;display:flex;gap:.5rem">
      <button type="submit" class="btn btn-primary">💾 <?= $editInc ? 'Update Incident' : 'Log Incident' ?></button>
      <a href="?tab=incidents" class="btn btn-secondary">Cancel</a>
    </div>
  </form>
</div>

<!-- Incidents list -->
<div class="comp-card" style="padding:0;overflow:hidden">
  <?php if (empty($incidents)): ?>
    <p class="text-muted" style="padding:1.25rem;font-size:.85rem">No security incidents recorded.</p>
  <?php else: ?>
  <table class="req-table" style="width:100%;border-collapse:collapse">
    <thead>
      <tr style="background:#f8fafc">
        <th style="padding:.55rem .85rem">Date</th>
        <th style="padding:.55rem .85rem">Title / Type</th>
        <th style="padding:.55rem .85rem">Severity</th>
        <th style="padding:.55rem .85rem">Affected</th>
        <th style="padding:.55rem .85rem">HHS Deadline</th>
        <th style="padding:.55rem .85rem">Status</th>
        <th style="padding:.55rem .85rem;text-align:right">Actions</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($incidents as $inc):
      $sevColour = ['low'=>'#64748b','medium'=>'#d97706','high'=>'#dc2626','critical'=>'#7c3aed'];
      $stColour  = ['open'=>'#dc2626','investigating'=>'#d97706','resolved'=>'#059669','reported_hhs'=>'#2563eb','closed'=>'#64748b'];
      $sc = $sevColour[$inc['severity']] ?? '#64748b';
      $st = $stColour[$inc['status']] ?? '#64748b';
      $pastDeadline = !empty($inc['hhs_deadline']) && strtotime($inc['hhs_deadline']) < time()
                   && !in_array($inc['status'], ['reported_hhs','closed'], true);
    ?>
    <tr style="border-bottom:1px solid var(--clr-border)">
      <td style="padding:.55rem .85rem;font-size:.78rem;white-space:nowrap">
        <?= date('d M Y', strtotime($inc['detected_at'])) ?>
      </td>
      <td style="padding:.55rem .85rem">
        <div style="font-weight:600;font-size:.85rem"><?= e($inc['title']) ?></div>
        <div style="font-size:.72rem;color:var(--clr-muted)"><?= str_replace('_',' ',ucfirst($inc['incident_type'])) ?></div>
      </td>
      <td style="padding:.55rem .85rem">
        <span style="color:<?= $sc ?>;font-weight:700;font-size:.8rem"><?= ucfirst($inc['severity']) ?></span>
      </td>
      <td style="padding:.55rem .85rem;font-size:.8rem">
        <?= $inc['estimated_count'] ? number_format($inc['estimated_count']) . ' individuals' : '<span class="text-muted">—</span>' ?>
      </td>
      <td style="padding:.55rem .85rem;font-size:.8rem">
        <?php if ($inc['hhs_deadline']): ?>
          <span style="color:<?= $pastDeadline ? '#dc2626' : 'inherit' ?>;font-weight:<?= $pastDeadline ? '700' : '400' ?>">
            <?= date('d M Y', strtotime($inc['hhs_deadline'])) ?>
            <?= $pastDeadline ? ' ⚠️ OVERDUE' : '' ?>
          </span>
        <?php else: ?><span class="text-muted">—</span><?php endif; ?>
      </td>
      <td style="padding:.55rem .85rem">
        <span style="color:<?= $st ?>;font-weight:700;font-size:.78rem"><?= str_replace('_',' ',ucwords($inc['status'])) ?></span>
      </td>
      <td style="padding:.55rem .85rem;text-align:right">
        <div style="display:flex;gap:.35rem;justify-content:flex-end">
          <a href="?tab=incidents&edit_inc=<?= $inc['id'] ?>" class="btn btn-sm btn-secondary">✏️</a>
          <form method="POST" style="margin:0" onsubmit="return confirm('Delete this incident?')">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="delete_incident">
            <input type="hidden" name="incident_id" value="<?= $inc['id'] ?>">
            <button class="btn btn-sm btn-secondary" style="color:#dc2626">🗑</button>
          </form>
        </div>
      </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>

<?php endif; ?>

<?php include __DIR__ . '/../../includes/layout_footer.php'; ?>
