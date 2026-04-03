<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireLogin();
$user = currentUser();

$redirectBack = '/public/alerts.php' . (isset($_GET['patient']) && (int)$_GET['patient'] ? '?patient=' . (int)$_GET['patient'] : '');

// ── POST: acknowledge single alert ───────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acknowledge'])) {
    verifyCsrf();
    $alertId  = (int)$_POST['alert_id'];
    $notes    = trim($_POST['ack_notes']    ?? '');
    $response = trim($_POST['ack_response'] ?? '');

    AlertService::acknowledge($alertId, (int)$user['id'], $notes, $response);
    flash('success', 'Alert acknowledged and documented.');
    redirect($redirectBack);
}

// ── POST: acknowledge multiple alerts (batch) ────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acknowledge_batch'])) {
    verifyCsrf();
    $rawIds   = $_POST['alert_ids'] ?? [];
    $ids      = array_values(array_unique(array_filter(array_map('intval', (array)$rawIds))));
    $notes    = trim($_POST['ack_notes']    ?? '');
    $response = trim($_POST['ack_response'] ?? '');

    if (empty($ids)) {
        flash('error', 'No alerts selected.');
    } else {
        $count = AlertService::acknowledgeMany($ids, (int)$user['id'], $notes, $response);
        flash('success', $count . ' alert' . ($count !== 1 ? 's' : '') . ' acknowledged and documented.');
    }
    redirect($redirectBack);
}

// ── Auto-escalate overdue alerts ─────────────────────────────────────────
if ($user['role'] !== 'patient') {
    AlertService::escalateOverdue();
}

// ── Fetch alerts ──────────────────────────────────────────────────────────
$filterPatient = (int)($_GET['patient'] ?? 0);
if ($user['role'] === 'patient') {
    $alerts = AlertService::forPatient((int)$user['id']);
} else {
    $alerts = AlertService::forDoctor((int)$user['id']);
    if ($filterPatient) {
        $alerts = array_filter($alerts, fn($a) => (int)$a['patient_id'] === $filterPatient);
    }
}
$alerts = array_values($alerts);

// ── Group unread alerts by vital_id ──────────────────────────────────────
// Only unread alerts that share a vital_id are eligible for batch grouping.
$vitalGroups  = [];   // vital_id => [alerts...]
$standalone   = [];   // alerts rendered individually (read, or no vital_id)
$pendingCount = 0;

foreach ($alerts as $a) {
    if (!$a['is_read']) $pendingCount++;
    if (!$a['is_read'] && !empty($a['vital_id'])) {
        $vitalGroups[$a['vital_id']][] = $a;
    } else {
        $standalone[] = $a;
    }
}

// A vital group with only 1 alert needs no special grouping
foreach ($vitalGroups as $vid => $grp) {
    if (count($grp) === 1) {
        $standalone[] = $grp[0];
        unset($vitalGroups[$vid]);
    }
}

// Patient name for context heading
$contextPatient = null;
if ($filterPatient && $user['role'] !== 'patient') {
    $contextPatient = DB::queryOne('SELECT full_name FROM users WHERE id = ?', [$filterPatient]);
}

$ackResponses = EventLogService::ackResponses();
$totalAlerts  = count($alerts);
$readCount    = $totalAlerts - $pendingCount;

$pageTitle  = 'Alerts';
$activePage = 'alerts';
include __DIR__ . '/../includes/layout_header.php';
?>

<style>
/* ── alert cards ───────────────────────────────────────────── */
.ack-panel {
  display:none;
  background:#f8fafc;
  border-top:1px solid var(--clr-border);
  padding:1rem 1.25rem;
  gap:.75rem;
  flex-direction:column;
  border-radius:0 0 var(--radius) var(--radius);
}
.ack-panel.open { display:flex; }
.ack-panel label { font-size:.8rem;font-weight:600;color:var(--clr-muted);margin-bottom:.2rem;display:block }
.ack-panel select,
.ack-panel textarea {
  width:100%;font-size:.875rem;padding:.45rem .65rem;
  border:1px solid var(--clr-border);border-radius:.375rem;
  background:#fff;color:var(--clr-text);resize:vertical;
}
.ack-panel textarea { min-height:80px }
.ack-panel .ack-row { display:flex;gap:.75rem;flex-wrap:wrap }
.ack-panel .ack-col { flex:1;min-width:180px }
.ack-meta {
  font-size:.78rem;color:var(--clr-muted);
  display:flex;gap:1rem;flex-wrap:wrap;margin-top:.35rem;
}
.ack-meta span { display:flex;align-items:center;gap:.3rem }

