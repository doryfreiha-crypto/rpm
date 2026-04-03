<?php
/**
 * security.php — HIPAA / HITECH / GDPR security middleware.
 *
 * Included early in bootstrap.php.  Handles:
 *   • HTTP security headers
 *   • Session fingerprint validation (IP + UA binding)
 *   • PHI page cache-control headers
 */

// ── 1. Security response headers ──────────────────────────────────────────
// (GDPR Art.25/32, HIPAA §164.312(e))
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('X-XSS-Protection: 1; mode=block');
header('Referrer-Policy: strict-origin-when-cross-origin');

// Teleconsult join page needs camera/mic access and a Daily.co iframe
$_isTeleconsultJoin = defined('TELECONSULT_JOIN_PAGE') && TELECONSULT_JOIN_PAGE;
// Messages page needs microphone access for voice messages
$_isMessagesPage    = defined('MESSAGES_PAGE') && MESSAGES_PAGE;

if ($_isTeleconsultJoin) {
    header('Permissions-Policy: camera=(self "https://*.daily.co"), microphone=(self "https://*.daily.co"), fullscreen=(self "https://*.daily.co"), display-capture=(self "https://*.daily.co"), picture-in-picture=(self "https://*.daily.co")');
} elseif ($_isMessagesPage) {
    header('Permissions-Policy: camera=(), microphone=(self), geolocation=()');
} else {
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
}

// Force no-cache on every authenticated page so browsers never store PHI (HIPAA §164.312(b))
header('Cache-Control: no-store, no-cache, must-revalidate, private');
header('Pragma: no-cache');

// HSTS — set when over HTTPS, including behind ngrok / proxy (X-Forwarded-Proto)
if (defined('IS_HTTPS') && IS_HTTPS) {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}

// ── Content-Security-Policy ────────────────────────────────────────────────
// 'self' covers both direct access and ngrok tunnel (same origin from the browser's perspective).
// External services: OneSignal (push), Google Fonts, Daily.co (video).
// CDN loads the SDK; api.* hosts JSONP sync callbacks — both must be allowed in script-src.
$_onesignalSrc   = 'https://cdn.onesignal.com';
$_onesignalScript = 'https://cdn.onesignal.com https://*.onesignal.com';
$_onesignalApi   = 'https://onesignal.com https://*.onesignal.com wss://*.onesignal.com';

if ($_isTeleconsultJoin) {
    $csp = implode('; ', [
        "default-src 'self' https://*.daily.co",
        "script-src 'self' 'unsafe-inline' https://*.daily.co {$_onesignalScript}",
        "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://*.daily.co",
        "font-src 'self' https://fonts.gstatic.com https://*.daily.co",
        "img-src 'self' data: https://*.daily.co",
        "connect-src 'self' https://api.daily.co https://*.daily.co wss://*.daily.co {$_onesignalApi}",
        "frame-src https://*.daily.co",
        "media-src 'self' blob: mediastream: https://*.daily.co",
        "worker-src 'self' blob: https://*.daily.co",
        "frame-ancestors 'none'",
        "form-action 'self'",
    ]);
} elseif ($_isMessagesPage) {
    $csp = implode('; ', [
        "default-src 'self'",
        "script-src 'self' 'unsafe-inline' {$_onesignalScript}",
        "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
        "font-src 'self' https://fonts.gstatic.com",
        "img-src 'self' data: blob:",
        "connect-src 'self' {$_onesignalApi}",
        "media-src 'self' blob: mediastream:",
        "worker-src 'self' {$_onesignalSrc}",
        "frame-ancestors 'none'",
        "form-action 'self'",
    ]);
} else {
    $csp = implode('; ', [
        "default-src 'self'",
        "script-src 'self' 'unsafe-inline' {$_onesignalScript}",
        "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
        "font-src 'self' https://fonts.gstatic.com",
        "img-src 'self' data:",
        "connect-src 'self' {$_onesignalApi}",
        "worker-src 'self' {$_onesignalSrc}",
        "frame-ancestors 'none'",
        "form-action 'self'",
    ]);
}
header("Content-Security-Policy: {$csp}");

// ── 2. Session fingerprint (IP + User-Agent hash) ─────────────────────────
// Detects session hijacking / fixation  (HIPAA §164.312(d))
// Uses clientIp() so the real client IP is used even behind ngrok / reverse proxy.
function sessionFingerprint(): string {
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    // Behind a reverse proxy (ngrok, load balancer) the forwarded IP can change
    // between requests as traffic is routed through different edge nodes.
    // In that case we bind only to User-Agent to avoid false hijack detections.
    // On a direct connection (no proxy headers) we also bind to IP for stronger security.
    $behindProxy = !empty($_SERVER['HTTP_X_FORWARDED_FOR'])
                || !empty($_SERVER['HTTP_X_REAL_IP'])
                || !empty($_SERVER['HTTP_CF_CONNECTING_IP']);
    $ip = $behindProxy ? 'proxy' : (clientIp());
    return hash('sha256', $ip . '|' . substr($ua, 0, 200));
}

