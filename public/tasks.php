<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireLogin();
$user = currentUser();
$uid  = (int)$user['id'];
$isStaff   = in_array($user['role'], ['admin', 'doctor', 'nurse', 'app', 'ma'], true);
$isPatient = $user['role'] === 'patient';

// ── POST handler ─────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    // ── Tasks ──────────────────────────────────────────────────────────────
    if ($action === 'create_task' && $isStaff) {
        $assignTo = (int)$_POST['assigned_to'];
        if (!$assignTo) $assignTo = $uid;           // default: self
        $due = $_POST['due_at'] ?? '';
        if ($due) $due = date('Y-m-d H:i:s', strtotime($due));
        TaskService::create([
            'title'       => trim($_POST['title'] ?? ''),
            'description' => trim($_POST['description'] ?? ''),
            'category'    => $_POST['category'] ?? 'general',
            'assigned_to' => $assignTo,
            'assigned_by' => $uid,
            'patient_id'  => (int)($_POST['patient_id'] ?? 0) ?: null,
            'due_at'      => $due ?: null,
            'priority'    => $_POST['priority'] ?? 'normal',
        ]);
        flash('success', 'Task created.');
        redirect('/public/tasks.php?tab=tasks');

    } elseif ($action === 'complete_task') {
        $notes = trim($_POST['notes'] ?? '');
        TaskService::complete((int)$_POST['task_id'], $uid, $notes);
        flash('success', 'Task marked as completed.');
        redirect('/public/tasks.php?tab=tasks&filter=' . ($_GET['filter'] ?? 'mine'));

    } elseif ($action === 'cancel_task' && $isStaff) {
        TaskService::cancel((int)$_POST['task_id']);
        flash('success', 'Task cancelled.');
        redirect('/public/tasks.php?tab=tasks');

    } elseif ($action === 'start_task') {
        TaskService::startProgress((int)$_POST['task_id']);
        redirect('/public/tasks.php?tab=tasks&filter=' . ($_GET['filter'] ?? 'mine'));

    // ── Notifications ──────────────────────────────────────────────────────
    } elseif ($action === 'create_notification' && $isStaff) {
        $channels = array_intersect(
            (array)($_POST['channels'] ?? ['message']),
            ['message', 'email', 'sms']
        );
        if (empty($channels)) $channels = ['message'];

        $scheduledAt = date('Y-m-d H:i:s', strtotime($_POST['scheduled_at'] ?? 'now'));

        NotificationScheduleService::schedule([
            'title'                => trim($_POST['title'] ?? ''),
            'message'              => trim($_POST['message'] ?? ''),
            'recipient_id'         => (int)$_POST['recipient_id'],
            'patient_id'           => (int)($_POST['patient_id'] ?? 0) ?: null,
            'created_by'           => $uid,
            'channels'             => $channels,
            'scheduled_at'         => $scheduledAt,
            'recurrence'           => $_POST['recurrence'] ?? 'none',
            'recurrence_interval'  => (int)($_POST['recurrence_interval'] ?? 1),
            'recurrence_unit'      => $_POST['recurrence_unit'] ?? 'day',
            'recurrence_end'       => $_POST['recurrence_end'] ?? '',
        ]);
        flash('success', 'Notification scheduled.');
        redirect('/public/tasks.php?tab=notifications');

    } elseif ($action === 'cancel_notification' && $isStaff) {
        NotificationScheduleService::cancel((int)$_POST['schedule_id']);
        flash('success', 'Notification cancelled.');
        redirect('/public/tasks.php?tab=notifications');

    } elseif ($action === 'pause_notification' && $isStaff) {
        NotificationScheduleService::pause((int)$_POST['schedule_id']);
        flash('success', 'Notification paused.');
        redirect('/public/tasks.php?tab=notifications');

    } elseif ($action === 'resume_notification' && $isStaff) {
        NotificationScheduleService::resume((int)$_POST['schedule_id']);
        flash('success', 'Notification resumed.');
        redirect('/public/tasks.php?tab=notifications');
    }
}

// ── Data ─────────────────────────────────────────────────────────────────
$tab    = $_GET['tab']    ?? 'tasks';
$filter = $_GET['filter'] ?? 'mine';      // mine | patients | overdue | completed
$nsFilter = $_GET['ns_filter'] ?? 'active'; // active | paused | completed | all

