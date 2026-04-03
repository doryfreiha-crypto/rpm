<?php
// includes/helpers.php

// ── Role definitions ──────────────────────────────────────────────────────

/**
 * All supported roles with their display names and credential abbreviations.
 * Order matters for UI display (admin first, patient last).
 */
const ROLES = [
    'admin'     => ['label' => 'Administrator',              'abbr' => 'Admin',    'group' => 'admin'],
    'doctor'    => ['label' => 'Physician',                  'abbr' => 'MD/DO',    'group' => 'clinical'],
    'app'       => ['label' => 'Advanced Practice Provider', 'abbr' => 'NP/PA',    'group' => 'clinical'],
    'nurse'     => ['label' => 'Registered Nurse',           'abbr' => 'RN',       'group' => 'clinical'],
    'ma'        => ['label' => 'Medical Assistant',          'abbr' => 'MA',       'group' => 'clinical'],
    'patient'   => ['label' => 'Patient',                    'abbr' => 'Patient',  'group' => 'patient'],
];

/** Roles that can view and interact with patient clinical data */
const CLINICIAN_ROLES = ['admin', 'doctor', 'app', 'nurse', 'ma'];

/** Roles that can acknowledge alerts and document events */
const PROVIDER_ROLES = ['admin', 'doctor', 'app', 'nurse'];

/** Roles that have a staff_profiles record */
const STAFF_PROFILE_ROLES = ['nurse', 'app', 'ma'];

/** Roles that have a doctor_profiles record */
const DOCTOR_PROFILE_ROLES = ['doctor'];

/**
 * Human-readable label for a role key.
 */
function roleName(string $role): string {
    return ROLES[$role]['label'] ?? ucfirst($role);
}

/**
 * Short abbreviation (RN, NP/PA, etc.) for compact display.
 */
function roleAbbr(string $role): string {
    return ROLES[$role]['abbr'] ?? ucfirst($role);
}

function redirect(string $url): never {
    header('Location: ' . APP_URL . $url);
    exit;
}

function e(mixed $val): string {
    return htmlspecialchars((string)$val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function jsonResponse(mixed $data, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Set CORS headers for mobile API endpoints under /api/mobile/.
 * React Native apps send requests directly from the device (not a browser),
 * so we allow any origin.  The JWT in the Authorization header is the
 * real security boundary — not the origin.
 */
function mobileCors(): void {
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Authorization, Content-Type, Accept, X-Requested-With');
    header('Access-Control-Max-Age: 86400');
}

function flash(string $key, string $msg): void {
    $_SESSION['flash'][$key] = $msg;
}

function getFlash(string $key): ?string {
    $msg = $_SESSION['flash'][$key] ?? null;
    unset($_SESSION['flash'][$key]);
    return $msg;
}

function paginate(int $total, int $page, int $perPage = DEFAULT_PER_PAGE): array {
    $totalPages = max(1, (int)ceil($total / $perPage));
    $page       = max(1, min($page, $totalPages));
    return [
        'total'       => $total,
        'per_page'    => $perPage,
        'current'     => $page,
        'last'        => $totalPages,
        'offset'      => ($page - 1) * $perPage,
        'has_prev'    => $page > 1,
        'has_next'    => $page < $totalPages,
    ];
}

/**
 * Append an immutable audit record.
 * (HIPAA §164.312(b), GDPR Art.30)
 *
 * @param string $action    machine-readable verb (phi_access, login, delete, …)
 * @param string $entity    table / resource name
 * @param int    $entityId  primary key of the affected record
 * @param array  $detail    arbitrary extra context (serialised as JSON)
 * @param string $outcome   'success' | 'failure' | 'denied'
 */
function auditLog(
    string $action,
    string $entity   = '',
    int    $entityId = 0,
    array  $detail   = [],
    string $outcome  = 'success'
): void {
    try {
        $ua      = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500);
        $userId  = currentUser()['id'] ?? null;
        $ip      = clientIp();
        $now     = date('Y-m-d H:i:s');

        $newId = (int) DB::insert(
            'INSERT INTO audit_log
               (user_id, action, entity, entity_id, ip_address, user_agent, outcome, detail, created_at)
             VALUES (?,?,?,?,?,?,?,?,?)',
            [
                $userId,
                $action,
                $entity   ?: null,
                $entityId ?: null,
                $ip,
                $ua ?: null,
                $outcome,
                $detail ? json_encode($detail) : null,
                $now,
            ]
        );

        // Tamper-detection hash (HIPAA §164.312(b))
        if ($newId) {
            $raw  = implode('|', [$newId, $userId ?? '', $action, $entityId ?: '', $ip, $now]);
            $hash = hash('sha256', $raw);
            DB::execute('UPDATE audit_log SET row_hash = ? WHERE id = ?', [$hash, $newId]);
        }
    } catch (Throwable) { /* never let audit failure break the app */ }
}

function formatVitalStatus(string $metric, float $value, array $thresholds): string {
    $min = $thresholds[$metric . '_min'] ?? VITAL_DEFAULTS[$metric]['min'] ?? null;
    $max = $thresholds[$metric . '_max'] ?? VITAL_DEFAULTS[$metric]['max'] ?? null;
    if ($min !== null && $value < $min) return 'low';
    if ($max !== null && $value > $max) return 'high';
    return 'normal';
}
