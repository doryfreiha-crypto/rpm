<?php
// modules/tasks/NotificationScheduleService.php

class NotificationScheduleService {

    // ── CRUD ───────────────────────────────────────────────────────────────

    /**
     * Schedule a new notification. Returns the new schedule ID.
     *
     * Required: title, message, recipient_id, created_by, scheduled_at, channels[]
     * Optional: patient_id, recurrence, recurrence_interval, recurrence_unit, recurrence_end
     */
    public static function schedule(array $data): int {
        $channels = (array)($data['channels'] ?? ['message']);
        $id = (int) DB::insert(
            'INSERT INTO notification_schedules
               (title, message, recipient_id, patient_id, created_by,
                channels, scheduled_at,
                recurrence, recurrence_interval, recurrence_unit, recurrence_end)
             VALUES (?,?,?,?,?,?,?,?,?,?,?)',
            [
                trim($data['title']),
                trim($data['message']),
                (int)$data['recipient_id'],
                !empty($data['patient_id']) ? (int)$data['patient_id'] : null,
                (int)$data['created_by'],
                json_encode(array_values($channels)),
                $data['scheduled_at'],
                $data['recurrence']          ?? 'none',
                (int)($data['recurrence_interval'] ?? 1),
                $data['recurrence_unit']     ?? 'day',
                $data['recurrence_end']      ?: null,
            ]
        );
        auditLog('notification_schedule', 'notification_schedules', $id);
        return $id;
    }

    /** Fetch a single schedule by ID */
    public static function getById(int $id): ?array {
        $row = DB::queryOne(
            'SELECT ns.*,
                    r.full_name AS recipient_name, r.email AS recipient_email,
                    r.phone     AS recipient_phone,
                    c.full_name AS created_by_name,
                    p.full_name AS patient_name
             FROM notification_schedules ns
             JOIN users r ON r.id = ns.recipient_id
             JOIN users c ON c.id = ns.created_by
             LEFT JOIN users p ON p.id = ns.patient_id
             WHERE ns.id = ?',
            [$id]
        );
        if ($row) $row['channels'] = json_decode($row['channels'], true) ?? [];
        return $row ?: null;
    }

    // ── Status transitions ─────────────────────────────────────────────────

    public static function cancel(int $id): void {
        DB::execute("UPDATE notification_schedules SET status='cancelled' WHERE id=?", [$id]);
        auditLog('notification_cancel', 'notification_schedules', $id);
    }

    public static function pause(int $id): void {
        DB::execute("UPDATE notification_schedules SET status='paused' WHERE id=?", [$id]);
        auditLog('notification_pause', 'notification_schedules', $id);
    }

    public static function resume(int $id): void {
        DB::execute("UPDATE notification_schedules SET status='active' WHERE id=?", [$id]);
        auditLog('notification_resume', 'notification_schedules', $id);
    }

    // ── Queries ────────────────────────────────────────────────────────────

    /** Schedules created by a user (their own outgoing notifications) */
    public static function forCreator(int $userId, string $status = 'all'): array {
        $rows = DB::query(
            'SELECT ns.*,
                    r.full_name AS recipient_name,
                    c.full_name AS created_by_name,
                    p.full_name AS patient_name
             FROM notification_schedules ns
             JOIN users r ON r.id = ns.recipient_id
             JOIN users c ON c.id = ns.created_by
             LEFT JOIN users p ON p.id = ns.patient_id
             WHERE ns.created_by=?' . ($status !== 'all' ? ' AND ns.status=?' : '') . '
             ORDER BY ns.scheduled_at ASC',
            $status !== 'all' ? [$userId, $status] : [$userId]
        );
        foreach ($rows as &$row) {
            $row['channels'] = json_decode($row['channels'], true) ?? [];
        }
        return $rows;
    }

    /** All active schedules related to a patient */
    public static function forPatient(int $patientId): array {
        $rows = DB::query(
            "SELECT ns.*,
                    r.full_name AS recipient_name,
                    c.full_name AS created_by_name
             FROM notification_schedules ns
             JOIN users r ON r.id = ns.recipient_id
             JOIN users c ON c.id = ns.created_by
             WHERE (ns.recipient_id=? OR ns.patient_id=?) AND ns.status != 'cancelled'
             ORDER BY ns.scheduled_at ASC",
            [$patientId, $patientId]
        );
        foreach ($rows as &$row) {
            $row['channels'] = json_decode($row['channels'], true) ?? [];
        }
        return $rows;
    }

    /** Count of active future schedules the user created — for display */
    public static function activeCount(int $userId): int {
        $row = DB::queryOne(
            "SELECT COUNT(*) AS n FROM notification_schedules
             WHERE created_by=? AND status='active'",
            [$userId]
        );
        return (int)($row['n'] ?? 0);
    }

    // ── Dispatcher ─────────────────────────────────────────────────────────

