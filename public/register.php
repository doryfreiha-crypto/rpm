<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if (isLoggedIn()) redirect('/public/dashboard.php');

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $data = [
        'role'      => $_POST['role'] ?? 'patient',
        'full_name' => trim($_POST['full_name'] ?? ''),
        'email'     => trim($_POST['email'] ?? ''),
        'password'  => $_POST['password'] ?? '',
        'phone'     => trim($_POST['phone'] ?? ''),
        'dob'       => $_POST['dob'] ?? null,
        'gender'    => $_POST['gender'] ?? null,
        'conditions'=> implode(',', (array)($_POST['conditions'] ?? [])),
        'doctor_id' => !empty($_POST['doctor_id']) ? (int)$_POST['doctor_id'] : null,
        'specialty' => trim($_POST['specialty'] ?? ''),
        'license'   => trim($_POST['license'] ?? ''),
        'hospital'  => trim($_POST['hospital'] ?? ''),
    ];

    if (strlen($data['password']) < 8) {
        $error = 'Password must be at least 8 characters.';
    } else {
        $id = AuthService::register($data);
        if ($id) {
            $success = 'Account created successfully. <a href="' . APP_PATH . '/public/login.php">Sign in →</a>';
        } else {
            $error = 'Email already registered.';
        }
    }
}

$doctors = DB::query('SELECT u.id, u.full_name, dp.specialty FROM users u JOIN doctor_profiles dp ON dp.user_id=u.id WHERE u.role="doctor" AND u.is_active=1 ORDER BY u.full_name');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Register — <?= APP_NAME ?></title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= APP_PATH ?>/public/css/app.css?v=2">
</head>
<body class="auth-page" style="display:block;padding:2rem 1rem">
<div style="max-width:520px;margin:0 auto">
  <div class="auth-card">
    <div class="auth-logo">
      <img src="<?= APP_PATH ?>/public/images/logo.png" alt="MegesHealth"
           style="width:180px;max-width:100%;height:auto;display:block">
      <span class="auth-logo-sub">Remote Patient Monitoring</span>
    </div>
    <h1 style="font-size:1.3rem;margin-bottom:1.25rem">Create Account</h1>

    <?php if ($error):   ?><div class="alert alert-error"><?= $error ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= $success ?></div><?php endif; ?>

    <form method="POST">
      <?= csrfField() ?>
      <label>Role
        <select name="role" id="roleSelect" onchange="toggleRoleFields()">
          <option value="patient">Patient</option>
          <option value="doctor">Doctor</option>
        </select>
      </label>
      <label>Full Name<input type="text" name="full_name" required value="<?= e($_POST['full_name']??'') ?>"></label>
      <label>Email<input type="email" name="email" required value="<?= e($_POST['email']??'') ?>"></label>
      <label>Password<input type="password" name="password" required minlength="8" placeholder="Min 8 characters"></label>
      <label>Phone<input type="tel" name="phone" value="<?= e($_POST['phone']??'') ?>"></label>

      <div id="patientFields">
        <label>Date of Birth<input type="date" name="dob"></label>
        <label>Gender
          <select name="gender"><option value="">—</option><option>male</option><option>female</option><option>other</option></select>
        </label>
        <?php if ($doctors): ?>
        <label>Assigned Doctor
          <select name="doctor_id">
            <option value="">— Select (optional) —</option>
            <?php foreach ($doctors as $d): ?>
            <option value="<?= $d['id'] ?>"><?= e($d['full_name']) ?><?= $d['specialty']?' ('.$d['specialty'].')':'' ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <?php endif; ?>
      </div>

      <div id="doctorFields" style="display:none">
        <label>Specialty<input type="text" name="specialty" placeholder="e.g. Cardiology"></label>
        <label>License Number<input type="text" name="license"></label>
        <label>Hospital / Clinic<input type="text" name="hospital"></label>
      </div>

      <button type="submit" class="btn btn-primary btn-block" style="margin-top:1rem">Create Account</button>
      <p style="text-align:center;margin-top:.75rem;font-size:.85rem">Already have an account? <a href="<?= APP_PATH ?>/public/login.php">Sign in</a></p>
    </form>
  </div>
</div>
<script>
function toggleRoleFields() {
  const role = document.getElementById('roleSelect').value;
  document.getElementById('patientFields').style.display = role === 'patient' ? '' : 'none';
  document.getElementById('doctorFields').style.display  = role === 'doctor'  ? '' : 'none';
}
</script>
</body>
</html>
