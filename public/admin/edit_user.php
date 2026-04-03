<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
requireRole('admin');
$admin = currentUser();

$userId = (int)($_GET['id'] ?? 0);
if (!$userId) { flash('error','No user specified.'); redirect('/public/admin/users.php'); }

$u = DB::queryOne('SELECT * FROM users WHERE id = ?', [$userId]);
if (!$u) { flash('error','User not found.'); redirect('/public/admin/users.php'); }

$isSelf = (int)$admin['id'] === $userId;

// ── Load profile data ─────────────────────────────────────────────────────
$patientProfile = $doctorProfile = $staffProfile = [];

if ($u['role'] === 'patient') {
    $patientProfile = DB::queryOne('SELECT * FROM patient_profiles WHERE user_id=?', [$userId]) ?? [];
} elseif ($u['role'] === 'doctor') {
    $doctorProfile = DB::queryOne('SELECT * FROM doctor_profiles WHERE user_id=?', [$userId]) ?? [];
} elseif (in_array($u['role'], STAFF_PROFILE_ROLES, true)) {
    $staffProfile = DB::queryOne('SELECT * FROM staff_profiles WHERE user_id=?', [$userId]) ?? [];
}

$doctors = DB::query(
    'SELECT u.id, u.full_name, dp.specialty
       FROM users u JOIN doctor_profiles dp ON dp.user_id=u.id
      WHERE u.role="doctor" AND u.is_active=1 ORDER BY u.full_name'
);

$errors   = [];
$pwErrors = [];

