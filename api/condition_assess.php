<?php
/**
 * api/condition_assess.php
 * Handles: set_level, mark_reviewed, quick_update
 */
define('SKIP_DISPATCHER', true);
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('doctor', 'nurse', 'app', 'ma', 'admin');

header('Content-Type: application/json');

// Accept JSON body
$body = json_decode(file_get_contents('php://input'), true) ?? [];
$action = $body['action'] ?? ($_POST['action'] ?? '');

// CSRF check
$token = $body['_csrf'] ?? ($_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
if (!hash_equals(csrfToken(), $token)) {
    http_response_code(403);
    echo json_encode(['error' => 'CSRF validation failed']);
    exit;
}

$user      = currentUser();
$patientId = (int)($body['patient_id'] ?? 0);

if (!$patientId) {
    echo json_encode(['error' => 'Invalid patient']);
    exit;
}

try {
    switch ($action) {

        case 'set_level': {
            $conditionKey = $body['condition_key'] ?? '';
            $levelCode    = $body['level_code']    ?? '';
            $notes        = trim($body['notes']    ?? '');

            if (!$conditionKey || !$levelCode) {
                echo json_encode(['error' => 'Missing condition or level']);
                exit;
            }
            // Validate condition key
            if (!array_key_exists($conditionKey, ConditionService::CONDITIONS)) {
                echo json_encode(['error' => 'Unknown condition']);
                exit;
            }
            // Validate level code
            $level = ConditionService::getLevel($conditionKey, $levelCode);
            if (!$level) {
                echo json_encode(['error' => 'Unknown level']);
                exit;
            }

            ConditionService::setLevel(
                $patientId,
                $conditionKey,
                $levelCode,
                'manual',
                (int)$user['id'],
                $notes,
                null,
                false
            );

            auditLog('condition_assess', 'patient_condition_levels', $patientId, [
                'condition' => $conditionKey,
                'level'     => $levelCode,
                'source'    => 'manual',
            ]);

            echo json_encode(['ok' => true]);
            break;
        }

        case 'mark_reviewed': {
            $conditionKey = $body['condition_key'] ?? '';
            if (!$conditionKey) {
                echo json_encode(['error' => 'Missing condition key']);
                exit;
            }
            ConditionService::markReviewed($patientId, $conditionKey);
            auditLog('condition_reviewed', 'patient_condition_levels', $patientId, [
                'condition' => $conditionKey,
            ]);
            echo json_encode(['ok' => true]);
            break;
        }

        case 'quick_update': {
            $conditionKey = $body['condition_key'] ?? '';
            $levelCode    = $body['level_code']    ?? '';
            if (!$conditionKey || !$levelCode) {
                echo json_encode(['error' => 'Missing parameters']);
                exit;
            }
            ConditionService::setLevel(
                $patientId, $conditionKey, $levelCode,
                'manual', (int)$user['id'], 'Updated to match auto-suggested level', null, false
            );
            auditLog('condition_assess', 'patient_condition_levels', $patientId, [
                'condition' => $conditionKey, 'level' => $levelCode, 'source' => 'quick_update',
            ]);
            echo json_encode(['ok' => true]);
            break;
        }

        default:
            echo json_encode(['error' => 'Unknown action']);
    }

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
