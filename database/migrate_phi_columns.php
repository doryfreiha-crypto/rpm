<?php
/**
 * Migration: widen PHI columns so they can hold AES-256-GCM encrypted values.
 *
 * Encrypted value size:
 *   base64(magic[4] + IV[12] + tag[16] + ciphertext[n]) + "phi:" prefix
 *   For a 30-char string: ~85 chars. VARCHAR(255) covers all realistic values.
 *
 * Also changes date_of_birth from DATE to VARCHAR(50) so it can store an
 * encrypted string while remaining backwards-compatible (unencrypted dates
 * are still readable as strings).
 *
 * Run once: php database/migrate_phi_columns.php
 */
define('SKIP_DISPATCHER', true);
require_once __DIR__ . '/../includes/bootstrap.php';

$alterations = [
    // patient_profiles
    "ALTER TABLE patient_profiles MODIFY COLUMN first_name       VARCHAR(255) NULL",
    "ALTER TABLE patient_profiles MODIFY COLUMN last_name        VARCHAR(255) NULL",
    "ALTER TABLE patient_profiles MODIFY COLUMN middle_name      VARCHAR(255) NULL",
    "ALTER TABLE patient_profiles MODIFY COLUMN suffix           VARCHAR(100) NULL",
    "ALTER TABLE patient_profiles MODIFY COLUMN date_of_birth    VARCHAR(100) NULL",
    "ALTER TABLE patient_profiles MODIFY COLUMN allergies        TEXT         NULL",
    "ALTER TABLE patient_profiles MODIFY COLUMN emergency_name   VARCHAR(255) NULL",
    "ALTER TABLE patient_profiles MODIFY COLUMN emergency_phone  VARCHAR(255) NULL",
    "ALTER TABLE patient_profiles MODIFY COLUMN address1         VARCHAR(255) NULL",
    "ALTER TABLE patient_profiles MODIFY COLUMN address2         VARCHAR(255) NULL",
    "ALTER TABLE patient_profiles MODIFY COLUMN city             VARCHAR(255) NULL",
    "ALTER TABLE patient_profiles MODIFY COLUMN state            VARCHAR(255) NULL",
    "ALTER TABLE patient_profiles MODIFY COLUMN zip              VARCHAR(255) NULL",
    "ALTER TABLE patient_profiles MODIFY COLUMN cell_phone       VARCHAR(255) NULL",
    "ALTER TABLE patient_profiles MODIFY COLUMN work_phone       VARCHAR(255) NULL",
    "ALTER TABLE patient_profiles MODIFY COLUMN home_phone       VARCHAR(255) NULL",
    "ALTER TABLE patient_profiles MODIFY COLUMN marital_status   VARCHAR(255) NULL",
    "ALTER TABLE patient_profiles MODIFY COLUMN race             VARCHAR(255) NULL",
    "ALTER TABLE patient_profiles MODIFY COLUMN ethnicity        VARCHAR(255) NULL",
    "ALTER TABLE patient_profiles MODIFY COLUMN language         VARCHAR(255) NULL",

    // patient_guarantors
    "ALTER TABLE patient_guarantors MODIFY COLUMN first_name     VARCHAR(255) NULL",
    "ALTER TABLE patient_guarantors MODIFY COLUMN last_name      VARCHAR(255) NULL",
    "ALTER TABLE patient_guarantors MODIFY COLUMN middle_name    VARCHAR(255) NULL",
    "ALTER TABLE patient_guarantors MODIFY COLUMN suffix         VARCHAR(100) NULL",
    "ALTER TABLE patient_guarantors MODIFY COLUMN email          VARCHAR(255) NULL",
    "ALTER TABLE patient_guarantors MODIFY COLUMN date_of_birth  VARCHAR(100) NULL",
    "ALTER TABLE patient_guarantors MODIFY COLUMN address1       VARCHAR(255) NULL",
    "ALTER TABLE patient_guarantors MODIFY COLUMN address2       VARCHAR(255) NULL",
    "ALTER TABLE patient_guarantors MODIFY COLUMN city           VARCHAR(255) NULL",
    "ALTER TABLE patient_guarantors MODIFY COLUMN state          VARCHAR(255) NULL",
    "ALTER TABLE patient_guarantors MODIFY COLUMN zip            VARCHAR(255) NULL",
    "ALTER TABLE patient_guarantors MODIFY COLUMN cell_phone     VARCHAR(255) NULL",
    "ALTER TABLE patient_guarantors MODIFY COLUMN work_phone     VARCHAR(255) NULL",
    "ALTER TABLE patient_guarantors MODIFY COLUMN home_phone     VARCHAR(255) NULL",

    // patient_insurance
    "ALTER TABLE patient_insurance MODIFY COLUMN first_name      VARCHAR(255) NULL",
    "ALTER TABLE patient_insurance MODIFY COLUMN last_name       VARCHAR(255) NULL",
    "ALTER TABLE patient_insurance MODIFY COLUMN middle_name     VARCHAR(255) NULL",
    "ALTER TABLE patient_insurance MODIFY COLUMN suffix          VARCHAR(100) NULL",
    "ALTER TABLE patient_insurance MODIFY COLUMN email           VARCHAR(255) NULL",
    "ALTER TABLE patient_insurance MODIFY COLUMN date_of_birth   VARCHAR(100) NULL",
    "ALTER TABLE patient_insurance MODIFY COLUMN address1        VARCHAR(255) NULL",
    "ALTER TABLE patient_insurance MODIFY COLUMN address2        VARCHAR(255) NULL",
    "ALTER TABLE patient_insurance MODIFY COLUMN city            VARCHAR(255) NULL",
    "ALTER TABLE patient_insurance MODIFY COLUMN state           VARCHAR(255) NULL",
    "ALTER TABLE patient_insurance MODIFY COLUMN zip             VARCHAR(255) NULL",
    "ALTER TABLE patient_insurance MODIFY COLUMN cell_phone      VARCHAR(255) NULL",
    "ALTER TABLE patient_insurance MODIFY COLUMN work_phone      VARCHAR(255) NULL",
    "ALTER TABLE patient_insurance MODIFY COLUMN home_phone      VARCHAR(255) NULL",
];

foreach ($alterations as $sql) {
    try {
        DB::execute($sql, []);
        echo "OK: " . trim($sql) . "\n";
    } catch (Throwable $e) {
        echo "SKIP: " . trim($sql) . " — " . $e->getMessage() . "\n";
    }
}

echo "\nDone. Column widening complete.\n";
