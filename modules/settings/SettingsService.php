<?php
/**
 * SettingsService — read/write app-wide key-value settings stored in `app_settings`.
 *
 * Values edited in the admin UI override the constants in config/app.php.
 * All reads are cached in memory for the lifetime of the request.
 */
class SettingsService {

    private static array $cache  = [];
    private static bool  $loaded = false;

    // ── Read ───────────────────────────────────────────────────────────────

    /** Load all settings from DB into the in-memory cache (called once per request). */
    private static function load(): void {
        if (self::$loaded) return;
        try {
            foreach (DB::query('SELECT `key`, `value` FROM app_settings', []) as $row) {
                self::$cache[$row['key']] = $row['value'];
            }
        } catch (Throwable) {
            // Table may not exist yet (before migration runs)
        }
        self::$loaded = true;
    }

    /**
     * Get a setting value.
     *
     * @param mixed $default  Returned when the key is missing or its value is null/empty string.
     */
    public static function get(string $key, mixed $default = null): mixed {
        self::load();
        $val = self::$cache[$key] ?? null;
        return ($val !== null && $val !== '') ? $val : $default;
    }

    /** Return all settings as key => value array. */
    public static function all(): array {
        self::load();
        return self::$cache;
    }

    // ── Write ──────────────────────────────────────────────────────────────

    /** Persist a single setting and update the local cache. */
    public static function set(string $key, ?string $value, int $updatedBy = 0): void {
        DB::execute(
            'INSERT INTO app_settings (`key`, `value`, `updated_by`)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE `value`=VALUES(`value`), `updated_by`=VALUES(`updated_by`)',
            [$key, $value, $updatedBy]
        );
        self::$cache[$key] = $value;
    }

    /**
     * Persist multiple settings at once.
     *
     * @param array<string,string|null> $data  key => value pairs
     */
    public static function setMany(array $data, int $updatedBy = 0): void {
        foreach ($data as $key => $value) {
            self::set($key, $value, $updatedBy);
        }
    }

    // ── Mail helpers ───────────────────────────────────────────────────────

    /** SMTP host from DB, falling back to the MAIL_HOST constant. */
    public static function mailHost(): string {
        return self::get('mail_host', defined('MAIL_HOST') ? MAIL_HOST : '');
    }

    public static function mailPort(): int {
        return (int)self::get('mail_port', defined('MAIL_PORT') ? MAIL_PORT : 587);
    }

    public static function mailEncryption(): string {
        return self::get('mail_encryption', defined('MAIL_ENCRYPTION') ? MAIL_ENCRYPTION : 'tls');
    }

    public static function mailUser(): string {
        return self::get('mail_user', defined('MAIL_USER') ? MAIL_USER : '');
    }

    public static function mailPass(): string {
        return self::get('mail_pass', defined('MAIL_PASS') ? MAIL_PASS : '');
    }

    public static function mailFrom(): string {
        return self::get('mail_from', defined('MAIL_FROM') ? MAIL_FROM : 'no-reply@rpm.local');
    }

    public static function mailFromName(): string {
        return self::get('mail_from_name', defined('MAIL_FROM_NAME') ? MAIL_FROM_NAME : 'RPM Platform');
    }

    /** True when enough SMTP config is present to attempt delivery. */
    public static function mailConfigured(): bool {
        return self::mailHost() !== '' && self::mailUser() !== '';
    }

    // ── SMS helpers ────────────────────────────────────────────────────────

    public static function twilioSid(): string {
        return self::get('twilio_sid', defined('TWILIO_SID') ? TWILIO_SID : '');
    }

    public static function twilioToken(): string {
        return self::get('twilio_token', defined('TWILIO_TOKEN') ? TWILIO_TOKEN : '');
    }

    public static function twilioFrom(): string {
        return self::get('twilio_from', defined('TWILIO_FROM') ? TWILIO_FROM : '');
    }

    public static function smsConfigured(): bool {
        return self::twilioSid() !== '' && self::twilioToken() !== '' && self::twilioFrom() !== '';
    }

    // ── Push / OneSignal helpers ───────────────────────────────────────────

    public static function onesignalAppId(): string {
        return self::get('onesignal_app_id', '');
    }

    public static function onesignalApiKey(): string {
        return self::get('onesignal_api_key', '');
    }

    /** True when enough OneSignal config is present to attempt Web Push delivery. */
    public static function pushConfigured(): bool {
        return self::onesignalAppId() !== '' && self::onesignalApiKey() !== '';
    }

    // ── Daily.co helpers ───────────────────────────────────────────────────

    public static function dailyApiKey(): string {
        return self::get('daily_api_key', '');
    }

    /** The subdomain part only, e.g. "myapp" (not "myapp.daily.co") */
    public static function dailyDomain(): string {
        return self::get('daily_domain', '');
    }

    public static function dailyConfigured(): bool {
        return self::dailyApiKey() !== '' && self::dailyDomain() !== '';
    }
}
