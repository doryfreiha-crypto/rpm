<?php
/**
 * POST /api/mobile/refresh.php
 * Exchange a still-valid token for a new one with a fresh expiry.
 * Requires: Authorization: Bearer <current_token>
 *
 * Success 200:
 *   {
 *     "ok": true,
 *     "token": "<new_jwt>",
 *     "expires_at": <unix timestamp>
 *   }
 *
 * Error 401 — token missing, invalid, or already expired.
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

// Verify the incoming token
$payload = JWTService::fromRequest();
if (!$payload) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Token missing or expired. Please log in again.']);
    exit;
}

// Re-fetch user from DB to pick up any role/status changes since original issue
$user = JWTService::userFromPayload($payload);
if (!$user) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'User account not found or inactive.']);
    exit;
}

$token     = JWTService::issue($user);
$expiresAt = time() + JWT_TTL_SECONDS;

auditLog('jwt_refresh', 'users', (int)$user['id']);

echo json_encode([
    'ok'         => true,
    'token'      => $token,
    'expires_at' => $expiresAt,
]);
