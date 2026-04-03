<?php
/**
 * ComplianceService
 *
 * Implements GDPR data-subject rights and HIPAA access-report helpers:
 *   - Data export   (GDPR Art.20, HIPAA §164.524)
 *   - Anonymisation (GDPR Art.17 — Right to erasure, subject to retention)
 *   - Consent log   (GDPR Art.7)
 *   - Data requests workflow
 *   - Audit summary for compliance officers
 */
class ComplianceService
{
    // ── Data export ───────────────────────────────────────────────────────
    // GDPR Art.20 / HIPAA §164.524

    /**
     * Build a structured array of all data held for a patient.
     * Suitable for JSON download or PDF generation.
     */
    public static function exportPatientData(int $patientId): array
    {
        $user = DB::queryOne(
            'SELECT id, full_name, email, phone, role, created_at FROM users WHERE id=?',
            [$patientId]
        );
        if (!$user) return [];

        $profile = DB::queryOne(
            'SELECT pp.*, u.full_name AS doctor_name
               FROM patient_profiles pp
               LEFT JOIN users u ON u.id = pp.assigned_doctor
              WHERE pp.user_id=?', [$patientId]
        );

        $vitals = DB::query(
            'SELECT * FROM vitals WHERE patient_id=? ORDER BY recorded_at DESC', [$patientId]
        );

        $allergies = DB::query(
            'SELECT * FROM patient_allergies WHERE patient_id=? ORDER BY created_at DESC', [$patientId]
        );

        $comorbidities = DB::query(
            'SELECT pc.*, i.description AS icd_description
               FROM patient_comorbidities pc
               LEFT JOIN icd10_codes i ON i.code = pc.icd10_code
              WHERE pc.patient_id=? ORDER BY pc.diagnosed_at DESC', [$patientId]
        );

        $social = DB::queryOne(
            'SELECT * FROM patient_social_history WHERE patient_id=?', [$patientId]
        );

        $appointments = DB::query(
            'SELECT a.*, u.full_name AS doctor_name
               FROM appointments a
               LEFT JOIN users u ON u.id = a.doctor_id
              WHERE a.patient_id=? ORDER BY a.scheduled_at DESC', [$patientId]
        );

        $messages = DB::query(
            'SELECT m.*, u.full_name AS from_name
               FROM messages m
               LEFT JOIN users u ON u.id = m.sender_id
              WHERE m.patient_id=? ORDER BY m.created_at DESC', [$patientId]
        );

        $alerts = DB::query(
            'SELECT * FROM alerts WHERE patient_id=? ORDER BY created_at DESC', [$patientId]
        );

        $events = DB::query(
            'SELECT ce.*, u.full_name AS created_by_name
               FROM clinical_events ce
               LEFT JOIN users u ON u.id = ce.created_by
              WHERE ce.patient_id=? ORDER BY ce.event_timestamp DESC', [$patientId]
        );

        $documents = DB::query(
            'SELECT id, category, original_name, file_size, uploaded_at
               FROM patient_documents WHERE patient_id=? ORDER BY uploaded_at DESC', [$patientId]
        );

        $consents = DB::query(
            'SELECT consent_type, consented, ip_address, created_at
               FROM user_consents WHERE user_id=? ORDER BY created_at DESC', [$patientId]
        );

        return [
            'export_metadata' => [
                'generated_at'  => date(DATE_ATOM),
                'generated_by'  => currentUser()['full_name'] ?? 'System',
                'regulation'    => 'GDPR Art.20 / HIPAA §164.524',
                'patient_id'    => $patientId,
            ],
            'identity'         => $user,
            'clinical_profile' => $profile,
            'vitals'           => $vitals,
            'allergies'        => $allergies,
            'comorbidities'    => $comorbidities,
            'social_history'   => $social,
            'appointments'     => $appointments,
            'messages'         => $messages,
            'alerts'           => $alerts,
            'clinical_events'  => $events,
            'documents'        => $documents,
            'consents'         => $consents,
        ];
    }

    // ── Anonymisation ─────────────────────────────────────────────────────
    // GDPR Art.17 — Right to erasure (pseudonymisation preserves clinical integrity)

