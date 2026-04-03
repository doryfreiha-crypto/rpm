<?php
// modules/vitals/VitalService.php

class VitalService {

    /** Save a new vitals reading and fire tiered alerts if thresholds exceeded */
    public static function record(int $patientId, array $data, ?int $recordedBy = null): int {
        $id = (int) DB::insert(
            'INSERT INTO vitals
               (patient_id, recorded_by, heart_rate, systolic_bp, diastolic_bp,
                respiratory_rate, spo2, o2_device, o2_flow_rate,
                temperature, blood_glucose, weight_kg, notes, source, recorded_at)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [
                $patientId,
                $recordedBy,
                $data['heart_rate']       ?? null,
                $data['systolic_bp']      ?? null,
                $data['diastolic_bp']     ?? null,
                $data['respiratory_rate'] ?? null,
                $data['spo2']             ?? null,
                ($data['o2_device'] ?? null) ?: null,
                $data['o2_flow_rate']     ?? null,
                $data['temperature']      ?? null,
                $data['blood_glucose']    ?? null,
                $data['weight_kg']        ?? null,
                $data['notes']            ?? null,
                $data['source']           ?? 'manual',
                $data['recorded_at']      ?? date('Y-m-d H:i:s'),
            ]
        );

        self::evaluateAlerts($patientId, $id, $data);
        ConditionService::autoClassify($patientId, $data, $id);
        return $id;
    }

    /** Latest N readings for a patient */
    public static function latest(int $patientId, int $limit = 10): array {
        auditLog('phi_access', 'vitals', $patientId, ['fn' => 'latest', 'limit' => $limit]);
        return DB::query(
            'SELECT * FROM vitals WHERE patient_id = ?
             ORDER BY recorded_at DESC LIMIT ?',
            [$patientId, $limit]
        );
    }

    /** Range query for charts */
    public static function range(int $patientId, string $from, string $to): array {
        auditLog('phi_access', 'vitals', $patientId, ['fn' => 'range', 'from' => $from, 'to' => $to]);
        return DB::query(
            'SELECT * FROM vitals
             WHERE patient_id = ? AND recorded_at BETWEEN ? AND ?
             ORDER BY recorded_at ASC',
            [$patientId, $from, $to]
        );
    }

    /** Summary stats (avg/min/max) over a period */
    public static function stats(int $patientId, string $from, string $to): array {
        auditLog('phi_access', 'vitals', $patientId, ['fn' => 'stats', 'from' => $from, 'to' => $to]);
        return DB::queryOne(
            'SELECT
               ROUND(AVG(heart_rate),1)       hr_avg,   MIN(heart_rate)       hr_min,   MAX(heart_rate)       hr_max,
               ROUND(AVG(systolic_bp),1)      sbp_avg,  MIN(systolic_bp)      sbp_min,  MAX(systolic_bp)      sbp_max,
               ROUND(AVG(diastolic_bp),1)     dbp_avg,  MIN(diastolic_bp)     dbp_min,  MAX(diastolic_bp)     dbp_max,
               ROUND(AVG(respiratory_rate),1) rr_avg,   MIN(respiratory_rate) rr_min,   MAX(respiratory_rate) rr_max,
               ROUND(AVG(spo2),1)             spo2_avg, MIN(spo2)             spo2_min, MAX(spo2)             spo2_max,
               ROUND(AVG(o2_flow_rate),1)     o2f_avg,  MIN(o2_flow_rate)     o2f_min,  MAX(o2_flow_rate)     o2f_max,
               ROUND(AVG(temperature),1)      temp_avg, MIN(temperature)      temp_min, MAX(temperature)      temp_max,
               ROUND(AVG(blood_glucose),1)    gluc_avg, MIN(blood_glucose)    gluc_min, MAX(blood_glucose)    gluc_max,
               COUNT(*)                       total
             FROM vitals
             WHERE patient_id = ? AND recorded_at BETWEEN ? AND ?',
            [$patientId, $from, $to]
        ) ?? [];
    }

    // ── Tier helpers (public so AlertService can use them) ────────────────

    /**
     * Map tier number to alert type string and label.
     */
    public static function tierType(int $tier): string {
        return match($tier) { 3 => 'critical', 1 => 'info', default => 'warning' };
    }

    public static function tierLabel(int $tier): string {
        return match($tier) { 3 => 'T3 — Critical', 2 => 'T2 — Warning', default => 'T1 — Advisory' };
    }

