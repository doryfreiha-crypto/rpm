<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireLogin();
$user = currentUser();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    verifyCsrf();
    if ($_POST['action'] === 'create') {
        $data = [
            'patient_id'   => $user['role'] === 'patient' ? (int)$user['id'] : (int)$_POST['patient_id'],
            'doctor_id'    => $user['role'] === 'doctor'  ? (int)$user['id'] : (int)$_POST['doctor_id'],
            'title'        => trim($_POST['title']),
            'description'  => trim($_POST['description'] ?? ''),
            'type'         => $_POST['type'] ?? 'in_person',
            'scheduled_at' => $_POST['scheduled_at'],
            'duration_min' => (int)($_POST['duration_min'] ?? 30),
        ];
        AppointmentService::create($data);
        flash('success', 'Appointment scheduled.');
    } elseif ($_POST['action'] === 'update') {
        AppointmentService::update((int)$_POST['appt_id'], ['status' => $_POST['status']]);
        flash('success', 'Appointment updated.');
    }
    redirect('/public/appointments.php');
}

$from = $_GET['from'] ?? date('Y-m-d', strtotime('-7 days'));
$to   = $_GET['to']   ?? date('Y-m-d', strtotime('+60 days'));

$ctxPatientId   = $user['role'] !== 'patient' ? (int)($_GET['patient_id'] ?? 0) : 0;
$ctxPatient     = $ctxPatientId ? PatientService::getProfile($ctxPatientId) : null;
$ctxPatientName = $ctxPatient['full_name'] ?? null;

if ($user['role'] === 'patient') {
    $appts   = AppointmentService::forPatient((int)$user['id'], $from, $to);
    $doctors = DB::query('SELECT u.id, u.full_name, dp.specialty FROM users u JOIN doctor_profiles dp ON dp.user_id=u.id WHERE u.is_active=1 ORDER BY u.full_name');
} else {
    $appts    = AppointmentService::forDoctor((int)$user['id']);
    $patients = PatientService::listForDoctor((int)$user['id']);
}

$pageTitle  = $ctxPatientName ? 'Appointments — ' . $ctxPatientName : 'Appointments';
$activePage = 'appointments';
include __DIR__ . '/../includes/layout_header.php';
?>

<?php if ($ctxPatientName): ?>
<div style="display:flex;align-items:center;gap:.75rem;margin-bottom:1.25rem">
  <a href="<?= APP_PATH ?>/public/patients.php?id=<?= $ctxPatientId ?>" class="btn btn-sm btn-secondary">← Back to Profile</a>
  <h2 style="margin:0;font-size:1.15rem;font-weight:600"><?= e($ctxPatientName) ?> — Appointments</h2>
</div>
<?php endif; ?>

<div class="grid-2col" style="align-items:start">

  <div class="card">
    <div class="card-title">➕ New Appointment</div>
    <form method="POST">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="create">

      <?php if ($user['role'] === 'patient'): ?>
      <label>Doctor
        <select name="doctor_id" required>
          <option value="">— Select doctor —</option>
          <?php foreach ($doctors as $d): ?>
          <option value="<?= $d['id'] ?>"><?= e($d['full_name']) ?><?= $d['specialty'] ? ' ('.$d['specialty'].')' : '' ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <?php else: ?>
      <label>Patient
        <select name="patient_id" required>
          <option value="">— Select patient —</option>
          <?php foreach ($patients as $p): ?>
          <option value="<?= $p['id'] ?>" <?= (int)$p['id'] === $ctxPatientId ? 'selected' : '' ?>><?= e($p['full_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <?php endif; ?>

      <label style="margin-top:.5rem">Title<input type="text" name="title" required placeholder="e.g. Follow-up consultation"></label>
      <div class="form-grid" style="margin-top:.5rem">
        <label>Date & Time<input type="datetime-local" name="scheduled_at" required></label>
        <label>Duration (min)<input type="number" name="duration_min" value="30" min="5" max="240"></label>
        <label>Type
          <select name="type">
            <option value="in_person">In Person</option>
            <option value="video">Video</option>
            <option value="phone">Phone</option>
          </select>
        </label>
      </div>
      <label style="margin-top:.5rem">Notes<textarea name="description" rows="2" placeholder="Optional description"></textarea></label>
      <button type="submit" class="btn btn-primary btn-block" style="margin-top:1rem">Schedule</button>
    </form>
  </div>

  <div class="card">
    <div class="card-title">📅 Appointments</div>
    <?php
    $grouped = [];
    foreach ($appts as $ap) {
        $day = date('Y-m-d', strtotime($ap['scheduled_at']));
        $grouped[$day][] = $ap;
    }
    ksort($grouped);
    if (empty($grouped)): ?>
      <p class="text-muted">No appointments in selected range.</p>
    <?php else:
      foreach ($grouped as $day => $dayAppts): ?>
    <div style="margin-bottom:1rem">
      <div style="font-size:.8rem;font-weight:600;color:var(--clr-muted);text-transform:uppercase;letter-spacing:.05em;margin-bottom:.375rem">
        <?= date('l, d F Y', strtotime($day)) ?>
      </div>
      <?php foreach ($dayAppts as $ap): ?>
      <div style="background:var(--clr-bg);border-radius:var(--radius);padding:.625rem .75rem;margin-bottom:.375rem;font-size:.85rem;display:flex;justify-content:space-between;align-items:center;gap:.5rem">
        <div>
          <div style="font-weight:600"><?= date('H:i', strtotime($ap['scheduled_at'])) ?> — <?= e($ap['title']) ?></div>
          <div class="text-muted">
            <?= $user['role']==='patient' ? e($ap['doctor_name']??'') : e($ap['patient_name']??'') ?>
            · <?= $ap['duration_min'] ?>min · <?= ucfirst(str_replace('_',' ',$ap['type'])) ?>
          </div>
        </div>
        <div class="flex gap-2 items-center">
          <span class="badge-status <?= e($ap['status']) ?>"><?= ucfirst($ap['status']) ?></span>
          <?php if (in_array($ap['status'], ['pending','confirmed'])): ?>
          <form method="POST" style="display:inline">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="appt_id" value="<?= $ap['id'] ?>">
            <select name="status" onchange="this.form.submit()" style="font-size:.75rem;padding:.2rem .4rem">
              <?php foreach (['pending','confirmed','cancelled','completed'] as $s): ?>
              <option value="<?= $s ?>" <?= $ap['status']===$s?'selected':'' ?>><?= ucfirst($s) ?></option>
              <?php endforeach; ?>
            </select>
          </form>
          <?php endif; ?>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endforeach; endif; ?>
  </div>
</div>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