    public static function anonymisePatient(int $patientId, int $requestedBy): bool
    {
        $user = DB::queryOne('SELECT id, full_name FROM users WHERE id=? AND role="patient"', [$patientId]);
        if (!$user) return false;

        $anon = 'ANON-' . strtoupper(substr(hash('sha256', $patientId . time()), 0, 8));

        DB::beginTransaction();
        try {
            DB::execute(
                'UPDATE users
                    SET full_name = ?, email = ?, phone = NULL, avatar = NULL,
                        is_active = 0
                  WHERE id = ?',
                [$anon, $anon . '@deleted.invalid', $patientId]
            );
            DB::execute(
                'UPDATE patient_profiles
                    SET emergency_name = NULL, emergency_phone = NULL,
                        emergency_relationship = NULL
                  WHERE user_id = ?',
                [$patientId]
            );
            // Anonymise messages (replace content, keep structure)
            DB::execute(
                "UPDATE messages SET body = '[Redacted per erasure request]' WHERE patient_id=?",
                [$patientId]
            );
            // Mark request complete
            DB::execute(
                'UPDATE data_requests
                    SET status="completed", completed_at=NOW()
                  WHERE patient_id=? AND request_type="erasure" AND status IN ("pending","in_progress")',
                [$patientId]
            );
            DB::commit();
        } catch (Throwable $e) {
            DB::rollback();
            error_log('ComplianceService::anonymisePatient: ' . $e->getMessage());
            return false;
        }

        auditLog('gdpr_erasure', 'users', $patientId,
            ['anon_id' => $anon, 'by' => $requestedBy]);
        return true;
    }

    // ── Data requests ─────────────────────────────────────────────────────

    public static function createRequest(
        int    $patientId,
        string $type,
        int    $requestedBy,
        string $notes = ''
    ): int {
        $id = (int) DB::insert(
            'INSERT INTO data_requests (patient_id, request_type, requested_by, notes)
             VALUES (?,?,?,?)',
            [$patientId, $type, $requestedBy, $notes ?: null]
        );
        auditLog('data_request_created', 'data_requests', $id,
            ['type' => $type, 'patient_id' => $patientId]);
        return $id;
    }

    public static function listRequests(string $status = '', int $limit = 100): array
    {
        $where  = $status ? 'WHERE dr.status = ?' : '';
        $params = $status ? [$status] : [];
        return DB::query(
            "SELECT dr.*,
                    p.full_name AS patient_name, p.email AS patient_email,
                    r.full_name AS requested_by_name
               FROM data_requests dr
               JOIN users p ON p.id = dr.patient_id
               LEFT JOIN users r ON r.id = dr.requested_by
              {$where}
              ORDER BY dr.created_at DESC LIMIT {$limit}",
            $params
        );
    }

    public static function updateRequestStatus(int $requestId, string $status, string $notes = ''): void
    {
        $completed = in_array($status, ['completed','rejected']) ? 'NOW()' : 'NULL';
        DB::execute(
            "UPDATE data_requests
                SET status=?, notes=IF(?='',notes,?),
                    completed_at={$completed}
              WHERE id=?",
            [$status, $notes, $notes, $requestId]
        );
        auditLog('data_request_updated', 'data_requests', $requestId,
            ['status' => $status]);
    }

    // ── Consent log ───────────────────────────────────────────────────────

    public static function getConsentSummary(): array
    {
        return DB::query(
            "SELECT uc.consent_type,
                    COUNT(*) AS total,
                    SUM(uc.consented) AS accepted,
                    MAX(uc.created_at) AS latest
               FROM user_consents uc
              GROUP BY uc.consent_type"
        );
    }

    // ── Audit summary ─────────────────────────────────────────────────────

    public static function getSecurityEvents(int $days = 30): array
    {
        return DB::query(
            "SELECT action, outcome, COUNT(*) AS cnt,
                    MAX(created_at) AS last_seen
               FROM audit_log
              WHERE created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
                AND action IN ('login','login_failure','login_lockout',
                               'login_ip_blocked','session_timeout',
                               'session_hijack_detected',
                               'gdpr_erasure','phi_access','data_request_created')
              GROUP BY action, outcome
              ORDER BY cnt DESC",
            [$days]
        );
    }

    public static function getFailedLogins(int $days = 7): array
    {
        return DB::query(
            "SELECT identifier, ip_address, COUNT(*) AS attempts,
                    MAX(created_at) AS last_attempt
               FROM login_attempts
              WHERE success = 0
                AND created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
              GROUP BY identifier, ip_address
              ORDER BY attempts DESC
              LIMIT 50",
            [$days]
        );
    }
}
