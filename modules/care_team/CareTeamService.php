<?php
// modules/care_team/CareTeamService.php

class CareTeamService {

    /** Roles that are eligible as care team members */
    const ELIGIBLE_ROLES = ['doctor', 'app', 'nurse', 'ma', 'admin'];

    /** Suggested role-in-team labels by user role */
    const ROLE_LABELS = [
        'doctor' => ['Primary Physician', 'Attending Physician', 'Consulting Physician', 'Specialist'],
        'app'    => ['Nurse Practitioner', 'Physician Assistant', 'Advanced Practice Provider'],
        'nurse'  => ['Primary Nurse', 'Charge Nurse', 'Care Coordinator'],
        'ma'     => ['Medical Assistant', 'Clinical Support'],
        'admin'  => ['Care Manager', 'Case Manager', 'Admin Coordinator'],
    ];

    /**
     * Get the full care team for a patient, including user details.
     */
    public static function getTeam(int $patientId): array {
        return DB::query(
            'SELECT
                ct.id, ct.user_id, ct.role_in_team, ct.is_primary,
                ct.assigned_at, ct.notes, ct.assigned_by,
                u.full_name, u.email, u.role,
                u.avatar,
                dp.specialty,
                assigner.full_name AS assigned_by_name
             FROM patient_care_team ct
             JOIN users u ON u.id = ct.user_id
             LEFT JOIN doctor_profiles dp ON dp.user_id = ct.user_id
             LEFT JOIN users assigner ON assigner.id = ct.assigned_by
             WHERE ct.patient_id = ?
             ORDER BY ct.is_primary DESC, ct.assigned_at ASC',
            [$patientId]
        );
    }

    /**
     * Add a staff member to a patient's care team.
     * Returns false if already a member.
     */
    public static function addMember(
        int    $patientId,
        int    $userId,
        string $roleInTeam,
        bool   $isPrimary,
        int    $assignedBy,
        string $notes = ''
    ): bool {
        $exists = DB::queryOne(
            'SELECT id FROM patient_care_team WHERE patient_id = ? AND user_id = ?',
            [$patientId, $userId]
        );
        if ($exists) return false;

        // If setting as primary, unset existing primary first
        if ($isPrimary) {
            DB::execute(
                'UPDATE patient_care_team SET is_primary = 0 WHERE patient_id = ?',
                [$patientId]
            );
        }

        DB::insert(
            'INSERT INTO patient_care_team
                (patient_id, user_id, role_in_team, is_primary, assigned_by, notes)
             VALUES (?, ?, ?, ?, ?, ?)',
            [$patientId, $userId, $roleInTeam, $isPrimary ? 1 : 0, $assignedBy, $notes ?: null]
        );

        auditLog('care_team_add', 'patient_care_team', $patientId, [
            'user_id'      => $userId,
            'role_in_team' => $roleInTeam,
        ]);
        return true;
    }

    /**
     * Remove a staff member from a patient's care team.
     */
    public static function removeMember(int $id, int $patientId): void {
        DB::execute(
            'DELETE FROM patient_care_team WHERE id = ? AND patient_id = ?',
            [$id, $patientId]
        );
        auditLog('care_team_remove', 'patient_care_team', $patientId, ['row_id' => $id]);
    }

    /**
     * Set a member as the primary clinician (clears all others first).
     */
    public static function setPrimary(int $id, int $patientId): void {
        DB::execute(
            'UPDATE patient_care_team SET is_primary = 0 WHERE patient_id = ?',
            [$patientId]
        );
        DB::execute(
            'UPDATE patient_care_team SET is_primary = 1 WHERE id = ? AND patient_id = ?',
            [$id, $patientId]
        );
        auditLog('care_team_set_primary', 'patient_care_team', $patientId, ['row_id' => $id]);
    }

    /**
     * Get all active staff who can be assigned to patients (not already on this patient's team).
     */
    public static function getAvailableStaff(int $patientId): array {
        $placeholders = implode(',', array_fill(0, count(self::ELIGIBLE_ROLES), '?'));
        return DB::query(
            "SELECT u.id, u.full_name, u.role, u.email, dp.specialty
             FROM users u
             LEFT JOIN doctor_profiles dp ON dp.user_id = u.id
             WHERE u.role IN ({$placeholders})
               AND u.is_active = 1
               AND u.id NOT IN (
                   SELECT user_id FROM patient_care_team WHERE patient_id = ?
               )
             ORDER BY u.role, u.full_name",
            array_merge(self::ELIGIBLE_ROLES, [$patientId])
        );
    }

    /**
     * Get patients that a staff member is assigned to (for their dashboard).
     */
    public static function getPatientsForStaff(int $userId): array {
        return DB::query(
            'SELECT u.id, u.full_name, ct.role_in_team, ct.is_primary,
                    pp.date_of_birth, pp.conditions,
                    (SELECT COUNT(*) FROM alerts WHERE patient_id = u.id AND is_read = 0) AS unread_alerts
             FROM patient_care_team ct
             JOIN users u ON u.id = ct.patient_id
             JOIN patient_profiles pp ON pp.user_id = u.id
             WHERE ct.user_id = ?
             ORDER BY ct.is_primary DESC, u.full_name',
            [$userId]
        );
    }
}
