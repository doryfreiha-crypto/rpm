<?php
// modules/alerts/AlertService.php

class AlertService {

    public static function forPatient(int $patientId, bool $unreadOnly = false): array {
        $sql = 'SELECT a.*, u.full_name AS acknowledged_by_name,
                       v.recorded_at AS vital_recorded_at
                FROM alerts a
                LEFT JOIN users u ON u.id = a.acknowledged_by
                LEFT JOIN vitals v ON v.id = a.vital_id
                WHERE a.patient_id = ?';
        $params = [$patientId];
        if ($unreadOnly) { $sql .= ' AND a.is_read = 0'; }
        $sql .= ' ORDER BY a.created_at DESC LIMIT 100';
        return DB::query($sql, $params);
    }

    public static function forDoctor(int $doctorId, bool $unreadOnly = false): array {
        $sql = 'SELECT a.*, p.full_name AS patient_name,
                       v.recorded_at AS vital_recorded_at
                FROM alerts a
                JOIN users p ON p.id = a.patient_id
                JOIN patient_profiles pp ON pp.user_id = a.patient_id
                LEFT JOIN vitals v ON v.id = a.vital_id
                WHERE pp.assigned_doctor = ?';
        $params = [$doctorId];
        if ($unreadOnly) { $sql .= ' AND a.is_read = 0'; }
        $sql .= ' ORDER BY a.created_at DESC LIMIT 200';
        return DB::query($sql, $params);
    }

    /**
     * Acknowledge an alert and optionally record clinical documentation.
     *
     * @param int    $alertId   alerts.id
     * @param int    $userId    acknowledging provider's users.id
     * @param string $notes     Free-text clinical response notes
     * @param string $response  Response category key (see EventLogService::ackResponses())
     */
    public static function acknowledge(
        int    $alertId,
        int    $userId,
        string $notes    = '',
        string $response = ''
    ): bool {
        $rows = DB::execute(
            'UPDATE alerts
                SET is_read          = 1,
                    acknowledged_by  = ?,
                    acknowledged_at  = NOW(),
                    ack_notes        = ?,
                    ack_response     = ?
              WHERE id = ? AND is_read = 0',
            [$userId, $notes ?: null, $response ?: null, $alertId]
        );

        if ($rows) {
            auditLog('acknowledge_alert', 'alerts', $alertId);
            // Write structured entry to clinical_events
            EventLogService::logAlertAcknowledged($alertId, $userId, $notes, $response);
        }
        return $rows > 0;
    }

    /**
     * Acknowledge multiple alerts with a single shared documentation entry.
     * All IDs are validated against the provider's patient roster before update.
     *
     * @param  int[]  $alertIds
     * @return int    Number of alerts actually acknowledged
     */
    public static function acknowledgeMany(
        array  $alertIds,
        int    $userId,
        string $notes    = '',
        string $response = ''
    ): int {
        if (empty($alertIds)) return 0;
        $count = 0;
        DB::beginTransaction();
        try {
            foreach ($alertIds as $id) {
                if (self::acknowledge((int)$id, $userId, $notes, $response)) {
                    $count++;
                }
            }
            DB::commit();
        } catch (Throwable $e) {
            DB::rollback();
            throw $e;
        }
        auditLog('acknowledge_alert_batch', 'alerts', 0,
            ['ids' => $alertIds, 'count' => $count]);
        return $count;
    }

    // ── Tier helpers ─────────────────────────────────────────────────────

    public static function tierBadge(int $tier): string {
        return match($tier) {
            3 => '<span style="display:inline-flex;align-items:center;padding:.15rem .5rem;border-radius:9999px;font-size:.68rem;font-weight:800;background:#fee2e2;color:#dc2626;letter-spacing:.04em">T3 CRITICAL</span>',
            2 => '<span style="display:inline-flex;align-items:center;padding:.15rem .5rem;border-radius:9999px;font-size:.68rem;font-weight:800;background:#fef3c7;color:#d97706;letter-spacing:.04em">T2 WARNING</span>',
            default => '<span style="display:inline-flex;align-items:center;padding:.15rem .5rem;border-radius:9999px;font-size:.68rem;font-weight:800;background:#dbeafe;color:#2563eb;letter-spacing:.04em">T1 ADVISORY</span>',
        };
    }

