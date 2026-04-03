<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('doctor', 'admin');
$user = currentUser();

$doctors = DB::query('SELECT u.id, u.full_name, dp.specialty FROM users u JOIN doctor_profiles dp ON dp.user_id=u.id WHERE u.role="doctor" AND u.is_active=1 ORDER BY u.full_name');

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $pwd = trim($_POST['password'] ?? '');
    if (strlen($pwd) < 8) {
        $error = 'Password must be at least 8 characters.';
    } else {
        $data = [
            'role'      => 'patient',
            'full_name' => trim($_POST['full_name']),
            'email'     => trim($_POST['email']),
            'password'  => $pwd,
            'phone'     => trim($_POST['phone'] ?? ''),
            'dob'       => $_POST['dob'] ?: null,
            'gender'    => $_POST['gender'] ?: null,
            'blood_type'=> $_POST['blood_type'] ?: null,
            'height_cm' => $_POST['height_cm'] !== '' ? (float)$_POST['height_cm'] : null,
            'weight_kg' => $_POST['weight_kg'] !== '' ? (float)$_POST['weight_kg'] : null,
            'conditions'=> implode(',', array_filter(array_map('trim', (array)($_POST['conditions'] ?? [])))),
            'doctor_id' => !empty($_POST['assigned_doctor']) ? (int)$_POST['assigned_doctor'] : ($user['role']==='doctor' ? (int)$user['id'] : null),
            'emergency_name'  => trim($_POST['emergency_name'] ?? ''),
            'emergency_phone' => trim($_POST['emergency_phone'] ?? ''),
        ];
        $id = AuthService::register($data);
        if ($id) {
            flash('success', 'Patient added successfully.');
            redirect('/public/patients.php?id=' . $id);
        } else {
            $error = 'Email already registered.';
        }
    }
}

$pageTitle  = 'Add Patient';
$activePage = 'patients';
include __DIR__ . '/../includes/layout_header.php';
?>

<div style="margin-bottom:1rem">
  <a href="<?= APP_PATH ?>/public/patients.php" class="btn btn-sm btn-secondary">← Back to Patients</a>
</div>

