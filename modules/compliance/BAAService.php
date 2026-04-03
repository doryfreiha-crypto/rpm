<?php
/**
 * BAAService — Business Associate Agreement lifecycle management.
 * HIPAA §164.308(b) / HITECH §13401
 */
class BAAService
{
    public const STATUSES = ['pending', 'active', 'expired', 'terminated'];

    public static function listAll(): array
    {
        return DB::query(
            'SELECT ba.*, u.full_name AS created_by_name
               FROM business_associates ba
               LEFT JOIN users u ON u.id = ba.created_by
              ORDER BY ba.status ASC, ba.name ASC',
            []
        );
    }

    public static function get(int $id): ?array
    {
        return DB::queryOne('SELECT * FROM business_associates WHERE id = ?', [$id]);
    }

    public static function save(array $data, int $adminId): int
    {
        $id = (int)($data['id'] ?? 0);

        $fields = [
            'name'             => trim($data['name']          ?? ''),
            'service_type'     => trim($data['service_type']  ?? ''),
            'contact_email'    => trim($data['contact_email'] ?? '') ?: null,
            'contact_name'     => trim($data['contact_name']  ?? '') ?: null,
            'baa_signed_date'  => ($data['baa_signed_date'] ?? '') ?: null,
            'baa_expiry_date'  => ($data['baa_expiry_date'] ?? '') ?: null,
            'notes'            => trim($data['notes'] ?? '') ?: null,
            'status'           => in_array($data['status'] ?? '', self::STATUSES, true)
                                  ? $data['status'] : 'pending',
        ];

        if ($id) {
            $sets   = array_map(fn($k) => "{$k}=?", array_keys($fields));
            $params = array_values($fields);
            $params[] = $id;
            DB::execute('UPDATE business_associates SET ' . implode(',', $sets) . ' WHERE id=?', $params);
            auditLog('update_baa', 'business_associates', $id, ['name' => $fields['name']]);
            return $id;
        }

        $fields['created_by'] = $adminId;
        $cols   = implode(',', array_keys($fields));
        $places = implode(',', array_fill(0, count($fields), '?'));
        $newId  = (int)DB::insert(
            "INSERT INTO business_associates ({$cols}) VALUES ({$places})",
            array_values($fields)
        );
        auditLog('create_baa', 'business_associates', $newId, ['name' => $fields['name']]);
        return $newId;
    }

    public static function delete(int $id): void
    {
        $ba = self::get($id);
        DB::execute('DELETE FROM business_associates WHERE id = ?', [$id]);
        auditLog('delete_baa', 'business_associates', $id, ['name' => $ba['name'] ?? '']);
    }

    /** Count of BAs that are pending (no signed BAA) or expiring within $days days. */
    public static function pendingOrExpiringCount(int $days = 30): int
    {
        $cutoff = date('Y-m-d', strtotime("+{$days} days"));
        $row = DB::queryOne(
            "SELECT COUNT(*) AS n FROM business_associates
              WHERE status = 'pending'
                 OR (status = 'active' AND baa_expiry_date IS NOT NULL AND baa_expiry_date <= ?)",
            [$cutoff]
        );
        return (int)($row['n'] ?? 0);
    }

    /** Automatically set status to 'expired' for past-expiry BAAs. */
    public static function syncExpired(): void
    {
        DB::execute(
            "UPDATE business_associates
                SET status = 'expired'
              WHERE status = 'active'
                AND baa_expiry_date IS NOT NULL
                AND baa_expiry_date < CURDATE()",
            []
        );
    }
}
