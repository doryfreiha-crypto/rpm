<?php
/**
 * Migration: security_incidents table
 * HITECH §13402 — Breach notification and incident management
 * Run once: php database/migrate_security_incidents.php
 */
define('SKIP_DISPATCHER', true);
require_once __DIR__ . '/../includes/bootstrap.php';

DB::execute("
CREATE TABLE IF NOT EXISTS security_incidents (
    id                INT UNSIGNED  AUTO_INCREMENT PRIMARY KEY,
    detected_at       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reported_by       INT UNSIGNED  NULL COMMENT 'User who reported it (NULL = auto-detected)',
    incident_type     ENUM('unauthorised_access','lost_device','phishing',
                           'data_breach','malware','insider_threat','other')
                      NOT NULL DEFAULT 'other',
    title             VARCHAR(200)  NOT NULL DEFAULT '',
    description       TEXT          NULL,
    affected_patients TEXT          NULL COMMENT 'Patient IDs or description of affected individuals',
    estimated_count   INT UNSIGNED  NULL COMMENT 'Estimated number of individuals affected',
    status            ENUM('open','investigating','resolved','reported_hhs','closed')
                      NOT NULL DEFAULT 'open',
    severity          ENUM('low','medium','high','critical') NOT NULL DEFAULT 'medium',
    resolution_notes  TEXT          NULL,
    notified_at       DATETIME      NULL COMMENT 'Date/time HHS or individuals were notified',
    hhs_deadline      DATE          NULL COMMENT '60-day notification deadline (HITECH §13402)',
    created_at        TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_si_reporter FOREIGN KEY (reported_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
", []);
echo "security_incidents OK\n";

echo "Done.\n";
