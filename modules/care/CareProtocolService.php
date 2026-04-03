<?php
// modules/care/CareProtocolService.php

/**
 * CareProtocolService — Clinical Care Protocol Engine
 *
 * Manages protocol templates (admin), patient enrollments (staff),
 * automatic generation of tasks / notifications / visits / questionnaires,
 * and per-patient adaptation by practitioners.
 */
class CareProtocolService {

    // ── Condition registry (mirrors patients_edit.php) ─────────────────────
    public const CONDITIONS = [
        'chf'            => ['icon' => '💓', 'label' => 'Congestive Heart Failure'],
        'hypertension'   => ['icon' => '💢', 'label' => 'Hypertension'],
        'diabetes_t2'    => ['icon' => '🩸', 'label' => 'Type 2 Diabetes'],
        'copd'           => ['icon' => '🫁', 'label' => 'COPD'],
        'pneumonia'      => ['icon' => '🌡️', 'label' => 'Pneumonia'],
        'sepsis'         => ['icon' => '🦠', 'label' => 'Sepsis'],
        'uti'            => ['icon' => '🔬', 'label' => 'UTI'],
        'aki'            => ['icon' => '🫘', 'label' => 'AKI'],
        'encephalopathy' => ['icon' => '🧠', 'label' => 'Acute Encephalopathy'],
    ];

    public const STEP_TYPES = [
        'task'          => ['icon' => '📋', 'label' => 'Task'],
        'notification'  => ['icon' => '🔔', 'label' => 'Notification'],
        'visit'         => ['icon' => '📅', 'label' => 'Visit / Appointment'],
        'questionnaire' => ['icon' => '📝', 'label' => 'Questionnaire'],
    ];

    // ══════════════════════════════════════════════════════════════════════
    // TEMPLATE MANAGEMENT (admin)
    // ══════════════════════════════════════════════════════════════════════

    /** List all protocol templates, optionally filtered by condition key */
    public static function listTemplates(string $condition = '', bool $activeOnly = false): array {
        $where  = '1=1';
        $params = [];

        if ($condition) {
            $where   .= ' AND FIND_IN_SET(?, cp.conditions)';
            $params[] = $condition;
        }
        if ($activeOnly) {
            $where .= ' AND cp.is_active = 1';
        }

        return DB::query(
            "SELECT cp.*,
                    u.full_name AS created_by_name,
                    (SELECT COUNT(*) FROM care_protocol_steps s WHERE s.protocol_id = cp.id) AS step_count,
                    (SELECT COUNT(*) FROM care_enrollments e
                      WHERE e.protocol_id = cp.id AND e.status = 'active') AS active_enrollments,
                    0 AS already_enrolled
             FROM care_protocols cp
             LEFT JOIN users u ON u.id = cp.created_by
             WHERE {$where}
             ORDER BY cp.is_active DESC, cp.name",
            $params
        );
    }

    /** Fetch a single template */
    public static function getTemplate(int $id): ?array {
        return DB::queryOne(
            'SELECT cp.*, u.full_name AS created_by_name
             FROM care_protocols cp
             LEFT JOIN users u ON u.id = cp.created_by
             WHERE cp.id = ?',
            [$id]
        ) ?: null;
    }

    /** Create a new protocol template. Returns the new ID. */
    public static function createTemplate(array $data, int $createdBy): int {
        $id = (int) DB::insert(
            'INSERT INTO care_protocols
               (name, description, conditions, duration_days, is_active, created_by)
             VALUES (?,?,?,?,1,?)',
            [
                trim($data['name']),
                trim($data['description'] ?? '') ?: null,
                implode(',', array_filter((array)($data['conditions'] ?? []))),
                !empty($data['duration_days']) ? (int)$data['duration_days'] : null,
                $createdBy,
            ]
        );
        auditLog('care_protocol_create', 'care_protocols', $id);
        return $id;
    }

    /** Update template metadata */
    public static function updateTemplate(int $id, array $data): void {
        DB::execute(
            'UPDATE care_protocols
             SET name=?, description=?, conditions=?, duration_days=?, is_active=?, updated_at=NOW()
             WHERE id=?',
            [
                trim($data['name']),
                trim($data['description'] ?? '') ?: null,
                implode(',', array_filter((array)($data['conditions'] ?? []))),
                !empty($data['duration_days']) ? (int)$data['duration_days'] : null,
                isset($data['is_active']) ? (int)(bool)$data['is_active'] : 1,
                $id,
            ]
        );
        auditLog('care_protocol_update', 'care_protocols', $id);
    }

    /** Toggle active/inactive */
    public static function toggleTemplate(int $id): void {
        DB::execute('UPDATE care_protocols SET is_active = NOT is_active WHERE id = ?', [$id]);
    }

