<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('doctor', 'admin', 'nurse', 'app', 'ma');
$user = currentUser();
$uid  = (int)$user['id'];

// Patient scope: can be passed via GET ?patient_id=
$patientId = (int)($_GET['patient_id'] ?? 0);
$patientInfo = $patientId
    ? DB::queryOne('SELECT id, full_name FROM users WHERE id=? AND role=\'patient\'', [$patientId])
    : null;

// ── POST actions ──────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'enroll') {
        $pId       = (int)$_POST['patient_id'];
        $protoId   = (int)$_POST['protocol_id'];
        $startDate = trim($_POST['start_date'] ?? date('Y-m-d'));
        $notes     = trim($_POST['notes'] ?? '');

        if ($pId && $protoId) {
            // Coherence check: warn if protocol conditions don't match patient conditions
            $proto        = CareProtocolService::getTemplate($protoId);
            $patientConds = CareProtocolService::patientConditions($pId);
            $protoConds   = $proto ? array_filter(array_map('trim', explode(',', $proto['conditions'] ?? ''))) : [];
            $matched      = array_intersect($patientConds, $protoConds);
            if (!empty($protoConds) && empty($matched)) {
                flash('warning', '⚠️ This protocol is not linked to any of the patient\'s current conditions — please verify the choice is clinically appropriate.');
            }

            try {
                $eid = CareProtocolService::enroll($pId, $protoId, $uid, $startDate, $notes);
                flash('success', 'Protocol launched — care plan is now active.');
                redirect('/public/protocols.php?enrollment_id=' . $eid . '&patient_id=' . $pId);
            } catch (Throwable $e) {
                flash('error', 'Enrolment failed: ' . $e->getMessage());
                redirect('/public/protocols.php?patient_id=' . $pId);
            }
        } else {
            flash('error', 'Please select a patient and a protocol.');
            redirect('/public/protocols.php' . ($patientId ? '?patient_id=' . $patientId : ''));
        }

    } elseif ($action === 'pause_enrollment') {
        CareProtocolService::pauseEnrollment((int)$_POST['enrollment_id']);
        flash('success', 'Protocol paused.');
        redirect('/public/protocols.php?enrollment_id=' . $_POST['enrollment_id']
                 . '&patient_id=' . $_POST['patient_id']);

    } elseif ($action === 'resume_enrollment') {
        CareProtocolService::resumeEnrollment((int)$_POST['enrollment_id']);
        flash('success', 'Protocol resumed.');
        redirect('/public/protocols.php?enrollment_id=' . $_POST['enrollment_id']
                 . '&patient_id=' . $_POST['patient_id']);

    } elseif ($action === 'complete_enrollment') {
        CareProtocolService::completeEnrollment((int)$_POST['enrollment_id']);
        flash('success', 'Protocol marked as completed.');
        redirect('/public/protocols.php?patient_id=' . $_POST['patient_id']);

    } elseif ($action === 'cancel_enrollment') {
        CareProtocolService::cancelEnrollment((int)$_POST['enrollment_id'], $uid);
        flash('success', 'Protocol cancelled.');
        redirect('/public/protocols.php?patient_id=' . $_POST['patient_id']);

    } elseif ($action === 'skip_item') {
        CareProtocolService::skipItem((int)$_POST['item_id'], $uid, trim($_POST['reason'] ?? ''));
        redirect('/public/protocols.php?enrollment_id=' . $_POST['enrollment_id']
                 . '&patient_id=' . $_POST['patient_id']);

    } elseif ($action === 'reschedule_item') {
        CareProtocolService::rescheduleItem(
            (int)$_POST['item_id'],
            $_POST['new_date'],
            $uid,
            trim($_POST['note'] ?? '')
        );
        redirect('/public/protocols.php?enrollment_id=' . $_POST['enrollment_id']
                 . '&patient_id=' . $_POST['patient_id']);

    } elseif ($action === 'extend_enrollment') {
        $days = max(1, (int)($_POST['extend_days'] ?? 30));
        try {
            CareProtocolService::extendEnrollment(
                (int)$_POST['enrollment_id'],
                $days,
                $uid
            );
            flash('success', "Protocol extended by {$days} days — new items will appear within the next few minutes.");
        } catch (Throwable $e) {
            flash('error', 'Could not extend: ' . $e->getMessage());
        }
        redirect('/public/protocols.php?enrollment_id=' . $_POST['enrollment_id']
                 . '&patient_id=' . $_POST['patient_id']);

    } elseif ($action === 'add_custom_item') {
        try {
            CareProtocolService::addCustomItem((int)$_POST['enrollment_id'], [
                'item_type'    => $_POST['item_type'],
                'title'        => trim($_POST['title']),
                'scheduled_for'=> $_POST['scheduled_for'],
                'content'      => trim($_POST['content'] ?? ''),
            ], $uid);
            flash('success', 'Custom item added to the care plan.');
        } catch (Throwable $e) {
            flash('error', 'Could not add item: ' . $e->getMessage());
        }
        redirect('/public/protocols.php?enrollment_id=' . $_POST['enrollment_id']
                 . '&patient_id=' . $_POST['patient_id']);
    }
}

// ── View data ─────────────────────────────────────────────────────────────
$enrollmentId = (int)($_GET['enrollment_id'] ?? 0);
$enrollment   = $enrollmentId ? CareProtocolService::getEnrollment($enrollmentId) : null;
$items        = [];
$itemFilter   = $_GET['item_filter'] ?? 'upcoming';

if ($enrollment) {
    $patientId   = (int)$enrollment['patient_id'];
    $patientInfo = DB::queryOne('SELECT id, full_name FROM users WHERE id=?', [$patientId]);
    $allItems    = CareProtocolService::getItems($enrollmentId);

    // Apply filter
    $now = time();
    $items = match($itemFilter) {
        'upcoming' => array_values(array_filter($allItems, fn($i) =>
            in_array($i['status'], ['pending','generated']) && strtotime($i['scheduled_for']) >= strtotime('-1 day'))),
        'overdue'  => array_values(array_filter($allItems, fn($i) =>
            $i['status'] === 'pending' && strtotime($i['scheduled_for']) < $now)),
        'done'     => array_values(array_filter($allItems, fn($i) => $i['status'] === 'generated')),
        'skipped'  => array_values(array_filter($allItems, fn($i) => in_array($i['status'], ['skipped','cancelled']))),
        default    => $allItems,
    };
}

