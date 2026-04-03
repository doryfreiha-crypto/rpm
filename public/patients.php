<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('doctor', 'admin');
$user = currentUser();

$patientId = (int)($_GET['id'] ?? 0);

// ── Single patient detail ────────────────────────────────────────
if ($patientId) {
    $profile = PatientService::getProfile($patientId);
    if (!$profile) { flash('error','Patient not found.'); redirect('/public/patients.php'); }

    // PHI access log (HIPAA §164.312(b))
    auditLog('phi_access', 'patients', $patientId, ['section' => 'profile']);

    $activeConsent   = ConsentService::getActive($patientId);
    $hasConsent      = $activeConsent !== null;

    $vitals      = VitalService::latest($patientId, 10);
    $alerts      = AlertService::forPatient($patientId);
    $thresh      = PatientService::getThresholds($patientId);
    $appts       = AppointmentService::forPatient($patientId);
    $comorbidities   = PatientService::getComorbidities($patientId);
    $allergies       = PatientService::getAllergies($patientId);
    $social          = PatientService::getSocialHistory($patientId);
    $documents       = DocumentService::listForPatient($patientId);
    $careEnrollments      = CareProtocolService::forPatient($patientId);
    $questAssigned        = QuestionnaireService::getPatientProtocols($patientId);
    $conditionLevels      = ConditionService::getPatientAllLevels($patientId);
    $guarantor            = PatientService::getGuarantor($patientId);
    $insurance            = PatientService::getInsurance($patientId);
    $patientDevices       = DeviceService::getPatientDevices($patientId, true);
    $questRecentSubmission = DB::queryOne(
        "SELECT s.submitted_at, s.flag_count, qp.name AS protocol_name
         FROM questionnaire_submissions s
         JOIN questionnaire_protocols qp ON qp.id = s.protocol_id
         WHERE s.patient_id = ?
         ORDER BY s.submitted_at DESC LIMIT 1",
        [$patientId]
    );

    $careTeam          = CareTeamService::getTeam($patientId);
    $availableStaff    = CareTeamService::getAvailableStaff($patientId);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verifyCsrf();

        if (isset($_POST['save_thresh'])) {
            PatientService::saveThresholds($patientId, $_POST);
            flash('success', 'Thresholds updated.');
            redirect('/public/patients.php?id=' . $patientId);
        }

        if (isset($_POST['add_team_member'])) {
            $memberId   = (int)($_POST['member_id'] ?? 0);
            $roleInTeam = trim($_POST['role_in_team'] ?? '');
            $isPrimary  = !empty($_POST['is_primary']);
            $notes      = trim($_POST['member_notes'] ?? '');
            if ($memberId && $roleInTeam) {
                $added = CareTeamService::addMember($patientId, $memberId, $roleInTeam, $isPrimary, (int)$user['id'], $notes);
                flash($added ? 'success' : 'warning', $added ? 'Team member added.' : 'Already on the care team.');
            } else {
                flash('error', 'Please select a team member and specify their role.');
            }
            redirect('/public/patients.php?id=' . $patientId . '#care-team');
        }

        if (isset($_POST['remove_team_member'])) {
            CareTeamService::removeMember((int)$_POST['row_id'], $patientId);
            flash('success', 'Team member removed.');
            redirect('/public/patients.php?id=' . $patientId . '#care-team');
        }

        if (isset($_POST['set_primary_team_member'])) {
            CareTeamService::setPrimary((int)$_POST['row_id'], $patientId);
            flash('success', 'Primary clinician updated.');
            redirect('/public/patients.php?id=' . $patientId . '#care-team');
        }
    }

    $pageTitle  = e($profile['full_name']);
    $activePage = 'patients';
    include __DIR__ . '/../includes/layout_header.php';
    ?>

  <!-- Back button -->
  <div style="margin-bottom:1rem">
    <a href="<?= APP_PATH ?>/public/patients.php" class="btn btn-sm btn-secondary">← All Patients</a>
  </div>

  <!-- Consent status banner -->
  <?php if ($hasConsent): ?>
  <div style="background:#f0fdf4;border:1px solid #86efac;border-radius:var(--radius);
              padding:.65rem 1rem;margin-bottom:1rem;display:flex;align-items:center;
              justify-content:space-between;flex-wrap:wrap;gap:.5rem">
    <div style="font-size:.82rem;color:#065f46;display:flex;align-items:center;gap:.5rem">
      ✅ <strong>Active Consent</strong> on file ·
      <?= htmlspecialchars(ConsentService::methodLabel($activeConsent['method'])) ?> ·
      Signed <?= date('d M Y', strtotime($activeConsent['signed_at'])) ?>
      <?= $activeConsent['valid_until'] ? '· Valid until ' . date('d M Y', strtotime($activeConsent['valid_until'])) : '' ?>
    </div>
    <a href="<?= APP_PATH ?>/public/patients_consent.php?patient_id=<?= $patientId ?>"
       class="btn btn-sm btn-secondary" style="font-size:.78rem">Manage Consent</a>
  </div>
  <?php else: ?>
  <div style="background:#fef2f2;border:2px solid #fecaca;border-radius:var(--radius);
              padding:.85rem 1rem;margin-bottom:1rem;display:flex;align-items:center;
              justify-content:space-between;flex-wrap:wrap;gap:.5rem">
    <div style="font-size:.875rem;color:#dc2626;font-weight:600;display:flex;align-items:center;gap:.5rem">
      🚫 No consent on file — patient authorization required before accessing medical records
    </div>
    <a href="<?= APP_PATH ?>/public/patients_consent.php?patient_id=<?= $patientId ?>"
       class="btn btn-sm btn-primary" style="background:#dc2626;border-color:#dc2626">
      ⚠️ Request Consent Now
    </a>
  </div>
  <?php endif; ?>

  <!-- Action bar -->
  <div class="flex gap-2 mb-4" style="flex-wrap:wrap">
    <a href="<?= APP_PATH ?>/public/patients_edit.php?id=<?= $patientId ?>"
       class="btn btn-sm btn-primary <?= $hasConsent ? '' : 'disabled' ?>"
       <?= $hasConsent ? '' : 'style="opacity:.4;pointer-events:none" title="Consent required"' ?>>✏️ Edit</a>
    <a href="<?= APP_PATH ?>/public/patients_documents.php?patient_id=<?= $patientId ?>" class="btn btn-sm btn-secondary">📂 Documents</a>
    <a href="<?= APP_PATH ?>/public/vitals.php?patient_id=<?= $patientId ?>"
       class="btn btn-sm btn-secondary <?= $hasConsent ? '' : '' ?>"
       <?= $hasConsent ? '' : 'style="opacity:.4;pointer-events:none" title="Consent required"' ?>>📈 Vitals</a>
    <a href="<?= APP_PATH ?>/public/messages.php?patient_id=<?= $patientId ?>" class="btn btn-sm btn-secondary">💬 Message</a>
    <a href="<?= APP_PATH ?>/public/appointments.php?patient_id=<?= $patientId ?>" class="btn btn-sm btn-secondary">📅 Appt</a>
    <a href="<?= APP_PATH ?>/public/alerts.php?patient=<?= $patientId ?>" class="btn btn-sm btn-secondary">🔔 Alerts</a>
    <a href="<?= APP_PATH ?>/public/event_log.php?patient=<?= $patientId ?>" class="btn btn-sm btn-secondary">📋 Event Log</a>
    <a href="<?= APP_PATH ?>/public/protocols.php?patient_id=<?= $patientId ?>"
       class="btn btn-sm <?= !empty($careEnrollments) ? 'btn-primary' : 'btn-secondary' ?>">
      🗂 Care Protocol<?= count(array_filter($careEnrollments, fn($e)=>$e['status']==='active')) > 0
          ? ' <span style="background:#fff;color:var(--clr-primary);border-radius:9999px;padding:.05em .4em;font-size:.7rem;font-weight:700">'
            . count(array_filter($careEnrollments, fn($e)=>$e['status']==='active')) . ' active</span>'
          : '' ?>
    </a>
    <a href="<?= APP_PATH ?>/public/patients_consent.php?patient_id=<?= $patientId ?>"
       class="btn btn-sm <?= $hasConsent ? 'btn-secondary' : 'btn-primary' ?>"
       style="<?= $hasConsent ? '' : 'background:#dc2626;border-color:#dc2626' ?>">
      <?= $hasConsent ? '✅ Consent' : '🚫 Consent Required' ?>
    </a>
  </div>

  <div class="grid-2col" style="align-items:start">

    <!-- ══ PRIORITY ZONE ═══════════════════════════════════════════════ -->

    <!-- Recent alerts -->
    <?php
    $pendingAlerts = array_filter($alerts, fn($a) => !$a['is_read']);
    $pendingCount  = count($pendingAlerts);
    $alertsUrl     = APP_PATH . '/public/alerts.php?patient=' . $patientId;
    ?>
    <div class="card" style="position:relative">
      <div class="card-title">⚠️ Recent Alerts
        <?php if ($pendingCount > 0): ?>
          <span style="background:var(--clr-danger);color:#fff;border-radius:9999px;
                       padding:.1em .5em;font-size:.68rem;font-weight:700;margin-left:.35rem">
            <?= $pendingCount ?> pending
          </span>
        <?php endif; ?>
        <a href="<?= $alertsUrl ?>" class="btn btn-sm btn-secondary" style="float:right">
          View All →
        </a>
      </div>

      <?php if (empty($alerts)): ?>
        <p class="text-muted" style="font-size:.85rem">No alerts on record.</p>
      <?php else: ?>
        <?php foreach (array_slice($alerts, 0, 4) as $a):
          $border = ($a['tier'] ?? 2) === 3 ? '#ef4444' : (($a['tier'] ?? 2) === 2 ? '#f59e0b' : '#3b82f6');
        ?>
        <a href="<?= $alertsUrl ?>"
           style="display:block;padding:.55rem .65rem;margin:0 -.1rem;
                  border-left:3px solid <?= $border ?>;border-radius:3px;
                  text-decoration:none;color:inherit;
                  <?= $a['is_read'] ? 'opacity:.6' : '' ?>
                  transition:background .15s"
           onmouseover="this.style.background='#f8fafc'"
           onmouseout="this.style.background=''">
          <div style="display:flex;align-items:center;gap:.4rem;flex-wrap:wrap">
            <span class="badge-status <?= e($a['type']) ?>"
                  style="font-size:.68rem"><?= ucfirst($a['type']) ?></span>
            <?php if ($a['is_read']): ?>
              <span style="font-size:.65rem;background:#d1fae5;color:#059669;
                           padding:.1em .4em;border-radius:9999px;font-weight:700">✓ Acked</span>
            <?php else: ?>
              <span style="font-size:.65rem;background:#fee2e2;color:#dc2626;
                           padding:.1em .4em;border-radius:9999px;font-weight:700">Pending</span>
            <?php endif; ?>
            <span class="text-muted" style="font-size:.72rem;margin-left:auto">
              <?= date('d M H:i', strtotime($a['created_at'])) ?>
            </span>
          </div>
          <div style="font-size:.82rem;margin-top:.2rem;font-weight:<?= $a['is_read'] ? '400' : '500' ?>">
            <?= e($a['message']) ?>
          </div>
        </a>
        <?php endforeach; ?>

        <?php if (count($alerts) > 4): ?>
        <a href="<?= $alertsUrl ?>"
           style="display:block;text-align:center;padding:.5rem;font-size:.8rem;
                  color:var(--clr-primary);text-decoration:none;margin-top:.25rem;
                  border-top:1px solid var(--clr-border)"
           onmouseover="this.style.background='#f0f9ff'"
           onmouseout="this.style.background=''">
          + <?= count($alerts) - 4 ?> more alert<?= (count($alerts) - 4) !== 1 ? 's' : '' ?> →
        </a>
        <?php endif; ?>
      <?php endif; ?>
    </div>

    <!-- Recent vitals -->
    <div class="card">
      <div class="card-title">📈 Recent Vitals
        <a href="<?= APP_PATH ?>/public/vitals.php?patient_id=<?= $patientId ?>" class="btn btn-sm btn-secondary" style="float:right">Full History</a>
      </div>
      <?php if (empty($vitals)): ?>
        <p class="text-muted" style="font-size:.85rem">No vitals recorded yet.</p>
      <?php else: ?>
      <table style="font-size:.82rem;width:100%">
        <thead><tr><th>Date</th><th>HR</th><th>BP</th><th>SpO₂</th><th>Temp</th></tr></thead>
        <tbody>
        <?php foreach (array_slice($vitals, 0, 5) as $v): ?>
        <tr>
          <td><?= date('d M H:i', strtotime($v['recorded_at'])) ?></td>
          <td><?= $v['heart_rate'] ? $v['heart_rate'].' bpm' : '—' ?></td>
          <td><?= ($v['systolic_bp']&&$v['diastolic_bp']) ? $v['systolic_bp'].'/'.$v['diastolic_bp'] : '—' ?></td>
          <td><?= $v['spo2'] ? $v['spo2'].'%' : '—' ?></td>
          <td><?= $v['temperature'] ? $v['temperature'].'°C' : '—' ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <?php endif; ?>
    </div>

    <!-- ══ CLINICAL ZONE ════════════════════════════════════════════════ -->

    <!-- Clinical Status -->
    <?php include __DIR__ . '/../includes/_clinical_status_panel.php'; ?>

    <!-- Questionnaires summary -->
    <div class="card">
      <div class="card-title">📋 Questionnaires
        <a href="<?= APP_PATH ?>/public/patients_edit.php?id=<?= $patientId ?>&tab=questionnaires"
           class="btn btn-sm btn-secondary" style="float:right">Manage →</a>
      </div>

      <?php
      $activeQ = array_filter($questAssigned, fn($q) => $q['is_active']);
      $dueNowQ = array_filter($activeQ, fn($q) =>
                     $q['next_due_at'] && strtotime($q['next_due_at']) <= time());
      ?>

      <?php if (empty($questAssigned)): ?>
        <p class="text-muted" style="font-size:.82rem;margin:.25rem 0">
          No questionnaires assigned.
          <a href="<?= APP_PATH ?>/public/patients_edit.php?id=<?= $patientId ?>&tab=questionnaires"
             style="color:var(--clr-primary)">Assign one →</a>
        </p>
      <?php else: ?>
        <?php if (!empty($dueNowQ)): ?>
          <div style="background:#fef3c7;border:1px solid #fcd34d;border-radius:.375rem;
                      padding:.45rem .75rem;margin-bottom:.6rem;font-size:.8rem;
                      display:flex;align-items:center;gap:.5rem">
            <span>⏰</span>
            <span style="color:#92400e;font-weight:600">
              <?= count($dueNowQ) ?> questionnaire<?= count($dueNowQ) !== 1 ? 's' : '' ?> due now
            </span>
          </div>
        <?php endif; ?>
        <?php foreach ($activeQ as $q):
          $dueAt = $q['next_due_at'] ? strtotime($q['next_due_at']) : null;
          $isDue = $dueAt && $dueAt <= time();
        ?>
        <div style="display:flex;align-items:center;justify-content:space-between;
                    padding:.4rem 0;border-bottom:1px solid var(--clr-border);
                    gap:.5rem;font-size:.82rem">
          <div style="flex:1;min-width:0">
            <div style="font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= e($q['name']) ?></div>
            <div style="font-size:.73rem;color:var(--clr-muted);display:flex;gap:.4rem;flex-wrap:wrap;margin-top:.1rem">
              <span><?= ucfirst($q['frequency']) ?></span>
              <?php if ($q['submission_count']): ?>
                <span>· <?= $q['submission_count'] ?> submitted</span>
              <?php endif; ?>
              <?php if ($q['last_submitted_at']): ?>
                <span>· Last <?= date('d M', strtotime($q['last_submitted_at'])) ?></span>
              <?php endif; ?>
            </div>
          </div>
          <div style="flex-shrink:0;text-align:right">
            <?php if ($isDue): ?>
              <span style="color:#dc2626;font-size:.72rem;font-weight:700;background:#fee2e2;padding:.1rem .4rem;border-radius:9999px">🔴 Due now</span>
            <?php elseif ($dueAt): ?>
              <span style="color:#059669;font-size:.72rem">⏰ <?= date('d M', $dueAt) ?></span>
            <?php endif; ?>
          </div>
        </div>
        <?php endforeach; ?>
        <?php if ($questRecentSubmission): ?>
          <div style="font-size:.75rem;color:var(--clr-muted);margin-top:.5rem;
                      display:flex;align-items:center;justify-content:space-between">
            <span>Last: <?= date('d M Y', strtotime($questRecentSubmission['submitted_at'])) ?> — <?= e($questRecentSubmission['protocol_name']) ?></span>
            <?php if ((int)$questRecentSubmission['flag_count'] > 0): ?>
              <span style="background:#fef3c7;color:#b45309;font-weight:700;padding:.1rem .4rem;border-radius:9999px;font-size:.7rem">🚩 <?= $questRecentSubmission['flag_count'] ?> flag<?= $questRecentSubmission['flag_count'] != 1 ? 's' : '' ?></span>
            <?php else: ?>
              <span style="background:#dcfce7;color:#059669;font-weight:700;padding:.1rem .4rem;border-radius:9999px;font-size:.7rem">✅</span>
            <?php endif; ?>
          </div>
        <?php endif; ?>
        <div style="margin-top:.6rem">
          <a href="<?= APP_PATH ?>/public/questionnaire_history.php?patient_id=<?= $patientId ?>"
             style="font-size:.78rem;color:var(--clr-primary)">View full history →</a>
        </div>
      <?php endif; ?>
    </div>

    <!-- ══ PATIENT INFO ══════════════════════════════════════════════════ -->

    <!-- Demographics -->
    <?php
    // Build display name from split fields if available, fall back to full_name
    $dispName = trim(
        ($profile['first_name'] ?? '') . ' ' .
        ($profile['middle_name'] ? $profile['middle_name'] . ' ' : '') .
        ($profile['last_name'] ?? '')
    );
    if ($dispName === '') $dispName = $profile['full_name'] ?? '—';
    if (!empty($profile['suffix'])) $dispName .= ', ' . $profile['suffix'];

    $genderLabels = [
      'male'=>'Male','female'=>'Female','nonbinary'=>'Non-binary',
      'transgender_m'=>'Transgender Male','transgender_f'=>'Transgender Female',
      'other'=>'Other','unknown'=>'Unknown',
    ];
    $maritalLabels = [
      'single'=>'Single','married'=>'Married','domestic_partner'=>'Domestic Partner',
      'separated'=>'Separated','divorced'=>'Divorced','widowed'=>'Widowed','unknown'=>'Unknown',
    ];
    $raceLabels = [
      'american_indian'=>'American Indian / Alaska Native','asian'=>'Asian',
      'black'=>'Black / African American','pacific_islander'=>'Native Hawaiian / Pacific Islander',
      'white'=>'White','multiracial'=>'Two or More Races','other'=>'Other','unknown'=>'Unknown',
    ];
    $ethLabels = ['hispanic'=>'Hispanic or Latino','not_hispanic'=>'Not Hispanic or Latino','unknown'=>'Unknown'];
    ?>
    <div class="card">
      <div class="card-title" style="display:flex;align-items:center;justify-content:space-between">
        <span>👤 Demographics</span>
        <a href="<?= APP_PATH ?>/public/patients_edit.php?id=<?= $patientId ?>&tab=demographics"
           class="btn btn-sm btn-secondary" style="font-size:.75rem">✏️ Edit</a>
      </div>
      <table style="width:100%;font-size:.875rem">
        <tr><td class="text-muted" style="width:40%;padding:.3rem 0">Name</td>
            <td style="font-weight:600"><?= e($dispName) ?></td></tr>
        <tr><td class="text-muted">Date of Birth</td>
            <td><?= $profile['date_of_birth'] ? date('d M Y', strtotime($profile['date_of_birth'])) : '—' ?></td></tr>
        <tr><td class="text-muted">Gender</td>
            <td><?= e($genderLabels[$profile['gender'] ?? ''] ?? ucfirst($profile['gender'] ?? '—')) ?></td></tr>
        <?php if (!empty($profile['marital_status'])): ?>
        <tr><td class="text-muted">Marital Status</td>
            <td><?= e($maritalLabels[$profile['marital_status']] ?? ucfirst($profile['marital_status'])) ?></td></tr>
        <?php endif; ?>
        <?php if (!empty($profile['race'])): ?>
        <tr><td class="text-muted">Race</td>
            <td><?= e($raceLabels[$profile['race']] ?? ucfirst($profile['race'])) ?></td></tr>
        <?php endif; ?>
        <?php if (!empty($profile['ethnicity'])): ?>
        <tr><td class="text-muted">Ethnicity</td>
            <td><?= e($ethLabels[$profile['ethnicity']] ?? ucfirst($profile['ethnicity'])) ?></td></tr>
        <?php endif; ?>
        <?php if (!empty($profile['language'])): ?>
        <tr><td class="text-muted">Language</td><td><?= e($profile['language']) ?></td></tr>
        <?php endif; ?>
        <tr><td class="text-muted">Blood Type</td><td><?= e($profile['blood_type'] ?? '—') ?></td></tr>
        <tr><td class="text-muted">Email</td><td><?= e($profile['email']) ?></td></tr>
        <?php
        $phones = array_filter([
          'Cell'  => $profile['cell_phone'] ?? '',
          'Home'  => $profile['home_phone'] ?? '',
          'Work'  => $profile['work_phone'] ?? '',
        ]);
        if (!$phones && !empty($profile['phone'])) $phones = ['Phone' => $profile['phone']];
        ?>
        <?php foreach ($phones as $lbl => $num): ?>
        <tr><td class="text-muted"><?= $lbl ?></td><td><?= e($num) ?></td></tr>
        <?php endforeach; ?>
        <?php
        $addrLine = trim(
            ($profile['address1'] ?? '') .
            (!empty($profile['address2']) ? ', ' . $profile['address2'] : '') .
            (!empty($profile['city'])     ? ', ' . $profile['city']     : '') .
            (!empty($profile['state'])    ? ', ' . $profile['state']    : '') .
            (!empty($profile['zip'])      ? ' '  . $profile['zip']      : '')
        );
        ?>
        <?php if ($addrLine): ?>
        <tr><td class="text-muted">Address</td><td><?= e($addrLine) ?></td></tr>
        <?php endif; ?>
        <tr><td class="text-muted">Height / Weight</td>
            <td><?= e($profile['height_cm']??'—') ?> cm / <?= e($profile['weight_kg']??'—') ?> kg</td></tr>
        <tr><td class="text-muted">Assigned Doctor</td><td><?= e($profile['doctor_name'] ?? '—') ?></td></tr>
        <?php if (!empty($profile['emergency_name'])): ?>
        <tr><td class="text-muted">Emergency</td>
            <td><?= e($profile['emergency_name']) ?><?= $profile['emergency_phone'] ? ' (' . e($profile['emergency_phone']) . ')' : '' ?></td></tr>
        <?php endif; ?>
      </table>
    </div>

    <!-- ══ CARE TEAM ════════════════════════════════════════════════════ -->
    <div class="card" id="care-team">
      <div class="card-title" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.5rem">
        <span>👥 Care Team
          <?php if (!empty($careTeam)): ?>
            <span style="background:var(--clr-primary);color:#fff;border-radius:9999px;
                         padding:.1em .5em;font-size:.7rem;font-weight:700;margin-left:.3rem">
              <?= count($careTeam) ?>
            </span>
          <?php endif; ?>
        </span>
        <?php if (!empty($availableStaff)): ?>
        <button type="button" onclick="document.getElementById('add-team-modal').style.display='flex'"
                class="btn btn-sm btn-primary" style="font-size:.78rem">+ Add Member</button>
        <?php endif; ?>
      </div>

      <?php if (empty($careTeam)): ?>
        <p class="text-muted" style="font-size:.85rem">No care team members assigned yet.</p>
      <?php else: ?>
        <?php
        $roleColors = [
            'doctor' => '#2563eb', 'app' => '#7c3aed', 'nurse' => '#059669',
            'ma' => '#d97706', 'admin' => '#64748b',
        ];
        $roleLabelsMap = [
            'doctor' => 'Physician', 'app' => 'APP', 'nurse' => 'Nurse',
            'ma' => 'MA', 'admin' => 'Admin',
        ];
        foreach ($careTeam as $m):
          $color = $roleColors[$m['role']] ?? '#64748b';
          $parts = explode(' ', trim($m['full_name']));
          $initials = strtoupper(substr($parts[0]??'',0,1) . substr($parts[1]??'',0,1)) ?: '?';
        ?>
        <div style="display:flex;align-items:center;gap:.75rem;padding:.65rem 0;
                    border-bottom:1px solid var(--clr-border);flex-wrap:wrap">
          <!-- Avatar -->
          <div style="width:38px;height:38px;border-radius:50%;background:<?= $color ?>;
                      display:flex;align-items:center;justify-content:center;
                      color:#fff;font-weight:700;font-size:.82rem;flex-shrink:0">
            <?= $initials ?>
          </div>
          <!-- Info -->
          <div style="flex:1;min-width:0">
            <div style="font-weight:600;font-size:.875rem;color:var(--clr-text);display:flex;align-items:center;gap:.4rem;flex-wrap:wrap">
              <?= e($m['full_name']) ?>
              <?php if ($m['is_primary']): ?>
                <span style="background:#fef3c7;color:#92400e;border-radius:9999px;
                             padding:.1em .5em;font-size:.68rem;font-weight:700">⭐ Primary</span>
              <?php endif; ?>
            </div>
            <div style="font-size:.78rem;color:var(--clr-muted)">
              <?= e($m['role_in_team']) ?>
              <span style="background:<?= $color ?>22;color:<?= $color ?>;border-radius:9999px;
                           padding:.05em .45em;font-size:.68rem;font-weight:600;margin-left:.3rem">
                <?= $roleLabelsMap[$m['role']] ?? ucfirst($m['role']) ?>
              </span>
              <?php if (!empty($m['specialty'])): ?>
                · <span style="color:var(--clr-muted)"><?= e($m['specialty']) ?></span>
              <?php endif; ?>
            </div>
          </div>
          <!-- Actions -->
          <div style="display:flex;gap:.4rem;flex-shrink:0">
            <?php if (!$m['is_primary']): ?>
            <form method="POST" style="display:inline">
              <?= csrfField() ?>
              <input type="hidden" name="row_id" value="<?= (int)$m['id'] ?>">
              <button type="submit" name="set_primary_team_member" value="1"
                      class="btn btn-sm btn-secondary" style="font-size:.72rem"
                      title="Set as primary clinician">⭐</button>
            </form>
            <?php endif; ?>
            <a href="<?= APP_PATH ?>/public/messages.php?with=<?= (int)$m['user_id'] ?>"
               class="btn btn-sm btn-secondary" style="font-size:.72rem" title="Message">💬</a>
            <form method="POST" style="display:inline"
                  onsubmit="return confirm('Remove <?= e(addslashes($m['full_name'])) ?> from the care team?')">
              <?= csrfField() ?>
              <input type="hidden" name="row_id" value="<?= (int)$m['id'] ?>">
              <button type="submit" name="remove_team_member" value="1"
                      class="btn btn-sm btn-secondary" style="color:var(--clr-danger);font-size:.72rem">✕</button>
            </form>
          </div>
        </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>

    <!-- Add Team Member Modal -->
    <div id="add-team-modal"
         style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);
                z-index:9999;align-items:center;justify-content:center;padding:1rem"
         onclick="if(event.target===this)this.style.display='none'">
      <div style="background:#fff;border-radius:10px;width:100%;max-width:480px;
                  box-shadow:0 8px 32px rgba(0,0,0,.18);overflow:hidden">
        <div style="padding:1rem 1.25rem;border-bottom:1px solid var(--clr-border);
                    display:flex;align-items:center;justify-content:space-between">
          <strong style="font-size:.95rem">Add Care Team Member</strong>
          <button type="button" onclick="document.getElementById('add-team-modal').style.display='none'"
                  style="background:none;border:none;font-size:1.3rem;cursor:pointer;color:var(--clr-muted)">×</button>
        </div>
        <form method="POST" style="padding:1.25rem;display:flex;flex-direction:column;gap:.85rem">
          <?= csrfField() ?>
          <label style="font-size:.85rem;font-weight:500">
            Staff Member
            <select name="member_id" required id="team-member-select"
                    style="display:block;width:100%;margin-top:.3rem"
                    onchange="updateRoleOptions(this)">
              <option value="">— Select staff —</option>
              <?php foreach ($availableStaff as $s): ?>
              <option value="<?= (int)$s['id'] ?>" data-role="<?= e($s['role']) ?>">
                <?= e($s['full_name']) ?>
                (<?= $roleLabelsMap[$s['role']] ?? ucfirst($s['role']) ?>
                <?= !empty($s['specialty']) ? '· ' . e($s['specialty']) : '' ?>)
              </option>
              <?php endforeach; ?>
            </select>
          </label>
          <label style="font-size:.85rem;font-weight:500">
            Role in Team
            <select name="role_in_team" required id="team-role-select"
                    style="display:block;width:100%;margin-top:.3rem">
              <option value="">— Select role —</option>
            </select>
          </label>
          <label style="font-size:.85rem;font-weight:500">
            Notes <span style="font-weight:400;color:var(--clr-muted)">(optional)</span>
            <textarea name="member_notes" rows="2"
                      style="display:block;width:100%;margin-top:.3rem;resize:vertical"
                      placeholder="Any relevant context…"></textarea>
          </label>
          <label style="font-size:.85rem;font-weight:500;display:flex;align-items:center;gap:.5rem;cursor:pointer">
            <input type="checkbox" name="is_primary" value="1">
            Set as primary clinician for this patient
          </label>
          <div style="display:flex;gap:.75rem;justify-content:flex-end">
            <button type="button"
                    onclick="document.getElementById('add-team-modal').style.display='none'"
                    class="btn btn-sm btn-secondary">Cancel</button>
            <button type="submit" name="add_team_member" value="1" class="btn btn-primary">Add to Team</button>
          </div>
        </form>
      </div>
    </div>
    <script>
    var TEAM_ROLES = <?= json_encode(CareTeamService::ROLE_LABELS) ?>;
    function updateRoleOptions(sel) {
      var role = sel.options[sel.selectedIndex]?.dataset.role ?? '';
      var rSel = document.getElementById('team-role-select');
      rSel.innerHTML = '<option value="">— Select role —</option>';
      (TEAM_ROLES[role] || []).forEach(function(r) {
        var o = document.createElement('option'); o.value = r; o.textContent = r; rSel.appendChild(o);
      });
      if (TEAM_ROLES[role]?.length === 1) rSel.value = TEAM_ROLES[role][0];
    }
    </script>

    <!-- ══ PATIENT INFO (cont.) ════════════════════════════════════════ -->

    <!-- Social History -->
    <?php if (!empty(array_filter($social))): ?>
    <div class="card">
      <div class="card-title">🧬 Social History</div>
      <table style="width:100%;font-size:.85rem">
        <?php if (!empty($social['smoking_status'])): ?><tr><td class="text-muted" style="padding:.2rem .5rem 0 0;width:40%">Smoking</td><td><?= ucfirst($social['smoking_status']) ?><?= !empty($social['smoking_packs_per_day']) ? ', '.$social['smoking_packs_per_day'].' packs/day' : '' ?><?= !empty($social['smoking_years']) ? ', '.$social['smoking_years'].' yrs' : '' ?></td></tr><?php endif; ?>
        <?php if (!empty($social['alcohol_status'])): ?><tr><td class="text-muted" style="padding:.2rem .5rem 0 0">Alcohol</td><td><?= ucfirst($social['alcohol_status']) ?><?= !empty($social['alcohol_drinks_week']) ? ', '.$social['alcohol_drinks_week'].'/wk' : '' ?></td></tr><?php endif; ?>
        <?php if (!empty($social['exercise_level'])): ?><tr><td class="text-muted" style="padding:.2rem .5rem 0 0">Exercise</td><td><?= ucfirst(str_replace('_',' ',$social['exercise_level'])) ?><?= !empty($social['exercise_types']) ? ' — '.$social['exercise_types'] : '' ?></td></tr><?php endif; ?>
        <?php if (!empty($social['occupation'])): ?><tr><td class="text-muted" style="padding:.2rem .5rem 0 0">Occupation</td><td><?= e($social['occupation']) ?></td></tr><?php endif; ?>
        <?php if (!empty($social['marital_status'])): ?><tr><td class="text-muted" style="padding:.2rem .5rem 0 0">Marital</td><td><?= ucfirst($social['marital_status']) ?></td></tr><?php endif; ?>
      </table>
    </div>
    <?php endif; ?>

    <!-- Allergies -->
    <div class="card">
      <div class="card-title">💊 Allergies</div>
      <?php if (empty($allergies)): ?>
        <p class="text-muted" style="font-size:.85rem">No allergies recorded.</p>
      <?php else: ?>
        <div style="display:flex;flex-wrap:wrap;gap:.4rem">
          <?php
          $catColours = ['drug'=>['#991b1b','#fee2e2'],'food'=>['#92400e','#fef3c7'],'environmental'=>['#166534','#dcfce7']];
          foreach ($allergies as $al):
            [$clr,$bg] = $catColours[$al['category']] ?? ['#0369a1','#e0f2fe'];
          ?>
          <span style="background:<?= $bg ?>;color:<?= $clr ?>;border-radius:9999px;padding:.2em .7em;font-size:.78rem;font-weight:600">
            <?= e($al['name']) ?><?= $al['severity'] && $al['severity']!=='unknown' ? ' ('.$al['severity'].')' : '' ?>
          </span>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <!-- Comorbidities -->
    <div class="card">
      <div class="card-title">🩺 Comorbidities</div>
      <?php if (empty($comorbidities)): ?>
        <p class="text-muted" style="font-size:.85rem">No comorbidities recorded.</p>
      <?php else: ?>
        <div style="display:flex;flex-direction:column;gap:.4rem">
          <?php foreach ($comorbidities as $c): ?>
          <div style="font-size:.85rem">
            <span style="font-weight:700;color:#0369a1"><?= e($c['code']) ?></span>
            <span style="color:var(--clr-text)"> — <?= e($c['description'] ?? '') ?></span>
            <?php if ($c['category']): ?><span class="text-muted" style="font-size:.75rem"> (<?= e($c['category']) ?>)</span><?php endif; ?>
          </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <!-- ══ PROGRAMME & TOOLS ══════════════════════════════════════════ -->

    <!-- Care Protocols summary -->
    <?php if (!empty($careEnrollments)): ?>
    <div class="card">
      <div class="card-title">🗂 Care Protocols
        <a href="<?= APP_PATH ?>/public/protocols.php?patient_id=<?= $patientId ?>"
           class="btn btn-sm btn-primary" style="float:right">Manage →</a>
      </div>
      <?php foreach ($careEnrollments as $ce):
        $statusColor = CareProtocolService::statusColor($ce['status']);
        $pct = CareProtocolService::progressPct((int)$ce['id']);
      ?>
        <div style="padding:.4rem 0;border-bottom:1px solid var(--clr-border);font-size:.83rem">
          <div style="display:flex;align-items:center;gap:.5rem;flex-wrap:wrap">
            <span style="width:8px;height:8px;border-radius:50%;background:<?= $statusColor ?>;flex-shrink:0"></span>
            <span style="font-weight:600;flex:1"><?= e($ce['protocol_name']) ?></span>
            <span style="color:<?= $statusColor ?>;font-size:.72rem;font-weight:700"><?= ucfirst($ce['status']) ?></span>
          </div>
          <?php if ($ce['items_total'] > 0): ?>
          <div style="margin-top:.3rem;display:flex;align-items:center;gap:.5rem">
            <div style="flex:1;height:4px;background:#e2e8f0;border-radius:2px;overflow:hidden">
              <div style="width:<?= $pct ?>%;height:100%;background:<?= $statusColor ?>;border-radius:2px"></div>
            </div>
            <span style="font-size:.72rem;color:var(--clr-muted);white-space:nowrap"><?= $pct ?>%</span>
          </div>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- Devices -->
    <div class="card">
      <div class="card-title" style="display:flex;align-items:center;justify-content:space-between">
        <span>📡 Devices</span>
        <a href="<?= APP_PATH ?>/public/patients_edit.php?id=<?= $patientId ?>&tab=devices"
           class="btn btn-sm btn-secondary" style="font-size:.75rem">
          <?= empty($patientDevices) ? '+ Assign' : '✏️ Manage' ?>
        </a>
      </div>
      <?php if (empty($patientDevices)): ?>
        <p class="text-muted" style="font-size:.84rem;margin:.1rem 0">No devices currently assigned.</p>
      <?php else: ?>
        <table style="width:100%;font-size:.84rem">
          <?php foreach ($patientDevices as $d): ?>
          <tr style="border-bottom:1px solid var(--clr-border)">
            <td style="padding:.3rem 0;width:38%">
              <?= DeviceService::categoryIcon($d['category']) ?>
              <strong><?= e($d['type_name']) ?></strong>
            </td>
            <td style="padding:.3rem 0;font-family:monospace;font-size:.8rem">
              <?= $d['serial_number'] ? e($d['serial_number']) : '<span class="text-muted">—</span>' ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </table>
      <?php endif; ?>
    </div>

    <!-- Alert thresholds -->
    <div class="card">
      <div class="card-title">⚙️ Alert Thresholds</div>
      <form method="POST">
        <?= csrfField() ?>
        <input type="hidden" name="save_thresh" value="1">
        <table style="width:100%;font-size:.85rem">
          <thead><tr><th>Metric</th><th>Min</th><th>Max</th></tr></thead>
          <tbody>
          <?php
          $th = $thresh;
          $rows = [
              ['Heart Rate (bpm)',     'hr_min',       'hr_max'],
              ['Systolic BP (mmHg)',   'systolic_min', 'systolic_max'],
              ['Diastolic BP (mmHg)',  'diastolic_min','diastolic_max'],
              ['SpO₂ (%)',             'spo2_min',     null],
              ['Temperature (°C)',     'temp_min',     'temp_max'],
              ['Blood Glucose (mg/dL)','glucose_min',  'glucose_max'],
          ];
          foreach ($rows as [$label, $minKey, $maxKey]): ?>
          <tr>
            <td><?= $label ?></td>
            <td><input type="number" step="0.1" name="<?= $minKey ?>" value="<?= e($th[$minKey]??'') ?>" style="width:70px"></td>
            <td><?= $maxKey ? '<input type="number" step="0.1" name="'.$maxKey.'" value="'.e($th[$maxKey]??'').'" style="width:70px">' : '—' ?></td>
          </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
        <button type="submit" class="btn btn-sm btn-primary" style="margin-top:.75rem">Save Thresholds</button>
      </form>
    </div>

    <!-- ══ ADMINISTRATIVE ══════════════════════════════════════════════ -->

    <!-- Insurance -->
    <?php
    $hasIns = !empty($insurance);
    $primaryIns = $insurance['primary'] ?? [];
    ?>
    <div class="card">
      <div class="card-title" style="display:flex;align-items:center;justify-content:space-between">
        <span>🏥 Insurance</span>
        <a href="<?= APP_PATH ?>/public/patients_edit.php?id=<?= $patientId ?>&tab=insurance"
           class="btn btn-sm btn-secondary" style="font-size:.75rem">
          <?= $hasIns ? '✏️ Edit' : '+ Add' ?>
        </a>
      </div>
      <?php if (!$hasIns): ?>
        <p class="text-muted" style="font-size:.84rem;margin:.1rem 0">No insurance on file.</p>
      <?php else: ?>
        <?php foreach (['primary'=>'Primary','secondary'=>'Secondary','tertiary'=>'Tertiary'] as $type => $label):
          $row = $insurance[$type] ?? null;
          if (!$row || empty($row['insurance_company'])) continue;
        ?>
        <div style="margin-bottom:.85rem">
          <div style="font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--clr-muted);margin-bottom:.3rem"><?= $label ?></div>
          <table style="width:100%;font-size:.84rem">
            <tr><td class="text-muted" style="width:38%;padding:.2rem 0">Company</td><td style="font-weight:600"><?= e($row['insurance_company']) ?></td></tr>
            <?php if (!empty($row['policy_number'])): ?><tr><td class="text-muted" style="padding:.2rem 0">Policy #</td><td><?= e($row['policy_number']) ?></td></tr><?php endif; ?>
            <?php if ($type === 'primary' && !empty($row['group_number'])): ?><tr><td class="text-muted" style="padding:.2rem 0">Group #</td><td><?= e($row['group_number']) ?><?= !empty($row['group_name']) ? ' — '.e($row['group_name']) : '' ?></td></tr><?php endif; ?>
            <?php if ($type === 'primary' && (!empty($row['eff_date']) || !empty($row['exp_date']))): ?><tr><td class="text-muted" style="padding:.2rem 0">Coverage</td><td><?= e($row['eff_date'] ?? '?') ?> → <?= !empty($row['exp_date']) ? e($row['exp_date']) : 'ongoing' ?></td></tr><?php endif; ?>
            <?php if (!empty($row['first_name']) || !empty($row['last_name'])): ?><tr><td class="text-muted" style="padding:.2rem 0">Holder</td><td><?= e(trim(($row['first_name']??'').' '.($row['last_name']??''))) ?></td></tr><?php endif; ?>
            <?php if (!empty($row['relationship'])): ?><tr><td class="text-muted" style="padding:.2rem 0">Relationship</td><td><?= e(ucfirst($row['relationship'])) ?></td></tr><?php endif; ?>
          </table>
        </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>

    <!-- Guarantor -->
    <?php
    $hasGuarantor = !empty(array_filter(array_intersect_key(
        $guarantor, array_flip(['last_name','first_name','email','cell_phone','relationship'])
    )));
    ?>
    <div class="card">
      <div class="card-title" style="display:flex;align-items:center;justify-content:space-between">
        <span>👤 Guarantor</span>
        <a href="<?= APP_PATH ?>/public/patients_edit.php?id=<?= $patientId ?>&tab=guarantor"
           class="btn btn-sm btn-secondary" style="font-size:.75rem">
          <?= $hasGuarantor ? '✏️ Edit' : '+ Add' ?>
        </a>
      </div>
      <?php if (!$hasGuarantor): ?>
        <p class="text-muted" style="font-size:.84rem;margin:.1rem 0">No guarantor on file.</p>
      <?php else: ?>
        <table style="width:100%;font-size:.84rem">
          <?php if (!empty($guarantor['first_name']) || !empty($guarantor['last_name'])): ?>
          <tr><td class="text-muted" style="width:38%;padding:.25rem 0">Name</td>
              <td style="font-weight:600"><?= e(trim(($guarantor['first_name']??'').' '.($guarantor['middle_name']??'').' '.($guarantor['last_name']??''))) ?><?= !empty($guarantor['suffix']) ? ', '.e($guarantor['suffix']) : '' ?></td></tr>
          <?php endif; ?>
          <?php if (!empty($guarantor['relationship'])): ?><tr><td class="text-muted" style="padding:.25rem 0">Relationship</td><td><?= e(ucfirst($guarantor['relationship'])) ?></td></tr><?php endif; ?>
          <?php if (!empty($guarantor['cell_phone'])): ?><tr><td class="text-muted" style="padding:.25rem 0">Cell</td><td><?= e($guarantor['cell_phone']) ?></td></tr><?php endif; ?>
          <?php if (!empty($guarantor['home_phone'])): ?><tr><td class="text-muted" style="padding:.25rem 0">Home</td><td><?= e($guarantor['home_phone']) ?></td></tr><?php endif; ?>
          <?php if (!empty($guarantor['email'])): ?><tr><td class="text-muted" style="padding:.25rem 0">Email</td><td><?= e($guarantor['email']) ?></td></tr><?php endif; ?>
          <?php if (!empty($guarantor['address1'])): ?>
          <tr><td class="text-muted" style="padding:.25rem 0">Address</td>
              <td><?= e($guarantor['address1']) ?><?= !empty($guarantor['address2']) ? '<br>'.e($guarantor['address2']) : '' ?>
                <?php $cityLine = trim(($guarantor['city'] ? $guarantor['city'].', ' : '').($guarantor['state'] ? $guarantor['state'].' ' : '').($guarantor['zip'] ?? '')); ?>
                <?= $cityLine ? '<br>'.e($cityLine) : '' ?>
              </td></tr>
          <?php endif; ?>
        </table>
      <?php endif; ?>
    </div>

    <!-- Documents -->
    <?php if (!empty($documents)): ?>
    <div class="card">
      <div class="card-title">📂 Documents
        <a href="<?= APP_PATH ?>/public/patients_documents.php?patient_id=<?= $patientId ?>" class="btn btn-sm btn-secondary" style="float:right">View All</a>
      </div>
      <?php
      $docCats = [];
      foreach ($documents as $d) $docCats[$d['category']] = ($docCats[$d['category']] ?? 0) + 1;
      ?>
      <div style="display:flex;flex-wrap:wrap;gap:.4rem">
        <?php foreach ($docCats as $cat => $cnt): ?>
        <span style="background:#f1f5f9;border-radius:9999px;padding:.2em .7em;font-size:.78rem">
          <?= e(DocumentService::CATEGORIES[$cat] ?? ucfirst($cat)) ?> (<?= $cnt ?>)
        </span>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>

  </div>

    <?php include __DIR__ . '/../includes/layout_footer.php';
    return;
}