    /** Delete a template (only if no active enrollments) */
    public static function deleteTemplate(int $id): bool {
        $count = DB::queryOne(
            "SELECT COUNT(*) AS n FROM care_enrollments
             WHERE protocol_id=? AND status IN ('active','paused')",
            [$id]
        )['n'] ?? 0;
        if ($count > 0) return false;
        DB::execute('DELETE FROM care_protocols WHERE id=?', [$id]);
        auditLog('care_protocol_delete', 'care_protocols', $id);
        return true;
    }

    // ── Steps ──────────────────────────────────────────────────────────────

    /** Get all steps for a template, ordered by trigger_day then step_order */
    public static function getSteps(int $protocolId): array {
        return DB::query(
            'SELECT * FROM care_protocol_steps
             WHERE protocol_id = ?
             ORDER BY trigger_day ASC, step_order ASC',
            [$protocolId]
        );
    }

    /** Add a step to a template. Returns the new step ID. */
    public static function addStep(int $protocolId, array $data): int {
        // Auto-assign step_order = max + 1 for this trigger_day
        $maxOrder = DB::queryOne(
            'SELECT COALESCE(MAX(step_order),0) AS m FROM care_protocol_steps
             WHERE protocol_id=? AND trigger_day=?',
            [$protocolId, (int)$data['trigger_day']]
        )['m'] ?? 0;

        $channels = (array)($data['notif_channels'] ?? ['message']);

        return (int) DB::insert(
            'INSERT INTO care_protocol_steps
               (protocol_id, step_order, step_type, title, content,
                trigger_day, recurrence, recurrence_interval, recurrence_end_day,
                task_category, task_priority, task_assign_to,
                notif_channels, visit_type, visit_duration_min, questionnaire_id)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [
                $protocolId,
                (int)$maxOrder + 1,
                $data['step_type'],
                trim($data['title']),
                trim($data['content'] ?? '') ?: null,
                (int)($data['trigger_day'] ?? 0),
                $data['recurrence']          ?? 'none',
                (int)($data['recurrence_interval'] ?? 1),
                !empty($data['recurrence_end_day']) ? (int)$data['recurrence_end_day'] : null,
                $data['task_category']       ?? 'general',
                $data['task_priority']       ?? 'normal',
                $data['task_assign_to']      ?? 'patient',
                json_encode(array_values($channels)),
                $data['visit_type']          ?? 'in_person',
                (int)($data['visit_duration_min'] ?? 30),
                !empty($data['questionnaire_id']) ? (int)$data['questionnaire_id'] : null,
            ]
        );
    }

    /** Update a step */
    public static function updateStep(int $stepId, array $data): void {
        $channels = (array)($data['notif_channels'] ?? ['message']);
        DB::execute(
            'UPDATE care_protocol_steps
             SET step_type=?, title=?, content=?,
                 trigger_day=?, recurrence=?, recurrence_interval=?, recurrence_end_day=?,
                 task_category=?, task_priority=?, task_assign_to=?,
                 notif_channels=?, visit_type=?, visit_duration_min=?, questionnaire_id=?
             WHERE id=?',
            [
                $data['step_type'],
                trim($data['title']),
                trim($data['content'] ?? '') ?: null,
                (int)($data['trigger_day'] ?? 0),
                $data['recurrence']          ?? 'none',
                (int)($data['recurrence_interval'] ?? 1),
                !empty($data['recurrence_end_day']) ? (int)$data['recurrence_end_day'] : null,
                $data['task_category']       ?? 'general',
                $data['task_priority']       ?? 'normal',
                $data['task_assign_to']      ?? 'patient',
                json_encode(array_values($channels)),
                $data['visit_type']          ?? 'in_person',
                (int)($data['visit_duration_min'] ?? 30),
                !empty($data['questionnaire_id']) ? (int)$data['questionnaire_id'] : null,
                $stepId,
            ]
        );
    }

    /** Delete a step */
    public static function deleteStep(int $stepId): void {
        DB::execute('DELETE FROM care_protocol_steps WHERE id=?', [$stepId]);
    }

    // ══════════════════════════════════════════════════════════════════════
    // ENROLLMENT
    // ══════════════════════════════════════════════════════════════════════

