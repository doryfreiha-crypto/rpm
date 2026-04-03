<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireLogin();
requireRole('doctor', 'admin');
$user = currentUser();

$patientId = (int)($_GET['patient'] ?? 0);
if (!$patientId) {
    flash('error', 'No patient specified.');
    redirect('/public/patients.php');
}

// Authorization
if ($user['role'] === 'doctor') {
    $ok = DB::queryOne(
        'SELECT 1 FROM patient_profiles WHERE user_id = ? AND assigned_doctor = ?',
        [$patientId, $user['id']]
    );
    if (!$ok) { flash('error', 'Access denied.'); redirect('/public/patients.php'); }
}

$patient = DB::queryOne(
    'SELECT id, full_name FROM users WHERE id = ? AND role = "patient"',
    [$patientId]
);
if (!$patient) { flash('error', 'Patient not found.'); redirect('/public/patients.php'); }

// ── POST: log a manual event ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['log_event'])) {
    verifyCsrf();
    $evType = $_POST['event_type'] ?? '';

    $allowed = ['provider_notification','clinical_intervention','transfer_ed',
                'hospital_admission','readmission'];
    if (!in_array($evType, $allowed, true)) {
        flash('error', 'Invalid event type.');
        redirect('/public/event_log.php?patient=' . $patientId);
    }

    // Normalise datetime-local value → MySQL datetime
    $rawTs = trim($_POST['event_timestamp'] ?? '');
    $ts    = $rawTs ? date('Y-m-d H:i:s', strtotime($rawTs)) : date('Y-m-d H:i:s');

    $data = ['event_timestamp' => $ts, 'notes' => trim($_POST['notes'] ?? '')];

    switch ($evType) {
        case 'provider_notification':
            $notified = trim($_POST['notified_person'] ?? '');
            $method   = trim($_POST['notif_method']    ?? '');
            $methods  = EventLogService::notificationMethods();
            $methodLabel = $methods[$method] ?? $method;
            $data['notification_sent_at']        = $ts;
            $data['provider_notification_notes'] =
                ($notified ? "Notified: {$notified}" : '')
                . ($methodLabel ? " · Method: {$methodLabel}" : '');
            break;

        case 'clinical_intervention':
            $data['intervention_type']    = trim($_POST['intervention_type']    ?? '');
            $data['intervention_details'] = trim($_POST['intervention_details'] ?? '');
            break;

        case 'transfer_ed':
            $data['transfer_ed']          = 1;
            $data['disposition_outcome']  = trim($_POST['disposition_outcome']  ?? '');
            $data['outcome_notes']        = trim($_POST['outcome_notes']        ?? '');
            break;

        case 'hospital_admission':
            $data['hospital_admission']  = 1;
            $data['outcome_notes']       = trim($_POST['outcome_notes'] ?? '');
            break;

        case 'readmission':
            $data['hospital_admission']   = 1;
            $data['readmission_30_day']   = !empty($_POST['within_30_days']) ? 1 : 0;
            $data['outcome_notes']        = trim($_POST['outcome_notes'] ?? '');
            break;
    }

    EventLogService::logManualEvent($patientId, (int)$user['id'], $evType, $data);
    flash('success', EventLogService::eventLabel($evType) . ' documented.');
    redirect('/public/event_log.php?patient=' . $patientId);
}

// ── Fetch data ────────────────────────────────────────────────────────────

// 1. All alerts for the patient
$rawAlerts = DB::query(
    'SELECT a.*, u.full_name AS ack_by_name
       FROM alerts a
       LEFT JOIN users u ON u.id = a.acknowledged_by
      WHERE a.patient_id = ?
      ORDER BY a.created_at DESC',
    [$patientId]
);

// 2. All clinical events (including alert_acknowledged for standalone display)
$rawClinicalEvents = DB::query(
    'SELECT ce.*, u.full_name AS created_by_name, u.role AS created_by_role
       FROM clinical_events ce
       LEFT JOIN users u ON u.id = ce.created_by
      WHERE ce.patient_id = ?
      ORDER BY ce.event_timestamp DESC',
    [$patientId]
);

