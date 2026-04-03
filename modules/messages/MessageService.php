<?php
// modules/messages/MessageService.php

class MessageService {

    public static function send(
        int    $senderId,
        int    $receiverId,
        string $body,
        string $subject        = '',
        ?int   $parentId       = null,
        string $attachmentUrl  = '',
        string $attachmentType = '',
        string $attachmentName = ''
    ): int {
        $id = (int) DB::insert(
            'INSERT INTO messages
               (sender_id, receiver_id, subject, body, parent_id,
                attachment_url, attachment_type, attachment_name)
             VALUES (?,?,?,?,?,?,?,?)',
            [
                $senderId, $receiverId,
                $subject ?: null,
                $body,
                $parentId,
                $attachmentUrl  ?: null,
                $attachmentType ?: null,
                $attachmentName ?: null,
            ]
        );

        $sender   = DB::queryOne('SELECT full_name FROM users WHERE id = ?', [$senderId]);
        $notifBody = $body
            ?: ($attachmentType === 'image' ? '📷 Sent an image'
               : ($attachmentType === 'audio' ? '🎤 Sent a voice message' : ''));
        DB::insert(
            'INSERT INTO notifications (user_id, type, title, body, link) VALUES (?,?,?,?,?)',
            [
                $receiverId,
                'message',
                '💬 New message from ' . ($sender['full_name'] ?? 'Unknown'),
                substr(strip_tags($notifBody), 0, 100),
                '/public/messages.php',
            ]
        );
        return $id;
    }

    /**
     * Return one row per unique conversation partner, showing the latest message.
     */
    public static function conversations(int $userId): array {
        return DB::query(
            'SELECT
                m.id, m.sender_id, m.receiver_id, m.subject, m.body, m.sent_at,
                m.attachment_type,
                CASE WHEN m.sender_id = :uid  THEN m.receiver_id ELSE m.sender_id END AS other_id,
                other_u.full_name AS other_name,
                other_u.role      AS other_role,
                (SELECT COUNT(*) FROM messages um
                 WHERE um.sender_id  = other_u.id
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
            [':uid' => $userId, ':uid2' => $userId, ':uid3' => $userId,
             ':uid4' => $userId, ':uid5' => $userId]
        );
    }

    /**
     * All messages exchanged between two users, oldest first.
     */
    public static function conversationWith(int $userId, int $otherId): array {
        return DB::query(
            'SELECT m.*, u.full_name AS sender_name
             FROM messages m
             JOIN users u ON u.id = m.sender_id
             WHERE (m.sender_id = ? AND m.receiver_id = ?)
                OR (m.sender_id = ? AND m.receiver_id = ?)
             ORDER BY m.sent_at ASC',
            [$userId, $otherId, $otherId, $userId]
        );
    }

    /**
     * Mark all messages FROM $fromId TO $userId as read.
     */
    public static function markReadWith(int $userId, int $fromId): void {
        DB::execute(
            'UPDATE messages SET is_read = 1
             WHERE sender_id = ? AND receiver_id = ? AND is_read = 0',
            [$fromId, $userId]
        );
    }

    // ── Legacy helpers (still used by older code) ─────────────────────────────

    public static function inbox(int $userId, int $page = 1): array {
        $offset = ($page - 1) * DEFAULT_PER_PAGE;
        return DB::query(
            'SELECT m.*, u.full_name AS sender_name, u.avatar AS sender_avatar
             FROM messages m JOIN users u ON u.id = m.sender_id
             WHERE m.receiver_id = ? AND m.parent_id IS NULL
             ORDER BY m.sent_at DESC LIMIT ? OFFSET ?',
            [$userId, DEFAULT_PER_PAGE, $offset]
        );
    }

    public static function thread(int $messageId): array {
        return DB::query(
            'SELECT m.*, u.full_name AS sender_name
             FROM messages m JOIN users u ON u.id = m.sender_id
             WHERE m.id = ? OR m.parent_id = ?
             ORDER BY m.sent_at ASC',
            [$messageId, $messageId]
        );
    }

    public static function markRead(int $messageId, int $userId): void {
        DB::execute(
            'UPDATE messages SET is_read = 1 WHERE id = ? AND receiver_id = ?',
            [$messageId, $userId]
        );
    }

    public static function unreadCount(int $userId): int {
        $row = DB::queryOne(
            'SELECT COUNT(*) c FROM messages WHERE receiver_id = ? AND is_read = 0', [$userId]
        );
        return (int)($row['c'] ?? 0);
    }
}