    /**
     * Enroll a patient in a protocol.
     * Generates all planned items immediately, then calls processQueue()
     * to create the actual records for items due now.
     *
     * @return int  The new enrollment ID
     */
    public static function enroll(
        int     $patientId,
        int     $protocolId,
        int     $enrolledBy,
        string  $startDate = '',   // Y-m-d; defaults to today
        string  $notes     = ''
    ): int {
        if (!$startDate) $startDate = date('Y-m-d');

        $protocol = self::getTemplate($protocolId);
        if (!$protocol) throw new RuntimeException('Protocol not found');

        // Compute end_date
        $endDate = null;
        if (!empty($protocol['duration_days'])) {
            $end     = new DateTime($startDate);
            $end->modify('+' . (int)$protocol['duration_days'] . ' days');
            $endDate = $end->format('Y-m-d');
        }

        $id = (int) DB::insert(
            'INSERT INTO care_enrollments
               (patient_id, protocol_id, enrolled_by, start_date, end_date, status, notes)
             VALUES (?,?,?,?,?,\'active\',?)',
            [$patientId, $protocolId, $enrolledBy, $startDate, $endDate, $notes ?: null]
        );

        // Generate all planned items
        self::generateItems($id);

        // Immediately process anything due today
        self::processQueue();

        auditLog('care_enroll', 'care_enrollments', $id,
                 ['patient_id' => $patientId, 'protocol_id' => $protocolId]);

        return $id;
    }

    /** Fetch a single enrollment with protocol + patient names */
    public static function getEnrollment(int $id): ?array {
        return DB::queryOne(
            'SELECT ce.*,
                    cp.name AS protocol_name, cp.duration_days, cp.conditions AS protocol_conditions,
                    p.full_name AS patient_name, p.id AS patient_id,
                    u.full_name AS enrolled_by_name
             FROM care_enrollments ce
             JOIN care_protocols cp ON cp.id = ce.protocol_id
             JOIN users p  ON p.id  = ce.patient_id
             JOIN users u  ON u.id  = ce.enrolled_by
             WHERE ce.id = ?',
            [$id]
        ) ?: null;
    }

    /** All enrollments for a patient */
    public static function forPatient(int $patientId): array {
        return DB::query(
            "SELECT ce.*,
                    cp.name AS protocol_name, cp.conditions AS protocol_conditions,
                    u.full_name AS enrolled_by_name,
                    (SELECT COUNT(*) FROM care_enrollment_items i
                      WHERE i.enrollment_id=ce.id AND i.status='generated') AS items_done,
                    (SELECT COUNT(*) FROM care_enrollment_items i
                      WHERE i.enrollment_id=ce.id AND i.status NOT IN ('cancelled','skipped')) AS items_total
             FROM care_enrollments ce
             JOIN care_protocols cp ON cp.id = ce.protocol_id
             JOIN users u ON u.id = ce.enrolled_by
             WHERE ce.patient_id = ?
             ORDER BY ce.status='active' DESC, ce.start_date DESC",
            [$patientId]
        );
    }

    /** Suggest protocols that match a patient's conditions (returns matched only) */
    public static function suggest(int $patientId): array {
        $profile = DB::queryOne(
            'SELECT conditions FROM patient_profiles WHERE user_id = ?',
            [$patientId]
        );
        if (!$profile || empty($profile['conditions'])) return self::listTemplates('', true);

        $conds = array_filter(explode(',', $profile['conditions']));

        if (empty($conds)) return self::listTemplates('', true);

        $parts  = array_map(fn($c) => "FIND_IN_SET(?, cp.conditions)", $conds);
        $params = array_values($conds);

        return DB::query(
            "SELECT cp.*,
                    (SELECT COUNT(*) FROM care_protocol_steps s WHERE s.protocol_id=cp.id) AS step_count,
                    (SELECT COUNT(*) FROM care_enrollments e
                      WHERE e.protocol_id=cp.id AND e.patient_id=? AND e.status='active') AS already_enrolled
             FROM care_protocols cp
             WHERE cp.is_active=1 AND (" . implode(' OR ', $parts) . ")
             ORDER BY cp.name",
            array_merge([$patientId], $params)
        );
    }

    /**
     * Return ALL active protocols for a patient, each annotated with:
     *   match_count        — how many of the protocol's conditions appear in the patient's conditions
     *   matched_conditions — comma-separated matched condition keys
     *   already_enrolled   — 1 if patient is actively enrolled
     * Sorted: matched (desc match_count) first, then unmatched, alphabetically within groups.
     */
    public static function suggestAll(int $patientId): array {
        $profile = DB::queryOne(
            'SELECT conditions FROM patient_profiles WHERE user_id = ?',
            [$patientId]
        );
        $patientConds = $profile
            ? array_filter(array_map('trim', explode(',', $profile['conditions'] ?? '')))
            : [];

        $all = DB::query(
            "SELECT cp.*,
                    (SELECT COUNT(*) FROM care_protocol_steps s WHERE s.protocol_id=cp.id) AS step_count,
                    (SELECT COUNT(*) FROM care_enrollments e
                      WHERE e.protocol_id=cp.id AND e.patient_id=? AND e.status='active') AS already_enrolled
             FROM care_protocols cp
             WHERE cp.is_active=1
             ORDER BY cp.name",
            [$patientId]
        );

        foreach ($all as &$proto) {
            $protoConds = $proto['conditions']
                ? array_filter(array_map('trim', explode(',', $proto['conditions'])))
                : [];
            $matched = array_values(array_intersect($patientConds, $protoConds));
            $proto['match_count']        = count($matched);
            $proto['matched_conditions'] = implode(',', $matched);
            $proto['proto_conds_count']  = count($protoConds);
        }
        unset($proto);

        usort($all, function ($a, $b) {
            if ($a['match_count'] !== $b['match_count']) return $b['match_count'] - $a['match_count'];
            return strcmp($a['name'], $b['name']);
        });

        return $all;
    }

    /**
     * Return the patient conditions array for a given patient ID.
     */
    public static function patientConditions(int $patientId): array {
        $profile = DB::queryOne(
            'SELECT conditions FROM patient_profiles WHERE user_id = ?',
            [$patientId]
        );
        if (!$profile || empty($profile['conditions'])) return [];
        return array_values(array_filter(array_map('trim', explode(',', $profile['conditions']))));
    }

    // ── Enrollment lifecycle ───────────────────────────────────────────────

    public static function pauseEnrollment(int $id): void {
        DB::execute("UPDATE care_enrollments SET status='paused', paused_at=NOW() WHERE id=?", [$id]);
        auditLog('care_pause', 'care_enrollments', $id);
    }

    public static function resumeEnrollment(int $id): void {
        DB::execute("UPDATE care_enrollments SET status='active', paused_at=NULL WHERE id=?", [$id]);
        auditLog('care_resume', 'care_enrollments', $id);
    }

    public static function completeEnrollment(int $id): void {
        DB::execute("UPDATE care_enrollments SET status='completed', completed_at=NOW() WHERE id=?", [$id]);
        // Cancel remaining pending items
        DB::execute("UPDATE care_enrollment_items SET status='cancelled' WHERE enrollment_id=? AND status='pending'", [$id]);
        auditLog('care_complete', 'care_enrollments', $id);
    }

    public static function cancelEnrollment(int $id, int $by): void {
        DB::execute("UPDATE care_enrollments SET status='cancelled' WHERE id=?", [$id]);
        DB::execute("UPDATE care_enrollment_items SET status='cancelled' WHERE enrollment_id=? AND status='pending'", [$id]);
        auditLog('care_cancel', 'care_enrollments', $id, ['by' => $by]);
    }

    // ══════════════════════════════════════════════════════════════════════
    // ITEM GENERATION
    // ══════════════════════════════════════════════════════════════════════

    /** Maximum days ahead items are generated at any one time (rolling window). */
    const GENERATION_HORIZON_DAYS = 90;

    /** Days before protocol end to create a renewal reminder task for the clinician. */
    const RENEWAL_NOTICE_DAYS = 7;

    /**
     * Generate planned items for an enrollment within a rolling window.
     *
     * Items are generated from $from (default: enrollment start) up to the earliest of:
     *   - $upTo (if provided)
     *   - enrollment end_date (if set)
     *   - today + GENERATION_HORIZON_DAYS (3 months)
     *
     * Duplicate-safe: skips any (enrollment_id, step_id, scheduled_for) that already exists.
     *
     * @param DateTime|null $from  Start of window (exclusive of already-existing items).
     * @param DateTime|null $upTo  Upper bound override.
     * @return int Number of new items inserted.
     */
    public static function generateItems(int $enrollmentId, ?DateTime $from = null, ?DateTime $upTo = null): int {
        $enrollment = self::getEnrollment($enrollmentId);
        if (!$enrollment) return 0;

        $steps     = self::getSteps((int)$enrollment['protocol_id']);
        $startDate = new DateTime($enrollment['start_date']);
        $endDate   = $enrollment['end_date'] ? new DateTime($enrollment['end_date']) : null;

        // Rolling horizon: never generate more than GENERATION_HORIZON_DAYS ahead
        $horizon = (new DateTime('+' . self::GENERATION_HORIZON_DAYS . ' days'))->setTime(23, 59, 59);
        $effectiveUpTo = clone $horizon;
        if ($endDate && $endDate < $effectiveUpTo)   $effectiveUpTo = (clone $endDate)->setTime(23, 59, 59);
        if ($upTo    && $upTo    < $effectiveUpTo)   $effectiveUpTo = clone $upTo;

        $count = 0;

        foreach ($steps as $step) {
            $occurrences = self::stepOccurrences($step, $startDate, $endDate);

            foreach ($occurrences as $dt) {
                // Skip outside the generation window
                if ($from && $dt <= $from) continue;
                if ($dt > $effectiveUpTo)  continue;

                // Duplicate guard
                $exists = DB::queryOne(
                    'SELECT id FROM care_enrollment_items
                     WHERE enrollment_id=? AND step_id=? AND scheduled_for=?',
                    [$enrollmentId, (int)$step['id'], $dt->format('Y-m-d H:i:s')]
                );
                if ($exists) continue;

                DB::insert(
                    'INSERT INTO care_enrollment_items
                       (enrollment_id, step_id, item_type, title, scheduled_for, status)
                     VALUES (?,?,?,?,?,\'pending\')',
                    [
                        $enrollmentId,
                        (int)$step['id'],
                        $step['step_type'],
                        $step['title'],
                        $dt->format('Y-m-d H:i:s'),
                    ]
                );
                $count++;
            }
        }

        return $count;
    }

    /**
     * Extend the item queue for an active enrollment towards the rolling 90-day horizon.
     * Should be called periodically (via lazyProcess) to keep items materialising
     * without generating the entire schedule upfront.
     */
    public static function rollItems(int $enrollmentId): int {
        $enrollment = self::getEnrollment($enrollmentId);
        if (!$enrollment || $enrollment['status'] !== 'active') return 0;

        // Start from just after the last already-created item
        $maxRow = DB::queryOne(
            "SELECT MAX(scheduled_for) AS max_date
             FROM care_enrollment_items
             WHERE enrollment_id=? AND status NOT IN ('cancelled','skipped')",
            [$enrollmentId]
        );

        $from = ($maxRow && $maxRow['max_date'])
            ? new DateTime($maxRow['max_date'])
            : null; // generateItems will start from enrollment start_date

        return self::generateItems($enrollmentId, $from);
    }

    /**
     * Extend (renew) a protocol enrollment by adding days to its end_date.
     * If the enrollment was open-ended, sets end_date to today + additionalDays.
     * Triggers a rollItems() to generate items for the newly opened window.
     */
    public static function extendEnrollment(int $id, int $additionalDays, int $by): void {
        $enrollment = self::getEnrollment($id);
        if (!$enrollment) throw new RuntimeException('Enrollment not found');

        $currentEnd = $enrollment['end_date']
            ? new DateTime($enrollment['end_date'])
            : new DateTime();
        $newEnd = (clone $currentEnd)->modify("+{$additionalDays} days");

        DB::execute(
            'UPDATE care_enrollments SET end_date=?, updated_at=NOW() WHERE id=?',
            [$newEnd->format('Y-m-d'), $id]
        );

        auditLog('care_extend', 'care_enrollments', $id, [
            'additional_days' => $additionalDays,
            'new_end'         => $newEnd->format('Y-m-d'),
            'by'              => $by,
        ]);

        // Generate newly opened items
        self::rollItems($id);
    }

    /**
     * For active enrollments expiring within RENEWAL_NOTICE_DAYS, create a
     * clinician task prompting renewal. Idempotent: won't create a duplicate
     * task if one already exists for this enrollment within the last 14 days.
     */
    public static function processRenewalReminders(): int {
        $expiring = DB::query(
            "SELECT ce.id, ce.patient_id, ce.enrolled_by, ce.end_date,
                    cp.name AS protocol_name,
                    pp.assigned_doctor,
                    u.full_name AS patient_name
             FROM care_enrollments ce
             JOIN care_protocols cp ON cp.id = ce.protocol_id
             JOIN patient_profiles pp ON pp.user_id = ce.patient_id
             JOIN users u ON u.id = ce.patient_id
             WHERE ce.status = 'active'
               AND ce.end_date IS NOT NULL
               AND ce.end_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL ? DAY)
               AND NOT EXISTS (
                   SELECT 1 FROM tasks t
                   WHERE t.patient_id = ce.patient_id
                     AND t.title = CONCAT('⚠️ Protocol expiring: ', cp.name)
                     AND t.status NOT IN ('cancelled')
                     AND t.created_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)
               )",
            [self::RENEWAL_NOTICE_DAYS]
        );

        $created = 0;
        foreach ($expiring as $enr) {
            $doctorId = (int)($enr['assigned_doctor'] ?? $enr['enrolled_by']);
            $daysLeft = (int)((new DateTime($enr['end_date']))->diff(new DateTime())->days);

            TaskService::create([
                'title'       => '⚠️ Protocol expiring: ' . $enr['protocol_name'],
                'description' => "The care protocol \"{$enr['protocol_name']}\" for {$enr['patient_name']} ends on {$enr['end_date']} ({$daysLeft} day(s)). Please review and renew or close the enrollment.",
                'category'    => 'follow_up',
                'assigned_to' => $doctorId,
                'assigned_by' => (int)$enr['enrolled_by'],
                'patient_id'  => (int)$enr['patient_id'],
                'due_at'      => $enr['end_date'] . ' 08:00:00',
                'priority'    => 'high',
            ]);
            $created++;
        }

        return $created;
    }

