<?php
/**
 * AvailabilityService — manage provider weekly schedules and date exceptions.
 *
 * Weekly schedule  → provider_availability          (one row per day 0-6)
 * Date exceptions  → provider_availability_exceptions (one row per specific date)
 */
class AvailabilityService
{
    /** Day labels indexed 0 (Sun) … 6 (Sat) */
    public const DAY_NAMES = [
        0 => 'Sunday',
        1 => 'Monday',
        2 => 'Tuesday',
        3 => 'Wednesday',
        4 => 'Thursday',
        5 => 'Friday',
        6 => 'Saturday',
    ];

    // ── Weekly schedule ─────────────────────────────────────────────────────

    /**
     * Return all 7 day rows for a user, filling defaults for missing days.
     * Result is keyed 0–6.
     */
    public static function getWeeklySchedule(int $userId): array
    {
        $rows = DB::query(
            'SELECT day_of_week, start_time, end_time, is_available
               FROM provider_availability
              WHERE user_id = ?
              ORDER BY day_of_week',
            [$userId]
        );

        $indexed = [];
        foreach ($rows as $r) {
            $indexed[(int)$r['day_of_week']] = $r;
        }

        $schedule = [];
        for ($d = 0; $d <= 6; $d++) {
            $schedule[$d] = $indexed[$d] ?? [
                'day_of_week'  => $d,
                'start_time'   => '08:00:00',
                'end_time'     => '17:00:00',
                'is_available' => ($d >= 1 && $d <= 5) ? 1 : 0, // Mon-Fri on by default
            ];
        }

        return $schedule;
    }

    /**
     * Save (upsert) a full weekly schedule for a user.
     * $days is an array of arrays, each with keys:
     *   day_of_week, is_available, start_time, end_time
     */
    public static function saveWeeklySchedule(int $userId, array $days): void
    {
        foreach ($days as $day) {
            $dow   = (int)($day['day_of_week'] ?? 0);
            $avail = isset($day['is_available']) && $day['is_available'] ? 1 : 0;
            $start = self::normalizeTime($day['start_time'] ?? '08:00');
            $end   = self::normalizeTime($day['end_time']   ?? '17:00');

            DB::execute(
                'INSERT INTO provider_availability
                        (user_id, day_of_week, start_time, end_time, is_available)
                 VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                        start_time   = VALUES(start_time),
                        end_time     = VALUES(end_time),
                        is_available = VALUES(is_available)',
                [$userId, $dow, $start, $end, $avail]
            );
        }
    }

    // ── Date exceptions ─────────────────────────────────────────────────────

    /**
     * Return upcoming exceptions for a user (next 90 days by default).
     */
    public static function getExceptions(int $userId, int $months = 3): array
    {
        $until = date('Y-m-d', strtotime("+{$months} months"));
        return DB::query(
            'SELECT id, exception_date, is_available, start_time, end_time, reason
               FROM provider_availability_exceptions
              WHERE user_id = ?
                AND exception_date >= CURDATE()
                AND exception_date <= ?
              ORDER BY exception_date',
            [$userId, $until]
        );
    }

    /**
     * Return ALL exceptions for a user (for full history display).
     */
    public static function getAllExceptions(int $userId): array
    {
        return DB::query(
            'SELECT id, exception_date, is_available, start_time, end_time, reason
               FROM provider_availability_exceptions
              WHERE user_id = ?
              ORDER BY exception_date DESC',
            [$userId]
        );
    }

    /**
     * Add or update a date exception.
     */
    public static function saveException(int $userId, array $data): void
    {
        $date  = $data['exception_date'] ?? '';
        $avail = isset($data['is_available']) && $data['is_available'] ? 1 : 0;
        $start = $avail ? self::normalizeTime($data['start_time'] ?? '') : null;
        $end   = $avail ? self::normalizeTime($data['end_time']   ?? '') : null;
        $reason = trim($data['reason'] ?? '');

        DB::execute(
            'INSERT INTO provider_availability_exceptions
                    (user_id, exception_date, is_available, start_time, end_time, reason)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                    is_available   = VALUES(is_available),
                    start_time     = VALUES(start_time),
                    end_time       = VALUES(end_time),
                    reason         = VALUES(reason)',
            [$userId, $date, $avail, $start, $end, $reason ?: null]
        );
    }

    /**
     * Delete a date exception by its ID (ownership verified).
     */
    public static function deleteException(int $exceptionId, int $userId): void
    {
        DB::execute(
            'DELETE FROM provider_availability_exceptions WHERE id = ? AND user_id = ?',
            [$exceptionId, $userId]
        );
    }

    // ── Query helpers ────────────────────────────────────────────────────────

    /**
     * Is the provider available on a given datetime?
     * Checks exceptions first, then falls back to weekly schedule.
     */
    public static function isAvailable(int $userId, string $datetime): bool
    {
        $date = date('Y-m-d', strtotime($datetime));
        $time = date('H:i:s', strtotime($datetime));
        $dow  = (int)date('w', strtotime($datetime));

        // Check exception for this date
        $exc = DB::queryOne(
            'SELECT * FROM provider_availability_exceptions
              WHERE user_id = ? AND exception_date = ?',
            [$userId, $date]
        );
        if ($exc) {
            if (!(int)$exc['is_available']) return false;
            if ($exc['start_time'] && $exc['end_time']) {
                return $time >= $exc['start_time'] && $time <= $exc['end_time'];
            }
            return true;
        }

        // Fall back to weekly schedule
        $row = DB::queryOne(
            'SELECT * FROM provider_availability WHERE user_id = ? AND day_of_week = ?',
            [$userId, $dow]
        );
        if (!$row || !(int)$row['is_available']) return false;
        return $time >= $row['start_time'] && $time <= $row['end_time'];
    }

    /**
     * Return a compact summary string for a user's schedule, e.g. "Mon–Fri 08:00–17:00".
     */
    public static function summary(int $userId): string
    {
        $schedule = self::getWeeklySchedule($userId);
        $available = array_filter($schedule, fn($r) => (int)$r['is_available']);
        if (empty($available)) return 'No availability set';

        $days = array_keys($available);
        $shorts = ['Su','Mo','Tu','We','Th','Fr','Sa'];

        // Check if all available days share the same start/end
        $times = array_unique(array_map(
            fn($r) => substr($r['start_time'], 0, 5) . '–' . substr($r['end_time'], 0, 5),
            $available
        ));

        $dayStr = implode(', ', array_map(fn($d) => $shorts[$d], $days));
        $timeStr = count($times) === 1 ? ' · ' . array_values($times)[0] : '';
        return $dayStr . $timeStr;
    }

    // ── Private helpers ──────────────────────────────────────────────────────

    private static function normalizeTime(string $t): string
    {
        if (!$t) return '08:00:00';
        $parts = explode(':', $t);
        return sprintf('%02d:%02d:00', (int)($parts[0] ?? 8), (int)($parts[1] ?? 0));
    }
}
