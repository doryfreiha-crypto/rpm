<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireLogin();

$me = currentUser();

// Who are we editing? Self by default; admin may pass ?user_id=X
$targetId = (int)($_GET['user_id'] ?? $me['id']);
$isAdmin  = $me['role'] === 'admin';

// Non-admin can only edit themselves
if (!$isAdmin && $targetId !== (int)$me['id']) {
    flash('error', 'Access denied.');
    redirect('/public/dashboard.php');
}

// Medical staff roles only (not patients)
$medicalRoles = ['admin','doctor','nurse','ma','app'];
if (!in_array($me['role'], $medicalRoles, true)) {
    flash('error', 'Availability management is for clinical staff only.');
    redirect('/public/dashboard.php');
}

// Load target user info
$targetUser = DB::queryOne('SELECT id, full_name, role FROM users WHERE id = ?', [$targetId]);
if (!$targetUser || (!$isAdmin && !in_array($targetUser['role'], $medicalRoles, true))) {
    flash('error', 'User not found.');
    redirect('/public/dashboard.php');
}

// ── POST handlers ─────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'save_schedule') {
        $days = [];
        for ($d = 0; $d <= 6; $d++) {
            $days[] = [
                'day_of_week'  => $d,
                'is_available' => isset($_POST['avail'][$d]) ? 1 : 0,
                'start_time'   => $_POST['start'][$d] ?? '08:00',
                'end_time'     => $_POST['end'][$d]   ?? '17:00',
            ];
        }
        AvailabilityService::saveWeeklySchedule($targetId, $days);
        auditLog('update_availability', 'provider_availability', $targetId);
        flash('success', 'Weekly schedule saved.');
        redirect('/public/availability.php?user_id=' . $targetId);

    } elseif ($action === 'save_exception') {
        $date = trim($_POST['exception_date'] ?? '');
        if (!$date || !strtotime($date)) {
            flash('error', 'Invalid date.');
        } else {
            AvailabilityService::saveException($targetId, [
                'exception_date' => $date,
                'is_available'   => isset($_POST['exc_available']) ? 1 : 0,
                'start_time'     => $_POST['exc_start'] ?? '',
                'end_time'       => $_POST['exc_end']   ?? '',
                'reason'         => $_POST['exc_reason'] ?? '',
            ]);
            auditLog('add_availability_exception', 'provider_availability_exceptions', $targetId);
            flash('success', 'Exception saved.');
        }
        redirect('/public/availability.php?user_id=' . $targetId . '#exceptions');

    } elseif ($action === 'delete_exception') {
        $excId = (int)($_POST['exception_id'] ?? 0);
        AvailabilityService::deleteException($excId, $targetId);
        auditLog('delete_availability_exception', 'provider_availability_exceptions', $excId);
        flash('success', 'Exception removed.');
        redirect('/public/availability.php?user_id=' . $targetId . '#exceptions');
    }
}

// ── Load data ─────────────────────────────────────────────────────────────────
$schedule   = AvailabilityService::getWeeklySchedule($targetId);
$exceptions = AvailabilityService::getAllExceptions($targetId);

$isSelf = ($targetId === (int)$me['id']);

$pageTitle  = $isSelf ? 'My Availability' : 'Availability — ' . $targetUser['full_name'];
$activePage = $isSelf ? 'availability' : 'users';
include __DIR__ . '/../includes/layout_header.php';

$roleLabels = ['doctor'=>'Doctor','nurse'=>'Nurse','ma'=>'Medical Assistant','app'=>'APP','admin'=>'Admin'];