.badge-type { display:inline-flex;align-items:center;padding:.15rem .55rem;border-radius:9999px;font-size:.72rem;font-weight:700;text-transform:uppercase;letter-spacing:.04em }
.badge-type.critical { background:#fee2e2;color:#dc2626 }
.badge-type.warning  { background:#fef3c7;color:#d97706 }
.badge-type.info     { background:#dbeafe;color:#2563eb }
.badge-acked { display:inline-flex;align-items:center;gap:.3rem;padding:.15rem .6rem;border-radius:9999px;font-size:.75rem;font-weight:600;background:#d1fae5;color:#059669 }

/* ── vital group wrapper ─────────────────────────────────────── */
.vital-group {
  border:2px solid #fde68a;
  border-radius:calc(var(--radius) + 2px);
  overflow:hidden;
  margin-bottom:.625rem;
}
.vital-group-header {
  background:#fffbeb;
  padding:.65rem 1rem;
  display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.5rem;
  border-bottom:1px solid #fde68a;
}
.vital-group-header .group-meta {
  font-size:.8rem;color:#92400e;display:flex;align-items:center;gap:.65rem;flex-wrap:wrap;
}
.vital-group-header .group-meta strong { font-size:.85rem }
.vital-group .alert-card { border-radius:0;border:none;border-bottom:1px solid #fde68a }
.vital-group .alert-card:last-child { border-bottom:none }

/* ── checkbox ────────────────────────────────────────────────── */
.alert-checkbox {
  width:17px;height:17px;cursor:pointer;accent-color:#0ea5e9;flex-shrink:0;
}

/* ── floating bulk bar ───────────────────────────────────────── */
#bulk-bar {
  position:fixed;bottom:-80px;left:0;right:0;z-index:500;
  background:#0f172a;color:#fff;
  padding:.75rem 1.5rem;
  display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.5rem;
  box-shadow:0 -4px 24px rgba(0,0,0,.25);
  transition:bottom .25s ease;
}
#bulk-bar.visible { bottom:0 }
#bulk-bar .bulk-label { font-size:.9rem;font-weight:600 }
#bulk-bar .bulk-btns  { display:flex;gap:.5rem }

/* ── batch modal ─────────────────────────────────────────────── */
#batch-modal {
  display:none;position:fixed;inset:0;z-index:600;
  background:rgba(0,0,0,.45);align-items:center;justify-content:center;
}
#batch-modal.open { display:flex }
.batch-modal-card {
  background:#fff;border-radius:.75rem;padding:1.75rem 2rem;
  max-width:480px;width:90%;box-shadow:0 20px 60px rgba(0,0,0,.25);
}
.batch-modal-card h3 { font-size:1rem;font-weight:700;margin-bottom:1rem }
</style>

<!-- ── Page header ── -->
<div class="flex items-center gap-4 mb-4" style="justify-content:space-between;flex-wrap:wrap">
  <div>
    <?php if ($contextPatient): ?>
      <div class="text-muted" style="font-size:.8rem;margin-bottom:.15rem">
        <a href="<?= APP_PATH ?>/public/patients.php?id=<?= $filterPatient ?>">← Back to Patient Profile</a>
      </div>
    <?php endif; ?>
    <h2 style="font-size:1.1rem;font-weight:700">
      Alert Log<?php if ($contextPatient): ?> — <?= e($contextPatient['full_name']) ?><?php endif; ?>
    </h2>
    <p class="text-muted">
      <?= $totalAlerts ?> total · <?= $pendingCount ?> pending · <?= $readCount ?> resolved
    </p>
  </div>

  <div style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:center">
    <?php if ($filterPatient && $user['role'] !== 'patient'): ?>
      <a href="<?= APP_PATH ?>/public/event_log.php?patient=<?= $filterPatient ?>" class="btn btn-sm btn-secondary">
        📋 Event Log
      </a>
    <?php endif; ?>
    <?php if ($user['role'] !== 'patient' && $pendingCount > 0): ?>
      <button type="button" class="btn btn-sm btn-secondary" onclick="selectAll()">
        ☑️ Select All Pending
      </button>
    <?php endif; ?>
    <?php if ($user['role'] !== 'patient'): ?>
    <form method="GET" class="flex gap-2" style="align-items:center">
      <input type="number" name="patient" placeholder="Filter by Patient ID"
             value="<?= $filterPatient ?: '' ?>" style="width:180px">
      <button type="submit" class="btn btn-sm btn-secondary">Filter</button>
      <?php if ($filterPatient): ?>
        <a href="<?= APP_PATH ?>/public/alerts.php" class="btn btn-sm btn-secondary">Clear</a>
      <?php endif; ?>
    </form>
    <?php endif; ?>
  </div>
</div>

<!-- ── Alert list ─────────────────────────────────────────────────────── -->
<div id="alert-list" style="display:flex;flex-direction:column;gap:.625rem">
<?php if ($totalAlerts === 0): ?>
  <div class="alert alert-success">✅ No alerts found.</div>

<?php else: ?>

  <?php
  // Helper closure to render one alert card
  $renderCard = function(array $a, bool $inGroup = false) use ($user, $ackResponses): void {
      $type   = $a['type'] ?? 'warning';
      $tier   = (int)($a['tier'] ?? 2);
      $border = $tier === 3 ? '#ef4444' : ($tier === 2 ? '#f59e0b' : '#3b82f6');
      $ackId  = 'ack-' . $a['id'];

      // SLA countdown
      $slaStr = '';
      if (!$a['is_read'] && !empty($a['response_due_at'])) {
          $dueTs  = strtotime($a['response_due_at']);
          $diff   = $dueTs - time();
          if ($diff < 0) {
              $slaStr = '<span style="color:#dc2626;font-weight:700">⏰ OVERDUE by ' . gmdate(abs($diff) >= 3600 ? 'G\h i\m' : 'i\m', abs($diff)) . '</span>';
          } else {
              $slaColor = $diff < 1800 ? '#dc2626' : ($diff < 7200 ? '#d97706' : '#059669');
              $slaStr   = '<span style="color:' . $slaColor . '">⏳ Due in ' . (abs($diff) >= 3600 ? floor($diff/3600) . 'h ' . gmdate('i', $diff) . 'm' : gmdate('i', $diff) . 'm') . '</span>';
          }
      }

      // Escalation indicator
      $escalatedStr = '';
      if (!empty($a['escalated_at'])) {
          $escalatedStr = '<span style="background:#fce7f3;color:#9d174d;font-size:.65rem;font-weight:800;padding:.1rem .4rem;border-radius:9999px;letter-spacing:.04em">⬆ ESCALATED</span>';
      }
  ?>
  <div class="alert-card"
       style="background:var(--clr-surface);<?= $inGroup ? '' : 'border:1px solid var(--clr-border);border-radius:var(--radius);overflow:hidden;' ?>
              border-left:4px solid <?= $border ?>;<?= $a['is_read'] ? 'opacity:.75' : '' ?>">

    <div style="padding:1rem 1.25rem;display:flex;justify-content:space-between;align-items:flex-start;gap:1rem;flex-wrap:wrap">

      <!-- Checkbox (unread alerts only, providers only) -->
      <?php if (!$a['is_read'] && $user['role'] !== 'patient'): ?>
      <label style="display:flex;align-items:flex-start;padding-top:.1rem">
        <input type="checkbox"
               class="alert-checkbox pending-cb"
               data-id="<?= $a['id'] ?>"
               onchange="onCheckChange()">
      </label>
      <?php endif; ?>

      <div style="flex:1;min-width:200px">
        <div style="display:flex;align-items:center;gap:.5rem;margin-bottom:.3rem;flex-wrap:wrap">
          <span class="badge-type <?= e($type) ?>"><?= ucfirst($type) ?></span>
          <?= AlertService::tierBadge($tier) ?>
          <?= $escalatedStr ?>
          <?php if ($user['role'] !== 'patient' && !empty($a['patient_name'])): ?>
            <a href="<?= APP_PATH ?>/public/patients.php?id=<?= $a['patient_id'] ?>"
               target="_blank" rel="noopener"
               style="font-weight:600;font-size:.9rem;color:var(--clr-primary);text-decoration:none">
              👤 <?= e($a['patient_name']) ?> ↗
            </a>
          <?php endif; ?>
          <?php if ($a['is_read']): ?>
            <span class="badge-acked">✓ Acknowledged</span>
          <?php endif; ?>
        </div>

        <div style="font-size:.9rem;font-weight:500;margin-bottom:.2rem"><?= e($a['message']) ?></div>

        <div class="ack-meta">
          <span>🕐 Generated <?= date('d M Y H:i', strtotime($a['created_at'])) ?></span>
          <?php if ($slaStr): ?><span><?= $slaStr ?></span><?php endif; ?>
          <?php if ($a['is_read'] && !empty($a['acknowledged_at'])): ?>
            <span>✅ Acked <?= date('d M Y H:i', strtotime($a['acknowledged_at'])) ?>
              <?php if (!empty($a['acknowledged_by_name'])): ?> by <?= e($a['acknowledged_by_name']) ?><?php endif; ?>
            </span>
          <?php endif; ?>
          <?php if (!empty($a['ack_response'])): ?>
            <span>⚡ <?= e($ackResponses[$a['ack_response']] ?? ucwords(str_replace('_',' ',$a['ack_response']))) ?></span>
          <?php endif; ?>
        </div>

        <?php if ($a['is_read'] && !empty($a['ack_notes'])): ?>
          <div style="margin-top:.5rem;padding:.5rem .75rem;background:#f1f5f9;border-radius:.375rem;font-size:.82rem">
            <strong style="font-size:.75rem;text-transform:uppercase;letter-spacing:.04em;color:var(--clr-muted)">Provider Notes</strong><br>
            <?= nl2br(e($a['ack_notes'])) ?>
          </div>
        <?php endif; ?>
      </div>

      <!-- action buttons -->
      <div style="display:flex;flex-direction:column;gap:.4rem;align-items:flex-end">
        <?php if (!$a['is_read'] && $user['role'] !== 'patient'): ?>
          <button type="button" onclick="toggleAck('<?= $ackId ?>')"
                  class="btn btn-sm btn-primary" id="btn-<?= $ackId ?>">
            Document &amp; Acknowledge
          </button>
          <?php if (!empty($a['patient_id'])): ?>
          <a href="<?= APP_PATH ?>/public/patients.php?id=<?= $a['patient_id'] ?>"
             target="_blank" rel="noopener"
             class="btn btn-sm btn-secondary" style="white-space:nowrap">
            👤 View Patient ↗
          </a>
          <?php endif; ?>
        <?php elseif ($a['is_read']): ?>
          <span style="font-size:.8rem;color:var(--clr-muted)">Resolved</span>
          <?php if (!empty($a['patient_id'])): ?>
          <a href="<?= APP_PATH ?>/public/patients.php?id=<?= $a['patient_id'] ?>"
             target="_blank" rel="noopener"
             class="btn btn-sm btn-secondary" style="white-space:nowrap;font-size:.75rem">
            👤 Patient ↗
          </a>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </div>

    <!-- Inline single-alert documentation panel -->
    <?php if (!$a['is_read'] && $user['role'] !== 'patient'): ?>
    <div class="ack-panel" id="<?= $ackId ?>">
      <form method="POST">
        <?= csrfField() ?>
        <input type="hidden" name="alert_id" value="<?= $a['id'] ?>">
        <div class="ack-row">
          <div class="ack-col">
            <label>Response / Action Taken</label>
            <select name="ack_response">
              <option value="">— Select a response —</option>
              <?php foreach ($ackResponses as $val => $label): ?>
                <option value="<?= $val ?>"><?= $label ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="ack-col">
            <label>Time of Acknowledgment</label>
            <input type="text" value="<?= date('d M Y H:i') ?> (now)" disabled
                   style="width:100%;font-size:.875rem;padding:.45rem .65rem;
                          border:1px solid var(--clr-border);border-radius:.375rem;
                          background:#f1f5f9;color:var(--clr-muted)">
          </div>
        </div>
        <div>
          <label>Clinical Notes <span style="font-weight:400;color:var(--clr-muted)">(findings, plan, instructions given)</span></label>
          <textarea name="ack_notes" placeholder="Describe the clinical assessment and any actions taken…"></textarea>
        </div>
        <div style="display:flex;gap:.5rem;justify-content:flex-end">
          <button type="button" onclick="toggleAck('<?= $ackId ?>')" class="btn btn-sm btn-secondary">Cancel</button>
          <button type="submit" name="acknowledge" class="btn btn-sm btn-primary">✅ Confirm Acknowledgment</button>
        </div>
      </form>
    </div>
    <?php endif; ?>

  </div>
  <?php }; // end $renderCard ?>

  <!-- ── Vital groups (multiple unread alerts from the same reading) ── -->
  <?php foreach ($vitalGroups as $vitalId => $group):
    $firstAlert = $group[0];
    $vitalTime  = $firstAlert['vital_recorded_at']
                    ? date('d M Y H:i', strtotime($firstAlert['vital_recorded_at']))
                    : date('d M Y H:i', strtotime($firstAlert['created_at']));
    $groupIds   = array_column($group, 'id');
    $hasCritical = array_filter($group, fn($a) => ($a['type'] ?? '') === 'critical');
    $groupBatchId = 'grp-' . $vitalId;
  ?>
  <div class="vital-group" id="<?= $groupBatchId ?>-wrap">
    <div class="vital-group-header">
      <div class="group-meta">
        <span>⚡</span>
        <div>
          <strong><?= count($group) ?> alerts from the same vital reading</strong>
          <div>
            <?php if ($user['role'] !== 'patient' && !empty($firstAlert['patient_name'])): ?>
              <a href="<?= APP_PATH ?>/public/patients.php?id=<?= $firstAlert['patient_id'] ?>"
                 target="_blank" rel="noopener"
                 style="color:#92400e;font-weight:600">👤 <?= e($firstAlert['patient_name']) ?> ↗</a> ·
            <?php endif; ?>
            📅 Recorded <?= $vitalTime ?>
            <?= $hasCritical ? ' · <span style="color:#dc2626;font-weight:700">⚠ Includes critical</span>' : '' ?>
          </div>
        </div>
      </div>
      <?php if ($user['role'] !== 'patient'): ?>
      <div style="display:flex;gap:.5rem;align-items:center;flex-wrap:wrap">
        <label style="display:flex;align-items:center;gap:.4rem;font-size:.78rem;
                      color:#92400e;cursor:pointer;font-weight:600">
          <input type="checkbox" id="grp-cb-<?= $vitalId ?>"
                 class="alert-checkbox"
                 onchange="selectGroup(<?= $vitalId ?>, this.checked)"
                 style="accent-color:#d97706">
          Select all <?= count($group) ?>
        </label>
        <button type="button"
                class="btn btn-sm"
                style="background:#d97706;color:#fff;border-color:#d97706"
                onclick="openBatchModal(<?= htmlspecialchars(json_encode($groupIds)) ?>,
                                        '<?= $groupBatchId ?>')">
          ✅ Acknowledge All <?= count($group) ?>
        </button>
      </div>
      <?php endif; ?>
    </div>

    <?php foreach ($group as $a): $renderCard($a, true); endforeach; ?>
  </div>
  <?php endforeach; ?>

  <!-- ── Standalone alert cards ── -->
  <?php foreach ($standalone as $a): ?>
    <div style="border:1px solid var(--clr-border);border-radius:var(--radius);overflow:hidden">
      <?php $renderCard($a, false); ?>
    </div>
  <?php endforeach; ?>

<?php endif; ?>
</div>

<!-- ── Floating bulk action bar (appears when checkboxes selected) ── -->
<?php if ($user['role'] !== 'patient' && $pendingCount > 0): ?>
<div id="bulk-bar">
  <span class="bulk-label"><span id="bulk-count">0</span> alert(s) selected</span>
  <div class="bulk-btns">
    <button type="button" class="btn btn-sm btn-secondary"
            onclick="clearSelection()"
            style="background:rgba(255,255,255,.1);border-color:rgba(255,255,255,.2);color:#fff">
      Clear
    </button>
    <button type="button" class="btn btn-sm btn-primary"
            onclick="openBatchModal(getSelectedIds(), 'selection')">
      ✅ Acknowledge Selected
    </button>
  </div>
</div>

<!-- ── Batch documentation modal ── -->
<div id="batch-modal" onclick="if(event.target===this) closeBatchModal()">
  <div class="batch-modal-card">
    <h3>📋 Batch Acknowledgment</h3>
    <p style="font-size:.82rem;color:var(--clr-muted);margin-bottom:1rem">
      One documentation entry will be applied to all
      <strong id="batch-modal-count">—</strong> selected alert(s).
    </p>

    <form method="POST" id="batch-form">
      <?= csrfField() ?>
      <div id="batch-ids-container"><!-- hidden inputs injected by JS --></div>

      <div style="margin-bottom:.75rem">
        <label style="font-size:.78rem;font-weight:600;color:var(--clr-muted);display:block;margin-bottom:.2rem">
          Response / Action Taken
        </label>
        <select name="ack_response"
                style="width:100%;font-size:.875rem;padding:.45rem .65rem;
                       border:1px solid var(--clr-border);border-radius:.375rem">
          <option value="">— Select a response —</option>
          <?php foreach ($ackResponses as $val => $label): ?>
            <option value="<?= $val ?>"><?= $label ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div style="margin-bottom:1rem">
        <label style="font-size:.78rem;font-weight:600;color:var(--clr-muted);display:block;margin-bottom:.2rem">
          Clinical Notes
          <span style="font-weight:400">(findings, plan, instructions given)</span>
        </label>
        <textarea name="ack_notes"
                  rows="4"
                  placeholder="Describe the clinical assessment and any actions taken…"
                  style="width:100%;font-size:.875rem;padding:.45rem .65rem;
                         border:1px solid var(--clr-border);border-radius:.375rem;
                         resize:vertical"></textarea>
      </div>

      <div style="display:flex;gap:.5rem;justify-content:flex-end">
        <button type="button" class="btn btn-secondary" onclick="closeBatchModal()">Cancel</button>
        <button type="submit" name="acknowledge_batch" class="btn btn-primary">
          ✅ Confirm Batch Acknowledgment
        </button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<script>
/* ── Single alert panel toggle ── */
function toggleAck(id) {
  const panel = document.getElementById(id);
  const btn   = document.getElementById('btn-' + id);
  const open  = panel.classList.toggle('open');
  if (btn) btn.textContent = open ? 'Cancel' : 'Document & Acknowledge';
}

/* ── Checkbox helpers ── */
function getSelectedIds() {
  return Array.from(document.querySelectorAll('.pending-cb:checked'))
    .map(cb => parseInt(cb.dataset.id));
}

function onCheckChange() {
  const ids  = getSelectedIds();
  const bar  = document.getElementById('bulk-bar');
  const cnt  = document.getElementById('bulk-count');
  if (!bar) return;
  if (ids.length > 0) {
    cnt.textContent = ids.length;
    bar.classList.add('visible');
  } else {
    bar.classList.remove('visible');
  }
}

function clearSelection() {
  document.querySelectorAll('.pending-cb').forEach(cb => cb.checked = false);
  document.querySelectorAll('.alert-checkbox[id^="grp-cb"]').forEach(cb => cb.checked = false);
  onCheckChange();
}

function selectAll() {
  document.querySelectorAll('.pending-cb').forEach(cb => cb.checked = true);
  document.querySelectorAll('.alert-checkbox[id^="grp-cb"]').forEach(cb => cb.checked = true);
  onCheckChange();
}

function selectGroup(vitalId, checked) {
  // Find all checkboxes inside that group wrapper and set them
  const wrap = document.getElementById('grp-' + vitalId + '-wrap');
  if (!wrap) return;
  wrap.querySelectorAll('.pending-cb').forEach(cb => cb.checked = checked);
  onCheckChange();
}

/* ── Batch modal ── */
function openBatchModal(ids, source) {
  if (!ids || ids.length === 0) { alert('No alerts selected.'); return; }

  const modal    = document.getElementById('batch-modal');
  const countEl  = document.getElementById('batch-modal-count');
  const container= document.getElementById('batch-ids-container');

  // Inject hidden inputs
  container.innerHTML = '';
  ids.forEach(id => {
    const inp = document.createElement('input');
    inp.type  = 'hidden';
    inp.name  = 'alert_ids[]';
    inp.value = id;
    container.appendChild(inp);
  });

  countEl.textContent = ids.length;
  modal.classList.add('open');
  document.body.style.overflow = 'hidden';
}

function closeBatchModal() {
  document.getElementById('batch-modal').classList.remove('open');
  document.body.style.overflow = '';
}

// Close modal on Escape
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeBatchModal(); });
</script>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
