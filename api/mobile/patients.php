<?php
/**
 * Mobile patients endpoint.
 *
 * GET  /api/mobile/patients.php              → list all patients
 * GET  /api/mobile/patients.php?id=X         → full patient record
 * GET  /api/mobile/patients.php?search=name  → filtered list
 */
ini_set('display_errors', '0');
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING & ~E_DEPRECATED);
ob_start();

define('SKIP_DISPATCHER', true);
require_once __DIR__ . '/../../includes/bootstrap.php';

ob_clean();
header('Content-Type: application/json; charset=utf-8');
mobileCors();

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { ob_end_clean(); http_response_code(204); exit; }

requireLogin();
$user = currentUser();

$allowed = ['admin','doctor','app','nurse','ma'];
if (!in_array($user['role'], $allowed, true)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Access denied.']);
    exit;
}

$id     = (int)($_GET['id']     ?? 0);
$search = trim($_GET['search']  ?? '');
$page   = max(1, (int)($_GET['page'] ?? 1));

// ── Single patient — full record ───────────────────────────────────────────
if ($id > 0) {
    $profile = PatientService::getProfile($id);
    if (!$profile) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'message' => 'Patient not found.']);
        exit;
    }

    auditLog('phi_access', 'users', $id,
        ['section' => 'mobile_patient_profile', 'accessor_id' => $user['id']]);

    // Decrypt PHI name if encrypted
    if (!empty($profile['full_name']) && class_exists('PHICrypto')) {
        try { $profile['full_name'] = PHICrypto::decrypt($profile['full_name']); } catch (Throwable) {}
    }

    // ── Latest vitals snapshot ─────────────────────────────────────────────
    $latestVitals = VitalService::latest($id, 1);
    $latestVital  = $latestVitals[0] ?? null;

    // ── Active alert count ─────────────────────────────────────────────────
    $alertRows  = AlertService::forPatient($id, true);
    $alertCount = count($alertRows);

    // ── Comorbidities (ICD-10 + description) ──────────────────────────────
    $comorbidities = PatientService::getComorbidities($id);

    // ── Clinical status per condition (severity levels / tiers) ───────────
    $clinicalStatus = ConditionService::getPatientAllLevels($id);

    // ── Allergies ──────────────────────────────────────────────────────────
    $allergies = PatientService::getAllergies($id);

    // ── Social history ─────────────────────────────────────────────────────
    $socialHistory = PatientService::getSocialHistory($id);

    // ── Questionnaire submissions (last 10) ────────────────────────────────
    $questionnaires = QuestionnaireService::getSubmissions($id, null, 10);

    // ── Care team ──────────────────────────────────────────────────────────
    $careTeam = CareTeamService::getTeam($id);
    foreach ($careTeam as &$ct) {
        if (!empty($ct['full_name']) && class_exists('PHICrypto')) {
            try { $ct['full_name'] = PHICrypto::decrypt($ct['full_name']); } catch (Throwable) {}
        }
        if (!empty($ct['assigned_by_name']) && class_exists('PHICrypto')) {
            try { $ct['assigned_by_name'] = PHICrypto::decrypt($ct['assigned_by_name']); } catch (Throwable) {}
        }
    }
    unset($ct);

    // ── Upcoming appointments (next 30 days) ───────────────────────────────
    $appts = AppointmentService::forPatient(
        $id,
        date('Y-m-d H:i:s'),
        date('Y-m-d H:i:s', strtotime('+30 days'))
    );

    // ── Clinical timeline (last 40 events) ─────────────────────────────────
    $events = EventLogService::getPatientEvents($id, 40);

    foreach ($events as &$ev) {
        if (!empty($ev['created_by_name']) && class_exists('PHICrypto')) {
            try { $ev['created_by_name'] = PHICrypto::decrypt($ev['created_by_name']); } catch (Throwable) {}
        }
    }
    unset($ev);

    echo json_encode([
        'ok'              => true,
        'patient'         => $profile,
        'latest_vitals'   => $latestVital,
        'alert_count'     => $alertCount,
        'comorbidities'   => $comorbidities,
        'clinical_status' => array_values($clinicalStatus),
        'allergies'       => $allergies,
        'social_history'  => $socialHistory,
        'questionnaires'  => $questionnaires,
        'appointments'    => $appts,
        'events'          => $events,
        'care_team'       => $careTeam,
    ]);
    exit;
}

// ── Patient list ─────────────────────────────────────────────────────────
// All clinical roles see all patients for full clinical access
$patients = PatientService::listAll($search, $page);

foreach ($patients as &$p) {
    if (!empty($p['full_name']) && class_exists('PHICrypto')) {
        try { $p['full_name'] = PHICrypto::decrypt($p['full_name']); } catch (Throwable) {}
    }
    $p['unread_alerts'] = (int)($p['unread_alerts'] ?? 0);
    $p['date_of_birth'] = $p['date_of_birth'] ?? null;
    $p['conditions']    = $p['conditions'] ?? '';
}
unset($p);

echo json_encode(['ok' => true, 'patients' => $patients, 'page' => $page]);