// Tasks data
$myTasks      = [];
$patientTasks = [];
$overdueTasks = [];
$completedTasks = [];

if ($isPatient) {
    $myTasks = TaskService::forUser($uid, 'active');
    $completedTasks = TaskService::forUser($uid, 'completed');
} else {
    $myTasks      = TaskService::forUser($uid, 'active');
    $patientTasks = TaskService::byCreator($uid, 'active');
    $overdueTasks = TaskService::overdue($uid);
    $completedTasks = TaskService::forUser($uid, 'completed');
}

$taskList = match($filter) {
    'patients' => $patientTasks,
    'overdue'  => $overdueTasks,
    'completed'=> $completedTasks,
    default    => $myTasks,
};

// Notifications data (staff only)
$notifList = $isStaff ? NotificationScheduleService::forCreator($uid, $nsFilter) : [];

// People for dropdowns (staff only)
$staffList    = [];
$patientsList = [];
if ($isStaff) {
    $staffList = DB::query(
        "SELECT id, full_name, role FROM users
         WHERE role IN ('doctor','nurse','app','ma','admin') AND is_active=1 AND id!=?
         ORDER BY full_name",
        [$uid]
    );
    $patientsList = DB::query(
        "SELECT u.id, u.full_name
         FROM users u
         JOIN patient_profiles pp ON pp.user_id=u.id
         WHERE u.role='patient' AND u.is_active=1
           AND (pp.assigned_doctor=? OR ?='admin')
         ORDER BY u.full_name",
        [$uid, $user['role']]
    );
}

$pageTitle  = 'Tasks & Notifications';
$activePage = 'tasks';
include __DIR__ . '/../includes/layout_header.php';

// Count badges for tabs
$myCount      = count($myTasks);
$overdueCount = count($overdueTasks);
$notifActive  = NotificationScheduleService::activeCount($uid);
?>

