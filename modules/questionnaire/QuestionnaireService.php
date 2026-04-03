<?php
// modules/questionnaire/QuestionnaireService.php

class QuestionnaireService
{
    // ── Protocol helpers ──────────────────────────────────────────────────

    /** All published, active protocols */
    public static function allProtocols(): array {
        return DB::query(
            'SELECT p.*,
                    (SELECT COUNT(*) FROM questionnaire_questions q
                      WHERE q.protocol_id=p.id AND q.is_active=1) AS question_count,
                    (SELECT COUNT(*) FROM patient_protocols pp
                      WHERE pp.protocol_id=p.id AND pp.is_active=1) AS assignment_count
               FROM questionnaire_protocols p
              ORDER BY p.cond_key, p.name'
        );
    }

    public static function getProtocol(int $id): ?array {
        return DB::queryOne('SELECT * FROM questionnaire_protocols WHERE id=?', [$id]) ?: null;
    }

    /** Full protocol structure: protocol + sections + questions + options */
    public static function getProtocolFull(int $protocolId): array {
        $protocol  = self::getProtocol($protocolId);
        if (!$protocol) return [];

        $questions = DB::query(
            'SELECT * FROM questionnaire_questions
              WHERE protocol_id=? AND is_active=1
              ORDER BY section, sort_order',
            [$protocolId]
        );

        // Group by section
        $sections = [];
        foreach ($questions as $q) {
            if (!isset($sections[$q['section']])) $sections[$q['section']] = [];

            // Load options for checkbox/select types
            if (in_array($q['input_type'], ['checkbox', 'select'], true)) {
                $q['options'] = DB::query(
                    'SELECT * FROM questionnaire_question_options
                      WHERE question_id=? ORDER BY sort_order',
                    [(int)$q['id']]
                );
            } else {
                $q['options'] = [];
            }
            // Attach vital comparisons
            $q['vital_comparisons'] = self::getVitalComparisons((int)$q['id']);
            $sections[$q['section']][] = $q;
        }

        $protocol['sections'] = $sections;
        return $protocol;
    }

    // ── Patient schedule helpers ──────────────────────────────────────────

    /** Protocols currently due for a patient */
    public static function getDueForPatient(int $patientId): array {
        return DB::query(
            'SELECT pp.*, qp.name, qp.cond_key, qp.frequency, qp.description
               FROM patient_protocols pp
               JOIN questionnaire_protocols qp ON qp.id = pp.protocol_id
              WHERE pp.patient_id = ?
                AND pp.is_active = 1
                AND qp.is_active = 1
                AND qp.status    = "published"
                AND (pp.next_due_at IS NULL OR pp.next_due_at <= NOW())
                AND (pp.end_date   IS NULL OR pp.end_date >= CURDATE())',
            [$patientId]
        );
    }

    /** All assigned protocols for a patient (active or not) */
    public static function getPatientProtocols(int $patientId): array {
        return DB::query(
            'SELECT pp.*, qp.name, qp.cond_key, qp.frequency,
                    u.full_name AS assigned_by_name,
                    (SELECT COUNT(*) FROM questionnaire_submissions s
                      WHERE s.patient_id=pp.patient_id AND s.protocol_id=pp.protocol_id) AS submission_count,
                    (SELECT MAX(s.submitted_at) FROM questionnaire_submissions s
                      WHERE s.patient_id=pp.patient_id AND s.protocol_id=pp.protocol_id) AS last_submitted_at
               FROM patient_protocols pp
               JOIN questionnaire_protocols qp ON qp.id = pp.protocol_id
               LEFT JOIN users u ON u.id = pp.assigned_by
              WHERE pp.patient_id = ?
              ORDER BY pp.is_active DESC, qp.name',
            [$patientId]
        );
    }

    public static function assignProtocol(
        int    $patientId,
        int    $protocolId,
        int    $assignedBy,
        string $startDate  = '',
        ?string $endDate   = null,
        string $notes      = ''
    ): bool {
        if (!$startDate) $startDate = date('Y-m-d');
        $nextDue = $startDate . ' 08:00:00';
        try {
            DB::execute(
                'INSERT INTO patient_protocols
                   (patient_id, protocol_id, assigned_by, start_date, end_date, next_due_at, notes)
                 VALUES (?,?,?,?,?,?,?)
                 ON DUPLICATE KEY UPDATE
                   is_active=1, start_date=VALUES(start_date), end_date=VALUES(end_date),
                   next_due_at=VALUES(next_due_at), assigned_by=VALUES(assigned_by), notes=VALUES(notes)',
                [$patientId, $protocolId, $assignedBy,
                 $startDate, $endDate, $nextDue, $notes ?: null]
            );
            auditLog('assign_protocol', 'patient_protocols', $patientId,
                ['protocol_id' => $protocolId, 'by' => $assignedBy]);
            return true;
        } catch (Throwable $e) {
            error_log('QuestionnaireService::assignProtocol: ' . $e->getMessage());
            return false;
        }
    }