// ── POST handlers ─────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? 'update_profile';

    // ── Update profile ────────────────────────────────────────────────────
    if ($action === 'update_profile') {
        $fullName = trim($_POST['full_name'] ?? '');
        $email    = strtolower(trim($_POST['email'] ?? ''));
        $phone    = trim($_POST['phone'] ?? '');
        $newRole  = $_POST['role'] ?? $u['role'];
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        if (!$fullName) $errors[] = 'Full name is required.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Invalid email address.';
        if (!array_key_exists($newRole, ROLES)) $errors[] = 'Invalid role.';

        if (!$errors) {
            $dup = DB::queryOne('SELECT id FROM users WHERE email=? AND id!=?', [$email, $userId]);
            if ($dup) $errors[] = 'That email is already used by another account.';
        }

        if (!$errors) {
            $mustChangePw = isset($_POST['must_change_password']) ? 1 : 0;

            DB::execute(
                'UPDATE users SET full_name=?, email=?, phone=?, is_active=?,
                                  must_change_password=? WHERE id=?',
                [$fullName, $email, $phone ?: null,
                 $isSelf ? 1 : $isActive, $mustChangePw, $userId]
            );

            // ── Handle role change ────────────────────────────────────────
            if ($newRole !== $u['role'] && !$isSelf) {
                $oldRole = $u['role'];
                DB::execute('UPDATE users SET role=? WHERE id=?', [$newRole, $userId]);

                // Create new profile record if needed
                if ($newRole === 'patient') {
                    $e = DB::queryOne('SELECT id FROM patient_profiles WHERE user_id=?', [$userId]);
                    if (!$e) DB::execute('INSERT INTO patient_profiles (user_id) VALUES (?)', [$userId]);
                    $e = DB::queryOne('SELECT id FROM alert_thresholds WHERE patient_id=?', [$userId]);
                    if (!$e) DB::execute('INSERT INTO alert_thresholds (patient_id) VALUES (?)', [$userId]);
                } elseif ($newRole === 'doctor') {
                    $e = DB::queryOne('SELECT id FROM doctor_profiles WHERE user_id=?', [$userId]);
                    if (!$e) DB::execute('INSERT INTO doctor_profiles (user_id) VALUES (?)', [$userId]);
                } elseif (in_array($newRole, STAFF_PROFILE_ROLES, true)) {
                    $e = DB::queryOne('SELECT id FROM staff_profiles WHERE user_id=?', [$userId]);
                    if (!$e) DB::execute('INSERT INTO staff_profiles (user_id) VALUES (?)', [$userId]);
                }

                $u['role'] = $newRole;
            }

            // ── Persist role-specific profile data ────────────────────────
            if ($u['role'] === 'patient') {
                DB::execute(
                    'INSERT INTO patient_profiles
                       (user_id, date_of_birth, gender, blood_type, height_cm, weight_kg,
                        emergency_name, emergency_phone, assigned_doctor)
                     VALUES (?,?,?,?,?,?,?,?,?)
                     ON DUPLICATE KEY UPDATE
                       date_of_birth=VALUES(date_of_birth), gender=VALUES(gender),
                       blood_type=VALUES(blood_type), height_cm=VALUES(height_cm),
                       weight_kg=VALUES(weight_kg), emergency_name=VALUES(emergency_name),
                       emergency_phone=VALUES(emergency_phone), assigned_doctor=VALUES(assigned_doctor)',
                    [
                        $userId,
                        $_POST['dob']              ?: null,
                        $_POST['gender']           ?: null,
                        $_POST['blood_type']       ?: null,
                        $_POST['height_cm'] !== '' ? (float)$_POST['height_cm'] : null,
                        $_POST['weight_kg'] !== '' ? (float)$_POST['weight_kg'] : null,
                        trim($_POST['emergency_name']  ?? '') ?: null,
                        trim($_POST['emergency_phone'] ?? '') ?: null,
                        !empty($_POST['doctor_id']) ? (int)$_POST['doctor_id'] : null,
                    ]
                );
            } elseif ($u['role'] === 'doctor') {
                DB::execute(
                    'INSERT INTO doctor_profiles (user_id, specialty, license_number, hospital, bio)
                     VALUES (?,?,?,?,?)
                     ON DUPLICATE KEY UPDATE
                       specialty=VALUES(specialty), license_number=VALUES(license_number),
                       hospital=VALUES(hospital), bio=VALUES(bio)',
                    [
                        $userId,
                        trim($_POST['specialty'] ?? '') ?: null,
                        trim($_POST['license']   ?? '') ?: null,
                        trim($_POST['hospital']  ?? '') ?: null,
                        trim($_POST['bio']       ?? '') ?: null,
                    ]
                );
            } elseif (in_array($u['role'], STAFF_PROFILE_ROLES, true)) {
                DB::execute(
                    'INSERT INTO staff_profiles
                       (user_id, title, license_number, npi_number, specialty, department, hospital, bio)
                     VALUES (?,?,?,?,?,?,?,?)
                     ON DUPLICATE KEY UPDATE
                       title=VALUES(title), license_number=VALUES(license_number),
                       npi_number=VALUES(npi_number), specialty=VALUES(specialty),
                       department=VALUES(department), hospital=VALUES(hospital),
                       bio=VALUES(bio)',
                    [
                        $userId,
                        trim($_POST['title']      ?? '') ?: null,
                        trim($_POST['license']    ?? '') ?: null,
                        trim($_POST['npi']        ?? '') ?: null,
                        trim($_POST['specialty']  ?? '') ?: null,
                        trim($_POST['department'] ?? '') ?: null,
                        trim($_POST['hospital']   ?? '') ?: null,
                        trim($_POST['bio']        ?? '') ?: null,
                    ]
                );
            }

            auditLog('admin_edit_user', 'users', $userId, ['by' => $admin['id']]);
            flash('success', 'User updated successfully.');
            redirect('/public/admin/edit_user.php?id=' . $userId);
        }

    // ── Reset password ────────────────────────────────────────────────────
    } elseif ($action === 'reset_password') {
        $newPw   = $_POST['new_password']     ?? '';
        $confirm = $_POST['confirm_password'] ?? '';
        if ($newPw !== $confirm) {
            $pwErrors[] = 'Passwords do not match.';
        } else {
            $result = AuthService::adminResetPassword($userId, $newPw);
            if ($result === true) {
                flash('success', 'Password reset. User will be forced to change it on next login.');
                redirect('/public/admin/edit_user.php?id=' . $userId);
            } else {
                $pwErrors = is_array($result) ? $result : [$result];
            }
        }

    // ── Unlock account ────────────────────────────────────────────────────
    } elseif ($action === 'unlock') {
        AuthService::unlockAccount($userId);
        flash('success', 'Account unlocked.');
        redirect('/public/admin/edit_user.php?id=' . $userId);

    // ── Revoke terms ──────────────────────────────────────────────────────
    } elseif ($action === 'revoke_terms') {
        DB::execute('UPDATE users SET privacy_accepted_at=NULL WHERE id=?', [$userId]);
        auditLog('admin_revoke_terms', 'users', $userId, ['by' => $admin['id']]);
        flash('success', 'Terms acceptance revoked. User must re-accept on next login.');
        redirect('/public/admin/edit_user.php?id=' . $userId);
    }
}

