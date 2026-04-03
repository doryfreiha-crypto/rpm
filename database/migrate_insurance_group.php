<?php
/**
 * Migration: add group/date columns to patient_insurance (primary-only fields)
 * Run once: php database/migrate_insurance_group.php
 */
define('SKIP_DISPATCHER', true);
require_once __DIR__ . '/../includes/bootstrap.php';

$existing = DB::query("SHOW COLUMNS FROM patient_insurance LIKE 'group_name'", []);
if ($existing) {
    echo "Columns already exist — skipping.\n";
    exit(0);
}

DB::execute("
ALTER TABLE patient_insurance
  ADD COLUMN group_name   VARCHAR(150) NULL AFTER policy_number,
  ADD COLUMN group_number VARCHAR(80)  NULL AFTER group_name,
  ADD COLUMN eff_date     DATE         NULL AFTER group_number,
  ADD COLUMN exp_date     DATE         NULL AFTER eff_date
", []);

echo "Columns added OK\n";