// For enrollment panel: load all protocols annotated with coherence data
$enrollPatientId = $patientId ?: 0;
$suggestedProtos = $enrollPatientId
    ? CareProtocolService::suggestAll($enrollPatientId)
    : CareProtocolService::listTemplates('', true);
$patientCondKeys = $enrollPatientId
    ? CareProtocolService::patientConditions($enrollPatientId)
    : [];

$patientEnrollments = $patientId ? CareProtocolService::forPatient($patientId) : [];

// For the custom item questionnaire select
$questProtocols = DB::query(
    "SELECT id, name FROM questionnaire_protocols WHERE is_active=1 AND status='published' ORDER BY name"
);

// Enrollments expiring soon (for renewal banners)
$renewalNoticeDays = CareProtocolService::RENEWAL_NOTICE_DAYS;

$pageTitle  = 'Care Protocols';
$activePage = 'protocols';
include __DIR__ . '/../includes/layout_header.php';
?>

<style>
.enroll-card {
  background:var(--clr-surface);border:1px solid var(--clr-border);
  border-radius:var(--radius);padding:.875rem 1rem;margin-bottom:.5rem;
  display:flex;align-items:flex-start;gap:.75rem;
}
.enroll-status {
  width:10px;height:10px;border-radius:50%;flex-shrink:0;margin-top:.35rem;
}
.timeline-item {
  display:flex;gap:.75rem;padding:.6rem .75rem;
  border-radius:var(--radius);border:1px solid var(--clr-border);
  background:var(--clr-surface);margin-bottom:.375rem;
  font-size:.85rem;
}
.timeline-icon {
  width:2rem;height:2rem;border-radius:.375rem;
  display:flex;align-items:center;justify-content:center;
  font-size:1rem;flex-shrink:0;
}
.filter-pill {
  padding:.3rem .85rem;border-radius:9999px;font-size:.8rem;font-weight:600;
  border:1px solid var(--clr-border);background:var(--clr-surface);
  color:var(--clr-muted);text-decoration:none;transition:all .15s;
}
.filter-pill.active,.filter-pill:hover {
  background:var(--clr-primary);color:#fff;border-color:var(--clr-primary);
}
.panel-collapse {
  display:none;background:#f8fafc;border-top:1px solid var(--clr-border);
  padding:.75rem 1rem;
}
.panel-collapse.open { display:block }
.progress-bar {
  height:6px;background:#e2e8f0;border-radius:3px;overflow:hidden;
}
.progress-fill {
  height:100%;border-radius:3px;transition:width .4s;
}
.proto-suggest-card {
  background:var(--clr-surface);border:1px solid var(--clr-border);
  border-radius:var(--radius);padding:.875rem 1rem;
  display:flex;align-items:center;gap:.75rem;margin-bottom:.5rem;
}
.proto-suggest-card.enrolled {
  border-color:#86efac;background:#f0fdf4;
}
.proto-suggest-card.proto-mismatch {
  border-color:#fcd34d;background:#fffbeb;
}
</style>

<!-- ── Page header ───────────────────────────────────────────────────────── -->
<div style="display:flex;align-items:center;justify-content:space-between;
            flex-wrap:wrap;gap:.75rem;margin-bottom:1.25rem">
  <div>
    <h2 style="font-size:1.15rem;font-weight:700;margin:0">
      🗂 Care Protocols<?php if ($patientInfo): ?> —
        <a href="<?= APP_PATH ?>/public/patients.php?id=<?= $patientInfo['id'] ?>"
           style="color:var(--clr-primary);font-size:1rem">
          <?= e($patientInfo['full_name']) ?>
        </a>
      <?php endif; ?>
    </h2>
  </div>
  <?php if ($patientId && !$enrollment): ?>
    <button class="btn btn-primary" onclick="toggleEl('launch-panel')">
      🚀 Launch Protocol
    </button>
  <?php elseif ($enrollment && $enrollment['status'] === 'active'): ?>
    <button class="btn btn-secondary" onclick="toggleEl('add-item-panel')">
      + Add Item
    </button>
  <?php endif; ?>
</div>

<?php if ($patientInfo): ?>
  <div style="margin-bottom:1.25rem;font-size:.85rem;color:var(--clr-muted)">
    <?php if ($patientId && !$enrollmentId): ?>
    ← <a href="<?= APP_PATH ?>/public/patients.php?id=<?= $patientId ?>" style="color:var(--clr-primary)">
         Back to patient
       </a>
    <?php elseif ($enrollment): ?>
    ← <a href="<?= APP_PATH ?>/public/protocols.php?patient_id=<?= $patientId ?>"
         style="color:var(--clr-primary)">
         All protocols for <?= e($patientInfo['full_name']) ?>
       </a>
    <?php endif; ?>
  </div>
<?php endif; ?>


<?php if (!$enrollmentId): ?>
<!-- ══════════════════════════════════════════════════════════════════════ -->
<!-- PATIENT OVERVIEW: all enrollments + launch panel -->
<!-- ══════════════════════════════════════════════════════════════════════ -->

