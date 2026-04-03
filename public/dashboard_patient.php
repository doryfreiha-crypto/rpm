<?php
// public/dashboard_patient.php  (included by dashboard.php)
$pageTitle  = 'My Dashboard';
$activePage = 'dashboard';

$from7       = date('Y-m-d', strtotime('-7 days'));
$to          = date('Y-m-d H:i:s');
$stats       = VitalService::stats((int)$user['id'], $from7, $to);
$thresh      = PatientService::getThresholds((int)$user['id']);
$dueQuestionnaires    = QuestionnaireService::getDueForPatient((int)$user['id']);
$upcomingTeleconsults = TeleconsultService::upcomingForPatient((int)$user['id']);
$myTasks              = TaskService::forUser((int)$user['id'], 'active');

function vitalCard(string $label, ?string $value, string $unit, string $metric, array $stats, array $thresh, string $href = ''): void {
    if ($value === null) { return; }
    $status   = formatVitalStatus($metric, (float)$value, $thresh);
    $tag      = $href ? 'a' : 'div';
    $hrefAttr = $href ? " href='" . htmlspecialchars($href) . "'" : '';
    $linkCls  = $href ? ' stat-card-link' : '';
    echo "<{$tag} class='stat-card{$linkCls} {$status}'{$hrefAttr}>";
    echo   "<span class='stat-label'>{$label}</span>";
    echo   "<span class='stat-value'>{$value}</span>";
    echo   "<span class='stat-unit'>{$unit}</span>";
    echo "</{$tag}>";
}

include __DIR__ . '/../includes/layout_header.php';
?>

<div style="margin-bottom:1.5rem">
  <h2 style="font-size:1.3rem;font-weight:700">Hello, <?= e(explode(' ', $user['full_name'])[0]) ?> 👋</h2>
  <p class="text-muted">Here's your health summary for the past 7 days.</p>
</div>

<?php if (!empty($upcomingTeleconsults)): ?>
<!-- ── Upcoming Teleconsult Banner ── -->
<div style="background:#eff6ff;border:1.5px solid #93c5fd;border-radius:var(--radius);
            padding:1rem 1.25rem;margin-bottom:1.25rem">
  <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:.75rem;flex-wrap:wrap">
    <div>
      <div style="font-weight:700;font-size:.95rem;margin-bottom:.25rem">
        📹 <?= count($upcomingTeleconsults) === 1 ? 'You have an upcoming video consultation' : count($upcomingTeleconsults) . ' video consultations upcoming' ?>
      </div>
      <?php foreach ($upcomingTeleconsults as $tc):
        $startTs  = strtotime($tc['scheduled_at']);
        $diffSecs = $startTs - time();
        $isNow    = TeleconsultService::isJoinable($tc);
      ?>
      <div style="font-size:.82rem;color:#1e40af;margin-top:.3rem">
        <?php if ($isNow): ?>
          🟢 <strong>Starting now!</strong> —
        <?php elseif ($diffSecs < 3600): ?>
          ⏳ In <?= round($diffSecs / 60) ?> minutes —
        <?php else: ?>
          📅 <?= date('D d M H:i', $startTs) ?> —
        <?php endif; ?>
        Dr. <?= e($tc['doctor_name']) ?> · <?= $tc['duration_min'] ?> min
        <?= $tc['chief_complaint'] ? ' · ' . e(mb_strimwidth($tc['chief_complaint'], 0, 60, '…')) : '' ?>
      </div>
      <?php endforeach; ?>
    </div>
    <div style="display:flex;flex-direction:column;gap:.35rem">
      <?php foreach ($upcomingTeleconsults as $tc):
        $isNow = TeleconsultService::isJoinable($tc);
      ?>
      <a href="<?= APP_PATH ?>/public/teleconsult_join.php?token=<?= urlencode($tc['room_token']) ?>"
         class="btn btn-sm <?= $isNow ? 'btn-primary' : 'btn-secondary' ?>"
         style="white-space:nowrap;<?= $isNow ? 'font-weight:700' : '' ?>">
        📹 <?= $isNow ? 'Join Now' : 'View Session' ?>
      </a>
      <?php endforeach; ?>
    </div>
  </div>
</div>
<?php endif; ?>

<?php if (!empty($dueQuestionnaires)): ?>
<!-- ── Due Questionnaire Banner ── -->
<div style="background:#fffbeb;border:1.5px solid #f59e0b;border-radius:var(--radius);
            padding:1rem 1.25rem;margin-bottom:1.5rem">
  <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:.75rem;flex-wrap:wrap">
    <div>
      <div style="font-weight:700;font-size:.95rem;margin-bottom:.25rem">
        📋 <?= count($dueQuestionnaires) === 1 ? 'You have a questionnaire due today' : count($dueQuestionnaires) . ' questionnaires are due today' ?>
      </div>
      <div style="font-size:.82rem;color:#78350f">
        Completing your questionnaire helps your care team monitor your health remotely.
      </div>
    </div>
    <div style="display:flex;flex-direction:column;gap:.35rem">
      <?php foreach ($dueQuestionnaires as $dq): ?>
      <a href="<?= APP_PATH ?>/public/questionnaire.php?protocol=<?= $dq['protocol_id'] ?>"
         class="btn btn-sm btn-primary" style="white-space:nowrap">
        Fill: <?= e($dq['name']) ?>
      </a>
      <?php endforeach; ?>
    </div>
  </div>
