<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
requireRole('admin');

$error   = '';
$doctors = DB::query(
    'SELECT u.id, u.full_name, dp.specialty
       FROM users u JOIN doctor_profiles dp ON dp.user_id=u.id
      WHERE u.role="doctor" AND u.is_active=1 ORDER BY u.full_name'
);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $pwd  = trim($_POST['password'] ?? '');
    $role = $_POST['role'] ?? 'patient';

    if (!array_key_exists($role, ROLES)) {
        $error = 'Invalid role selected.';
    } elseif (strlen($pwd) < PASSWORD_MIN_LENGTH) {
        $error = 'Password must be at least ' . PASSWORD_MIN_LENGTH . ' characters.';
    } else {
        $data = [
            'role'       => $role,
            'full_name'  => trim($_POST['full_name']),
            'email'      => trim($_POST['email']),
            'password'   => $pwd,
            'phone'      => trim($_POST['phone'] ?? ''),
            // patient fields
            'dob'        => $_POST['dob']       ?: null,
            'gender'     => $_POST['gender']    ?: null,
            'conditions' => implode(',', array_filter(array_map('trim', (array)($_POST['conditions'] ?? [])))),
            'doctor_id'  => !empty($_POST['doctor_id']) ? (int)$_POST['doctor_id'] : null,
            // doctor fields
            'specialty'  => trim($_POST['specialty']  ?? ''),
            'license'    => trim($_POST['license']    ?? ''),
            'hospital'   => trim($_POST['hospital']   ?? ''),
            'bio'        => trim($_POST['bio']        ?? ''),
            // staff fields (nurse/app/ma)
            'title'      => trim($_POST['title']      ?? ''),
            'npi'        => trim($_POST['npi']        ?? ''),
            'department' => trim($_POST['department'] ?? ''),
        ];
        $id = AuthService::register($data);
        if ($id) {
            flash('success', roleName($role) . ' account created successfully.');
            redirect('/public/admin/users.php');
        } else {
            $error = 'Email already registered or an error occurred.';
        }
    }
}

$pageTitle  = 'Add User';
$activePage = 'users';
include __DIR__ . '/../../includes/layout_header.php';
?>

<div style="margin-bottom:1rem">
  <a href="<?= APP_PATH ?>/public/admin/users.php" class="btn btn-sm btn-secondary">← Back to Users</a>
</div>