// 3. Build ack map (alert_id → event) for inline rendering on alert cards
$ackMap = [];
foreach ($rawClinicalEvents as $ev) {
    if ($ev['event_type'] === 'alert_acknowledged' && !empty($ev['alert_id'])) {
        $ackMap[(int)$ev['alert_id']] = $ev;
    }
}

// 4. Build unified sorted timeline
$timeline = [];
foreach ($rawAlerts as $a) {
    $timeline[] = [
        'kind'      => 'alert',
        'ts'        => strtotime($a['created_at']),
        'alert'     => $a,
        'ack_event' => $ackMap[(int)$a['id']] ?? null,
    ];
}
foreach ($rawClinicalEvents as $ev) {
    $timeline[] = [
        'kind'  => 'event',
        'ts'    => strtotime($ev['event_timestamp']),
        'event' => $ev,
    ];
}
usort($timeline, fn($a, $b) => $b['ts'] - $a['ts']);

// Display helpers
$ackResponses    = EventLogService::ackResponses();
$interventTypes  = EventLogService::interventionTypes();
$notifMethods    = EventLogService::notificationMethods();

// Stats
$totalAlerts   = count($rawAlerts);
$unackedAlerts = count(array_filter($rawAlerts, fn($a) => !$a['is_read']));

$pageTitle  = 'Event Log – ' . $patient['full_name'];
$activePage = 'patients';
include __DIR__ . '/../includes/layout_header.php';
?>

