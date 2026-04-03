<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('doctor', 'admin');
$user = currentUser();

$patientId = (int)($_GET['id'] ?? 0);
if (!$patientId) { flash('error','No patient specified.'); redirect('/public/patients.php'); }

$profile = PatientService::getProfile($patientId);
if (!$profile) { flash('error','Patient not found.'); redirect('/public/patients.php'); }

// PHI access log (HIPAA §164.312(b))
auditLog('phi_access', 'patients', $patientId, ['section' => 'edit', 'tab' => $_GET['tab'] ?? 'demographics']);

$activeTab = $_GET['tab'] ?? 'demographics';
$tabs      = ['demographics','medical','conditions','questionnaires','social','thresholds','guarantor','insurance','devices'];

// ── Handle POST ──────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'save_demographics') {
        $t = fn(string $k): string => trim($_POST[$k] ?? '');
        PatientService::updateProfile($patientId, [
            // Split name (also auto-updates full_name)
            'first_name'      => $t('first_name'),
            'last_name'       => $t('last_name'),
            'middle_name'     => $t('middle_name'),
            'suffix'          => $t('suffix'),
            // Login / contact on users table
            'email'           => $t('email'),
            // Demographics
            'date_of_birth'   => $_POST['date_of_birth'] ?: null,
            'gender'          => $t('gender'),
            'marital_status'  => $t('marital_status'),
            'race'            => $t('race'),
            'ethnicity'       => $t('ethnicity'),
            'language'        => $t('language'),
            'blood_type'      => $_POST['blood_type'] ?: null,
            // Contact
            'cell_phone'      => $t('cell_phone'),
            'home_phone'      => $t('home_phone'),
            'work_phone'      => $t('work_phone'),
            // Address
            'address1'        => $t('address1'),
            'address2'        => $t('address2'),
            'city'            => $t('city'),
            'state'           => $t('state'),
            'zip'             => $t('zip'),
            // SSN (sensitive)
            'ssn'             => $t('ssn'),
            // Clinical
            'height_cm'       => $_POST['height_cm'] !== '' ? (float)$_POST['height_cm'] : null,
            'weight_kg'       => $_POST['weight_kg'] !== '' ? (float)$_POST['weight_kg'] : null,
            'emergency_name'  => $t('emergency_name'),
            'emergency_phone' => $t('emergency_phone'),
            'assigned_doctor' => !empty($_POST['assigned_doctor']) ? (int)$_POST['assigned_doctor'] : null,
        ]);
        flash('success', 'Demographics saved.');
        redirect('/public/patients_edit.php?id=' . $patientId . '&tab=demographics');

    } elseif ($action === 'add_allergy') {
        $aid = (int)$_POST['allergy_id'];
        $sev = $_POST['severity'] ?: 'moderate';
        $rxn = trim($_POST['reaction'] ?? '');
        if ($aid) PatientService::addAllergy($patientId, $aid, $sev, $rxn);
        redirect('/public/patients_edit.php?id=' . $patientId . '&tab=medical');

    } elseif ($action === 'remove_allergy') {
        PatientService::removeAllergy((int)$_POST['row_id'], $patientId);
        redirect('/public/patients_edit.php?id=' . $patientId . '&tab=medical');

    } elseif ($action === 'add_comorbidity') {
        $code  = strtoupper(trim($_POST['icd10_code'] ?? ''));
        $notes = trim($_POST['notes'] ?? '');
        if ($code) PatientService::addComorbidity($patientId, $code, $notes);
        redirect('/public/patients_edit.php?id=' . $patientId . '&tab=medical');

    } elseif ($action === 'remove_comorbidity') {
        PatientService::removeComorbidity((int)$_POST['row_id'], $patientId);
        redirect('/public/patients_edit.php?id=' . $patientId . '&tab=medical');

    } elseif ($action === 'save_conditions') {
        $newConds  = array_values(array_filter(array_map('trim', (array)($_POST['conditions'] ?? []))));
        $prevConds = array_values(array_filter(array_map('trim', explode(',', $profile['conditions'] ?? ''))));

        PatientService::updateProfile($patientId, [
            'conditions' => implode(',', $newConds)
        ]);

        // Activate monitoring: newly checked conditions get a default level if none exists yet
        foreach (array_diff($newConds, $prevConds) as $ck) {
            if (!array_key_exists($ck, ConditionService::CONDITIONS)) continue;
            if (!ConditionService::getPatientLevel($patientId, $ck)) {
                $defaultCode = ConditionService::getDefaultLevelCode($ck);
                if ($defaultCode) {
                    ConditionService::setLevel(
                        $patientId, $ck, $defaultCode,
                        'manual', (int)$user['id'],
                        'Initial level set when condition was activated.',
                        null, false
                    );
                }
            }
        }

        // Deactivate monitoring: removed conditions clear their level row
        foreach (array_diff($prevConds, $newConds) as $ck) {
            ConditionService::removeLevel($patientId, $ck);
        }

        flash('success', 'Conditions saved and clinical monitoring updated.');
        redirect('/public/patients_edit.php?id=' . $patientId . '&tab=conditions');

    } elseif ($action === 'save_thresholds') {
        $fields = [
            // T1 (outer bounds)
            'hr_min','hr_max','systolic_min','systolic_max',
            'diastolic_min','diastolic_max','rr_min','rr_max','spo2_min',
            'temp_min','temp_max','glucose_min','glucose_max',
            // T2
            'hr_min_t2','hr_max_t2','systolic_min_t2','systolic_max_t2',
            'diastolic_min_t2','diastolic_max_t2','rr_min_t2','rr_max_t2','spo2_min_t2',
            'temp_min_t2','temp_max_t2','glucose_min_t2','glucose_max_t2',
            // T3
            'hr_min_t3','hr_max_t3','systolic_min_t3','systolic_max_t3',
            'diastolic_min_t3','diastolic_max_t3','rr_min_t3','rr_max_t3','spo2_min_t3',
            'temp_min_t3','temp_max_t3','glucose_min_t3','glucose_max_t3',
        ];
        $sets   = [];
        $params = [$patientId];
        foreach ($fields as $f) {
            $v        = isset($_POST[$f]) && $_POST[$f] !== '' ? (float)$_POST[$f] : null;
            $params[] = $v;
            $sets[]   = "{$f}=?";
        }
        // Duplicate params for the ON DUPLICATE KEY UPDATE portion
        $updateParams = array_slice($params, 1);
        DB::execute(
            'INSERT INTO alert_thresholds (patient_id,' . implode(',', $fields) . ') VALUES (?'
            . str_repeat(',?', count($fields)) . ')'
            . ' ON DUPLICATE KEY UPDATE ' . implode(',', $sets),
            array_merge($params, $updateParams)
        );
        auditLog('update_thresholds', 'alert_thresholds', $patientId);
        flash('success', 'Alert thresholds saved.');
        redirect('/public/patients_edit.php?id=' . $patientId . '&tab=thresholds');

    } elseif ($action === 'assign_questionnaire') {
        $pid   = (int)$_POST['protocol_id'];
        $sd    = trim($_POST['start_date'] ?? date('Y-m-d'));
        $ed    = trim($_POST['end_date']   ?? '') ?: null;
        $notes = trim($_POST['notes']      ?? '');
        if ($pid) {
            QuestionnaireService::assignProtocol($patientId, $pid, (int)$user['id'], $sd, $ed, $notes);
            flash('success', 'Questionnaire assigned.');
        }
        redirect('/public/patients_edit.php?id=' . $patientId . '&tab=questionnaires');

    } elseif ($action === 'deactivate_questionnaire') {
        QuestionnaireService::deactivateProtocol($patientId, (int)$_POST['protocol_id']);
        flash('success', 'Questionnaire deactivated.');
        redirect('/public/patients_edit.php?id=' . $patientId . '&tab=questionnaires');

    } elseif ($action === 'save_social') {
        PatientService::saveSocialHistory($patientId, [
            'smoking_status'        => $_POST['smoking_status']        ?: null,
            'smoking_packs_per_day' => $_POST['smoking_packs_per_day'] !== '' ? (float)$_POST['smoking_packs_per_day'] : null,
            'smoking_years'         => $_POST['smoking_years']         !== '' ? (int)$_POST['smoking_years']           : null,
            'alcohol_status'        => $_POST['alcohol_status']        ?: null,
            'alcohol_drinks_week'   => $_POST['alcohol_drinks_week']   !== '' ? (int)$_POST['alcohol_drinks_week']     : null,
            'exercise_level'        => $_POST['exercise_level']        ?: null,
            'exercise_days_week'    => $_POST['exercise_days_week']    !== '' ? (int)$_POST['exercise_days_week']      : null,
            'exercise_types'        => trim($_POST['exercise_types']   ?? ''),
            'diet_type'             => $_POST['diet_type']             ?: null,
            'diet_notes'            => trim($_POST['diet_notes']       ?? ''),
            'occupation'            => trim($_POST['occupation']       ?? ''),
            'marital_status'        => $_POST['marital_status']        ?: null,
            'living_situation'      => $_POST['living_situation']      ?: null,
            'recreational_drugs'    => $_POST['recreational_drugs']    ?: null,
            'recreational_notes'    => trim($_POST['recreational_notes'] ?? ''),
            'notes'                 => trim($_POST['notes']            ?? ''),
        ]);
        flash('success', 'Social history saved.');
        redirect('/public/patients_edit.php?id=' . $patientId . '&tab=social');

    } elseif ($action === 'save_guarantor') {
        PatientService::saveGuarantor($patientId, [
            'last_name'     => trim($_POST['last_name']    ?? ''),
            'first_name'    => trim($_POST['first_name']   ?? ''),
            'middle_name'   => trim($_POST['middle_name']  ?? ''),
            'suffix'        => trim($_POST['suffix']       ?? ''),
            'email'         => trim($_POST['email']        ?? ''),
            'date_of_birth' => $_POST['date_of_birth']    ?: null,
            'gender'        => $_POST['gender']            ?: null,
            'address1'      => trim($_POST['address1']     ?? ''),
            'address2'      => trim($_POST['address2']     ?? ''),
            'city'          => trim($_POST['city']         ?? ''),
            'state'         => trim($_POST['state']        ?? ''),
            'zip'           => trim($_POST['zip']          ?? ''),
            'cell_phone'    => trim($_POST['cell_phone']   ?? ''),
            'work_phone'    => trim($_POST['work_phone']   ?? ''),
            'home_phone'    => trim($_POST['home_phone']   ?? ''),
            'ssn'           => trim($_POST['ssn']          ?? ''),
            'relationship'  => trim($_POST['relationship'] ?? ''),
            'language'      => trim($_POST['language']     ?? ''),
        ]);
        flash('success', 'Guarantor information saved.');
        redirect('/public/patients_edit.php?id=' . $patientId . '&tab=guarantor');

    } elseif ($action === 'save_insurance') {
        $fields = [
            'last_name','first_name','middle_name','suffix',
            'email','date_of_birth','gender',
            'address1','address2','city','state','zip',
            'cell_phone','work_phone','home_phone',
            'ssn','insurance_company','policy_number',
            'group_name','group_number','eff_date','exp_date',
            'relationship',
        ];
        foreach (['primary','secondary','tertiary'] as $type) {
            $data = [];
            foreach ($fields as $f) {
                $key = $type . '_' . $f;
                $data[$f] = trim($_POST[$key] ?? '');
            }
            PatientService::saveInsuranceCoverage($patientId, $type, $data);
        }
        flash('success', 'Insurance information saved.');
        redirect('/public/patients_edit.php?id=' . $patientId . '&tab=insurance');

    } elseif ($action === 'assign_device') {
        $deviceId = (int)($_POST['device_id'] ?? 0);
        $notes    = trim($_POST['notes'] ?? '');
        if ($deviceId) {
            DeviceService::assignToPatient($patientId, $deviceId, (int)$user['id'], $notes);
            flash('success', 'Device assigned to patient.');
        }
        redirect('/public/patients_edit.php?id=' . $patientId . '&tab=devices');

    } elseif ($action === 'return_device') {
        $assignmentId = (int)($_POST['assignment_id'] ?? 0);
        if ($assignmentId) {
            DeviceService::returnDevice($assignmentId, (int)$user['id']);
            flash('success', 'Device returned.');
        }
        redirect('/public/patients_edit.php?id=' . $patientId . '&tab=devices');
    }
}

