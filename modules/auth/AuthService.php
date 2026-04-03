<?php
/**
 * AuthService
 *
 * Handles login, logout, registration, and password management with:
 *  - Brute-force / lockout protection  (HIPAA §164.312(a)(2)(iv))
 *  - Strong-password enforcement        (HIPAA §164.312(d))
 *  - Full audit trail                   (HIPAA §164.312(b))
 *  - GDPR consent recording             (GDPR Art.7)
 */
class AuthService
{
    // ── Login ─────────────────────────────────────────────────────────────

    /**
     * Attempt to authenticate a user.
     *
     * @return true on success
     * @return string  error message on failure
     */
    public static function login(string $email, string $password): true|string
    {
        $email = strtolower(trim($email));
        $ip    = clientIp();

        // 1. Check IP-level rate limit (100 attempts / 15 min from same IP)
        $ipCount = DB::queryOne(
            'SELECT COUNT(*) c FROM login_attempts
              WHERE ip_address = ? AND success = 0
                AND created_at > DATE_SUB(NOW(), INTERVAL ? SECOND)',
            [$ip, LOGIN_WINDOW_SECS]
        )['c'] ?? 0;
        if ($ipCount >= 100) {
            auditLog('login_ip_blocked', 'users', 0, ['ip' => $ip, 'email' => $email], 'denied');
            return 'Too many login attempts from this location. Please try again later.';
        }

        // 2. Load user
        $user = DB::queryOne(
            'SELECT id, role, full_name, email, password_hash, avatar,
                    is_active, failed_login_count, locked_until,
                    must_change_password, privacy_accepted_at
               FROM users WHERE email = ? LIMIT 1',
            [$email]
        );

        // 3. Account lockout check
        if ($user && !empty($user['locked_until'])) {
            $remaining = strtotime($user['locked_until']) - time();
            if ($remaining > 0) {
                self::recordAttempt($email, $ip, false);
                auditLog('login_locked', 'users', (int)$user['id'],
                    ['locked_until' => $user['locked_until']], 'denied');
                $mins = ceil($remaining / 60);
                return "Account locked. Try again in {$mins} minute(s).";
            }
            // Lockout expired — reset counters
            DB::execute('UPDATE users SET failed_login_count=0, locked_until=NULL WHERE id=?',
                [$user['id']]);
        }

        // 4. Verify credentials
        if (!$user || !$user['is_active'] || !password_verify($password, $user['password_hash'])) {
            self::recordAttempt($email, $ip, false);

            if ($user) {
                $fails = (int)$user['failed_login_count'] + 1;
                if ($fails >= MAX_LOGIN_ATTEMPTS) {
                    $lockUntil = date('Y-m-d H:i:s', time() + LOCKOUT_DURATION_SECS);
                    DB::execute(
                        'UPDATE users SET failed_login_count=?, locked_until=? WHERE id=?',
                        [$fails, $lockUntil, $user['id']]
                    );
                    auditLog('login_lockout', 'users', (int)$user['id'],
                        ['attempts' => $fails, 'locked_until' => $lockUntil], 'failure');
                    $mins = ceil(LOCKOUT_DURATION_SECS / 60);
                    return "Account locked after {$fails} failed attempts. Try again in {$mins} minutes.";
                }
                DB::execute('UPDATE users SET failed_login_count=? WHERE id=?',
                    [$fails, $user['id']]);
                $remaining = MAX_LOGIN_ATTEMPTS - $fails;
                auditLog('login_failure', 'users', (int)$user['id'],
                    ['attempt' => $fails], 'failure');
                return "Invalid credentials. {$remaining} attempt(s) remaining before lockout.";
            }

            auditLog('login_unknown_email', 'users', 0,
                ['email' => $email], 'failure');
            return 'Invalid email or password.';
        }

        // 5. Successful login
        self::recordAttempt($email, $ip, true);

        // Rehash if cost changed
        if (password_needs_rehash($user['password_hash'], PASSWORD_BCRYPT, ['cost' => BCRYPT_COST])) {
            $newHash = password_hash($password, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
            DB::execute('UPDATE users SET password_hash=? WHERE id=?', [$newHash, $user['id']]);
        }

        // Reset lockout counters, record login metadata
        DB::execute(
            'UPDATE users SET failed_login_count=0, locked_until=NULL,
                              last_login_at=NOW(), last_ip=?
             WHERE id=?',
            [$ip, $user['id']]
        );

        unset($user['password_hash']);
        session_regenerate_id(true);
        $_SESSION['user']            = $user;
        $_SESSION['_last_activity']  = time();
        $_SESSION['_fp']             = sessionFingerprint();

        auditLog('login', 'users', (int)$user['id'], ['role' => $user['role']], 'success');
        return true;
    }

    /**
     * Authenticate for mobile/API clients.
     *
     * Identical to login() in all validation and audit logic, but does NOT
     * create a PHP session.  Instead it just stores the user in $_SESSION
     * temporarily so the caller (api/mobile/login.php) can read it to issue
     * a JWT, then immediately destroys the session.
     *
     * @return true|string  true on success, error message on failure
     */
    public static function mobileLogin(string $email, string $password): true|string
    {
        // Reuse the full web login (brute-force, lockout, audit, rehash).
        // This temporarily creates a session which the caller will destroy.
        return self::login($email, $password);
    }

    // ── Logout ────────────────────────────────────────────────────────────

    public static function logout(): void {
        auditLog('logout', 'users', (int)(currentUser()['id'] ?? 0));
        session_unset();
        session_destroy();
    }

    // ── Register ──────────────────────────────────────────────────────────

    /**
     * @param array $data  Validated user data (password is plain-text here)
     * @return int   new user ID
     * @return false on duplicate email
     * @return array of error strings on policy violation
     */
    public static function register(array $data): int|false|array
    {
        $email    = strtolower(trim($data['email']));
        $password = $data['password'] ?? '';

        // Password policy
        $pwErrors = validatePasswordStrength($password);
        if ($pwErrors) return $pwErrors;

        $exists = DB::queryOne('SELECT id FROM users WHERE email=?', [$email]);
        if ($exists) return false;

        $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);

        DB::beginTransaction();
        try {
            $userId = (int) DB::insert(
                'INSERT INTO users
                   (role, full_name, email, password_hash, phone, password_changed_at)
                 VALUES (?,?,?,?,?,NOW())',
                [$data['role'], $data['full_name'], $email, $hash, $data['phone'] ?? null]
            );

            if ($data['role'] === 'patient') {
                DB::execute(
                    'INSERT INTO patient_profiles
                       (user_id, date_of_birth, gender, conditions, assigned_doctor)
                     VALUES (?,?,?,?,?)',
                    [$userId, $data['dob'] ?? null, $data['gender'] ?? null,
                     $data['conditions'] ?? null, $data['doctor_id'] ?? null]
                );
                DB::execute('INSERT INTO alert_thresholds (patient_id) VALUES (?)', [$userId]);
            } elseif ($data['role'] === 'doctor') {
                DB::execute(
                    'INSERT INTO doctor_profiles (user_id, specialty, license_number, hospital)
                     VALUES (?,?,?,?)',
                    [$userId, $data['specialty'] ?? null, $data['license'] ?? null, $data['hospital'] ?? null]
                );
            } elseif (in_array($data['role'], STAFF_PROFILE_ROLES, true)) {
                DB::execute(
                    'INSERT INTO staff_profiles
                       (user_id, title, license_number, npi_number, specialty, department, hospital)
                     VALUES (?,?,?,?,?,?,?)',
                    [
                        $userId,
                        $data['title']      ?? null,
                        $data['license']    ?? null,
                        $data['npi']        ?? null,
                        $data['specialty']  ?? null,
                        $data['department'] ?? null,
                        $data['hospital']   ?? null,
                    ]
                );
            }

            DB::commit();
            auditLog('register', 'users', $userId, ['role' => $data['role']]);
            return $userId;
        } catch (Throwable $e) {
            DB::rollback();
            error_log('AuthService::register: ' . $e->getMessage());
            return false;
        }
    }

