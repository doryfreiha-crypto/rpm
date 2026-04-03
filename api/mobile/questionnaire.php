<?php
/**
 * Mobile questionnaire API
 *
 * GET  ?patient_id=X                    → assigned protocols for this patient
 * GET  ?patient_id=X&protocol_id=Y      → full protocol (questions + options)
 * POST {patient_id, protocol_id, answers:{qid:value}, notes?}  → submit
 */
ini_set('display_errors', '0');
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING & ~E_DEPRECATED);
ob_start();

define('SKIP_DISPATCHER', true);
require_once __DIR__ . '/../../includes/bootstrap.php';

ob_clean();
header('Content-Type: application/json; charset=utf-8');
mobileCors();

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { ob_end_clean(); http_response_code(204); exit; }

set_error_handler(function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

try {
    requireLogin();
    $user = currentUser();

    $clinicalRoles = ['admin', 'doctor', 'app', 'nurse', 'ma'];
    if (!in_array($user['role'], $clinicalRoles, true)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Access denied.']);
        exit;
    }

    $method    = $_SERVER['REQUEST_METHOD'];
    $patientId = (int)($_GET['patient_id'] ?? 0);

    // ── GET: full protocol with questions ─────────────────────────────────────
    if ($method === 'GET' && $patientId && isset($_GET['protocol_id'])) {
        $protocolId = (int)$_GET['protocol_id'];

        // Verify assignment
        $assignment = DB::queryOne(
            'SELECT pp.*, qp.name, qp.cond_key, qp.frequency, qp.description
               FROM patient_protocols pp
               JOIN questionnaire_protocols qp ON qp.id = pp.protocol_id
              WHERE pp.patient_id = ? AND pp.protocol_id = ?
                AND pp.is_active = 1 AND qp.is_active = 1',
            [$patientId, $protocolId]
        );
        if (!$assignment) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Protocol not assigned to this patient.']);
            exit;
        }

        $full = QuestionnaireService::getProtocolFull($protocolId);
        if (!$full) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Protocol not found.']);
            exit;
        }

        // Flatten sections into an ordered list of questions
        $questions = [];
        foreach ($full['sections'] as $sectionName => $qs) {
            foreach ($qs as $q) {
                $questions[] = [
                    'id'             => (int)$q['id'],
                    'section'        => $q['section'],
                    'sort_order'     => (int)$q['sort_order'],
                    'question_text'  => $q['question_text'],
                    'input_type'     => $q['input_type'],   // boolean|number|text|checkbox|select
                    'unit'           => $q['unit'],
                    'required'       => (bool)$q['required'],
                    'helper_text'    => $q['helper_text'],
                    'auto_flag'      => (bool)$q['auto_flag'],
                    'flag_priority'  => $q['flag_priority'],
                    'flag_message'   => $q['flag_message'],
                    'options'        => array_map(fn($o) => [
                        'value'     => $o['option_value'],
                        'label'     => $o['option_text'],
                        'auto_flag' => (bool)$o['auto_flag'],
                    ], $q['options'] ?? []),
                ];
            }
        }

        echo json_encode([
            'ok'         => true,
            'protocol'   => [
                'id'          => (int)$full['id'],
                'name'        => $full['name'],
                'cond_key'    => $full['cond_key'],
                'description' => $full['description'],
                'frequency'   => $full['frequency'],
            ],
            'assignment' => [
                'next_due_at' => $assignment['next_due_at'],
                'start_date'  => $assignment['start_date'],
                'end_date'    => $assignment['end_date'],
            ],
            'questions'  => $questions,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    // ── GET: list assigned protocols for patient ──────────────────────────────
    if ($method === 'GET' && $patientId) {
        $protocols = QuestionnaireService::getPatientProtocols($patientId);
        $due       = QuestionnaireService::getDueForPatient($patientId);
        $dueIds    = array_column($due, 'protocol_id');

        $result = array_map(fn($p) => [
            'id'               => (int)$p['protocol_id'],
            'name'             => $p['name'],
            'cond_key'         => $p['cond_key'],
            'frequency'        => $p['frequency'],
            'is_active'        => (bool)$p['is_active'],
            'next_due_at'      => $p['next_due_at'],
            'last_submitted_at'=> $p['last_submitted_at'],
            'submission_count' => (int)$p['submission_count'],
            'is_due'           => in_array((int)$p['protocol_id'], array_map('intval', $dueIds)),
        ], $protocols);

        echo json_encode([
            'ok'        => true,
            'protocols' => array_values($result),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    // ── POST: submit answers ──────────────────────────────────────────────────
    if ($method === 'POST') {
        $input      = json_decode(file_get_contents('php://input'), true) ?? [];
        $patientId  = (int)($input['patient_id']  ?? 0);
        $protocolId = (int)($input['protocol_id'] ?? 0);
        $rawAnswers = (array)($input['answers']   ?? []);
        $notes      = trim($input['notes']        ?? '');

        if (!$patientId || !$protocolId) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'patient_id and protocol_id are required.']);
            exit;
        }

        // Verify assignment still active
        $assignment = DB::queryOne(
            'SELECT id FROM patient_protocols
              WHERE patient_id = ? AND protocol_id = ? AND is_active = 1',
            [$patientId, $protocolId]
        );
        if (!$assignment) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Protocol not assigned to this patient.']);
            exit;
        }

        // Normalise answers: keys must be integer question IDs
        $answers = [];
        foreach ($rawAnswers as $qid => $val) {
            $qidInt = (int)$qid;
            if ($qidInt <= 0) continue;
            // Checkbox: array → comma-separated
            $answers[$qidInt] = is_array($val)
                ? implode(',', array_filter(array_map('trim', $val)))
                : trim((string)$val);
        }

        $submissionId = QuestionnaireService::submit(
            $patientId,
            $protocolId,
            $answers,
            (int)$user['id'],
            $notes
        );

        auditLog('mobile_questionnaire_submit', 'questionnaire_submissions', $patientId, [
            'submission_id' => $submissionId,
            'protocol_id'   => $protocolId,
            'submitted_by'  => $user['id'],
        ]);

        echo json_encode([
            'ok'            => true,
            'submission_id' => $submissionId,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed.']);

} catch (Throwable $e) {
    ob_clean();
    http_response_code(500);
    echo json_encode([
        'ok'    => false,
        'error' => $e->getMessage(),
        'file'  => basename($e->getFile()),
        'line'  => $e->getLine(),
    ]);
}
