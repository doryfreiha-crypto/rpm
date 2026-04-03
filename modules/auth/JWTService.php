<?php
/**
 * JWTService — Stateless HS256 JSON Web Token implementation.
 *
 * No external libraries required.  Tokens are signed with HMAC-SHA256 using
 * the JWT_SECRET constant defined in config/app.php.
 *
 * Typical payload structure issued by this app:
 *   {
 *     "sub":       <int>    user ID,
 *     "role":      <string> role key,
 *     "email":     <string>,
 *     "full_name": <string>,
 *     "iat":       <int>    issued-at (Unix),
 *     "exp":       <int>    expiry    (Unix)
 *   }
 */
class JWTService
{
    // ── Encoding helpers ──────────────────────────────────────────────────────

    private static function b64Encode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function b64Decode(string $data): string
    {
        // Restore padding
        $pad  = strlen($data) % 4;
        $data = $pad ? $data . str_repeat('=', 4 - $pad) : $data;
        return base64_decode(strtr($data, '-_', '+/'));
    }

    // ── Token creation ────────────────────────────────────────────────────────

    /**
     * Issue a signed JWT for the given user array.
     *
     * @param array $user  Must contain at least: id, role, email, full_name
     * @param int   $ttl   Seconds until expiry (defaults to JWT_TTL_SECONDS)
     */
    public static function issue(array $user, int $ttl = 0): string
    {
        $ttl = $ttl > 0 ? $ttl : JWT_TTL_SECONDS;
        $now = time();

        $header  = self::b64Encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $payload = self::b64Encode(json_encode([
            'sub'       => (int)$user['id'],
            'role'      => $user['role'],
            'email'     => $user['email'],
            'full_name' => $user['full_name'],
            'iat'       => $now,
            'exp'       => $now + $ttl,
        ]));

        $sig = self::b64Encode(
            hash_hmac('sha256', "{$header}.{$payload}", JWT_SECRET, true)
        );

        return "{$header}.{$payload}.{$sig}";
    }

    // ── Token verification ────────────────────────────────────────────────────

    /**
     * Verify a token string and return its payload, or null on any failure.
     * Checks: structure, signature, expiry.
     *
     * @return array|null  Decoded payload or null
     */
    public static function verify(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }

        [$header, $payload, $sig] = $parts;

        // Constant-time signature check
        $expected = self::b64Encode(
            hash_hmac('sha256', "{$header}.{$payload}", JWT_SECRET, true)
        );
        if (!hash_equals($expected, $sig)) {
            return null;
        }

        $data = json_decode(self::b64Decode($payload), true);
        if (!is_array($data)) {
            return null;
        }

        // Expiry check
        if (isset($data['exp']) && $data['exp'] < time()) {
            return null;
        }

        return $data;
    }

    // ── Request helper ────────────────────────────────────────────────────────

    /**
     * Extract and verify the Bearer token from the current HTTP request.
     * Returns the decoded payload or null if absent / invalid.
     */
    public static function fromRequest(): ?array
    {
        // Standard Authorization header
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';

        // Some PHP/Apache setups expose it differently
        if (!$header && function_exists('getallheaders')) {
            $headers = array_change_key_case(getallheaders(), CASE_LOWER);
            $header  = $headers['authorization'] ?? '';
        }

        if (!str_starts_with($header, 'Bearer ')) {
            return null;
        }

        return self::verify(substr($header, 7));
    }

    /**
     * True when the current request carries a valid JWT bearer token.
     */
    public static function isJwtRequest(): bool
    {
        return self::fromRequest() !== null;
    }

    // ── User hydration ────────────────────────────────────────────────────────

    /**
     * Build a minimal user array from a JWT payload — suitable as a drop-in
     * for the session `$_SESSION['user']` shape used throughout the app.
     * Re-fetches privacy_accepted_at and must_change_password from DB so that
     * compliance gates still apply to mobile users.
     */
    public static function userFromPayload(array $payload): ?array
    {
        $row = DB::queryOne(
            'SELECT id, role, email, full_name, avatar,
                    is_active, must_change_password, privacy_accepted_at,
                    password_changed_at
               FROM users WHERE id = ? AND is_active = 1 LIMIT 1',
            [(int)$payload['sub']]
        );

        if (!$row) {
            return null;
        }

        return $row;
    }
}
