<?php
/**
 * DailyService — wrapper around the Daily.co REST API.
 *
 * Rooms are created as "private" (token-only access) so no unauthenticated
 * participant can join — essential for HIPAA-compliant video consultations.
 *
 * Configuration (set via Admin → Settings → Video):
 *   daily_api_key  — API key from https://dashboard.daily.co/developers
 *   daily_domain   — your Daily subdomain (e.g. "myapp" → myapp.daily.co)
 */
class DailyService {

    private const API_BASE = 'https://api.daily.co/v1';

    // ── Configuration ──────────────────────────────────────────────────────

    public static function configured(): bool {
        return SettingsService::dailyConfigured();
    }

    /** Full prebuilt-UI URL for a room (without a meeting token). */
    public static function roomUrl(string $roomToken): string {
        return 'https://' . SettingsService::dailyDomain() . '.daily.co/rpm-' . $roomToken;
    }

    // ── API helpers ────────────────────────────────────────────────────────

    private static function request(string $method, string $path, array $data = []): array {
        $url = self::API_BASE . $path;
        $ch  = curl_init($url);

        $headers = [
            'Authorization: Bearer ' . SettingsService::dailyApiKey(),
            'Content-Type: application/json',
        ];

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        if (!empty($data)) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        }

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr  = curl_error($ch);
        curl_close($ch);

        if ($curlErr) {
            throw new RuntimeException("Daily.co request failed: {$curlErr}");
        }

        $decoded = json_decode($response, true) ?? [];

        if ($httpCode === 404) {
            throw new RuntimeException('daily_not_found');
        }

        if ($httpCode >= 400) {
            $msg = $decoded['error'] ?? ($decoded['info'] ?? $response);
            throw new RuntimeException("Daily.co API error {$httpCode}: {$msg}");
        }

        return $decoded;
    }

    // ── Room management ────────────────────────────────────────────────────

    /**
     * Create a private Daily room for a teleconsult session.
     *
     * @param string $roomToken  The app's room_token (used as room name prefix)
     * @param int    $expiry     Unix timestamp when the room should auto-expire
     */
    public static function createRoom(string $roomToken, int $expiry): array {
        return self::request('POST', '/rooms', [
            'name'       => 'rpm-' . $roomToken,
            'privacy'    => 'private',          // token required to join
            'properties' => [
                'exp'                    => $expiry,
                'nbf'                    => time() - 60,    // valid from 60s ago
                'enable_chat'            => true,
                'enable_screenshare'     => true,
                'enable_recording'       => false,           // no cloud recording
                'start_video_off'        => false,
                'start_audio_off'        => false,
                'max_participants'       => 4,
                'eject_at_room_exp'      => true,            // auto-end at expiry
                'lang'                   => 'en',
            ],
        ]);
    }

    /**
     * Fetch an existing room, or return null if it doesn't exist.
     */
    public static function getRoom(string $roomToken): ?array {
        try {
            return self::request('GET', '/rooms/rpm-' . $roomToken);
        } catch (RuntimeException $e) {
            if ($e->getMessage() === 'daily_not_found') return null;
            throw $e;
        }
    }

    /**
     * Ensure a room exists, creating it if necessary.
     * Returns the Daily room object.
     */
    public static function ensureRoom(string $roomToken, int $expiry): array {
        $existing = self::getRoom($roomToken);
        if ($existing) return $existing;
        return self::createRoom($roomToken, $expiry);
    }

    /**
     * Delete a room (called when a session is completed or cancelled).
     * Silently ignores errors (room may already be gone).
     */
    public static function deleteRoom(string $roomToken): void {
        try {
            self::request('DELETE', '/rooms/rpm-' . $roomToken);
        } catch (RuntimeException) {
            // Ignore — room may have already expired or been deleted
        }
    }

    // ── Meeting tokens ─────────────────────────────────────────────────────

    /**
     * Create a meeting token for a single participant.
     *
     * @param string $roomToken   The app's room_token
     * @param string $userName    Display name shown in the call
     * @param bool   $isOwner     True for the clinician (controls recording, etc.)
     * @param int    $expiry      Unix timestamp when the token expires (default 4h)
     */
    public static function createToken(
        string $roomToken,
        string $userName,
        bool   $isOwner = false,
        int    $expiry  = 0
    ): string {
        if (!$expiry) $expiry = time() + (4 * 3600);

        $result = self::request('POST', '/meeting-tokens', [
            'properties' => [
                'room_name'          => 'rpm-' . $roomToken,
                'user_name'          => $userName,
                'is_owner'           => $isOwner,
                'exp'                => $expiry,
                'enable_recording'   => false,
                'enable_screenshare' => true,
                'start_video_off'    => false,
                'start_audio_off'    => false,
                'close_tab_on_exit'  => false,
            ],
        ]);

        return $result['token'] ?? '';
    }

    // ── Test connection ────────────────────────────────────────────────────

    /**
     * Verify the API key is valid by calling the /rooms endpoint.
     * Returns true on success, or an error string on failure.
     */
    public static function testConnection(): bool|string {
        try {
            self::request('GET', '/rooms?limit=1');
            return true;
        } catch (RuntimeException $e) {
            return $e->getMessage();
        }
    }
}
