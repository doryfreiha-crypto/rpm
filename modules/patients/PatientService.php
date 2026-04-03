<?php
// modules/patients/PatientService.php

class PatientService {

    /**
     * PHI fields encrypted at rest in patient_profiles.
     * blood_type/gender/conditions are clinical lookup enums — not encrypted.
     * height_cm/weight_kg are numeric decimals — stored as-is.
     */
    private const PROFILE_PHI = [
        'first_name', 'last_name', 'middle_name', 'suffix',
        'date_of_birth', 'allergies',
        'emergency_name', 'emergency_phone',
        'address1', 'address2', 'city', 'state', 'zip',
        'cell_phone', 'work_phone', 'home_phone',
        'marital_status', 'race', 'ethnicity', 'language',
        'ssn',
    ];

    /** PHI fields encrypted at rest in patient_guarantors. */
    private const GUARANTOR_PHI = [
        'first_name', 'last_name', 'middle_name', 'suffix',
        'email', 'date_of_birth',
        'address1', 'address2', 'city', 'state', 'zip',
        'cell_phone', 'work_phone', 'home_phone',
        'ssn',
    ];

    /** PHI fields encrypted at rest in patient_insurance. */
    private const INSURANCE_PHI = [
        'first_name', 'last_name', 'middle_name', 'suffix',
        'email', 'date_of_birth',
        'address1', 'address2', 'city', 'state', 'zip',
        'cell_phone', 'work_phone', 'home_phone',
        'ssn',
    ];

    public static function getProfile(int $userId): ?array {
        $row = DB::queryOne(
            'SELECT u.id, u.full_name, u.email, u.phone, u.avatar,
                    pp.first_name, pp.last_name, pp.middle_name, pp.suffix,
                    pp.date_of_birth, pp.gender, pp.blood_type,
                    pp.height_cm, pp.weight_kg, pp.allergies, pp.conditions,
                    pp.address1, pp.address2, pp.city, pp.state, pp.zip,
                    pp.cell_phone, pp.work_phone, pp.home_phone, pp.ssn,
                    pp.marital_status, pp.race, pp.ethnicity, pp.language,
                    pp.emergency_name, pp.emergency_phone, pp.assigned_doctor,
                    d.full_name AS doctor_name
             FROM users u
             JOIN patient_profiles pp ON pp.user_id = u.id
             LEFT JOIN users d ON d.id = pp.assigned_doctor
             WHERE u.id = ?',
            [$userId]
        );
        if ($row) PHICrypto::decryptFields($row, self::PROFILE_PHI);
        return $row;
    }

    public static function updateProfile(int $userId, array $data): void {
        // Users table fields (not encrypted — identity/auth fields)
        $userAllowed = ['full_name', 'email', 'phone', 'avatar'];
        $userFields  = [];
        $userParams  = [];
        foreach ($userAllowed as $f) {
            if (array_key_exists($f, $data)) {
                $userFields[] = "{$f}=?";
                $userParams[] = $data[$f];
            }
        }
        if ($userFields) {
            $userParams[] = $userId;
            DB::execute('UPDATE users SET ' . implode(',', $userFields) . ' WHERE id = ?', $userParams);
        }

        // patient_profiles fields
        $ppAllowed = [
            'first_name', 'last_name', 'middle_name', 'suffix',
            'date_of_birth', 'gender', 'blood_type', 'height_cm', 'weight_kg',
            'address1', 'address2', 'city', 'state', 'zip',
            'cell_phone', 'work_phone', 'home_phone', 'ssn',
            'marital_status', 'race', 'ethnicity', 'language',
            'allergies', 'conditions', 'emergency_name', 'emergency_phone', 'assigned_doctor',
        ];
        $ppFields  = [];
        $ppParams  = [];
        foreach ($ppAllowed as $f) {
            if (array_key_exists($f, $data)) {
                $ppFields[] = "{$f}=?";
                $ppParams[] = ($data[$f] !== '' && $data[$f] !== null) ? $data[$f] : null;
            }
        }

        // Encrypt PHI fields before storing
        if ($ppFields) {
            $fieldNames = array_map(fn($s) => rtrim(substr($s, 0, -2)), $ppFields); // strip "=?"
            $encData    = array_combine($fieldNames, $ppParams);
            PHICrypto::encryptFields($encData, self::PROFILE_PHI);
            $ppParams = array_values($encData);
            $ppParams[] = $userId;
            DB::execute('UPDATE patient_profiles SET ' . implode(',', $ppFields) . ' WHERE user_id = ?', $ppParams);
        }

        // Keep full_name in users in sync (stores plaintext for display/search)
        if (isset($data['first_name']) || isset($data['last_name'])) {
            $fn = trim(($data['first_name'] ?? '') . ' ' . ($data['middle_name'] ?? ''));
            $ln = trim($data['last_name'] ?? '');
            $composed = trim($fn . ' ' . $ln);
            if ($composed !== '') {
                DB::execute('UPDATE users SET full_name=? WHERE id=?', [$composed, $userId]);
            }
        }

        auditLog('update_profile', 'users', $userId);
    }

