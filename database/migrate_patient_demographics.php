<?php
/**
 * Migration: expand patient_profiles with full demographic fields
 * Run once: php database/migrate_patient_demographics.php
 */
define('SKIP_DISPATCHER', true);
require_once __DIR__ . '/../includes/bootstrap.php';

// Check which columns already exist
$existing = DB::query("SHOW COLUMNS FROM patient_profiles", []);
$cols = array_column($existing, 'Field');

$toAdd = [];

if (!in_array('first_name', $cols))
    $toAdd[] = "ADD COLUMN first_name     VARCHAR(80)  NULL AFTER user_id";
if (!in_array('last_name', $cols))
    $toAdd[] = "ADD COLUMN last_name      VARCHAR(80)  NULL AFTER first_name";
if (!in_array('middle_name', $cols))
    $toAdd[] = "ADD COLUMN middle_name    VARCHAR(40)  NULL AFTER last_name";
if (!in_array('suffix', $cols))
    $toAdd[] = "ADD COLUMN suffix         VARCHAR(20)  NULL AFTER middle_name";
if (!in_array('address1', $cols))
    $toAdd[] = "ADD COLUMN address1       VARCHAR(150) NULL";
if (!in_array('address2', $cols))
    $toAdd[] = "ADD COLUMN address2       VARCHAR(150) NULL";
if (!in_array('city', $cols))
    $toAdd[] = "ADD COLUMN city           VARCHAR(80)  NULL";
if (!in_array('state', $cols))
    $toAdd[] = "ADD COLUMN state          VARCHAR(60)  NULL";
if (!in_array('zip', $cols))
    $toAdd[] = "ADD COLUMN zip            VARCHAR(20)  NULL";
if (!in_array('cell_phone', $cols))
    $toAdd[] = "ADD COLUMN cell_phone     VARCHAR(30)  NULL";
if (!in_array('work_phone', $cols))
    $toAdd[] = "ADD COLUMN work_phone     VARCHAR(30)  NULL";
if (!in_array('home_phone', $cols))
    $toAdd[] = "ADD COLUMN home_phone     VARCHAR(30)  NULL";
if (!in_array('ssn', $cols))
    $toAdd[] = "ADD COLUMN ssn            VARCHAR(255) NULL COMMENT 'Sensitive — handle per HIPAA'";
if (!in_array('marital_status', $cols))
    $toAdd[] = "ADD COLUMN marital_status VARCHAR(30)  NULL";
if (!in_array('race', $cols))
    $toAdd[] = "ADD COLUMN race           VARCHAR(80)  NULL";
if (!in_array('ethnicity', $cols))
    $toAdd[] = "ADD COLUMN ethnicity      VARCHAR(80)  NULL";
if (!in_array('language', $cols))
    $toAdd[] = "ADD COLUMN language       VARCHAR(50)  NULL";

if ($toAdd) {
    DB::execute("ALTER TABLE patient_profiles " . implode(', ', $toAdd), []);
    echo "Added columns: " . implode(', ', array_map(fn($s) => explode(' ', trim($s))[2], $toAdd)) . "\n";
} else {
    echo "All columns already exist — skipping.\n";
}

// Expand gender from ENUM to VARCHAR so we can store more values
$genderCol = array_filter($existing, fn($c) => $c['Field'] === 'gender');
$genderType = strtolower(array_values($genderCol)[0]['Type'] ?? '');
if (str_starts_with($genderType, 'enum')) {
    DB::execute("ALTER TABLE patient_profiles MODIFY COLUMN gender VARCHAR(30) NULL", []);
    echo "gender column widened to VARCHAR(30)\n";
}

echo "Done.\n";
