<?php
/**
 * Migration: add row_hash column to audit_log for tamper detection.
 * HIPAA §164.312(b) — audit controls integrity
 * Run once: php database/migrate_audit_hash.php
 */
define('SKIP_DISPATCHER', true);
require_once __DIR__ . '/../includes/bootstrap.php';

// Add row_hash column (idempotent)
try {
    DB::execute(
        'ALTER TABLE audit_log ADD COLUMN row_hash VARCHAR(64) NULL AFTER detail',
        []
    );
    echo "Added row_hash column to audit_log.\n";
} catch (Throwable $e) {
    if (str_contains($e->getMessage(), 'Duplicate column')) {
        echo "row_hash column already exists — skipping.\n";
    } else {
        throw $e;
    }
}

// Back-fill hashes for existing rows that have none
$rows = DB::query(
    'SELECT id, user_id, action, entity_id, ip_address, created_at
       FROM audit_log WHERE row_hash IS NULL LIMIT 10000',
    []
);

$updated = 0;
foreach ($rows as $r) {
    $raw  = implode('|', [
        $r['id'],
        $r['user_id']   ?? '',
        $r['action']    ?? '',
        $r['entity_id'] ?? '',
        $r['ip_address'] ?? '',
        $r['created_at'] ?? '',
    ]);
    $hash = hash('sha256', $raw);
    DB::execute('UPDATE audit_log SET row_hash = ? WHERE id = ?', [$hash, $r['id']]);
    $updated++;
}
echo "Back-filled {$updated} existing rows with hashes.\n";

echo "Done.\n";
