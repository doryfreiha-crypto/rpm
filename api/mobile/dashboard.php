<?php
/**
 * Mobile dashboard endpoint  —  GET /api/mobile/dashboard.php
 */
// Suppress PHP notices/warnings from polluting JSON output
ini_set('display_errors', '0');
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING & ~E_DEPRECATED);
// Buffer all output so any stray text can be discarded before we echo JSON
ob_start();

define('SKIP_DISPATCHER', true);
require_once __DIR__ . '/../../includes/bootstrap.php';

// Discard any output generated during bootstrap (session headers, warnings)
ob_clean();

header('Content-Type: application/json; charset=utf-8');
mobileCors();

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { ob_end_clean(); http_response_code(204); exit; }

// Convert PHP errors to exceptions so the catch block below surfaces them
set_error_handler(function (int $severity, string $msg, string $file, int $line): bool {
    if ($severity & error_reporting()) {
        throw new ErrorException($msg, 0, $severity, $file, $line);
    }
    return false;
});

try {

requireLogin();
$user = currentUser();
$uid  = (int)$user['id'];
$role = $user['role'];

$clinicalRoles = ['admin', 'doctor', 'app', 'nurse', 'ma'];
$isClinical    = in_array($role, $clinicalRoles, true);
$isPatient     = $role === 'patient';

// ── Greeting ────────────────────────────────────────────────────────────────
$h = (int)date('G');
$greeting = $h < 12 ? 'Good morning' : ($h < 17 ? 'Good afternoon' : 'Good evening');

// ── Helper: decrypt a name if PHI encryption is active ──────────────────────
// Returns empty string (not raw binary) if decryption fails, so json_encode
// never receives non-UTF-8 data.
function maybeDecrypt(string $val): string {
    if (empty($val)) return '';
    if (!class_exists('PHICrypto')) return $val;
    try {
        $dec = PHICrypto::decrypt($val);
        // Reject binary/non-UTF-8 results
        return mb_detect_encoding($dec, 'UTF-8', true) !== false ? $dec : '';
    } catch (Throwable) {
        return '';
    }
}

// ════════════════════════════════════════════════════════════════════════════
// CLINICAL STAFF DASHBOARD
// ════════════════════════════════════════════════════════════════════════════
if ($isClinical) {

    // ── Stats ────────────────────────────────────────────────────────────────
    $patientCount = (int)(DB::queryOne(
        "SELECT COUNT(*) c FROM users WHERE role='patient' AND is_active=1"
    )['c'] ?? 0);

    $unreadAlerts = (int)(DB::queryOne(
        'SELECT COUNT(*) c FROM alerts WHERE is_read = 0'
    )['c'] ?? 0);

    $today = date('Y-m-d');
    $todayApptCount = (int)(DB::queryOne(
        "SELECT COUNT(*) c FROM appointments
         WHERE DATE(scheduled_at) = ? AND doctor_id = ? AND status != 'cancelled'",
        [$today, $uid]
    )['c'] ?? 0);

    $unreadMessages = MessageService::unreadCount($uid);

    // Critical vs warning split
    $criticalAlerts = (int)(DB::queryOne(
        "SELECT COUNT(*) c FROM alerts WHERE is_read=0 AND type='critical'"
    )['c'] ?? 0);

    // ── Recent unread alerts (all patients, latest 6) ────────────────────────
    $recentAlerts = DB::query(
        "SELECT a.id, a.patient_id, a.type, a.metric, a.value, a.message, a.created_at,
                u.full_name AS patient_name
         FROM alerts a
         JOIN users u ON u.id = a.patient_id
         WHERE a.is_read = 0
         ORDER BY a.type = 'critical' DESC, a.created_at DESC
         LIMIT 6"
    );
    foreach ($recentAlerts as &$a) {
        $a['patient_name'] = maybeDecrypt($a['patient_name']);
    }
    unset($a);

    // ── Today's appointments ─────────────────────────────────────────────────
    $todayAppts = AppointmentService::forDoctor($uid, $today);
    foreach ($todayAppts as &$ap) {
        $ap['patient_name'] = maybeDecrypt($ap['patient_name'] ?? '');
    }
    unset($ap);

    // ── Active tasks ─────────────────────────────────────────────────────────
    $activeTasks  = array_slice(TaskService::forUser($uid, 'active'), 0, 5);
    $overdueTasks = TaskService::overdue($uid);

    // ── Patients with open alerts (highlights) ────────────────────────────────
    $highlights = DB::query(
        "SELECT u.id, u.full_name, pp.date_of_birth,
                COUNT(a.id) AS alert_count,
                SUM(a.type='critical') AS critical_count
         FROM users u
         JOIN alerts a ON a.patient_id = u.id AND a.is_read = 0
         LEFT JOIN patient_profiles pp ON pp.user_id = u.id
         WHERE u.role = 'patient'
         GROUP BY u.id, pp.date_of_birth
         ORDER BY critical_count DESC, alert_count DESC
         LIMIT 5"
    );
    foreach ($highlights as &$h2) {
        $h2['full_name'] = maybeDecrypt($h2['full_name']);
    }
    unset($h2);

    $payload = [
        'ok'       => true,
        'greeting' => $greeting,
        'role'     => $role,
        'stats'    => [
            'patient_count'    => $patientCount,
            'unread_alerts'    => $unreadAlerts,
            'critical_alerts'  => $criticalAlerts,
            'today_appts'      => $todayApptCount,
            'unread_messages'  => $unreadMessages,
        ],
        'recent_alerts'       => $recentAlerts,
        'today_appointments'  => $todayAppts,
        'active_tasks'        => $activeTasks,
        'overdue_task_count'  => count($overdueTasks),
        'patient_highlights'  => $highlights,
    ];
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($json === false) {
        echo json_encode(['ok' => false, 'error' => 'JSON encode failed: ' . json_last_error_msg()]);
    } else {
        echo $json;
    }
    exit;
}

// ════════════════════════════════════════════════════════════════════════════
// PATIENT DASHBOARD
// ════════════════════════════════════════════════════════════════════════════
if ($isPatient) {

    // ── Latest vitals ────────────────────────────────────────────────────────
    $latestVital = DB::queryOne(
        'SELECT * FROM vitals WHERE patient_id = ? ORDER BY recorded_at DESC LIMIT 1',
        [$uid]
    );

    // ── Stats ────────────────────────────────────────────────────────────────
    $unreadAlerts = (int)(DB::queryOne(
        'SELECT COUNT(*) c FROM alerts WHERE patient_id = ? AND is_read = 0',
        [$uid]
    )['c'] ?? 0);

    $upcomingApptCount = (int)(DB::queryOne(
        "SELECT COUNT(*) c FROM appointments
         WHERE patient_id = ? AND status IN ('pending','confirmed')
           AND scheduled_at >= NOW()",
        [$uid]
    )['c'] ?? 0);

    // ── Recent alerts ────────────────────────────────────────────────────────
    $recentAlerts = DB::query(
        'SELECT id, type, metric, value, message, is_read, created_at
         FROM alerts WHERE patient_id = ? AND is_read = 0
         ORDER BY type = "critical" DESC, created_at DESC LIMIT 5',
        [$uid]
    );

    // ── Upcoming appointments (next 3) ───────────────────────────────────────
    $upcomingAppts = AppointmentService::forPatient(
        $uid,
        date('Y-m-d H:i:s'),
        date('Y-m-d H:i:s', strtotime('+60 days'))
    );
    $upcomingAppts = array_slice($upcomingAppts, 0, 3);
    foreach ($upcomingAppts as &$ap) {
        $ap['doctor_name'] = maybeDecrypt($ap['doctor_name'] ?? '');
    }
    unset($ap);

    // ── Due questionnaires ───────────────────────────────────────────────────
    $dueQuestionnaires = QuestionnaireService::getDueForPatient($uid);

    // ── Active tasks ─────────────────────────────────────────────────────────
    $activeTasks = array_slice(TaskService::forUser($uid, 'active'), 0, 5);

    $payload = [
        'ok'                => true,
        'greeting'          => $greeting,
        'role'              => $role,
        'stats'             => [
            'unread_alerts'       => $unreadAlerts,
            'upcoming_appts'      => $upcomingApptCount,
        ],
        'latest_vitals'         => $latestVital,
        'recent_alerts'         => $recentAlerts,
        'upcoming_appointments' => $upcomingAppts,
        'due_questionnaires'    => $dueQuestionnaires,
        'active_tasks'          => $activeTasks,
    ];
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($json === false) {
        echo json_encode(['ok' => false, 'error' => 'JSON encode failed: ' . json_last_error_msg()]);
    } else {
        echo $json;
    }
    exit;
}

// Unrecognised role
echo json_encode(['ok' => false, 'error' => 'Unsupported role: ' . ($role ?? 'null')]);

} catch (Throwable $e) {
    // Surface the exact error so we can diagnose it
    ob_clean();
    echo json_encode([
        'ok'    => false,
        'error' => $e->getMessage() . ' — ' . basename($e->getFile()) . ':' . $e->getLine(),
    ]);
}