// ── Patient list ─────────────────────────────────────────────────
$search = trim($_GET['search'] ?? '');
$page   = max(1, (int)($_GET['page'] ?? 1));

if ($user['role'] === 'admin') {
    $patients = PatientService::listAll($search, $page);
} else {
    $patients = PatientService::listForDoctor((int)$user['id'], $search, $page);
}

$pageTitle  = 'Patients';
$activePage = 'patients';
include __DIR__ . '/../includes/layout_header.php';
?>

<!-- Minimum Necessary reminder for clinical staff (HIPAA §164.502(b)) -->
<?php if (isClinician()): ?>
<div style="font-size:.76rem;background:#eff6ff;border:1px solid #bfdbfe;color:#1e40af;
            border-radius:.375rem;padding:.4rem .8rem;margin-bottom:.75rem;
            display:flex;align-items:center;gap:.45rem">
  <span>ℹ️</span>
  <span><strong>Minimum Necessary:</strong> Access only the patient information required for your current task (HIPAA §164.502(b)).</span>
</div>
<?php endif; ?>

<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1rem;flex-wrap:wrap;gap:.5rem">
  <form method="GET" class="flex gap-2">
    <input type="text" name="search" value="<?= e($search) ?>" placeholder="Search by name or email…" style="width:220px">
    <button type="submit" class="btn btn-sm btn-secondary">Search</button>
    <?php if ($search): ?><a href="<?= APP_PATH ?>/public/patients.php" class="btn btn-sm btn-secondary">Clear</a><?php endif; ?>
  </form>
  <a href="<?= APP_PATH ?>/public/patients_add.php" class="btn btn-sm btn-primary">+ Add Patient</a>