    // ── Change password ───────────────────────────────────────────────────

    public static function changePassword(int $userId, string $current, string $new): true|array
    {
        $user = DB::queryOne('SELECT password_hash FROM users WHERE id=?', [$userId]);
        if (!$user || !password_verify($current, $user['password_hash'])) {
            return ['Current password is incorrect.'];
        }

        $errors = validatePasswordStrength($new);
        if ($errors) return $errors;

        $hash = password_hash($new, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
        DB::execute(
            'UPDATE users SET password_hash=?, password_changed_at=NOW(),
                              must_change_password=0 WHERE id=?',
            [$hash, $userId]
        );
        auditLog('password_change', 'users', $userId);
        return true;
    }

    // ── Admin: force-reset another user's password ────────────────────────

    public static function adminResetPassword(int $targetUserId, string $newPassword): true|array
    {
        $errors = validatePasswordStrength($newPassword);
        if ($errors) return $errors;

        $hash = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
        DB::execute(
            'UPDATE users SET password_hash=?, password_changed_at=NOW(),
                              must_change_password=1, failed_login_count=0, locked_until=NULL
             WHERE id=?',
            [$hash, $targetUserId]
        );
        auditLog('admin_password_reset', 'users', $targetUserId,
            ['by' => currentUser()['id'] ?? null]);
        return true;
    }

    // ── Password expiry check ─────────────────────────────────────────────

    /**
     * Returns true when the user's password age exceeds PASSWORD_MAX_AGE_DAYS.
     * Uses password_changed_at; falls back to created_at if not set.
     * HIPAA §164.308(a)(5)(ii)(D) — password management
     */
    public static function isPasswordExpired(array $user): bool
    {
        if (!defined('PASSWORD_MAX_AGE_DAYS') || PASSWORD_MAX_AGE_DAYS <= 0) return false;

        $changed = $user['password_changed_at'] ?? $user['created_at'] ?? null;
        if (!$changed) return false;

        $ageDays = (time() - strtotime($changed)) / 86400;
        return $ageDays > PASSWORD_MAX_AGE_DAYS;
    }

    // ── Admin: unlock account ─────────────────────────────────────────────

    public static function unlockAccount(int $userId): void {
        DB::execute(
            'UPDATE users SET failed_login_count=0, locked_until=NULL WHERE id=?',
            [$userId]
        );
        auditLog('admin_unlock', 'users', $userId, ['by' => currentUser()['id'] ?? null]);
    }

    // ── Consent recording (GDPR Art.7) ────────────────────────────────────

    public static function recordConsent(int $userId, string $type = 'privacy_policy'): void {
        DB::execute(
            'INSERT INTO user_consents (user_id, consent_type, ip_address, user_agent)
             VALUES (?,?,?,?)',
            [$userId, $type, clientIp(),
             substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500)]
        );
        if ($type === 'privacy_policy') {
            DB::execute('UPDATE users SET privacy_accepted_at=NOW() WHERE id=?', [$userId]);
        }
        auditLog('consent_recorded', 'user_consents', $userId, ['type' => $type]);
    }

