<?php
/**
 * Mobile appointments endpoint.
 *
 * GET  ?upcoming=1          → upcoming appointments for current user
 * GET  ?past=1              → past appointments
 * GET  (no params)          → all appointments (upcoming first)
 * POST {action:'update_status', id, status}  → update appointment status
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

set_error_handler(function($errno, $errstr) {
    ob_clean();
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => "PHP error: $errstr"]);
    exit;
});

try {

requireLogin();
$user = currentUser();
$uid  = (int)$user['id'];

// ── GET ───────────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'GET') {

    $upcoming = isset($_GET['upcoming']);
    $past     = isset($_GET['past']);
    $now      = date('Y-m-d H:i:s');

    if ($user['role'] === 'patient') {
        $sql = 'SELECT a.*, u.full_name AS doctor_name
                FROM appointments a
                JOIN users u ON u.id = a.doctor_id
                WHERE a.patient_id = ?';
        $params = [$uid];
    } else {
        // clinical — show all appointments they are the provider for
        $sql = 'SELECT a.*, u.full_name AS patient_name
                FROM appointments a
                JOIN users u ON u.id = a.patient_id
                WHERE a.doctor_id = ?';
        $params = [$uid];
    }

    if ($upcoming) {
        $sql .= ' AND a.scheduled_at >= ?';
        $params[] = $now;
        $sql .= ' ORDER BY a.scheduled_at ASC';
    } elseif ($past) {
        $sql .= ' AND a.scheduled_at < ?';
        $params[] = $now;
        $sql .= ' ORDER BY a.scheduled_at DESC';
    } else {
        $sql .= ' ORDER BY a.scheduled_at DESC';
    }

    $rows = DB::query($sql, $params);

    ob_clean();
    echo json_encode(['ok' => true, 'appointments' => $rows]);
    exit;
}

// ── POST ──────────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body   = json_decode(file_get_contents('php://input'), true) ?? [];
    $action = $body['action'] ?? '';

    if ($action === 'update_status') {
        $id     = (int)($body['id']     ?? 0);
        $status = trim($body['status']  ?? '');
        $allowed = ['pending', 'confirmed', 'cancelled', 'completed', 'no_show'];

        if (!$id || !in_array($status, $allowed, true)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Invalid id or status.']);
            exit;
        }

        // Verify ownership: patient can only update their own, clinical only theirs
        $appt = DB::queryOne('SELECT * FROM appointments WHERE id = ?', [$id]);
        if (!$appt) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Appointment not found.']);
            exit;
        }
        $isOwner = ($user['role'] === 'patient' && (int)$appt['patient_id'] === $uid)
                || ($user['role'] !== 'patient' && (int)$appt['doctor_id']  === $uid)
                || $user['role'] === 'admin';
        if (!$isOwner) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Access denied.']);
            exit;
        }

        AppointmentService::update($id, ['status' => $status]);
        ob_clean();
        echo json_encode(['ok' => true]);
        exit;
    }

    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Unknown action.']);
    exit;
}

http_response_code(405);
echo json_encode(['ok' => false, 'error' => 'Method not allowed.']);

} catch (Throwable $e) {
    ob_clean();
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
