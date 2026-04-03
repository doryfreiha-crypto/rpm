<?php
// modules/devices/DeviceService.php

class DeviceService {

    /** Human-readable category labels */
    public const CATEGORIES = [
        'bp_monitor'     => 'Blood Pressure Monitor',
        'pulse_oximeter' => 'Pulse Oximeter',
        'glucometer'     => 'Glucometer',
        'scale'          => 'Scale',
        'thermometer'    => 'Thermometer',
        'ecg'            => 'ECG Monitor',
        'spirometer'     => 'Spirometer',
        'other'          => 'Other',
    ];

    /** Device status labels */
    public const STATUSES = [
        'available'   => 'Available',
        'assigned'    => 'Assigned',
        'maintenance' => 'Maintenance',
        'retired'     => 'Retired',
    ];

    // ── Device Types (Catalog) ────────────────────────────────────────────

    public static function listTypes(bool $activeOnly = false): array {
        $sql = 'SELECT * FROM device_types';
        if ($activeOnly) $sql .= ' WHERE is_active = 1';
        $sql .= ' ORDER BY category, name';
        return DB::query($sql, []);
    }

    public static function getType(int $id): ?array {
        return DB::queryOne('SELECT * FROM device_types WHERE id = ?', [$id]);
    }

    /**
     * Insert or update a device type.
     * Returns the id of the inserted/updated row.
     */
    public static function saveType(array $data, ?int $id = null): int {
        $allowed  = ['name','manufacturer','model','category','vital_mappings','description','is_active'];
        $filtered = [];
        foreach ($allowed as $f) {
            if (array_key_exists($f, $data)) {
                $filtered[$f] = ($data[$f] !== '' && $data[$f] !== null) ? $data[$f] : null;
            }
        }
        if ($id) {
            $sets = implode(',', array_map(fn($k) => "{$k}=?", array_keys($filtered)));
            DB::execute("UPDATE device_types SET {$sets} WHERE id=?",
                array_merge(array_values($filtered), [$id]));
            auditLog('update_device_type', 'device_types', $id);
            return $id;
        } else {
            $cols         = implode(',', array_keys($filtered));
            $placeholders = implode(',', array_fill(0, count($filtered), '?'));
            $newId = (int)DB::insert("INSERT INTO device_types ({$cols}) VALUES ({$placeholders})",
                array_values($filtered));
            auditLog('create_device_type', 'device_types', $newId);
            return $newId;
        }
    }

    // ── Devices (Inventory) ───────────────────────────────────────────────

    /**
     * List physical devices, optionally filtered by type or status.
     */
    public static function listDevices(array $filters = []): array {
        $where  = ['1=1'];
        $params = [];
        if (!empty($filters['device_type_id'])) {
            $where[]  = 'd.device_type_id = ?';
            $params[] = (int)$filters['device_type_id'];
        }
        if (!empty($filters['status'])) {
            $where[]  = 'd.status = ?';
            $params[] = $filters['status'];
        }
        return DB::query(
            'SELECT d.*, dt.name AS type_name, dt.category,
                    dt.manufacturer AS type_manufacturer, dt.model AS type_model
             FROM devices d
             JOIN device_types dt ON dt.id = d.device_type_id
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY dt.category, dt.name, d.serial_number',
            $params
        );
    }

    public static function getDevice(int $id): ?array {
        return DB::queryOne(
            'SELECT d.*, dt.name AS type_name, dt.category,
                    dt.vital_mappings, dt.manufacturer AS type_manufacturer
             FROM devices d
             JOIN device_types dt ON dt.id = d.device_type_id
             WHERE d.id = ?',
            [$id]
        );
    }

    /**
     * Insert or update a device.
     * Returns the id of the inserted/updated row.
     */
    public static function saveDevice(array $data, ?int $id = null): int {
        $allowed  = ['device_type_id','serial_number','mac_address','firmware_version',
                     'status','notes','purchased_at','warranty_until'];
        $filtered = [];
        foreach ($allowed as $f) {
            if (array_key_exists($f, $data)) {
                $filtered[$f] = ($data[$f] !== '' && $data[$f] !== null) ? $data[$f] : null;
            }
        }
        if ($id) {
            $sets = implode(',', array_map(fn($k) => "{$k}=?", array_keys($filtered)));
            DB::execute("UPDATE devices SET {$sets} WHERE id=?",
                array_merge(array_values($filtered), [$id]));
            auditLog('update_device', 'devices', $id);
            return $id;
        } else {
            $cols         = implode(',', array_keys($filtered));
            $placeholders = implode(',', array_fill(0, count($filtered), '?'));
            $newId = (int)DB::insert("INSERT INTO devices ({$cols}) VALUES ({$placeholders})",
                array_values($filtered));
            auditLog('create_device', 'devices', $newId);
            return $newId;
        }
    }

