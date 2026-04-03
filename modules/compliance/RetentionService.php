<?php
/**
 * RetentionService — HIPAA data retention policy enforcement.
 *
 * HIPAA requires health information to be retained for at least 6 years
 * from the date of creation or last effective date, whichever is later.
 * Default policy: 7 years (2555 days).
 *
 * This service anonymises/removes data older than the configured retention
 * period and logs each purge run.
 */
class RetentionService
{
    public const DEFAULT_DAYS = 2555; // 7 years

    /** Return the configured retention period in days from app_settings. */
    public static function getRetentionDays(): int
    {
        $row = DB::queryOne("SELECT `value` FROM app_settings WHERE `key` = 'data_retention_days' LIMIT 1", []);
        $days = (int)($row['value'] ?? self::DEFAULT_DAYS);
        return max($days, 365); // never less than 1 year
    }

    public static function setRetentionDays(int $days, int $adminId): void
    {
        $days = max($days, 365);
        DB::execute(
            "INSERT INTO app_settings (`key`, `value`, updated_by)
             VALUES ('data_retention_days', ?, ?)
             ON DUPLICATE KEY UPDATE `value` = VALUES(`value`), updated_by = VALUES(updated_by)",
            [(string)$days, $adminId]
        );
        auditLog('update_retention_policy', 'app_settings', 0, ['days' => $days]);
    }

    /**
     * Purge data older than $days days.
     *
     * Strategy — audit_log first, then vitals, then old soft-deleted records.
     * We log each action; actual patient records are NOT deleted (only purge
     * ephemeral operational data to keep the DB size manageable while
     * preserving required clinical records within the retention window).
     *
     * @param int|null $days  Override; defaults to configured value.
     * @param int|null $runBy User ID triggering the run (null = scheduled).
     * @return array  Summary stats.
     */
    public static function purgeExpiredData(?int $days = null, ?int $runBy = null): array
    {
        $days   = $days ?? self::getRetentionDays();
        $cutoff = date('Y-m-d H:i:s', strtotime("-{$days} days"));
        $stats  = ['policy_days' => $days, 'cutoff' => $cutoff, 'purged' => [], 'total_purged' => 0];

        // 1. Purge old audit log entries beyond retention period
        $auditCount = DB::queryOne(
            "SELECT COUNT(*) n FROM audit_log WHERE created_at < ?", [$cutoff]
        )['n'] ?? 0;
        if ($auditCount > 0) {
            DB::execute("DELETE FROM audit_log WHERE created_at < ?", [$cutoff]);
            $stats['purged']['audit_log'] = (int)$auditCount;
            $stats['total_purged'] += (int)$auditCount;
        }

        // 2. Purge old login attempts
        $loginCount = DB::queryOne(
            "SELECT COUNT(*) n FROM login_attempts WHERE created_at < ?", [$cutoff]
        )['n'] ?? 0;
        if ($loginCount > 0) {
            DB::execute("DELETE FROM login_attempts WHERE created_at < ?", [$cutoff]);
            $stats['purged']['login_attempts'] = (int)$loginCount;
            $stats['total_purged'] += (int)$loginCount;
        }

        // 3. Purge used/expired password reset tokens
        $resetCount = DB::queryOne(
            "SELECT COUNT(*) n FROM password_resets WHERE created_at < ?", [$cutoff]
        )['n'] ?? 0;
        if ($resetCount > 0) {
            DB::execute("DELETE FROM password_resets WHERE created_at < ?", [$cutoff]);
            $stats['purged']['password_resets'] = (int)$resetCount;
            $stats['total_purged'] += (int)$resetCount;
        }

        // Log the run
        DB::insert(
            'INSERT INTO data_retention_log
               (run_at, run_by, policy_days, records_processed, records_purged, details)
             VALUES (NOW(), ?, ?, ?, ?, ?)',
            [
                $runBy,
                $days,
                array_sum(array_values($stats['purged'])),
                $stats['total_purged'],
                json_encode($stats['purged']),
            ]
        );

        auditLog('data_retention_purge', 'data_retention_log', 0, [
            'days'   => $days,
            'cutoff' => $cutoff,
            'purged' => $stats['total_purged'],
        ]);

        return $stats;
    }

    /** Return the most recent purge runs. */
    public static function getRunLog(int $limit = 20): array
    {
        return DB::query(
            'SELECT drl.*, u.full_name AS run_by_name
               FROM data_retention_log drl
               LEFT JOIN users u ON u.id = drl.run_by
              ORDER BY drl.run_at DESC
              LIMIT ?',
            [$limit]
        );
    }
}
