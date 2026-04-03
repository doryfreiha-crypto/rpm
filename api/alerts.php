<?php
// api/alerts.php
ini_set('display_errors', '0');
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING & ~E_DEPRECATED);
ob_start();
require_once __DIR__ . '/../includes/bootstrap.php';
ob_clean();
header('Content-Type: application/json');
mobileCors();
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { ob_end_clean(); http_response_code(204); exit; }
requireLogin();

$method = $_SERVER['REQUEST_METHOD'];
$user   = currentUser();

switch ($method) {
    case 'GET':
        $unreadOnly = isset($_GET['unread']);
        if ($user['role'] === 'patient') {
            $alerts = AlertService::forPatient((int)$user['id'], $unreadOnly);
        } else {
            $alerts = AlertService::forDoctor((int)$user['id'], $unreadOnly);
        }
        $count = AlertService::unreadCount((int)$user['id'], $user['role']);
        jsonResponse(['alerts' => $alerts, 'unread_count' => $count]);
        break;

    case 'PATCH':  // acknowledge with optional clinical documentation
        verifyCsrf();
        $input    = json_decode(file_get_contents('php://input'), true) ?? [];
        $alertId  = (int)($input['alert_id']  ?? 0);
        $notes    = trim($input['notes']       ?? '');
        $response = trim($input['response']    ?? '');
        if (!$alertId) jsonResponse(['error' => 'alert_id required'], 400);
        $ok = AlertService::acknowledge($alertId, (int)$user['id'], $notes, $response);
        jsonResponse(['success' => $ok]);
        break;

    default:
        jsonResponse(['error' => 'Method not allowed'], 405);
}