// ── Load tab data ────────────────────────────────────────────────
$thresholds    = DB::queryOne('SELECT * FROM alert_thresholds WHERE patient_id=?', [$patientId]) ?? [];
$allergies     = PatientService::getAllergies($patientId);
$comorbidities = PatientService::getComorbidities($patientId);
$social        = PatientService::getSocialHistory($patientId);
$doctors       = DB::query('SELECT u.id, u.full_name, dp.specialty FROM users u JOIN doctor_profiles dp ON dp.user_id=u.id WHERE u.role="doctor" AND u.is_active=1 ORDER BY u.full_name');
$conditionLevels         = ConditionService::getPatientAllLevels($patientId);
$guarantor               = PatientService::getGuarantor($patientId);
$insurance               = PatientService::getInsurance($patientId);
$patientDevices          = DeviceService::getPatientDevices($patientId, false); // all history
$availableDevices        = DeviceService::listAvailableDevices();
$assignedQuestionnaires  = QuestionnaireService::getPatientProtocols($patientId);
$allQuestProtocols       = QuestionnaireService::allProtocols();
$assignedQuestProtoIds   = array_column(
    array_filter($assignedQuestionnaires, fn($p) => $p['is_active']),
    'protocol_id'
);

$pageTitle  = 'Edit — ' . $profile['full_name'];
$activePage = 'patients';
include __DIR__ . '/../includes/layout_header.php';
?>

<div style="margin-bottom:1rem;display:flex;align-items:center;gap:.75rem">
  <a href="<?= APP_PATH ?>/public/patients.php?id=<?= $patientId ?>" class="btn btn-sm btn-secondary">← Back to Profile</a>
  <h2 style="margin:0;font-size:1.1rem;font-weight:700"><?= e($profile['full_name']) ?> — Edit</h2>
</div>

<!-- Tabs -->
<div style="display:flex;gap:0;border-bottom:2px solid var(--clr-border);margin-bottom:1.25rem">
  <?php $tabLabels = ['demographics'=>'Demographics','medical'=>'Allergies & Comorbidities','conditions'=>'Chronic / Medical Conditions','questionnaires'=>'📋 Questionnaires','social'=>'Social History','thresholds'=>'⚠ Alert Thresholds','guarantor'=>'👤 Guarantor','insurance'=>'🏥 Insurance','devices'=>'📡 Devices'];
  foreach ($tabLabels as $key => $label): ?>
  <a href="<?= APP_PATH ?>/public/patients_edit.php?id=<?= $patientId ?>&tab=<?= $key ?>"
     style="padding:.5rem 1.1rem;font-size:.85rem;font-weight:<?= $activeTab===$key?'700':'500' ?>;
            color:<?= $activeTab===$key?'var(--clr-primary)':'var(--clr-muted)' ?>;
            border-bottom:2px solid <?= $activeTab===$key?'var(--clr-primary)':'transparent' ?>;
            margin-bottom:-2px;text-decoration:none">
    <?= $label ?>
  </a>
  <?php endforeach; ?>
</div>

<?php if ($activeTab === 'demographics'): ?>
<!-- ── Demographics Tab ── -->
<?php
$pv = fn(string $k): string => htmlspecialchars($profile[$k] ?? '');
?>
<style>
.dem-section {
  font-size:.75rem;font-weight:800;text-transform:uppercase;
  letter-spacing:.06em;color:var(--clr-muted);margin:1.5rem 0 .65rem;
  padding-bottom:.35rem;border-bottom:1px solid var(--clr-border);
}
.dem-section:first-of-type { margin-top:0; }
</style>

<form method="POST" style="max-width:860px">
  <?= csrfField() ?>
  <input type="hidden" name="action" value="save_demographics">

  <!-- Identity -->
  <div class="dem-section">Identity</div>
  <div class="form-grid" style="grid-template-columns:repeat(auto-fill,minmax(180px,1fr))">
    <label>Last Name
      <input type="text" name="last_name" value="<?= $pv('last_name') ?>" placeholder="Doe">
    </label>
    <label>First Name
      <input type="text" name="first_name" value="<?= $pv('first_name') ?>" placeholder="Jane">
    </label>
    <label>Middle Name / Initial
      <input type="text" name="middle_name" value="<?= $pv('middle_name') ?>" placeholder="A">
    </label>
    <label>Suffix
      <select name="suffix">
        <option value="">—</option>
        <?php foreach (['Jr.','Sr.','II','III','IV','MD','DO','PhD','Esq.'] as $s): ?>
        <option value="<?= $s ?>" <?= ($profile['suffix']??'')===$s?'selected':'' ?>><?= $s ?></option>
        <?php endforeach; ?>
      </select>
    </label>
  </div>

  <!-- Demographics -->
  <div class="dem-section">Demographics</div>
  <div class="form-grid" style="grid-template-columns:repeat(auto-fill,minmax(180px,1fr))">
    <label>Date of Birth
      <input type="date" name="date_of_birth" value="<?= $pv('date_of_birth') ?>">
    </label>
    <label>Gender
      <select name="gender">
        <option value="">—</option>
        <?php foreach ([
          'male'=>'Male','female'=>'Female','nonbinary'=>'Non-binary',
          'transgender_m'=>'Transgender Male','transgender_f'=>'Transgender Female',
          'other'=>'Other','unknown'=>'Unknown / Prefer not to say'
        ] as $v=>$lbl): ?>
        <option value="<?= $v ?>" <?= ($profile['gender']??'')===$v?'selected':'' ?>><?= $lbl ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Marital Status
      <select name="marital_status">
        <option value="">—</option>
        <?php foreach ([
          'single'=>'Single','married'=>'Married','domestic_partner'=>'Domestic Partner',
          'separated'=>'Separated','divorced'=>'Divorced','widowed'=>'Widowed','unknown'=>'Unknown'
        ] as $v=>$lbl): ?>
        <option value="<?= $v ?>" <?= ($profile['marital_status']??'')===$v?'selected':'' ?>><?= $lbl ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Race
      <select name="race">
        <option value="">—</option>
        <?php foreach ([
          'american_indian'=>'American Indian / Alaska Native',
          'asian'=>'Asian',
          'black'=>'Black / African American',
          'pacific_islander'=>'Native Hawaiian / Pacific Islander',
          'white'=>'White',
          'multiracial'=>'Two or More Races',
          'other'=>'Other','unknown'=>'Unknown / Prefer not to say'
        ] as $v=>$lbl): ?>
        <option value="<?= $v ?>" <?= ($profile['race']??'')===$v?'selected':'' ?>><?= $lbl ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Ethnicity
      <select name="ethnicity">
        <option value="">—</option>
        <?php foreach ([
          'hispanic'=>'Hispanic or Latino',
          'not_hispanic'=>'Not Hispanic or Latino',
          'unknown'=>'Unknown / Prefer not to say'
        ] as $v=>$lbl): ?>
        <option value="<?= $v ?>" <?= ($profile['ethnicity']??'')===$v?'selected':'' ?>><?= $lbl ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Preferred Language
      <input type="text" name="language" value="<?= $pv('language') ?>" placeholder="English">
    </label>
    <label>Blood Type
      <select name="blood_type">
        <option value="">—</option>
        <?php foreach (['A+','A-','B+','B-','AB+','AB-','O+','O-'] as $bt): ?>
        <option value="<?= $bt ?>" <?= ($profile['blood_type']??'')===$bt?'selected':'' ?>><?= $bt ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label style="position:relative">SSN
      <div style="position:relative">
        <input type="password" name="ssn" id="dem_ssn"
               value="<?= $pv('ssn') ?>" placeholder="XXX-XX-XXXX"
               autocomplete="off" style="padding-right:2.2rem">
        <button type="button" onclick="toggleDemSsn()"
                style="position:absolute;right:.45rem;top:50%;transform:translateY(-50%);
                       background:none;border:none;cursor:pointer;font-size:.9rem;
                       color:var(--clr-muted)" title="Show / hide">👁</button>
      </div>
      <span style="font-size:.7rem;color:#b45309">⚠️ Sensitive — handle per HIPAA</span>
    </label>
  </div>

  <!-- Contact Information -->
  <div class="dem-section">Contact Information</div>
  <div class="form-grid" style="grid-template-columns:repeat(auto-fill,minmax(200px,1fr))">
    <label>Email Address
      <input type="email" name="email" value="<?= $pv('email') ?>" placeholder="jane.doe@email.com">
    </label>
    <label>Cell Phone
      <input type="tel" name="cell_phone" value="<?= $pv('cell_phone') ?>" placeholder="(555) 000-0000">
    </label>
    <label>Home Phone
      <input type="tel" name="home_phone" value="<?= $pv('home_phone') ?>" placeholder="(555) 000-0000">
    </label>
    <label>Work Phone
      <input type="tel" name="work_phone" value="<?= $pv('work_phone') ?>" placeholder="(555) 000-0000">
    </label>
  </div>

  <!-- Address -->
  <div class="dem-section">Address</div>
  <div class="form-grid" style="grid-template-columns:repeat(auto-fill,minmax(200px,1fr))">
    <label style="grid-column:span 2">Address Line 1
      <input type="text" name="address1" value="<?= $pv('address1') ?>" placeholder="123 Main Street">
    </label>
    <label style="grid-column:span 2">Address Line 2
      <input type="text" name="address2" value="<?= $pv('address2') ?>" placeholder="Apt, Suite, Unit…">
    </label>
    <label>City
      <input type="text" name="city" value="<?= $pv('city') ?>" placeholder="Springfield">
    </label>
    <label>State / Province
      <input type="text" name="state" value="<?= $pv('state') ?>" placeholder="IL">
    </label>
    <label>ZIP / Postal Code
      <input type="text" name="zip" value="<?= $pv('zip') ?>" placeholder="62701">
    </label>
  </div>

  <!-- Clinical -->
  <div class="dem-section">Clinical Measurements</div>
  <div class="form-grid" style="grid-template-columns:repeat(auto-fill,minmax(180px,1fr))">
    <label>Height (cm)
      <input type="number" name="height_cm" step="0.1" value="<?= $pv('height_cm') ?>" placeholder="170">
    </label>
    <label>Weight (kg)
      <input type="number" name="weight_kg" step="0.1" value="<?= $pv('weight_kg') ?>" placeholder="70">
    </label>
  </div>

  <!-- Emergency Contact -->
  <div class="dem-section">Emergency Contact</div>
  <div class="form-grid" style="grid-template-columns:repeat(auto-fill,minmax(220px,1fr))">
    <label>Contact Name
      <input type="text" name="emergency_name" value="<?= $pv('emergency_name') ?>" placeholder="John Doe">
    </label>
    <label>Contact Phone
      <input type="tel" name="emergency_phone" value="<?= $pv('emergency_phone') ?>" placeholder="(555) 000-0000">
    </label>
  </div>

  <!-- Clinical Admin -->
  <div class="dem-section">Clinical Administration</div>
  <div class="form-grid" style="grid-template-columns:repeat(auto-fill,minmax(260px,1fr))">
    <label>Assigned Doctor
      <select name="assigned_doctor">
        <option value="">— None —</option>
        <?php foreach ($doctors as $d): ?>
        <option value="<?= $d['id'] ?>" <?= (int)($profile['assigned_doctor']??0)===(int)$d['id']?'selected':'' ?>>
          <?= e($d['full_name']) ?><?= $d['specialty']?' ('.$d['specialty'].')':'' ?>
        </option>
        <?php endforeach; ?>
      </select>
    </label>
  </div>

  <div style="margin-top:1.5rem;display:flex;gap:.5rem">
    <button type="submit" class="btn btn-primary">💾 Save Demographics</button>
    <a href="<?= APP_PATH ?>/public/patients.php?id=<?= $patientId ?>" class="btn btn-secondary">Cancel</a>
  </div>
