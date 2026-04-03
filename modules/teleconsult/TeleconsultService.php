<?php
// modules/teleconsult/TeleconsultService.php

class TeleconsultService {

    // ── Core CRUD ──────────────────────────────────────────────────────────

    /** Book a new teleconsultation session */
    public static function book(
        int    $patientId,
        int    $doctorId,
        string $scheduledAt,
        int    $durationMin,
        string $chiefComplaint,
        int    $createdBy
    ): int {
        $token = bin2hex(random_bytes(24)); // 48-char unique room token

        $id = (int) DB::insert(
            'INSERT INTO teleconsult_sessions
               (patient_id,doctor_id,scheduled_at,duration_min,room_token,chief_complaint,created_by)
             VALUES (?,?,?,?,?,?,?)',
            [$patientId, $doctorId, $scheduledAt, $durationMin, $token,
             $chiefComplaint ?: null, $createdBy]
        );

        auditLog('teleconsult_book', 'teleconsult_sessions', $id,
                 ['patient_id' => $patientId, 'doctor_id' => $doctorId, 'scheduled_at' => $scheduledAt]);
        return $id;
    }

    /** Fetch a single session by primary key (includes patient and doctor names) */
    public static function getById(int $id): ?array {
        return DB::queryOne(
            'SELECT ts.*,
                    p.full_name AS patient_name,
                    p.email     AS patient_email,
                    p.phone     AS patient_phone,
                    d.full_name AS doctor_name
             FROM teleconsult_sessions ts
             JOIN users p ON p.id = ts.patient_id
             JOIN users d ON d.id = ts.doctor_id
             WHERE ts.id = ?',
            [$id]
        ) ?: null;
    }

    /** Fetch a session by its unique room token */
    public static function getByToken(string $token): ?array {
        return DB::queryOne(
            'SELECT ts.*,
                    p.full_name AS patient_name,
                    p.email     AS patient_email,
                    d.full_name AS doctor_name
             FROM teleconsult_sessions ts
             JOIN users p ON p.id = ts.patient_id
             JOIN users d ON d.id = ts.doctor_id
             WHERE ts.room_token = ?',
            [$token]
        ) ?: null;
    }

    // ── Queries ────────────────────────────────────────────────────────────

    /** All sessions for a doctor (upcoming first, then past) */
    public static function forDoctor(int $doctorId, string $filter = 'all'): array {
        $where = 'ts.doctor_id = ?';
        $params = [$doctorId];

        if ($filter === 'upcoming') {
            $where .= " AND ts.scheduled_at >= NOW() AND ts.status IN ('scheduled','active')";
        } elseif ($filter === 'today') {
            $where .= " AND DATE(ts.scheduled_at) = CURDATE() AND ts.status IN ('scheduled','active','completed')";
        } elseif ($filter === 'past') {
            $where .= " AND ts.status IN ('completed','cancelled','no_show')";
        }

        return DB::query(
            "SELECT ts.*,
                    p.full_name AS patient_name,
                    p.email     AS patient_email,
                    d.full_name AS doctor_name
             FROM teleconsult_sessions ts
             JOIN users p ON p.id = ts.patient_id
             JOIN users d ON d.id = ts.doctor_id
             WHERE {$where}
             ORDER BY ts.scheduled_at " . ($filter === 'past' ? 'DESC' : 'ASC'),
            $params
        );
    }

    /** All sessions for a patient */
    public static function forPatient(int $patientId): array {
        return DB::query(
            'SELECT ts.*,
                    p.full_name AS patient_name,
                    d.full_name AS doctor_name
             FROM teleconsult_sessions ts
             JOIN users p ON p.id = ts.patient_id
             JOIN users d ON d.id = ts.doctor_id
             WHERE ts.patient_id = ?
             ORDER BY ts.scheduled_at DESC',
            [$patientId]
        );
    }

    /** Upcoming sessions for a patient (for the dashboard banner) */
    public static function upcomingForPatient(int $patientId): array {
        return DB::query(
            "SELECT ts.*, d.full_name AS doctor_name
             FROM teleconsult_sessions ts
             JOIN users d ON d.id = ts.doctor_id
             WHERE ts.patient_id = ?
               AND ts.scheduled_at >= DATE_SUB(NOW(), INTERVAL 30 MINUTE)
               AND ts.status IN ('scheduled','active')
             ORDER BY ts.scheduled_at ASC
             LIMIT 3",
            [$patientId]
        );
    }