// ── Reload after any changes ──────────────────────────────────────────────
$u = DB::queryOne('SELECT * FROM users WHERE id=?', [$userId]);
if ($u['role'] === 'patient') {
    $patientProfile = DB::queryOne('SELECT * FROM patient_profiles WHERE user_id=?', [$userId]) ?? [];
} elseif ($u['role'] === 'doctor') {
    $doctorProfile = DB::queryOne('SELECT * FROM doctor_profiles WHERE user_id=?', [$userId]) ?? [];
} elseif (in_array($u['role'], STAFF_PROFILE_ROLES, true)) {
    $staffProfile = DB::queryOne('SELECT * FROM staff_profiles WHERE user_id=?', [$userId]) ?? [];
}

$isLocked = !empty($u['locked_until']) && strtotime($u['locked_until']) > time();
$minLen   = PASSWORD_MIN_LENGTH;

$pageTitle  = 'Edit User — ' . $u['full_name'];
$activePage = 'users';
include __DIR__ . '/../../includes/layout_header.php';
?>

<style>
.edit-sections { display:flex;flex-direction:column;gap:1rem;max-width:680px }
.edit-card { background:var(--clr-surface);border:1px solid var(--clr-border);
             border-radius:var(--radius);overflow:hidden }
.edit-card-header {
  padding:.75rem 1.25rem;background:#f8fafc;border-bottom:1px solid var(--clr-border);
  display:flex;align-items:center;gap:.5rem;
  font-size:.85rem;font-weight:700;color:var(--clr-text)
}
.edit-card-body { padding:1.25rem }

.fg { margin-bottom:.75rem }
.fg label { font-size:.78rem;font-weight:600;color:var(--clr-muted);display:block;margin-bottom:.2rem }
.fg input, .fg select, .fg textarea {
  width:100%;padding:.4rem .65rem;font-size:.875rem;
  border:1px solid var(--clr-border);border-radius:.375rem;
  background:#fff;color:var(--clr-text)
}
.fg input:focus, .fg select:focus { outline:2px solid var(--clr-primary);outline-offset:2px }
.fg textarea { min-height:70px;resize:vertical }
.fg-row { display:flex;gap:.65rem;flex-wrap:wrap }
.fg-row .fg { flex:1;min-width:140px }

.sec-action {
  display:flex;align-items:center;justify-content:space-between;
  padding:.65rem 0;border-bottom:1px solid var(--clr-border);flex-wrap:wrap;gap:.5rem
}
.sec-action:last-child { border-bottom:none;padding-bottom:0 }
.sec-action .desc strong { font-size:.85rem;display:block }
.sec-action .desc span { font-size:.76rem;color:var(--clr-muted) }

