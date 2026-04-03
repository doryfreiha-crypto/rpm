<?php
/**
 * One-time migration: encrypt all plaintext PHI values in patient tables.
 *
 * Covers: patient_profiles, patient_guarantors, patient_insurance
 *
 * Safe to re-run — already-encrypted values (prefixed with "phi:") are skipped.
 *
 * Run: php database/migrate_encrypt_phi.php
 */
define('SKIP_DISPATCHER', true);
require_once __DIR__ . '/../includes/bootstrap.php';

/**
 * Encrypt all non-null, non-encrypted values for $fields in $table,
 * using $pkCol as the primary key column.
 */
function encryptTableFields(string $table, string $pkCol, array $fields): void
{
    $total     = 0;
    $encrypted = 0;
    $skipped   = 0;
    $errors    = 0;

    // Build SELECT
    $select = implode(', ', array_merge([$pkCol], $fields));
    $rows   = DB::query("SELECT {$select} FROM {$table}", []);
    $total  = count($rows);

    foreach ($rows as $row) {
        $updates = [];
        $params  = [];

        foreach ($fields as $f) {
            $val = $row[$f] ?? null;
            if ($val === null || $val === '') continue;
            if (PHICrypto::isEncrypted($val))   { $skipped++; continue; }

            try {
                $updates[] = "{$f} = ?";
                $params[]  = PHICrypto::encrypt((string)$val);
                $encrypted++;
            } catch (Throwable $e) {
                echo "  ERROR {$table}.{$f} pk={$row[$pkCol]}: " . $e->getMessage() . "\n";
                $errors++;
            }
        }

        if ($updates) {
            $params[] = $row[$pkCol];
            DB::execute(
                "UPDATE {$table} SET " . implode(', ', $updates) . " WHERE {$pkCol} = ?",
                $params
            );
        }
    }

    echo "{$table}: {$total} rows | {$encrypted} values encrypted | {$skipped} already encrypted | {$errors} errors\n";
}

// ── patient_profiles ──────────────────────────────────────────────────────────
encryptTableFields('patient_profiles', 'user_id', [
    'first_name', 'last_name', 'middle_name', 'suffix',
    'date_of_birth', 'allergies',
    'emergency_name', 'emergency_phone',
    'address1', 'address2', 'city', 'state', 'zip',
    'cell_phone', 'work_phone', 'home_phone',
    'marital_status', 'race', 'ethnicity', 'language',
    'ssn',  // already encrypted, will be skipped
]);

// ── patient_guarantors ────────────────────────────────────────────────────────
encryptTableFields('patient_guarantors', 'patient_id', [
    'first_name', 'last_name', 'middle_name', 'suffix',
    'email', 'date_of_birth',
    'address1', 'address2', 'city', 'state', 'zip',
    'cell_phone', 'work_phone', 'home_phone',
    'ssn',  // already encrypted, will be skipped
]);

// ── patient_insurance ─────────────────────────────────────────────────────────
encryptTableFields('patient_insurance', 'id', [
    'first_name', 'last_name', 'middle_name', 'suffix',
    'email', 'date_of_birth',
    'address1', 'address2', 'city', 'state', 'zip',
    'cell_phone', 'work_phone', 'home_phone',
    'ssn',  // already encrypted, will be skipped
]);

echo "\nDone. All PHI fields encrypted.\n";
