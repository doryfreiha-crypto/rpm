<?php
// api/vitals.php  — REST endpoint for vitals
ini_set('display_errors', '0');
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING & ~E_DEPRECATED);
ob_start();
require_once __DIR__ . '/../includes/bootstrap.php';
ob_clean();
header('Content-Type: application/json');
mobileCors();
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { ob_end_clean(); http_response_code(204); exit; }
requireLogin();

$method    = $_SERVER['REQUEST_METHOD'];
$user      = currentUser();
$patientId = (int)($_GET['patient_id'] ?? $user['id']);

// Doctors may access any patient; patients only themselves
if ($user['role'] === 'patient' && $patientId !== (int)$user['id']) {
    jsonResponse(['error' => 'Forbidden'], 403);
}

// Log API reads of PHI (HIPAA §164.312(b))
if ($method === 'GET') {
    auditLog('phi_access', 'vitals', $patientId, ['section' => 'api_vitals', 'method' => 'GET']);
}

switch ($method) {
    // GET /api/vitals.php?patient_id=X[&from=Y&to=Z&limit=N]
    case 'GET':
        $from  = $_GET['from']  ?? date('Y-m-d', strtotime('-7 days'));
        $to    = $_GET['to']    ?? date('Y-m-d H:i:s');
        $limit = (int)($_GET['limit'] ?? 0);

        if ($limit > 0) {
            $rows = VitalService::latest($patientId, $limit);
        } else {
            $rows = VitalService::range($patientId, $from, $to);
        }

        $stats = VitalService::stats($patientId, $from, $to);
        jsonResponse(['vitals' => $rows, 'stats' => $stats]);
        break;

    // POST /api/vitals.php  (patient_id accepted from URL param OR JSON body)
    case 'POST':
        verifyCsrf();
        $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

        if (empty($input)) jsonResponse(['error' => 'No data'], 400);

        // Allow patient_id to come from the JSON body (mobile app) as well as URL param
        if (!empty($input['patient_id'])) {
            $patientId = (int)$input['patient_id'];
            // Re-apply access check with resolved patient id
            if ($user['role'] === 'patient' && $patientId !== (int)$user['id']) {
                jsonResponse(['error' => 'Forbidden'], 403);
            }
        }

        $id = VitalService::record(
            $patientId,
            $input,
            $user['role'] !== 'patient' ? (int)$user['id'] : null
        );
        jsonResponse(['success' => true, 'vital_id' => $id], 201);
        break;

    default:
        jsonResponse(['error' => 'Method not allowed'], 405);
}