<style>
/* ── Layout ─────────────────────────────────────────────── */
.page-tabs {
  display:flex;gap:.375rem;margin-bottom:1.5rem;
  border-bottom:2px solid var(--clr-border);padding-bottom:0;
}
.page-tab {
  padding:.5rem 1.1rem;border-radius:.5rem .5rem 0 0;font-size:.875rem;
  font-weight:600;text-decoration:none;color:var(--clr-muted);
  border:1px solid transparent;border-bottom:none;margin-bottom:-2px;
  transition:all .15s;position:relative;
}
.page-tab.active {
  color:var(--clr-primary);border-color:var(--clr-border);
  background:var(--clr-surface);border-bottom:2px solid var(--clr-surface);
}
.page-tab:hover:not(.active) { color:var(--clr-text);background:#f8fafc }

/* ── Filter bar ─────────────────────────────────────────── */
.filter-bar { display:flex;gap:.375rem;flex-wrap:wrap;margin-bottom:1.25rem;align-items:center }
.filter-pill {
  padding:.3rem .85rem;border-radius:9999px;font-size:.8rem;font-weight:600;
  border:1px solid var(--clr-border);background:var(--clr-surface);
  color:var(--clr-muted);text-decoration:none;transition:all .15s;
}
.filter-pill.active,.filter-pill:hover {
  background:var(--clr-primary);color:#fff;border-color:var(--clr-primary);
}

/* ── Create panel ───────────────────────────────────────── */
.create-panel {
  display:none;background:#f0f9ff;border:1px solid #bae6fd;
  border-radius:var(--radius);padding:1.5rem;margin-bottom:1.5rem;
}
.create-panel.open { display:block }

/* ── Task cards ─────────────────────────────────────────── */
.task-card {
  background:var(--clr-surface);border:1px solid var(--clr-border);
  border-radius:var(--radius);overflow:hidden;margin-bottom:.5rem;
  display:flex;
}
.task-priority-bar { width:4px;flex-shrink:0 }
.task-body { padding:.85rem 1rem;flex:1;min-width:0 }
.task-title { font-weight:700;font-size:.92rem;margin-bottom:.2rem }
.task-meta  { font-size:.78rem;color:var(--clr-muted);display:flex;flex-wrap:wrap;gap:.6rem;margin-bottom:.4rem }
.task-actions { display:flex;gap:.4rem;flex-wrap:wrap;margin-top:.6rem }

/* ── Notif cards ─────────────────────────────────────────── */
.notif-card {
  background:var(--clr-surface);border:1px solid var(--clr-border);
  border-radius:var(--radius);padding:.85rem 1rem;margin-bottom:.5rem;
}

/* ── Status chips ───────────────────────────────────────── */
.chip {
  display:inline-flex;align-items:center;padding:.1rem .5rem;
  border-radius:9999px;font-size:.7rem;font-weight:700;
}

/* ── Recurrence toggle ──────────────────────────────────── */
#recurrence-extra { display:none }
#recurrence-extra.show { display:grid }

/* ── Channel checkboxes ─────────────────────────────────── */
.channel-row {
  display:flex;align-items:center;gap:1.25rem;flex-wrap:wrap;
  background:#fff;border:1px solid var(--clr-border);border-radius:.5rem;
  padding:.5rem .85rem;
}
.channel-row label {
  display:flex;align-items:center;gap:.4rem;font-size:.83rem;
  font-weight:600;cursor:pointer;margin:0;
}

/* ── Overdue highlight ──────────────────────────────────── */
.overdue-glow { box-shadow:0 0 0 2px #fca5a5 }
</style>

<!-- ── Page header ────────────────────────────────────────────────────────── -->
<div style="display:flex;align-items:center;justify-content:space-between;
            flex-wrap:wrap;gap:.75rem;margin-bottom:1rem">
  <div>
    <h2 style="font-size:1.15rem;font-weight:700;margin:0">📋 Tasks &amp; Notifications</h2>
    <p class="text-muted" style="font-size:.82rem;margin:.15rem 0 0">
      <?= $myCount ?> active task<?= $myCount !== 1 ? 's' : '' ?>
      <?php if ($overdueCount): ?>
        &nbsp;·&nbsp;<span style="color:#dc2626;font-weight:700"><?= $overdueCount ?> overdue</span>
      <?php endif; ?>
      <?php if ($isStaff && $notifActive): ?>
        &nbsp;·&nbsp;<?= $notifActive ?> active notification<?= $notifActive !== 1 ? 's' : '' ?>
      <?php endif; ?>
    </p>
  </div>
  <?php if ($isStaff): ?>
  <div style="display:flex;gap:.5rem">
    <button class="btn btn-primary" onclick="openPanel('create-task-panel','create-notif-panel')">
      + New Task
    </button>
    <button class="btn btn-secondary" onclick="openPanel('create-notif-panel','create-task-panel')">
      🔔 Schedule Notification
    </button>
  </div>
  <?php endif; ?>
</div>

<!-- ── Create Task Panel ──────────────────────────────────────────────────── -->
<?php if ($isStaff): ?>
<div class="create-panel" id="create-task-panel">
  <div style="font-weight:700;font-size:.9rem;margin-bottom:1rem">📋 New Task</div>
  <form method="POST">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="create_task">
    <div class="form-grid">

      <label style="grid-column:span 2">
        <span>Title <span style="color:var(--clr-danger)">*</span></span>
        <input type="text" name="title" required maxlength="255"
               placeholder="e.g. Review lab results for Patient X">
      </label>

      <label>
        <span>Assign to <span style="color:var(--clr-danger)">*</span></span>
        <select name="assigned_to" id="task-assign-to" onchange="updateTaskPatient(this)">
          <option value="<?= $uid ?>" selected>👤 Myself</option>
          <?php if ($patientsList): ?>
          <optgroup label="── Patients ──">
            <?php foreach ($patientsList as $p): ?>
              <option value="<?= $p['id'] ?>" data-is-patient="1">
                🧑‍⚕️ <?= e($p['full_name']) ?>
              </option>
            <?php endforeach; ?>
          </optgroup>
          <?php endif; ?>
          <?php if ($staffList): ?>
          <optgroup label="── Staff ──">
            <?php foreach ($staffList as $s): ?>
              <option value="<?= $s['id'] ?>">
                <?= e($s['full_name']) ?> (<?= roleAbbr($s['role']) ?>)
              </option>
            <?php endforeach; ?>
          </optgroup>
          <?php endif; ?>
        </select>
      </label>

      <label id="task-patient-ctx-wrap">
        Patient Context
        <select name="patient_id" id="task-patient-ctx">
          <option value="">— None —</option>
          <?php foreach ($patientsList as $p): ?>
            <option value="<?= $p['id'] ?>"><?= e($p['full_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>

      <label>
        Category
        <select name="category">
          <?php foreach (TaskService::CATEGORIES as $key => $cat): ?>
            <option value="<?= $key ?>"><?= $cat['icon'] ?> <?= $cat['label'] ?></option>
          <?php endforeach; ?>
        </select>
      </label>

      <label>
        Priority
        <select name="priority">
          <option value="low">⚪ Low</option>
          <option value="normal" selected>🔵 Normal</option>
          <option value="high">🟠 High</option>
          <option value="urgent">🔴 Urgent</option>
        </select>
      </label>

      <label>
        Due Date / Time
        <input type="datetime-local" name="due_at"
               min="<?= date('Y-m-d\TH:i') ?>">
      </label>

      <label style="grid-column:span 2">
        Description
        <textarea name="description" rows="2"
                  placeholder="Additional details or instructions…"></textarea>
      </label>
    </div>
    <div style="display:flex;gap:.5rem;justify-content:flex-end;margin-top:1rem">
      <button type="button" class="btn btn-secondary"
              onclick="closePanel('create-task-panel')">Cancel</button>
      <button type="submit" class="btn btn-primary">Create Task</button>
    </div>
  </form>
</div>

<!-- ── Create Notification Panel ─────────────────────────────────────────── -->
<div class="create-panel" id="create-notif-panel">
  <div style="font-weight:700;font-size:.9rem;margin-bottom:1rem">🔔 Schedule a Notification</div>
  <form method="POST">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="create_notification">
    <div class="form-grid">

      <label style="grid-column:span 2">
        <span>Title <span style="color:var(--clr-danger)">*</span></span>
        <input type="text" name="title" required maxlength="255"
               placeholder="e.g. Daily medication reminder">
      </label>

      <label>
        <span>Send to <span style="color:var(--clr-danger)">*</span></span>
        <select name="recipient_id" required>
          <option value="">— Select recipient —</option>
          <?php if ($patientsList): ?>
          <optgroup label="── Patients ──">
            <?php foreach ($patientsList as $p): ?>
              <option value="<?= $p['id'] ?>">🧑‍⚕️ <?= e($p['full_name']) ?></option>
            <?php endforeach; ?>
          </optgroup>
          <?php endif; ?>
          <optgroup label="── Staff ──">
            <option value="<?= $uid ?>">👤 Myself</option>
            <?php foreach ($staffList as $s): ?>
              <option value="<?= $s['id'] ?>"><?= e($s['full_name']) ?> (<?= roleAbbr($s['role']) ?>)</option>
            <?php endforeach; ?>
          </optgroup>
        </select>
      </label>

      <label>
        Patient Context
        <select name="patient_id">
          <option value="">— None —</option>
          <?php foreach ($patientsList as $p): ?>
            <option value="<?= $p['id'] ?>"><?= e($p['full_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>

      <label>
        <span>Send on <span style="color:var(--clr-danger)">*</span></span>
        <input type="datetime-local" name="scheduled_at" required
               min="<?= date('Y-m-d\TH:i') ?>"
               value="<?= date('Y-m-d\TH:i', strtotime('+1 hour')) ?>">
      </label>

      <label>
        Repeat
        <select name="recurrence" id="recurrence-select"
                onchange="toggleRecurrence(this.value)">
          <option value="none">One-time (no repeat)</option>
          <option value="daily">Daily</option>
          <option value="weekly">Weekly</option>
          <option value="monthly">Monthly</option>
          <option value="custom">Custom interval</option>
        </select>
      </label>

      <!-- Recurrence details (hidden unless repeat != none) -->
      <div id="recurrence-extra" class="form-grid"
           style="grid-column:span 2;gap:.75rem;margin-top:-.25rem">
        <label>
          Every
          <div style="display:flex;gap:.5rem;align-items:center">
            <input type="number" name="recurrence_interval" value="1" min="1" max="365"
                   style="width:80px">
            <select name="recurrence_unit" id="recurrence-unit-sel">
              <option value="day">Day(s)</option>
              <option value="week">Week(s)</option>
              <option value="month">Month(s)</option>
            </select>
          </div>
        </label>
        <label>
          Stop repeating on
          <input type="date" name="recurrence_end">
        </label>
      </div>

      <label style="grid-column:span 2">
        <span>Message <span style="color:var(--clr-danger)">*</span></span>
        <textarea name="message" rows="3" required
                  placeholder="The message content to send to the recipient…"></textarea>
      </label>
    </div>

    <!-- Channel selection -->
    <div style="margin-top:.75rem">
      <div style="font-size:.8rem;font-weight:700;text-transform:uppercase;
                  letter-spacing:.04em;color:var(--clr-muted);margin-bottom:.4rem">
        Delivery channels
      </div>
      <div class="channel-row">
        <label><input type="checkbox" name="channels[]" value="message" checked>
          💬 In-App Message</label>
        <label><input type="checkbox" name="channels[]" value="email" checked>
          📧 Email</label>
        <label><input type="checkbox" name="channels[]" value="sms">
          📱 SMS</label>
      </div>
    </div>

    <div style="display:flex;gap:.5rem;justify-content:flex-end;margin-top:1rem">
      <button type="button" class="btn btn-secondary"
              onclick="closePanel('create-notif-panel')">Cancel</button>
      <button type="submit" class="btn btn-primary">Schedule Notification</button>
    </div>
  </form>
</div>
<?php endif; ?>

<!-- ── Tabs ────────────────────────────────────────────────────────────────── -->
<div class="page-tabs">
  <a href="?tab=tasks&filter=<?= $filter ?>"
     class="page-tab <?= $tab === 'tasks' ? 'active' : '' ?>">
    📋 Tasks
    <?php if ($myCount > 0): ?>
      <span class="badge" style="margin-left:.3rem"><?= $myCount ?></span>
    <?php endif; ?>
  </a>
  <?php if ($isStaff): ?>
  <a href="?tab=notifications&ns_filter=<?= $nsFilter ?>"
     class="page-tab <?= $tab === 'notifications' ? 'active' : '' ?>">
    🔔 Notifications
    <?php if ($notifActive > 0): ?>
      <span class="badge" style="margin-left:.3rem"><?= $notifActive ?></span>
    <?php endif; ?>
  </a>
  <?php endif; ?>
</div>

<!-- ═══════════════════ TASKS TAB ══════════════════════════════════════════ -->
<?php if ($tab === 'tasks'): ?>

  <!-- Filter pills -->
  <div class="filter-bar">
    <a href="?tab=tasks&filter=mine"
       class="filter-pill <?= $filter === 'mine' ? 'active' : '' ?>">
      My Tasks <?= $myCount ? "({$myCount})" : '' ?>
    </a>
    <?php if ($isStaff): ?>
    <a href="?tab=tasks&filter=patients"
       class="filter-pill <?= $filter === 'patients' ? 'active' : '' ?>">
      Patient Tasks <?= count($patientTasks) ? '(' . count($patientTasks) . ')' : '' ?>
    </a>
    <?php if ($overdueCount): ?>
    <a href="?tab=tasks&filter=overdue"
       class="filter-pill <?= $filter === 'overdue' ? 'active' : '' ?>"
       style="color:#dc2626;border-color:#fca5a5">
      ⚠️ Overdue (<?= $overdueCount ?>)
    </a>
    <?php endif; ?>
    <?php endif; ?>
    <a href="?tab=tasks&filter=completed"
       class="filter-pill <?= $filter === 'completed' ? 'active' : '' ?>">
      Completed
    </a>
  </div>

  <!-- Task list -->
  <?php if (empty($taskList)): ?>
    <div class="card" style="text-align:center;padding:2.5rem;color:var(--clr-muted)">
      <div style="font-size:2.5rem;margin-bottom:.75rem">✅</div>
      <div style="font-weight:600">No tasks here</div>
      <div style="font-size:.85rem;margin-top:.25rem">
        <?= $isStaff ? 'Create a task using the button above.' : 'No tasks assigned to you right now.' ?>
      </div>
    </div>
  <?php else: ?>
    <?php foreach ($taskList as $task):
      $overdue  = TaskService::isOverdue($task);
      $priColor = TaskService::priorityColor($task['priority']);
      $priBg    = TaskService::priorityBg($task['priority']);
      $statColor= TaskService::statusColor($task['status']);
      $catIcon  = TaskService::categoryIcon($task['category']);
      $taskId   = 'task-' . $task['id'];
    ?>
    <div class="task-card <?= $overdue ? 'overdue-glow' : '' ?>">
      <div class="task-priority-bar" style="background:<?= $priColor ?>"></div>
      <div class="task-body">

        <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:.5rem">
          <div style="flex:1;min-width:0">
            <div class="task-title">
              <?= $catIcon ?> <?= e($task['title']) ?>
              <?php if ($overdue): ?>
                <span style="font-size:.7rem;background:#fee2e2;color:#dc2626;
                             padding:.1rem .45rem;border-radius:9999px;font-weight:700;
                             vertical-align:middle">⚠️ Overdue</span>
              <?php endif; ?>
            </div>
            <div class="task-meta">
              <span class="chip" style="background:<?= $priBg ?>;color:<?= $priColor ?>">
                <?= TaskService::priorityLabel($task['priority']) ?>
              </span>
              <span class="chip" style="background:#f1f5f9;color:<?= $statColor ?>">
                <?= TaskService::statusLabel($task['status']) ?>
              </span>
              <?php if ($task['due_at']): ?>
                <span title="Due date">
                  📅 <?= date('d M Y H:i', strtotime($task['due_at'])) ?>
                </span>
              <?php endif; ?>
              <?php if ($task['patient_name']): ?>
                <span>👤 <?= e($task['patient_name']) ?></span>
              <?php endif; ?>
              <?php if ($task['assigned_to_name'] && $task['assigned_to'] != $uid): ?>
                <span>→ <?= e($task['assigned_to_name']) ?></span>
              <?php elseif ($task['assigned_by_name'] && $task['assigned_by'] != $uid): ?>
                <span>From: <?= e($task['assigned_by_name']) ?></span>
              <?php endif; ?>
              <span style="color:#94a3b8">
                <?= TaskService::categoryLabel($task['category']) ?>
              </span>
            </div>

            <?php if ($task['description']): ?>
              <div style="font-size:.82rem;color:var(--clr-text);
                          background:#f8fafc;padding:.35rem .6rem;
                          border-radius:.375rem;margin-bottom:.4rem">
                <?= nl2br(e(mb_strimwidth($task['description'], 0, 200, '…'))) ?>
              </div>
            <?php endif; ?>

            <?php if ($task['status'] === 'completed'): ?>
              <div style="font-size:.78rem;color:#059669">
                ✅ Completed <?= date('d M Y H:i', strtotime($task['completed_at'])) ?>
                <?= $task['completed_by_name'] ? ' by ' . e($task['completed_by_name']) : '' ?>
                <?php if ($task['notes']): ?>
                  — <?= e(mb_strimwidth($task['notes'], 0, 100, '…')) ?>
                <?php endif; ?>
              </div>
            <?php endif; ?>
          </div>
        </div>

        <!-- Action buttons -->
        <?php if (!in_array($task['status'], ['completed', 'cancelled'])): ?>
        <div class="task-actions">
          <?php if ($task['status'] === 'pending'): ?>
            <form method="POST" style="display:inline">
              <?= csrfField() ?>
              <input type="hidden" name="action" value="start_task">
              <input type="hidden" name="task_id" value="<?= $task['id'] ?>">
              <button class="btn btn-sm btn-secondary">▶️ Start</button>
            </form>
          <?php endif; ?>

          <button class="btn btn-sm btn-primary"
                  onclick="toggleInlineForm('done-<?= $taskId ?>')">
            ✅ Complete
          </button>

          <?php if ($isStaff): ?>
            <button class="btn btn-sm btn-secondary"
                    onclick="toggleInlineForm('cancel-<?= $taskId ?>')"
                    style="color:#dc2626;border-color:#fca5a5">
              ✕ Cancel
            </button>
          <?php endif; ?>
        </div>

        <!-- Complete inline form -->
        <div id="done-<?= $taskId ?>" class="inline-form-panel" style="display:none;
             margin-top:.5rem;background:#f0fdf4;border:1px solid #86efac;
             border-radius:.5rem;padding:.75rem">
          <form method="POST">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="complete_task">
            <input type="hidden" name="task_id" value="<?= $task['id'] ?>">
            <label style="font-size:.82rem;font-weight:600;margin-bottom:.35rem">
              Completion note (optional)
              <textarea name="notes" rows="1"
                        placeholder="Any notes on completion…" style="margin-top:.25rem"></textarea>
            </label>
            <div style="display:flex;gap:.4rem;justify-content:flex-end;margin-top:.4rem">
              <button type="button" class="btn btn-sm btn-secondary"
                      onclick="toggleInlineForm('done-<?= $taskId ?>')">Back</button>
              <button type="submit" class="btn btn-sm btn-primary">Mark Complete</button>
            </div>
          </form>
        </div>

        <?php if ($isStaff): ?>
        <!-- Cancel confirm -->
        <div id="cancel-<?= $taskId ?>" class="inline-form-panel" style="display:none;
             margin-top:.5rem;background:#fef2f2;border:1px solid #fca5a5;
             border-radius:.5rem;padding:.75rem">
          <div style="font-size:.85rem;font-weight:600;margin-bottom:.5rem">Cancel this task?</div>
          <form method="POST" style="display:inline">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="cancel_task">
            <input type="hidden" name="task_id" value="<?= $task['id'] ?>">
            <div style="display:flex;gap:.4rem;justify-content:flex-end">
              <button type="button" class="btn btn-sm btn-secondary"
                      onclick="toggleInlineForm('cancel-<?= $taskId ?>')">Back</button>
              <button type="submit" class="btn btn-sm"
                      style="background:#dc2626;color:#fff;border-color:#dc2626">Confirm</button>
            </div>
          </form>
        </div>
        <?php endif; ?>
        <?php endif; ?>

      </div><!-- /task-body -->
    </div><!-- /task-card -->
    <?php endforeach; ?>
  <?php endif; ?>

<?php endif; // end tasks tab ?>


<!-- ═══════════════════ NOTIFICATIONS TAB ═════════════════════════════════ -->
<?php if ($tab === 'notifications' && $isStaff): ?>

  <!-- Filter pills -->
  <div class="filter-bar">
    <?php foreach ([
      'active'    => 'Active',
      'paused'    => 'Paused',
      'completed' => 'Sent / Completed',
      'all'       => 'All',
    ] as $f => $lbl): ?>
      <a href="?tab=notifications&ns_filter=<?= $f ?>"
         class="filter-pill <?= $nsFilter === $f ? 'active' : '' ?>"><?= $lbl ?></a>
    <?php endforeach; ?>
  </div>

  <?php if (empty($notifList)): ?>
    <div class="card" style="text-align:center;padding:2.5rem;color:var(--clr-muted)">
      <div style="font-size:2.5rem;margin-bottom:.75rem">🔔</div>
      <div style="font-weight:600">No scheduled notifications</div>
      <div style="font-size:.85rem;margin-top:.25rem">
        Use the "Schedule Notification" button to create one.
      </div>
    </div>
  <?php else: ?>
    <?php foreach ($notifList as $ns):
      $statusColor = NotificationScheduleService::statusColor($ns['status']);
      $isPast      = strtotime($ns['scheduled_at']) < time() && $ns['status'] === 'active';
    ?>
    <div class="notif-card">
      <div style="display:flex;align-items:flex-start;justify-content:space-between;
                  flex-wrap:wrap;gap:.75rem">
        <div style="flex:1;min-width:200px">
          <div style="display:flex;align-items:center;gap:.5rem;flex-wrap:wrap;margin-bottom:.3rem">
            <span class="chip" style="background:<?= $statusColor ?>20;color:<?= $statusColor ?>">
              <?= ucfirst($ns['status']) ?>
            </span>
            <span style="font-size:.78rem;color:var(--clr-muted)">
              <?= NotificationScheduleService::channelIcons($ns['channels']) ?>
            </span>
            <?php if ($ns['recurrence'] !== 'none'): ?>
              <span style="font-size:.7rem;background:#ede9fe;color:#7c3aed;
                           padding:.1rem .5rem;border-radius:9999px;font-weight:600">
                🔁 <?= NotificationScheduleService::recurrenceLabel($ns) ?>
              </span>
            <?php endif; ?>
          </div>

          <div style="font-weight:700;font-size:.92rem;margin-bottom:.15rem">
            <?= e($ns['title']) ?>
          </div>

          <div style="font-size:.8rem;color:var(--clr-muted);display:flex;flex-wrap:wrap;gap:.65rem;margin-bottom:.4rem">
            <span>👤 <?= e($ns['recipient_name']) ?></span>
            <?php if ($ns['patient_name']): ?>
              <span>🧑‍⚕️ Re: <?= e($ns['patient_name']) ?></span>
            <?php endif; ?>
            <span>📅 <?= date('d M Y H:i', strtotime($ns['scheduled_at'])) ?></span>
            <?php if ($ns['last_sent_at']): ?>
              <span>Last sent: <?= date('d M Y H:i', strtotime($ns['last_sent_at'])) ?>
                (×<?= $ns['send_count'] ?>)</span>
            <?php endif; ?>
            <?php if ($ns['recurrence_end']): ?>
              <span>Ends: <?= date('d M Y', strtotime($ns['recurrence_end'])) ?></span>
            <?php endif; ?>
          </div>

          <div style="font-size:.82rem;color:var(--clr-text);background:#f8fafc;
                      padding:.35rem .6rem;border-radius:.375rem;max-height:3.2rem;
                      overflow:hidden;text-overflow:ellipsis">
            <?= nl2br(e(mb_strimwidth($ns['message'], 0, 200, '…'))) ?>
          </div>
        </div>

        <!-- Actions -->
        <div style="display:flex;gap:.4rem;flex-wrap:wrap;align-items:flex-start">
          <?php if ($ns['status'] === 'active'): ?>
            <form method="POST" style="display:inline">
              <?= csrfField() ?>
              <input type="hidden" name="action" value="pause_notification">
              <input type="hidden" name="schedule_id" value="<?= $ns['id'] ?>">
              <button class="btn btn-sm btn-secondary">⏸ Pause</button>
            </form>
          <?php elseif ($ns['status'] === 'paused'): ?>
            <form method="POST" style="display:inline">
              <?= csrfField() ?>
              <input type="hidden" name="action" value="resume_notification">
              <input type="hidden" name="schedule_id" value="<?= $ns['id'] ?>">
              <button class="btn btn-sm btn-primary">▶️ Resume</button>
            </form>
          <?php endif; ?>

          <?php if (in_array($ns['status'], ['active', 'paused'])): ?>
            <form method="POST" style="display:inline"
                  onsubmit="return confirm('Cancel this notification schedule?')">
              <?= csrfField() ?>
              <input type="hidden" name="action" value="cancel_notification">
              <input type="hidden" name="schedule_id" value="<?= $ns['id'] ?>">
              <button class="btn btn-sm btn-secondary"
                      style="color:#dc2626;border-color:#fca5a5">✕ Cancel</button>
            </form>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
  <?php endif; ?>

<?php endif; // end notifications tab ?>


<script>
function openPanel(openId, closeId) {
  document.getElementById(closeId)?.classList.remove('open');
  const el = document.getElementById(openId);
  el.classList.toggle('open');
  if (el.classList.contains('open')) {
    el.querySelector('input[type=text],select,input[type=datetime-local]')?.focus();
  }
}
function closePanel(id) { document.getElementById(id).classList.remove('open'); }
function toggleInlineForm(id) {
  const el = document.getElementById(id);
  el.style.display = el.style.display === 'none' ? 'block' : 'none';
}

// Recurrence
function toggleRecurrence(val) {
  const el = document.getElementById('recurrence-extra');
  if (val === 'none') {
    el.classList.remove('show');
    return;
  }
  el.classList.add('show');
  // For daily/weekly/monthly, fix the unit select
  const unitSel = document.getElementById('recurrence-unit-sel');
  if (val === 'daily')   { unitSel.value = 'day';   unitSel.disabled = true; }
  else if (val === 'weekly')  { unitSel.value = 'week';  unitSel.disabled = true; }
  else if (val === 'monthly') { unitSel.value = 'month'; unitSel.disabled = true; }
  else { unitSel.disabled = false; }
}

// If assigning task to a patient, hide the patient context dropdown (auto-filled)
function updateTaskPatient(sel) {
  const isPatient = sel.options[sel.selectedIndex]?.getAttribute('data-is-patient') === '1';
  const ctxWrap   = document.getElementById('task-patient-ctx-wrap');
  const ctxSel    = document.getElementById('task-patient-ctx');
  if (isPatient) {
    ctxSel.value = sel.value;
    ctxWrap.style.opacity = '.45';
    ctxWrap.style.pointerEvents = 'none';
  } else {
    ctxSel.value = '';
    ctxWrap.style.opacity = '1';
    ctxWrap.style.pointerEvents = '';
  }
}
</script>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
