<?php
// public/dashboard_doctor.php  (included by dashboard.php)
$pageTitle  = 'Doctor Dashboard';
$activePage = 'dashboard';
$myTasks    = TaskService::forUser((int)$user['id'], 'active');
$overdueTasks = TaskService::overdue((int)$user['id']);
include __DIR__ . '/../includes/layout_header.php';
?>

<div style="margin-bottom:1.5rem">
  <h2 style="font-size:1.3rem;font-weight:700">Welcome, Dr. <?= e(explode(' ', $user['full_name'])[0]) ?></h2>
  <p class="text-muted">Here's your overview for today — <?= date('l, d F Y') ?>.</p>
</div>

<div class="stats-grid mb-4">
  <a href="<?= APP_PATH ?>/public/patients.php" class="stat-card stat-card-link">
    <span class="stat-label">My Patients</span>
    <span class="stat-value"><?= count($patients) ?></span>
  </a>
  <a href="<?= APP_PATH ?>/public/alerts.php" class="stat-card stat-card-link <?= count($alerts) ? 'danger' : 'normal' ?>">
    <span class="stat-label">Unread Alerts</span>
    <span class="stat-value"><?= count($alerts) ?></span>
  </a>
  <a href="<?= APP_PATH ?>/public/appointments.php" class="stat-card stat-card-link">
    <span class="stat-label">Today's Appts</span>
    <span class="stat-value"><?= count($todayAppts) ?></span>
  </a>
  <a href="<?= APP_PATH ?>/public/messages.php" class="stat-card stat-card-link">
    <span class="stat-label">Unread Messages</span>
    <span class="stat-value"><?= $unreadMsg ?></span>
  </a>
</div>

<div class="grid-2col">
  <div class="card">
    <div class="card-title flex items-center gap-2" style="justify-content:space-between">
      🔔 Patient Alerts
      <a href="<?= APP_PATH ?>/public/alerts.php" class="btn btn-sm btn-secondary">All Alerts</a>
    </div>
    <?php if (empty($alerts)): ?>
      <p class="text-muted">No unread alerts.</p>
    <?php else: ?>
      <div style="display:flex;flex-direction:column;gap:.5rem">
        <?php foreach (array_slice($alerts, 0, 6) as $a): ?>
        <div style="padding:.6rem .75rem;background:var(--clr-bg);border-radius:var(--radius);font-size:.82rem;border-left:3px solid <?= $a['type']==='critical'?'#ef4444':'#f59e0b' ?>">
          <div style="font-weight:600"><?= e($a['patient_name']) ?> — <?= e($a['message']) ?></div>
          <div class="text-muted"><?= date('d M H:i', strtotime($a['created_at'])) ?>
            &nbsp;<a href="<?= APP_PATH ?>/public/alerts.php?patient=<?= $a['patient_id'] ?>">Acknowledge →</a>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <div class="card">
    <div class="card-title flex items-center gap-2" style="justify-content:space-between">
      📅 Today's Schedule
      <a href="<?= APP_PATH ?>/public/appointments.php" class="btn btn-sm btn-secondary">Manage</a>
    </div>
    <?php if (empty($todayAppts)): ?>
      <p class="text-muted">No appointments today.</p>
    <?php else: ?>
      <div style="display:flex;flex-direction:column;gap:.5rem">
        <?php foreach ($todayAppts as $ap): ?>
        <div style="display:flex;justify-content:space-between;align-items:center;padding:.5rem .75rem;background:var(--clr-bg);border-radius:var(--radius);font-size:.85rem">
          <div>
            <div style="font-weight:600"><?= date('H:i', strtotime($ap['scheduled_at'])) ?> — <?= e($ap['patient_name']) ?></div>
            <div class="text-muted"><?= e($ap['title']) ?> · <?= ucfirst(str_replace('_',' ',$ap['type'])) ?></div>
          </div>
          <span class="badge-status <?= e($ap['status']) ?>"><?= ucfirst($ap['status']) ?></span>
        </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<div class="card mt-4">
  <div class="card-title flex items-center gap-2" style="justify-content:space-between">
    👥 My Patients
    <div class="flex gap-2">
      <input type="text" id="ptSearch" placeholder="Search…" style="width:180px;padding:.35rem .6rem;font-size:.8rem">
      <a href="<?= APP_PATH ?>/public/patients.php" class="btn btn-sm btn-secondary">View All</a>
      <a href="<?= APP_PATH ?>/public/patients_add.php" class="btn btn-sm btn-primary">+ Add</a>
    </div>
  </div>
  <div class="table-wrap">
  <table id="ptTable">
    <thead>
      <tr><th>Name</th><th>Conditions</th><th>Date of Birth</th><th>Alerts</th><th>Actions</th></tr>
    </thead>
    <tbody>
    <?php foreach ($patients as $p): ?>
    <tr>
      <td style="font-weight:500"><?= e($p['full_name']) ?></td>
      <?php
      $condLabels = ['chf'=>'CHF','hypertension'=>'Hypertension','diabetes_t2'=>'Type 2 Diabetes',
                     'copd'=>'COPD','pneumonia'=>'Pneumonia','sepsis'=>'Sepsis','uti'=>'UTI',
                     'aki'=>'AKI','encephalopathy'=>'Encephalopathy / Delirium'];
      $conds = array_filter(array_map('trim', explode(',', $p['conditions'] ?? '')));
      $condStr = implode(', ', array_map(fn($c) => $condLabels[$c] ?? ucfirst(str_replace('_',' ',$c)), $conds));
      ?>
      <td><?= e($condStr ?: '—') ?></td>
      <td><?= $p['date_of_birth'] ? date('d M Y', strtotime($p['date_of_birth'])) : '—' ?></td>
      <td>
        <?php if ($p['unread_alerts'] > 0): ?>
          <span class="badge-status critical"><?= $p['unread_alerts'] ?> alert<?= $p['unread_alerts']>1?'s':'' ?></span>
        <?php else: ?>
          <span class="badge-status normal">Clear</span>
        <?php endif; ?>
      </td>
      <td class="flex gap-2">
        <a href="<?= APP_PATH ?>/public/patients.php?id=<?= $p['id'] ?>" class="btn btn-sm btn-secondary">View</a>
        <a href="<?= APP_PATH ?>/public/vitals.php?patient_id=<?= $p['id'] ?>" class="btn btn-sm btn-secondary">Vitals</a>
      </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</div>