<!-- ── Launch Protocol panel ────────────────────────────────────────────── -->
<?php if ($patientId): ?>
<div id="launch-panel" style="display:none;background:#f0fdf4;border:1px solid #86efac;
     border-radius:var(--radius);padding:1.5rem;margin-bottom:1.5rem">
  <div style="font-weight:700;font-size:.9rem;margin-bottom:1rem">🚀 Launch a Protocol for <?= e($patientInfo['full_name']) ?></div>

  <?php if (empty($suggestedProtos)): ?>
    <p class="text-muted">No active protocols found. Ask an administrator to create protocols in the admin panel.</p>
  <?php else:
    // Split into matched vs unmatched groups
    $matchedProtos   = array_filter($suggestedProtos, fn($p) => ($p['match_count'] ?? 0) > 0);
    $unmatchedProtos = array_filter($suggestedProtos, fn($p) => ($p['match_count'] ?? 0) === 0);
  ?>
    <?php if (!empty($patientCondKeys)): ?>
      <div style="font-size:.78rem;color:var(--clr-muted);margin-bottom:.75rem">
        Patient conditions:
        <?php foreach ($patientCondKeys as $ck): ?>
          <?php $cinfo = CareProtocolService::CONDITIONS[$ck] ?? null; ?>
          <?php if ($cinfo): ?>
            <span style="display:inline-block;background:#e0f2fe;color:#0369a1;
                         padding:.1rem .45rem;border-radius:9999px;font-size:.72rem;
                         font-weight:700;margin:.1rem .1rem 0">
              <?= $cinfo['icon'] ?> <?= $cinfo['label'] ?>
            </span>
          <?php endif; ?>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <div style="margin-bottom:1rem">

      <?php if (!empty($matchedProtos)): ?>
        <div style="font-size:.73rem;font-weight:800;text-transform:uppercase;
                    letter-spacing:.06em;color:#059669;margin-bottom:.4rem">
          ✅ Recommended — matches patient conditions
        </div>
        <?php foreach ($matchedProtos as $proto):
          $alreadyEnrolled = !empty($proto['already_enrolled']);
        ?>
        <div class="proto-suggest-card <?= $alreadyEnrolled ? 'enrolled' : '' ?>">
          <div style="flex:1;min-width:0">
            <div style="font-weight:700;font-size:.9rem;display:flex;flex-wrap:wrap;gap:.35rem;align-items:center">
              <?= e($proto['name']) ?>
              <?php if ($alreadyEnrolled): ?>
                <span style="font-size:.72rem;background:#dcfce7;color:#059669;
                             padding:.1rem .45rem;border-radius:9999px;font-weight:700">
                  ✓ Already enrolled
                </span>
              <?php endif; ?>
            </div>
            <div style="font-size:.78rem;color:var(--clr-muted);margin-top:.2rem;
                        display:flex;flex-wrap:wrap;gap:.4rem;align-items:center">
              <span><?= $proto['step_count'] ?> steps<?= $proto['duration_days'] ? ' · ' . $proto['duration_days'] . ' days' : '' ?></span>
              <?php foreach (explode(',', $proto['matched_conditions']) as $mc):
                $mc = trim($mc);
                $cinfo = CareProtocolService::CONDITIONS[$mc] ?? null;
                if (!$cinfo) continue;
              ?>
                <span style="background:#dcfce7;color:#059669;padding:.1rem .4rem;
                             border-radius:9999px;font-size:.7rem;font-weight:700">
                  <?= $cinfo['icon'] ?> <?= $cinfo['label'] ?>
                </span>
              <?php endforeach; ?>
            </div>
          </div>
          <?php if (!$alreadyEnrolled): ?>
          <button class="btn btn-sm btn-primary"
                  onclick="selectProto(<?= $proto['id'] ?>, '<?= e(addslashes($proto['name'])) ?>', false)">
            Select →
          </button>
          <?php endif; ?>
        </div>
        <?php endforeach; ?>
      <?php endif; ?>

      <?php if (!empty($unmatchedProtos)): ?>
        <?php if (!empty($matchedProtos)): ?>
          <div style="border-top:1px solid var(--clr-border);margin:1rem 0 .75rem"></div>
        <?php endif; ?>
        <div style="font-size:.73rem;font-weight:800;text-transform:uppercase;
                    letter-spacing:.06em;color:#b45309;margin-bottom:.4rem">
          ⚠️ Other protocols — no condition match
        </div>
        <?php foreach ($unmatchedProtos as $proto):
          $alreadyEnrolled = !empty($proto['already_enrolled']);
          $hasProtoConds   = !empty(trim($proto['conditions'] ?? ''));
        ?>
        <div class="proto-suggest-card proto-mismatch <?= $alreadyEnrolled ? 'enrolled' : '' ?>">
          <div style="flex:1;min-width:0">
            <div style="font-weight:700;font-size:.9rem;display:flex;flex-wrap:wrap;gap:.35rem;align-items:center">
              <?= e($proto['name']) ?>
              <?php if ($alreadyEnrolled): ?>
                <span style="font-size:.72rem;background:#dcfce7;color:#059669;
                             padding:.1rem .45rem;border-radius:9999px;font-weight:700">
                  ✓ Already enrolled
                </span>
              <?php elseif ($hasProtoConds): ?>
                <span style="font-size:.72rem;background:#fef3c7;color:#b45309;
                             padding:.1rem .45rem;border-radius:9999px;font-weight:700">
                  ⚠️ No match
                </span>
              <?php endif; ?>
            </div>
            <div style="font-size:.78rem;color:var(--clr-muted);margin-top:.2rem;
                        display:flex;flex-wrap:wrap;gap:.4rem;align-items:center">
              <span><?= $proto['step_count'] ?> steps<?= $proto['duration_days'] ? ' · ' . $proto['duration_days'] . ' days' : '' ?></span>
              <?php if ($hasProtoConds): ?>
                <span style="color:#b45309">
                  Designed for: <?= e(CareProtocolService::conditionLabels($proto['conditions'])) ?>
                </span>
              <?php else: ?>
                <span style="color:var(--clr-muted)">No conditions specified</span>
              <?php endif; ?>
            </div>
          </div>
          <?php if (!$alreadyEnrolled): ?>
          <button class="btn btn-sm btn-secondary"
                  style="border-color:#fcd34d;color:#92400e"
                  onclick="selectProto(<?= $proto['id'] ?>, '<?= e(addslashes($proto['name'])) ?>', <?= $hasProtoConds ? 'true' : 'false' ?>)">
            Select →
          </button>
          <?php endif; ?>
        </div>
        <?php endforeach; ?>
      <?php endif; ?>

    </div>

    <!-- Confirmation form (shown after selecting a protocol) -->
    <div id="enroll-confirm" style="display:none;border-top:1px solid #86efac;padding-top:1rem">
      <!-- Mismatch warning (shown when protocol has no condition match) -->
      <div id="mismatch-warning" style="display:none;background:#fef3c7;border:1px solid #fcd34d;
           border-radius:var(--radius);padding:.7rem 1rem;margin-bottom:.875rem;font-size:.84rem;color:#92400e">
        <strong>⚠️ Condition mismatch</strong> — this protocol is not linked to any of the patient's
        documented conditions. Please confirm this is clinically appropriate before launching.
      </div>
      <form method="POST">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="enroll">
        <input type="hidden" name="patient_id" value="<?= $patientId ?>">
        <input type="hidden" name="protocol_id" id="selected-proto-id" value="">
        <div style="font-size:.88rem;margin-bottom:.75rem">
          Enrolling in: <strong id="selected-proto-name"></strong>
        </div>
        <div class="form-grid">
          <label>
            <span>Start date <span style="color:var(--clr-danger)">*</span></span>
            <input type="date" name="start_date" value="<?= date('Y-m-d') ?>" required>
          </label>
          <label>
            Notes / reason
            <textarea name="notes" rows="2" placeholder="Optional enrollment notes…"></textarea>
          </label>
        </div>
        <div style="display:flex;gap:.5rem;justify-content:flex-end;margin-top:1rem">
          <button type="button" class="btn btn-secondary"
                  onclick="document.getElementById('enroll-confirm').style.display='none'">
            Back
          </button>
          <button type="submit" class="btn btn-primary">🚀 Launch Protocol</button>
        </div>
      </form>
    </div>
  <?php endif; ?>

  <div style="margin-top:.75rem">
    <button class="btn btn-sm btn-secondary" onclick="toggleEl('launch-panel')">Close</button>
  </div>
