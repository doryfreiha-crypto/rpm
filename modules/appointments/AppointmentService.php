<?php
// modules/appointments/AppointmentService.php

class AppointmentService {

    public static function create(array $data): int {
        $id = (int) DB::insert(
            'INSERT INTO appointments
               (patient_id, doctor_id, title, description, type, status, scheduled_at, duration_min)
             VALUES (?,?,?,?,?,?,?,?)',
            [
                $data['patient_id'],
                $data['doctor_id'],
                $data['title'],
                $data['description'] ?? null,
                $data['type']        ?? 'in_person',
                $data['status']      ?? 'pending',
                $data['scheduled_at'],
                $data['duration_min'] ?? 30,
            ]
        );
        self::notify($id);
        auditLog('create_appointment', 'appointments', $id);
        return $id;
    }

    public static function update(int $id, array $data): bool {
        $fields = [];
        $params = [];
        $allowed = ['title','description','type','status','scheduled_at','duration_min','notes'];
        foreach ($allowed as $f) {
            if (array_key_exists($f, $data)) {
                $fields[] = "{$f} = ?";
                $params[]  = $data[$f];
            }
        }
        if (!$fields) return false;
        $params[] = $id;
        DB::execute('UPDATE appointments SET ' . implode(', ', $fields) . ' WHERE id = ?', $params);
        auditLog('update_appointment', 'appointments', $id);
        return true;
    }

    public static function forPatient(int $patientId, string $from = '', string $to = ''): array {
        $sql = 'SELECT a.*, u.full_name AS doctor_name
                FROM appointments a JOIN users u ON u.id = a.doctor_id
                WHERE a.patient_id = ?';
        $params = [$patientId];
        if ($from) { $sql .= ' AND a.scheduled_at >= ?'; $params[] = $from; }
        if ($to)   { $sql .= ' AND a.scheduled_at <= ?'; $params[] = $to;   }
        $sql .= ' ORDER BY a.scheduled_at DESC';
        return DB::query($sql, $params);
    }

    public static function forDoctor(int $doctorId, string $date = ''): array {
        $sql = 'SELECT a.*, u.full_name AS patient_name
                FROM appointments a JOIN users u ON u.id = a.patient_id
                WHERE a.doctor_id = ?';
        $params = [$doctorId];
        if ($date) { $sql .= ' AND DATE(a.scheduled_at) = ?'; $params[] = $date; }
        $sql .= ' ORDER BY a.scheduled_at ASC';
        return DB::query($sql, $params);
    }

    private static function notify(int $appointmentId): void {
        $appt = DB::queryOne(
            'SELECT a.*, p.full_name AS patient_name, d.full_name AS doctor_name
             FROM appointments a
             JOIN users p ON p.id = a.patient_id
             JOIN users d ON d.id = a.doctor_id
             WHERE a.id = ?',
            [$appointmentId]
        );
        if (!$appt) return;

        foreach (['patient_id' => 'patient_name', 'doctor_id' => 'doctor_name'] as $uid => $nameKey) {
            DB::insert(
                'INSERT INTO notifications (user_id, type, title, body, link) VALUES (?,?,?,?,?)',
                [
                    $appt[$uid],
                    'appointment',
                    '📅 Appointment scheduled',
                    "With {$appt[$nameKey]} on " . date('D d M Y H:i', strtotime($appt['scheduled_at'])),
                    '/public/appointments.php',
                ]
            );
        }
    }
}
