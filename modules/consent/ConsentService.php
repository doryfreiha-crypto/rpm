<?php
/**
 * ConsentService
 *
 * Manages patient authorization/consent forms per HIPAA §164.508.
 *
 * Three collection methods:
 *   electronic_app   — patient signs directly inside the portal
 *   electronic_email — a unique token link is emailed; no login required to sign
 *   paper_upload     — provider uploads a scanned PDF or image
 */
class ConsentService
{
    const VERSION        = '1.0';
    const TOKEN_VALIDITY = 7 * 24 * 3600;   // 7-day email link expiry
    const MAX_UPLOAD     = 20 * 1024 * 1024; // 20 MB
    const ALLOWED_MIME   = ['application/pdf','image/jpeg','image/png','image/gif','image/webp'];

    const TYPES = [
        'hipaa_authorization' => 'HIPAA Authorization (Required)',
        'treatment'           => 'Consent to Treatment',
        'data_sharing'        => 'Data Sharing Authorization',
        'research'            => 'Research Participation',
    ];

    const SCOPE_OPTIONS = [
        'vitals'        => 'Remote vital sign monitoring',
        'medications'   => 'Medication management',
        'diagnoses'     => 'Diagnoses and medical history',
        'lab_results'   => 'Laboratory results',
        'imaging'       => 'Radiology / imaging reports',
        'messages'      => 'Secure messaging with care team',
        'appointments'  => 'Appointment scheduling',
        'documents'     => 'Clinical documents and summaries',
    ];

    // ── Storage ───────────────────────────────────────────────────────────

    private static function storageDir(int $patientId): string
    {
        $dir = __DIR__ . '/../../storage/consents/' . $patientId;
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        return $dir;
    }

    // ── Queries ───────────────────────────────────────────────────────────

    /** Most-recent signed consent for a patient (any type). */
    public static function getActive(int $patientId): ?array
    {
        return DB::queryOne(
            "SELECT pc.*, u.full_name AS created_by_name,
                    p.full_name AS patient_name, p.email AS patient_email
               FROM patient_consents pc
               JOIN users p ON p.id = pc.patient_id
               LEFT JOIN users u ON u.id = pc.created_by
              WHERE pc.patient_id = ?
                AND pc.status = 'signed'
                AND (pc.valid_until IS NULL OR pc.valid_until >= CURDATE())
              ORDER BY pc.signed_at DESC
              LIMIT 1",
            [$patientId]
        );
    }

    public static function hasValidConsent(int $patientId): bool
    {
        return self::getActive($patientId) !== null;
    }

    /** Full history for a patient. */
    public static function listForPatient(int $patientId): array
    {
        return DB::query(
            "SELECT pc.*,
                    p.full_name AS patient_name,
                    cb.full_name AS created_by_name,
                    rb.full_name AS revoked_by_name
               FROM patient_consents pc
               JOIN users p  ON p.id  = pc.patient_id
               LEFT JOIN users cb ON cb.id = pc.created_by
               LEFT JOIN users rb ON rb.id = pc.revoked_by
              WHERE pc.patient_id = ?
              ORDER BY pc.created_at DESC",
            [$patientId]
        );
    }

    /** Find consent by token (for public signing page). */
    public static function findByToken(string $token): ?array
    {
        return DB::queryOne(
            "SELECT pc.*, p.full_name AS patient_name, p.email AS patient_email,
                    pp.date_of_birth, pp.gender
               FROM patient_consents pc
               JOIN users p ON p.id = pc.patient_id
               LEFT JOIN patient_profiles pp ON pp.user_id = pc.patient_id
              WHERE pc.token = ? AND pc.status = 'pending'",
            [$token]
        );
    }

    // ── Create requests ───────────────────────────────────────────────────

    /**
     * Request consent via email link.
     * Returns ['consent_id' => int, 'url' => string, 'email_sent' => bool].
     */
    public static function requestByEmail(
        int    $patientId,
        int    $createdBy,
        string $consentType  = 'hipaa_authorization',
        ?array $scope        = null,
        ?string $validUntil  = null,
        string $notes        = ''
    ): array {
        $token   = bin2hex(random_bytes(32));
        $expires = date('Y-m-d H:i:s', time() + self::TOKEN_VALIDITY);

        $id = (int) DB::insert(
            'INSERT INTO patient_consents
               (patient_id, consent_type, method, status, token, token_expires_at,
                consent_version, scope_json, valid_until, notes, created_by)
             VALUES (?,?,?,?,?,?,?,?,?,?,?)',
            [
                $patientId, $consentType, 'electronic_email', 'pending',
                $token, $expires, self::VERSION,
                $scope ? json_encode($scope) : null,
                $validUntil ?: null, $notes ?: null, $createdBy,
            ]
        );

        $url     = APP_URL . '/public/patient_consent.php?token=' . $token;
        $patient = DB::queryOne('SELECT full_name, email FROM users WHERE id=?', [$patientId]);
        $sent    = self::sendEmail(
            $patient['email'],
            $patient['full_name'],
            $url,
            $consentType
        );

        auditLog('consent_email_sent', 'patient_consents', $id,
            ['patient_id' => $patientId, 'email_sent' => $sent]);

        return ['consent_id' => $id, 'url' => $url, 'email_sent' => $sent];
    }