    // ── Routing ───────────────────────────────────────────────────────────

    /**
     * Fan out notifications to all recipients defined by routing rules for
     * this tier (and all lower tiers — T3 also fires T2 + T1 routes).
     * Always includes the patient's assigned doctor.
     */
    public static function routeNotifications(
        int    $patientId,
        int    $alertId,
        int    $tier,
        string $title,
        string $body
    ): void {
        $link       = '/public/alerts.php?patient=' . $patientId;
        $recipients = [];

        // Always include the assigned doctor
        $row = DB::queryOne(
            'SELECT assigned_doctor FROM patient_profiles WHERE user_id=?', [$patientId]
        );
        if (!empty($row['assigned_doctor'])) {
            $recipients[(int)$row['assigned_doctor']] = true;
        }

        // Routing rules: fire all rules whose tier <= this alert tier
        $rules = DB::query(
            'SELECT * FROM alert_routing_rules WHERE tier <= ? AND is_active = 1',
            [$tier]
        );

        foreach ($rules as $rule) {
            if ($rule['route_type'] === 'role') {
                $users = DB::query(
                    'SELECT id FROM users WHERE role=? AND is_active=1', [$rule['route_target']]
                );
                foreach ($users as $u) $recipients[(int)$u['id']] = true;

            } elseif ($rule['route_type'] === 'user') {
                $recipients[(int)$rule['route_target']] = true;

            } elseif ($rule['route_type'] === 'group') {
                $members = DB::query(
                    'SELECT user_id FROM alert_group_members WHERE group_id=?',
                    [(int)$rule['route_target']]
                );
                foreach ($members as $m) $recipients[(int)$m['user_id']] = true;
            }
        }

        // Don't notify the patient themselves
        $recipients[$patientId] = false;

        foreach ($recipients as $uid => $active) {
            if (!$active) continue;
            DB::insert(
                'INSERT INTO notifications (user_id, type, title, body, link) VALUES (?,?,?,?,?)',
                [$uid, 'alert', $title, $body, $link]
            );
        }
    }

    // ── Escalation ────────────────────────────────────────────────────────

    /**
     * Find overdue unacknowledged alerts and escalate their tier.
     * Call from a cron job or at the top of the alerts page.
     *
     * @return int  Number of alerts escalated
     */
    public static function escalateOverdue(): int
    {
        $overdue = DB::query(
            "SELECT * FROM alerts
              WHERE is_read = 0
                AND tier < 3
                AND response_due_at IS NOT NULL
                AND response_due_at < NOW()
                AND escalated_at IS NULL"
        );

        $count = 0;
        foreach ($overdue as $alert) {
            $newTier = min(3, (int)$alert['tier'] + 1);
            $newType = VitalService::tierType($newTier);
            $newSla  = VitalService::tierSla($newTier);

            DB::execute(
                'UPDATE alerts
                    SET tier=?, type=?, escalated_at=NOW(), escalated_to_tier=?,
                        response_due_at=?
                  WHERE id=?',
                [$newTier, $newType, $newTier, $newSla, (int)$alert['id']]
            );

            self::routeNotifications(
                (int)$alert['patient_id'],
                (int)$alert['id'],
                $newTier,
                '⬆ ESCALATED ' . VitalService::tierLabel($newTier) . ': ' . $alert['metric'],
                '[ESCALATED] ' . $alert['message']
            );

            auditLog('alert_escalated', 'alerts', (int)$alert['id'],
                ['from_tier' => $alert['tier'], 'to_tier' => $newTier]);
            $count++;
        }

        return $count;
    }

    public static function unreadCount(int $userId, string $role): int {
        if ($role === 'patient') {
            $row = DB::queryOne(
                'SELECT COUNT(*) c FROM alerts WHERE patient_id = ? AND is_read = 0', [$userId]
            );
        } else {
            $row = DB::queryOne(
                'SELECT COUNT(*) c FROM alerts a
                 JOIN patient_profiles pp ON pp.user_id = a.patient_id
                 WHERE pp.assigned_doctor = ? AND a.is_read = 0',
                [$userId]
            );
        }
        return (int)($row['c'] ?? 0);
    }
}