/**
 * True when the current request is an API/AJAX call that expects JSON.
 * Used to return JSON errors instead of HTML redirects.
 */
function isApiRequest(): bool {
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    // /api/ paths always expect JSON
    if (strpos($uri, '/api/') !== false) return true;
    // Explicit header set by fetch() calls in this app
    if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest') return true;
    return false;
}

/** Terminate an API request with a JSON error and HTTP status code. */
function apiAbort(int $status, string $message): never {
    ob_clean(); // discard any buffered output
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'message' => $message]);
    exit;
}

function validateSessionFingerprint(): void {
    if (!isset($_SESSION['user'])) return;

    // First request after login: store fingerprint
    if (empty($_SESSION['_fp'])) {
        $_SESSION['_fp'] = sessionFingerprint();
        return;
    }

    // Subsequent requests: compare
    if (!hash_equals($_SESSION['_fp'], sessionFingerprint())) {
        // Possible hijack — destroy session and force re-login
        $suspectUserId = (int)($_SESSION['user']['id'] ?? 0);
        auditLog('session_hijack_detected', 'users',
            $suspectUserId,
            ['stored_fp' => $_SESSION['_fp'], 'current_fp' => sessionFingerprint()]
        );
        // Auto-log a security incident (HITECH §13402)
        try {
            DB::insert(
                'INSERT INTO security_incidents
                   (incident_type, title, severity, status, description, detected_at, hhs_deadline)
                 VALUES (?,?,?,?,?,NOW(), DATE_ADD(CURDATE(), INTERVAL 60 DAY))',
                [
                    'unauthorised_access',
                    'Possible Session Hijack Detected',
                    'high',
                    'open',
                    "Session fingerprint mismatch for user_id={$suspectUserId}. "
                    . "IP/UA change detected. Session destroyed and user forced to re-authenticate.",
                ]
            );
        } catch (Throwable) {}
        session_unset();
        session_destroy();
        if (isApiRequest()) {
            apiAbort(401, 'Session invalidated for security reasons. Please reload the page and log in again.');
        }
        header('Location: ' . APP_URL . '/public/login.php?reason=security');
        exit;
    }
}

// ── 3. Inactivity timeout check (server-side enforcement) ────────────────
// The JS client-side check is the UX layer; this is the enforcement layer.
// (HIPAA §164.312(a)(2)(iii))
function checkSessionInactivity(): void {
    if (!isset($_SESSION['user'])) return;

    $now      = time();
    $lastAct  = $_SESSION['_last_activity'] ?? $now;
    $idle     = $now - $lastAct;

    if ($idle > INACTIVITY_LOGOUT_SECS) {
        auditLog('session_timeout', 'users', (int)($_SESSION['user']['id'] ?? 0));
        session_unset();
        session_destroy();
        if (isApiRequest()) {
            apiAbort(401, 'Session timed out. Please reload the page and log in again.');
        }
        header('Location: ' . APP_URL . '/public/login.php?reason=timeout');
        exit;
    }

    // Update last-activity on every request that interacts with the app
    $_SESSION['_last_activity'] = $now;
}

// ── 4. Password strength validator ───────────────────────────────────────
// (HIPAA §164.312(d))
function validatePasswordStrength(string $password): array {
    $errors = [];
    if (strlen($password) < PASSWORD_MIN_LENGTH)
        $errors[] = 'Password must be at least ' . PASSWORD_MIN_LENGTH . ' characters.';
    if (!preg_match('/[A-Z]/', $password))
        $errors[] = 'Password must contain at least one uppercase letter.';
    if (!preg_match('/[a-z]/', $password))
        $errors[] = 'Password must contain at least one lowercase letter.';
    if (!preg_match('/[0-9]/', $password))
        $errors[] = 'Password must contain at least one number.';
    if (!preg_match('/[\W_]/', $password))
        $errors[] = 'Password must contain at least one special character.';
    return $errors;
}

// ── 5. Client IP helper (with proxy awareness) ───────────────────────────
function clientIp(): string {
    foreach (['HTTP_CF_CONNECTING_IP','HTTP_X_REAL_IP','HTTP_X_FORWARDED_FOR','REMOTE_ADDR'] as $key) {
        if (!empty($_SERVER[$key])) {
            return explode(',', $_SERVER[$key])[0];
        }
    }
    return '0.0.0.0';
}
