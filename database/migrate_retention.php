<?php
/**
 * Migration: data_retention_log table
 * Run once: php database/migrate_retention.php
 */
define('SKIP_DISPATCHER', true);
require_once __DIR__ . '/../includes/bootstrap.php';

DB::execute("
CREATE TABLE IF NOT EXISTS data_retention_log (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    run_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    run_by       INT UNSIGNED NULL COMMENT 'User who triggered the run (NULL = scheduled)',
    policy_days  INT UNSIGNED NOT NULL,
    records_processed INT UNSIGNED NOT NULL DEFAULT 0,
    records_purged    INT UNSIGNED NOT NULL DEFAULT 0,
    details      TEXT         NULL COMMENT 'JSON summary of what was purged',
    created_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_drl_user FOREIGN KEY (run_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
", []);
echo "data_retention_log OK\n";

// Ensure data_retention_days setting row exists in app_settings
$existing = DB::queryOne(
    "SELECT `key` FROM app_settings WHERE `key` = 'data_retention_days' LIMIT 1", []
);
if (!$existing) {
    DB::execute(
        "INSERT INTO app_settings (`key`, `value`) VALUES ('data_retention_days', '2555')",
        []
    );
    echo "Inserted default data_retention_days = 2555 (7 years).\n";
} else {
    echo "data_retention_days setting already exists — skipping.\n";
}

echo "Done.\n";