    /** SLA deadline timestamp for a tier (seconds from now). */
    public static function tierSla(int $tier): string {
        $seconds = match($tier) { 3 => 1800, 2 => 14400, default => 172800 };
        return date('Y-m-d H:i:s', time() + $seconds);
    }

    // ── Internal: evaluate thresholds and create tiered alerts ───────────

    private static function evaluateAlerts(int $patientId, int $vitalId, array $data): void {
        $thresh = DB::queryOne(
            'SELECT * FROM alert_thresholds WHERE patient_id = ?', [$patientId]
        ) ?? [];

        // Each metric: [T1_min_col, T1_max_col, T2_min_col, T2_max_col, T3_min_col, T3_max_col, label, unit]
        $checks = [
            'heart_rate'    => ['hr_min',       'hr_max',       'hr_min_t2',       'hr_max_t2',       'hr_min_t3',       'hr_max_t3',       'Heart Rate',    'bpm'],
            'systolic_bp'   => ['systolic_min',  'systolic_max', 'systolic_min_t2', 'systolic_max_t2', 'systolic_min_t3', 'systolic_max_t3', 'Systolic BP',   'mmHg'],
            'diastolic_bp'  => ['diastolic_min', 'diastolic_max','diastolic_min_t2','diastolic_max_t2','diastolic_min_t3','diastolic_max_t3','Diastolic BP',  'mmHg'],
            'respiratory_rate' => ['rr_min', 'rr_max', 'rr_min_t2', 'rr_max_t2', 'rr_min_t3', 'rr_max_t3', 'Resp. Rate', 'br/min'],
            'spo2'             => ['spo2_min', null,   'spo2_min_t2', null, 'spo2_min_t3', null, 'SpO₂', '%'],
            'temperature'   => ['temp_min',      'temp_max',     'temp_min_t2',     'temp_max_t2',     'temp_min_t3',     'temp_max_t3',     'Temperature',   '°C'],
            'blood_glucose' => ['glucose_min',   'glucose_max',  'glucose_min_t2',  'glucose_max_t2',  'glucose_min_t3',  'glucose_max_t3',  'Blood Glucose', 'mg/dL'],
        ];

        foreach ($checks as $field => [$t1Min, $t1Max, $t2Min, $t2Max, $t3Min, $t3Max, $label, $unit]) {
            $value = $data[$field] ?? null;
            if ($value === null) continue;
            $value = (float)$value;

            // Determine breach direction against T1 (outer) thresholds
            $t1MinVal = $thresh[$t1Min] ?? null;
            $t1MaxVal = ($t1Max && isset($thresh[$t1Max])) ? $thresh[$t1Max] : null;

            $breach    = null;
            $threshold = null;

            if ($t1MinVal !== null && $value < $t1MinVal) { $breach = 'low';  $threshold = $t1MinVal; }
            if ($t1MaxVal !== null && $value > $t1MaxVal) { $breach = 'high'; $threshold = $t1MaxVal; }

            if (!$breach) continue;

            // ── Classify tier: check T3 first, then T2, default T1 ──
            $tier = self::classifyTier(
                $value, $breach,
                $thresh[$t3Min] ?? null, ($t3Max ? ($thresh[$t3Max] ?? null) : null),
                $thresh[$t2Min] ?? null, ($t2Max ? ($thresh[$t2Max] ?? null) : null)
            );

            $type = self::tierType($tier);
            $sla  = self::tierSla($tier);
            $msg  = "{$label} is {$breach}: {$value} {$unit} (threshold: {$threshold})";

            $alertId = (int) DB::insert(
                'INSERT INTO alerts
                   (patient_id, vital_id, type, tier, metric, value, threshold, message, response_due_at)
                 VALUES (?,?,?,?,?,?,?,?,?)',
                [$patientId, $vitalId, $type, $tier, $field, $value, $threshold, $msg, $sla]
            );

            AlertService::routeNotifications(
                $patientId, $alertId, $tier,
                self::tierLabel($tier) . ": {$label}",
                $msg
            );
        }
    }

    /**
     * Determine the highest tier breached.
     * Checks T3 bounds first, then T2, defaults to T1.
     */
    private static function classifyTier(
        float  $value,
        string $breach,
        ?float $t3Min, ?float $t3Max,
        ?float $t2Min, ?float $t2Max
    ): int {
        if ($breach === 'low') {
            if ($t3Min !== null && $value < $t3Min) return 3;
            if ($t2Min !== null && $value < $t2Min) return 2;
        } else {
            if ($t3Max !== null && $value > $t3Max) return 3;
            if ($t2Max !== null && $value > $t2Max) return 2;
        }
        return 1;
    }
}
