<?php
/**
 * Migration: business_associates table
 * HIPAA §164.308(b) / HITECH §13401 — Business Associate Agreement tracking
 * Run once: php database/migrate_baa.php
 */
define('SKIP_DISPATCHER', true);
require_once __DIR__ . '/../includes/bootstrap.php';

DB::execute("
CREATE TABLE IF NOT EXISTS business_associates (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name             VARCHAR(150)  NOT NULL,
    service_type     VARCHAR(100)  NOT NULL COMMENT 'e.g. SMS, Video, Push Notifications, Cloud Storage',
    contact_email    VARCHAR(255)  NULL,
    contact_name     VARCHAR(150)  NULL,
    baa_signed_date  DATE          NULL,
    baa_expiry_date  DATE          NULL,
    baa_document_path VARCHAR(255) NULL COMMENT 'Relative path under storage/baa/',
    notes            TEXT          NULL,
    status           ENUM('pending','active','expired','terminated') NOT NULL DEFAULT 'pending',
    created_by       INT UNSIGNED  NULL,
    created_at       TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_ba_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
", []);
echo "business_associates OK\n";

// Pre-seed known third-party ePHI processors
$existing = DB::queryOne("SELECT COUNT(*) AS n FROM business_associates", []);
if ((int)($existing['n'] ?? 0) === 0) {
    $seeds = [
        ['Twilio',    'SMS / Voice Communications', 'https://www.twilio.com/legal/baa'],
        ['Daily.co',  'Video Teleconsultation',     'https://www.daily.co/legal/hipaa'],
        ['OneSignal', 'Push Notifications',         'https://onesignal.com/hipaa'],
    ];
    foreach ($seeds as [$name, $service, $notes]) {
        DB::execute(
            'INSERT INTO business_associates (name, service_type, notes, status) VALUES (?,?,?,?)',
            [$name, $service, "BAA required — see: {$notes}", 'pending']
        );
    }
    echo "Seeded 3 known business associates.\n";
} else {
    echo "business_associates already seeded — skipping.\n";
}

echo "Done.\n";
