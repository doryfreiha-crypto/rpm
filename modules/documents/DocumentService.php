<?php
/**
 * DocumentService
 *
 * Handles patient document upload, retrieval, and deletion.
 * All files are encrypted at rest with AES-256-GCM via StorageCrypto.
 * Legacy unencrypted files are transparently readable during migration.
 *
 * (HIPAA §164.312(a)(2)(iv), GDPR Art.32)
 */
class DocumentService {

    const CATEGORIES = [
        'lab_result'        => 'Lab Results',
        'radiology'         => 'Radiology',
        'prescription'      => 'Prescriptions',
        'referral'          => 'Referrals',
        'discharge_summary' => 'Discharge Summary',
        'consent'           => 'Consent Forms',
        'other'             => 'Other',
    ];

    const MAX_SIZE_BYTES  = 20 * 1024 * 1024; // 20 MB
    const VIEWABLE_IMAGES = ['image/jpeg','image/png','image/gif','image/webp'];

    private static function storageDir(int $patientId): string {
        $dir = __DIR__ . '/../../storage/documents/' . $patientId;
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        return $dir;
    }

    // ── Upload ────────────────────────────────────────────────────────────

    public static function upload(int $patientId, array $file, array $meta, int $uploadedBy): int|false {
        if ($file['error'] !== UPLOAD_ERR_OK) return false;
        if ($file['size'] > self::MAX_SIZE_BYTES) return false;

        $dir = self::storageDir($patientId);

        $ext      = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $stored   = uniqid('doc_', true) . ($ext ? ".{$ext}" : '');
        $destPath = $dir . '/' . $stored;

        // Move to temp location first to get the actual file
        if (!move_uploaded_file($file['tmp_name'], $destPath)) return false;

        $mime = mime_content_type($destPath) ?: $file['type'];

        // Encrypt the file in-place
        try {
            StorageCrypto::encryptFile($destPath);
        } catch (Throwable $e) {
            @unlink($destPath);
            error_log('DocumentService::upload encryption failed: ' . $e->getMessage());
            return false;
        }

        // Validate category against DB enum
        $validCats = array_keys(self::CATEGORIES);
        $category  = in_array($meta['category'] ?? '', $validCats, true) ? $meta['category'] : 'other';

        $id = (int) DB::insert(
            'INSERT INTO patient_documents
               (patient_id, category, title, original_name, stored_name,
                mime_type, file_size, notes, uploaded_by)
             VALUES (?,?,?,?,?,?,?,?,?)',
            [
                $patientId,
                $category,
                $meta['title'] ?: $file['name'],
                $file['name'],
                $stored,
                $mime,
                $file['size'],    // original (pre-encryption) size
                $meta['notes'] ?: null,
                $uploadedBy,
            ]
        );

        auditLog('upload_document', 'patient_documents', $id,
            ['patient_id' => $patientId, 'encrypted' => true]);
        return $id;
    }

    // ── Queries ───────────────────────────────────────────────────────────

    public static function listForPatient(int $patientId, string $category = ''): array {
        auditLog('phi_access', 'patient_documents', $patientId, ['section' => 'document_list']);
        $sql    = 'SELECT pd.*, u.full_name AS uploader_name
                   FROM patient_documents pd
                   JOIN users u ON u.id = pd.uploaded_by
                   WHERE pd.patient_id = ?';
        $params = [$patientId];
        if ($category) { $sql .= ' AND pd.category = ?'; $params[] = $category; }
        $sql .= ' ORDER BY pd.created_at DESC';
        return DB::query($sql, $params);
    }

    public static function get(int $id, int $patientId): ?array {
        return DB::queryOne(
            'SELECT * FROM patient_documents WHERE id = ? AND patient_id = ?',
            [$id, $patientId]
        );
    }

    public static function delete(int $id, int $patientId): bool {
        $doc = self::get($id, $patientId);
        if (!$doc) return false;
        $path = self::storageDir($patientId) . '/' . $doc['stored_name'];
        if (file_exists($path)) {
            // Overwrite with random bytes before deletion (secure erase)
            $size = filesize($path);
            file_put_contents($path, random_bytes(max($size, 1)));
            @unlink($path);
        }
        DB::execute('DELETE FROM patient_documents WHERE id = ? AND patient_id = ?', [$id, $patientId]);
        auditLog('delete_document', 'patient_documents', $id,
            ['patient_id' => $patientId]);
        return true;
    }

    // ── Serve (decrypt + stream) ──────────────────────────────────────────

    /**
     * Stream a document to the browser, decrypting transparently.
     * Exits after output. Call only from a dedicated serve endpoint.
     *
     * @param int    $id          patient_documents.id
     * @param int    $patientId   must match the document's patient_id
     * @param int    $requesterId users.id of the requesting provider
     * @param bool   $download    true = attachment, false = inline
     */
    public static function serve(int $id, int $patientId, int $requesterId, bool $download = false): void
    {
        $doc = self::get($id, $patientId);
        if (!$doc) { http_response_code(404); exit('Document not found.'); }

        $path = self::storageDir($patientId) . '/' . $doc['stored_name'];
        if (!file_exists($path)) { http_response_code(404); exit('File not found on disk.'); }

        try {
            $plaintext = StorageCrypto::readPlaintext($path);
        } catch (Throwable $e) {
            error_log('DocumentService::serve decrypt error: ' . $e->getMessage());
            http_response_code(500); exit('Error reading document.');
        }

        auditLog('view_document', 'patient_documents', $id,
            ['patient_id' => $patientId, 'requester' => $requesterId]);

        $mime = $doc['mime_type'] ?? 'application/octet-stream';
        $name = $doc['original_name'] ?? basename($doc['stored_name']);
        $disp = $download ? 'attachment' : 'inline';

        header('Content-Type: '   . $mime);
        header('Content-Length: ' . strlen($plaintext));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store, private');
        header('Content-Disposition: ' . $disp . '; filename="' . addslashes($name) . '"');
        echo $plaintext;
        exit;
    }

    // ── Legacy path accessor (used only internally) ───────────────────────

    /** @deprecated  Use serve() instead — returns encrypted file path */
    public static function filePath(int $id, int $patientId): ?string {
        $doc = self::get($id, $patientId);
        if (!$doc) return null;
        $path = self::storageDir($patientId) . '/' . $doc['stored_name'];
        return file_exists($path) ? $path : null;
    }

    // ── Migration helper ──────────────────────────────────────────────────

    /**
     * Encrypt all plaintext documents for a patient (or all patients).
     * Safe to call multiple times — already-encrypted files are skipped.
     *
     * @return array ['encrypted' => int, 'skipped' => int, 'errors' => string[]]
     */
    public static function migrateEncrypt(?int $patientId = null): array
    {
        $sql    = 'SELECT pd.patient_id, pd.stored_name FROM patient_documents pd';
        $params = [];
        if ($patientId) { $sql .= ' WHERE pd.patient_id = ?'; $params[] = $patientId; }

        $rows  = DB::query($sql, $params);
        $stats = ['encrypted' => 0, 'skipped' => 0, 'errors' => []];

        foreach ($rows as $row) {
            $path = __DIR__ . '/../../storage/documents/'
                  . $row['patient_id'] . '/' . $row['stored_name'];
            if (!file_exists($path)) { $stats['skipped']++; continue; }
            try {
                $changed = StorageCrypto::encryptFile($path);
                $changed ? $stats['encrypted']++ : $stats['skipped']++;
            } catch (Throwable $e) {
                $stats['errors'][] = basename($path) . ': ' . $e->getMessage();
            }
        }
        return $stats;
    }
}