    /**
     * Delete a device only if it has never been assigned.
     */
    public static function deleteDevice(int $id): bool {
        $used = DB::queryOne('SELECT id FROM patient_devices WHERE device_id = ? LIMIT 1', [$id]);
        if ($used) return false;
        DB::execute('DELETE FROM devices WHERE id = ?', [$id]);
        auditLog('delete_device', 'devices', $id);
        return true;
    }

    // ── Patient Assignments ───────────────────────────────────────────────

    /**
     * Assign a device to a patient.
     * Flips device status to 'assigned'.
     */
    public static function assignToPatient(
        int $patientId,
        int $deviceId,
        int $staffId,
        string $notes = ''
    ): void {
        DB::execute(
            'INSERT INTO patient_devices (patient_id, device_id, assigned_by, notes, is_active)
             VALUES (?,?,?,?,1)',
            [$patientId, $deviceId, $staffId, $notes ?: null]
        );
        DB::execute("UPDATE devices SET status='assigned' WHERE id=?", [$deviceId]);
        auditLog('assign_device', 'patient_devices', $patientId, ['device_id' => $deviceId]);
    }

    /**
     * Mark an assignment as returned.
     * Flips device status back to 'available'.
     */
    public static function returnDevice(int $assignmentId, int $staffId): void {
        $row = DB::queryOne('SELECT * FROM patient_devices WHERE id=?', [$assignmentId]);
        if (!$row) return;
        DB::execute(
            "UPDATE patient_devices SET is_active=0, returned_at=NOW() WHERE id=?",
            [$assignmentId]
        );
        DB::execute("UPDATE devices SET status='available' WHERE id=?", [$row['device_id']]);
        auditLog('return_device', 'patient_devices', (int)$row['patient_id'],
            ['device_id' => $row['device_id'], 'by' => $staffId]);
    }

    /**
     * Get all device assignments for a patient.
     */
    public static function getPatientDevices(int $patientId, bool $activeOnly = true): array {
        $sql = 'SELECT pd.*, d.serial_number, d.mac_address, d.firmware_version, d.status AS device_status,
                       dt.name AS type_name, dt.category, dt.vital_mappings,
                       s.full_name AS assigned_by_name
                FROM patient_devices pd
                JOIN devices d       ON d.id  = pd.device_id
                JOIN device_types dt ON dt.id = d.device_type_id
                JOIN users s         ON s.id  = pd.assigned_by
                WHERE pd.patient_id = ?';
        $params = [$patientId];
        if ($activeOnly) {
            $sql    .= ' AND pd.is_active = 1';
        }
        $sql .= ' ORDER BY pd.assigned_at DESC';
        return DB::query($sql, $params);
    }

    /**
     * List all assignments across all patients (for admin overview).
     */
    public static function listAllAssignments(string $search = ''): array {
        $params = [];
        $where  = 'pd.is_active = 1';
        if ($search !== '') {
            $like    = "%{$search}%";
            $where  .= ' AND (p.full_name LIKE ? OR d.serial_number LIKE ? OR dt.name LIKE ?)';
            $params  = [$like, $like, $like];
        }
        return DB::query(
            "SELECT pd.*,
                    p.full_name AS patient_name,
                    d.serial_number, d.mac_address,
                    dt.name AS type_name, dt.category,
                    s.full_name AS assigned_by_name
             FROM patient_devices pd
             JOIN users p         ON p.id  = pd.patient_id
             JOIN devices d       ON d.id  = pd.device_id
             JOIN device_types dt ON dt.id = d.device_type_id
             JOIN users s         ON s.id  = pd.assigned_by
             WHERE {$where}
             ORDER BY pd.assigned_at DESC",
            $params
        );
    }

    // ── Helpers ───────────────────────────────────────────────────────────

    /** Returns devices that are currently available for assignment. */
    public static function listAvailableDevices(): array {
        return self::listDevices(['status' => 'available']);
    }

    /** Badge CSS class for a device status */
    public static function statusBadge(string $status): string {
        return match($status) {
            'available'   => 'badge-success',
            'assigned'    => 'badge-primary',
            'maintenance' => 'badge-warning',
            'retired'     => 'badge-secondary',
            default       => 'badge-secondary',
        };
    }

    /** Category icon */
    public static function categoryIcon(string $category): string {
        return match($category) {
            'bp_monitor'     => '🩺',
            'pulse_oximeter' => '🫀',
            'glucometer'     => '🩸',
            'scale'          => '⚖️',
            'thermometer'    => '🌡️',
            'ecg'            => '📈',
            'spirometer'     => '🫁',
            default          => '📡',
        };
    }
}
