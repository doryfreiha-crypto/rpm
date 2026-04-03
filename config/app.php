<?php
// config/app.php

define('APP_NAME',    'MegesHealth — Remote Patient Monitoring');
define('APP_VERSION', '1.0.0');

// Resolve APP_URL in priority order:
//   1. APP_URL env var (production / Docker)
//   2. Auto-detect ngrok tunnel from HTTP_HOST header
//   3. Local XAMPP default
define('APP_URL', (function (): string {
    if ($env = getenv('APP_URL')) return rtrim($env, '/');

    $host  = $_SERVER['HTTP_HOST'] ?? '';
    $proto = strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '');

    // ngrok tunnels: *.ngrok-free.app | *.ngrok-free.dev | *.ngrok.io | *.ngrok.dev | *.ngrok.app
    // Include /rpm so APP_URL matches the XAMPP sub-folder install path.
    if ($host && preg_match('/\.ngrok(-free)?\.(app|dev|io)$/i', $host)) {
        return 'https://' . $host . '/rpm';
    }

    // Other trusted reverse proxies (e.g. production load balancer) sending X-Forwarded-Proto
    if ($proto === 'https' && $host && getenv('APP_ENV') === 'production') {
        return 'https://' . $host;
    }

    // When not using APP_URL env: derive /subfolder from SCRIPT_NAME (/rpm/public/dashboard.php → /rpm)
    $script = $_SERVER['SCRIPT_NAME'] ?? '';
    if ($script !== '' && str_contains($script, '/public/')) {
        $prefix = substr($script, 0, (int)strpos($script, '/public/'));
        if ($host !== '') {
            $https  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || $proto === 'https'
                || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;
            $scheme = $https ? 'https' : 'http';
            return $scheme . '://' . $host . $prefix;
        }
    }

    return 'http://localhost/rpm';
})());

define('APP_PATH',    rtrim((string)(parse_url(APP_URL, PHP_URL_PATH) ?? ''), '/'));  // e.g. /rpm  (empty at root)
define('APP_ENV',     getenv('APP_ENV') ?: 'development');            // development | production

// True when the current request is served over HTTPS (direct or via proxy)
define('IS_HTTPS',
    (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'
    || ($_SERVER['SERVER_PORT'] ?? 80) == 443
);

// Session
define('SESSION_LIFETIME', 3600 * 8);
define('SESSION_NAME',     'rpm_sess');

// Security
define('BCRYPT_COST',    12);
define('CSRF_TOKEN_KEY', '_csrf');

// ── Mobile / JWT  ──────────────────────────────────────────────────────────
// JWT_SECRET must be a long random string.  In production set via env var.
// Generate a fresh key:  php -r "echo bin2hex(random_bytes(32));"
define('JWT_SECRET',      getenv('JWT_SECRET') ?: 'CHANGE_THIS_IN_PRODUCTION_' . md5(__FILE__));
define('JWT_TTL_SECONDS', (int)(getenv('JWT_TTL_SECONDS') ?: 60 * 60 * 24 * 30)); // 30 days

// Brute-force / lockout  (HIPAA §164.312(a)(2)(iv), GDPR Art.32)
define('MAX_LOGIN_ATTEMPTS',  5);     // failures before lockout
define('LOGIN_WINDOW_SECS',   900);   // 15-minute rolling window
define('LOCKOUT_DURATION_SECS', 1800); // 30-minute lockout

// Session inactivity timeout  (HIPAA §164.312(a)(2)(iii))
define('INACTIVITY_WARN_SECS',  840);  // 14 min → show warning
define('INACTIVITY_LOGOUT_SECS',900);  // 15 min → force logout

// Password policy  (HIPAA §164.312(d))
define('PASSWORD_MIN_LENGTH',  12);
define('PASSWORD_MAX_AGE_DAYS', 90); // Force re-set after 90 days — HIPAA §164.308(a)(5)(ii)(D)

// File encryption key (HIPAA §164.312(a)(2)(iv) — encryption at rest)
// Set FILE_ENC_KEY env var to a 64-char hex string (32 bytes) in production.
// In development the key is auto-generated and stored in storage/.keyfile.
define('FILE_ENC_KEY', getenv('FILE_ENC_KEY') ?: '');

// GDPR / HIPAA compliance flags
define('COMPLIANCE_GDPR',  true);
define('COMPLIANCE_HIPAA', true);

// Pagination
define('DEFAULT_PER_PAGE', 20);

// Alert severity colours
define('ALERT_COLOURS', [
    'critical' => '#EF4444',
    'warning'  => '#F59E0B',
    'info'     => '#3B82F6',
]);

// Vitals normal ranges (fallback when no per-patient threshold exists)
define('VITAL_DEFAULTS', [
    'hr'         => ['min' => 50,   'max' => 120],
    'systolic'   => ['min' => 90,   'max' => 160],
    'diastolic'  => ['min' => 60,   'max' => 100],
    'rr'         => ['min' => 10,   'max' => 24],   // breaths/min
    'spo2'       => ['min' => 92.0, 'max' => 100.0],
    'temp'       => ['min' => 35.5, 'max' => 38.5],
    'glucose'    => ['min' => 70.0, 'max' => 180.0],
]);

// ── Email (SMTP) ───────────────────────────────────────────────────────────
// To enable email sending, set MAIL_HOST and MAIL_USER (via env vars or directly here).
// Popular options:
//   Mailtrap (dev/testing): host=smtp.mailtrap.io, port=587, encryption=tls
//   Gmail:                  host=smtp.gmail.com,   port=587, encryption=tls
//   Brevo (Sendinblue):     host=smtp-relay.brevo.com, port=587, encryption=tls
// Leave MAIL_USER empty to disable email sending (no PHP mail() fallback).
define('MAIL_HOST',      getenv('MAIL_HOST')      ?: '');   // e.g. smtp.gmail.com
define('MAIL_PORT',      (int)(getenv('MAIL_PORT') ?: 587));
define('MAIL_USER',      getenv('MAIL_USER')      ?: '');   // SMTP username / email
define('MAIL_PASS',      getenv('MAIL_PASS')      ?: '');   // SMTP password / app password
define('MAIL_FROM',      getenv('MAIL_FROM')      ?: 'no-reply@rpm.local');
define('MAIL_FROM_NAME', getenv('MAIL_FROM_NAME') ?: APP_NAME);
define('MAIL_ENCRYPTION',getenv('MAIL_ENCRYPTION')?: 'tls'); // tls | ssl | none

// ── SMS — Twilio ───────────────────────────────────────────────────────────
// Sign up free at https://www.twilio.com/ and set these env vars.
// Leave TWILIO_SID empty to disable SMS sending.
define('TWILIO_SID',  getenv('TWILIO_SID')  ?: '');
define('TWILIO_TOKEN',getenv('TWILIO_TOKEN')?: '');
define('TWILIO_FROM', getenv('TWILIO_FROM') ?: '');  // E.164, e.g. +15551234567