<div class="card" style="max-width:640px">
  <div class="card-title">👥 Add New Patient</div>
  <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
  <form method="POST">
    <?= csrfField() ?>
    <div class="form-grid">
      <label>Full Name <span style="color:red">*</span><input type="text" name="full_name" required value="<?= e($_POST['full_name']??'') ?>"></label>
      <label>Email <span style="color:red">*</span><input type="email" name="email" required value="<?= e($_POST['email']??'') ?>"></label>
      <label>Password <span style="color:red">*</span><input type="password" name="password" required minlength="8" placeholder="Min 8 characters"></label>
      <label>Phone<input type="tel" name="phone" value="<?= e($_POST['phone']??'') ?>"></label>
      <label>Date of Birth<input type="date" name="dob" value="<?= e($_POST['dob']??'') ?>"></label>
      <label>Gender
        <select name="gender">
          <option value="">—</option>
          <?php foreach (['male','female','other'] as $g): ?><option value="<?= $g ?>" <?= ($_POST['gender']??'')===$g?'selected':'' ?>><?= ucfirst($g) ?></option><?php endforeach; ?>
        </select>
      </label>
      <label>Blood Type
        <select name="blood_type">
          <option value="">—</option>
          <?php foreach (['A+','A-','B+','B-','AB+','AB-','O+','O-'] as $bt): ?><option value="<?= $bt ?>" <?= ($_POST['blood_type']??'')===$bt?'selected':'' ?>><?= $bt ?></option><?php endforeach; ?>
        </select>
      </label>
      <label>Height (cm)<input type="number" step="0.1" name="height_cm" value="<?= e($_POST['height_cm']??'') ?>"></label>
      <label>Weight (kg)<input type="number" step="0.1" name="weight_kg" value="<?= e($_POST['weight_kg']??'') ?>"></label>
      <label>Emergency Contact Name<input type="text" name="emergency_name" value="<?= e($_POST['emergency_name']??'') ?>"></label>
      <label>Emergency Contact Phone<input type="tel" name="emergency_phone" value="<?= e($_POST['emergency_phone']??'') ?>"></label>
      <?php if ($user['role'] === 'admin'): ?>
      <label>Assigned Doctor
        <select name="assigned_doctor">
          <option value="">— None —</option>
          <?php foreach ($doctors as $d): ?><option value="<?= $d['id'] ?>"><?= e($d['full_name']) ?><?= $d['specialty']?' ('.$d['specialty'].')':'' ?></option><?php endforeach; ?>
        </select>
      </label>
      <?php endif; ?>
    </div>

    <div style="margin-top:1rem">
      <div style="font-weight:600;font-size:.85rem;margin-bottom:.6rem">
        General Conditions
        <span class="text-muted" style="font-weight:400;margin-left:.4rem" id="condCount"></span>
      </div>
      <?php
      $conditionList = [
          'chf'            => ['icon' => '💓', 'label' => 'Congestive Heart Failure',        'desc' => 'Systolic or diastolic HF'],
          'hypertension'   => ['icon' => '💢', 'label' => 'Hypertension',                   'desc' => 'High blood pressure'],
          'diabetes_t2'    => ['icon' => '🩸', 'label' => 'Type 2 Diabetes',               'desc' => 'Non-insulin-dependent DM'],
          'copd'           => ['icon' => '🫁', 'label' => 'COPD',                           'desc' => 'Chronic obstructive pulmonary disease'],
          'pneumonia'      => ['icon' => '🌡️', 'label' => 'Pneumonia',                      'desc' => 'Bacterial, viral or aspiration'],
          'sepsis'         => ['icon' => '🦠', 'label' => 'Sepsis',                         'desc' => 'Life-threatening infection response'],
          'uti'            => ['icon' => '🔬', 'label' => 'UTI',                            'desc' => 'Urinary tract infection'],
          'aki'            => ['icon' => '🫘', 'label' => 'AKI',                            'desc' => 'Acute kidney injury'],
          'encephalopathy' => ['icon' => '🧠', 'label' => 'Acute Encephalopathy / Delirium','desc' => 'Altered mental status'],
      ];
      $prevConds = (array)($_POST['conditions'] ?? []);
      ?>
      <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(185px,1fr));gap:.625rem">
        <?php foreach ($conditionList as $val => $item):
          $checked = in_array($val, $prevConds);
        ?>
        <label class="add-cond-card <?= $checked ? 'cond-checked' : '' ?>">
          <input type="checkbox" name="conditions[]" value="<?= $val ?>"
                 <?= $checked ? 'checked' : '' ?>
                 style="position:absolute;opacity:0;width:0;height:0"
                 onchange="updateCondCount()">
          <div style="display:flex;align-items:flex-start;gap:.6rem">
            <span style="font-size:1.35rem;line-height:1;flex-shrink:0;margin-top:.05rem"><?= $item['icon'] ?></span>
            <div style="flex:1;min-width:0">
              <div style="font-weight:700;font-size:.82rem"><?= $item['label'] ?></div>
              <div class="text-muted" style="font-size:.71rem;margin-top:.1rem;line-height:1.3"><?= $item['desc'] ?></div>
            </div>
            <span class="cond-tick" style="font-size:.9rem;opacity:<?= $checked?1:0 ?>;flex-shrink:0">✅</span>
          </div>
        </label>
        <?php endforeach; ?>
      </div>
    </div>

    <style>
    .add-cond-card {
      cursor: pointer;
      display: block;
      background: var(--clr-surface);
      border: 2px solid var(--clr-border);
      border-radius: var(--radius);
      padding: .7rem .875rem;
      transition: border-color .15s, background .15s, box-shadow .15s;
      user-select: none;
    }
    .add-cond-card:hover { border-color: var(--clr-primary); box-shadow: 0 0 0 3px rgba(14,165,233,.1); }
    .add-cond-card.cond-checked { border-color: var(--clr-primary); background: #f0f9ff; }
    </style>
    <script>
    function updateCondCount() {
      const n   = document.querySelectorAll('.add-cond-card input:checked').length;
      document.getElementById('condCount').textContent = n ? '(' + n + ' selected)' : '';
      document.querySelectorAll('.add-cond-card').forEach(card => {
        const cb   = card.querySelector('input');
        const tick = card.querySelector('.cond-tick');
        card.classList.toggle('cond-checked', cb.checked);
        tick.style.opacity = cb.checked ? '1' : '0';
      });
    }
    updateCondCount();
    </script>

    <div style="margin-top:1.25rem;display:flex;gap:.5rem">
      <button type="submit" class="btn btn-primary">Add Patient</button>
      <a href="<?= APP_PATH ?>/public/patients.php" class="btn btn-secondary">Cancel</a>
    </div>
  </form>
</div>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