    /**
     * Calculate all occurrence datetimes for a step given its recurrence rules.
     *
     * @return DateTime[]
     */
    private static function stepOccurrences(array $step, DateTime $startDate, ?DateTime $endDate): array {
        $triggerDate = (clone $startDate)->modify("+{$step['trigger_day']} days");
        $triggerDate->setTime(8, 0, 0); // default 08:00 for all items

        $occurrences = [$triggerDate];

        if ($step['recurrence'] === 'none') return $occurrences;

        // Compute hard stop
        $stopDate = null;
        if (!empty($step['recurrence_end_day'])) {
            $stopDate = (clone $startDate)->modify('+' . (int)$step['recurrence_end_day'] . ' days');
            $stopDate->setTime(23, 59, 59);
        } elseif ($endDate) {
            $stopDate = (clone $endDate)->setTime(23, 59, 59);
        }

        // Unroll recurrence (cap at 365 occurrences for safety)
        $current = clone $triggerDate;
        $n       = 0;
        $maxIter = 365;

        while ($n < $maxIter) {
            $n++;
            $interval = match($step['recurrence']) {
                'daily'   => '+' . (int)$step['recurrence_interval'] . ' day',
                'weekly'  => '+' . (int)$step['recurrence_interval'] . ' week',
                'monthly' => '+' . (int)$step['recurrence_interval'] . ' month',
                default   => null,
            };
            if (!$interval) break;

            $current = (clone $current)->modify($interval);

            if ($stopDate && $current > $stopDate) break;

            $occurrences[] = clone $current;
        }

        return $occurrences;
    }