</div>
<?php endif; ?>

<!-- ── Renewal warnings for expiring enrollments ───────────────────────── -->
<?php foreach ($patientEnrollments as $e):
  if ($e['status'] !== 'active' || !$e['end_date']) continue;
  $daysLeft = (int)(new DateTime($e['end_date']))->diff(new DateTime())->days;
  // diff() days is always positive; check direction
  $expired = (new DateTime($e['end_date'])) < new DateTime();
  if (!$expired && $daysLeft > $renewalNoticeDays) continue;
?>
<div style="background:#fef3c7;border:1px solid #fcd34d;border-radius:var(--radius);
            padding:.875rem 1.25rem;margin-bottom:.75rem;
            display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.75rem">
  <div>
    <div style="font-weight:700;font-size:.9rem;color:#92400e">
      ⚠️ Protocol expiring<?= $expired ? ' (past end date)' : '' ?>:
      <?= e($e['protocol_name']) ?>
    </div>
    <div style="font-size:.8rem;color:#b45309;margin-top:.2rem">
      <?php if ($expired): ?>
        End date was <strong><?= date('d M Y', strtotime($e['end_date'])) ?></strong>.
        Extend or close the enrollment to avoid indefinite pending tasks.
      <?php else: ?>
        Ends in <strong><?= $daysLeft ?> day<?= $daysLeft !== 1 ? 's' : '' ?></strong>
        (<?= date('d M Y', strtotime($e['end_date'])) ?>).
        Renew now to keep items generating beyond that date.
      <?php endif; ?>
    </div>
  </div>
  <a href="?enrollment_id=<?= $e['id'] ?>&patient_id=<?= $patientId ?>"
     class="btn btn-sm" style="background:#f59e0b;color:#fff;border-color:#f59e0b">
    🔄 Renew Protocol
  </a>
</div>
<?php endforeach; ?>

<!-- ── Active & past enrollments ─────────────────────────────────────────── -->
<?php if (empty($patientEnrollments)): ?>
  <div class="card" style="text-align:center;padding:3rem;color:var(--clr-muted)">
    <div style="font-size:2.5rem;margin-bottom:.75rem">🗂</div>
    <div style="font-weight:600">No protocols launched yet</div>
    <div style="font-size:.85rem;margin-top:.25rem">
      Click "Launch Protocol" to start a care pathway for this patient.
    </div>
  </div>
<?php else: ?>
  <?php foreach ($patientEnrollments as $e):
    $pct        = CareProtocolService::progressPct((int)$e['id']);
    $statusColor = CareProtocolService::statusColor($e['status']);
  ?>
  <div class="enroll-card">
    <div class="enroll-status" style="background:<?= $statusColor ?>"></div>
    <div style="flex:1;min-width:0">
      <div style="font-weight:700;font-size:.92rem;margin-bottom:.2rem">
        <?= e($e['protocol_name']) ?>
        <span style="font-size:.72rem;font-weight:600;color:<?= $statusColor ?>">
          <?= ucfirst($e['status']) ?>
        </span>
      </div>
      <div style="font-size:.78rem;color:var(--clr-muted);
                  display:flex;flex-wrap:wrap;gap:.6rem;margin-bottom:.5rem">
        <span>Started <?= date('d M Y', strtotime($e['start_date'])) ?></span>
        <?php if ($e['end_date']): ?>
          <span>Ends <?= date('d M Y', strtotime($e['end_date'])) ?></span>
        <?php endif; ?>
        <span>By <?= e($e['enrolled_by_name']) ?></span>
        <span><?= $e['items_done'] ?>/<?= $e['items_total'] ?> items done</span>
        <?php if ($e['protocol_conditions']): ?>
          <span><?= e(CareProtocolService::conditionLabels($e['protocol_conditions'])) ?></span>
        <?php endif; ?>
      </div>
      <?php if ($e['items_total'] > 0): ?>
        <div class="progress-bar">
          <div class="progress-fill"
               style="width:<?= $pct ?>%;background:<?= $statusColor ?>"></div>
        </div>
        <div style="font-size:.72rem;color:var(--clr-muted);margin-top:.2rem">
          <?= $pct ?>% complete
        </div>
      <?php endif; ?>
    </div>
    <div style="display:flex;flex-direction:column;gap:.3rem;flex-shrink:0">
      <a href="?enrollment_id=<?= $e['id'] ?>&patient_id=<?= $patientId ?>"
         class="btn btn-sm btn-primary">View Timeline →</a>

      <?php if ($e['status'] === 'active'): ?>
        <form method="POST" style="display:inline">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="pause_enrollment">
          <input type="hidden" name="enrollment_id" value="<?= $e['id'] ?>">
          <input type="hidden" name="patient_id" value="<?= $patientId ?>">
          <button class="btn btn-sm btn-secondary" style="width:100%">⏸ Pause</button>
        </form>
      <?php elseif ($e['status'] === 'paused'): ?>
        <form method="POST" style="display:inline">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="resume_enrollment">
          <input type="hidden" name="enrollment_id" value="<?= $e['id'] ?>">
          <input type="hidden" name="patient_id" value="<?= $patientId ?>">
          <button class="btn btn-sm btn-primary" style="width:100%">▶ Resume</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
  <?php endforeach; ?>