</div>
<?php endif; ?>

<?php if ($latestV = $vitals[0] ?? null): ?>
<section class="card mb-4">
  <div class="card-title">Latest Reading — <?= date('d M Y H:i', strtotime($latestV['recorded_at'])) ?></div>
  <div class="stats-grid">
    <?php
    $vHref = APP_PATH . '/public/vitals.php';
    vitalCard('Heart Rate',     $latestV['heart_rate'],       'bpm',    'hr',        $stats, $thresh, $vHref);
    vitalCard('Systolic BP',    $latestV['systolic_bp'],      'mmHg',   'systolic',  $stats, $thresh, $vHref);
    vitalCard('Diastolic BP',   $latestV['diastolic_bp'],     'mmHg',   'diastolic', $stats, $thresh, $vHref);
    vitalCard('Resp. Rate',     $latestV['respiratory_rate'], 'br/min', 'rr',        $stats, $thresh, $vHref);
    vitalCard('SpO₂',           $latestV['spo2'],             '%',      'spo2',      $stats, $thresh, $vHref);
    vitalCard('Temperature',    $latestV['temperature'],      '°C',     'temp',      $stats, $thresh, $vHref);
    vitalCard('Blood Glucose',  $latestV['blood_glucose'],    'mg/dL',  'glucose',   $stats, $thresh, $vHref);
    // O₂ device is categorical — display as a note card if recorded
    if ($latestV['o2_device']) {
        $devLabels = ['room_air'=>'Room Air','nasal_cannula'=>'Nasal Cannula','simple_mask'=>'Simple Mask',
                      'venturi_mask'=>'Venturi Mask','non_rebreather'=>'Non-Rebreather','high_flow'=>'High-Flow',
                      'bipap'=>'BiPAP','cpap'=>'CPAP','mechanical_ventilation'=>'Mech. Vent.','other'=>'Other'];
        $devLabel  = $devLabels[$latestV['o2_device']] ?? $latestV['o2_device'];
        $flowText  = $latestV['o2_flow_rate'] ? ' @ ' . $latestV['o2_flow_rate'] . ' L/min' : '';
        echo "<a class='stat-card stat-card-link normal' href='" . htmlspecialchars($vHref) . "'>";
        echo   "<span class='stat-label'>O₂ Device</span>";
        echo   "<span class='stat-value' style='font-size:.9rem'>" . htmlspecialchars($devLabel) . "</span>";
        echo   "<span class='stat-unit'>" . htmlspecialchars($flowText) . "</span>";
        echo "</a>";
    }
    ?>
  </div>
</section>
<?php else: ?>
<div class="alert alert-info">No vitals recorded yet. <a href="<?= APP_PATH ?>/public/vitals.php">Log your first reading →</a></div>
<?php endif; ?>

<div class="grid-2col">
  <div class="card">
    <div class="card-title">Heart Rate — Last 7 Days</div>
    <canvas id="hrChart" height="120"></canvas>
  </div>

  <div class="card">
    <div class="card-title flex items-center gap-2">
      🔔 Active Alerts
      <?php if (count($alerts)): ?>
        <span style="background:var(--clr-danger);color:#fff;border-radius:9999px;padding:.1em .5em;font-size:.72rem"><?= count($alerts) ?></span>
      <?php endif; ?>
    </div>
    <?php if (empty($alerts)): ?>
      <p class="text-muted">All clear — no unread alerts.</p>
    <?php else: ?>
      <div style="display:flex;flex-direction:column;gap:.5rem">
        <?php foreach (array_slice($alerts, 0, 5) as $a): ?>
        <div style="padding:.6rem .75rem;background:var(--clr-bg);border-radius:var(--radius);font-size:.85rem;border-left:3px solid <?= $a['type']==='critical'?'#ef4444':'#f59e0b' ?>">
          <div style="font-weight:600"><?= e($a['message']) ?></div>
          <div class="text-muted"><?= date('d M H:i', strtotime($a['created_at'])) ?></div>
        </div>
        <?php endforeach; ?>
      </div>
      <?php if (count($alerts) > 5): ?><a href="<?= APP_PATH ?>/public/alerts.php" style="font-size:.8rem;display:block;margin-top:.5rem">View all →</a><?php endif; ?>
    <?php endif; ?>
  </div>
</div>