    /**
     * Request in-app consent (patient will see it on their next login).
     */
    public static function requestInApp(
        int    $patientId,
        int    $createdBy,
        string $consentType = 'hipaa_authorization',
        ?array $scope       = null,
        ?string $validUntil = null,
        string $notes       = ''
    ): int {
        return (int) DB::insert(
            'INSERT INTO patient_consents
               (patient_id, consent_type, method, status,
                consent_version, scope_json, valid_until, notes, created_by)
             VALUES (?,?,?,?,?,?,?,?,?)',
            [
                $patientId, $consentType, 'electronic_app', 'pending',
                self::VERSION,
                $scope ? json_encode($scope) : null,
                $validUntil ?: null, $notes ?: null, $createdBy,
            ]
        );
    }

    /**
     * Upload a paper (scanned) consent form.
     */
    public static function uploadPaper(
        int    $patientId,
        array  $file,
        int    $createdBy,
        string $consentType = 'hipaa_authorization',
        ?string $validUntil = null,
        string $notes       = ''
    ): int|string {
        if ($file['error'] !== UPLOAD_ERR_OK) {
            return 'File upload error: ' . $file['error'];
        }
        if ($file['size'] > self::MAX_UPLOAD) {
            return 'File too large (max 20 MB).';
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime  = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);

        if (!in_array($mime, self::ALLOWED_MIME, true)) {
            return 'Invalid file type. Allowed: PDF, JPEG, PNG.';
        }

        $dir  = self::storageDir($patientId);
        $ext  = match($mime) {
            'application/pdf' => 'pdf',
            'image/jpeg'      => 'jpg',
            'image/png'       => 'png',
            'image/gif'       => 'gif',
            'image/webp'      => 'webp',
            default           => 'bin',
        };
        $stored = 'consent_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $dest   = $dir . '/' . $stored;

        if (!move_uploaded_file($file['tmp_name'], $dest)) {
            return 'Could not save the uploaded file.';
        }

        // Encrypt in-place
        try {
            StorageCrypto::encryptFile($dest);
        } catch (Throwable $e) {
            @unlink($dest);
            error_log('ConsentService::uploadPaper encryption failed: ' . $e->getMessage());
            return 'Encryption error — file not saved.';
        }

        $id = (int) DB::insert(
            'INSERT INTO patient_consents
               (patient_id, consent_type, method, status,
                document_path, document_name, document_mime, document_size,
                signed_at, consent_version, valid_until, notes, created_by)
             VALUES (?,?,?,?,?,?,?,?,NOW(),?,?,?,?)',
            [
                $patientId, $consentType, 'paper_upload', 'signed',
                $patientId . '/' . $stored, $file['name'], $mime, $file['size'],
                self::VERSION, $validUntil ?: null, $notes ?: null, $createdBy,
            ]
        );

        auditLog('consent_paper_uploaded', 'patient_consents', $id,
            ['patient_id' => $patientId, 'file' => $file['name']]);

        return $id;
    }

    // ── Sign ──────────────────────────────────────────────────────────────

    /**
     * Record patient's electronic signature (from token link or in-app).
     *
     * @param int|string $idOrToken  consent ID (int) for in-app, token (string) for email link
     * @param string     $signature  Base64-encoded canvas PNG
     * @param string     $ip
     * @param string     $ua
     */
    public static function sign(
        int|string $idOrToken,
        string $signature,
        string $ip = '',
        string $ua = ''
    ): bool|string {
        if (is_string($idOrToken)) {
            $consent = self::findByToken($idOrToken);
            if (!$consent) return 'Invalid or expired consent link.';
            if (strtotime($consent['token_expires_at']) < time()) {
                DB::execute("UPDATE patient_consents SET status='expired' WHERE id=?",
                    [$consent['id']]);
                return 'This consent link has expired. Please request a new one.';
            }
            $consentId = (int)$consent['id'];
        } else {
            $consent = DB::queryOne(
                "SELECT * FROM patient_consents WHERE id=? AND status='pending'",
                [$idOrToken]
            );
            if (!$consent) return 'Consent request not found.';
            $consentId = $idOrToken;
        }

        if (!$signature || !str_starts_with($signature, 'data:image/')) {
            return 'A signature is required.';
        }

        DB::execute(
            "UPDATE patient_consents
                SET status='signed', signed_at=NOW(),
                    patient_signature=?, signed_ip=?, signed_ua=?
              WHERE id=?",
            [$signature, $ip ?: clientIp(),
             $ua   ?: substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500),
             $consentId]
        );

