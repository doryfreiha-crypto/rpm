<?php
/**
 * Migration: patient_guarantors table
 * Run once: php database/migrate_guarantor.php
 */
define('SKIP_DISPATCHER', true);
require_once __DIR__ . '/../includes/bootstrap.php';

DB::execute("
CREATE TABLE IF NOT EXISTS patient_guarantors (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    patient_id      INT UNSIGNED NOT NULL,
    last_name       VARCHAR(80)  NULL,
    first_name      VARCHAR(80)  NULL,
    middle_name     VARCHAR(40)  NULL,
    suffix          VARCHAR(20)  NULL,
    email           VARCHAR(255) NULL,
    date_of_birth   DATE         NULL,
    gender          VARCHAR(20)  NULL,
    address1        VARCHAR(150) NULL,
    address2        VARCHAR(150) NULL,
    city            VARCHAR(80)  NULL,
    state           VARCHAR(60)  NULL,
    zip             VARCHAR(20)  NULL,
    cell_phone      VARCHAR(30)  NULL,
    work_phone      VARCHAR(30)  NULL,
    home_phone      VARCHAR(30)  NULL,
    ssn             VARCHAR(255) NULL COMMENT 'Store encrypted or masked',
    relationship    VARCHAR(50)  NULL,
    language        VARCHAR(50)  NULL,
    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_patient (patient_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
", []);

echo "patient_guarantors table created OK\n";