<?php endif; ?>


<?php else: ?>
<!-- ══════════════════════════════════════════════════════════════════════ -->
<!-- ENROLLMENT TIMELINE VIEW -->
<!-- ══════════════════════════════════════════════════════════════════════ -->

<!-- Enrollment header -->
<div class="card" style="margin-bottom:1.25rem;padding:.875rem 1rem">
  <div style="display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:.75rem">
    <div>
      <div style="font-weight:700;font-size:.95rem;margin-bottom:.25rem">
        <?= e($enrollment['protocol_name']) ?>
        <span style="font-size:.75rem;color:<?= CareProtocolService::statusColor($enrollment['status']) ?>;
                     font-weight:700;margin-left:.35rem">
          <?= ucfirst($enrollment['status']) ?>
        </span>
      </div>
      <div style="font-size:.8rem;color:var(--clr-muted);display:flex;flex-wrap:wrap;gap:.65rem">
        <span>Patient: <strong><?= e($enrollment['patient_name']) ?></strong></span>
        <span>Started <?= date('d M Y', strtotime($enrollment['start_date'])) ?></span>
        <?php if ($enrollment['end_date']): ?>
          <span>Ends <?= date('d M Y', strtotime($enrollment['end_date'])) ?></span>
        <?php endif; ?>
        <span>Enrolled by <?= e($enrollment['enrolled_by_name']) ?></span>
      </div>
      <?php $pct = CareProtocolService::progressPct($enrollmentId); ?>
      <div class="progress-bar" style="width:200px;margin-top:.6rem">
        <div class="progress-fill"
             style="width:<?= $pct ?>%;background:<?= CareProtocolService::statusColor($enrollment['status']) ?>"></div>
      </div>
      <div style="font-size:.72rem;color:var(--clr-muted);margin-top:.2rem"><?= $pct ?>% complete</div>
    </div>

    <!-- Enrollment actions -->
    <div style="display:flex;gap:.4rem;flex-wrap:wrap">
      <?php if ($enrollment['status'] === 'active'): ?>
        <form method="POST" style="display:inline">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="pause_enrollment">
          <input type="hidden" name="enrollment_id" value="<?= $enrollmentId ?>">
          <input type="hidden" name="patient_id" value="<?= $patientId ?>">
          <button class="btn btn-sm btn-secondary">⏸ Pause</button>
        </form>
        <form method="POST" style="display:inline"
              onsubmit="return confirm('Mark this protocol as completed?')">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="complete_enrollment">
          <input type="hidden" name="enrollment_id" value="<?= $enrollmentId ?>">
          <input type="hidden" name="patient_id" value="<?= $patientId ?>">
          <button class="btn btn-sm btn-secondary">✅ Complete</button>
        </form>
        <form method="POST" style="display:inline"
              onsubmit="return confirm('Cancel this protocol? Remaining planned items will be cancelled.')">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="cancel_enrollment">
          <input type="hidden" name="enrollment_id" value="<?= $enrollmentId ?>">
          <input type="hidden" name="patient_id" value="<?= $patientId ?>">
          <button class="btn btn-sm btn-secondary"
                  style="color:#dc2626;border-color:#fca5a5">✕ Cancel</button>
        </form>
      <?php elseif ($enrollment['status'] === 'paused'): ?>
        <form method="POST" style="display:inline">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="resume_enrollment">
          <input type="hidden" name="enrollment_id" value="<?= $enrollmentId ?>">
          <input type="hidden" name="patient_id" value="<?= $patientId ?>">
          <button class="btn btn-sm btn-primary">▶ Resume Protocol</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- ── Renewal banner (timeline view) ────────────────────────────────────── -->
<?php if ($enrollment['status'] === 'active' && !empty($enrollment['end_date'])):
  $tlDaysLeft = (int)(new DateTime($enrollment['end_date']))->diff(new DateTime())->days;
  $tlExpired  = (new DateTime($enrollment['end_date'])) < new DateTime();
  if ($tlExpired || $tlDaysLeft <= $renewalNoticeDays):