</form>

<script>
function toggleDemSsn() {
  const f = document.getElementById('dem_ssn');
  f.type = f.type === 'password' ? 'text' : 'password';
}
</script>

<?php elseif ($activeTab === 'medical'): ?>
<!-- ── Allergies & Comorbidities Tab ── -->

<!-- Allergies -->
<div class="card" style="margin-bottom:1rem">
  <div class="card-title">💊 Allergies</div>

  <?php if (empty($allergies)): ?>
    <p class="text-muted" style="font-size:.85rem;margin-bottom:1rem">No allergies recorded yet.</p>
  <?php else: ?>
  <table style="width:100%;font-size:.85rem;margin-bottom:1rem">
    <thead><tr><th>Name</th><th>Category</th><th>Severity</th><th>Reaction</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($allergies as $al): ?>
    <tr>
      <td><?= e($al['name']) ?></td>
      <td><?= ucfirst($al['category']) ?></td>
      <td><?= e($al['severity'] ?? '—') ?></td>
      <td><?= e($al['reaction'] ?? '—') ?></td>
      <td>
        <form method="POST" style="display:inline">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="remove_allergy">
          <input type="hidden" name="row_id" value="<?= $al['id'] ?>">
          <button class="btn btn-sm btn-danger" onclick="return confirm('Remove?')">✕</button>
        </form>
      </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <div style="border-top:1px solid var(--clr-border);padding-top:1rem">
    <div style="font-size:.85rem;font-weight:600;margin-bottom:.5rem">Add Allergy</div>
    <form method="POST">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="add_allergy">
      <input type="hidden" name="allergy_id" id="allergyId" value="">
      <div class="form-grid">
        <label>Search Allergy
          <div style="position:relative">
            <input type="text" id="allergySearch" placeholder="e.g. Penicillin, Peanut, Pollen…" autocomplete="off">
            <div id="allergyDropdown" style="display:none;position:absolute;z-index:999;background:#fff;border:1px solid var(--clr-border);border-radius:var(--radius);width:100%;max-height:200px;overflow-y:auto;box-shadow:0 4px 12px #0002"></div>
          </div>
          <div id="allergySelected" style="font-size:.75rem;color:var(--clr-primary);margin-top:.25rem"></div>
        </label>
        <label>Category Filter
          <select id="allergyCategory">
            <option value="">All categories</option>
            <option value="drug">Drug</option>
            <option value="food">Food</option>
            <option value="environmental">Environmental</option>
          </select>
        </label>
        <label>Severity
          <select name="severity">
            <option value="mild">Mild</option>
            <option value="moderate" selected>Moderate</option>
            <option value="severe">Severe</option>
          </select>
        </label>
        <label>Reaction<input type="text" name="reaction" placeholder="e.g. rash, anaphylaxis"></label>
      </div>
      <button type="submit" class="btn btn-sm btn-primary" style="margin-top:.75rem">Add Allergy</button>
    </form>
  </div>
</div>

<!-- Comorbidities -->
<div class="card">
  <div class="card-title">🩺 Comorbidities (ICD-10)</div>

  <?php if (empty($comorbidities)): ?>
    <p class="text-muted" style="font-size:.85rem;margin-bottom:1rem">No comorbidities recorded yet.</p>
  <?php else: ?>
  <table style="width:100%;font-size:.85rem;margin-bottom:1rem">
    <thead><tr><th>Code</th><th>Description</th><th>Category</th><th>Noted</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($comorbidities as $c): ?>
    <tr>
      <td><strong><?= e($c['code']) ?></strong></td>
      <td><?= e($c['description'] ?? '') ?></td>
      <td><?= e($c['category'] ?? '') ?></td>
      <td><?= $c['noted_at'] ? date('d M Y', strtotime($c['noted_at'])) : '—' ?></td>
      <td>
        <form method="POST" style="display:inline">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="remove_comorbidity">
          <input type="hidden" name="row_id" value="<?= $c['id'] ?>">
          <button class="btn btn-sm btn-danger" onclick="return confirm('Remove?')">✕</button>
        </form>
      </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <div style="border-top:1px solid var(--clr-border);padding-top:1rem">
    <div style="font-size:.85rem;font-weight:600;margin-bottom:.5rem">Add Comorbidity</div>
    <form method="POST">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="add_comorbidity">
      <input type="hidden" name="icd10_code" id="icd10Code" value="">
      <label>Search ICD-10
        <div style="position:relative">
          <input type="text" id="icd10Search" placeholder="e.g. E11 or Type 2 Diabetes…" autocomplete="off">
          <div id="icd10Dropdown" style="display:none;position:absolute;z-index:999;background:#fff;border:1px solid var(--clr-border);border-radius:var(--radius);width:100%;max-height:220px;overflow-y:auto;box-shadow:0 4px 12px #0002"></div>
        </div>
        <div id="icd10Selected" style="font-size:.75rem;color:var(--clr-primary);margin-top:.25rem"></div>
      </label>
      <label style="margin-top:.5rem">Notes<input type="text" name="notes" placeholder="Optional notes"></label>
      <button type="submit" class="btn btn-sm btn-primary" style="margin-top:.75rem">Add Comorbidity</button>
    </form>
  </div>
</div>

<script>
// ── Allergy autocomplete ──────────────────────────────────────────
(function() {
  const searchEl = document.getElementById('allergySearch');
  const dropdown = document.getElementById('allergyDropdown');
  const idEl     = document.getElementById('allergyId');
  const catEl    = document.getElementById('allergyCategory');
  const selEl    = document.getElementById('allergySelected');
  let timer;

  searchEl.addEventListener('input', function() {
    clearTimeout(timer);
    const q = this.value.trim();
    if (q.length < 2) { dropdown.style.display='none'; return; }
    timer = setTimeout(() => {
      const cat = catEl.value ? '&category=' + encodeURIComponent(catEl.value) : '';
      fetch('<?= APP_PATH ?>/api/allergies.php?q=' + encodeURIComponent(q) + cat)
        .then(r=>r.json()).then(data => {
          dropdown.innerHTML = '';
          if (!data.length) { dropdown.style.display='none'; return; }
          data.forEach(item => {
            const div = document.createElement('div');
            div.style.cssText='padding:.5rem .75rem;cursor:pointer;font-size:.85rem;border-bottom:1px solid #f0f0f0';
            div.innerHTML = '<strong>' + item.name + '</strong> <span style="color:#6b7280;font-size:.75rem">(' + item.category + ')</span>';
            div.addEventListener('mousedown', e => {
              e.preventDefault();
              idEl.value = item.id;
              searchEl.value = item.name;
              selEl.textContent = '✓ Selected: ' + item.name + ' (' + item.category + ')';
              dropdown.style.display = 'none';
            });
            dropdown.appendChild(div);
          });
          dropdown.style.display = 'block';
        }).catch(()=>{});
    }, 280);
  });
  document.addEventListener('click', e => { if (!searchEl.contains(e.target)) dropdown.style.display='none'; });
})();

// ── ICD-10 autocomplete ───────────────────────────────────────────
(function() {
  const searchEl = document.getElementById('icd10Search');
  const dropdown = document.getElementById('icd10Dropdown');
  const codeEl   = document.getElementById('icd10Code');
  const selEl    = document.getElementById('icd10Selected');
  let timer;

  searchEl.addEventListener('input', function() {
    clearTimeout(timer);
    const q = this.value.trim();
    if (q.length < 2) { dropdown.style.display='none'; return; }
    timer = setTimeout(() => {
      fetch('<?= APP_PATH ?>/api/icd10.php?q=' + encodeURIComponent(q))
        .then(r=>r.json()).then(data => {
          dropdown.innerHTML = '';
          if (!data.length) { dropdown.style.display='none'; return; }
          data.forEach(item => {
            const div = document.createElement('div');
            div.style.cssText='padding:.5rem .75rem;cursor:pointer;font-size:.85rem;border-bottom:1px solid #f0f0f0';
            div.innerHTML = '<strong style="color:#0369a1">' + item.code + '</strong> — ' + item.description + (item.category ? ' <span style="color:#6b7280;font-size:.75rem">(' + item.category + ')</span>' : '');
            div.addEventListener('mousedown', e => {
              e.preventDefault();
              codeEl.value = item.code;
              searchEl.value = item.code + ' — ' + item.description;
              selEl.textContent = '✓ Selected: ' + item.code;
              dropdown.style.display = 'none';
            });
            dropdown.appendChild(div);
          });
          dropdown.style.display = 'block';
        }).catch(()=>{});
    }, 280);
  });
  document.addEventListener('click', e => { if (!searchEl.contains(e.target)) dropdown.style.display='none'; });
})();
</script>