    public static function deactivateProtocol(int $patientId, int $protocolId): void {
        DB::execute(
            'UPDATE patient_protocols SET is_active=0
              WHERE patient_id=? AND protocol_id=?',
            [$patientId, $protocolId]
        );
        auditLog('deactivate_patient_protocol', 'patient_protocols', $patientId,
            ['protocol_id' => $protocolId]);
    }

    // ── Submission ────────────────────────────────────────────────────────

    /**
     * Save answers for a completed questionnaire session.
     * Evaluates auto-flags, creates clinical alerts, advances schedule.
     *
     * @param  array $answers  [question_id => answer_value_string]
     * @return int   submission ID
     */
    public static function submit(
        int    $patientId,
        int    $protocolId,
        array  $answers,
        int    $submittedBy,
        string $notes = ''
    ): int {
        // Load all questions for flag evaluation
        $questions = DB::query(
            'SELECT q.*, GROUP_CONCAT(
                       CONCAT(o.option_value,":",o.auto_flag,":",o.flag_priority)
                       ORDER BY o.sort_order SEPARATOR "|"
                     ) AS opts_raw
               FROM questionnaire_questions q
               LEFT JOIN questionnaire_question_options o ON o.question_id = q.id
              WHERE q.protocol_id = ?
              GROUP BY q.id',
            [$protocolId]
        );
        $qMap = array_column($questions, null, 'id');

        // Load all vital comparisons for this protocol, keyed by question_id
        $vcRows = DB::query(
            'SELECT v.* FROM questionnaire_question_vitals v
               JOIN questionnaire_questions q ON q.id = v.question_id
              WHERE q.protocol_id = ?
              ORDER BY v.question_id, v.sort_order',
            [$protocolId]
        );
        $vcMap = [];
        foreach ($vcRows as $vcRow) {
            $vcMap[(int)$vcRow['question_id']][] = $vcRow;
        }

