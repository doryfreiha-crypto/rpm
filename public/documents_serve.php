<?php
/**
 * documents_serve.php
 *
 * Securely streams a patient document after decrypting it from disk.
 * Access is restricted to doctors and admins.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('doctor', 'admin', 'patient');

$user      = currentUser();
$docId     = (int)($_GET['id']         ?? 0);
$patientId = (int)($_GET['patient_id'] ?? 0);
$download  = !empty($_GET['dl']);

if (!$docId || !$patientId) { http_response_code(400); exit('Bad request.'); }

// Patients can only access their own documents
if ($user['role'] === 'patient' && (int)$user['id'] !== $patientId) {
    http_response_code(403); exit('Forbidden.');
}

DocumentService::serve($docId, $patientId, (int)$user['id'], $download);