<script>
document.getElementById('ptSearch').addEventListener('input', function() {
  const q = this.value.toLowerCase();
  document.querySelectorAll('#ptTable tbody tr').forEach(tr => {
    tr.style.display = tr.textContent.toLowerCase().includes(q) ? '' : 'none';
  });
});
</script>

<?php if (!empty($myTasks) || !empty($overdueTasks)): ?>
<!-- ── My Tasks widget ── -->
<div class="card" style="margin-top:1.5rem">
  <div style="display:flex;align-items:center;justify-content:space-between;
              padding:.75rem 1rem .5rem;border-bottom:1px solid var(--clr-border)">
    <div style="font-weight:700;font-size:.9rem">
      📋 My Tasks
      <?php if (!empty($overdueTasks)): ?>
        <span style="font-size:.75rem;background:#fee2e2;color:#dc2626;
                     padding:.1rem .45rem;border-radius:9999px;font-weight:700;
                     margin-left:.35rem">⚠️ <?= count($overdueTasks) ?> overdue</span>
      <?php elseif (!empty($myTasks)): ?>
        <span style="font-size:.75rem;background:#dbeafe;color:#2563eb;
                     padding:.1rem .45rem;border-radius:9999px;font-weight:700;
                     margin-left:.35rem"><?= count($myTasks) ?></span>
      <?php endif; ?>
    </div>
    <a href="<?= APP_PATH ?>/public/tasks.php" class="btn btn-sm btn-secondary">View All →</a>
  </div>
  <div style="padding:.5rem 1rem .75rem">
    <?php
    $displayTasks = array_slice(
        array_merge($overdueTasks, array_filter($myTasks, fn($t) => !TaskService::isOverdue($t))),
        0, 6
    );
    foreach ($displayTasks as $task):
      $overdue  = TaskService::isOverdue($task);
      $priColor = TaskService::priorityColor($task['priority']);
    ?>
    <div style="display:flex;align-items:center;gap:.75rem;padding:.5rem 0;
                border-bottom:1px solid var(--clr-border);font-size:.85rem">
      <div style="width:3px;height:2.2rem;background:<?= $priColor ?>;
                  border-radius:2px;flex-shrink:0"></div>
      <div style="flex:1;min-width:0">
        <div style="font-weight:600;<?= $overdue ? 'color:#dc2626' : '' ?>">
          <?= TaskService::categoryIcon($task['category']) ?> <?= e($task['title']) ?>
          <?php if ($task['patient_name']): ?>
            <span style="font-size:.75rem;color:var(--clr-muted);font-weight:400">
              — <?= e($task['patient_name']) ?>
            </span>
          <?php endif; ?>
        </div>
        <div style="font-size:.75rem;color:var(--clr-muted)">
          <?= TaskService::priorityLabel($task['priority']) ?>
          <?php if ($task['due_at']): ?>
            · Due <?= date('d M H:i', strtotime($task['due_at'])) ?>
          <?php endif; ?>
        </div>
      </div>
      <span style="font-size:.75rem;background:#f1f5f9;color:<?= TaskService::statusColor($task['status']) ?>;
                   padding:.15rem .5rem;border-radius:9999px;font-weight:600;flex-shrink:0">
        <?= TaskService::statusLabel($task['status']) ?>
      </span>
    </div>
    <?php endforeach; ?>
    <?php if (count($myTasks) > 6): ?>
      <div style="text-align:center;margin-top:.5rem">
        <a href="<?= APP_PATH ?>/public/tasks.php" style="font-size:.8rem;color:var(--clr-primary)">
          View all <?= count($myTasks) ?> tasks →
        </a>
      </div>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
