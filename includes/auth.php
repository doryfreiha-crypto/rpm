<?php
// includes/auth.php

// ── JWT-aware user resolution ─────────────────────────────────────────────
// Per-request cache so the JWT is only verified once per request.
$_jwtUser = null;

/**
 * Resolve the current user from either a JWT Bearer token (mobile/API)
 * or a PHP session (web).  JWT takes priority when the Authorization header
 * is present so that API endpoints work without sessions.
 */
function currentUser(): ?array
{
    global $_jwtUser;

    // 1. Return already-resolved JWT user (cached for this request)
    if ($_jwtUser !== null) {
        return $_jwtUser;
    }

    // 2. Try JWT bearer token (mobile app / API clients)
    $payload = JWTService::fromRequest();
    if ($payload !== null) {
        $user = JWTService::userFromPayload($payload);
        if ($user) {
            $_jwtUser = $user;
            return $_jwtUser;
        }
    }

    // 3. Fall back to session (web browser)
    return $_SESSION['user'] ?? null;
}

function isLoggedIn(): bool
{
    return currentUser() !== null;
}

/**
 * True when the current request is authenticated via JWT (not session).
 * Used to skip CSRF and session-specific gates for mobile API calls.
 */
function isJwtAuth(): bool
{
    global $_jwtUser;
    // Trigger resolution if not done yet
    currentUser();
    return $_jwtUser !== null;
}

function requireLogin(): void {
    if (!isLoggedIn()) {
        if (isApiRequest()) {
            apiAbort(401, 'Not authenticated. Please log in.');
        }
        // Store intended URL so we can redirect back after login / terms ack
        $_SESSION['_intended'] = $_SERVER['REQUEST_URI'] ?? '';
        redirect('/public/login.php');
    }

    $user    = currentUser();
    $script  = basename($_SERVER['PHP_SELF'] ?? '');

    // Mobile / JWT clients skip web-only gates (terms ack, password redirect)
    // because these flows are handled inside the mobile app UI.
    if (isJwtAuth()) {
        return;
    }

    // Enforce terms acknowledgment gate (HIPAA §164.312(d), GDPR Art.7)
    if (empty($user['privacy_accepted_at']) && $script !== 'terms_ack.php') {
        if (isApiRequest()) {
            apiAbort(403, 'Terms not yet accepted. Please complete onboarding first.');
        }
        redirect('/public/terms_ack.php');
    }

    // Enforce mandatory password change (HIPAA §164.312(d))
    if (!empty($user['must_change_password'])
        && !in_array($script, ['change_password.php', 'logout.php'], true)) {
        if (isApiRequest()) {
            apiAbort(403, 'Password change required. Please update your password first.');
        }
        redirect('/public/change_password.php');
    }

    // Enforce password expiry (HIPAA §164.308(a)(5)(ii)(D))
    if (!in_array($script, ['change_password.php', 'logout.php'], true)
        && AuthService::isPasswordExpired($user)) {
        // Mark must_change_password so all subsequent checks catch it too
        DB::execute('UPDATE users SET must_change_password = 1 WHERE id = ?', [(int)$user['id']]);
        $_SESSION['user']['must_change_password'] = 1;
        $_SESSION['_pw_expired'] = true;
        if (isApiRequest()) {
            apiAbort(403, 'Your password has expired. Please update it to continue.');
        }
        redirect('/public/change_password.php');
    }
}

function requireRole(string ...$roles): void {
    requireLogin();
    $user = currentUser();
    if (!in_array($user['role'], $roles, true)) {
        http_response_code(403);
        die('Access denied.');
    }
}

function isRole(string $role): bool {
    return (currentUser()['role'] ?? '') === $role;
}

/** True for any role that can access patient clinical data. */
function isClinician(): bool {
    return in_array(currentUser()['role'] ?? '', CLINICIAN_ROLES, true);
}

/** True for roles that can acknowledge alerts and document events. */
function isProvider(): bool {
    return in_array(currentUser()['role'] ?? '', PROVIDER_ROLES, true);
}

// ── CSRF ────────────────────────────────────────────────────────
function csrfToken(): string {
    if (empty($_SESSION[CSRF_TOKEN_KEY])) {
        $_SESSION[CSRF_TOKEN_KEY] = bin2hex(random_bytes(32));
    }
    return $_SESSION[CSRF_TOKEN_KEY];
}

function csrfField(): string {
    return '<input type="hidden" name="_csrf" value="' . htmlspecialchars(csrfToken()) . '">';
}

function verifyCsrf(): void {
    // JWT bearer tokens provide inherent CSRF protection because they are sent
    // in the Authorization header (not a cookie), so cross-site requests cannot
    // include them.  Skip the CSRF check for JWT-authenticated API requests.
    if (isJwtAuth()) {
        return;
    }

    $token = $_POST[CSRF_TOKEN_KEY] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!hash_equals(csrfToken(), $token)) {
        http_response_code(403);
        die('CSRF token mismatch.');
    }
}
