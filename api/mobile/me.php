<?php
/**
 * GET /api/mobile/me.php
 * Returns the currently authenticated user's profile.
 * Requires: Authorization: Bearer <token>
 *
 * Success 200:
 *   {
 *     "ok": true,
 *     "user": { id, role, email, full_name, avatar, ... }
 *   }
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

requireLogin();
$user = currentUser();

echo json_encode([
    'ok'   => true,
    'user' => [
        'id'        => (int)$user['id'],
        'role'      => $user['role'],
        'email'     => $user['email'],
        'full_name' => $user['full_name'],
        'avatar'    => $user['avatar'] ?? null,
        'is_active' => (bool)$user['is_active'],
        'must_change_password' => (bool)($user['must_change_password'] ?? false),
        'privacy_accepted'     => !empty($user['privacy_accepted_at']),
    ],
]);