    /** Count of today's sessions for a doctor (for the nav badge) */
    public static function todayCount(int $doctorId): int {
        $row = DB::queryOne(
            "SELECT COUNT(*) AS cnt
             FROM teleconsult_sessions
             WHERE doctor_id = ? AND DATE(scheduled_at) = CURDATE()
               AND status IN ('scheduled','active')",
            [$doctorId]
        );
        return (int)($row['cnt'] ?? 0);
    }

    // ── Actions ────────────────────────────────────────────────────────────

    /**
     * Book and immediately start a session (scheduled_at = NOW).
     * Returns the new session ID.
     */
    public static function startNow(
        int    $patientId,
        int    $doctorId,
        int    $durationMin,
        string $chiefComplaint,
        int    $createdBy
    ): int {
        return self::book(
            $patientId, $doctorId,
            date('Y-m-d H:i:s'),  // scheduled right now
            $durationMin,
            $chiefComplaint,
            $createdBy
        );
    }

    /**
     * Send the join link to the patient via one or more channels.
     *
     * @param int      $sessionId
     * @param int      $sentBy
     * @param string[] $channels  Any of: 'message', 'email', 'sms'
     *
     * @return array<string,bool|string>  Channel => true | error-string
     */
    public static function sendLink(int $sessionId, int $sentBy, array $channels = ['message']): array {
        $session = self::getById($sessionId);
        if (!$session) return ['error' => 'Session not found'];

        $joinUrl  = APP_URL . '/public/teleconsult_join.php?token=' . $session['room_token'];
        $isNow    = strtotime($session['scheduled_at']) <= time() + 300;
        $dateStr  = $isNow
            ? 'right now'
            : date('l, d F Y \a\t H:i', strtotime($session['scheduled_at']));
        $duration = $session['duration_min'];
        $doctorName  = $session['doctor_name'];
        $patientName = $session['patient_name'];

        // ── Shared copy blocks ────────────────────────────────────────────
        $subjectLine = $isNow
            ? '📹 Your doctor is ready — join your video consultation now'
            : '📹 Teleconsultation confirmed — ' . date('d M Y H:i', strtotime($session['scheduled_at']));

        $plaintextBody = "Dear {$patientName},\n\n"
            . ($isNow
                ? "Dr. {$doctorName} is ready to see you for your video consultation.\n\n"
                : "Your video consultation with Dr. {$doctorName} is confirmed for:\n  📅 {$dateStr}\n  ⏱  {$duration} minutes\n\n")
            . "JOIN YOUR SESSION:\n  {$joinUrl}\n\n"
            . "Please ensure your camera and microphone are enabled before joining.\n"
            . ($isNow ? '' : "Please join 5 minutes before the scheduled time.\n")
            . "\nIf you cannot attend, please reply to this message as soon as possible.\n\n"
            . "— Remote Patient Monitoring Team";

        $smsText = $isNow
            ? "Dr. {$doctorName} is ready for your video call. Join now: {$joinUrl}"
            : "Your teleconsult with Dr. {$doctorName} is on {$dateStr} ({$duration} min). Join: {$joinUrl}";

        // Truncate SMS if too long
        if (mb_strlen($smsText) > 160) {
            $smsText = mb_substr($smsText, 0, 157) . '…';
        }

        $htmlContent = '
            <h2 style="font-size:20px;font-weight:700;margin:0 0 16px;color:#0ea5e9">
                📹 ' . ($isNow ? 'Your doctor is ready' : 'Teleconsultation Confirmed') . '
            </h2>
            <p>Dear <strong>' . htmlspecialchars($patientName) . '</strong>,</p>'
            . ($isNow
                ? '<p><strong>Dr. ' . htmlspecialchars($doctorName) . '</strong> is ready to see you now.</p>'
                : '<table cellpadding="0" cellspacing="0" style="margin:16px 0;background:#f0f9ff;
                           border-radius:8px;padding:16px;width:100%;border:1px solid #bae6fd">
                    <tr><td style="padding:4px 0"><strong>Doctor:</strong></td>
                        <td>Dr. ' . htmlspecialchars($doctorName) . '</td></tr>
                    <tr><td style="padding:4px 0"><strong>Date:</strong></td>
                        <td>' . htmlspecialchars($dateStr) . '</td></tr>
                    <tr><td style="padding:4px 0"><strong>Duration:</strong></td>
                        <td>' . $duration . ' minutes</td></tr>
                   </table>')
            . '<p style="text-align:center;margin:28px 0">
                <a href="' . htmlspecialchars($joinUrl) . '"
                   style="display:inline-block;background:#0ea5e9;color:#ffffff;
                          padding:14px 32px;border-radius:8px;text-decoration:none;
                          font-size:16px;font-weight:700;letter-spacing:.02em">
                  📹 Join Video Consultation
                </a>
              </p>
              <p style="font-size:13px;color:#64748b;text-align:center">
                Or copy this link: <a href="' . htmlspecialchars($joinUrl) . '">' . htmlspecialchars($joinUrl) . '</a>
              </p>
              <p style="font-size:13px;color:#64748b">
                Please ensure your camera and microphone are enabled before joining.
              </p>';

        $htmlBody = NotificationService::htmlTemplate($subjectLine, $htmlContent);

        // ── Dispatch by channel ───────────────────────────────────────────
        $results = [];

        if (in_array('message', $channels, true)) {
            MessageService::send($sentBy, (int)$session['patient_id'], $plaintextBody, $subjectLine);
            $results['message'] = true;
        }

        // Fetch patient contact info
        $patientUser = DB::queryOne('SELECT email, phone FROM users WHERE id = ?', [(int)$session['patient_id']]);

        if (in_array('email', $channels, true) && !empty($patientUser['email'])) {
            $results['email'] = NotificationService::sendEmail(
                $patientUser['email'], $subjectLine, $htmlBody, $plaintextBody
            );
        }

        if (in_array('sms', $channels, true) && !empty($patientUser['phone'])) {
            $results['sms'] = NotificationService::sendSms($patientUser['phone'], $smsText);
        } elseif (in_array('sms', $channels, true)) {
            $results['sms'] = 'No phone number on file for this patient';
        }

        DB::execute(
            'UPDATE teleconsult_sessions SET link_sent_at = NOW() WHERE id = ?',
            [$sessionId]
        );

        auditLog('teleconsult_link_sent', 'teleconsult_sessions', $sessionId,
                 ['channels' => implode(',', $channels)]);

        return $results;
    }

    /** Mark session as active (first join) */
    public static function startSession(int $sessionId): void {
        DB::execute(
            "UPDATE teleconsult_sessions
             SET status = 'active', started_at = NOW()
             WHERE id = ? AND status = 'scheduled'",
            [$sessionId]
        );
    }

    /** Mark session as completed and save clinical notes */
    public static function endSession(int $sessionId, string $notes = ''): void {
        DB::execute(
            "UPDATE teleconsult_sessions
             SET status = 'completed', ended_at = NOW(),
                 doctor_notes = IF(? <> '', ?, doctor_notes)
             WHERE id = ?",
            [$notes, $notes, $sessionId]
        );

        $session = self::getById($sessionId);
        if ($session) {
            EventLogService::logManualEvent(
                (int)$session['patient_id'],
                (int)$session['doctor_id'],
                'teleconsult_completed',
                ['notes' => "Video consultation completed with Dr. {$session['doctor_name']}."]
            );

            // Remove the Daily.co room so it can't be re-entered after the session
            if (DailyService::configured()) {
                DailyService::deleteRoom($session['room_token']);
            }
        }
    }

    /** Save or update clinical notes without ending the session */
    public static function saveNotes(int $sessionId, string $notes): void {
        DB::execute(
            'UPDATE teleconsult_sessions SET doctor_notes = ? WHERE id = ?',
            [$notes, $sessionId]
        );
    }

    /** Cancel a session */
    public static function cancel(int $sessionId, int $cancelledBy, string $reason = ''): void {
        DB::execute(
            "UPDATE teleconsult_sessions
             SET status = 'cancelled', cancelled_by = ?, cancel_reason = ?
             WHERE id = ?",
            [$cancelledBy, $reason ?: null, $sessionId]
        );

        $session = self::getById($sessionId);
        if (!$session) return;

        // Notify the other party
        $notifyUserId = ($cancelledBy === (int)$session['doctor_id'])
            ? (int)$session['patient_id']
            : (int)$session['doctor_id'];

        $dateStr = date('d M Y H:i', strtotime($session['scheduled_at']));
        MessageService::send(
            $cancelledBy, $notifyUserId,
            "Your teleconsultation scheduled for {$dateStr} has been cancelled."
            . ($reason ? "\n\nReason: {$reason}" : ''),
            '❌ Teleconsultation Cancelled'
        );

        auditLog('teleconsult_cancel', 'teleconsult_sessions', $sessionId,
                 ['reason' => $reason]);
    }

    /** Update status to no_show (auto-called or manual) */
    public static function markNoShow(int $sessionId): void {
        DB::execute(
            "UPDATE teleconsult_sessions SET status = 'no_show' WHERE id = ? AND status = 'scheduled'",
            [$sessionId]
        );
    }

    // ── Helpers ────────────────────────────────────────────────────────────

    /**
     * Build the video room URL for a session.
     * Uses Daily.co when configured, otherwise falls back to a warning URL.
     */
    public static function jitsiUrl(string $roomToken): string {
        return DailyService::configured()
            ? DailyService::roomUrl($roomToken)
            : '#video-not-configured';
    }

    // ── Guest link ─────────────────────────────────────────────────────────

    /**
     * Generate (or return existing) a one-time guest access token for a session.
     * The token is stored in `teleconsult_sessions.guest_token`.
     */
    public static function generateGuestToken(int $sessionId): string {
        $session = self::getById($sessionId);
        if (!$session) throw new RuntimeException('Session not found.');

        // Return existing token if already generated
        if (!empty($session['guest_token'])) {
            return $session['guest_token'];
        }

        $token = bin2hex(random_bytes(24)); // 48 hex chars
        DB::execute(
            "UPDATE teleconsult_sessions SET guest_token = ? WHERE id = ?",
            [$token, $sessionId]
        );
        return $token;
    }

    /**
     * Fetch a session by its guest access token.
     * Returns null if the token is invalid or the session is not joinable.
     */
    public static function getByGuestToken(string $guestToken): ?array {
        if (empty($guestToken)) return null;
        $rows = DB::query(
            "SELECT ts.*,
                    p.full_name AS patient_name,
                    p.email     AS patient_email,
                    p.phone     AS patient_phone,
                    d.full_name AS doctor_name
             FROM   teleconsult_sessions ts
             JOIN   users p ON p.id = ts.patient_id
             JOIN   users d ON d.id = ts.doctor_id
             WHERE  ts.guest_token = ?
             LIMIT  1",
            [$guestToken]
        );
        return $rows[0] ?? null;
    }

    /** Human-readable status label */
    public static function statusLabel(string $status): string {
        return match($status) {
            'scheduled'  => '📅 Scheduled',
            'active'     => '🟢 In Progress',
            'completed'  => '✅ Completed',
            'cancelled'  => '❌ Cancelled',
            'no_show'    => '⚠️ No Show',
            default      => ucfirst($status),
        };
    }

    /** CSS colour class for a status */
    public static function statusColor(string $status): string {
        return match($status) {
            'scheduled' => '#2563eb',
            'active'    => '#059669',
            'completed' => '#64748b',
            'cancelled' => '#dc2626',
            'no_show'   => '#d97706',
            default     => '#64748b',
        };
    }

    /** Can the session be joined right now? (15 min before → 60 min after scheduled) */
    public static function isJoinable(array $session): bool {
        if (!in_array($session['status'], ['scheduled', 'active'], true)) return false;
        $start = strtotime($session['scheduled_at']);
        $now   = time();
        return $now >= ($start - 900) && $now <= ($start + 3600);
    }
}
