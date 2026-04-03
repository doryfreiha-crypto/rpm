<?php
// api/appointments.php
require_once __DIR__ . '/../includes/bootstrap.php';
header('Content-Type: application/json');
requireLogin();

$method = $_SERVER['REQUEST_METHOD'];
$user   = currentUser();

switch ($method) {
    case 'GET':
        $date = $_GET['date'] ?? '';
        if ($user['role'] === 'patient') {
            $rows = AppointmentService::forPatient((int)$user['id']);
        } else {
            $rows = AppointmentService::forDoctor((int)$user['id'], $date);
        }
        jsonResponse(['appointments' => $rows]);
        break;

    case 'POST':
        verifyCsrf();
        $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        $id = AppointmentService::create($input);
        jsonResponse(['success' => true, 'id' => $id], 201);
        break;

    case 'PATCH':
        verifyCsrf();
        $input = json_decode(file_get_contents('php://input'), true) ?? [];
        $id    = (int)($input['id'] ?? 0);
        unset($input['id']);
        $ok = AppointmentService::update($id, $input);
        jsonResponse(['success' => $ok]);
        break;

    default:
        jsonResponse(['error' => 'Method not allowed'], 405);
}
