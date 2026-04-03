<?php
/**
 * EventLogService – writes and reads from the clinical_events table.
 */
class EventLogService
{
    // ──────────────────────────────────────────────────────────────────── //
    //  AUTO-LOG: Alert acknowledged (called from AlertService)            //
    // ──────────────────────────────────────────────────────────────────── //

    public static function logAlertAcknowledged(
        int    $alertId,
        int    $userId,
        string $notes    = '',
        string $response = ''
    ): void {
        $alert = DB::query(
            'SELECT patient_id, metric, value, threshold, message, type, vital_id
               FROM alerts WHERE id = ?',
            [$alertId]
        );
        if (empty($alert)) return;
        $a = $alert[0];

        DB::execute(
            'INSERT INTO clinical_events
               (patient_id, event_type, event_timestamp, created_by,
                vital_id, alert_id, alert_tier, alert_reason,
                alert_condition, provider_response_notes,
                intervention_type, notes)
             VALUES (?,?,NOW(),?,?,?,?,?,?,?,?,?)',
            [
                $a['patient_id'],
                'alert_acknowledged',
                $userId,
                $a['vital_id'] ?? null,
                $alertId,
                match ($a['type'] ?? 'warning') {
                    'critical' => 3, 'info' => 1, default => 2,
                },
                $a['message'],
                $a['metric'],
                $notes,
                $response ?: null,
                $notes ?: null,
            ]
        );
    }

    // ──────────────────────────────────────────────────────────────────── //
    //  MANUAL LOG: generic writer for provider-documented events          //
    // ──────────────────────────────────────────────────────────────────── //

    /**
     * Write a manually-documented clinical event.
     *
     * Accepted $data keys (all optional unless noted):
     *   event_timestamp          string  Y-m-d H:i:s  (defaults to now)
     *   alert_id                 int
     *   notification_sent_at     string  Y-m-d H:i:s
     *   provider_notification_notes  string
     *   provider_response_notes  string
     *   intervention_type        string
     *   intervention_details     string
     *   transfer_ed              bool
     *   hospital_admission       bool
     *   readmission_30_day       bool
     *   disposition_outcome      string
     *   outcome_notes            string
     *   notes                    string
     */
    public static function logManualEvent(
        int    $patientId,
        int    $userId,
        string $eventType,
        array  $data = []
    ): void {
        DB::execute(
            'INSERT INTO clinical_events
               (patient_id, event_type, event_timestamp, created_by,
                alert_id,
                notification_sent_at, provider_notification_notes,
                provider_response_notes,
                intervention_type, intervention_details,
                transfer_ed, hospital_admission, readmission_30_day,
                disposition_outcome, outcome_notes, notes)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [
                $patientId,
                $eventType,
                !empty($data['event_timestamp']) ? $data['event_timestamp'] : date('Y-m-d H:i:s'),
                $userId,
                $data['alert_id']                    ?? null,
                $data['notification_sent_at']         ?? null,
                $data['provider_notification_notes']  ?? null,
                $data['provider_response_notes']      ?? null,
                $data['intervention_type']            ?? null,
                $data['intervention_details']         ?? null,
                !empty($data['transfer_ed'])          ? 1 : null,
                !empty($data['hospital_admission'])   ? 1 : null,
                !empty($data['readmission_30_day'])   ? 1 : null,
                $data['disposition_outcome']          ?? null,
                $data['outcome_notes']                ?? null,
                $data['notes']                        ?? null,
            ]
        );
    }

    // ──────────────────────────────────────────────────────────────────── //
    //  RETRIEVAL                                                           //
    // ──────────────────────────────────────────────────────────────────── //

    /** Full event timeline for one patient, newest first. */
    public static function getPatientEvents(int $patientId, int $limit = 200): array
    {
        return DB::query(
            'SELECT ce.*,
                    u.full_name  AS created_by_name,
                    u.role       AS created_by_role
               FROM clinical_events ce
               LEFT JOIN users u ON u.id = ce.created_by
              WHERE ce.patient_id = ?
              ORDER BY ce.event_timestamp DESC
              LIMIT ?',
            [$patientId, $limit]
        );
    }

    // ──────────────────────────────────────────────────────────────────── //
    //  DISPLAY HELPERS                                                     //
    // ──────────────────────────────────────────────────────────────────── //

    public static function eventLabel(string $type): string
    {
        return match ($type) {
            'vital_entry'           => 'Vital Entry',
            'alert_generated'       => 'Alert Generated',
            'alert_acknowledged'    => 'Alert Acknowledged',
            'provider_notification' => 'Provider Notification',
            'clinical_intervention' => 'Clinical Intervention',
            'transfer_ed'           => 'Transfer / ED Presentation',
            'hospital_admission'    => 'Hospital Admission',
            'readmission'           => 'Readmission',
            'teleconsult_completed' => 'Video Consultation',
            default                 => ucwords(str_replace('_', ' ', $type)),
        };
    }

    public static function eventBadgeClass(string $type): string
    {
        return match ($type) {
            'alert_generated'       => 'danger',
            'alert_acknowledged'    => 'success',
            'vital_entry'           => 'info',
            'clinical_intervention' => 'warning',
            'provider_notification' => 'primary',
            'teleconsult_completed' => 'info',
            'transfer_ed',
            'hospital_admission',
            'readmission'           => 'dark',
            default                 => 'secondary',
        };
    }

    /** Icon for each event type (emoji). */
    public static function eventIcon(string $type): string
    {
        return match ($type) {
            'alert_generated'       => '🚨',
            'alert_acknowledged'    => '✅',
            'vital_entry'           => '📊',
            'clinical_intervention' => '💊',
            'provider_notification' => '📞',
            'transfer_ed'           => '🚑',
            'hospital_admission'    => '🏥',
            'readmission'           => '🔄',
            'teleconsult_completed' => '📹',
            default                 => '📋',
        };
    }

    /** Acknowledgment response categories. */
    public static function ackResponses(): array
    {
        return [
            'monitoring_continued' => 'Monitoring Continued',
            'patient_contacted'    => 'Patient Contacted',
            'medication_adjusted'  => 'Medication Adjusted',
            'visit_scheduled'      => 'Visit / Follow-up Scheduled',
            'emergency_activated'  => 'Emergency Services Activated',
            'care_plan_updated'    => 'Care Plan Updated',
            'no_action_required'   => 'No Action Required',
            'other'                => 'Other (see notes)',
        ];
    }

    /** Intervention type options. */
    public static function interventionTypes(): array
    {
        return [
            'medication_change'  => 'Medication Change',
            'iv_fluids'          => 'IV Fluids Administered',
            'o2_therapy'         => 'O2 Therapy Adjusted',
            'labs_ordered'       => 'Labs Ordered',
            'imaging_ordered'    => 'Imaging Ordered',
            'procedure'          => 'Procedure Performed',
            'consult_requested'  => 'Consult Requested',
            'care_plan_modified' => 'Care Plan Modified',
            'patient_education'  => 'Patient Education',
            'other'              => 'Other',
        ];
    }

    /** Notification method options. */
    public static function notificationMethods(): array
    {
        return [
            'phone'       => 'Phone Call',
            'pager'       => 'Pager',
            'in_person'   => 'In-Person',
            'electronic'  => 'Electronic / EHR',
            'sms'         => 'SMS',
            'other'       => 'Other',
        ];
    }
}