    // ── Forgot / Reset password (token-based) ────────────────────────────

    /**
     * Issue a password-reset token and email it.
     *
     * Always returns the same generic message to the caller to prevent
     * email enumeration — the token is returned only in dev mode.
     *
     * @return array ['sent' => bool, 'token' => string|null (dev only)]
     */
    public static function forgotPassword(string $email): array
    {
        $email = strtolower(trim($email));
        $user  = DB::queryOne(
            'SELECT id, full_name, email FROM users WHERE email=? AND is_active=1 LIMIT 1',
            [$email]
        );

        if (!$user) {
            // Don't reveal whether the address exists
            auditLog('password_reset_request', 'users', 0,
                ['email' => $email, 'found' => false], 'info');
            return ['sent' => false, 'token' => null];
        }

        // Invalidate any outstanding tokens for this user
        DB::execute(
            "UPDATE password_resets SET used_at=NOW()
              WHERE user_id=? AND used_at IS NULL",
            [$user['id']]
        );

        $token   = bin2hex(random_bytes(32));
        $expires = date('Y-m-d H:i:s', time() + 3600); // 1 hour

        DB::execute(
            'INSERT INTO password_resets (user_id, token, expires_at, ip_address)
             VALUES (?,?,?,?)',
            [$user['id'], $token, $expires, clientIp()]
        );

        $url     = APP_URL . '/public/reset_password.php?token=' . $token;
        $subject = APP_NAME . ' — Password Reset Request';
        $body    = "Dear {$user['full_name']},\n\n"
            . "A password reset was requested for your account.\n\n"
            . "Click the link below to set a new password:\n\n"
            . "  {$url}\n\n"
            . "This link expires in 1 hour. After that, you will need to request a new one.\n\n"
            . "If you did NOT request this reset, please ignore this email.\n"
            . "Your account remains secure.\n\n"
            . "— " . APP_NAME . "\n\n"
            . "SECURITY NOTICE: Never share this link with anyone, "
            . "including " . APP_NAME . " staff.";

        $headers = implode("\r\n", [
            'From: ' . MAIL_FROM_NAME . ' <' . MAIL_FROM . '>',
            'Reply-To: ' . MAIL_FROM,
            'Content-Type: text/plain; charset=UTF-8',
        ]);

        $sent = @mail($user['email'], $subject, $body, $headers);

        auditLog('password_reset_request', 'users', (int)$user['id'],
            ['email' => $user['email'], 'email_sent' => $sent], 'info');

        return [
            'sent'  => $sent,
            'token' => (APP_ENV === 'development') ? $token : null,
            'url'   => (APP_ENV === 'development') ? $url   : null,
        ];
    }

