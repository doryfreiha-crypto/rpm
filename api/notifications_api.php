<?php
/**
 * api/notifications_api.php
 * Fetch and manage in-app notifications for the current user.
 *
 * GET  ?action=unread          → {count, items[]}
 * POST action=mark_read        → marks one or all as read
 * POST action=mark_one&id=N   → marks notification N as read
 */
ob_start();
require_once __DIR__ . '/../includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

function jsonOut(array $data): never {
    ob_get_clean();
    echo json_encode($data);
    exit;
}

if (!isLoggedIn()) {
    jsonOut(['ok' => false, 'message' => 'Unauthenticated']);
}

$user   = currentUser();
$userId = (int)$user['id'];
$method = $_SERVER['REQUEST_METHOD'];

// ── GET: fetch unread count + recent items ─────────────────────────────
if ($method === 'GET') {
    $action = $_GET['action'] ?? 'unread';

    if ($action === 'unread') {
        $items = NotificationService::getInApp($userId, 15);
        $count = NotificationService::unreadCount($userId);

        $rendered = array_map(function(array $n): array {
            return [
                'id'         => (int)$n['id'],
                'type'       => $n['type'],
                'title'      => $n['title'],
                'body'       => $n['body'] ?? '',
                'link'       => $n['link'] ?? '',
                'is_read'    => (bool)$n['is_read'],
                'created_at' => $n['created_at'],
                'time_ago'   => self_timeAgo($n['created_at']),
            ];
        }, $items);

        jsonOut(['ok' => true, 'count' => $count, 'items' => $rendered]);
    }

    jsonOut(['ok' => false, 'message' => 'Unknown action']);
}

// ── POST: mark read ────────────────────────────────────────────────────
if ($method === 'POST') {
    $isJson  = str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json');
    $body    = $isJson ? (json_decode(file_get_contents('php://input'), true) ?? []) : $_POST;
    $action  = $body['action'] ?? '';

    // CSRF
    $token = $isJson ? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '') : ($body[CSRF_TOKEN_KEY] ?? '');
    if (!$token || !hash_equals(csrfToken(), $token)) {
        jsonOut(['ok' => false, 'message' => 'CSRF mismatch']);
    }

    if ($action === 'mark_all_read') {
        NotificationService::markRead($userId);
        jsonOut(['ok' => true]);
    }

    if ($action === 'mark_one') {
        $id = (int)($body['id'] ?? 0);
        if ($id) NotificationService::markRead($userId, $id);
        jsonOut(['ok' => true]);
    }

    jsonOut(['ok' => false, 'message' => 'Unknown action']);
}

jsonOut(['ok' => false, 'message' => 'Method not allowed']);

// ── Helper ────────────────────────────────────────────────────────────
function self_timeAgo(string $datetime): string {
    $diff = time() - strtotime($datetime);
    if ($diff < 60)   return 'just now';
    if ($diff < 3600) return floor($diff / 60) . 'm ago';
    if ($diff < 86400) return floor($diff / 3600) . 'h ago';
    return floor($diff / 86400) . 'd ago';
}
