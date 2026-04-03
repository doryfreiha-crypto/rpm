<?php
/**
 * Seed: Care Team Staff Members
 * Creates physician, APP, nurse and MA accounts + assigns them to existing patients.
 * Run: c:\xampp\php\php.exe database/seed_care_team.php
 */
define('SKIP_DISPATCHER', 1);
require_once __DIR__ . '/../includes/bootstrap.php';

// Default password for all seeded staff: Staff@2026!
$hash = password_hash('Staff@2026!', PASSWORD_DEFAULT);

// ── Helper ────────────────────────────────────────────────────────────────────
function insertUser(string $role, string $fullName, string $email, string $phone, string $hash): int {
    $existing = DB::queryOne('SELECT id FROM users WHERE email = ?', [$email]);
    if ($existing) {
        echo "  [skip] User already exists: {$email} (id={$existing['id']})\n";
        return (int)$existing['id'];
    }
    $id = (int)DB::insert(
        'INSERT INTO users (role, full_name, email, password_hash, phone, is_active)
         VALUES (?, ?, ?, ?, ?, 1)',
        [$role, $fullName, $email, $hash, $phone]
    );
    echo "  [ok]   Created {$role}: {$fullName} <{$email}> (id={$id})\n";
    return $id;
}

function insertDoctorProfile(int $userId, string $specialty, string $license, string $hospital): void {
    $exists = DB::queryOne('SELECT id FROM doctor_profiles WHERE user_id = ?', [$userId]);
    if ($exists) return;
    DB::insert(
        'INSERT INTO doctor_profiles (user_id, specialty, license_number, hospital)
         VALUES (?, ?, ?, ?)',
        [$userId, $specialty, $license, $hospital]
    );
}

function insertStaffProfile(int $userId, string $title, string $specialty, string $dept, string $hospital, string $license = ''): void {
    $exists = DB::queryOne('SELECT id FROM staff_profiles WHERE user_id = ?', [$userId]);
    if ($exists) return;
    DB::insert(
        'INSERT INTO staff_profiles (user_id, title, specialty, license_number, department, hospital)
         VALUES (?, ?, ?, ?, ?, ?)',
        [$userId, $title, $specialty, $license, $dept, $hospital]
    );
}

function addToTeam(int $patientId, int $userId, string $roleInTeam, bool $isPrimary, int $assignedBy): void {
    $exists = DB::queryOne(
        'SELECT id FROM patient_care_team WHERE patient_id = ? AND user_id = ?',
        [$patientId, $userId]
    );
    if ($exists) {
        echo "    [skip] Already on team: patient {$patientId} ← user {$userId}\n";
        return;
    }
    if ($isPrimary) {
        DB::execute('UPDATE patient_care_team SET is_primary = 0 WHERE patient_id = ?', [$patientId]);
    }
    DB::insert(
        'INSERT INTO patient_care_team (patient_id, user_id, role_in_team, is_primary, assigned_by)
         VALUES (?, ?, ?, ?, ?)',
        [$patientId, $userId, $roleInTeam, $isPrimary ? 1 : 0, $assignedBy]
    );
    echo "    [ok]   Care team: patient {$patientId} ← {$roleInTeam} (user {$userId})\n";
}

// ── Fetch existing patients ───────────────────────────────────────────────────
$patients = DB::query(
    "SELECT u.id, u.full_name FROM users u
     JOIN patient_profiles pp ON pp.user_id = u.id
     WHERE u.role = 'patient' AND u.is_active = 1
     ORDER BY u.id LIMIT 20",
    []
);
$patientIds = array_column($patients, 'id');
echo "Found " . count($patientIds) . " patients: " . implode(', ', $patientIds) . "\n\n";

// ── 1. Physicians ─────────────────────────────────────────────────────────────
echo "=== Physicians ===\n";
$dr1 = insertUser('doctor', 'Dr. Sarah Mitchell', 'sarah.mitchell@rpm.local', '555-201-1001', $hash);
insertDoctorProfile($dr1, 'Internal Medicine', 'MD-2024-001', 'City Medical Center');

$dr2 = insertUser('doctor', 'Dr. James Okafor', 'james.okafor@rpm.local', '555-201-1002', $hash);
insertDoctorProfile($dr2, 'Cardiology', 'MD-2024-002', 'Heart & Vascular Institute');

$dr3 = insertUser('doctor', 'Dr. Elena Vasquez', 'elena.vasquez@rpm.local', '555-201-1003', $hash);
insertDoctorProfile($dr3, 'Endocrinology', 'MD-2024-003', 'City Medical Center');

// ── 2. Advanced Practice Providers (APP / NP-PA) ─────────────────────────────
echo "\n=== Advanced Practice Providers ===\n";
$app1 = insertUser('app', 'Jennifer Park, NP', 'jennifer.park@rpm.local', '555-201-2001', $hash);
insertStaffProfile($app1, 'Nurse Practitioner', 'Primary Care', 'Outpatient Clinic', 'City Medical Center', 'NP-2024-001');

$app2 = insertUser('app', 'Carlos Rivera, PA-C', 'carlos.rivera@rpm.local', '555-201-2002', $hash);
insertStaffProfile($app2, 'Physician Assistant', 'Cardiology', 'Cardiology Clinic', 'Heart & Vascular Institute', 'PA-2024-001');

// ── 3. Nurses ─────────────────────────────────────────────────────────────────
echo "\n=== Nurses ===\n";
$rn1 = insertUser('nurse', 'Amanda Foster, RN', 'amanda.foster@rpm.local', '555-201-3001', $hash);
insertStaffProfile($rn1, 'Registered Nurse', 'General Care', 'Medical/Surgical', 'City Medical Center', 'RN-2024-001');

