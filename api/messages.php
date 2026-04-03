<?php
// api/messages.php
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
$uid    = (int)$user['id'];

function decryptName(string $val): string {
    if (!$val || !class_exists('PHICrypto')) return $val;
    try {
        $d = PHICrypto::decrypt($val);
        return mb_detect_encoding($d, 'UTF-8', true) !== false ? $d : $val;
    } catch (Throwable) { return $val; }
}

switch ($method) {

    // ── GET ?contacts=1  →  list of messageable users ──────────────────────
    case 'GET':
        if (isset($_GET['contacts'])) {
            $rows = DB::query(
                "SELECT id, full_name, role FROM users
                 WHERE id != ? AND is_active = 1
                 ORDER BY role, full_name",
                [$uid]
            );
            foreach ($rows as &$r) { $r['full_name'] = decryptName($r['full_name']); }
            unset($r);
            jsonResponse(['contacts' => $rows]);
            break;
        }

        // ── GET ?with=USER_ID  →  full conversation between two users ───────
        $withId = (int)($_GET['with'] ?? 0);
        if ($withId) {
            $msgs = DB::query(
                'SELECT m.*, u.full_name AS sender_name
                 FROM messages m
                 JOIN users u ON u.id = m.sender_id
                 WHERE (m.sender_id = ? AND m.receiver_id = ?)
                    OR (m.sender_id = ? AND m.receiver_id = ?)
                 ORDER BY m.sent_at ASC',
                [$uid, $withId, $withId, $uid]
            );
            foreach ($msgs as &$m) { $m['sender_name'] = decryptName($m['sender_name'] ?? ''); }
            unset($m);
            // Mark all unread messages in this conversation as read
            DB::execute(
                'UPDATE messages SET is_read = 1
                 WHERE sender_id = ? AND receiver_id = ? AND is_read = 0',
                [$withId, $uid]
            );
            jsonResponse(['messages' => $msgs, 'unread_count' => MessageService::unreadCount($uid)]);
            break;
        }

        // ── GET  →  conversation list (one row per contact, latest message) ─
        // Get the latest message for each unique conversation partner
        $convos = DB::query(
            'SELECT
                m.id,
                m.sender_id,
                m.receiver_id,
                m.subject,
                m.body,
                m.sent_at,
                m.is_read,
                CASE WHEN m.sender_id = :uid THEN m.receiver_id ELSE m.sender_id END AS other_id,
                other_u.full_name AS other_name,
                other_u.role     AS other_role,
                (SELECT COUNT(*) FROM messages um
                 WHERE um.sender_id = other_u.id
                   AND um.receiver_id = :uid2
                   AND um.is_read = 0) AS unread_count
             FROM messages m
             JOIN users other_u ON other_u.id =
                 CASE WHEN m.sender_id = :uid3 THEN m.receiver_id ELSE m.sender_id END
             WHERE m.id IN (
                 SELECT MAX(m2.id)
                 FROM messages m2
                 WHERE m2.sender_id = :uid4 OR m2.receiver_id = :uid5
                 GROUP BY LEAST(m2.sender_id, m2.receiver_id),
                          GREATEST(m2.sender_id, m2.receiver_id)
             )
             ORDER BY m.sent_at DESC',
            [
                ':uid'  => $uid, ':uid2' => $uid, ':uid3' => $uid,
                ':uid4' => $uid, ':uid5' => $uid,
            ]
        );
        foreach ($convos as &$c) {
            $c['other_name']   = decryptName($c['other_name'] ?? '');
            $c['unread_count'] = (int)$c['unread_count'];
        }
        unset($c);
        $totalUnread = MessageService::unreadCount($uid);
        jsonResponse(['conversations' => $convos, 'unread_count' => $totalUnread]);
        break;

    // ── POST  →  send message ────────────────────────────────────────────────
    case 'POST':
        verifyCsrf();
        $input          = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        $receiverId     = (int)($input['receiver_id'] ?? $input['recipient_id'] ?? 0);
        $body           = trim($input['body']            ?? '');
        $subject        = trim($input['subject']         ?? '');
        $parentId       = isset($input['parent_id']) ? (int)$input['parent_id'] : null;
        $attachmentUrl  = trim($input['attachment_url']  ?? '');
        $attachmentType = trim($input['attachment_type'] ?? '');
        $attachmentName = trim($input['attachment_name'] ?? '');

        if (!$receiverId || (!$body && !$attachmentUrl)) {
            jsonResponse(['error' => 'receiver_id and at least one of body or attachment are required'], 400);
        }
        $id = MessageService::send($uid, $receiverId, $body, $subject, $parentId,
                                   $attachmentUrl, $attachmentType, $attachmentName);
        jsonResponse(['success' => true, 'id' => $id], 201);
        break;

    default:
        jsonResponse(['error' => 'Method not allowed'], 405);
}
