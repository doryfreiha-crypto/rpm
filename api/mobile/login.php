<?php
/**
 * POST /api/mobile/login.php
 * Mobile authentication — returns a JWT access token.
 *
 * Request (JSON or form-encoded):
 *   { "email": "...", "password": "..." }
 *
 * Success 200:
 *   {
 *     "ok": true,
 *     "token": "<jwt>",
 *     "expires_at": <unix timestamp>,
 *     "user": { id, role, email, full_name, avatar }
 *   }
 *
 * Error 4xx:
 *   { "ok": false, "message": "..." }
 */
define('SKIP_DISPATCHER', true);
ini_set('display_errors', '0');
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING & ~E_DEPRECATED);
ob_start();
require_once __DIR__ . '/../../includes/bootstrap.php';
ob_clean();

header('Content-Type: application/json; charset=utf-8');
mobileCors();

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Method not allowed.']);
    exit;
}

// Accept JSON body or form-encoded
$isJson = str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json');
if ($isJson) {
    $body     = json_decode(file_get_contents('php://input'), true) ?? [];
    $email    = trim($body['email']    ?? '');
    $password = $body['password'] ?? '';
} else {
    $email    = trim($_POST['email']    ?? '');
    $password = $_POST['password'] ?? '';
}

if (!$email || !$password) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Email and password are required.']);
    exit;
}

// Reuse AuthService — applies brute-force, lockout, audit logging
$result = AuthService::mobileLogin($email, $password);

if ($result !== true) {
    // $result is an error string
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => $result]);
    exit;
}

// AuthService::mobileLogin() sets $_SESSION temporarily so we can read the user;
// we immediately extract it and destroy the session (mobile uses JWT, not sessions).
$sessionUser = $_SESSION['user'] ?? null;
session_unset();

if (!$sessionUser) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Authentication error. Please try again.']);
    exit;
}

$token     = JWTService::issue($sessionUser);
$expiresAt = time() + JWT_TTL_SECONDS;

echo json_encode([
    'ok'         => true,
    'token'      => $token,
    'expires_at' => $expiresAt,
    'user'       => [
        'id'        => (int)$sessionUser['id'],
        'role'      => $sessionUser['role'],
        'email'     => $sessionUser['email'],
        'full_name' => $sessionUser['full_name'],
        'avatar'    => $sessionUser['avatar'] ?? null,
        'must_change_password' => (bool)($sessionUser['must_change_password'] ?? false),
        'privacy_accepted'     => !empty($sessionUser['privacy_accepted_at']),
    ],
]);