        DB::beginTransaction();
        try {
            $submissionId = (int) DB::insert(
                'INSERT INTO questionnaire_submissions
                   (patient_id, protocol_id, submitted_by, ip_address, notes)
                 VALUES (?,?,?,?,?)',
                [$patientId, $protocolId, $submittedBy, clientIp(), $notes ?: null]
            );

            $flagCount  = 0;
            $maxPriority = 'advisory';   // track worst flag for summary alert

            foreach ($answers as $qId => $rawValue) {
                $q      = $qMap[(int)$qId] ?? null;
                $value  = is_array($rawValue)
                            ? implode(',', array_filter(array_map('trim', $rawValue)))
                            : trim((string)$rawValue);

                $flagged = 0;
                if ($q) {
                    // Standard threshold flag
                    $flagResult = self::evaluateFlag($q, $value);
                    if ($flagResult['flagged']) {
                        $flagged = 1;
                        $flagCount++;
                        $maxPriority = self::higherPriority($maxPriority, $flagResult['priority']);
                        self::createAlert($patientId, $q, $value, $flagResult, $submissionId);
                    }

                    // Vital-comparison flags — one alert per triggered comparison
                    foreach ($vcMap[(int)$qId] ?? [] as $vc) {
                        $vcResult = self::runVitalComparison($patientId, $value, $vc);
                        if ($vcResult !== null) {
                            $flagged = 1;
                            $flagCount++;
                            $maxPriority = self::higherPriority($maxPriority, $vcResult['priority']);
                            self::createAlert($patientId, $q, $value, $vcResult, $submissionId);
                        }
                    }
                }

                DB::insert(
                    'INSERT INTO questionnaire_answers
                       (submission_id, question_id, answer_value, flagged)
                     VALUES (?,?,?,?)',
                    [$submissionId, (int)$qId, $value === '' ? null : $value, $flagged]
                );
            }

            // Update flag count on submission
            if ($flagCount) {
                DB::execute(
                    'UPDATE questionnaire_submissions SET flag_count=? WHERE id=?',
                    [$flagCount, $submissionId]
                );
            }

            // Advance next_due_at
            self::advanceSchedule($patientId, $protocolId);

            // Log to clinical events
            EventLogService::logManualEvent(
                $patientId,
                $submittedBy,
                'provider_notification',
                ['provider_notification_notes' => 'Questionnaire submitted' . ($flagCount ? " — {$flagCount} flag(s) generated" : '')]
            );

            DB::commit();
            auditLog('questionnaire_submit', 'questionnaire_submissions', $patientId,
                ['submission_id' => $submissionId, 'flags' => $flagCount]);
            return $submissionId;

        } catch (Throwable $e) {
            DB::rollback();
            error_log('QuestionnaireService::submit: ' . $e->getMessage());
            throw $e;
        }
    }

    // ── Submission history ────────────────────────────────────────────────

    public static function getSubmissions(int $patientId, ?int $protocolId = null, int $limit = 30): array {
        $sql = 'SELECT s.*, qp.name AS protocol_name, qp.cond_key,
                       u.full_name AS submitted_by_name
                  FROM questionnaire_submissions s
                  JOIN questionnaire_protocols qp ON qp.id = s.protocol_id
                  LEFT JOIN users u ON u.id = s.submitted_by
                 WHERE s.patient_id = ?';
        $params = [$patientId];
        if ($protocolId) { $sql .= ' AND s.protocol_id=?'; $params[] = $protocolId; }
        $sql .= ' ORDER BY s.submitted_at DESC LIMIT ?';
        $params[] = $limit;
        return DB::query($sql, $params);
    }

    public static function getSubmissionDetail(int $submissionId): ?array {
        $sub = DB::queryOne(
            'SELECT s.*, qp.name AS protocol_name, qp.cond_key,
                    u.full_name AS submitted_by_name,
                    p.full_name AS patient_name
               FROM questionnaire_submissions s
               JOIN questionnaire_protocols qp ON qp.id = s.protocol_id
               LEFT JOIN users u ON u.id = s.submitted_by
               LEFT JOIN users p ON p.id = s.patient_id
              WHERE s.id=?',
            [$submissionId]
        );
        if (!$sub) return null;

        $answers = DB::query(
            'SELECT a.*, q.question_text, q.section, q.sort_order,
                    q.input_type, q.unit, q.flag_message, q.flag_priority
               FROM questionnaire_answers a
               JOIN questionnaire_questions q ON q.id = a.question_id
              WHERE a.submission_id=?
              ORDER BY q.section, q.sort_order',
            [$submissionId]
        );

        // Group answers by section
        $sections = [];
        foreach ($answers as $ans) {
            $sections[$ans['section']][] = $ans;
        }
        $sub['sections'] = $sections;
        return $sub;
    }

    // ── Admin CRUD ────────────────────────────────────────────────────────

    public static function createProtocol(array $data, int $createdBy): int {
        return (int) DB::insert(
            'INSERT INTO questionnaire_protocols
               (cond_key, name, description, frequency, status, is_active, created_by)
             VALUES (?,?,?,?,?,1,?)',
            [
                trim($data['cond_key']),
                trim($data['name']),
                trim($data['description'] ?? '') ?: null,
                $data['frequency'] ?? 'daily',
                $data['status']    ?? 'draft',
                $createdBy,
            ]
        );
    }

    public static function updateProtocol(int $id, array $data): void {
        DB::execute(
            'UPDATE questionnaire_protocols
                SET cond_key=?, name=?, description=?, frequency=?, status=?, is_active=?
              WHERE id=?',
            [
                trim($data['cond_key']),
                trim($data['name']),
                trim($data['description'] ?? '') ?: null,
                $data['frequency'] ?? 'daily',
                $data['status']    ?? 'draft',
                isset($data['is_active']) ? 1 : 0,
                $id,
            ]
        );
    }

    public static function cloneProtocol(int $sourceId, int $createdBy): int {
        $src = self::getProtocolFull($sourceId);
        if (!$src) return 0;

        DB::beginTransaction();
        try {
            $newId = (int) DB::insert(
                'INSERT INTO questionnaire_protocols
                   (cond_key, name, description, frequency, status, is_active, created_by)
                 VALUES (?,?,?,?,"draft",1,?)',
                [
                    $src['cond_key'],
                    $src['name'] . ' (Copy)',
                    $src['description'],
                    $src['frequency'],
                    $createdBy,
                ]
            );

            foreach ($src['sections'] as $section => $questions) {
                foreach ($questions as $q) {
                    $newQid = (int) DB::insert(
                        'INSERT INTO questionnaire_questions
                           (protocol_id,section,sort_order,question_text,input_type,unit,
                            required,helper_text,auto_flag,flag_condition,flag_priority,flag_message)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
                        [$newId,$q['section'],$q['sort_order'],$q['question_text'],
                         $q['input_type'],$q['unit'],$q['required'],$q['helper_text'],
                         $q['auto_flag'],$q['flag_condition'],$q['flag_priority'],$q['flag_message']]
                    );
                    // Clone vital comparisons
                    foreach (self::getVitalComparisons((int)$q['id']) as $vc) {
                        DB::insert(
                            'INSERT INTO questionnaire_question_vitals
                               (question_id,vital_field,lookback_days,delta,unit,dir,priority,message,sort_order)
                             VALUES (?,?,?,?,?,?,?,?,?)',
                            [$newQid,$vc['vital_field'],$vc['lookback_days'],
                             $vc['delta'],$vc['unit'],$vc['dir'],
                             $vc['priority'],$vc['message'],$vc['sort_order']]
                        );
                    }
                    foreach ($q['options'] as $opt) {
                        DB::insert(
                            'INSERT INTO questionnaire_question_options
                               (question_id,option_value,option_text,auto_flag,
                                flag_priority,is_none_option,sort_order)
                             VALUES (?,?,?,?,?,?,?)',
                            [$newQid,$opt['option_value'],$opt['option_text'],
                             $opt['auto_flag'],$opt['flag_priority'],
                             $opt['is_none_option'],$opt['sort_order']]
                        );
                    }
                }
            }

            DB::commit();
            auditLog('clone_protocol', 'questionnaire_protocols', $newId,
                ['source_id' => $sourceId]);
            return $newId;
        } catch (Throwable $e) {
            DB::rollback();
            throw $e;
        }
    }

    public static function addQuestion(int $protocolId, array $data): int {
        // Find max sort_order in this section
        $max = (int)(DB::queryOne(
            'SELECT MAX(sort_order) m FROM questionnaire_questions
              WHERE protocol_id=? AND section=?',
            [$protocolId, trim($data['section'])]
        )['m'] ?? 0);

        $qid = (int) DB::insert(
            'INSERT INTO questionnaire_questions
               (protocol_id,section,sort_order,question_text,input_type,unit,
                required,helper_text,auto_flag,flag_condition,flag_priority,flag_message)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
            [
                $protocolId,
                trim($data['section']),
                $max + 10,
                trim($data['question_text']),
                $data['input_type']     ?? 'boolean',
                trim($data['unit']      ?? '') ?: null,
                isset($data['required']) ? 1 : 0,
                trim($data['helper_text'] ?? '') ?: null,
                isset($data['auto_flag'])  ? 1 : 0,
                trim($data['flag_condition'] ?? '') ?: null,
                $data['flag_priority']  ?? 'warning',
                trim($data['flag_message'] ?? '') ?: null,
            ]
        );
        auditLog('add_question', 'questionnaire_questions', $qid,
            ['protocol_id' => $protocolId]);
        return $qid;
    }

    public static function updateQuestion(int $qid, array $data): void {
        DB::execute(
            'UPDATE questionnaire_questions
                SET section=?, question_text=?, input_type=?, unit=?, required=?,
                    helper_text=?, auto_flag=?, flag_condition=?, flag_priority=?,
                    flag_message=?
              WHERE id=?',
            [
                trim($data['section']),
                trim($data['question_text']),
                $data['input_type']    ?? 'boolean',
                trim($data['unit']     ?? '') ?: null,
                isset($data['required']) ? 1 : 0,
                trim($data['helper_text'] ?? '') ?: null,
                isset($data['auto_flag'])  ? 1 : 0,
                trim($data['flag_condition'] ?? '') ?: null,
                $data['flag_priority'] ?? 'warning',
                trim($data['flag_message'] ?? '') ?: null,
                $qid,
            ]
        );
        auditLog('edit_question', 'questionnaire_questions', $qid);
    }

    /**
     * Remove a question: hard-delete if no submissions reference it,
     * otherwise soft-delete (is_active = 0).
     */
    public static function removeQuestion(int $qid, int $protocolId): void {
        $hasAnswers = DB::queryOne(
            'SELECT COUNT(*) c FROM questionnaire_answers a
               JOIN questionnaire_submissions s ON s.id=a.submission_id
              WHERE a.question_id=? AND s.protocol_id=?',
            [$qid, $protocolId]
        )['c'] ?? 0;

        if ((int)$hasAnswers > 0) {
            DB::execute('UPDATE questionnaire_questions SET is_active=0 WHERE id=?', [$qid]);
        } else {
            DB::execute('DELETE FROM questionnaire_questions WHERE id=?', [$qid]);
        }
        auditLog('remove_question', 'questionnaire_questions', $qid,
            ['protocol_id' => $protocolId]);
    }

    public static function moveQuestion(int $qid, string $direction): void {
        $q = DB::queryOne(
            'SELECT id, protocol_id, section, sort_order FROM questionnaire_questions WHERE id=?',
            [$qid]
        );
        if (!$q) return;

        $op = $direction === 'up' ? '<' : '>';
        $ord = $direction === 'up' ? 'DESC' : 'ASC';

        $neighbor = DB::queryOne(
            "SELECT id, sort_order FROM questionnaire_questions
              WHERE protocol_id=? AND section=? AND sort_order {$op} ? AND is_active=1
              ORDER BY sort_order {$ord} LIMIT 1",
            [$q['protocol_id'], $q['section'], $q['sort_order']]
        );
        if (!$neighbor) return;

        DB::execute('UPDATE questionnaire_questions SET sort_order=? WHERE id=?',
            [$neighbor['sort_order'], $qid]);
        DB::execute('UPDATE questionnaire_questions SET sort_order=? WHERE id=?',
            [$q['sort_order'], $neighbor['id']]);
    }

    /** Save options for a checkbox/select question (replaces all existing) */
    public static function saveOptions(int $qid, array $options): void {
        DB::execute('DELETE FROM questionnaire_question_options WHERE question_id=?', [$qid]);
        foreach ($options as $i => $opt) {
            if (trim($opt['option_text'] ?? '') === '') continue;
            DB::insert(
                'INSERT INTO questionnaire_question_options
                   (question_id,option_value,option_text,auto_flag,
                    flag_priority,is_none_option,sort_order)
                 VALUES (?,?,?,?,?,?,?)',
                [
                    $qid,
                    trim($opt['option_value'] ?? strtolower(str_replace(' ','_',$opt['option_text']))),
                    trim($opt['option_text']),
                    isset($opt['auto_flag']) ? 1 : 0,
                    $opt['flag_priority'] ?? 'warning',
                    isset($opt['is_none_option']) ? 1 : 0,
                    $i,
                ]
            );
        }
    }

    public static function renameSection(int $protocolId, string $oldName, string $newName): void {
        DB::execute(
            'UPDATE questionnaire_questions SET section=?
              WHERE protocol_id=? AND section=?',
            [trim($newName), $protocolId, $oldName]
        );
        auditLog('rename_section', 'questionnaire_questions', $protocolId,
            ['from' => $oldName, 'to' => $newName]);
    }

    public static function getSectionNames(int $protocolId): array {
        $rows = DB::query(
            'SELECT DISTINCT section, MIN(sort_order) AS min_order
               FROM questionnaire_questions
              WHERE protocol_id=? AND is_active=1
              GROUP BY section
              ORDER BY min_order',
            [$protocolId]
        );
        return array_column($rows, 'section');
    }

    // ── Condition catalogue for UI ────────────────────────────────────────

    public static function conditionOptions(): array {
        return [
            'chf'            => 'Congestive Heart Failure (CHF)',
            'hypertension'   => 'Hypertension',
            'diabetes_t2'    => 'Type 2 Diabetes',
            'copd'           => 'COPD',
            'pneumonia'      => 'Pneumonia',
            'sepsis'         => 'Sepsis',
            'uti'            => 'UTI',
            'aki'            => 'AKI',
            'encephalopathy' => 'Acute Encephalopathy / Delirium',
            'other'          => 'Other',
        ];
    }

    // ── Private helpers ───────────────────────────────────────────────────

    private static function evaluateFlag(array $q, string $value): array {
        $flagged  = false;
        $priority = $q['flag_priority'] ?? 'warning';

        if (!$q['auto_flag']) {
            return ['flagged' => false, 'priority' => $priority, 'message' => ''];
        }

        $cond = strtolower(trim($q['flag_condition'] ?? 'yes'));

        if ($q['input_type'] === 'checkbox') {
            // Check individual options
            $selected = array_filter(explode(',', $value));
            $optPriority = $priority;
            foreach ($selected as $sel) {
                if ($sel === 'none') continue;
                // Try to match an option's auto_flag from opts_raw
                if (!empty($q['opts_raw'])) {
                    foreach (explode('|', $q['opts_raw']) as $raw) {
                        [$ov, $of, $op] = explode(':', $raw);
                        if ($ov === $sel && (int)$of === 1) {
                            $flagged     = true;
                            $optPriority = self::higherPriority($optPriority, $op);
                        }
                    }
                } else {
                    $flagged = true;
                }
            }
            return ['flagged' => $flagged, 'priority' => $optPriority,
                    'message' => $q['flag_message'] ?? ''];
        }

        $flagged = match(true) {
            $cond === 'yes'              => strtolower($value) === 'yes',
            $cond === 'no'               => strtolower($value) === 'no',
            $cond === 'checked'          => !empty($value) && $value !== 'none',
            str_starts_with($cond,'gte:')=> is_numeric($value) && (float)$value >= (float)substr($cond,4),
            str_starts_with($cond,'gt:') => is_numeric($value) && (float)$value >  (float)substr($cond,3),
            str_starts_with($cond,'lte:')=> is_numeric($value) && (float)$value <= (float)substr($cond,4),
            str_starts_with($cond,'lt:') => is_numeric($value) && (float)$value <  (float)substr($cond,3),
            default                      => false,
        };

        return ['flagged' => $flagged, 'priority' => $priority,
                'message' => $q['flag_message'] ?? ''];
    }

    /** Allowed vital column names (whitelist prevents SQL injection). */
    public const VITAL_FIELDS = [
        'weight_kg'        => 'Weight (kg)',
        'systolic_bp'      => 'Systolic BP (mmHg)',
        'diastolic_bp'     => 'Diastolic BP (mmHg)',
        'heart_rate'       => 'Heart Rate (bpm)',
        'spo2'             => 'SpO₂ (%)',
        'temperature'      => 'Temperature (°C)',
        'blood_glucose'    => 'Blood Glucose (mg/dL)',
        'respiratory_rate' => 'Resp. Rate (breaths/min)',
    ];

    // ── Vital-comparison CRUD ──────────────────────────────────────────────

    /** Return all vital-comparison rows for a question, ordered by sort_order. */
    public static function getVitalComparisons(int $questionId): array {
        return DB::query(
            'SELECT * FROM questionnaire_question_vitals
              WHERE question_id = ? ORDER BY sort_order, id',
            [$questionId]
        );
    }

    /**
     * Replace all vital-comparison rows for a question.
     * $rows: array of ['vital_field', 'lookback_days', 'delta', 'unit', 'dir', 'priority', 'message']
     */
    public static function saveVitalComparisons(int $questionId, array $rows): void {
        DB::execute(
            'DELETE FROM questionnaire_question_vitals WHERE question_id = ?',
            [$questionId]
        );
        foreach ($rows as $i => $row) {
            $field = $row['vital_field'] ?? '';
            if (!array_key_exists($field, self::VITAL_FIELDS)) continue;
            $delta = (float)($row['delta'] ?? 0);
            if ($delta <= 0) continue;

            DB::insert(
                'INSERT INTO questionnaire_question_vitals
                   (question_id,vital_field,lookback_days,delta,unit,dir,priority,message,sort_order)
                 VALUES (?,?,?,?,?,?,?,?,?)',
                [
                    $questionId,
                    $field,
                    max(1, (int)($row['lookback_days'] ?? 7)),
                    $delta,
                    in_array($row['unit'] ?? '', ['abs','pct']) ? $row['unit'] : 'abs',
                    in_array($row['dir']  ?? '', ['increase','decrease','either']) ? $row['dir'] : 'either',
                    in_array($row['priority'] ?? '', ['advisory','warning','critical']) ? $row['priority'] : 'warning',
                    trim($row['message'] ?? '') ?: null,
                    $i * 10,
                ]
            );
        }
    }

    /**
     * Evaluate one vital-comparison row against a submitted numeric value.
     * Returns a flag-result array or null if the threshold is not breached.
     *
     * $vc is a row from questionnaire_question_vitals.
     */
    private static function runVitalComparison(
        int    $patientId,
        string $value,
        array  $vc
    ): ?array {
        $field    = $vc['vital_field']   ?? '';
        $lookback = (int)($vc['lookback_days'] ?? 7);
        $delta    = (float)($vc['delta'] ?? 0);

        if (!array_key_exists($field, self::VITAL_FIELDS)) return null;
        if (!is_numeric($value) || $delta <= 0) return null;

        // Find the most recent vital recorded at least $lookback days ago
        $baseline = DB::queryOne(
            "SELECT `{$field}`, recorded_at FROM vitals
              WHERE patient_id = ?
                AND `{$field}` IS NOT NULL
                AND recorded_at <= DATE_SUB(NOW(), INTERVAL ? DAY)
              ORDER BY recorded_at DESC LIMIT 1",
            [$patientId, $lookback]
        );
        if (!$baseline || $baseline[$field] === null) return null;

        $baseVal  = (float)$baseline[$field];
        $newVal   = (float)$value;
        $unit     = $vc['unit'] ?? 'abs';
        $dir      = $vc['dir']  ?? 'either';
        $priority = $vc['priority'] ?? 'warning';

        // Direction check
        $dirMatch = match($dir) {
            'increase' => $newVal > $baseVal,
            'decrease' => $newVal < $baseVal,
            default    => $newVal != $baseVal,
        };
        if (!$dirMatch) return null;

        // Magnitude check
        if ($unit === 'pct') {
            if ($baseVal == 0) return null;
            $change = abs(($newVal - $baseVal) / $baseVal * 100);
        } else {
            $change = abs($newVal - $baseVal);
        }
        if ($change < $delta) return null;

        // Build alert message
        $label     = self::VITAL_FIELDS[$field];
        $baseDate  = date('d M Y', strtotime($baseline['recorded_at']));
        $changeStr = $unit === 'pct'
            ? round($change, 1) . '%'
            : round($change, 2) . ' units';
        $dirStr    = $newVal > $baseVal ? '↑ increase' : '↓ decrease';
        $threshold = $unit === 'pct' ? "{$delta}%" : $delta;

        $message = trim($vc['message'] ?? '') ?:
            "{$label}: reported {$newVal} vs. {$lookback}-day baseline {$baseVal} ({$baseDate}) "
            . "— {$changeStr} {$dirStr} (threshold: ±{$threshold})";

        return ['flagged' => true, 'priority' => $priority, 'message' => $message];
    }

    private static function createAlert(
        int    $patientId,
        array  $q,
        string $value,
        array  $flagResult,
        int    $submissionId
    ): void {
        $tier = match($flagResult['priority']) {
            'critical' => 3, 'warning' => 2, default => 1
        };
        $type    = VitalService::tierType($tier);
        $sla     = VitalService::tierSla($tier);
        $message = $flagResult['message'] ?: $q['question_text'];

        $alertId = (int) DB::insert(
            'INSERT INTO alerts
               (patient_id, type, tier, metric, value, threshold, message, response_due_at)
             VALUES (?,?,?,?,?,0,?,?)',
            [$patientId, $type, $tier, 'questionnaire', 1, $message, $sla]
        );

        AlertService::routeNotifications(
            $patientId, $alertId, $tier,
            VitalService::tierLabel($tier) . ': Questionnaire Flag',
            $message
        );
    }

    private static function advanceSchedule(int $patientId, int $protocolId): void {
        $proto = DB::queryOne(
            'SELECT frequency FROM questionnaire_protocols WHERE id=?', [$protocolId]
        );
        $next = match($proto['frequency'] ?? 'daily') {
            'weekly'   => date('Y-m-d 08:00:00', strtotime('+7 days')),
            'biweekly' => date('Y-m-d 08:00:00', strtotime('+14 days')),
            'monthly'  => date('Y-m-d 08:00:00', strtotime('+1 month')),
            default    => date('Y-m-d 08:00:00', strtotime('+1 day')),
        };
        DB::execute(
            'UPDATE patient_protocols SET next_due_at=?
              WHERE patient_id=? AND protocol_id=?',
            [$next, $patientId, $protocolId]
        );
    }

    private static function higherPriority(string $a, string $b): string {
        $rank = ['advisory' => 1, 'warning' => 2, 'critical' => 3];
        return ($rank[$b] ?? 0) > ($rank[$a] ?? 0) ? $b : $a;
    }
}