    public static function listForDoctor(int $doctorId, string $search = '', int $page = 1): array {
        $offset = ($page - 1) * DEFAULT_PER_PAGE;
        $like   = "%{$search}%";
        $rows   = DB::query(
            'SELECT u.id, u.full_name, u.email, u.phone,
                    pp.date_of_birth, pp.conditions,
                    (SELECT COUNT(*) FROM alerts WHERE patient_id = u.id AND is_read = 0) AS unread_alerts
             FROM users u
             JOIN patient_profiles pp ON pp.user_id = u.id
             WHERE pp.assigned_doctor = ?
               AND (u.full_name LIKE ? OR u.email LIKE ?)
             ORDER BY u.full_name
             LIMIT ? OFFSET ?',
            [$doctorId, $like, $like, DEFAULT_PER_PAGE, $offset]
        );
        foreach ($rows as &$r) { self::decryptListRow($r); }
        unset($r);
        return $rows;
    }

    public static function listAll(string $search = '', int $page = 1): array {
        $offset = ($page - 1) * DEFAULT_PER_PAGE;
        $like   = "%{$search}%";
        $rows   = DB::query(
            'SELECT u.id, u.full_name, u.email, u.phone,
                    pp.date_of_birth, pp.conditions, pp.assigned_doctor,
                    d.full_name AS doctor_name,
                    (SELECT COUNT(*) FROM alerts WHERE patient_id = u.id AND is_read = 0) AS unread_alerts
             FROM users u
             JOIN patient_profiles pp ON pp.user_id = u.id
             LEFT JOIN users d ON d.id = pp.assigned_doctor
             WHERE u.role = "patient" AND (u.full_name LIKE ? OR u.email LIKE ?)
             ORDER BY u.full_name
             LIMIT ? OFFSET ?',
            [$like, $like, DEFAULT_PER_PAGE, $offset]
        );
        foreach ($rows as &$r) { self::decryptListRow($r); }
        unset($r);
        return $rows;
    }

    /** Decrypt the PHI fields that appear in patient list queries. */
    private static function decryptListRow(array &$row): void {
        PHICrypto::decryptFields($row, ['date_of_birth']);
        // Treat decryption failures (returns non-date garbage) as null
        if (!empty($row['date_of_birth'])
            && strtotime($row['date_of_birth']) === false) {
            $row['date_of_birth'] = null;
        }
    }

    public static function getThresholds(int $patientId): array {
        return DB::queryOne(
            'SELECT * FROM alert_thresholds WHERE patient_id = ?', [$patientId]
        ) ?? [];
    }

    public static function saveThresholds(int $patientId, array $data): void {
        $fields = ['hr_min','hr_max','systolic_min','systolic_max','diastolic_min','diastolic_max',
                   'spo2_min','temp_min','temp_max','glucose_min','glucose_max'];
        $sets   = [];
        $params = [];
        foreach ($fields as $f) {
            if (array_key_exists($f, $data)) { $sets[] = "{$f}=?"; $params[] = $data[$f] !== '' ? (float)$data[$f] : null; }
        }
        if (!$sets) return;
        $params[] = $patientId;
        DB::execute(
            'INSERT INTO alert_thresholds (patient_id) VALUES (?) ON DUPLICATE KEY UPDATE ' . implode(',', $sets),
            array_merge([$patientId], $params)
        );
        auditLog('update_thresholds', 'alert_thresholds', $patientId);
    }