<style>
/* ── Timeline ────────────────────────────────────────────────── */
.tl { position:relative; padding-left:2.25rem }
.tl::before {
  content:''; position:absolute; left:.65rem; top:0; bottom:0;
  width:2px; background:var(--clr-border);
}
.tl-item { position:relative; margin-bottom:1.1rem }
.tl-dot {
  position:absolute; left:-1.6rem; top:.35rem;
  width:.9rem; height:.9rem; border-radius:50%;
  border:2px solid #fff; flex-shrink:0;
  background:var(--clr-muted); box-shadow:0 0 0 2px var(--clr-border);
}
.tl-dot.danger  { background:#ef4444; box-shadow:0 0 0 2px #fecaca }
.tl-dot.success { background:#22c55e; box-shadow:0 0 0 2px #bbf7d0 }
.tl-dot.info    { background:#3b82f6; box-shadow:0 0 0 2px #bfdbfe }
.tl-dot.warning { background:#f59e0b; box-shadow:0 0 0 2px #fde68a }
.tl-dot.primary { background:#8b5cf6; box-shadow:0 0 0 2px #ddd6fe }
.tl-dot.dark    { background:#1e293b; box-shadow:0 0 0 2px #94a3b8 }
.tl-dot.secondary{ background:#64748b; box-shadow:0 0 0 2px #cbd5e1 }

.tl-card {
  background:var(--clr-surface); border:1px solid var(--clr-border);
  border-radius:var(--radius); overflow:hidden;
}
.tl-card.alert-critical { border-left:4px solid #ef4444 }
.tl-card.alert-warning  { border-left:4px solid #f59e0b }
.tl-card.alert-info     { border-left:4px solid #3b82f6 }
.tl-card-body { padding:.85rem 1rem }

/* ── Acknowledgment section inside alert card ── */
.ack-section {
  border-top:1px solid var(--clr-border);
  padding:.7rem 1rem;
}
.ack-section.acked   { background:#f0fdf4 }
.ack-section.pending { background:#fffbeb; animation:pulse-amber 2.5s infinite }
@keyframes pulse-amber { 0%,100%{background:#fffbeb} 50%{background:#fef3c7} }
.ack-section-title {
  font-size:.75rem; font-weight:700; text-transform:uppercase;
  letter-spacing:.05em; margin-bottom:.35rem;
}
.ack-section.acked   .ack-section-title { color:#065f46 }
.ack-section.pending .ack-section-title { color:#92400e }

/* ── Badges ── */
.ev-badge {
  display:inline-flex; align-items:center; gap:.2rem; padding:.15rem .55rem;
  border-radius:9999px; font-size:.7rem; font-weight:700;
  text-transform:uppercase; letter-spacing:.04em; white-space:nowrap;
}
.ev-badge.danger    { background:#fee2e2; color:#dc2626 }
.ev-badge.success   { background:#d1fae5; color:#059669 }
.ev-badge.info      { background:#dbeafe; color:#2563eb }
.ev-badge.warning   { background:#fef3c7; color:#d97706 }
.ev-badge.primary   { background:#ede9fe; color:#7c3aed }
.ev-badge.dark      { background:#1e293b; color:#e2e8f0 }
.ev-badge.secondary { background:#f1f5f9; color:#64748b }

/* ── Card header / meta ── */
.tl-header {
  display:flex; align-items:center; gap:.5rem;
  flex-wrap:wrap; margin-bottom:.4rem;
}
.tl-ts { font-size:.75rem; color:var(--clr-muted); margin-left:auto; white-space:nowrap }
.meta-row {
  display:flex; gap:1rem; flex-wrap:wrap;
  font-size:.78rem; color:var(--clr-muted); margin-bottom:.25rem;
}
.meta-row span { display:flex; align-items:center; gap:.25rem }
.tl-key {
  font-size:.72rem; font-weight:700; text-transform:uppercase;
  letter-spacing:.04em; color:var(--clr-muted); margin-top:.4rem; display:block;
}
.note-box {
  margin-top:.4rem; padding:.5rem .75rem;
  background:#f8fafc; border-left:3px solid var(--clr-border);
  border-radius:0 .375rem .375rem 0;
  font-size:.82rem; white-space:pre-wrap; line-height:1.5;
}
.ack-section.acked .note-box { background:#fff }

/* ── "Document Event" panel ── */
.doc-panel {
  background:var(--clr-surface); border:1px solid var(--clr-border);
  border-radius:var(--radius); overflow:hidden;
  margin-bottom:1.5rem; display:none;
}
.doc-panel.open { display:block }
.doc-panel-header {
  padding:.75rem 1rem; background:#f8fafc;
  border-bottom:1px solid var(--clr-border);
  font-weight:700; font-size:.9rem;
}
.doc-panel-body { padding:1rem 1.25rem }
.field-group { display:none }
.field-group.active { display:block }
.doc-panel label { font-size:.8rem; font-weight:600; color:var(--clr-muted); display:block; margin-bottom:.2rem }
.doc-panel input,
.doc-panel select,
.doc-panel textarea {
  width:100%; font-size:.875rem; padding:.45rem .65rem;
  border:1px solid var(--clr-border); border-radius:.375rem;
  background:#fff; color:var(--clr-text); margin-bottom:.75rem;
}
.doc-panel textarea { min-height:80px; resize:vertical }
.doc-panel .form-row { display:flex; gap:.75rem; flex-wrap:wrap }
.doc-panel .form-col { flex:1; min-width:200px }
.doc-panel input[type=checkbox] { width:auto; margin-bottom:0 }

/* ── Filter / stats ── */
.stat-chips { display:flex; gap:.5rem; flex-wrap:wrap; margin-bottom:1.1rem }
.stat-chip {
  padding:.25rem .75rem; border-radius:9999px; font-size:.78rem;
  font-weight:600; border:1px solid var(--clr-border); background:var(--clr-surface);
}
.filter-bar { display:flex; gap:.5rem; flex-wrap:wrap; align-items:center; margin-bottom:1.25rem }
.filter-bar select {
  padding:.35rem .65rem; font-size:.82rem;
  border:1px solid var(--clr-border); border-radius:.375rem;
}

/* ── Ack event link chip ── */
.ref-chip {
  display:inline-flex; align-items:center; gap:.3rem;
  font-size:.72rem; color:var(--clr-muted); margin-top:.3rem;
}
</style>

<!-- Page header -->
<div class="flex items-center gap-4 mb-4" style="justify-content:space-between;flex-wrap:wrap">
  <div>
    <div class="text-muted" style="font-size:.8rem;margin-bottom:.15rem">
      <a href="<?= APP_PATH ?>/public/patients.php?id=<?= $patientId ?>">← Back to Patient Profile</a>
    </div>
    <h2 style="font-size:1.1rem;font-weight:700">Clinical Event Log</h2>
    <p class="text-muted"><?= e($patient['full_name']) ?></p>
  </div>
  <div style="display:flex;gap:.5rem;align-items:center">
    <a href="<?= APP_PATH ?>/public/alerts.php?patient=<?= $patientId ?>"
       class="btn btn-sm btn-secondary">🔔 Alerts</a>
    <button type="button" onclick="toggleDocPanel()"
            id="docPanelBtn" class="btn btn-sm btn-primary">📝 Document Event</button>
  </div>
</div>

<!-- ══ Document Event Panel ══════════════════════════════════════════════ -->
<div class="doc-panel" id="docPanel">
  <div class="doc-panel-header">📝 Document a Clinical Event</div>
  <div class="doc-panel-body">
    <form method="POST" id="docForm">
      <?= csrfField() ?>
      <input type="hidden" name="log_event" value="1">

      <div class="form-row" style="margin-bottom:.25rem">
        <div class="form-col">
          <label>Event Type <span style="color:#ef4444">*</span></label>
          <select name="event_type" id="evTypeSelect" onchange="switchFields()" required>
            <option value="">— Select type —</option>
            <option value="provider_notification">📞 Provider Notification</option>
            <option value="clinical_intervention">💊 Clinical Intervention</option>
            <option value="transfer_ed">🚑 Transfer / ED Presentation</option>
            <option value="hospital_admission">🏥 Hospital Admission</option>
            <option value="readmission">🔄 Readmission</option>
          </select>
        </div>
        <div class="form-col">
          <label>Date &amp; Time of Event</label>
          <input type="datetime-local" name="event_timestamp"
                 value="<?= date('Y-m-d\TH:i') ?>" required>
        </div>
      </div>

      <!-- Provider Notification fields -->
      <div class="field-group" id="fg-provider_notification">
        <div class="form-row">
          <div class="form-col">
            <label>Provider Notified (name / role)</label>
            <input type="text" name="notified_person" placeholder="e.g. Dr. Dupont – Cardiologist">
          </div>
          <div class="form-col">
            <label>Method</label>
            <select name="notif_method">
              <option value="">— Select —</option>
              <?php foreach ($notifMethods as $v => $l): ?>
                <option value="<?= $v ?>"><?= $l ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <label>Notes / Response Received</label>
        <textarea name="notes" placeholder="Summary of communication and any agreed actions…"></textarea>
      </div>

      <!-- Clinical Intervention fields -->
      <div class="field-group" id="fg-clinical_intervention">
        <div class="form-row">
          <div class="form-col">
            <label>Intervention Type</label>
            <select name="intervention_type">
              <option value="">— Select —</option>
              <?php foreach ($interventTypes as $v => $l): ?>
                <option value="<?= $v ?>"><?= $l ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <label>Details</label>
        <textarea name="intervention_details"
                  placeholder="Specific drug/dose, procedure name, imaging modality, consult specialty…"></textarea>
        <label>Additional Notes</label>
        <textarea name="notes" placeholder="Patient response, outcome, follow-up plan…"></textarea>
      </div>

      <!-- Transfer / ED fields -->
      <div class="field-group" id="fg-transfer_ed">
        <div class="form-row">
          <div class="form-col">
            <label>Destination</label>
            <input type="text" name="disposition_outcome"
                   placeholder="e.g. City Hospital – Emergency Department">
          </div>
        </div>
        <label>Reason / Clinical Indication</label>
        <textarea name="outcome_notes" placeholder="Reason for transfer, clinical findings at time of transfer…"></textarea>
        <label>Additional Notes</label>
        <textarea name="notes" placeholder="Handover summary, transport method, escort…"></textarea>
      </div>

      <!-- Hospital Admission fields -->
      <div class="field-group" id="fg-hospital_admission">
        <div class="form-row">
          <div class="form-col">
            <label>Admitting Facility</label>
            <input type="text" name="outcome_notes" placeholder="e.g. City General Hospital">
          </div>
        </div>
        <label>Reason for Admission</label>
        <textarea name="notes" placeholder="Primary diagnosis, clinical condition at admission…"></textarea>
      </div>

      <!-- Readmission fields -->
      <div class="field-group" id="fg-readmission">
        <div class="form-row">
          <div class="form-col">
            <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer">
              <input type="checkbox" name="within_30_days" value="1">
              30-day readmission
            </label>
          </div>
          <div class="form-col">
            <label>Admitting Facility</label>
            <input type="text" name="outcome_notes" placeholder="e.g. City General Hospital">
          </div>
        </div>
        <label>Reason / Circumstances</label>
        <textarea name="notes" placeholder="Reason for readmission, prior discharge date, changes in condition…"></textarea>
      </div>

      <div style="display:flex;gap:.5rem;justify-content:flex-end;margin-top:.5rem">
        <button type="button" onclick="toggleDocPanel()" class="btn btn-sm btn-secondary">Cancel</button>
        <button type="submit" class="btn btn-sm btn-primary">✅ Save Event</button>
      </div>
    </form>
  </div>
</div>

<!-- Stats chips -->
<?php
$otherEvCount = count(array_filter($rawClinicalEvents, fn($e) => $e['event_type'] !== 'alert_acknowledged'));
$ackEvCount   = count(array_filter($rawClinicalEvents, fn($e) => $e['event_type'] === 'alert_acknowledged'));
?>
<div class="stat-chips">
  <div class="stat-chip">📋 <?= count($timeline) ?> total entries</div>
  <?php if ($unackedAlerts): ?>
  <div class="stat-chip" style="border-color:#fecaca;color:#dc2626">
    🚨 <?= $unackedAlerts ?> unacknowledged alert<?= $unackedAlerts != 1 ? 's' : '' ?>
  </div>
  <?php endif; ?>
  <?php if ($ackEvCount): ?>
  <div class="stat-chip" style="border-color:#bbf7d0;color:#059669">
    ✅ <?= $ackEvCount ?> acknowledgment<?= $ackEvCount != 1 ? 's' : '' ?>
  </div>
  <?php endif; ?>
  <?php if ($otherEvCount): ?>
  <div class="stat-chip" style="border-color:#bfdbfe;color:#2563eb">
    📊 <?= $otherEvCount ?> other event<?= $otherEvCount != 1 ? 's' : '' ?>
  </div>
  <?php endif; ?>
</div>

<!-- Filter bar -->
<?php if (!empty($timeline)): ?>
<div class="filter-bar">
  <span style="font-size:.82rem;color:var(--clr-muted)">Show:</span>
  <select id="typeFilter" onchange="filterTimeline()">
    <option value="">All entries</option>
    <optgroup label="Alerts">
      <option value="alert_all">Alerts + Acknowledgments</option>
      <option value="alert_unacked">Pending Alerts Only</option>
      <option value="alert_acked">Acknowledged Alerts</option>
    </optgroup>
    <optgroup label="Documented Events">
      <?php
      $evTypes = array_unique(array_column($rawClinicalEvents, 'event_type'));
      foreach ($evTypes as $t): ?>
        <option value="ev_<?= $t ?>"><?= EventLogService::eventIcon($t) ?> <?= EventLogService::eventLabel($t) ?></option>
      <?php endforeach; ?>
    </optgroup>
  </select>
</div>
<?php endif; ?>

<!-- ══ Timeline ════════════════════════════════════════════════════════════ -->
<?php if (empty($timeline)): ?>
  <div class="alert alert-info">No events recorded for this patient yet.</div>
<?php else: ?>
<div class="tl" id="eventTimeline">

<?php foreach ($timeline as $entry):

  /* ════ ALERT ENTRY ════ */
  if ($entry['kind'] === 'alert'):
    $a      = $entry['alert'];
    $ackEv  = $entry['ack_event'];
    $aType  = $a['type'] ?? 'warning';
    $isAcked = (bool)$a['is_read'];
    $dotCls  = $isAcked ? 'success' : 'danger';
?>
  <div class="tl-item"
       data-kind="alert"
       data-acked="<?= $isAcked ? '1':'0' ?>">
    <div class="tl-dot <?= $dotCls ?>"></div>
    <div class="tl-card alert-<?= e($aType) ?>">

      <!-- Alert body -->
      <div class="tl-card-body">
        <div class="tl-header">
          <span class="ev-badge danger">🚨 Alert Generated</span>
          <span class="ev-badge <?= $aType==='critical'?'danger':($aType==='warning'?'warning':'info') ?>">
            <?= ucfirst($aType) ?>
          </span>
          <span class="tl-ts">🕐 <?= date('d M Y H:i', strtotime($a['created_at'])) ?></span>
        </div>
        <div style="font-size:.9rem;font-weight:600;margin-bottom:.25rem"><?= e($a['message']) ?></div>
        <div class="meta-row">
          <span>Metric: <strong><?= e($a['metric']) ?></strong></span>
          <span>Value: <strong><?= e($a['value']) ?></strong></span>
          <span>Threshold: <strong><?= e($a['threshold']) ?></strong></span>
        </div>
      </div>

      <!-- Acknowledgment section -->
      <?php if ($isAcked): ?>
      <div class="ack-section acked">
        <div class="ack-section-title">✅ Acknowledgment</div>
        <div class="meta-row">
          <span>🕐 <?= date('d M Y H:i', strtotime($a['acknowledged_at'])) ?></span>
          <?php if (!empty($a['ack_by_name'])): ?>
            <span>👤 <?= e($a['ack_by_name']) ?></span>
          <?php endif; ?>
          <?php if (!empty($a['ack_response'])): ?>
            <span>⚡ <?= e($ackResponses[$a['ack_response']] ?? ucwords(str_replace('_',' ',$a['ack_response']))) ?></span>
          <?php endif; ?>
        </div>
        <?php if (!empty($a['ack_notes'])): ?>
          <div class="note-box"><?= nl2br(e($a['ack_notes'])) ?></div>
        <?php endif; ?>
        <?php if ($ackEv): ?>
          <div class="ref-chip">📋 Event log ref #<?= (int)$ackEv['id'] ?></div>
        <?php endif; ?>
      </div>
      <?php else: ?>
      <div class="ack-section pending">
        <div class="ack-section-title">⏳ Awaiting Acknowledgment</div>
        <div style="font-size:.8rem;color:#92400e">
          This alert has not been acknowledged yet. &nbsp;
          <a href="<?= APP_PATH ?>/public/alerts.php?patient=<?= $patientId ?>"
             style="color:#d97706;font-weight:600">Document &amp; Acknowledge →</a>
        </div>
      </div>
      <?php endif; ?>

    </div>
  </div>

<?php
  /* ════ CLINICAL EVENT (all types including alert_acknowledged) ════ */
  else:
    $ev    = $entry['event'];
    $type  = $ev['event_type'];
    $cls   = EventLogService::eventBadgeClass($type);
    $icon  = EventLogService::eventIcon($type);
    $label = EventLogService::eventLabel($type);
    $ts    = date('d M Y H:i', strtotime($ev['event_timestamp']));
    $byName = $ev['created_by_name'] ?? 'System';
    $byRole = $ev['created_by_role'] ?? '';
    // For alert_acknowledged, the entry is also related to an alert
    $isAckEntry = ($type === 'alert_acknowledged');
?>
  <div class="tl-item"
       data-kind="event"
       data-etype="<?= $type ?>"
       <?= $isAckEntry ? 'data-alertid="'.((int)$ev['alert_id']).'"' : '' ?>>
    <div class="tl-dot <?= $cls ?>"></div>
    <div class="tl-card" style="border-left:3px solid var(--clr-border)">
      <div class="tl-card-body">

        <div class="tl-header">
          <span class="ev-badge <?= $cls ?>"><?= $icon ?> <?= $label ?></span>
          <?php if ($isAckEntry && !empty($ev['alert_tier'])): ?>
            <?php $tc = $ev['alert_tier'] >= 3 ? 'danger' : ($ev['alert_tier'] == 2 ? 'warning' : 'info') ?>
            <span class="ev-badge <?= $tc ?>">Tier <?= (int)$ev['alert_tier'] ?></span>
          <?php endif; ?>
          <span class="tl-ts">🕐 <?= $ts ?></span>
        </div>

        <?php /* ── alert_acknowledged ── */ ?>
        <?php if ($isAckEntry): ?>
          <?php if (!empty($ev['alert_reason'])): ?>
            <div style="font-size:.85rem;font-weight:500;margin-bottom:.2rem">
              Alert: <?= e($ev['alert_reason']) ?>
              <?php if (!empty($ev['alert_condition'])): ?>
                <span style="color:var(--clr-muted)">(<?= e($ev['alert_condition']) ?>)</span>
              <?php endif; ?>
            </div>
          <?php endif; ?>
          <div class="meta-row">
            <?php if (!empty($ev['intervention_type'])): ?>
              <span>⚡ <?= e($ackResponses[$ev['intervention_type']] ?? ucwords(str_replace('_',' ',$ev['intervention_type']))) ?></span>
            <?php endif; ?>
          </div>
          <?php if (!empty($ev['provider_response_notes'])): ?>
            <div class="note-box"><?= nl2br(e($ev['provider_response_notes'])) ?></div>
          <?php endif; ?>
          <?php if (!empty($ev['alert_id'])): ?>
            <div class="ref-chip">🔗 Linked to Alert #<?= (int)$ev['alert_id'] ?></div>
          <?php endif; ?>

        <?php /* ── provider_notification ── */ ?>
        <?php elseif ($type === 'provider_notification'): ?>
          <?php if (!empty($ev['provider_notification_notes'])): ?>
            <div style="font-size:.875rem;font-weight:500;margin-bottom:.2rem">
              <?= e($ev['provider_notification_notes']) ?>
            </div>
          <?php endif; ?>
          <?php if (!empty($ev['notes'])): ?>
            <div class="note-box"><?= nl2br(e($ev['notes'])) ?></div>
          <?php endif; ?>

        <?php /* ── clinical_intervention ── */ ?>
        <?php elseif ($type === 'clinical_intervention'): ?>
          <?php if (!empty($ev['intervention_type'])): ?>
            <div class="meta-row">
              <span>💊 <?= e($interventTypes[$ev['intervention_type']] ?? ucwords(str_replace('_',' ',$ev['intervention_type']))) ?></span>
            </div>
          <?php endif; ?>
          <?php if (!empty($ev['intervention_details'])): ?>
            <div class="note-box"><?= nl2br(e($ev['intervention_details'])) ?></div>
          <?php endif; ?>
          <?php if (!empty($ev['notes'])): ?>
            <span class="tl-key">Additional Notes</span>
            <div class="note-box" style="margin-top:.2rem"><?= nl2br(e($ev['notes'])) ?></div>
          <?php endif; ?>

        <?php /* ── transfer_ed ── */ ?>
        <?php elseif ($type === 'transfer_ed'): ?>
          <?php if (!empty($ev['disposition_outcome'])): ?>
            <div class="meta-row"><span>📍 <?= e($ev['disposition_outcome']) ?></span></div>
          <?php endif; ?>
          <?php if (!empty($ev['outcome_notes'])): ?>
            <span class="tl-key">Reason / Indication</span>
            <div class="note-box" style="margin-top:.2rem"><?= nl2br(e($ev['outcome_notes'])) ?></div>
          <?php endif; ?>
          <?php if (!empty($ev['notes'])): ?>
            <span class="tl-key">Notes</span>
            <div class="note-box" style="margin-top:.2rem"><?= nl2br(e($ev['notes'])) ?></div>
          <?php endif; ?>

        <?php /* ── hospital_admission / readmission ── */ ?>
        <?php elseif ($type === 'hospital_admission' || $type === 'readmission'): ?>
          <div class="meta-row">
            <?php if (!empty($ev['readmission_30_day'])): ?>
              <span class="ev-badge warning">⚠️ 30-day readmission</span>
            <?php endif; ?>
            <?php if (!empty($ev['outcome_notes'])): ?>
              <span>🏥 <?= e($ev['outcome_notes']) ?></span>
            <?php endif; ?>
          </div>
          <?php if (!empty($ev['notes'])): ?>
            <div class="note-box"><?= nl2br(e($ev['notes'])) ?></div>
          <?php endif; ?>

        <?php /* ── vital_entry ── */ ?>
        <?php elseif ($type === 'vital_entry'): ?>
          <?php $vp = array_filter([
            'Heart Rate'   => $ev['heart_rate']   ? $ev['heart_rate'].' bpm'        : null,
            'BP'           => ($ev['systolic_bp'] && $ev['diastolic_bp']) ? $ev['systolic_bp'].'/'.$ev['diastolic_bp'].' mmHg' : null,
            'SpO₂'         => $ev['spo2']          ? $ev['spo2'].'%'               : null,
            'Temp'         => $ev['temperature']   ? $ev['temperature'].'°C'        : null,
            'Glucose'      => $ev['blood_glucose'] ? $ev['blood_glucose'].' mg/dL'  : null,
            'Weight'       => $ev['weight_kg']     ? $ev['weight_kg'].' kg'         : null,
          ]); ?>
          <?php if ($vp): ?>
          <div style="display:flex;gap:1rem;flex-wrap:wrap;margin-top:.2rem">
            <?php foreach ($vp as $k => $v): ?>
              <div style="text-align:center;min-width:60px">
                <div style="font-size:.72rem;color:var(--clr-muted)"><?= $k ?></div>
                <div style="font-size:.88rem;font-weight:600"><?= $v ?></div>
              </div>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
          <?php if (!empty($ev['baseline_changes'])): ?>
            <div class="note-box"><?= nl2br(e($ev['baseline_changes'])) ?></div>
          <?php endif; ?>

        <?php /* ── generic fallback ── */ ?>
        <?php else: ?>
          <?php if (!empty($ev['notes'])): ?>
            <div class="note-box"><?= nl2br(e($ev['notes'])) ?></div>
          <?php endif; ?>
          <?php if (!empty($ev['outcome_notes'])): ?>
            <span class="tl-key">Outcome</span>
            <div class="note-box" style="margin-top:.2rem"><?= nl2br(e($ev['outcome_notes'])) ?></div>
          <?php endif; ?>
        <?php endif; ?>

        <div style="margin-top:.5rem;font-size:.75rem;color:var(--clr-muted)">
          Logged by <?= e($byName) ?><?= $byRole ? ' ('.ucfirst($byRole).')' : '' ?>
        </div>

      </div><!-- /.tl-card-body -->
    </div><!-- /.tl-card -->
  </div><!-- /.tl-item -->

<?php endif; endforeach; ?>
</div><!-- /.tl -->
<?php endif; ?>

<script>
/* ── Document-event panel toggle ── */
function toggleDocPanel() {
  const panel = document.getElementById('docPanel');
  const btn   = document.getElementById('docPanelBtn');
  const open  = panel.classList.toggle('open');
  btn.textContent = open ? '✕ Cancel' : '📝 Document Event';
  if (open) panel.scrollIntoView({ behavior:'smooth', block:'nearest' });
}

/* ── Conditional field groups ── */
function switchFields() {
  const type = document.getElementById('evTypeSelect').value;
  document.querySelectorAll('.field-group').forEach(el => {
    el.classList.toggle('active', el.id === 'fg-' + type);
  });
}

/* ── Timeline filter ── */
function filterTimeline() {
  const val = document.getElementById('typeFilter').value;
  document.querySelectorAll('#eventTimeline .tl-item').forEach(el => {
    const kind  = el.dataset.kind;   // 'alert' or 'event'
    const acked = el.dataset.acked;  // '0'|'1' (alerts)
    const etype = el.dataset.etype;  // event_type (events)

    let show = true;
    if (!val) {
      show = true;
    } else if (val === 'alert_all') {
      show = kind === 'alert' || etype === 'alert_acknowledged';
    } else if (val === 'alert_unacked') {
      show = kind === 'alert' && acked === '0';
    } else if (val === 'alert_acked') {
      show = (kind === 'alert' && acked === '1') || etype === 'alert_acknowledged';
    } else if (val.startsWith('ev_')) {
      show = kind === 'event' && etype === val.slice(3);
    }
    el.style.display = show ? '' : 'none';
  });
}
</script>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
