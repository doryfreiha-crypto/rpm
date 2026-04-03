<?php
/**
 * api/condition_guidance.php
 * Returns guidance, escalation criteria, and level info for a condition+level.
 * Also includes auto-suggested level from latest vitals for the patient.
 */
define('SKIP_DISPATCHER', true);
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('doctor', 'nurse', 'app', 'ma', 'admin');

header('Content-Type: application/json');

$conditionKey = $_GET['condition'] ?? '';
$levelCode    = $_GET['level']     ?? '';
$patientId    = (int)($_GET['patient_id'] ?? 0);

if (!$conditionKey || !$levelCode) {
    echo json_encode(['error' => 'Missing parameters']);
    exit;
}

$level      = ConditionService::getLevel($conditionKey, $levelCode);
$escalation = ConditionService::getEscalationCriteria($conditionKey);
$guidance   = ConditionService::getGuidance($conditionKey, $levelCode);

// Check if this patient's record needs_review
$patientRow = null;
$needsReview = false;
if ($patientId) {
    $patientRow  = ConditionService::getPatientLevel($patientId, $conditionKey);
    $needsReview = (bool)($patientRow['needs_review'] ?? false);

    // Suggest auto-level from latest vitals
    $autoLevel = null;
    $latestVital = DB::queryOne(
        'SELECT * FROM vitals WHERE patient_id = ? ORDER BY recorded_at DESC LIMIT 1',
        [$patientId]
    );
    if ($latestVital) {
        $suggestedCode = ConditionService::classifyFromVitals($conditionKey, $latestVital);
        if ($suggestedCode && $suggestedCode !== $levelCode) {
            $autoLevel = ConditionService::getLevel($conditionKey, $suggestedCode);
            if ($autoLevel) $autoLevel['condition_key'] = $conditionKey;
        }
    }
}

echo json_encode([
    'ok'           => true,
    'condition_key'=> $conditionKey,
    'level'        => $level,
    'escalation'   => $escalation,
    'guidance'     => $guidance,
    'needs_review' => $needsReview,
    'auto_level'   => $autoLevel ?? null,
]);