<div class="card" style="max-width:640px">
  <div class="card-title">➕ Add New User</div>
  <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
  <form method="POST">
    <?= csrfField() ?>
    <div class="form-grid">

      <label>Role
        <select name="role" id="roleSelect" onchange="toggleRoleFields()">
          <?php foreach (ROLES as $key => $meta): ?>
            <option value="<?= $key ?>" <?= ($_POST['role']??'patient')===$key?'selected':'' ?>>
              <?= $meta['label'] ?><?= $meta['abbr'] !== $meta['label'] ? ' (' . $meta['abbr'] . ')' : '' ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>

      <label>Full Name <span style="color:red">*</span>
        <input type="text" name="full_name" required value="<?= e($_POST['full_name']??'') ?>">
      </label>
      <label>Email <span style="color:red">*</span>
        <input type="email" name="email" required value="<?= e($_POST['email']??'') ?>">
      </label>
      <label>Password <span style="color:red">*</span>
        <input type="password" name="password" required minlength="<?= PASSWORD_MIN_LENGTH ?>"
               placeholder="Min <?= PASSWORD_MIN_LENGTH ?> characters">
      </label>
      <label>Phone
        <input type="tel" name="phone" value="<?= e($_POST['phone']??'') ?>">
      </label>
    </div>

    <!-- ── Patient fields ── -->
    <div id="patientFields" style="margin-top:.75rem">
      <div style="font-size:.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;
                  color:var(--clr-muted);margin-bottom:.5rem;padding-top:.5rem;
                  border-top:1px solid var(--clr-border)">Patient Details</div>
      <div class="form-grid">
        <label>Date of Birth
          <input type="date" name="dob" value="<?= e($_POST['dob']??'') ?>">
        </label>
        <label>Gender
          <select name="gender">
            <option value="">—</option>
            <?php foreach (['male','female','other'] as $g): ?>
              <option value="<?= $g ?>" <?= ($_POST['gender']??'')===$g?'selected':'' ?>><?= ucfirst($g) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>Assigned Doctor
          <select name="doctor_id">
            <option value="">— None —</option>
            <?php foreach ($doctors as $d): ?>
              <option value="<?= $d['id'] ?>" <?= ($_POST['doctor_id']??'')==(string)$d['id']?'selected':'' ?>>
                <?= e($d['full_name']) ?><?= $d['specialty']?' ('.$d['specialty'].')':'' ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>
      </div>
    </div>

    <!-- ── Doctor (Physician) fields ── -->
    <div id="doctorFields" style="display:none;margin-top:.75rem">
      <div style="font-size:.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;
                  color:var(--clr-muted);margin-bottom:.5rem;padding-top:.5rem;
                  border-top:1px solid var(--clr-border)">Physician Details</div>
      <div class="form-grid">
        <label>Specialty
          <input type="text" name="specialty" placeholder="e.g. Cardiology, Internal Medicine"
                 value="<?= e($_POST['specialty']??'') ?>">
        </label>
        <label>License Number
          <input type="text" name="license" value="<?= e($_POST['license']??'') ?>">
        </label>
        <label>NPI Number
          <input type="text" name="npi" placeholder="10-digit NPI" maxlength="20"
                 value="<?= e($_POST['npi']??'') ?>">
        </label>
        <label>Hospital / Clinic
          <input type="text" name="hospital" value="<?= e($_POST['hospital']??'') ?>">
        </label>
        <label style="grid-column:span 2">Bio
          <textarea name="bio" rows="2" placeholder="Brief professional bio…"><?= e($_POST['bio']??'') ?></textarea>
        </label>
      </div>
    </div>

    <!-- ── Staff (Nurse / APP / MA) fields ── -->
    <div id="staffFields" style="display:none;margin-top:.75rem">
      <div style="font-size:.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;
                  color:var(--clr-muted);margin-bottom:.5rem;padding-top:.5rem;
                  border-top:1px solid var(--clr-border)">Clinical Staff Details</div>
      <div class="form-grid">
        <label>Credential / Title
          <select name="title">
            <option value="">— Select —</option>
            <optgroup label="Nursing">
              <option value="RN"   <?= ($_POST['title']??'')==='RN'?'selected':'' ?>>RN — Registered Nurse</option>
              <option value="LPN"  <?= ($_POST['title']??'')==='LPN'?'selected':'' ?>>LPN — Licensed Practical Nurse</option>
              <option value="CNA"  <?= ($_POST['title']??'')==='CNA'?'selected':'' ?>>CNA — Certified Nursing Assistant</option>
            </optgroup>
            <optgroup label="Advanced Practice">
              <option value="NP"   <?= ($_POST['title']??'')==='NP'?'selected':'' ?>>NP — Nurse Practitioner</option>
              <option value="PA"   <?= ($_POST['title']??'')==='PA'?'selected':'' ?>>PA — Physician Assistant</option>
              <option value="CRNA" <?= ($_POST['title']??'')==='CRNA'?'selected':'' ?>>CRNA — Certified Registered Nurse Anesthetist</option>
              <option value="CNM"  <?= ($_POST['title']??'')==='CNM'?'selected':'' ?>>CNM — Certified Nurse Midwife</option>
            </optgroup>
            <optgroup label="Allied Health">
              <option value="MA"   <?= ($_POST['title']??'')==='MA'?'selected':'' ?>>MA — Medical Assistant</option>
              <option value="CMA"  <?= ($_POST['title']??'')==='CMA'?'selected':'' ?>>CMA — Certified Medical Assistant</option>
              <option value="EMT"  <?= ($_POST['title']??'')==='EMT'?'selected':'' ?>>EMT — Emergency Medical Technician</option>
            </optgroup>
          </select>
        </label>
        <label>License Number
          <input type="text" name="license" value="<?= e($_POST['license']??'') ?>">
        </label>
        <label>NPI Number
          <input type="text" name="npi" placeholder="10-digit NPI (if applicable)" maxlength="20"
                 value="<?= e($_POST['npi']??'') ?>">
        </label>
        <label>Specialty / Focus Area
          <input type="text" name="specialty" placeholder="e.g. ICU, Pediatrics, ER"
                 value="<?= e($_POST['specialty']??'') ?>">
        </label>
        <label>Department
          <input type="text" name="department" placeholder="e.g. Emergency, Cardiology"
                 value="<?= e($_POST['department']??'') ?>">
        </label>
        <label>Hospital / Facility
          <input type="text" name="hospital" value="<?= e($_POST['hospital']??'') ?>">
        </label>
      </div>
    </div>

    <div style="margin-top:1.25rem;display:flex;gap:.5rem">
      <button type="submit" class="btn btn-primary">Create User</button>
      <a href="<?= APP_PATH ?>/public/admin/users.php" class="btn btn-secondary">Cancel</a>
    </div>
  </form>
</div>

<script>
const STAFF_ROLES  = ['nurse', 'app', 'ma'];
const DOCTOR_ROLES = ['doctor'];

function toggleRoleFields() {
  const role = document.getElementById('roleSelect').value;
  document.getElementById('patientFields').style.display = role === 'patient' ? '' : 'none';
  document.getElementById('doctorFields').style.display  = DOCTOR_ROLES.includes(role) ? '' : 'none';
  document.getElementById('staffFields').style.display   = STAFF_ROLES.includes(role)  ? '' : 'none';
}

// Run on page load to restore state after a failed POST
toggleRoleFields();
</script>

<?php include __DIR__ . '/../../includes/layout_footer.php'; ?>