    /**
     * Lazy queue processor: create actual records for items due within next 24h.
     * Called from bootstrap on every page load (throttled).
     */
    public static function processQueue(): int {
        // Find pending items in active enrollments due within 24 hours
        $items = DB::query(
            "SELECT i.*, ce.patient_id, ce.enrolled_by, ce.protocol_id, ce.start_date, ce.end_date,
                    s.content, s.task_category, s.task_priority, s.task_assign_to,
                    s.notif_channels, s.visit_type, s.visit_duration_min, s.questionnaire_id,
                    s.recurrence, s.recurrence_interval, s.recurrence_end_day,
                    pp.full_name AS patient_name
             FROM care_enrollment_items i
             JOIN care_enrollments ce ON ce.id = i.enrollment_id
             JOIN users pp ON pp.id = ce.patient_id
             LEFT JOIN care_protocol_steps s ON s.id = i.step_id
             WHERE i.status = 'pending'
               AND ce.status = 'active'
               AND i.scheduled_for <= DATE_ADD(NOW(), INTERVAL 24 HOUR)
             LIMIT 50",
            []
        );

        $generated = 0;
        foreach ($items as $item) {
            try {
                // For custom items (no step), restore type-specific fields from custom_data
                if (empty($item['step_id']) && !empty($item['custom_data'])) {
                    $cd = json_decode($item['custom_data'], true) ?? [];
                    foreach ($cd as $key => $val) {
                        // notif_channels must be a JSON string for materializeItem
                        if ($key === 'notif_channels' && is_array($val)) {
                            $item['notif_channels'] = json_encode(array_values($val));
                        } else {
                            // Only fill gaps — don't overwrite step-sourced values
                            if (!array_key_exists($key, $item) || $item[$key] === null) {
                                $item[$key] = $val;
                            }
                        }
                    }
                }

                $itemId = self::materializeItem($item);
                DB::execute(
                    "UPDATE care_enrollment_items
                     SET status='generated', generated_at=NOW(), item_id=?
                     WHERE id=?",
                    [$itemId, $item['id']]
                );
                $generated++;
            } catch (Throwable $e) {
                error_log('[CareProtocolService] Item generation error: ' . $e->getMessage());
            }
        }

        return $generated;
    }

