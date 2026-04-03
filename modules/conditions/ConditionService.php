<?php
// modules/conditions/ConditionService.php

class ConditionService {

    // Mirrors CareProtocolService::CONDITIONS — single source of truth preferred,
    // but duplicated here so this service has no hard dependency on CareProtocolService.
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

    // Conditions that can be auto-classified from vitals
    private const AUTO_CONDITIONS = [
        'hypertension', 'diabetes_t2', 'copd', 'pneumonia', 'sepsis', 'chf', 'aki',
    ];

    // ── Read ──────────────────────────────────────────────────────────────────

    /** All severity levels for a condition, ordered */
    public static function getLevels(string $conditionKey): array {
        return DB::query(
            'SELECT * FROM condition_severity_levels
             WHERE condition_key = ? ORDER BY sort_order',
            [$conditionKey]
        );
    }

    /** Single level definition */
    public static function getLevel(string $conditionKey, string $levelCode): ?array {
        return DB::queryOne(
            'SELECT * FROM condition_severity_levels
             WHERE condition_key = ? AND level_code = ?',
            [$conditionKey, $levelCode]
        );
    }

    /** All escalation criteria for a condition */
    public static function getEscalationCriteria(string $conditionKey): array {
        return DB::query(
            'SELECT criterion FROM condition_escalation_criteria
             WHERE condition_key = ? ORDER BY sort_order',
            [$conditionKey]
        );
    }

    /** All guidance for a specific condition + level, grouped by type */
    public static function getGuidance(string $conditionKey, string $levelCode): array {
        $rows = DB::query(
            'SELECT guidance_type, content, step_order
             FROM condition_guidance
             WHERE condition_key = ? AND level_code = ?
             ORDER BY guidance_type, step_order',
            [$conditionKey, $levelCode]
        );
        $grouped = ['rn_action' => [], 'documentation' => [], 'assessment' => []];
        foreach ($rows as $r) {
            $grouped[$r['guidance_type']][] = $r['content'];
        }
        return $grouped;
    }

    // ── Patient Level CRUD ───────────────────────────────────────────────────

    /** Current level for a patient+condition (latest record) */
    public static function getPatientLevel(int $patientId, string $conditionKey): ?array {
        return DB::queryOne(
            'SELECT pcl.*, csl.level_name, csl.tier, csl.description AS level_description,
                    u.full_name AS assessed_by_name
             FROM patient_condition_levels pcl
             JOIN condition_severity_levels csl
               ON csl.condition_key = pcl.condition_key AND csl.level_code = pcl.level_code
             LEFT JOIN users u ON u.id = pcl.assessed_by
             WHERE pcl.patient_id = ? AND pcl.condition_key = ?',
            [$patientId, $conditionKey]
        );
    }

    /** All active condition levels for a patient (all conditions with a row) */
    public static function getPatientAllLevels(int $patientId): array {
        $rows = DB::query(
            'SELECT pcl.*, csl.level_name, csl.tier, csl.description AS level_description,
                    u.full_name AS assessed_by_name
             FROM patient_condition_levels pcl
             JOIN condition_severity_levels csl
               ON csl.condition_key = pcl.condition_key AND csl.level_code = pcl.level_code
             LEFT JOIN users u ON u.id = pcl.assessed_by
             WHERE pcl.patient_id = ?
             ORDER BY csl.tier DESC, pcl.condition_key',
            [$patientId]
        );
        // Index by condition_key for easy access
        $indexed = [];
        foreach ($rows as $r) {
            $indexed[$r['condition_key']] = $r;
        }
        return $indexed;
    }

    /**
     * Set (upsert) a condition level for a patient.
     *
     * @param string $source  'manual' or 'auto_vital'
     * @param int|null $assessedBy  User ID (NULL for auto)
     * @param int|null $vitalId    Vital reading that triggered this (NULL for manual)
     * @param bool $needsReview    true when auto-update changed the level
     */
    public static function setLevel(
        int    $patientId,
        string $conditionKey,
        string $levelCode,
        string $source      = 'manual',
        ?int   $assessedBy  = null,
        string $notes       = '',
        ?int   $vitalId     = null,
        bool   $needsReview = false
    ): void {
        DB::execute(
            'INSERT INTO patient_condition_levels
               (patient_id, condition_key, level_code, source, assessed_by, notes, vital_id,
                needs_review, assessed_at)
             VALUES (?,?,?,?,?,?,?,?,NOW())
             ON DUPLICATE KEY UPDATE
               level_code   = VALUES(level_code),
               source       = VALUES(source),
               assessed_by  = VALUES(assessed_by),
               notes        = VALUES(notes),
               vital_id     = VALUES(vital_id),
               needs_review = VALUES(needs_review),
               assessed_at  = NOW()',
            [$patientId, $conditionKey, $levelCode, $source,
             $assessedBy, $notes, $vitalId, $needsReview ? 1 : 0]
        );
    }