?>
<div id="renewal-banner"
     style="background:#fef3c7;border:1px solid #fcd34d;border-radius:var(--radius);
            padding:1rem 1.25rem;margin-bottom:1.25rem">
  <div style="display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:.75rem">
    <div>
      <div style="font-weight:700;color:#92400e;font-size:.95rem">
        ⚠️ Protocol <?= $tlExpired ? 'has reached its end date' : "expires in {$tlDaysLeft} day" . ($tlDaysLeft!==1?'s':'') ?>
      </div>
      <div style="font-size:.82rem;color:#b45309;margin-top:.25rem">
        Items are only generated up to <strong><?= date('d M Y', strtotime($enrollment['end_date'])) ?></strong>.
        Extend the protocol to continue the care plan and avoid orphaned pending tasks.
      </div>
    </div>
    <button class="btn btn-sm" style="background:#f59e0b;color:#fff;border-color:#f59e0b"
            onclick="toggleEl('extend-panel')">
      🔄 Extend / Renew
    </button>
  </div>

  <!-- Extend form -->
  <div id="extend-panel" style="display:none;border-top:1px solid #fcd34d;margin-top:.875rem;padding-top:.875rem">
    <form method="POST" style="display:flex;gap:.75rem;flex-wrap:wrap;align-items:flex-end">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="extend_enrollment">
      <input type="hidden" name="enrollment_id" value="<?= $enrollmentId ?>">
      <input type="hidden" name="patient_id" value="<?= $patientId ?>">
      <label style="font-size:.85rem;font-weight:600">
        Extend by
        <select name="extend_days" style="margin-top:.25rem">
          <option value="30">30 days (1 month)</option>
          <option value="60">60 days (2 months)</option>
          <option value="90" selected>90 days (3 months)</option>
          <option value="180">180 days (6 months)</option>
          <option value="365">365 days (1 year)</option>
        </select>
      </label>
      <div style="font-size:.8rem;color:#b45309;padding-bottom:.25rem">
        New end date:
        <strong id="new-end-preview">
          <?= date('d M Y', strtotime($enrollment['end_date'] . ' +90 days')) ?>
        </strong>
      </div>
      <button type="submit" class="btn btn-sm btn-primary">Confirm Extension</button>
      <button type="button" class="btn btn-sm btn-secondary"
              onclick="toggleEl('extend-panel')">Cancel</button>
    </form>
  </div>
</div>
<?php endif; ?>
<?php endif; ?>

