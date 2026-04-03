<?php
/**
 * api/teleconsult_guest_token.php
 * Returns (and if needed generates) a guest-access link for a teleconsult session.
 * Only doctors, nurses, MAs, and admins may request a guest link.
 */
ob_start();
require_once __DIR__ . '/../includes/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');

function jsonOut(array $data): never {
    ob_clean();
    echo json_encode($data);
    exit;
}

if (!isLoggedIn()) {
    http_response_code(401);
    jsonOut(['ok' => false, 'message' => 'Not authenticated.']);
}

$user = currentUser();
if (!in_array($user['role'], ['admin', 'doctor', 'nurse', 'ma', 'app'])) {
    http_response_code(403);
    jsonOut(['ok' => false, 'message' => 'Not authorised.']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    jsonOut(['ok' => false, 'message' => 'Method not allowed.']);
}

// CSRF — accept from POST field or X-CSRF-Token header
$isJson = str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json');
if ($isJson) {
    $body      = json_decode(file_get_contents('php://input'), true) ?? [];
    $csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $sessionId = (int)($body['session_id'] ?? 0);
} else {
    $csrfToken = $_POST[CSRF_TOKEN_KEY] ?? '';
    $sessionId = (int)($_POST['session_id'] ?? 0);
}

if (!$csrfToken || !hash_equals(csrfToken(), $csrfToken)) {
    http_response_code(403);
    jsonOut(['ok' => false, 'message' => 'Security token mismatch.']);
}

if (!$sessionId) {
    jsonOut(['ok' => false, 'message' => 'Missing session_id.']);
}

try {
    $session = TeleconsultService::getById($sessionId);
    if (!$session) {
        jsonOut(['ok' => false, 'message' => 'Session not found.']);
    }

    // Only allow for active/scheduled sessions
    if (!in_array($session['status'], ['scheduled', 'active'])) {
        jsonOut(['ok' => false, 'message' => 'Guest links can only be generated for scheduled or active sessions.']);
    }

    // Doctors can only share links for their own sessions
    if ($user['role'] === 'doctor' && (int)$session['doctor_id'] !== (int)$user['id']) {
        http_response_code(403);
        jsonOut(['ok' => false, 'message' => 'You can only generate guest links for your own sessions.']);
    }

    $guestToken = TeleconsultService::generateGuestToken($sessionId);
    $guestUrl   = APP_URL . '/public/teleconsult_guest.php?g=' . $guestToken;

    auditLog('generate_guest_link', 'teleconsult_sessions', $sessionId);

    jsonOut(['ok' => true, 'url' => $guestUrl]);

} catch (Throwable $e) {
    error_log('[teleconsult_guest_token] ' . $e->getMessage());
    jsonOut(['ok' => false, 'message' => 'Server error: ' . $e->getMessage()]);
}