<?php elseif ($activeTab === 'conditions'): ?>
<!-- ── Chronic / Medical Conditions Tab ── -->
<?php
$conditionList = [
    'chf'             => ['icon' => '💓', 'label' => 'Congestive Heart Failure',        'desc' => 'Systolic or diastolic HF'],
    'hypertension'    => ['icon' => '💢', 'label' => 'Hypertension',                   'desc' => 'High blood pressure'],
    'diabetes_t2'     => ['icon' => '🩸', 'label' => 'Type 2 Diabetes',               'desc' => 'Non-insulin-dependent DM'],
    'copd'            => ['icon' => '🫁', 'label' => 'COPD',                           'desc' => 'Chronic obstructive pulmonary disease'],
    'pneumonia'       => ['icon' => '🌡️', 'label' => 'Pneumonia',                      'desc' => 'Bacterial, viral or aspiration'],
    'sepsis'          => ['icon' => '🦠', 'label' => 'Sepsis',                         'desc' => 'Life-threatening infection response'],
    'uti'             => ['icon' => '🔬', 'label' => 'UTI',                            'desc' => 'Urinary tract infection'],
    'aki'             => ['icon' => '🫘', 'label' => 'AKI',                            'desc' => 'Acute kidney injury'],
    'encephalopathy'  => ['icon' => '🧠', 'label' => 'Acute Encephalopathy / Delirium','desc' => 'Altered mental status'],
];
$currentConds = array_filter(array_map('trim', explode(',', $profile['conditions'] ?? '')));

// Tier styling (shared with clinical panel below)
$tierBg    = [1 => '#dcfce7', 2 => '#fef3c7', 3 => '#fee2e2'];
$tierColor = [1 => '#166534', 2 => '#92400e', 3 => '#991b1b'];
$tierIcon  = [1 => '🟢',      2 => '🟡',      3 => '🔴'];
?>

<style>
.cond-card {
  background: var(--clr-surface);
  border: 2px solid var(--clr-border);
  border-radius: var(--radius);
  padding: .875rem 1rem;
  transition: border-color .15s, background .15s, box-shadow .15s;
  user-select: none;
}
.cond-card:hover {
  border-color: var(--clr-primary);
  box-shadow: 0 0 0 3px rgba(14,165,233,.1);
}
.cond-card.cond-checked {
  border-color: var(--clr-primary);
  background: #f0f9ff;
}
.section-divider {
  border: none;
  border-top: 2px solid var(--clr-border);
  margin: 2rem 0 1.5rem;
}
.section-sub-title {
  font-size:.82rem;font-weight:800;text-transform:uppercase;
  letter-spacing:.06em;color:var(--clr-muted);margin-bottom:1rem;
}
</style>

<!-- ── Part 1: Active Conditions ── -->
<div style="margin-bottom:.5rem;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.5rem">
  <div class="section-sub-title" style="margin-bottom:0">Active Conditions</div>
  <p style="font-size:.78rem;color:var(--clr-muted);margin:0">
    Checking a condition starts clinical monitoring and sets an initial severity level.
    Unchecking removes it from monitoring.
  </p>
</div>

<form method="POST">
  <?= csrfField() ?>
  <input type="hidden" name="action" value="save_conditions">

  <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:.875rem;max-width:900px">
    <?php foreach ($conditionList as $val => $item):
      $checked  = in_array($val, $currentConds);
      $lvlRow   = $conditionLevels[$val] ?? null;
      $lvlTier  = (int)($lvlRow['tier'] ?? 1);
    ?>
    <label style="cursor:pointer;display:block" class="cond-card <?= $checked ? 'cond-checked' : '' ?>" data-val="<?= $val ?>">
      <input type="checkbox" name="conditions[]" value="<?= $val ?>"
             <?= $checked ? 'checked' : '' ?>
             style="position:absolute;opacity:0;width:0;height:0"
             onchange="toggleCard(this)">
      <div style="display:flex;align-items:flex-start;gap:.75rem">
        <span style="font-size:1.6rem;line-height:1;flex-shrink:0;margin-top:.1rem"><?= $item['icon'] ?></span>
        <div style="flex:1;min-width:0">
          <div style="font-weight:700;font-size:.9rem"><?= $item['label'] ?></div>
          <div class="text-muted" style="font-size:.75rem;margin-top:.1rem;line-height:1.3"><?= $item['desc'] ?></div>
          <?php if ($lvlRow): ?>
          <!-- Current severity level badge -->
          <div style="margin-top:.45rem;display:flex;align-items:center;gap:.35rem;flex-wrap:wrap">
            <span style="background:<?= $tierBg[$lvlTier] ?>;color:<?= $tierColor[$lvlTier] ?>;
                         border-radius:9999px;padding:.15em .6em;font-size:.7rem;font-weight:700;
                         white-space:nowrap">
              <?= $tierIcon[$lvlTier] ?> <?= htmlspecialchars($lvlRow['level_name']) ?>
            </span>
            <?php if ($lvlRow['needs_review']): ?>
            <span style="background:#fef3c7;color:#b45309;border-radius:9999px;
                         padding:.1em .45em;font-size:.68rem;font-weight:700">⚠️ Review</span>
            <?php endif; ?>
            <button type="button"
                    onclick="event.preventDefault();openAssessModal('<?= htmlspecialchars($val) ?>')"
                    style="background:none;border:none;color:var(--clr-primary);
                           font-size:.7rem;cursor:pointer;padding:0;text-decoration:underline">
              ✏️ Change
            </button>
          </div>
          <?php elseif ($checked): ?>
          <div style="margin-top:.4rem;font-size:.7rem;color:#b45309;font-style:italic">
            ⏳ No level assessed —
            <button type="button"
                    onclick="event.preventDefault();openAssessModal('<?= htmlspecialchars($val) ?>')"
                    style="background:none;border:none;color:var(--clr-primary);
                           font-size:.7rem;cursor:pointer;padding:0;text-decoration:underline">
              Assess now
            </button>
          </div>
          <?php endif; ?>
        </div>
        <span class="cond-check" style="flex-shrink:0;font-size:1rem;opacity:<?= $checked?1:0 ?>">✅</span>
      </div>
    </label>
    <?php endforeach; ?>
  </div>

  <div style="margin-top:1.25rem;display:flex;gap:.5rem;align-items:center">
    <button type="submit" class="btn btn-primary btn-sm">💾 Save Conditions</button>
    <span class="text-muted" style="font-size:.8rem;margin-left:.25rem" id="selectedCount">
      <?= count($currentConds) ?> condition<?= count($currentConds) !== 1 ? 's' : '' ?> selected
    </span>
  </div>
</form>

<!-- ── Part 2: Clinical Severity Assessment ── -->
<hr class="section-divider">
<div class="section-sub-title">📊 Clinical Severity Levels</div>
<p style="font-size:.8rem;color:var(--clr-muted);margin:-0.5rem 0 1rem">
  Current severity level per condition. Levels update automatically when new vitals are recorded,
  and can also be set manually here.
</p>

<?php include __DIR__ . '/../includes/_clinical_status_panel.php'; ?>

<script>
function toggleCard(checkbox) {
  const card  = checkbox.closest('.cond-card');
  const check = card.querySelector('.cond-check');
  if (checkbox.checked) {
    card.classList.add('cond-checked');
    check.style.opacity = '1';
  } else {
    card.classList.remove('cond-checked');
    check.style.opacity = '0';
  }
  const total = document.querySelectorAll('.cond-card input:checked').length;
  document.getElementById('selectedCount').textContent =
    total + ' condition' + (total !== 1 ? 's' : '') + ' selected';
}
</script>

<?php elseif ($activeTab === 'questionnaires'): ?>
<!-- ── Questionnaires Tab ── -->
<div style="display:flex;justify-content:space-between;align-items:center;
            flex-wrap:wrap;gap:.5rem;margin-bottom:1rem">
  <div class="section-sub-title" style="margin-bottom:0">Assigned Questionnaires</div>
  <?php if (!empty($assignedQuestionnaires)): ?>
    <a href="<?= APP_PATH ?>/public/questionnaire_history.php?patient_id=<?= $patientId ?>"
       class="btn btn-sm btn-secondary">📊 View History</a>
  <?php endif; ?>
</div>

<?php if (empty($assignedQuestionnaires)): ?>
  <p class="text-muted" style="font-size:.85rem;margin-bottom:1.25rem">
    No questionnaires assigned yet.
  </p>
<?php else: ?>
<div style="max-width:720px;margin-bottom:1.5rem">
  <?php foreach ($assignedQuestionnaires as $qq):
    $dueAt  = $qq['next_due_at'] ? strtotime($qq['next_due_at']) : null;
    $isDue  = $dueAt && $dueAt <= time();
  ?>
  <div style="background:var(--clr-surface);border:1px solid var(--clr-border);
              border-radius:var(--radius);padding:.75rem 1rem;margin-bottom:.4rem;
              display:flex;align-items:flex-start;justify-content:space-between;
              gap:.75rem;flex-wrap:wrap;<?= !$qq['is_active']?'opacity:.55':'' ?>">
    <div style="flex:1;min-width:0">
      <div style="font-weight:700;font-size:.875rem"><?= e($qq['name']) ?></div>
      <div style="font-size:.73rem;color:var(--clr-muted);margin-top:.15rem;
                  display:flex;gap:.5rem;flex-wrap:wrap">
        <span><?= ucfirst($qq['frequency']) ?></span>
        <?php if ($qq['is_active']): ?>
          · <span>Since <?= date('d M Y', strtotime($qq['start_date'])) ?></span>
          · <?php if ($dueAt): ?>
              <span style="color:<?= $isDue?'#dc2626':'#16a34a' ?>;font-weight:600">
                <?= $isDue ? '🔴 Due now' : '⏰ Next ' . date('d M Y H:i', $dueAt) ?>
              </span>
            <?php else: ?>
              <span>No due date set</span>
            <?php endif; ?>
          · <span><?= $qq['submission_count'] ?> submission<?= $qq['submission_count']!=1?'s':'' ?></span>
          <?php if ($qq['last_submitted_at']): ?>
            · <span>Last <?= date('d M', strtotime($qq['last_submitted_at'])) ?></span>
          <?php endif; ?>
        <?php else: ?>
          <span style="color:#dc2626">⏸ Inactive</span>
        <?php endif; ?>
      </div>
    </div>
    <div style="display:flex;gap:.3rem;align-items:flex-start;flex-shrink:0">
      <?php if ($qq['is_active']): ?>
        <a href="<?= APP_PATH ?>/public/questionnaire.php?patient_id=<?= $patientId ?>&protocol=<?= $qq['protocol_id'] ?>"
           class="btn btn-sm btn-primary">📝 Fill</a>
        <form method="POST" style="margin:0"
              onsubmit="return confirm('Deactivate this questionnaire for this patient?')">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="deactivate_questionnaire">
          <input type="hidden" name="protocol_id" value="<?= $qq['protocol_id'] ?>">
          <button class="btn btn-sm btn-danger">⏸</button>
        </form>
      <?php else: ?>
        <form method="POST" style="margin:0">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="assign_questionnaire">
          <input type="hidden" name="protocol_id" value="<?= $qq['protocol_id'] ?>">
          <input type="hidden" name="start_date" value="<?= date('Y-m-d') ?>">
          <button class="btn btn-sm btn-secondary">▶ Re-activate</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Assign new questionnaire -->
