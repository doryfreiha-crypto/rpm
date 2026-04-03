<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireLogin();

$user = currentUser();

// Check for pending in-app consent request for this patient
if ($user['role'] === 'patient') {
    $pendingConsent = DB::queryOne(
        "SELECT id FROM patient_consents
          WHERE patient_id=? AND method='electronic_app' AND status='pending'
          ORDER BY created_at DESC LIMIT 1",
        [(int)$user['id']]
    );
    if ($pendingConsent) {
        redirect('/public/patient_consent.php?id=' . $pendingConsent['id']);
    }
}

// Role-specific dashboard data
if ($user['role'] === 'patient') {
    $profile   = PatientService::getProfile((int)$user['id']);
    $vitals    = VitalService::latest((int)$user['id'], 5);
    $alerts    = AlertService::forPatient((int)$user['id'], true);
    $appts     = AppointmentService::forPatient((int)$user['id']);
    $unreadMsg = MessageService::unreadCount((int)$user['id']);
    $viewFile  = 'dashboard_patient.php';
} elseif ($user['role'] === 'doctor') {
    $patients  = PatientService::listForDoctor((int)$user['id']);
    $alerts    = AlertService::forDoctor((int)$user['id'], true);
    $todayAppts= AppointmentService::forDoctor((int)$user['id'], date('Y-m-d'));
    $unreadMsg = MessageService::unreadCount((int)$user['id']);
    $viewFile  = 'dashboard_doctor.php';
} else {
    // Admin — basic stats
    $totalPatients = DB::queryOne("SELECT COUNT(*) c FROM users WHERE role='patient'")['c'] ?? 0;
    $totalDoctors  = DB::queryOne("SELECT COUNT(*) c FROM users WHERE role='doctor'")['c'] ?? 0;
    $openAlerts    = DB::queryOne("SELECT COUNT(*) c FROM alerts WHERE is_read=0")['c'] ?? 0;
    $viewFile      = 'dashboard_admin.php';
}

include __DIR__ . "/{$viewFile}";
