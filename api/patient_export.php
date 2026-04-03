<?php
/**
 * Patient self-service data export
 * HIPAA §164.524 — Right of access to Protected Health Information
 *
 * POST /api/patient_export.php
 *   - Authenticated patient only (or admin on behalf)
 *   - Returns a JSON download of the requesting patient's own records
 */
require_once __DIR__ . '/../includes/bootstrap.php';
requireLogin();

$user = currentUser();

// Only patients (or admin) may call this endpoint
if (!in_array($user['role'], ['patient', 'admin'], true)) {
    http_response_code(403);
    echo json_encode(['error' => 'Forbidden']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'POST required']);
    exit;
}

verifyCsrf();

// Determine which patient's data to export
$patientId = ($user['role'] === 'admin' && !empty($_POST['patient_id']))
             ? (int)$_POST['patient_id']
             : (int)$user['id'];

// Patients can only export their own data
if ($user['role'] === 'patient' && $patientId !== (int)$user['id']) {
    http_response_code(403);
    echo json_encode(['error' => 'You may only export your own records.']);
    exit;
}

$data = ComplianceService::exportPatientData($patientId);
if (!$data) {
    http_response_code(404);
    echo json_encode(['error' => 'Patient not found.']);
    exit;
}

// Audit both the access and the export
auditLog('phi_access',        'patients', $patientId, ['section' => 'self_export']);
auditLog('data_export_patient_self', 'patients', $patientId, [
    'requested_by' => $user['id'],
    'role'         => $user['role'],
]);

$filename = 'my_health_records_' . date('Ymd_His') . '.json';

header('Content-Type: application/json; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
exit;