    // ── Comorbidities ────────────────────────────────────────────
    public static function getComorbidities(int $patientId): array {
        return DB::query(
            'SELECT pc.id, pc.icd10_code AS code, ic.description, ic.category,
                    pc.diagnosed_at AS noted_at, pc.notes
             FROM patient_comorbidities pc
             LEFT JOIN icd10_codes ic ON ic.code = pc.icd10_code
             WHERE pc.patient_id = ?
             ORDER BY pc.diagnosed_at DESC, pc.created_at DESC',
            [$patientId]
        );
    }

    public static function addComorbidity(int $patientId, string $code, string $notes = ''): bool {
        $exists = DB::queryOne(
            'SELECT id FROM patient_comorbidities WHERE patient_id=? AND icd10_code=?',
            [$patientId, $code]
        );
        if ($exists) return false;
        DB::insert(
            'INSERT INTO patient_comorbidities (patient_id, icd10_code, notes) VALUES (?,?,?)',
            [$patientId, $code, $notes ?: null]
        );
        return true;
    }

    public static function removeComorbidity(int $id, int $patientId): void {
        DB::execute('DELETE FROM patient_comorbidities WHERE id=? AND patient_id=?', [$id, $patientId]);
    }

    // ── Allergies ────────────────────────────────────────────────
    public static function getAllergies(int $patientId): array {
        return DB::query(
            'SELECT pa.id, a.name, a.category, pa.severity, pa.reaction, pa.created_at AS noted_at
             FROM patient_allergies pa
             JOIN allergies a ON a.id = pa.allergy_id
             WHERE pa.patient_id = ?
             ORDER BY a.category, a.name',
            [$patientId]
        );
    }

    public static function addAllergy(int $patientId, int $allergyId, string $severity = 'moderate', string $reaction = ''): bool {
        // Map severity to valid enum values: mild | moderate | severe
        $validSeverities = ['mild', 'moderate', 'severe'];
        if (!in_array($severity, $validSeverities, true)) $severity = 'moderate';

        $exists = DB::queryOne(
            'SELECT id FROM patient_allergies WHERE patient_id=? AND allergy_id=?',
            [$patientId, $allergyId]
        );
        if ($exists) return false;
        DB::insert(
            'INSERT INTO patient_allergies (patient_id, allergy_id, severity, reaction) VALUES (?,?,?,?)',
            [$patientId, $allergyId, $severity, $reaction ?: null]
        );
        return true;
    }

    public static function removeAllergy(int $id, int $patientId): void {
        DB::execute('DELETE FROM patient_allergies WHERE id=? AND patient_id=?', [$id, $patientId]);
    }

    // ── Insurance ────────────────────────────────────────────────

    /**
     * Returns all insurance rows for a patient, keyed by coverage_type.
     * e.g. ['primary' => [...], 'secondary' => [...], 'tertiary' => [...]]
     */
    public static function getInsurance(int $patientId): array {
        $rows = DB::query(
            'SELECT * FROM patient_insurance WHERE patient_id = ? ORDER BY FIELD(coverage_type,"primary","secondary","tertiary")',
            [$patientId]
        );
        $indexed = [];
        foreach ($rows as $r) {
            PHICrypto::decryptFields($r, self::INSURANCE_PHI);
            $indexed[$r['coverage_type']] = $r;
        }
        return $indexed;
    }