    /**
     * Find all active schedules where scheduled_at <= NOW() and send them.
     * Advances recurrence or marks as completed.
     * Returns the number of notifications dispatched.
     */
    public static function dispatch(): int {
        $due = DB::query(
            "SELECT ns.*,
                    r.full_name AS recipient_name, r.email AS recipient_email,
                    r.phone     AS recipient_phone
             FROM notification_schedules ns
             JOIN users r ON r.id = ns.recipient_id
             WHERE ns.status='active' AND ns.scheduled_at <= NOW()
             ORDER BY ns.scheduled_at ASC
             LIMIT 50",  // safety cap per run
            []
        );

        $sent = 0;
        foreach ($due as $sched) {
            $channels = json_decode($sched['channels'], true) ?? ['message'];

            // ── Build message content ────────────────────────────────────
            $subject = '[RPM] ' . $sched['title'];
            $body    = $sched['message'];
            $htmlBody = NotificationService::htmlTemplate(
                $sched['title'],
                '<h2 style="font-size:20px;font-weight:700;margin:0 0 16px;color:#0ea5e9">'
                . htmlspecialchars($sched['title']) . '</h2>'
                . '<p>' . nl2br(htmlspecialchars($body)) . '</p>'
                . (!empty($sched['patient_name'])
                    ? '<p style="font-size:13px;color:#64748b;margin-top:12px">Regarding patient: <strong>'
                      . htmlspecialchars($sched['patient_name']) . '</strong></p>'
                    : '')
            );

            // ── Dispatch each channel ────────────────────────────────────
            $systemUserId = (int)DB::queryOne(
                "SELECT id FROM users WHERE role='admin' LIMIT 1",
                []
            )['id'];

            if (in_array('message', $channels, true)) {
                MessageService::send(
                    $sched['created_by'] ?: $systemUserId,
                    (int)$sched['recipient_id'],
                    $body,
                    $subject
                );
            }

            if (in_array('email', $channels, true) && $sched['recipient_email']) {
                NotificationService::sendEmail(
                    $sched['recipient_email'], $subject, $htmlBody, $body
                );
            }

            if (in_array('sms', $channels, true) && $sched['recipient_phone']) {
                NotificationService::sendSms($sched['recipient_phone'], $sched['title'] . ': ' . mb_substr($body, 0, 140));
            }

            // ── Advance or complete ──────────────────────────────────────
            $next = self::nextSendTime($sched);
            if ($next) {
                DB::execute(
                    'UPDATE notification_schedules
                     SET scheduled_at=?, last_sent_at=NOW(), send_count=send_count+1
                     WHERE id=?',
                    [$next, $sched['id']]
                );
            } else {
                DB::execute(
                    "UPDATE notification_schedules
                     SET status='completed', last_sent_at=NOW(), send_count=send_count+1
                     WHERE id=?",
                    [$sched['id']]
                );
            }

            auditLog('notification_dispatched', 'notification_schedules', (int)$sched['id']);
            $sent++;
        }

        return $sent;
    }

    /**
     * Lazy dispatcher — only runs once per minute using a lock file.
     * Safe to call on every page load.
     */
    public static function lazyDispatch(): void {
        $lockFile = __DIR__ . '/../../storage/notification_dispatch.lock';
        $now      = time();

        // Check lock: skip if ran less than 60 seconds ago
        if (is_readable($lockFile) && ($now - (int)file_get_contents($lockFile)) < 60) {
            return;
        }

        // Ensure storage dir exists
        $dir = dirname($lockFile);
        if (!is_dir($dir)) @mkdir($dir, 0755, true);

        // Write timestamp before dispatch to prevent concurrent runs
        @file_put_contents($lockFile, $now);

        try {
            self::dispatch();
        } catch (Throwable $e) {
            error_log('[NotificationScheduleService] Dispatch error: ' . $e->getMessage());
        }
    }

    // ── Helpers ────────────────────────────────────────────────────────────

    /**
     * Calculate the next scheduled_at after a successful send.
     * Returns null if the schedule should not recur (or has reached its end).
     */
    private static function nextSendTime(array $schedule): ?string {
        if ($schedule['recurrence'] === 'none') return null;

        $base = new DateTime($schedule['scheduled_at']);

        match ($schedule['recurrence']) {
            'daily'   => $base->modify('+' . (int)$schedule['recurrence_interval'] . ' day'),
            'weekly'  => $base->modify('+' . (int)$schedule['recurrence_interval'] . ' week'),
            'monthly' => $base->modify('+' . (int)$schedule['recurrence_interval'] . ' month'),
            'custom'  => $base->modify(
                '+' . (int)$schedule['recurrence_interval']
                . ' ' . ($schedule['recurrence_unit'] ?? 'day')
            ),
            default   => null,
        };

        // Check recurrence end
        if (!empty($schedule['recurrence_end'])) {
            $end = new DateTime($schedule['recurrence_end'] . ' 23:59:59');
            if ($base > $end) return null;
        }

        return $base->format('Y-m-d H:i:s');
    }

    public static function recurrenceLabel(array $schedule): string {
        if ($schedule['recurrence'] === 'none') return 'One-time';
        $unit = $schedule['recurrence_unit'] ?? 'day';
        $n    = (int)($schedule['recurrence_interval'] ?? 1);
        return match ($schedule['recurrence']) {
            'daily'   => 'Every ' . ($n === 1 ? 'day' : "{$n} days"),
            'weekly'  => 'Every ' . ($n === 1 ? 'week' : "{$n} weeks"),
            'monthly' => 'Every ' . ($n === 1 ? 'month' : "{$n} months"),
            'custom'  => "Every {$n} {$unit}" . ($n > 1 ? 's' : ''),
            default   => ucfirst($schedule['recurrence']),
        };
    }

    public static function channelIcons(array $channels): string {
        $map = ['message' => '💬', 'email' => '📧', 'sms' => '📱'];
        return implode(' ', array_map(fn($c) => $map[$c] ?? $c, $channels));
    }

    public static function statusColor(string $s): string {
        return match ($s) {
            'active'    => '#059669',
            'paused'    => '#d97706',
            'completed' => '#6b7280',
            'cancelled' => '#dc2626',
            default     => '#6b7280',
        };
    }
}