</div>

<?php if (empty($patients)): ?>
  <div class="alert alert-success">No patients found<?= $search ? ' for "'.e($search).'"' : '' ?>.</div>
<?php else: ?>
<div style="display:flex;flex-direction:column;gap:.5rem">
  <?php foreach ($patients as $p): ?>
  <a href="<?= APP_PATH ?>/public/patients.php?id=<?= $p['id'] ?>"
     style="display:block;background:var(--clr-surface);border:1px solid var(--clr-border);border-radius:var(--radius);padding:.875rem 1rem;text-decoration:none;color:var(--clr-text)">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:1rem">
      <div>
        <div style="font-weight:600;display:flex;align-items:baseline;gap:.5rem;flex-wrap:wrap">
          <?= e($p['full_name']) ?>
          <?php if (!empty($p['date_of_birth'])): ?>
          <span class="text-muted" style="font-size:.78rem;font-weight:400">
            DOB: <?= date('d M Y', strtotime($p['date_of_birth'])) ?>
          </span>
          <?php endif; ?>
        </div>
        <div class="text-muted" style="font-size:.82rem"><?= e($p['email']) ?><?= $p['phone'] ? ' · '.e($p['phone']) : '' ?></div>
        <?php if ($p['conditions']): ?>
        <div style="margin-top:.25rem;display:flex;flex-wrap:wrap;gap:.25rem">
          <?php
          $condLabels = ['chf'=>'CHF','hypertension'=>'Hypertension','diabetes_t2'=>'Type 2 Diabetes',
                         'copd'=>'COPD','pneumonia'=>'Pneumonia','sepsis'=>'Sepsis','uti'=>'UTI',
                         'aki'=>'AKI','encephalopathy'=>'Encephalopathy / Delirium'];
          foreach (array_filter(explode(',', $p['conditions'])) as $c):
            $c = trim($c); ?>
          <span style="background:#e0f2fe;color:#0369a1;border-radius:9999px;padding:.1em .5em;font-size:.72rem"><?= e($condLabels[$c] ?? ucfirst(str_replace('_',' ',$c))) ?></span>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>
      <div style="text-align:right;flex-shrink:0">
        <?php if ($p['unread_alerts'] > 0): ?>
        <span style="background:var(--clr-danger);color:#fff;border-radius:9999px;padding:.2em .6em;font-size:.75rem;font-weight:700">
          <?= $p['unread_alerts'] ?> alert<?= $p['unread_alerts']>1?'s':'' ?>
        </span>
        <?php endif; ?>
      </div>
    </div>
  </a>
  <?php endforeach; ?>
</div>
<div class="flex gap-2 mt-4">
  <?php if ($page > 1): ?><a href="?page=<?= $page-1 ?>&search=<?= urlencode($search) ?>" class="btn btn-sm btn-secondary">← Prev</a><?php endif; ?>
  <?php if (count($patients) >= DEFAULT_PER_PAGE): ?><a href="?page=<?= $page+1 ?>&search=<?= urlencode($search) ?>" class="btn btn-sm btn-secondary">Next →</a><?php endif; ?>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