    /** Upsert a single coverage row (primary | secondary | tertiary). */
    public static function saveInsuranceCoverage(int $patientId, string $type, array $data): void {
        $allowed = [
            'last_name', 'first_name', 'middle_name', 'suffix',
            'email', 'date_of_birth', 'gender',
            'address1', 'address2', 'city', 'state', 'zip',
            'cell_phone', 'work_phone', 'home_phone',
            'ssn', 'insurance_company', 'policy_number',
            'group_name', 'group_number', 'eff_date', 'exp_date',
            'relationship',
        ];
        $type = in_array($type, ['primary','secondary','tertiary'], true) ? $type : 'primary';
        $sets   = [];
        $params = [];
        foreach ($allowed as $f) {
            if (array_key_exists($f, $data)) {
                $sets[]   = "{$f}=?";
                $params[] = ($data[$f] !== '' && $data[$f] !== null) ? $data[$f] : null;
            }
        }
        if (!$sets) return;

        // Encrypt PHI fields before storing
        $fieldNames = array_map(fn($s) => rtrim(substr($s, 0, -2)), $sets);
        $encData    = array_combine($fieldNames, $params);
        PHICrypto::encryptFields($encData, self::INSURANCE_PHI);
        $params = array_values($encData);

        $params[] = $patientId;
        DB::execute(
            'INSERT INTO patient_insurance (patient_id, coverage_type) VALUES (?,?)
             ON DUPLICATE KEY UPDATE ' . implode(',', $sets),
            array_merge([$patientId, $type], $params)
        );
        auditLog('update_insurance', 'patient_insurance', $patientId, ['type' => $type]);
    }

    // ── Guarantor ────────────────────────────────────────────────

    public static function getGuarantor(int $patientId): array {
        $row = DB::queryOne(
            'SELECT * FROM patient_guarantors WHERE patient_id = ?', [$patientId]
        ) ?? [];
        if ($row) PHICrypto::decryptFields($row, self::GUARANTOR_PHI);
        return $row;
    }

    public static function saveGuarantor(int $patientId, array $data): void {
        $allowed = [
            'last_name', 'first_name', 'middle_name', 'suffix',
            'email', 'date_of_birth', 'gender',
            'address1', 'address2', 'city', 'state', 'zip',
            'cell_phone', 'work_phone', 'home_phone',
            'ssn', 'relationship', 'language',
        ];
        $sets   = [];
        $params = [];
        foreach ($allowed as $f) {
            if (array_key_exists($f, $data)) {
                $sets[]   = "{$f}=?";
                $params[] = ($data[$f] !== '' && $data[$f] !== null) ? $data[$f] : null;
            }
        }
        if (!$sets) return;

        // Encrypt PHI fields before storing
        $fieldNames = array_map(fn($s) => rtrim(substr($s, 0, -2)), $sets);
        $encData    = array_combine($fieldNames, $params);
        PHICrypto::encryptFields($encData, self::GUARANTOR_PHI);
        $params = array_values($encData);

        $params[] = $patientId;
        DB::execute(
            'INSERT INTO patient_guarantors (patient_id) VALUES (?)
             ON DUPLICATE KEY UPDATE ' . implode(',', $sets),
            array_merge([$patientId], $params)
        );
        auditLog('update_guarantor', 'patient_guarantors', $patientId);
    }

    // ── Social History ───────────────────────────────────────────
    public static function getSocialHistory(int $patientId): array {
        return DB::queryOne(
            'SELECT * FROM patient_social_history WHERE patient_id = ?', [$patientId]
        ) ?? [];
    }

    public static function saveSocialHistory(int $patientId, array $data): void {
        // Map form field names → actual DB column names
        $allowed = [
            'smoking_status',        // enum: never | former | current
            'smoking_packs_per_day', // decimal
            'smoking_years',         // smallint
            'alcohol_status',        // enum: never | occasional | moderate | heavy
            'alcohol_drinks_week',   // tinyint
            'exercise_level',        // enum: sedentary | light | moderate | active | very_active
            'exercise_days_week',    // tinyint
            'exercise_types',        // varchar
            'diet_type',             // enum
            'diet_notes',            // varchar
            'occupation',            // varchar
            'marital_status',        // enum
            'living_situation',      // enum
            'recreational_drugs',    // enum: never | former | current
            'recreational_notes',    // varchar
            'notes',                 // text
        ];
        $sets   = [];
        $params = [];
        foreach ($allowed as $f) {
            if (array_key_exists($f, $data)) {
                $sets[]   = "{$f}=?";
                $params[] = ($data[$f] !== '' && $data[$f] !== null) ? $data[$f] : null;
            }
        }
        if (!$sets) return;
        $params[] = $patientId;
        DB::execute(
            'INSERT INTO patient_social_history (patient_id) VALUES (?) ON DUPLICATE KEY UPDATE ' . implode(',', $sets),
            array_merge([$patientId], $params)
        );
    }
}