    /**
     * Consume a reset token and set the new password.
     *
     * @return true    on success
     * @return string  error message
     */
    public static function resetPassword(string $token, string $newPassword): true|string
    {
        $reset = DB::queryOne(
            'SELECT pr.*, u.email FROM password_resets pr
               JOIN users u ON u.id = pr.user_id
              WHERE pr.token=? AND pr.used_at IS NULL
              LIMIT 1',
            [$token]
        );

        if (!$reset) return 'This reset link is invalid or has already been used.';

        if (strtotime($reset['expires_at']) < time()) {
            return 'This reset link has expired. Please request a new one.';
        }

        $errors = validatePasswordStrength($newPassword);
        if ($errors) return implode(' ', $errors);

        $hash = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);

        DB::beginTransaction();
        try {
            DB::execute(
                'UPDATE users
                    SET password_hash=?, password_changed_at=NOW(),
                        must_change_password=0,
                        failed_login_count=0, locked_until=NULL
                  WHERE id=?',
                [$hash, (int)$reset['user_id']]
            );
            DB::execute(
                'UPDATE password_resets SET used_at=NOW() WHERE token=?',
                [$token]
            );
            DB::commit();
        } catch (Throwable $e) {
            DB::rollback();
            error_log('AuthService::resetPassword: ' . $e->getMessage());
            return 'An unexpected error occurred. Please try again.';
        }

        auditLog('password_reset', 'users', (int)$reset['user_id'],
            ['method' => 'email_token']);
        return true;
    }

    // ── Private helpers ───────────────────────────────────────────────────

    private static function recordAttempt(string $identifier, string $ip, bool $success): void {
        try {
            DB::execute(
                'INSERT INTO login_attempts (identifier, ip_address, success) VALUES (?,?,?)',
                [$identifier, $ip, $success ? 1 : 0]
            );
            // Prune old attempts (keep last 30 days)
            DB::execute(
                'DELETE FROM login_attempts WHERE created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)'
            );
        } catch (Throwable) {}
    }
}