.pw-strength { height:4px;border-radius:9999px;background:#e2e8f0;margin:.3rem 0 .2rem;overflow:hidden }
.pw-strength-bar { height:100%;width:0;border-radius:9999px;transition:width .3s,background .3s }
.pw-rules { font-size:.72rem;color:var(--clr-muted);line-height:1.7 }
.pw-rule  { display:flex;align-items:center;gap:.3rem }
.pw-rule .dot { width:5px;height:5px;border-radius:50%;background:#cbd5e1;transition:background .2s;flex-shrink:0 }
.pw-rule.met .dot { background:#22c55e }
.pw-rule.met { color:#166534 }

.flag-badge { display:inline-flex;align-items:center;gap:.25rem;padding:.15rem .5rem;
              border-radius:9999px;font-size:.72rem;font-weight:700 }
.flag-badge.locked  { background:#fef3c7;color:#92400e }
.flag-badge.pwchg   { background:#ede9fe;color:#5b21b6 }
.flag-badge.noterms { background:#fef2f2;color:#991b1b }
.flag-badge.active  { background:#d1fae5;color:#065f46 }
.flag-badge.inactive{ background:#f1f5f9;color:#64748b }

.section-divider {
  font-size:.72rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;
  color:var(--clr-muted);margin:.75rem 0 .5rem;padding-top:.75rem;
  border-top:1px solid var(--clr-border)
}
</style>

<!-- Back / view links -->
<div style="margin-bottom:1rem;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.5rem">
  <a href="<?= APP_PATH ?>/public/admin/users.php" class="btn btn-sm btn-secondary">← Back to Users</a>
  <?php if ($u['role'] === 'patient'): ?>
    <a href="<?= APP_PATH ?>/public/patients.php?id=<?= $userId ?>" class="btn btn-sm btn-secondary">
      👤 View Patient Profile
    </a>
  <?php endif; ?>
</div>

<!-- User badge -->
<div style="margin-bottom:1.25rem;display:flex;align-items:center;gap:.75rem;flex-wrap:wrap">
  <div style="width:44px;height:44px;border-radius:50%;background:linear-gradient(135deg,#0ea5e9,#6366f1);
              display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:1.1rem;flex-shrink:0">
    <?= strtoupper(mb_substr($u['full_name'],0,1)) ?>
  </div>
  <div>
    <div style="font-size:1rem;font-weight:700"><?= e($u['full_name']) ?></div>
    <div style="font-size:.78rem;color:var(--clr-muted);display:flex;gap:.4rem;flex-wrap:wrap;align-items:center;margin-top:.15rem">
      <?= e($u['email']) ?> ·
      <span class="flag-badge <?= $u['is_active'] ? 'active' : 'inactive' ?>">
        <?= $u['is_active'] ? '● Active' : '● Inactive' ?>
      </span>
      <span style="background:#f1f5f9;color:#374151;font-size:.7rem;font-weight:700;
                   padding:.1rem .4rem;border-radius:9999px">
        <?= roleName($u['role']) ?>
        <?php
          $abbr = roleAbbr($u['role']);
          if ($abbr !== roleName($u['role'])): ?>
          (<?= $abbr ?>)
        <?php endif; ?>
      </span>
      <?php if ($isLocked): ?><span class="flag-badge locked">🔒 Locked</span><?php endif; ?>
      <?php if ($u['must_change_password']): ?><span class="flag-badge pwchg">🔑 Must change PW</span><?php endif; ?>
      <?php if (empty($u['privacy_accepted_at'])): ?><span class="flag-badge noterms">📋 Terms pending</span><?php endif; ?>
    </div>
  </div>
  <?php if ($isSelf): ?>
    <span style="margin-left:auto;font-size:.78rem;padding:.25rem .6rem;background:#eff6ff;
                 border:1px solid #bfdbfe;border-radius:9999px;color:#1d4ed8">
      This is your account
    </span>
  <?php endif; ?>
</div>

<?php if ($errors): ?>
  <div class="alert alert-error" style="margin-bottom:1rem;max-width:680px">
    <?php foreach ($errors as $err): ?><div>⚠️ <?= htmlspecialchars($err) ?></div><?php endforeach; ?>
  </div>
<?php endif; ?>

<div class="edit-sections">

  <!-- ══ Profile ══ -->
  <div class="edit-card">
    <div class="edit-card-header">👤 Profile Information</div>
    <div class="edit-card-body">
      <form method="POST">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="update_profile">

        <!-- Common fields -->
        <div class="fg-row">
          <div class="fg" style="flex:2">
            <label>Full Name <span style="color:#ef4444">*</span></label>
            <input type="text" name="full_name" required value="<?= e($u['full_name']) ?>">
          </div>
          <div class="fg">
            <label>Role <?= $isSelf ? '<span style="color:#94a3b8;font-weight:400">(cannot change own role)</span>' : '' ?></label>
            <select name="role" id="roleSelect" onchange="toggleRoleFields()"
                    <?= $isSelf ? 'disabled' : '' ?>>
              <?php foreach (ROLES as $key => $meta): ?>
                <option value="<?= $key ?>" <?= $u['role']===$key?'selected':'' ?>>
                  <?= $meta['label'] ?><?= $meta['abbr'] !== $meta['label'] ? ' (' . $meta['abbr'] . ')' : '' ?>
                </option>
              <?php endforeach; ?>
            </select>
            <?php if ($isSelf): ?>
              <input type="hidden" name="role" value="<?= e($u['role']) ?>">
            <?php endif; ?>
          </div>
        </div>

        <div class="fg-row">
          <div class="fg" style="flex:2">
            <label>Email Address <span style="color:#ef4444">*</span></label>
            <input type="email" name="email" required value="<?= e($u['email']) ?>">
          </div>
          <div class="fg">
            <label>Phone</label>
            <input type="tel" name="phone" value="<?= e($u['phone'] ?? '') ?>">
          </div>
        </div>

        <?php if (!$isSelf): ?>
        <div class="fg-row">
          <div class="fg">
            <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer">
              <input type="checkbox" name="is_active" value="1" style="width:auto"
                     <?= $u['is_active'] ? 'checked' : '' ?>>
              Account Active
            </label>
          </div>
          <div class="fg">
            <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer">
              <input type="checkbox" name="must_change_password" value="1" style="width:auto"
                     <?= $u['must_change_password'] ? 'checked' : '' ?>>
              Force Password Change on Next Login
            </label>
          </div>
        </div>
        <?php endif; ?>

        <!-- ── Patient fields ── -->
        <div id="patientFields" <?= $u['role']!=='patient'?'style="display:none"':'' ?>>
          <div class="section-divider">Patient Details</div>
          <div class="fg-row">
            <div class="fg">
              <label>Date of Birth</label>
              <input type="date" name="dob" value="<?= e($patientProfile['date_of_birth'] ?? '') ?>">
            </div>
            <div class="fg">
              <label>Gender</label>
              <select name="gender">
                <option value="">—</option>
                <?php foreach (['male','female','other'] as $g): ?>
                  <option value="<?= $g ?>" <?= ($patientProfile['gender']??'')===$g?'selected':'' ?>><?= ucfirst($g) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="fg">
              <label>Blood Type</label>
              <select name="blood_type">
                <option value="">—</option>
                <?php foreach (['A+','A-','B+','B-','AB+','AB-','O+','O-'] as $bt): ?>
                  <option value="<?= $bt ?>" <?= ($patientProfile['blood_type']??'')===$bt?'selected':'' ?>><?= $bt ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
          <div class="fg-row">
            <div class="fg">
              <label>Height (cm)</label>
              <input type="number" name="height_cm" step="0.1" min="0" max="300"
                     value="<?= e($patientProfile['height_cm'] ?? '') ?>">
            </div>
            <div class="fg">
              <label>Weight (kg)</label>
              <input type="number" name="weight_kg" step="0.1" min="0" max="500"
                     value="<?= e($patientProfile['weight_kg'] ?? '') ?>">
            </div>
          </div>
          <div class="fg-row">
            <div class="fg">
              <label>Emergency Contact Name</label>
              <input type="text" name="emergency_name" value="<?= e($patientProfile['emergency_name'] ?? '') ?>">
            </div>
            <div class="fg">
              <label>Emergency Contact Phone</label>
              <input type="tel" name="emergency_phone" value="<?= e($patientProfile['emergency_phone'] ?? '') ?>">
            </div>
          </div>
          <div class="fg">
            <label>Assigned Doctor</label>
            <select name="doctor_id">
              <option value="">— Not assigned —</option>
              <?php foreach ($doctors as $d): ?>
                <option value="<?= $d['id'] ?>"
                  <?= (int)($patientProfile['assigned_doctor']??0)===(int)$d['id']?'selected':'' ?>>
                  <?= e($d['full_name']) ?><?= $d['specialty']?' ('.$d['specialty'].')':'' ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <!-- ── Physician (doctor) fields ── -->
        <div id="doctorFields" <?= $u['role']!=='doctor'?'style="display:none"':'' ?>>
          <div class="section-divider">Physician Details</div>
          <div class="fg-row">
            <div class="fg">
              <label>Specialty</label>
              <input type="text" name="specialty" placeholder="e.g. Cardiology"
                     value="<?= e($doctorProfile['specialty'] ?? '') ?>">
            </div>
            <div class="fg">
              <label>License Number</label>
              <input type="text" name="license" value="<?= e($doctorProfile['license_number'] ?? '') ?>">
            </div>
          </div>
          <div class="fg">
            <label>Hospital / Clinic</label>
            <input type="text" name="hospital" value="<?= e($doctorProfile['hospital'] ?? '') ?>">
          </div>
          <div class="fg">
            <label>Bio</label>
            <textarea name="bio"><?= e($doctorProfile['bio'] ?? '') ?></textarea>
          </div>
        </div>

        <!-- ── Staff (nurse / app / ma) fields ── -->
        <div id="staffFields" <?= !in_array($u['role'], STAFF_PROFILE_ROLES)?'style="display:none"':'' ?>>
          <div class="section-divider">Clinical Staff Details</div>
          <div class="fg-row">
            <div class="fg">
              <label>Credential / Title</label>
              <select name="title">
                <option value="">— Select —</option>
                <optgroup label="Nursing">
                  <?php foreach (['RN'=>'Registered Nurse','LPN'=>'Licensed Practical Nurse','CNA'=>'Certified Nursing Assistant'] as $v=>$lbl): ?>
                    <option value="<?= $v ?>" <?= ($staffProfile['title']??'')===$v?'selected':'' ?>><?= $v ?> — <?= $lbl ?></option>
                  <?php endforeach; ?>
                </optgroup>
                <optgroup label="Advanced Practice">
                  <?php foreach (['NP'=>'Nurse Practitioner','PA'=>'Physician Assistant','CRNA'=>'Certified Registered Nurse Anesthetist','CNM'=>'Certified Nurse Midwife'] as $v=>$lbl): ?>
                    <option value="<?= $v ?>" <?= ($staffProfile['title']??'')===$v?'selected':'' ?>><?= $v ?> — <?= $lbl ?></option>
                  <?php endforeach; ?>
                </optgroup>
                <optgroup label="Allied Health">
                  <?php foreach (['MA'=>'Medical Assistant','CMA'=>'Certified Medical Assistant','EMT'=>'Emergency Medical Technician'] as $v=>$lbl): ?>
                    <option value="<?= $v ?>" <?= ($staffProfile['title']??'')===$v?'selected':'' ?>><?= $v ?> — <?= $lbl ?></option>
                  <?php endforeach; ?>
                </optgroup>
              </select>
            </div>
            <div class="fg">
              <label>License Number</label>
              <input type="text" name="license" value="<?= e($staffProfile['license_number'] ?? '') ?>">
            </div>
          </div>
          <div class="fg-row">
            <div class="fg">
              <label>NPI Number</label>
              <input type="text" name="npi" placeholder="10-digit NPI (if applicable)"
                     value="<?= e($staffProfile['npi_number'] ?? '') ?>">
            </div>
            <div class="fg">
              <label>Specialty / Focus Area</label>
              <input type="text" name="specialty" placeholder="e.g. ICU, Pediatrics"
                     value="<?= e($staffProfile['specialty'] ?? '') ?>">
            </div>
          </div>
          <div class="fg-row">
            <div class="fg">
              <label>Department</label>
              <input type="text" name="department" placeholder="e.g. Emergency, Cardiology"
                     value="<?= e($staffProfile['department'] ?? '') ?>">
            </div>
            <div class="fg">
              <label>Hospital / Facility</label>
              <input type="text" name="hospital" value="<?= e($staffProfile['hospital'] ?? '') ?>">
            </div>
          </div>
          <div class="fg">
            <label>Bio</label>
            <textarea name="bio"><?= e($staffProfile['bio'] ?? '') ?></textarea>
          </div>
        </div>

        <div style="margin-top:1rem;display:flex;gap:.5rem">
          <button type="submit" class="btn btn-primary">💾 Save Changes</button>
          <a href="<?= APP_PATH ?>/public/admin/users.php" class="btn btn-secondary">Cancel</a>
        </div>
      </form>
    </div>
  </div>

  <!-- ══ Security ══ -->
  <div class="edit-card">
    <div class="edit-card-header">🔒 Security &amp; Access</div>
    <div class="edit-card-body" style="padding:.75rem 1.25rem">

      <!-- Reset password -->
      <div class="sec-action">
        <div class="desc">
          <strong>Reset Password</strong>
          <span>Set a new password. User will be forced to change it on next login.</span>
        </div>
        <button type="button" class="btn btn-sm btn-secondary"
                onclick="toggleSection('pwSection')">Change</button>
      </div>
      <div id="pwSection" style="display:none;padding:.85rem 0 1rem">
        <?php if ($pwErrors): ?>
          <div class="alert alert-error" style="margin-bottom:.75rem">
            <?php foreach ($pwErrors as $err): ?><div>⚠️ <?= htmlspecialchars($err) ?></div><?php endforeach; ?>
          </div>
        <?php endif; ?>
        <form method="POST">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="reset_password">
          <div class="fg-row">
            <div class="fg">
              <label>New Password</label>
              <input type="password" name="new_password" id="adminPw" autocomplete="new-password"
                     oninput="checkStrength(this.value)">
              <div class="pw-strength"><div class="pw-strength-bar" id="pwBar"></div></div>
              <div class="pw-rules">
                <div class="pw-rule" id="r-len">  <span class="dot"></span> ≥<?= $minLen ?> characters</div>
                <div class="pw-rule" id="r-upper"><span class="dot"></span> Uppercase</div>
                <div class="pw-rule" id="r-lower"><span class="dot"></span> Lowercase</div>
                <div class="pw-rule" id="r-num">  <span class="dot"></span> Number</div>
                <div class="pw-rule" id="r-sym">  <span class="dot"></span> Special character</div>
              </div>
            </div>
            <div class="fg">
              <label>Confirm Password</label>
              <input type="password" name="confirm_password" id="adminPwC" autocomplete="new-password"
                     oninput="checkMatch()">
              <div id="matchMsg" style="font-size:.72rem;margin-top:.2rem"></div>
            </div>
          </div>
          <button type="submit" class="btn btn-sm btn-primary" id="pwSubmit" disabled>
            🔑 Set New Password
          </button>
        </form>
      </div>

      <!-- Unlock -->
      <?php if ($isLocked): ?>
      <div class="sec-action">
        <div class="desc">
          <strong>Account Locked</strong>
          <span>Locked until <?= date('d M Y H:i', strtotime($u['locked_until'])) ?>
            (<?= $u['failed_login_count'] ?> failed attempts)</span>
        </div>
        <form method="POST" style="display:inline">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="unlock">
          <button class="btn btn-sm btn-primary">🔓 Unlock Account</button>
        </form>
      </div>
      <?php else: ?>
      <div class="sec-action">
        <div class="desc">
          <strong>Account Status</strong>
          <span>No lockout · <?= $u['failed_login_count'] ?> failed login attempt<?= $u['failed_login_count']!=1?'s':'' ?></span>
        </div>
        <span style="font-size:.78rem;color:#16a34a;font-weight:600">✅ Normal</span>
      </div>
      <?php endif; ?>

      <!-- Terms -->
      <div class="sec-action">
        <div class="desc">
          <strong>Privacy &amp; Terms Acceptance</strong>
          <span><?= $u['privacy_accepted_at']
            ? 'Accepted ' . date('d M Y H:i', strtotime($u['privacy_accepted_at']))
            : 'Not yet accepted — user will be prompted on next login' ?></span>
        </div>
        <?php if ($u['privacy_accepted_at'] && !$isSelf): ?>
        <form method="POST" style="display:inline"
              onsubmit="return confirm('Revoke terms acceptance? The user will be forced to re-read and re-accept before accessing the system.')">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="revoke_terms">
          <button class="btn btn-sm btn-secondary">↩ Revoke</button>
        </form>
        <?php elseif (!$u['privacy_accepted_at']): ?>
          <span class="flag-badge noterms">📋 Pending</span>
        <?php endif; ?>
      </div>

    </div>
  </div>

  <!-- ══ Account Info ══ -->
  <div class="edit-card">
    <div class="edit-card-header">ℹ️ Account Information</div>
    <div class="edit-card-body">
      <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:.65rem">
        <?php
        $info = [
          'User ID'      => '#' . $u['id'],
          'Role'         => roleName($u['role']),
          'Created'      => date('d M Y H:i', strtotime($u['created_at'])),
          'Last Login'   => $u['last_login_at'] ? date('d M Y H:i', strtotime($u['last_login_at'])) : 'Never',
          'Last IP'      => $u['last_ip'] ?? '—',
          'Password Set' => $u['password_changed_at'] ? date('d M Y', strtotime($u['password_changed_at'])) : '—',
        ];
        foreach ($info as $lbl => $val): ?>
          <div style="background:#f8fafc;border:1px solid var(--clr-border);border-radius:.4rem;padding:.55rem .75rem">
            <div style="font-size:.7rem;color:var(--clr-muted);text-transform:uppercase;letter-spacing:.05em;margin-bottom:.15rem"><?= $lbl ?></div>
            <div style="font-size:.85rem;font-weight:600"><?= e($val) ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

</div><!-- /.edit-sections -->

<script>
const STAFF_ROLES  = <?= json_encode(STAFF_PROFILE_ROLES) ?>;
const DOCTOR_ROLES = ['doctor'];

function toggleRoleFields() {
  const role = (document.getElementById('roleSelect') || {value:''}).value;
  document.getElementById('patientFields').style.display = role === 'patient'             ? '' : 'none';
  document.getElementById('doctorFields').style.display  = DOCTOR_ROLES.includes(role)   ? '' : 'none';
  document.getElementById('staffFields').style.display   = STAFF_ROLES.includes(role)    ? '' : 'none';
}

function toggleSection(id) {
  const el = document.getElementById(id);
  el.style.display = el.style.display === 'none' ? 'block' : 'none';
}

const MIN = <?= $minLen ?>;
let strengthOk = false, matchOk = false;

function checkStrength(val) {
  const rules = {
    'r-len':   val.length >= MIN,
    'r-upper': /[A-Z]/.test(val),
    'r-lower': /[a-z]/.test(val),
    'r-num':   /[0-9]/.test(val),
    'r-sym':   /[\W_]/.test(val),
  };
  let met = Object.values(rules).filter(Boolean).length;
  Object.entries(rules).forEach(([id, ok]) =>
    document.getElementById(id)?.classList.toggle('met', ok));
  const bar   = document.getElementById('pwBar');
  const color = met <= 2 ? '#ef4444' : met <= 3 ? '#f59e0b' : met === 4 ? '#3b82f6' : '#22c55e';
  bar.style.width      = (met / 5 * 100) + '%';
  bar.style.background = color;
  strengthOk = met === 5;
  checkBtn(); checkMatch();
}

function checkMatch() {
  const pw  = document.getElementById('adminPw')?.value  || '';
  const cn  = document.getElementById('adminPwC')?.value || '';
  const msg = document.getElementById('matchMsg');
  if (!msg) return;
  if (!cn) { msg.textContent=''; matchOk=false; checkBtn(); return; }
  if (pw === cn) { msg.style.color='#166534'; msg.textContent='✓ Match'; matchOk=true; }
  else           { msg.style.color='#dc2626'; msg.textContent='✗ No match'; matchOk=false; }
  checkBtn();
}

function checkBtn() {
  const btn = document.getElementById('pwSubmit');
  if (btn) btn.disabled = !(strengthOk && matchOk);
}

<?php if ($pwErrors): ?>
document.getElementById('pwSection').style.display = 'block';
<?php endif; ?>
</script>

<?php include __DIR__ . '/../../includes/layout_footer.php'; ?>