$dayNames = ['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];
?>

<div style="max-width:860px">

  <!-- Header -->
  <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:1.25rem;flex-wrap:wrap;gap:.75rem">
    <div>
      <h2 style="margin:0;font-size:1.25rem;font-weight:700">
        🗓 <?= $isSelf ? 'My Availability' : e($targetUser['full_name']) . ' — Availability' ?>
      </h2>
      <?php if (!$isSelf): ?>
      <div class="text-muted" style="font-size:.84rem;margin-top:.2rem">
        <?= e($roleLabels[$targetUser['role']] ?? ucfirst($targetUser['role'])) ?>
      </div>
      <?php endif; ?>
    </div>
    <?php if ($isAdmin && !$isSelf): ?>
    <a href="<?= APP_PATH ?>/public/admin/users.php" class="btn btn-sm btn-secondary">← Back to Users</a>
    <?php else: ?>
    <a href="<?= APP_PATH ?>/public/dashboard.php" class="btn btn-sm btn-secondary">← Dashboard</a>
    <?php endif; ?>
  </div>

  <!-- ── Weekly schedule ──────────────────────────────────────────────────── -->
  <div class="card" style="margin-bottom:1.25rem">
    <div class="card-title">📅 Weekly Schedule
      <span class="text-muted" style="font-size:.78rem;font-weight:400;margin-left:.5rem">
        Set your regular working hours for each day of the week
      </span>
    </div>

    <form method="POST">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="save_schedule">

      <div style="display:flex;flex-direction:column;gap:.1rem">

        <!-- Column headers -->
        <div style="display:grid;grid-template-columns:2fr 1fr 1.5fr 1.5fr;gap:.75rem;
                    padding:.4rem .5rem;font-size:.75rem;font-weight:700;
                    text-transform:uppercase;letter-spacing:.05em;color:var(--clr-muted);
                    border-bottom:2px solid var(--clr-border)">
          <div>Day</div>
          <div>Available</div>
          <div>Start</div>
          <div>End</div>
        </div>

        <?php foreach ($schedule as $dow => $row):
          $isAvail = (int)$row['is_available'];
          $start   = substr($row['start_time'], 0, 5);
          $end     = substr($row['end_time'],   0, 5);
          $isWe    = ($dow === 0 || $dow === 6);
        ?>
        <div class="avail-row" data-dow="<?= $dow ?>"
             style="display:grid;grid-template-columns:2fr 1fr 1.5fr 1.5fr;gap:.75rem;
                    align-items:center;padding:.55rem .5rem;
                    border-bottom:1px solid var(--clr-border);
                    background:<?= $isWe ? '#f8fafc' : 'transparent' ?>;
                    border-radius:4px">
          <div style="font-weight:<?= $isWe ? '400' : '600' ?>;
                      color:<?= $isWe ? 'var(--clr-muted)' : 'var(--clr-text)' ?>">
            <?= $dayNames[$dow] ?>
          </div>
          <div>
            <label style="display:flex;align-items:center;gap:.45rem;cursor:pointer">
              <input type="checkbox" name="avail[<?= $dow ?>]" value="1"
                     <?= $isAvail ? 'checked' : '' ?>
                     onchange="toggleDay(<?= $dow ?>, this.checked)"
                     style="width:1.1rem;height:1.1rem;accent-color:var(--clr-primary);cursor:pointer">
              <span class="avail-label-<?= $dow ?>" style="font-size:.82rem;
                    color:<?= $isAvail ? 'var(--clr-primary)' : 'var(--clr-muted)' ?>">
                <?= $isAvail ? 'Yes' : 'Off' ?>
              </span>
            </label>
          </div>
          <div>
            <input type="time" name="start[<?= $dow ?>]" value="<?= $start ?>"
                   id="start-<?= $dow ?>"
                   <?= !$isAvail ? 'disabled' : '' ?>
                   style="width:100%;font-size:.85rem;<?= !$isAvail ? 'opacity:.35' : '' ?>">
          </div>
          <div>
            <input type="time" name="end[<?= $dow ?>]" value="<?= $end ?>"
                   id="end-<?= $dow ?>"
                   <?= !$isAvail ? 'disabled' : '' ?>
                   style="width:100%;font-size:.85rem;<?= !$isAvail ? 'opacity:.35' : '' ?>">
          </div>
        </div>
        <?php endforeach; ?>
      </div>

      <div style="margin-top:1rem;display:flex;align-items:center;gap:1rem;flex-wrap:wrap">
        <button type="submit" class="btn btn-primary">💾 Save Schedule</button>
        <button type="button" class="btn btn-sm btn-secondary" onclick="applyPreset('weekdays')">
          Apply Mon–Fri 08:00–17:00
        </button>
        <button type="button" class="btn btn-sm btn-secondary" onclick="applyPreset('clear')">
          Clear All
        </button>
      </div>
    </form>
  </div>

  <!-- ── Date exceptions ──────────────────────────────────────────────────── -->
  <div class="card" id="exceptions">
    <div class="card-title">🚫 Date Exceptions
      <span class="text-muted" style="font-size:.78rem;font-weight:400;margin-left:.5rem">
        Mark specific dates as absent or with custom hours (holidays, on-call days, etc.)
      </span>
    </div>

    <!-- Add exception form -->
    <form method="POST" style="background:#f8fafc;border:1px solid var(--clr-border);
                               border-radius:.5rem;padding:1rem;margin-bottom:1.25rem">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="save_exception">

      <div style="font-weight:600;font-size:.88rem;margin-bottom:.75rem">➕ Add / Update Exception</div>

      <div style="display:grid;grid-template-columns:1fr 1fr 1fr 1fr;gap:.75rem;align-items:end;flex-wrap:wrap">

        <div>
          <label style="font-size:.78rem;font-weight:600;display:block;margin-bottom:.3rem">Date *</label>
          <input type="date" name="exception_date" required
                 min="<?= date('Y-m-d') ?>"
                 style="width:100%">
        </div>

        <div>
          <label style="font-size:.78rem;font-weight:600;display:block;margin-bottom:.3rem">Type</label>
          <select name="exc_available" onchange="toggleExcTimes(this.value)" style="width:100%">
            <option value="0">🚫 Absent / Unavailable</option>
            <option value="1">✅ Available (custom hours)</option>
          </select>
        </div>

        <div id="exc-start-wrap" style="opacity:.35;pointer-events:none">
          <label style="font-size:.78rem;font-weight:600;display:block;margin-bottom:.3rem">Start</label>
          <input type="time" name="exc_start" value="08:00" style="width:100%">
        </div>

        <div id="exc-end-wrap" style="opacity:.35;pointer-events:none">
          <label style="font-size:.78rem;font-weight:600;display:block;margin-bottom:.3rem">End</label>
          <input type="time" name="exc_end" value="17:00" style="width:100%">
        </div>

      </div>

      <div style="margin-top:.75rem;display:flex;align-items:end;gap:.75rem;flex-wrap:wrap">
        <div style="flex:1;min-width:200px">
          <label style="font-size:.78rem;font-weight:600;display:block;margin-bottom:.3rem">Reason <span class="text-muted">(optional)</span></label>
          <input type="text" name="exc_reason" placeholder="e.g. Public holiday, Conference, On-call…"
                 style="width:100%">
        </div>
        <button type="submit" class="btn btn-primary" style="flex-shrink:0">Add Exception</button>
      </div>
    </form>

    <!-- Existing exceptions list -->
    <?php if (empty($exceptions)): ?>
      <p class="text-muted" style="font-size:.85rem;margin:.25rem 0">No exceptions defined.</p>
    <?php else: ?>
      <div style="display:flex;flex-direction:column;gap:.4rem">
        <?php foreach ($exceptions as $exc):
          $past    = strtotime($exc['exception_date']) < strtotime('today');
          $isAvail = (int)$exc['is_available'];
        ?>
        <div style="display:flex;align-items:center;gap:.75rem;flex-wrap:wrap;
                    padding:.55rem .75rem;border-radius:.375rem;
                    background:<?= $past ? '#f8fafc' : ($isAvail ? '#f0fdf4' : '#fff5f5') ?>;
                    border:1px solid <?= $past ? 'var(--clr-border)' : ($isAvail ? '#bbf7d0' : '#fecaca') ?>;
                    <?= $past ? 'opacity:.55' : '' ?>">

          <div style="min-width:90px;font-weight:700;font-size:.88rem">
            <?= date('D d M Y', strtotime($exc['exception_date'])) ?>
          </div>

          <div>
            <?php if ($isAvail): ?>
              <span style="background:#dcfce7;color:#15803d;border-radius:9999px;
                           padding:.15em .6em;font-size:.75rem;font-weight:700">✅ Available</span>
              <?php if ($exc['start_time'] && $exc['end_time']): ?>
                <span style="font-size:.8rem;color:var(--clr-muted);margin-left:.35rem">
                  <?= substr($exc['start_time'],0,5) ?> – <?= substr($exc['end_time'],0,5) ?>
                </span>
              <?php endif; ?>
            <?php else: ?>
              <span style="background:#fee2e2;color:#dc2626;border-radius:9999px;
                           padding:.15em .6em;font-size:.75rem;font-weight:700">🚫 Absent</span>
            <?php endif; ?>
          </div>

          <?php if ($exc['reason']): ?>
          <div style="font-size:.82rem;color:var(--clr-muted);flex:1">
            <?= e($exc['reason']) ?>
          </div>
          <?php endif; ?>

          <?php if (!$past): ?>
          <form method="POST" style="margin:0;margin-left:auto"
                onsubmit="return confirm('Remove this exception?')">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="delete_exception">
            <input type="hidden" name="exception_id" value="<?= $exc['id'] ?>">
            <button type="submit" class="btn btn-sm btn-secondary"
                    style="color:#dc2626;border-color:#fecaca;padding:.2rem .55rem;font-size:.78rem">
              ✕ Remove
            </button>
          </form>
          <?php endif; ?>
        </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

</div>

<script>
function toggleDay(dow, checked) {
  const start = document.getElementById('start-' + dow);
  const end   = document.getElementById('end-'   + dow);
  const label = document.querySelector('.avail-label-' + dow);
  start.disabled = !checked;
  end.disabled   = !checked;
  start.style.opacity = checked ? '1' : '.35';
  end.style.opacity   = checked ? '1' : '.35';
  if (label) {
    label.textContent = checked ? 'Yes' : 'Off';
    label.style.color = checked ? 'var(--clr-primary)' : 'var(--clr-muted)';
  }
}

function applyPreset(preset) {
  const weekdays = [1,2,3,4,5];
  for (let d = 0; d <= 6; d++) {
    const cb    = document.querySelector(`input[name="avail[${d}]"]`);
    const start = document.getElementById('start-' + d);
    const end   = document.getElementById('end-'   + d);
    if (!cb) continue;
    if (preset === 'weekdays') {
      cb.checked = weekdays.includes(d);
      start.value = '08:00';
      end.value   = '17:00';
    } else if (preset === 'clear') {
      cb.checked = false;
    }
    toggleDay(d, cb.checked);
  }
}

function toggleExcTimes(val) {
  const sw = document.getElementById('exc-start-wrap');
  const ew = document.getElementById('exc-end-wrap');
  const on = val === '1';
  sw.style.opacity       = on ? '1' : '.35';
  sw.style.pointerEvents = on ? 'auto' : 'none';
  ew.style.opacity       = on ? '1' : '.35';
  ew.style.pointerEvents = on ? 'auto' : 'none';
}
</script>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