    /** Mark a condition as reviewed (clears the needs_review flag) */
    public static function markReviewed(int $patientId, string $conditionKey): void {
        DB::execute(
            'UPDATE patient_condition_levels
             SET needs_review = 0
             WHERE patient_id = ? AND condition_key = ?',
            [$patientId, $conditionKey]
        );
    }

    /** Remove a condition level record (deactivate monitoring for that condition) */
    public static function removeLevel(int $patientId, string $conditionKey): void {
        DB::execute(
            'DELETE FROM patient_condition_levels
             WHERE patient_id = ? AND condition_key = ?',
            [$patientId, $conditionKey]
        );
    }

    // ── Auto-classification ──────────────────────────────────────────────────

    /**
     * Called after new vitals are recorded.
     * For every condition already tracked for this patient that supports auto-classification,
     * re-evaluate the level and update if it has changed.
     */
    public static function autoClassify(int $patientId, array $vitals, int $vitalId): void {
        // Only re-classify conditions that already have a row for this patient
        $existing = DB::query(
            'SELECT condition_key, level_code
             FROM patient_condition_levels
             WHERE patient_id = ? AND condition_key IN (' .
                implode(',', array_fill(0, count(self::AUTO_CONDITIONS), '?')) .
             ')',
            array_merge([$patientId], self::AUTO_CONDITIONS)
        );

        foreach ($existing as $row) {
            $conditionKey = $row['condition_key'];
            $newCode = self::classifyFromVitals($conditionKey, $vitals);
            if ($newCode === null) continue; // not enough vital data to classify
            if ($newCode === $row['level_code']) continue; // no change

            $changed = $newCode !== $row['level_code'];
            if (!$changed) continue;

            // Update the level; mark needs_review so clinician sees the change
            self::setLevel(
                $patientId,
                $conditionKey,
                $newCode,
                'auto_vital',
                null,
                '',
                $vitalId,
                true
            );
        }
    }

    /**
     * Determine the appropriate level code for a condition based on current vital values.
     * Returns null if there are insufficient vital values to make a determination.
     */
    public static function classifyFromVitals(string $conditionKey, array $vitals): ?string {
        $sbp  = isset($vitals['systolic_bp'])      ? (float)$vitals['systolic_bp']      : null;
        $dbp  = isset($vitals['diastolic_bp'])     ? (float)$vitals['diastolic_bp']     : null;
        $hr   = isset($vitals['heart_rate'])       ? (float)$vitals['heart_rate']       : null;
        $rr   = isset($vitals['respiratory_rate']) ? (float)$vitals['respiratory_rate'] : null;
        $spo2 = isset($vitals['spo2'])             ? (float)$vitals['spo2']             : null;
        $temp = isset($vitals['temperature'])      ? (float)$vitals['temperature']      : null;
        $gluc = isset($vitals['blood_glucose'])    ? (float)$vitals['blood_glucose']    : null;

        switch ($conditionKey) {

            case 'hypertension':
                if ($sbp === null && $dbp === null) return null;
                if (($sbp !== null && $sbp >= 180) || ($dbp !== null && $dbp >= 120)) return 'htn_crisis';
                if (($sbp !== null && $sbp >= 140) || ($dbp !== null && $dbp >= 90))  return 'htn_stage2';
                if (($sbp !== null && $sbp >= 130) || ($dbp !== null && $dbp >= 80))  return 'htn_stage1';
                return 'htn_controlled';

            case 'diabetes_t2':
                if ($gluc === null) return null;
                if ($gluc > 300 || $gluc < 54) return 'dm_critical';
                if ($gluc < 70)                return 'dm_hypoglycemia';
                if ($gluc > 180)               return 'dm_hyperglycemia';
                return 'dm_controlled';

            case 'copd':
                if ($spo2 === null && $rr === null) return null;
                if (($spo2 !== null && $spo2 < 88) || ($rr !== null && $rr > 30))  return 'copd_severe';
                if (($spo2 !== null && $spo2 < 92) || ($rr !== null && $rr >= 22)) return 'copd_early';
                return 'copd_stable';

            case 'pneumonia':
                if ($spo2 === null && $rr === null) return null;
                if (($spo2 !== null && $spo2 < 90) || ($rr !== null && $rr > 30))  return 'pna_severe';
                if (($spo2 !== null && $spo2 <= 93) || ($rr !== null && $rr >= 22)) return 'pna_moderate';
                return 'pna_mild';

            case 'sepsis':
                if ($hr === null && $sbp === null && $rr === null) return null;
                // Septic shock: refractory hypotension
                if ($sbp !== null && $sbp < 90) return 'sepsis_shock';
                // Count qSOFA / SIRS-like criteria
                $criteria = 0;
                if ($hr   !== null && $hr   > 100)                                  $criteria++;
                if ($rr   !== null && $rr   > 22)                                   $criteria++;
                if ($sbp  !== null && $sbp  < 100)                                  $criteria++;
                if ($temp !== null && ($temp > 38.3 || $temp < 36.0))               $criteria++;
                if ($criteria >= 2) return 'sepsis_suspected';
                return 'sepsis_stable';

            case 'chf':
                if ($spo2 === null && $hr === null) return null;
                if (($spo2 !== null && $spo2 < 90) || ($hr !== null && $hr > 120)) return 'chf_severe';
                if ($spo2 !== null && $spo2 < 94)                                   return 'chf_mild';
                return 'chf_stable';

            case 'aki':
                if ($sbp === null) return null;
                if ($sbp < 90)  return 'aki_severe';
                if ($sbp < 100) return 'aki_early';
                return 'aki_stable';

            default:
                return null; // UTI, Encephalopathy — manual only
        }
    }

    // ── Knowledge Base (admin) ────────────────────────────────────────────────

    /**
     * Full condition data for the KB page: levels + escalation + guidance counts.
     */
    public static function getConditionSummary(string $conditionKey): array {
        $levels = self::getLevels($conditionKey);
        $esc    = self::getEscalationCriteria($conditionKey);

        foreach ($levels as &$lv) {
            $lv['guidance'] = self::getGuidance($conditionKey, $lv['level_code']);
        }
        unset($lv);

        return [
            'key'        => $conditionKey,
            'label'      => self::CONDITIONS[$conditionKey]['label'] ?? $conditionKey,
            'icon'       => self::CONDITIONS[$conditionKey]['icon']  ?? '🏥',
            'levels'     => $levels,
            'escalation' => $esc,
        ];
    }

    /**
     * Count of patients currently at or above a given tier for a condition.
     * Used by the admin KB dashboard.
     */
    public static function getPatientCountByTier(string $conditionKey): array {
        return DB::query(
            'SELECT csl.tier, COUNT(*) AS cnt
             FROM patient_condition_levels pcl
             JOIN condition_severity_levels csl
               ON csl.condition_key = pcl.condition_key AND csl.level_code = pcl.level_code
             WHERE pcl.condition_key = ?
             GROUP BY csl.tier
             ORDER BY csl.tier',
            [$conditionKey]
        );
    }

    /**
     * Admin: update a guidance item.
     */
    public static function updateGuidance(int $guidanceId, string $content): void {
        DB::execute(
            'UPDATE condition_guidance SET content = ? WHERE id = ?',
            [$content, $guidanceId]
        );
    }

    /**
     * Admin: update a level description.
     */
    public static function updateLevelDescription(int $levelId, string $description): void {
        DB::execute(
            'UPDATE condition_severity_levels SET description = ? WHERE id = ?',
            [$description, $levelId]
        );
    }

    /**
     * Returns the level_code with the lowest sort_order for a condition.
     * Used as the default starting level when a condition is first activated for a patient.
     */
    public static function getDefaultLevelCode(string $conditionKey): ?string {
        $row = DB::queryOne(
            'SELECT level_code FROM condition_severity_levels
             WHERE condition_key = ? ORDER BY sort_order ASC LIMIT 1',
            [$conditionKey]
        );
        return $row ? $row['level_code'] : null;
    }

    /**
     * Admin: get all guidance rows for a condition+level (with IDs for editing).
     */
    public static function getGuidanceRows(string $conditionKey, string $levelCode): array {
        return DB::query(
            'SELECT * FROM condition_guidance
             WHERE condition_key = ? AND level_code = ?
             ORDER BY guidance_type, step_order',
            [$conditionKey, $levelCode]
        );
    }
}