$rn2 = insertUser('nurse', 'Michael Chen, RN', 'michael.chen@rpm.local', '555-201-3002', $hash);
insertStaffProfile($rn2, 'Registered Nurse', 'Cardiac Care', 'Cardiac Step-Down', 'Heart & Vascular Institute', 'RN-2024-002');

$rn3 = insertUser('nurse', 'Patricia Owens, RN', 'patricia.owens@rpm.local', '555-201-3003', $hash);
insertStaffProfile($rn3, 'Charge Nurse', 'Diabetes & Endocrine', 'Endocrine Unit', 'City Medical Center', 'RN-2024-003');

// ── 4. Medical Assistants ─────────────────────────────────────────────────────
echo "\n=== Medical Assistants ===\n";
$ma1 = insertUser('ma', 'Destiny Williams, MA', 'destiny.williams@rpm.local', '555-201-4001', $hash);
insertStaffProfile($ma1, 'Medical Assistant', 'General', 'Front Office', 'City Medical Center');

$ma2 = insertUser('ma', 'Kevin Torres, MA', 'kevin.torres@rpm.local', '555-201-4002', $hash);
insertStaffProfile($ma2, 'Medical Assistant', 'Cardiology', 'Cardiology Clinic', 'Heart & Vascular Institute');

// Also update the existing doctor profile (user 2)
echo "\n=== Updating existing doctor profile (id=2) ===\n";
$existingDp = DB::queryOne('SELECT id FROM doctor_profiles WHERE user_id = 2', []);
if ($existingDp) {
    DB::execute(
        'UPDATE doctor_profiles SET specialty = ?, hospital = ?, license_number = ? WHERE user_id = 2',
        ['General Practice', 'City Medical Center', 'MD-2020-100']
    );
    echo "  [ok] Updated doctor_profiles for user 2\n";
} else {
    insertDoctorProfile(2, 'General Practice', 'MD-2020-100', 'City Medical Center');
}

// ── Assign care teams to patients ─────────────────────────────────────────────
echo "\n=== Seeding care team assignments ===\n";

$adminId = 1; // System Admin as the assigner

if (count($patientIds) >= 1) {
    $p = $patientIds[0];
    echo "  Patient {$p}:\n";
    addToTeam($p, $dr1,  'Primary Physician',      true,  $adminId);
    addToTeam($p, $app1, 'Nurse Practitioner',     false, $adminId);
    addToTeam($p, $rn1,  'Primary Nurse',          false, $adminId);
    addToTeam($p, $ma1,  'Medical Assistant',       false, $adminId);
}
if (count($patientIds) >= 2) {
    $p = $patientIds[1];
    echo "  Patient {$p}:\n";
    addToTeam($p, $dr2,  'Primary Physician',      true,  $adminId);
    addToTeam($p, $rn2,  'Primary Nurse',          false, $adminId);
    addToTeam($p, $ma2,  'Medical Assistant',       false, $adminId);
}
if (count($patientIds) >= 3) {
    $p = $patientIds[2];
    echo "  Patient {$p}:\n";
    addToTeam($p, $dr3,  'Attending Physician',    true,  $adminId);
    addToTeam($p, $app2, 'Physician Assistant',    false, $adminId);
    addToTeam($p, $rn3,  'Primary Nurse',          false, $adminId);
    addToTeam($p, $ma1,  'Medical Assistant',       false, $adminId);
}
if (count($patientIds) >= 4) {
    $p = $patientIds[3];
    echo "  Patient {$p}:\n";
    addToTeam($p, $dr1,  'Primary Physician',      true,  $adminId);
    addToTeam($p, $rn1,  'Charge Nurse',           false, $adminId);
}
if (count($patientIds) >= 5) {
    $p = $patientIds[4];
    echo "  Patient {$p}:\n";
    addToTeam($p, $dr2,  'Consulting Physician',   true,  $adminId);
    addToTeam($p, $app1, 'Advanced Practice Provider', false, $adminId);
    addToTeam($p, $rn2,  'Primary Nurse',          false, $adminId);
    addToTeam($p, $ma2,  'Medical Assistant',       false, $adminId);
}
if (count($patientIds) >= 6) {
    $p = $patientIds[5];
    echo "  Patient {$p}:\n";
    addToTeam($p, $dr3,  'Primary Physician',      true,  $adminId);
    addToTeam($p, $rn3,  'Primary Nurse',          false, $adminId);
}
// Additional partial assignments
foreach (array_slice($patientIds, 6) as $p) {
    echo "  Patient {$p}:\n";
    // Rotate assignments among staff
    $phys  = [$dr1, $dr2, $dr3][$p % 3];
    $nurse = [$rn1, $rn2, $rn3][$p % 3];
    $physRoles = ['Primary Physician', 'Attending Physician', 'Consulting Physician'];
    addToTeam($p, $phys,  $physRoles[$p % 3], true,  $adminId);
    addToTeam($p, $nurse, 'Primary Nurse',    false, $adminId);
}

echo "\n✅ Seeding complete.\n";
echo "   Staff login password: Staff@2026!\n";
echo "   Users created: dr1={$dr1}, dr2={$dr2}, dr3={$dr3}, app1={$app1}, app2={$app2}\n";
echo "                  rn1={$rn1}, rn2={$rn2}, rn3={$rn3}, ma1={$ma1}, ma2={$ma2}\n";