        auditLog('consent_signed', 'patient_consents', $consentId,
            ['patient_id' => $consent['patient_id'], 'method' => $consent['method']]);

        return true;
    }

    // ── Revoke ────────────────────────────────────────────────────────────

    public static function revoke(int $consentId, int $revokedBy, string $reason = ''): void
    {
        DB::execute(
            "UPDATE patient_consents
                SET status='revoked', revoked_by=?, revoked_at=NOW(),
                    notes=CONCAT(IFNULL(notes,''), IF(?='','',CONCAT('\nRevocation reason: ',?)))
              WHERE id=?",
            [$revokedBy, $reason, $reason, $consentId]
        );
        auditLog('consent_revoked', 'patient_consents', $consentId,
            ['revoked_by' => $revokedBy, 'reason' => $reason]);
    }

    // ── Serve uploaded file ───────────────────────────────────────────────

    public static function serveDocument(int $consentId, int $requesterId): void
    {
        $con = DB::queryOne(
            'SELECT * FROM patient_consents WHERE id=?', [$consentId]
        );
        if (!$con || !$con['document_path']) {
            http_response_code(404); exit('Not found.');
        }

        // Authorization check
        $requester = DB::queryOne('SELECT role FROM users WHERE id=?', [$requesterId]);
        if ($requester['role'] === 'patient' && (int)$con['patient_id'] !== $requesterId) {
            http_response_code(403); exit('Forbidden.');
        }

        $path = __DIR__ . '/../../storage/consents/' . $con['document_path'];
        if (!file_exists($path)) { http_response_code(404); exit('File not found.'); }

        try {
            $plaintext = StorageCrypto::readPlaintext($path);
        } catch (Throwable $e) {
            error_log('ConsentService::serveDocument decrypt error: ' . $e->getMessage());
            http_response_code(500); exit('Error reading consent document.');
        }

        auditLog('consent_document_view', 'patient_consents', $consentId,
            ['patient_id' => $con['patient_id']]);

        header('Content-Type: '   . $con['document_mime']);
        header('Content-Length: ' . strlen($plaintext));
        header('Cache-Control: no-store, private');
        header('Content-Disposition: inline; filename="' . basename($con['document_name']) . '"');
        echo $plaintext;
        exit;
    }

    // ── Email helper ──────────────────────────────────────────────────────

    private static function sendEmail(
        string $toEmail,
        string $toName,
        string $url,
        string $consentType
    ): bool {
        $subject = APP_NAME . ' — Action Required: Please Sign Your Consent Form';
        $typeLabel = self::TYPES[$consentType] ?? 'Authorization Form';

        $body = "Dear {$toName},\n\n"
            . "Your healthcare provider has requested that you review and sign a\n"
            . "{$typeLabel} before accessing your remote monitoring services.\n\n"
            . "Please click the link below to view and sign the form electronically:\n\n"
            . "  {$url}\n\n"
            . "This link is valid for 7 days. After that, please contact your provider\n"
            . "to request a new link.\n\n"
            . "If you did not expect this request, please contact your care provider\n"
            . "immediately.\n\n"
            . "— " . APP_NAME . "\n\n"
            . "CONFIDENTIALITY NOTICE: This message may contain Protected Health\n"
            . "Information (PHI) under HIPAA. Unauthorised disclosure is prohibited.";

        $headers = implode("\r\n", [
            'From: ' . MAIL_FROM_NAME . ' <' . MAIL_FROM . '>',
            'Reply-To: ' . MAIL_FROM,
            'X-Mailer: PHP/' . PHP_VERSION,
            'Content-Type: text/plain; charset=UTF-8',
        ]);

        return @mail($toEmail, $subject, $body, $headers);
    }

    // ── Status helpers ────────────────────────────────────────────────────

    public static function statusLabel(string $status): string
    {
        return match($status) {
            'pending'  => 'Pending Signature',
            'signed'   => 'Signed',
            'declined' => 'Declined',
            'revoked'  => 'Revoked',
            'expired'  => 'Expired',
            default    => ucfirst($status),
        };
    }

    public static function statusBadgeClass(string $status): string
    {
        return match($status) {
            'signed'   => 'success',
            'pending'  => 'warning',
            'revoked',
            'declined' => 'danger',
            'expired'  => 'secondary',
            default    => 'secondary',
        };
    }

    public static function methodLabel(string $method): string
    {
        return match($method) {
            'electronic_app'   => '🖥️ In-App (Electronic)',
            'electronic_email' => '📧 Email Link (Electronic)',
            'paper_upload'     => '📄 Paper (Scanned)',
            default            => $method,
        };
    }
}
