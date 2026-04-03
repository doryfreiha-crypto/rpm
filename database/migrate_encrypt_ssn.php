<?php
/**
 * One-time migration: encrypt all existing plaintext SSN values in the database.
 *
 * Tables affected:
 *   - patient_profiles   (column: ssn)
 *   - patient_guarantors (column: ssn)
 *   - patient_insurance  (column: ssn)
 *
 * Safe to re-run — already-encrypted values are skipped.
 *
 * Run: php database/migrate_encrypt_ssn.php
 */
define('SKIP_DISPATCHER', true);
require_once __DIR__ . '/../includes/bootstrap.php';

$tables = [
    ['patient_profiles',   'user_id',    'ssn'],
    ['patient_guarantors', 'patient_id', 'ssn'],
    ['patient_insurance',  'id',         'ssn'],
];

foreach ($tables as [$table, $pk, $col]) {
    $rows = DB::query("SELECT {$pk}, {$col} FROM {$table} WHERE {$col} IS NOT NULL AND {$col} != ''", []);
    $encrypted = 0;
    $skipped   = 0;
    $errors    = 0;

    foreach ($rows as $row) {
        $val = $row[$col];

        // Skip already-encrypted values
        if (PHICrypto::isEncrypted($val)) {
            $skipped++;
            continue;
        }

        try {
            $enc = PHICrypto::encrypt($val);
            DB::execute(
                "UPDATE {$table} SET {$col} = ? WHERE {$pk} = ?",
                [$enc, $row[$pk]]
            );
            $encrypted++;
        } catch (Throwable $e) {
            error_log("migrate_encrypt_ssn: {$table}.{$pk}={$row[$pk]}: " . $e->getMessage());
            $errors++;
        }
    }

    echo "{$table}: {$encrypted} encrypted, {$skipped} skipped (already encrypted), {$errors} errors\n";
}

echo "Done.\n";