<div class="card mt-4">
  <div class="card-title flex items-center gap-2" style="justify-content:space-between">
    📅 Upcoming Appointments
    <a href="<?= APP_PATH ?>/public/appointments.php" class="btn btn-sm btn-secondary">View All</a>
  </div>
  <?php
  $upcoming = array_filter($appts, fn($a) => in_array($a['status'],['pending','confirmed']) && strtotime($a['scheduled_at']) >= time());
  $upcoming = array_slice(array_values($upcoming), 0, 3);
  if (empty($upcoming)): ?>
    <p class="text-muted">No upcoming appointments.</p>
  <?php else: ?>
  <div class="table-wrap">
  <table>
    <thead><tr><th>Date / Time</th><th>Doctor</th><th>Type</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($upcoming as $ap): ?>
    <tr>
      <td><?= date('d M Y H:i', strtotime($ap['scheduled_at'])) ?></td>
      <td><?= e($ap['doctor_name']) ?></td>
      <td><?= ucfirst(str_replace('_',' ',$ap['type'])) ?></td>
      <td><span class="badge-status <?= e($ap['status']) ?>"><?= ucfirst($ap['status']) ?></span></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php endif; ?>
</div>

<?php if (!empty($myTasks)): ?>
<!-- ── My Tasks widget ── -->
<div class="card" style="margin-bottom:1.25rem">
  <div style="display:flex;align-items:center;justify-content:space-between;
              padding:.75rem 1rem .5rem;border-bottom:1px solid var(--clr-border)">
    <div style="font-weight:700;font-size:.9rem">
      📋 My Tasks
      <span style="font-size:.75rem;background:#dbeafe;color:#2563eb;
                   padding:.1rem .45rem;border-radius:9999px;font-weight:700;
                   margin-left:.35rem"><?= count($myTasks) ?></span>
    </div>
    <a href="<?= APP_PATH ?>/public/tasks.php" class="btn btn-sm btn-secondary">View All</a>
  </div>
  <div style="padding:.5rem 1rem .75rem">
    <?php foreach (array_slice($myTasks, 0, 5) as $task):
      $overdue  = TaskService::isOverdue($task);
      $priColor = TaskService::priorityColor($task['priority']);
    ?>
    <div style="display:flex;align-items:center;gap:.75rem;padding:.5rem 0;
                border-bottom:1px solid var(--clr-border);font-size:.85rem">
      <div style="width:3px;height:2rem;background:<?= $priColor ?>;
                  border-radius:2px;flex-shrink:0"></div>
      <div style="flex:1;min-width:0">
        <div style="font-weight:600;<?= $overdue ? 'color:#dc2626' : '' ?>">
          <?= TaskService::categoryIcon($task['category']) ?> <?= e($task['title']) ?>
          <?= $overdue ? '<span style="font-size:.7rem;background:#fee2e2;color:#dc2626;padding:.05rem .35rem;border-radius:9999px">Overdue</span>' : '' ?>
        </div>
        <?php if ($task['due_at']): ?>
          <div style="font-size:.75rem;color:var(--clr-muted)">
            Due: <?= date('d M Y', strtotime($task['due_at'])) ?>
          </div>
        <?php endif; ?>
      </div>
      <form method="POST" action="<?= APP_PATH ?>/public/tasks.php" style="flex-shrink:0">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="complete_task">
        <input type="hidden" name="task_id" value="<?= $task['id'] ?>">
        <button class="btn btn-sm" style="background:#059669;color:#fff;border-color:#059669;
                                          font-size:.72rem;padding:.2rem .55rem">
          ✓ Done
        </button>
      </form>
    </div>
    <?php endforeach; ?>
    <?php if (count($myTasks) > 5): ?>
      <div style="text-align:center;margin-top:.5rem">
        <a href="<?= APP_PATH ?>/public/tasks.php" style="font-size:.8rem;color:var(--clr-primary)">
          + <?= count($myTasks) - 5 ?> more tasks →
        </a>
      </div>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>

<script src="<?= APP_PATH ?>/public/js/chart.umd.min.js"></script>
<script>
(async () => {
  const res  = await fetch('<?= APP_PATH ?>/api/vitals.php?patient_id=<?= $user['id'] ?>&from=<?= $from7 ?>&limit=0');
  const data = await res.json();
  const rows = data.vitals ?? [];
  const labels = rows.map(r => r.recorded_at.slice(5,16));
  const hrData = rows.map(r => r.heart_rate);
  new Chart(document.getElementById('hrChart'), {
    type: 'line',
    data: {
      labels,
      datasets: [{
        label: 'HR (bpm)', data: hrData,
        borderColor: '#0ea5e9', backgroundColor: 'rgba(14,165,233,.1)',
        tension: .4, fill: true, pointRadius: 3,
      }]
    },
    options: {
      plugins: { legend: { display: false } },
      scales: { x: { ticks: { maxTicksLimit: 6, font: { size: 11 } } }, y: { beginAtZero: false } }
    }
  });
})();
</script>

<!-- Patient rights: self-service data export (HIPAA §164.524) -->
<div class="card" style="margin-top:1.25rem;background:#f8fafc">
  <div class="card-title">📋 Your Health Records</div>
  <p style="font-size:.82rem;color:var(--clr-muted);margin-bottom:.85rem;line-height:1.6">
    Under HIPAA §164.524 you have the right to access and download a copy of your health records.
    The download includes your profile, vitals, alerts, appointments, and documents list.
  </p>
  <form method="POST" action="<?= APP_PATH ?>/api/patient_export.php">
    <?= csrfField() ?>
    <button class="btn btn-secondary btn-sm">⬇️ Download My Records (JSON)</button>
  </form>
</div>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