    /**
     * Create the actual task / notification / appointment / questionnaire record.
     * Returns the ID of the created record.
     */
    private static function materializeItem(array $item): int {
        // Resolve the doctor assigned to this patient
        $doctorId = (int)(DB::queryOne(
            'SELECT assigned_doctor FROM patient_profiles WHERE user_id=?',
            [(int)$item['patient_id']]
        )['assigned_doctor'] ?? $item['enrolled_by']);

        // Resolve task assignee based on task_assign_to role
        $assigneeId = match($item['task_assign_to'] ?? 'patient') {
            'patient' => (int)$item['patient_id'],
            'doctor'  => $doctorId,
            'nurse', 'ma' => (int)$item['enrolled_by'],
            default   => (int)$item['patient_id'],
        };

        return match($item['item_type']) {

            'task' => TaskService::create([
                'title'       => $item['title'],
                'description' => $item['content'] ?? null,
                'category'    => $item['task_category'] ?? 'general',
                'assigned_to' => $assigneeId,
                'assigned_by' => (int)$item['enrolled_by'],
                'patient_id'  => (int)$item['patient_id'],
                'due_at'      => $item['scheduled_for'],
                'priority'    => $item['task_priority'] ?? 'normal',
            ]),

            'notification' => (function() use ($item, $doctorId) {
                $channels = json_decode($item['notif_channels'] ?? '["message"]', true) ?? ['message'];
                $endDate  = null;
                if (!empty($item['recurrence_end_day'])) {
                    $endDate = (new DateTime($item['scheduled_for']))
                        ->modify('+' . (int)$item['recurrence_end_day'] . ' days')
                        ->format('Y-m-d');
                } elseif ($item['end_date']) {
                    $endDate = $item['end_date'];
                }
                return NotificationScheduleService::schedule([
                    'title'               => $item['title'],
                    'message'             => $item['content'] ?? $item['title'],
                    'recipient_id'        => (int)$item['patient_id'],
                    'patient_id'          => (int)$item['patient_id'],
                    'created_by'          => (int)$item['enrolled_by'],
                    'channels'            => $channels,
                    'scheduled_at'        => $item['scheduled_for'],
                    'recurrence'          => 'none',  // Protocol recurrence is unrolled into separate items
                    'recurrence_interval' => 1,
                    'recurrence_unit'     => 'day',
                    'recurrence_end'      => $endDate,
                ]);
            })(),

            'visit' => AppointmentService::create([
                'patient_id'   => (int)$item['patient_id'],
                'doctor_id'    => $doctorId,
                'title'        => $item['title'],
                'description'  => $item['content'] ?? null,
                'type'         => $item['visit_type'] ?? 'in_person',
                'status'       => 'pending',
                'scheduled_at' => $item['scheduled_for'],
                'duration_min' => (int)($item['visit_duration_min'] ?? 30),
            ]),

            'questionnaire' => (function() use ($item) {
                if (empty($item['questionnaire_id'])) return 0;
                QuestionnaireService::assignProtocol(
                    (int)$item['patient_id'],
                    (int)$item['questionnaire_id'],
                    (int)$item['enrolled_by'],
                    date('Y-m-d', strtotime($item['scheduled_for'])),
                    $item['end_date'] ?: null
                );
                return (int)$item['questionnaire_id'];
            })(),

            default => throw new RuntimeException("Unknown item type: {$item['item_type']}"),
        };
    }