<!-- Add custom item panel -->
<?php if ($enrollment['status'] === 'active'): ?>
<div id="add-item-panel" style="display:none;background:#f0f9ff;border:1px solid #bae6fd;
     border-radius:var(--radius);padding:1.25rem;margin-bottom:1.25rem">
  <div style="font-weight:700;font-size:.9rem;margin-bottom:.875rem">➕ Add Custom Item to Care Plan</div>
  <form method="POST">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="add_custom_item">
    <input type="hidden" name="enrollment_id" value="<?= $enrollmentId ?>">
    <input type="hidden" name="patient_id" value="<?= $patientId ?>">

    <!-- Core fields -->
    <div class="form-grid">
      <label>
        <span>Type <span style="color:var(--clr-danger)">*</span></span>
        <select name="item_type" required onchange="switchCustomType(this.value)">
          <?php foreach (CareProtocolService::STEP_TYPES as $t => $info): ?>
            <option value="<?= $t ?>"><?= $info['icon'] ?> <?= $info['label'] ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>
        <span>Title <span style="color:var(--clr-danger)">*</span></span>
        <input type="text" name="title" required maxlength="255"
               placeholder="e.g. Extra BP check">
      </label>
      <label>
        <span>Scheduled for <span style="color:var(--clr-danger)">*</span></span>
        <input type="datetime-local" name="scheduled_for" required
               value="<?= date('Y-m-d\TH:i') ?>">
      </label>
      <label>
        Notes / instructions
        <textarea name="content" rows="2"
                  placeholder="Additional context for this item…"></textarea>
      </label>
    </div>

    <!-- ── Task fields ──────────────────────────────────────────────── -->
    <div class="step-fields show" id="custom-fields-task">
      <div style="border-top:1px solid #bae6fd;margin:.875rem 0 .75rem"></div>
      <div style="font-size:.75rem;font-weight:700;text-transform:uppercase;
                  letter-spacing:.05em;color:#0369a1;margin-bottom:.5rem">Task settings</div>
      <div class="form-grid">
        <label>
          Assign to
          <select name="task_assign_to">
            <option value="patient">🧑‍⚕️ Patient</option>
            <option value="doctor">👨‍⚕️ Doctor</option>
            <option value="nurse">👩‍⚕️ Nurse</option>
            <option value="ma">🩺 Medical Assistant</option>
          </select>
        </label>
        <label>
          Category
          <select name="task_category">
            <?php foreach (TaskService::CATEGORIES as $k => $cat): ?>
              <option value="<?= $k ?>"><?= $cat['icon'] ?> <?= $cat['label'] ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>
          Priority
          <select name="task_priority">
            <option value="low">⚪ Low</option>
            <option value="normal" selected>🔵 Normal</option>
            <option value="high">🟠 High</option>
            <option value="urgent">🔴 Urgent</option>
          </select>
        </label>
      </div>
    </div>

    <!-- ── Notification fields ───────────────────────────────────────── -->
    <div class="step-fields" id="custom-fields-notification">
      <div style="border-top:1px solid #bae6fd;margin:.875rem 0 .75rem"></div>
      <div style="font-size:.75rem;font-weight:700;text-transform:uppercase;
                  letter-spacing:.05em;color:#0369a1;margin-bottom:.5rem">Delivery channels</div>
      <div style="display:flex;gap:1.25rem;flex-wrap:wrap">
        <label style="display:flex;align-items:center;gap:.4rem;font-size:.83rem;font-weight:600;cursor:pointer">
          <input type="checkbox" name="notif_channels[]" value="message" checked>💬 In-App
        </label>
        <label style="display:flex;align-items:center;gap:.4rem;font-size:.83rem;font-weight:600;cursor:pointer">
          <input type="checkbox" name="notif_channels[]" value="email" checked>📧 Email
        </label>
        <label style="display:flex;align-items:center;gap:.4rem;font-size:.83rem;font-weight:600;cursor:pointer">
          <input type="checkbox" name="notif_channels[]" value="sms">📱 SMS
        </label>
      </div>
    </div>

    <!-- ── Visit fields ──────────────────────────────────────────────── -->
    <div class="step-fields" id="custom-fields-visit">
      <div style="border-top:1px solid #bae6fd;margin:.875rem 0 .75rem"></div>
      <div style="font-size:.75rem;font-weight:700;text-transform:uppercase;
                  letter-spacing:.05em;color:#0369a1;margin-bottom:.5rem">Visit settings</div>
      <div class="form-grid">
        <label>
          Visit type
          <select name="visit_type">
            <option value="in_person">🏥 In-person</option>
            <option value="video">📹 Video</option>
            <option value="phone">📞 Phone</option>
          </select>
        </label>
        <label>
          Duration
          <select name="visit_duration_min">
            <option value="15">15 min</option>
            <option value="30" selected>30 min</option>
            <option value="45">45 min</option>
            <option value="60">60 min</option>
          </select>
        </label>
      </div>
    </div>

    <!-- ── Questionnaire fields ──────────────────────────────────────── -->
    <div class="step-fields" id="custom-fields-questionnaire">
      <div style="border-top:1px solid #bae6fd;margin:.875rem 0 .75rem"></div>
      <div style="font-size:.75rem;font-weight:700;text-transform:uppercase;
                  letter-spacing:.05em;color:#0369a1;margin-bottom:.5rem">Questionnaire</div>
      <label>
        Protocol to assign
        <select name="questionnaire_id">
          <option value="">— Select questionnaire —</option>
          <?php foreach ($questProtocols as $qp): ?>
            <option value="<?= $qp['id'] ?>"><?= e($qp['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
    </div>

    <div style="display:flex;gap:.5rem;justify-content:flex-end;margin-top:1.1rem">
      <button type="button" class="btn btn-secondary"
              onclick="toggleEl('add-item-panel')">Cancel</button>
      <button type="submit" class="btn btn-primary">➕ Add to Care Plan</button>
    </div>
  </form>
</div>
<?php endif; ?>

<!-- Filter tabs -->
<div style="display:flex;gap:.375rem;flex-wrap:wrap;margin-bottom:1rem">
  <?php
  $allC   = count($allItems ?? []);
  $counts = ['upcoming' => 0, 'overdue' => 0, 'done' => 0, 'skipped' => 0, 'all' => $allC];
  foreach (($allItems ?? []) as $i) {
    $t = strtotime($i['scheduled_for']);
    if ($i['status'] === 'pending' && $t < time())            $counts['overdue']++;
    elseif (in_array($i['status'],['pending','generated']) && $t >= strtotime('-1 day')) $counts['upcoming']++;
    elseif ($i['status'] === 'generated')                     $counts['done']++;
    elseif (in_array($i['status'],['skipped','cancelled']))   $counts['skipped']++;
  }
  foreach ([
    'upcoming' => 'Upcoming',
    'overdue'  => '⚠️ Overdue',
    'done'     => 'Done',
    'skipped'  => 'Skipped',
    'all'      => 'All',
  ] as $f => $lbl): ?>
    <a href="?enrollment_id=<?= $enrollmentId ?>&patient_id=<?= $patientId ?>&item_filter=<?= $f ?>"
       class="filter-pill <?= $itemFilter === $f ? 'active' : '' ?>">
      <?= $lbl ?><?= $counts[$f] ? " ({$counts[$f]})" : '' ?>
    </a>
  <?php endforeach; ?>
</div>

<!-- Timeline items -->
<?php if (empty($items)): ?>
  <div class="card" style="text-align:center;padding:2.5rem;color:var(--clr-muted)">
    <div style="font-size:2rem;margin-bottom:.5rem">✅</div>
    <div style="font-size:.9rem">No items in this view.</div>
  </div>
<?php else: ?>
  <?php
  // Group by week / month for readability
  $grouped = [];
  foreach ($items as $item) {
      $weekLabel = 'Week ' . date('W', strtotime($item['scheduled_for']))
                   . ' — ' . date('d M Y', strtotime($item['scheduled_for']));
      $grouped[$weekLabel][] = $item;
  }
  foreach ($grouped as $label => $group):
  ?>
  <div style="font-size:.78rem;font-weight:700;text-transform:uppercase;
              letter-spacing:.05em;color:var(--clr-muted);
              margin:.875rem 0 .375rem">
    <?= e($label) ?>
  </div>

  <?php foreach ($group as $item):
    $isPast    = strtotime($item['scheduled_for']) < time();
    $isOverdue = $item['status'] === 'pending' && $isPast;
    $bgColor = match($item['item_type']) {
      'task'          => '#dbeafe',
      'notification'  => '#fef3c7',
      'visit'         => '#dcfce7',
      'questionnaire' => '#ede9fe',
      default         => '#f1f5f9',
    };
    $iColor = match($item['item_type']) {
      'task'          => '#2563eb',
      'notification'  => '#d97706',
      'visit'         => '#059669',
      'questionnaire' => '#7c3aed',
      default         => '#6b7280',
    };
    $panelId = 'item-' . $item['id'];
  ?>
  <div class="timeline-item <?= $isOverdue ? 'overdue-glow' : '' ?>">
    <div class="timeline-icon" style="background:<?= $bgColor ?>;color:<?= $iColor ?>">
      <?= CareProtocolService::stepTypeIcon($item['item_type']) ?>
    </div>

    <div style="flex:1;min-width:0">
      <div style="display:flex;align-items:center;gap:.4rem;flex-wrap:wrap;margin-bottom:.15rem">
        <span style="font-weight:700;font-size:.88rem"><?= e($item['title']) ?></span>
        <span style="font-size:.7rem;font-weight:700;
                     color:<?= CareProtocolService::itemStatusColor($item['status']) ?>">
          <?= ucfirst($item['status']) ?>
        </span>
        <?php if ($isOverdue): ?>
          <span style="font-size:.68rem;background:#fee2e2;color:#dc2626;
                       padding:.05rem .4rem;border-radius:9999px;font-weight:700">
            Overdue
          </span>
        <?php endif; ?>
        <?php if (!$item['step_id']): ?>
          <span style="font-size:.68rem;background:#f3e8ff;color:#7c3aed;
                       padding:.05rem .4rem;border-radius:9999px;font-weight:700">
            ✍️ Custom
          </span>
        <?php endif; ?>
      </div>
      <div style="font-size:.76rem;color:var(--clr-muted);
                  display:flex;flex-wrap:wrap;gap:.4rem;align-items:center">
        <span><?= date('D d M Y H:i', strtotime($item['scheduled_for'])) ?></span>
        <?php if ($item['task_category']): ?>
          <span>· <?= TaskService::categoryIcon($item['task_category']) ?>
                <?= TaskService::categoryLabel($item['task_category']) ?></span>
        <?php endif; ?>
        <?php if ($item['item_type'] === 'task' && !empty($item['task_priority'])
                  && ($item['task_priority'] !== 'normal')): ?>
          <span>· <?= TaskService::priorityLabel($item['task_priority']) ?></span>
        <?php endif; ?>
        <?php if ($item['item_type'] === 'task' && !empty($item['task_assign_to'])): ?>
          <span>· → <?= ucfirst($item['task_assign_to']) ?></span>
        <?php endif; ?>
        <?php if ($item['item_type'] === 'notification' && !empty($item['notif_channels'])): ?>
          <?php $ch = is_array($item['notif_channels'])
                    ? $item['notif_channels']
                    : (json_decode($item['notif_channels'], true) ?? []); ?>
          <span>· <?= NotificationScheduleService::channelIcons($ch) ?></span>
        <?php endif; ?>
        <?php if ($item['item_type'] === 'visit' && !empty($item['visit_type'])): ?>
          <span>· <?= ucfirst(str_replace('_',' ',$item['visit_type'])) ?>
                <?= !empty($item['visit_duration_min']) ? $item['visit_duration_min'].' min' : '' ?></span>
        <?php endif; ?>
        <?php if (!empty($item['custom_content'])): ?>
          <span style="color:var(--clr-muted);font-style:italic">
            · <?= e(mb_strimwidth($item['custom_content'], 0, 80, '…')) ?>
          </span>
        <?php endif; ?>
      </div>
    </div>

    <!-- Item actions -->
    <?php if ($item['status'] === 'pending' && $enrollment['status'] === 'active'): ?>
    <div style="display:flex;gap:.3rem;flex-shrink:0">
      <button class="btn btn-sm btn-secondary"
              onclick="toggleEl('reschedule-<?= $panelId ?>')"
              title="Reschedule">📅</button>
      <button class="btn btn-sm btn-secondary"
              onclick="toggleEl('skip-<?= $panelId ?>')"
              style="color:#dc2626;border-color:#fca5a5" title="Skip">✕</button>
    </div>
    <?php endif; ?>
  </div>

  <!-- Reschedule panel -->
  <?php if ($item['status'] === 'pending'): ?>
  <div class="panel-collapse" id="reschedule-<?= $panelId ?>">
    <form method="POST" style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:flex-end">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="reschedule_item">
      <input type="hidden" name="item_id" value="<?= $item['id'] ?>">
      <input type="hidden" name="enrollment_id" value="<?= $enrollmentId ?>">
      <input type="hidden" name="patient_id" value="<?= $patientId ?>">
      <label style="font-size:.8rem;font-weight:600">
        New date &amp; time
        <input type="datetime-local" name="new_date" required
               value="<?= date('Y-m-d\TH:i', strtotime($item['scheduled_for'])) ?>">
      </label>
      <label style="font-size:.8rem;font-weight:600;flex:1;min-width:150px">
        Note (optional)
        <input type="text" name="note" placeholder="Reason for rescheduling…">
      </label>
      <button type="submit" class="btn btn-sm btn-primary">Save</button>
      <button type="button" class="btn btn-sm btn-secondary"
              onclick="toggleEl('reschedule-<?= $panelId ?>')">Cancel</button>
    </form>
  </div>

  <!-- Skip panel -->
  <div class="panel-collapse" id="skip-<?= $panelId ?>">
    <form method="POST" style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:flex-end">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="skip_item">
      <input type="hidden" name="item_id" value="<?= $item['id'] ?>">
      <input type="hidden" name="enrollment_id" value="<?= $enrollmentId ?>">
      <input type="hidden" name="patient_id" value="<?= $patientId ?>">
      <label style="font-size:.8rem;font-weight:600;flex:1;min-width:200px">
        Reason (optional)
        <input type="text" name="reason" placeholder="Why skipping this step…">
      </label>
      <button type="submit" class="btn btn-sm"
              style="background:#dc2626;color:#fff;border-color:#dc2626">Skip this item</button>
      <button type="button" class="btn btn-sm btn-secondary"
              onclick="toggleEl('skip-<?= $panelId ?>')">Cancel</button>
    </form>
  </div>
  <?php endif; ?>

  <?php endforeach; // items in group ?>
  <?php endforeach; // groups ?>
<?php endif; ?>

<?php endif; // end enrollment timeline view ?>


<script>
function toggleEl(id) {
  const el = document.getElementById(id);
  if (!el) return;
  const isCollapse = el.classList.contains('panel-collapse');
  if (isCollapse) el.classList.toggle('open');
  else el.style.display = el.style.display === 'none' ? 'block' : 'none';
}
// Type-specific field switching for custom item form
function switchCustomType(type) {
  ['task','notification','visit','questionnaire'].forEach(function(t) {
    var el = document.getElementById('custom-fields-' + t);
    if (el) el.classList.toggle('show', t === type);
  });
}

// Dynamic end-date preview for protocol extension form
(function() {
  var sel = document.querySelector('[name="extend_days"]');
  var prev = document.getElementById('new-end-preview');
  if (!sel || !prev) return;
  var endBase = <?= !empty($enrollment['end_date']) ? ('"' . $enrollment['end_date'] . '"') : 'null' ?>;
  if (!endBase) return;
  sel.addEventListener('change', function() {
    var d = new Date(endBase);
    d.setDate(d.getDate() + parseInt(this.value, 10));
    prev.textContent = d.toLocaleDateString('en-GB', {day:'2-digit',month:'short',year:'numeric'});
  });
})();

function selectProto(id, name, isMismatch) {
  document.getElementById('selected-proto-id').value = id;
  document.getElementById('selected-proto-name').textContent = name;
  const warn = document.getElementById('mismatch-warning');
  if (warn) warn.style.display = isMismatch ? 'block' : 'none';
  document.getElementById('enroll-confirm').style.display = 'block';
  document.getElementById('enroll-confirm').scrollIntoView({ behavior:'smooth' });
}
</script>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