<?php
$unassignedQ = array_filter($allQuestProtocols, function($p) use ($assignedQuestProtoIds) {
    return $p['status'] === 'published' && $p['is_active'] && !in_array((int)$p['id'], $assignedQuestProtoIds);
});
?>
<?php if (!empty($unassignedQ)): ?>
<div style="background:#f8fafc;border:1px solid var(--clr-border);border-radius:var(--radius);
            padding:1rem 1.25rem;max-width:560px">
  <div style="font-size:.8rem;font-weight:700;margin-bottom:.75rem">+ Assign Questionnaire</div>
  <form method="POST">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="assign_questionnaire">
    <div class="form-grid">
      <label>
        <span>Questionnaire <span style="color:var(--clr-danger)">*</span></span>
        <select name="protocol_id" required>
          <option value="">— select —</option>
          <?php foreach ($unassignedQ as $p): ?>
            <option value="<?= $p['id'] ?>"><?= e($p['name']) ?> (<?= ucfirst($p['frequency']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>
        <span>Start Date <span style="color:var(--clr-danger)">*</span></span>
        <input type="date" name="start_date" value="<?= date('Y-m-d') ?>" required>
      </label>
      <label>
        End Date <span style="color:var(--clr-muted);font-size:.75rem">(optional)</span>
        <input type="date" name="end_date">
      </label>
      <label style="grid-column:span 2">
        Notes
        <input type="text" name="notes" maxlength="255"
               placeholder="e.g. Monitor CHF symptoms weekly">
      </label>
    </div>
    <button type="submit" class="btn btn-primary btn-sm" style="margin-top:.75rem">
      Assign Questionnaire
    </button>
  </form>
</div>
<?php elseif (!empty($allQuestProtocols)): ?>
  <p class="text-muted" style="font-size:.82rem">All available questionnaires are already assigned.</p>
<?php else: ?>
  <p class="text-muted" style="font-size:.82rem">
    No published questionnaires available yet.
    <a href="<?= APP_PATH ?>/public/admin/questionnaire_protocols.php">Manage questionnaires →</a>
  </p>
<?php endif; ?>

<?php elseif ($activeTab === 'social'): ?>
<!-- ── Social History Tab ── -->
<form method="POST">
<?= csrfField() ?>
<input type="hidden" name="action" value="save_social">

<div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;max-width:860px">

  <!-- Smoking -->
  <div class="card" style="padding:1.25rem">
    <div style="display:flex;align-items:center;gap:.6rem;margin-bottom:1rem">
      <span style="font-size:1.5rem;line-height:1">🚬</span>
      <div>
        <div style="font-weight:700;font-size:.95rem">Smoking</div>
        <div class="text-muted" style="font-size:.75rem">Tobacco use history</div>
      </div>
    </div>
    <label style="font-size:.8rem;font-weight:600;color:var(--clr-muted);text-transform:uppercase;letter-spacing:.04em">Status
      <select name="smoking_status" style="margin-top:.3rem">
        <option value="">— Select —</option>
        <?php foreach (['never'=>'Never Smoked','former'=>'Former Smoker','current'=>'Current Smoker'] as $v=>$lbl): ?>
        <option value="<?= $v ?>" <?= ($social['smoking_status']??'')===$v?'selected':'' ?>><?= $lbl ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:.75rem;margin-top:.75rem">
      <label style="font-size:.8rem;font-weight:600;color:var(--clr-muted);text-transform:uppercase;letter-spacing:.04em">Packs / Day
        <input type="number" name="smoking_packs_per_day" step="0.5" min="0" max="10" style="margin-top:.3rem" value="<?= e($social['smoking_packs_per_day']??'') ?>" placeholder="0.0">
      </label>
      <label style="font-size:.8rem;font-weight:600;color:var(--clr-muted);text-transform:uppercase;letter-spacing:.04em">Years Smoked
        <input type="number" name="smoking_years" min="0" max="80" style="margin-top:.3rem" value="<?= e($social['smoking_years']??'') ?>" placeholder="0">
      </label>
    </div>
  </div>

  <!-- Alcohol -->
  <div class="card" style="padding:1.25rem">
    <div style="display:flex;align-items:center;gap:.6rem;margin-bottom:1rem">
      <span style="font-size:1.5rem;line-height:1">🍷</span>
      <div>
        <div style="font-weight:700;font-size:.95rem">Alcohol</div>
        <div class="text-muted" style="font-size:.75rem">Alcohol consumption</div>
      </div>
    </div>
    <label style="font-size:.8rem;font-weight:600;color:var(--clr-muted);text-transform:uppercase;letter-spacing:.04em">Use Pattern
      <select name="alcohol_status" style="margin-top:.3rem">
        <option value="">— Select —</option>
        <?php foreach (['never'=>'Never','occasional'=>'Occasional','moderate'=>'Moderate (1–14/wk)','heavy'=>'Heavy (15+/wk)'] as $v=>$lbl): ?>
        <option value="<?= $v ?>" <?= ($social['alcohol_status']??'')===$v?'selected':'' ?>><?= $lbl ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label style="font-size:.8rem;font-weight:600;color:var(--clr-muted);text-transform:uppercase;letter-spacing:.04em;margin-top:.75rem;display:block">Drinks / Week
      <input type="number" name="alcohol_drinks_week" min="0" max="100" style="margin-top:.3rem" value="<?= e($social['alcohol_drinks_week']??'') ?>" placeholder="0">
    </label>
  </div>

  <!-- Exercise -->
  <div class="card" style="padding:1.25rem">
    <div style="display:flex;align-items:center;gap:.6rem;margin-bottom:1rem">
      <span style="font-size:1.5rem;line-height:1">🏃</span>
      <div>
        <div style="font-weight:700;font-size:.95rem">Physical Activity</div>
        <div class="text-muted" style="font-size:.75rem">Exercise habits</div>
      </div>
    </div>
    <label style="font-size:.8rem;font-weight:600;color:var(--clr-muted);text-transform:uppercase;letter-spacing:.04em">Activity Level
      <select name="exercise_level" style="margin-top:.3rem">
        <option value="">— Select —</option>
        <?php foreach (['sedentary'=>'Sedentary','light'=>'Light','moderate'=>'Moderate','active'=>'Active','very_active'=>'Very Active'] as $v=>$lbl): ?>
        <option value="<?= $v ?>" <?= ($social['exercise_level']??'')===$v?'selected':'' ?>><?= $lbl ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:.75rem;margin-top:.75rem">
      <label style="font-size:.8rem;font-weight:600;color:var(--clr-muted);text-transform:uppercase;letter-spacing:.04em">Days / Week
        <input type="number" name="exercise_days_week" min="0" max="7" style="margin-top:.3rem" value="<?= e($social['exercise_days_week']??'') ?>" placeholder="0">
      </label>
      <label style="font-size:.8rem;font-weight:600;color:var(--clr-muted);text-transform:uppercase;letter-spacing:.04em">Types
        <input type="text" name="exercise_types" style="margin-top:.3rem" value="<?= e($social['exercise_types']??'') ?>" placeholder="Walking, cycling…">
      </label>
    </div>
  </div>

  <!-- Diet -->
  <div class="card" style="padding:1.25rem">
    <div style="display:flex;align-items:center;gap:.6rem;margin-bottom:1rem">
      <span style="font-size:1.5rem;line-height:1">🥗</span>
      <div>
        <div style="font-weight:700;font-size:.95rem">Diet</div>
        <div class="text-muted" style="font-size:.75rem">Nutritional preferences</div>
      </div>
    </div>
    <label style="font-size:.8rem;font-weight:600;color:var(--clr-muted);text-transform:uppercase;letter-spacing:.04em">Diet Type
      <select name="diet_type" style="margin-top:.3rem">
        <option value="">— Select —</option>
        <?php foreach (['no_restriction'=>'No Restriction','vegetarian'=>'Vegetarian','vegan'=>'Vegan','diabetic'=>'Diabetic','low_sodium'=>'Low Sodium','low_fat'=>'Low Fat','gluten_free'=>'Gluten Free','other'=>'Other'] as $v=>$lbl): ?>
        <option value="<?= $v ?>" <?= ($social['diet_type']??'')===$v?'selected':'' ?>><?= $lbl ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label style="font-size:.8rem;font-weight:600;color:var(--clr-muted);text-transform:uppercase;letter-spacing:.04em;margin-top:.75rem;display:block">Notes
      <input type="text" name="diet_notes" style="margin-top:.3rem" value="<?= e($social['diet_notes']??'') ?>" placeholder="Dietary restrictions, preferences…">
    </label>
  </div>

  <!-- Occupation & Marital -->
  <div class="card" style="padding:1.25rem">
    <div style="display:flex;align-items:center;gap:.6rem;margin-bottom:1rem">
      <span style="font-size:1.5rem;line-height:1">💼</span>
      <div>
        <div style="font-weight:700;font-size:.95rem">Occupation & Living</div>
        <div class="text-muted" style="font-size:.75rem">Work and home situation</div>
      </div>
    </div>
    <label style="font-size:.8rem;font-weight:600;color:var(--clr-muted);text-transform:uppercase;letter-spacing:.04em">Occupation
      <input type="text" name="occupation" style="margin-top:.3rem" value="<?= e($social['occupation']??'') ?>" placeholder="e.g. Teacher, Engineer, Retired…">
    </label>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:.75rem;margin-top:.75rem">
      <label style="font-size:.8rem;font-weight:600;color:var(--clr-muted);text-transform:uppercase;letter-spacing:.04em">Marital Status
        <select name="marital_status" style="margin-top:.3rem">
          <option value="">— Select —</option>
          <?php foreach (['single'=>'Single','married'=>'Married','partner'=>'Partner','divorced'=>'Divorced','separated'=>'Separated','widowed'=>'Widowed'] as $v=>$lbl): ?>
          <option value="<?= $v ?>" <?= ($social['marital_status']??'')===$v?'selected':'' ?>><?= $lbl ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label style="font-size:.8rem;font-weight:600;color:var(--clr-muted);text-transform:uppercase;letter-spacing:.04em">Living Situation
        <select name="living_situation" style="margin-top:.3rem">
          <option value="">— Select —</option>
          <?php foreach (['alone'=>'Alone','with_partner'=>'With Partner','with_family'=>'With Family','nursing_home'=>'Nursing Home','other'=>'Other'] as $v=>$lbl): ?>
          <option value="<?= $v ?>" <?= ($social['living_situation']??'')===$v?'selected':'' ?>><?= $lbl ?></option>
          <?php endforeach; ?>
        </select>
      </label>
    </div>
  </div>

  <!-- Recreational Drugs -->
  <div class="card" style="padding:1.25rem">
    <div style="display:flex;align-items:center;gap:.6rem;margin-bottom:1rem">
      <span style="font-size:1.5rem;line-height:1">💊</span>
      <div>
        <div style="font-weight:700;font-size:.95rem">Recreational Substances</div>
        <div class="text-muted" style="font-size:.75rem">Non-prescribed drug use</div>
      </div>
    </div>
    <label style="font-size:.8rem;font-weight:600;color:var(--clr-muted);text-transform:uppercase;letter-spacing:.04em">Use History
      <select name="recreational_drugs" style="margin-top:.3rem">
        <option value="">— Select —</option>
        <?php foreach (['never'=>'Never','former'=>'Former Use','current'=>'Current Use'] as $v=>$lbl): ?>
        <option value="<?= $v ?>" <?= ($social['recreational_drugs']??'')===$v?'selected':'' ?>><?= $lbl ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label style="font-size:.8rem;font-weight:600;color:var(--clr-muted);text-transform:uppercase;letter-spacing:.04em;margin-top:.75rem;display:block">Details
      <input type="text" name="recreational_notes" style="margin-top:.3rem" value="<?= e($social['recreational_notes']??'') ?>" placeholder="Substance type, frequency…">
    </label>
  </div>

</div>

<!-- Additional Notes — full width -->
<div class="card" style="max-width:860px;margin-top:1rem;padding:1.25rem">
  <div style="display:flex;align-items:center;gap:.6rem;margin-bottom:.75rem">
    <span style="font-size:1.3rem;line-height:1">📝</span>
    <div style="font-weight:700;font-size:.95rem">Additional Notes</div>
  </div>
  <textarea name="notes" rows="3" placeholder="Any other relevant social or lifestyle information…" style="resize:vertical"><?= e($social['notes']??'') ?></textarea>
</div>

<div style="margin-top:1.25rem;max-width:860px;display:flex;gap:.5rem">
  <button type="submit" class="btn btn-primary">💾 Save Social History</button>
  <a href="<?= APP_PATH ?>/public/patients.php?id=<?= $patientId ?>" class="btn btn-secondary">Cancel</a>
</div>

</form>

<?php elseif ($activeTab === 'thresholds'): ?>
<!-- ── Alert Thresholds Tab ── -->
<?php
$th = $thresholds; // shorthand
$tv = fn(string $col): string => isset($th[$col]) && $th[$col] !== null ? (string)(float)$th[$col] : '';

// Metric definition: [label, unit, t1_min, t1_max, t2_min, t2_max, t3_min, t3_max]
$metrics = [
  ['Heart Rate',    'bpm',    'hr_min',       'hr_max',       'hr_min_t2',       'hr_max_t2',       'hr_min_t3',       'hr_max_t3'],
  ['Systolic BP',   'mmHg',   'systolic_min', 'systolic_max', 'systolic_min_t2', 'systolic_max_t2', 'systolic_min_t3', 'systolic_max_t3'],
  ['Diastolic BP',  'mmHg',   'diastolic_min','diastolic_max','diastolic_min_t2','diastolic_max_t2','diastolic_min_t3','diastolic_max_t3'],
  ['Resp. Rate',    'br/min', 'rr_min',       'rr_max',       'rr_min_t2',       'rr_max_t2',       'rr_min_t3',       'rr_max_t3'],
  ['SpO₂',         '%',      'spo2_min',     null,           'spo2_min_t2',     null,              'spo2_min_t3',     null],
  ['Temperature',  '°C',     'temp_min',     'temp_max',     'temp_min_t2',     'temp_max_t2',     'temp_min_t3',     'temp_max_t3'],
  ['Blood Glucose','mg/dL',  'glucose_min',  'glucose_max',  'glucose_min_t2',  'glucose_max_t2',  'glucose_min_t3',  'glucose_max_t3'],
];
?>

<style>
.thresh-table { width:100%; border-collapse:collapse; font-size:.85rem; }
.thresh-table th, .thresh-table td { padding:.55rem .75rem; border-bottom:1px solid var(--clr-border); vertical-align:middle; }
.thresh-table thead th { background:var(--clr-surface); font-size:.75rem; text-transform:uppercase; letter-spacing:.04em; color:var(--clr-muted); font-weight:700; }
.thresh-table tbody tr:hover td { background:#f8fafc; }
.tier-badge { display:inline-block; padding:.1rem .4rem; border-radius:9999px; font-size:.65rem; font-weight:800; letter-spacing:.04em; }
.tier-t1 { background:#dbeafe; color:#1d4ed8; }
.tier-t2 { background:#fef3c7; color:#b45309; }
.tier-t3 { background:#fee2e2; color:#dc2626; }
.thresh-table input[type=number] { width:80px; padding:.2rem .4rem; border:1px solid var(--clr-border); border-radius:4px; font-size:.82rem; text-align:right; }
.thresh-table input[type=number]:focus { outline:2px solid var(--clr-primary); border-color:var(--clr-primary); }
</style>

<div style="margin-bottom:1.25rem;max-width:860px">
  <div style="display:flex;gap:.75rem;margin-bottom:1rem">
    <span class="tier-badge tier-t1">T1 Advisory</span>
    <span style="font-size:.8rem;color:var(--clr-muted)">Outer boundary — informational (SLA: 48 hrs). Notifies assigned doctor.</span>
  </div>
  <div style="display:flex;gap:.75rem;margin-bottom:1rem">
    <span class="tier-badge tier-t2">T2 Warning</span>
    <span style="font-size:.8rem;color:var(--clr-muted)">Tighter boundary — action required within 4 hrs. Escalates to T3 if unacknowledged.</span>
  </div>
  <div style="display:flex;gap:.75rem">
    <span class="tier-badge tier-t3">T3 Critical</span>
    <span style="font-size:.8rem;color:var(--clr-muted)">Most critical — immediate response within 30 mins. Routes to all configured recipients.</span>
  </div>
</div>

<form method="POST">
  <?= csrfField() ?>
  <input type="hidden" name="action" value="save_thresholds">

  <div style="overflow-x:auto;max-width:860px">
    <table class="thresh-table">
      <thead>
        <tr>
          <th style="text-align:left">Metric</th>
          <th colspan="2"><span class="tier-badge tier-t1">T1 Advisory</span> (outer bounds)</th>
          <th colspan="2"><span class="tier-badge tier-t2">T2 Warning</span></th>
          <th colspan="2"><span class="tier-badge tier-t3">T3 Critical</span> (tightest)</th>
        </tr>
        <tr>
          <th></th>
          <th>Min</th><th>Max</th>
          <th>Min</th><th>Max</th>
          <th>Min</th><th>Max</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($metrics as [$label, $unit, $t1Min, $t1Max, $t2Min, $t2Max, $t3Min, $t3Max]): ?>
      <tr>
        <td><strong><?= $label ?></strong> <span style="color:var(--clr-muted);font-size:.75rem"><?= $unit ?></span></td>
        <td><?= $t1Min ? '<input type="number" name="'.$t1Min.'" step="0.1" placeholder="—" value="'.htmlspecialchars($tv($t1Min)).'">' : '<span style="color:var(--clr-muted)">n/a</span>' ?></td>
        <td><?= $t1Max ? '<input type="number" name="'.$t1Max.'" step="0.1" placeholder="—" value="'.htmlspecialchars($tv($t1Max)).'">' : '<span style="color:var(--clr-muted)">n/a</span>' ?></td>
        <td><?= $t2Min ? '<input type="number" name="'.$t2Min.'" step="0.1" placeholder="—" value="'.htmlspecialchars($tv($t2Min)).'">' : '<span style="color:var(--clr-muted)">n/a</span>' ?></td>
        <td><?= $t2Max ? '<input type="number" name="'.$t2Max.'" step="0.1" placeholder="—" value="'.htmlspecialchars($tv($t2Max)).'">' : '<span style="color:var(--clr-muted)">n/a</span>' ?></td>
        <td><?= $t3Min ? '<input type="number" name="'.$t3Min.'" step="0.1" placeholder="—" value="'.htmlspecialchars($tv($t3Min)).'">' : '<span style="color:var(--clr-muted)">n/a</span>' ?></td>
        <td><?= $t3Max ? '<input type="number" name="'.$t3Max.'" step="0.1" placeholder="—" value="'.htmlspecialchars($tv($t3Max)).'">' : '<span style="color:var(--clr-muted)">n/a</span>' ?></td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <div style="margin-top:1.5rem;padding:.875rem 1rem;background:#fffbeb;border:1px solid #fcd34d;border-radius:var(--radius);max-width:860px;font-size:.82rem;color:#78350f">
    <strong>Important:</strong> T2 bounds should be <em>within</em> T1, and T3 bounds should be <em>within</em> T2.
    For example, Heart Rate T1: 50–120, T2: 55–110, T3: 45–130 is incorrect — T3 should be <em>tighter</em> (e.g. 60–100).
    Blank fields mean that tier boundary is not set.
  </div>

  <div style="margin-top:1rem;display:flex;gap:.5rem">
    <button type="submit" class="btn btn-primary">💾 Save Thresholds</button>
    <a href="<?= APP_PATH ?>/public/patients.php?id=<?= $patientId ?>" class="btn btn-secondary">Cancel</a>
  </div>
</form>

<?php elseif ($activeTab === 'guarantor'): ?>
<!-- ── Guarantor Tab ── -->
<?php
$g  = $guarantor; // shorthand
$gv = fn(string $k): string => htmlspecialchars($g[$k] ?? '');
?>

<style>
.guar-section {
  font-size:.75rem;font-weight:800;text-transform:uppercase;
  letter-spacing:.06em;color:var(--clr-muted);margin:1.25rem 0 .6rem;
  padding-bottom:.35rem;border-bottom:1px solid var(--clr-border);
}
.guar-section:first-of-type { margin-top:0 }
</style>

<form method="POST" style="max-width:820px">
  <?= csrfField() ?>
  <input type="hidden" name="action" value="save_guarantor">

  <!-- Name -->
  <div class="guar-section">Identity</div>
  <div class="form-grid" style="grid-template-columns:repeat(auto-fill,minmax(180px,1fr))">
    <label>Last Name
      <input type="text" name="last_name" value="<?= $gv('last_name') ?>" placeholder="Doe">
    </label>
    <label>First Name
      <input type="text" name="first_name" value="<?= $gv('first_name') ?>" placeholder="Jane">
    </label>
    <label>Middle Name / Initial
      <input type="text" name="middle_name" value="<?= $gv('middle_name') ?>" placeholder="A">
    </label>
    <label>Suffix
      <select name="suffix">
        <option value="">—</option>
        <?php foreach (['Jr.','Sr.','II','III','IV','MD','DO','PhD','Esq.'] as $s): ?>
        <option value="<?= $s ?>" <?= ($g['suffix']??'')===$s?'selected':'' ?>><?= $s ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Relationship to Patient
      <select name="relationship">
        <option value="">— Select —</option>
        <?php foreach ([
          'self'=>'Self','spouse'=>'Spouse','parent'=>'Parent','child'=>'Child',
          'sibling'=>'Sibling','grandparent'=>'Grandparent','grandchild'=>'Grandchild',
          'guardian'=>'Legal Guardian','employer'=>'Employer','other'=>'Other'
        ] as $v=>$lbl): ?>
        <option value="<?= $v ?>" <?= ($g['relationship']??'')===$v?'selected':'' ?>><?= $lbl ?></option>
        <?php endforeach; ?>
      </select>
    </label>
  </div>

  <!-- Demographics -->
  <div class="guar-section">Demographics</div>
  <div class="form-grid" style="grid-template-columns:repeat(auto-fill,minmax(180px,1fr))">
    <label>Date of Birth
      <input type="date" name="date_of_birth" value="<?= $gv('date_of_birth') ?>">
    </label>
    <label>Gender
      <select name="gender">
        <option value="">—</option>
        <?php foreach (['male'=>'Male','female'=>'Female','other'=>'Other / Non-binary','unknown'=>'Unknown'] as $v=>$lbl): ?>
        <option value="<?= $v ?>" <?= ($g['gender']??'')===$v?'selected':'' ?>><?= $lbl ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Preferred Language
      <input type="text" name="language" value="<?= $gv('language') ?>" placeholder="English">
    </label>
    <label style="position:relative">
      SSN
      <div style="position:relative">
        <input type="password" name="ssn" id="guarantor_ssn"
               value="<?= $gv('ssn') ?>"
               placeholder="XXX-XX-XXXX"
               autocomplete="off"
               style="padding-right:2.2rem">
        <button type="button" onclick="toggleSsn()"
                style="position:absolute;right:.45rem;top:50%;transform:translateY(-50%);
                       background:none;border:none;cursor:pointer;font-size:.9rem;
                       color:var(--clr-muted)" title="Show / hide">👁</button>
      </div>
      <span style="font-size:.7rem;color:#b45309">⚠️ Sensitive — handle per HIPAA</span>
    </label>
  </div>

  <!-- Contact -->
  <div class="guar-section">Contact Information</div>
  <div class="form-grid" style="grid-template-columns:repeat(auto-fill,minmax(200px,1fr))">
    <label>Email Address
      <input type="email" name="email" value="<?= $gv('email') ?>" placeholder="jane.doe@email.com">
    </label>
    <label>Cell Phone
      <input type="tel" name="cell_phone" value="<?= $gv('cell_phone') ?>" placeholder="(555) 000-0000">
    </label>
    <label>Home Phone
      <input type="tel" name="home_phone" value="<?= $gv('home_phone') ?>" placeholder="(555) 000-0000">
    </label>
    <label>Work Phone
      <input type="tel" name="work_phone" value="<?= $gv('work_phone') ?>" placeholder="(555) 000-0000">
    </label>
  </div>

  <!-- Address -->
  <div class="guar-section">Address</div>
  <div class="form-grid" style="grid-template-columns:repeat(auto-fill,minmax(200px,1fr))">
    <label style="grid-column:span 2">Address Line 1
      <input type="text" name="address1" value="<?= $gv('address1') ?>" placeholder="123 Main Street">
    </label>
    <label style="grid-column:span 2">Address Line 2
      <input type="text" name="address2" value="<?= $gv('address2') ?>" placeholder="Apt, Suite, Unit…">
    </label>
    <label>City
      <input type="text" name="city" value="<?= $gv('city') ?>" placeholder="Springfield">
    </label>
    <label>State / Province
      <input type="text" name="state" value="<?= $gv('state') ?>" placeholder="IL">
    </label>
    <label>ZIP / Postal Code
      <input type="text" name="zip" value="<?= $gv('zip') ?>" placeholder="62701">
    </label>
  </div>

  <div style="margin-top:1.5rem;display:flex;gap:.5rem">
    <button type="submit" class="btn btn-primary">💾 Save Guarantor</button>
    <a href="<?= APP_PATH ?>/public/patients.php?id=<?= $patientId ?>" class="btn btn-secondary">Cancel</a>
  </div>
</form>

<script>
function toggleSsn() {
  const f = document.getElementById('guarantor_ssn');
  f.type = f.type === 'password' ? 'text' : 'password';
}
</script>

<?php elseif ($activeTab === 'insurance'): ?>
<!-- ── Insurance Tab ── -->
<?php
$insTypes = ['primary' => 'Primary', 'secondary' => 'Secondary', 'tertiary' => 'Tertiary'];
// Flatten for easy access: $ins['primary']['first_name'], etc.
$ins = $insurance; // already keyed by coverage_type from PatientService::getInsurance()
?>

<style>
.ins-subtabs { display:flex; gap:.25rem; margin-bottom:1.25rem; border-bottom:2px solid var(--clr-border); }
.ins-subtab  { padding:.45rem 1.1rem; border:none; background:none; cursor:pointer;
               font-size:.875rem; font-weight:500; color:var(--clr-muted);
               border-bottom:3px solid transparent; margin-bottom:-2px; transition:all .15s; }
.ins-subtab.active { color:var(--clr-primary); border-bottom-color:var(--clr-primary); font-weight:700; }
.ins-panel   { display:none; }
.ins-panel.active { display:block; }
.ins-section { font-size:.75rem; font-weight:800; text-transform:uppercase;
               letter-spacing:.06em; color:var(--clr-muted); margin:1.25rem 0 .6rem;
               padding-bottom:.35rem; border-bottom:1px solid var(--clr-border); }
.ins-section:first-of-type { margin-top:0; }
</style>

<form method="POST" style="max-width:860px">
  <?= csrfField() ?>
  <input type="hidden" name="action" value="save_insurance">

  <!-- Sub-tab navigation -->
  <div class="ins-subtabs">
    <?php foreach ($insTypes as $type => $label): ?>
    <button type="button" class="ins-subtab <?= $type === 'primary' ? 'active' : '' ?>"
            onclick="switchInsTab('<?= $type ?>')" id="tab-btn-<?= $type ?>">
      <?= $label ?> Insurance
    </button>
    <?php endforeach; ?>
  </div>

  <?php foreach ($insTypes as $type => $label):
    $row = $ins[$type] ?? [];
    $iv  = fn(string $k): string => htmlspecialchars($row[$k] ?? '');
    $p   = $type . '_'; // field name prefix
  ?>
  <div class="ins-panel <?= $type === 'primary' ? 'active' : '' ?>" id="ins-panel-<?= $type ?>">

    <!-- Insurance Details -->
    <div class="ins-section">Insurance Details</div>
    <div class="form-grid" style="grid-template-columns:repeat(auto-fill,minmax(220px,1fr))">
      <label>Insurance Company
        <input type="text" name="<?= $p ?>insurance_company"
               value="<?= $iv('insurance_company') ?>" placeholder="BlueCross BlueShield">
      </label>
      <label>Policy / Member Number
        <input type="text" name="<?= $p ?>policy_number"
               value="<?= $iv('policy_number') ?>" placeholder="XYZ123456789">
      </label>
      <?php if ($type === 'primary'): ?>
      <label>Group Name
        <input type="text" name="<?= $p ?>group_name"
               value="<?= $iv('group_name') ?>" placeholder="Employer Group Name">
      </label>
      <label>Group Number
        <input type="text" name="<?= $p ?>group_number"
               value="<?= $iv('group_number') ?>" placeholder="GRP-00000">
      </label>
      <label>Effective Date
        <input type="date" name="<?= $p ?>eff_date" value="<?= $iv('eff_date') ?>">
      </label>
      <label>Expiration Date
        <input type="date" name="<?= $p ?>exp_date" value="<?= $iv('exp_date') ?>">
      </label>
      <?php endif; ?>
      <label>Relationship to Patient
        <select name="<?= $p ?>relationship">
          <option value="">— Select —</option>
          <?php foreach ([
            'self'=>'Self','spouse'=>'Spouse','parent'=>'Parent','child'=>'Child',
            'sibling'=>'Sibling','grandparent'=>'Grandparent','grandchild'=>'Grandchild',
            'guardian'=>'Legal Guardian','employer'=>'Employer','other'=>'Other'
          ] as $v=>$lbl): ?>
          <option value="<?= $v ?>" <?= ($row['relationship']??'')===$v?'selected':'' ?>><?= $lbl ?></option>
          <?php endforeach; ?>
        </select>
      </label>
    </div>

    <!-- Policy Holder Identity -->
    <div class="ins-section">Policy Holder — Identity</div>
    <div class="form-grid" style="grid-template-columns:repeat(auto-fill,minmax(180px,1fr))">
      <label>Last Name
        <input type="text" name="<?= $p ?>last_name" value="<?= $iv('last_name') ?>" placeholder="Doe">
      </label>
      <label>First Name
        <input type="text" name="<?= $p ?>first_name" value="<?= $iv('first_name') ?>" placeholder="Jane">
      </label>
      <label>Middle Name / Initial
        <input type="text" name="<?= $p ?>middle_name" value="<?= $iv('middle_name') ?>" placeholder="A">
      </label>
      <label>Suffix
        <select name="<?= $p ?>suffix">
          <option value="">—</option>
          <?php foreach (['Jr.','Sr.','II','III','IV','MD','DO','PhD','Esq.'] as $s): ?>
          <option value="<?= $s ?>" <?= ($row['suffix']??'')===$s?'selected':'' ?>><?= $s ?></option>
          <?php endforeach; ?>
        </select>
      </label>
    </div>

    <!-- Policy Holder Demographics -->
    <div class="ins-section">Policy Holder — Demographics</div>
    <div class="form-grid" style="grid-template-columns:repeat(auto-fill,minmax(180px,1fr))">
      <label>Date of Birth
        <input type="date" name="<?= $p ?>date_of_birth" value="<?= $iv('date_of_birth') ?>">
      </label>
      <label>Gender
        <select name="<?= $p ?>gender">
          <option value="">—</option>
          <?php foreach (['male'=>'Male','female'=>'Female','other'=>'Other / Non-binary','unknown'=>'Unknown'] as $v=>$lbl): ?>
          <option value="<?= $v ?>" <?= ($row['gender']??'')===$v?'selected':'' ?>><?= $lbl ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label style="position:relative">
        SSN
        <div style="position:relative">
          <input type="password" name="<?= $p ?>ssn" id="ins_ssn_<?= $type ?>"
                 value="<?= $iv('ssn') ?>"
                 placeholder="XXX-XX-XXXX"
                 autocomplete="off"
                 style="padding-right:2.2rem">
          <button type="button" onclick="toggleInsSsn('<?= $type ?>')"
                  style="position:absolute;right:.45rem;top:50%;transform:translateY(-50%);
                         background:none;border:none;cursor:pointer;font-size:.9rem;
                         color:var(--clr-muted)" title="Show / hide">👁</button>
        </div>
        <span style="font-size:.7rem;color:#b45309">⚠️ Sensitive — handle per HIPAA</span>
      </label>
    </div>

    <!-- Policy Holder Contact -->
    <div class="ins-section">Policy Holder — Contact Information</div>
    <div class="form-grid" style="grid-template-columns:repeat(auto-fill,minmax(200px,1fr))">
      <label>Email Address
        <input type="email" name="<?= $p ?>email" value="<?= $iv('email') ?>" placeholder="jane.doe@email.com">
      </label>
      <label>Cell Phone
        <input type="tel" name="<?= $p ?>cell_phone" value="<?= $iv('cell_phone') ?>" placeholder="(555) 000-0000">
      </label>
      <label>Home Phone
        <input type="tel" name="<?= $p ?>home_phone" value="<?= $iv('home_phone') ?>" placeholder="(555) 000-0000">
      </label>
      <label>Work Phone
        <input type="tel" name="<?= $p ?>work_phone" value="<?= $iv('work_phone') ?>" placeholder="(555) 000-0000">
      </label>
    </div>

    <!-- Policy Holder Address -->
    <div class="ins-section">Policy Holder — Address</div>
    <div class="form-grid" style="grid-template-columns:repeat(auto-fill,minmax(200px,1fr))">
      <label style="grid-column:span 2">Address Line 1
        <input type="text" name="<?= $p ?>address1" value="<?= $iv('address1') ?>" placeholder="123 Main Street">
      </label>
      <label style="grid-column:span 2">Address Line 2
        <input type="text" name="<?= $p ?>address2" value="<?= $iv('address2') ?>" placeholder="Apt, Suite, Unit…">
      </label>
      <label>City
        <input type="text" name="<?= $p ?>city" value="<?= $iv('city') ?>" placeholder="Springfield">
      </label>
      <label>State / Province
        <input type="text" name="<?= $p ?>state" value="<?= $iv('state') ?>" placeholder="IL">
      </label>
      <label>ZIP / Postal Code
        <input type="text" name="<?= $p ?>zip" value="<?= $iv('zip') ?>" placeholder="62701">
      </label>
    </div>
  </div>
  <?php endforeach; ?>

  <div style="margin-top:1.5rem;display:flex;gap:.5rem">
    <button type="submit" class="btn btn-primary">💾 Save Insurance</button>
    <a href="<?= APP_PATH ?>/public/patients.php?id=<?= $patientId ?>" class="btn btn-secondary">Cancel</a>
  </div>
</form>

<script>
function switchInsTab(type) {
  document.querySelectorAll('.ins-subtab').forEach(b => b.classList.remove('active'));
  document.querySelectorAll('.ins-panel').forEach(p => p.classList.remove('active'));
  document.getElementById('tab-btn-' + type).classList.add('active');
  document.getElementById('ins-panel-' + type).classList.add('active');
}
function toggleInsSsn(type) {
  const f = document.getElementById('ins_ssn_' + type);
  f.type = f.type === 'password' ? 'text' : 'password';
}
</script>

<?php elseif ($activeTab === 'devices'): ?>
<!-- ── Devices Tab ── -->
<style>
.dev-badge{display:inline-block;padding:.15rem .55rem;border-radius:999px;
  font-size:.72rem;font-weight:700;text-transform:uppercase;letter-spacing:.04em;}
.badge-success{background:#d1fae5;color:#065f46;}
.badge-primary{background:#dbeafe;color:#1e40af;}
.badge-warning{background:#fef3c7;color:#92400e;}
.badge-secondary{background:#f1f5f9;color:#475569;}
</style>

<!-- Assigned Devices -->
<div style="margin-bottom:1.5rem">
  <div style="font-size:.75rem;font-weight:800;text-transform:uppercase;letter-spacing:.06em;
              color:var(--clr-muted);margin-bottom:.65rem;padding-bottom:.35rem;
              border-bottom:1px solid var(--clr-border)">Currently Assigned</div>

  <?php $activeDevs = array_filter($patientDevices, fn($d) => $d['is_active']); ?>
  <?php if (empty($activeDevs)): ?>
    <p class="text-muted" style="font-size:.85rem">No devices currently assigned to this patient.</p>
  <?php else: ?>
  <table style="width:100%;font-size:.85rem;border-collapse:collapse">
    <thead>
      <tr style="border-bottom:2px solid var(--clr-border)">
        <th style="padding:.5rem .75rem;text-align:left">Device</th>
        <th style="padding:.5rem .75rem;text-align:left">Serial #</th>
        <th style="padding:.5rem .75rem;text-align:left">Vital Mappings</th>
        <th style="padding:.5rem .75rem;text-align:left">Assigned</th>
        <th style="padding:.5rem .75rem;text-align:left">Assigned By</th>
        <th style="padding:.5rem .75rem;text-align:left">Notes</th>
        <th style="padding:.5rem .75rem"></th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($activeDevs as $d): ?>
    <tr style="border-bottom:1px solid var(--clr-border)">
      <td style="padding:.55rem .75rem;font-weight:600">
        <?= DeviceService::categoryIcon($d['category']) ?>
        <?= e($d['type_name']) ?>
      </td>
      <td style="padding:.55rem .75rem;font-family:monospace;font-size:.82rem">
        <?= e($d['serial_number'] ?: '—') ?>
      </td>
      <td style="padding:.55rem .75rem;font-size:.78rem;color:var(--clr-muted)">
        <?= e($d['vital_mappings'] ?: '—') ?>
      </td>
      <td style="padding:.55rem .75rem;font-size:.82rem">
        <?= date('d M Y', strtotime($d['assigned_at'])) ?>
      </td>
      <td style="padding:.55rem .75rem;font-size:.82rem;color:var(--clr-muted)">
        <?= e($d['assigned_by_name']) ?>
      </td>
      <td style="padding:.55rem .75rem;font-size:.82rem;color:var(--clr-muted);max-width:140px">
        <?= e($d['notes'] ?: '—') ?>
      </td>
      <td style="padding:.55rem .75rem;text-align:right">
        <form method="POST" onsubmit="return confirm('Mark this device as returned?')">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="return_device">
          <input type="hidden" name="assignment_id" value="<?= $d['id'] ?>">
          <button class="btn btn-sm btn-secondary">↩ Return</button>
        </form>
      </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>

<!-- Assign a Device -->
<div style="margin-bottom:1.5rem">
  <div style="font-size:.75rem;font-weight:800;text-transform:uppercase;letter-spacing:.06em;
              color:var(--clr-muted);margin-bottom:.65rem;padding-bottom:.35rem;
              border-bottom:1px solid var(--clr-border)">Assign a Device</div>

  <?php if (empty($availableDevices)): ?>
    <p class="text-muted" style="font-size:.85rem">
      No available devices in inventory.
      <a href="<?= APP_PATH ?>/public/admin/devices.php?tab=inventory">Add devices →</a>
    </p>
  <?php else: ?>
  <form method="POST" style="max-width:600px">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="assign_device">
    <div class="form-grid" style="grid-template-columns:1fr 1fr">
      <label>Device
        <select name="device_id" required>
          <option value="">— Select available device —</option>
          <?php
          $byCategory = [];
          foreach ($availableDevices as $av) {
              $byCategory[$av['category']][] = $av;
          }
          foreach ($byCategory as $cat => $devs):
          ?>
          <optgroup label="<?= DeviceService::categoryIcon($cat) . ' ' . (DeviceService::CATEGORIES[$cat] ?? $cat) ?>">
            <?php foreach ($devs as $av): ?>
            <option value="<?= $av['id'] ?>">
              <?= e($av['type_name']) ?>
              <?= $av['type_manufacturer'] ? ' · ' . e($av['type_manufacturer']) : '' ?>
              <?= $av['serial_number'] ? ' [SN: ' . e($av['serial_number']) . ']' : '' ?>
            </option>
            <?php endforeach; ?>
          </optgroup>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Notes
        <input type="text" name="notes" placeholder="Optional notes about this assignment">
      </label>
    </div>
    <button type="submit" class="btn btn-primary" style="margin-top:.75rem">📡 Assign Device</button>
  </form>
  <?php endif; ?>
</div>

<!-- Assignment History -->
<?php $historical = array_filter($patientDevices, fn($d) => !$d['is_active']); ?>
<?php if (!empty($historical)): ?>
<div>
  <div style="font-size:.75rem;font-weight:800;text-transform:uppercase;letter-spacing:.06em;
              color:var(--clr-muted);margin-bottom:.65rem;padding-bottom:.35rem;
              border-bottom:1px solid var(--clr-border)">Assignment History</div>
  <table style="width:100%;font-size:.82rem;border-collapse:collapse;color:var(--clr-muted)">
    <thead>
      <tr style="border-bottom:2px solid var(--clr-border)">
        <th style="padding:.4rem .75rem;text-align:left">Device</th>
        <th style="padding:.4rem .75rem;text-align:left">Serial #</th>
        <th style="padding:.4rem .75rem;text-align:left">Assigned</th>
        <th style="padding:.4rem .75rem;text-align:left">Returned</th>
        <th style="padding:.4rem .75rem;text-align:left">Notes</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($historical as $d): ?>
    <tr style="border-bottom:1px solid var(--clr-border)">
      <td style="padding:.45rem .75rem"><?= DeviceService::categoryIcon($d['category']) ?> <?= e($d['type_name']) ?></td>
      <td style="padding:.45rem .75rem;font-family:monospace"><?= e($d['serial_number'] ?: '—') ?></td>
      <td style="padding:.45rem .75rem"><?= date('d M Y', strtotime($d['assigned_at'])) ?></td>
      <td style="padding:.45rem .75rem"><?= $d['returned_at'] ? date('d M Y', strtotime($d['returned_at'])) : '—' ?></td>
      <td style="padding:.45rem .75rem"><?= e($d['notes'] ?: '—') ?></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>

<?php endif; ?>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