    /**
     * Lazy dispatcher — at most once per minute.
     * 1. Materialises items due within 24h (processQueue)
     * 2. Rolls the 90-day item window forward for all active enrollments
     * 3. Creates renewal reminder tasks for expiring enrollments
     */
    public static function lazyProcess(): void {
        $lockFile = __DIR__ . '/../../storage/care_process.lock';
        $now      = time();
        if (is_readable($lockFile) && ($now - (int)file_get_contents($lockFile)) < 60) return;
        $dir = dirname($lockFile);
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        @file_put_contents($lockFile, $now);
        try {
            self::processQueue();

            // Roll 90-day horizon forward for every active enrollment
            $active = DB::query("SELECT id FROM care_enrollments WHERE status='active'", []);
            foreach ($active as $row) {
                self::rollItems((int)$row['id']);
            }

            // Create renewal reminders
            self::processRenewalReminders();
        } catch (Throwable $e) {
            error_log('[CareProtocolService] lazyProcess error: ' . $e->getMessage());
        }
    }

    // ══════════════════════════════════════════════════════════════════════
    // PER-PATIENT ADAPTATION (practitioner)
    // ══════════════════════════════════════════════════════════════════════

    /** Get all items for an enrollment, ordered by scheduled date. */
    public static function getItems(int $enrollmentId, string $status = 'all'): array {
        $where = $status !== 'all' ? 'AND i.status=?' : '';
        $rows  = DB::query(
            "SELECT i.*,
                    s.task_priority, s.task_category, s.visit_type,
                    s.notif_channels, s.recurrence
             FROM care_enrollment_items i
             LEFT JOIN care_protocol_steps s ON s.id = i.step_id
             WHERE i.enrollment_id=? {$where}
             ORDER BY i.scheduled_for ASC",
            $status !== 'all' ? [$enrollmentId, $status] : [$enrollmentId]
        );

        // For custom items, surface custom_data fields so the UI can display them
        foreach ($rows as &$row) {
            if (empty($row['step_id']) && !empty($row['custom_data'])) {
                $cd = json_decode($row['custom_data'], true) ?? [];
                // Fill display fields from custom_data when the step JOIN returned NULL
                foreach (['task_priority','task_category','task_assign_to','visit_type',
                          'visit_duration_min','notif_channels','questionnaire_id'] as $f) {
                    if (($row[$f] ?? null) === null && isset($cd[$f])) {
                        $row[$f] = is_array($cd[$f]) ? json_encode($cd[$f]) : $cd[$f];
                    }
                }
                $row['custom_content'] = $cd['content'] ?? null;
            }
        }
        unset($row);

        return $rows;
    }

