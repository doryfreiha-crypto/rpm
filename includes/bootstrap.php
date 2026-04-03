<?php
// includes/bootstrap.php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/security.php';  // must come after helpers (uses clientIp, auditLog)

// ── PSR-4-style simple autoloader ──────────────────────────────
spl_autoload_register(function (string $class): void {
    $map = [
        'AuthService'        => __DIR__ . '/../modules/auth/AuthService.php',
        'PatientService'     => __DIR__ . '/../modules/patients/PatientService.php',
        'VitalService'       => __DIR__ . '/../modules/vitals/VitalService.php',
        'AlertService'       => __DIR__ . '/../modules/alerts/AlertService.php',
        'AppointmentService' => __DIR__ . '/../modules/appointments/AppointmentService.php',
        'MessageService'     => __DIR__ . '/../modules/messages/MessageService.php',
        'DocumentService'    => __DIR__ . '/../modules/documents/DocumentService.php',
        'EventLogService'    => __DIR__ . '/../modules/events/EventLogService.php',
        'ComplianceService'  => __DIR__ . '/../modules/compliance/ComplianceService.php',
        'ConsentService'     => __DIR__ . '/../modules/consent/ConsentService.php',
        'StorageCrypto'           => __DIR__ . '/../modules/storage/StorageCrypto.php',
        'QuestionnaireService'    => __DIR__ . '/../modules/questionnaire/QuestionnaireService.php',
        'TeleconsultService'      => __DIR__ . '/../modules/teleconsult/TeleconsultService.php',
        'DailyService'            => __DIR__ . '/../modules/teleconsult/DailyService.php',
        'NotificationService'          => __DIR__ . '/../modules/notifications/NotificationService.php',
        'TaskService'                  => __DIR__ . '/../modules/tasks/TaskService.php',
        'NotificationScheduleService'  => __DIR__ . '/../modules/tasks/NotificationScheduleService.php',
        'CareProtocolService'          => __DIR__ . '/../modules/care/CareProtocolService.php',
        'SettingsService'              => __DIR__ . '/../modules/settings/SettingsService.php',
        'ConditionService'             => __DIR__ . '/../modules/conditions/ConditionService.php',
        'DeviceService'                => __DIR__ . '/../modules/devices/DeviceService.php',
        'AvailabilityService'          => __DIR__ . '/../modules/availability/AvailabilityService.php',
        'PHICrypto'                    => __DIR__ . '/../modules/storage/PHICrypto.php',
        'BAAService'                   => __DIR__ . '/../modules/compliance/BAAService.php',
        'RetentionService'             => __DIR__ . '/../modules/compliance/RetentionService.php',
        'HelpService'                  => __DIR__ . '/../modules/help/HelpService.php',
        'JWTService'                   => __DIR__ . '/../modules/auth/JWTService.php',
        'CareTeamService'              => __DIR__ . '/../modules/care_team/CareTeamService.php',
    ];
    if (isset($map[$class])) require_once $map[$class];
});

// ── Session ────────────────────────────────────────────────────
ini_set('session.gc_maxlifetime', SESSION_LIFETIME);
ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_samesite', 'Strict'); // HIPAA — prevent CSRF via cross-site requests
ini_set('session.use_strict_mode', 1);
// Secure cookie when HTTPS (direct, ngrok tunnel, or production proxy)
if (IS_HTTPS) {
    ini_set('session.cookie_secure', 1);
}
session_name(SESSION_NAME);
if (session_status() === PHP_SESSION_NONE) session_start();

// Security middleware — run on every request
validateSessionFingerprint();
checkSessionInactivity();

// ── Error handling ─────────────────────────────────────────────
if (APP_ENV === 'development') {
    ini_set('display_errors', 1);
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', 0);
    error_reporting(0);
}

// ── Timezone ───────────────────────────────────────────────────
date_default_timezone_set('UTC');

// ── Background processors (lazy, once per minute each) ───────────────────
if (!defined('SKIP_DISPATCHER') && session_status() === PHP_SESSION_ACTIVE) {
    NotificationScheduleService::lazyDispatch();
    CareProtocolService::lazyProcess();
}
