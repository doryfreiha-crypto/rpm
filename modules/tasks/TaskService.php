<?php
// modules/tasks/TaskService.php

class TaskService {

    // ── Category definitions ───────────────────────────────────────────────

    public const CATEGORIES = [
        'general'     => ['icon' => '📋', 'label' => 'General'],
        'medication'  => ['icon' => '💊', 'label' => 'Medication'],
        'follow_up'   => ['icon' => '🔄', 'label' => 'Follow-up'],
        'lab'         => ['icon' => '🧪', 'label' => 'Lab / Test'],
        'appointment' => ['icon' => '📅', 'label' => 'Appointment'],
        'vitals'      => ['icon' => '📈', 'label' => 'Vitals'],
        'education'   => ['icon' => '📚', 'label' => 'Education'],
        'other'       => ['icon' => '📌', 'label' => 'Other'],
    ];

    // ── CRUD ───────────────────────────────────────────────────────────────

    /**
     * Create a new task. Returns the new task ID.
     *
     * Required keys: title, assigned_to, assigned_by
     * Optional keys: description, category, patient_id, due_at, priority
     */
    public static function create(array $data): int {
        $id = (int) DB::insert(
            'INSERT INTO tasks
               (title, description, category, assigned_to, assigned_by,
                patient_id, due_at, priority, status)
             VALUES (?,?,?,?,?,?,?,?,\'pending\')',
            [
                trim($data['title']),
                trim($data['description'] ?? '') ?: null,
                $data['category'] ?? 'general',
                (int)$data['assigned_to'],
                (int)$data['assigned_by'],
                !empty($data['patient_id']) ? (int)$data['patient_id'] : null,
                $data['due_at'] ?: null,
                $data['priority'] ?? 'normal',
            ]
        );
        auditLog('task_create', 'tasks', $id, ['title' => $data['title']]);
        return $id;
    }

    /** Update mutable fields of a task */
    public static function update(int $id, array $data): void {
        DB::execute(
            'UPDATE tasks
             SET title=?, description=?, category=?, due_at=?, priority=?, notes=?
             WHERE id=?',
            [
                trim($data['title']),
                trim($data['description'] ?? '') ?: null,
                $data['category'] ?? 'general',
                $data['due_at'] ?: null,
                $data['priority'] ?? 'normal',
                trim($data['notes'] ?? '') ?: null,
                $id,
            ]
        );
        auditLog('task_update', 'tasks', $id);
    }

    /** Mark a task as completed */
    public static function complete(int $id, int $by, string $notes = ''): void {
        DB::execute(
            'UPDATE tasks
             SET status=\'completed\', completed_at=NOW(), completed_by=?,
                 notes=COALESCE(NULLIF(?,\'\'), notes)
             WHERE id=? AND status NOT IN (\'completed\',\'cancelled\')',
            [$by, $notes, $id]
        );
        auditLog('task_complete', 'tasks', $id, ['completed_by' => $by]);
    }

    /** Mark a task as in-progress */
    public static function startProgress(int $id): void {
        DB::execute(
            "UPDATE tasks SET status='in_progress' WHERE id=? AND status='pending'",
            [$id]
        );
    }

    /** Cancel a task */
    public static function cancel(int $id): void {
        DB::execute("UPDATE tasks SET status='cancelled' WHERE id=?", [$id]);
        auditLog('task_cancel', 'tasks', $id);
    }

    /** Hard-delete a task (admin only) */
    public static function delete(int $id): void {
        DB::execute('DELETE FROM tasks WHERE id=?', [$id]);
        auditLog('task_delete', 'tasks', $id);
    }

    // ── Queries ────────────────────────────────────────────────────────────

    private const BASE_SELECT = '
        SELECT t.*,
               a.full_name AS assigned_to_name,
               a.role      AS assigned_to_role,
               b.full_name AS assigned_by_name,
               p.full_name AS patient_name,
               c.full_name AS completed_by_name
        FROM tasks t
        JOIN users a ON a.id = t.assigned_to
        JOIN users b ON b.id = t.assigned_by
        LEFT JOIN users p ON p.id = t.patient_id
        LEFT JOIN users c ON c.id = t.completed_by
    ';

    /** Fetch a single task with joined user names */
    public static function getById(int $id): ?array {
        return DB::queryOne(self::BASE_SELECT . ' WHERE t.id=?', [$id]) ?: null;
    }

    /**
     * Tasks assigned to a specific user.
     *
     * @param string $status  'pending'|'in_progress'|'completed'|'cancelled'|'active'|'all'
     */
    public static function forUser(int $userId, string $status = 'active'): array {
        [$where, $params] = self::statusFilter($status);
        return DB::query(
            self::BASE_SELECT . " WHERE t.assigned_to=? {$where}
             ORDER BY FIELD(t.priority,'urgent','high','normal','low'), t.due_at IS NULL, t.due_at ASC",
            array_merge([$userId], $params)
        );
    }

    /**
     * All tasks related to a patient (either assigned to them or with patient context).
     */
    public static function forPatient(int $patientId, string $status = 'active'): array {
        [$where, $params] = self::statusFilter($status);
        return DB::query(
            self::BASE_SELECT . "
             WHERE (t.assigned_to=? OR t.patient_id=?) {$where}
             ORDER BY FIELD(t.priority,'urgent','high','normal','low'), t.due_at IS NULL, t.due_at ASC",
            array_merge([$patientId, $patientId], $params)
        );
    }

    /**
     * Tasks created by a specific user for any of their patients.
     */
    public static function byCreator(int $userId, string $status = 'active'): array {
        [$where, $params] = self::statusFilter($status);
        return DB::query(
            self::BASE_SELECT . " WHERE t.assigned_by=? AND t.assigned_to<>? {$where}
             ORDER BY FIELD(t.priority,'urgent','high','normal','low'), t.due_at IS NULL, t.due_at ASC",
            array_merge([$userId, $userId], $params)
        );
    }

    /** All overdue tasks (past due, still pending or in_progress) */
    public static function overdue(int $userId): array {
        return DB::query(
            self::BASE_SELECT . "
             WHERE (t.assigned_to=? OR t.assigned_by=?)
               AND t.due_at < NOW()
               AND t.status IN ('pending','in_progress')
             ORDER BY t.due_at ASC",
            [$userId, $userId]
        );
    }

    /** Count of pending/in_progress tasks assigned to this user — for nav badge */
    public static function pendingCount(int $userId): int {
        $row = DB::queryOne(
            "SELECT COUNT(*) AS n FROM tasks
             WHERE assigned_to=? AND status IN ('pending','in_progress')",
            [$userId]
        );
        return (int)($row['n'] ?? 0);
    }

    // ── Helpers ────────────────────────────────────────────────────────────

    private static function statusFilter(string $status): array {
        if ($status === 'all') return ['', []];
        if ($status === 'active') {
            return ["AND t.status IN ('pending','in_progress')", []];
        }
        return ['AND t.status=?', [$status]];
    }

    public static function isOverdue(array $task): bool {
        return !empty($task['due_at'])
            && strtotime($task['due_at']) < time()
            && in_array($task['status'], ['pending', 'in_progress'], true);
    }

    public static function priorityColor(string $p): string {
        return match($p) {
            'urgent' => '#dc2626',
            'high'   => '#ea580c',
            'normal' => '#2563eb',
            'low'    => '#6b7280',
            default  => '#6b7280',
        };
    }

    public static function priorityBg(string $p): string {
        return match($p) {
            'urgent' => '#fee2e2',
            'high'   => '#ffedd5',
            'normal' => '#dbeafe',
            'low'    => '#f3f4f6',
            default  => '#f3f4f6',
        };
    }

    public static function priorityLabel(string $p): string {
        return match($p) {
            'urgent' => '🔴 Urgent',
            'high'   => '🟠 High',
            'normal' => '🔵 Normal',
            'low'    => '⚪ Low',
            default  => ucfirst($p),
        };
    }

    public static function statusColor(string $s): string {
        return match($s) {
            'pending'     => '#6b7280',
            'in_progress' => '#2563eb',
            'completed'   => '#059669',
            'cancelled'   => '#dc2626',
            default       => '#6b7280',
        };
    }

    public static function statusLabel(string $s): string {
        return match($s) {
            'pending'     => 'Pending',
            'in_progress' => 'In Progress',
            'completed'   => 'Completed',
            'cancelled'   => 'Cancelled',
            default       => ucfirst($s),
        };
    }

    public static function categoryIcon(string $cat): string {
        return self::CATEGORIES[$cat]['icon'] ?? '📋';
    }

    public static function categoryLabel(string $cat): string {
        return self::CATEGORIES[$cat]['label'] ?? ucfirst(str_replace('_', ' ', $cat));
    }
}