    /**
     * Practitioner adds a one-off item to a patient's enrollment.
     * Type-specific settings (priority, channels, visit type…) are stored in
     * custom_data so they survive when processQueue() materialises the item later.
     */
    public static function addCustomItem(int $enrollmentId, array $data, int $addedBy): int {
        $enrollment = self::getEnrollment($enrollmentId);
        if (!$enrollment) throw new RuntimeException('Enrollment not found');

        // Gather type-specific metadata to persist
        $channels = isset($data['notif_channels']) ? array_values((array)$data['notif_channels']) : ['message'];
        $customData = [
            'content'            => trim($data['content'] ?? '') ?: null,
            'task_category'      => $data['task_category']      ?? 'general',
            'task_priority'      => $data['task_priority']      ?? 'normal',
            'task_assign_to'     => $data['task_assign_to']     ?? 'patient',
            'notif_channels'     => $channels,
            'visit_type'         => $data['visit_type']         ?? 'in_person',
            'visit_duration_min' => (int)($data['visit_duration_min'] ?? 30),
            'questionnaire_id'   => !empty($data['questionnaire_id']) ? (int)$data['questionnaire_id'] : null,
        ];

        $id = (int) DB::insert(
            "INSERT INTO care_enrollment_items
               (enrollment_id, step_id, item_type, title, scheduled_for, status, custom_data)
             VALUES (?,NULL,?,?,?,'pending',?)",
            [
                $enrollmentId,
                $data['item_type'],
                trim($data['title']),
                date('Y-m-d H:i:s', strtotime($data['scheduled_for'])),
                json_encode($customData),
            ]
        );

        // Materialize immediately if due within 24 h
        if (strtotime($data['scheduled_for']) <= time() + 86400) {
            $row = DB::queryOne('SELECT * FROM care_enrollment_items WHERE id=?', [$id]);
            $fullItem = array_merge(
                $enrollment,
                $customData,
                $row,
                [
                    'enrolled_by'    => $addedBy,
                    'notif_channels' => json_encode($channels),
                ]
            );
            $itemId = self::materializeItem($fullItem);
            DB::execute(
                "UPDATE care_enrollment_items SET status='generated', generated_at=NOW(), item_id=? WHERE id=?",
                [$itemId, $id]
            );
        }

        auditLog('care_item_add', 'care_enrollment_items', $id, ['enrollment_id' => $enrollmentId]);
        return $id;
    }

    /** Skip a planned item */
    public static function skipItem(int $itemId, int $by, string $reason = ''): void {
        DB::execute(
            "UPDATE care_enrollment_items
             SET status='skipped', overridden_by=?, override_notes=?
             WHERE id=? AND status='pending'",
            [$by, $reason ?: null, $itemId]
        );
        auditLog('care_item_skip', 'care_enrollment_items', $itemId);
    }

    /** Reschedule a planned item to a new date */
    public static function rescheduleItem(int $itemId, string $newDate, int $by, string $note = ''): void {
        DB::execute(
            'UPDATE care_enrollment_items
             SET scheduled_for=?, overridden_by=?, override_notes=?
             WHERE id=? AND status=\'pending\'',
            [date('Y-m-d H:i:s', strtotime($newDate)), $by, $note ?: null, $itemId]
        );
        auditLog('care_item_reschedule', 'care_enrollment_items', $itemId, ['new_date' => $newDate]);
    }

    // ══════════════════════════════════════════════════════════════════════
    // DISPLAY HELPERS
    // ══════════════════════════════════════════════════════════════════════

    public static function stepTypeIcon(string $type): string {
        return self::STEP_TYPES[$type]['icon'] ?? '❓';
    }

    public static function statusColor(string $s): string {
        return match($s) {
            'active'    => '#059669',
            'paused'    => '#d97706',
            'completed' => '#6b7280',
            'cancelled' => '#dc2626',
            default     => '#6b7280',
        };
    }

    public static function itemStatusColor(string $s): string {
        return match($s) {
            'pending'   => '#6b7280',
            'generated' => '#059669',
            'skipped'   => '#d97706',
            'cancelled' => '#dc2626',
            default     => '#6b7280',
        };
    }

    public static function conditionLabels(string $conditions): string {
        $parts = [];
        foreach (explode(',', $conditions) as $c) {
            $c = trim($c);
            if (isset(self::CONDITIONS[$c])) {
                $parts[] = self::CONDITIONS[$c]['icon'] . ' ' . self::CONDITIONS[$c]['label'];
            }
        }
        return implode(', ', $parts) ?: '—';
    }

    public static function recurrenceLabel(array $step): string {
        if ($step['recurrence'] === 'none') return 'Once';
        $n = (int)($step['recurrence_interval'] ?? 1);
        return match($step['recurrence']) {
            'daily'   => 'Every ' . ($n === 1 ? 'day' : "{$n} days"),
            'weekly'  => 'Every ' . ($n === 1 ? 'week' : "{$n} weeks"),
            'monthly' => 'Every ' . ($n === 1 ? 'month' : "{$n} months"),
            default   => ucfirst($step['recurrence']),
        };
    }

    /** Progress percentage for an enrollment */
    public static function progressPct(int $enrollmentId): int {
        $row = DB::queryOne(
            "SELECT
               SUM(status IN ('generated','skipped')) AS done,
               SUM(status NOT IN ('cancelled')) AS total
             FROM care_enrollment_items
             WHERE enrollment_id=?",
            [$enrollmentId]
        );
        $total = (int)($row['total'] ?? 0);
        $done  = (int)($row['done']  ?? 0);
        return $total > 0 ? (int)round($done / $total * 100) : 0;
    }
}
