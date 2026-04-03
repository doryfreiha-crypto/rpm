<?php
/**
 * Migration: Clinical Decision Support / Knowledge Base
 * Creates 4 tables and seeds all 9 conditions with levels, escalation criteria, and guidance.
 * Run once: php database/migrate_condition_support.php
 */
require_once __DIR__ . '/../config/database.php';

$pdo = DB::connect();

echo "Creating tables...\n";

// ── 1. Severity Levels ────────────────────────────────────────────────────────
$pdo->exec("
CREATE TABLE IF NOT EXISTS condition_severity_levels (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    condition_key    VARCHAR(30)  NOT NULL,
    level_code       VARCHAR(40)  NOT NULL,
    level_name       VARCHAR(80)  NOT NULL,
    tier             TINYINT      NOT NULL DEFAULT 1 COMMENT '1=advisory 2=warning 3=critical',
    description      TEXT         NULL,
    auto_classifiable TINYINT(1)  NOT NULL DEFAULT 0,
    sort_order       SMALLINT     NOT NULL DEFAULT 0,
    UNIQUE KEY uq_cond_level (condition_key, level_code),
    INDEX idx_condition (condition_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");
echo "  condition_severity_levels OK\n";

// ── 2. Escalation Criteria ────────────────────────────────────────────────────
$pdo->exec("
CREATE TABLE IF NOT EXISTS condition_escalation_criteria (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    condition_key VARCHAR(30) NOT NULL,
    criterion     TEXT        NOT NULL,
    sort_order    SMALLINT    NOT NULL DEFAULT 0,
    INDEX idx_condition (condition_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");
echo "  condition_escalation_criteria OK\n";

// ── 3. Guidance ───────────────────────────────────────────────────────────────
$pdo->exec("
CREATE TABLE IF NOT EXISTS condition_guidance (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    condition_key  VARCHAR(30)  NOT NULL,
    level_code     VARCHAR(40)  NOT NULL,
    guidance_type  ENUM('rn_action','documentation','assessment') NOT NULL,
    step_order     SMALLINT     NOT NULL DEFAULT 0,
    content        TEXT         NOT NULL,
    INDEX idx_cond_level (condition_key, level_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");
echo "  condition_guidance OK\n";

// ── 4. Patient Condition Levels ───────────────────────────────────────────────
$pdo->exec("
CREATE TABLE IF NOT EXISTS patient_condition_levels (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    patient_id    INT UNSIGNED NOT NULL,
    condition_key VARCHAR(30)  NOT NULL,
    level_code    VARCHAR(40)  NOT NULL,
    source        ENUM('manual','auto_vital') NOT NULL DEFAULT 'manual',
    assessed_by   INT UNSIGNED NULL,
    notes         TEXT         NULL,
    vital_id      INT UNSIGNED NULL,
    needs_review  TINYINT(1)   NOT NULL DEFAULT 0
                  COMMENT 'Set when auto_vital changes the level; cleared on manual review',
    assessed_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_patient_condition (patient_id, condition_key),
    INDEX idx_patient (patient_id),
    INDEX idx_condition (condition_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");
echo "  patient_condition_levels OK\n";

// ══════════════════════════════════════════════════════════════════════════════
// SEED DATA
// ══════════════════════════════════════════════════════════════════════════════
echo "\nSeeding data (will skip if already present)...\n";

$existingCount = (int)$pdo->query("SELECT COUNT(*) FROM condition_severity_levels")->fetchColumn();
if ($existingCount > 0) {
    echo "  Data already present ($existingCount levels found). Skipping seed.\n";
    echo "\nDone.\n";
    exit;
}

// ── Helper closures ───────────────────────────────────────────────────────────
$insLevel = $pdo->prepare("INSERT INTO condition_severity_levels
    (condition_key, level_code, level_name, tier, description, auto_classifiable, sort_order)
    VALUES (?, ?, ?, ?, ?, ?, ?)");
$insEsc   = $pdo->prepare("INSERT INTO condition_escalation_criteria
    (condition_key, criterion, sort_order) VALUES (?, ?, ?)");
$insGuid  = $pdo->prepare("INSERT INTO condition_guidance
    (condition_key, level_code, guidance_type, step_order, content) VALUES (?, ?, ?, ?, ?)");

function level($stmt, $cond, $code, $name, $tier, $desc, $auto, $sort) {
    $stmt->execute([$cond, $code, $name, $tier, $desc, $auto, $sort]);
}
function esc($stmt, $cond, $text, $ord) {
    $stmt->execute([$cond, $text, $ord]);
}
function guid($stmt, $cond, $level, $type, $ord, $content) {
    $stmt->execute([$cond, $level, $type, $ord, $content]);
}

// ══════════════════════════════════════════════════════════════════════════════
// 10.1  CONGESTIVE HEART FAILURE
// ══════════════════════════════════════════════════════════════════════════════
$c = 'chf';
level($insLevel, $c, 'chf_stable',   'Stable / Compensated (NYHA I)',      1, 'No limitation of physical activity, no symptoms. Patients can perform daily tasks without HF symptoms.', 1, 1);
level($insLevel, $c, 'chf_mild',     'Mild Limitation (NYHA II)',           2, 'Slight limitation of physical activity. Comfortable at rest, but ordinary activity results in fatigue, palpitations, or dyspnea.', 1, 2);
level($insLevel, $c, 'chf_marked',   'Marked Limitation (NYHA III)',        2, 'Marked limitation. Comfortable at rest, but less than ordinary activity causes fatigue, palpitations, or dyspnea.', 1, 3);
level($insLevel, $c, 'chf_severe',   'Severe / Decompensated (NYHA IV)',    3, 'Severe limitation with symptoms at rest. Unable to carry on any physical activity without discomfort.', 1, 4);

foreach ([
    'Dyspnea at rest', 'O2 sat < 92%', 'Rapid weight gain (>2 lb overnight or >5 lb in a week)',
    'Worsening peripheral edema', 'Chest pain', 'Hypotension (SBP < 90)', 'Altered mental status',
    'HR > 120', 'New or worsening symptoms'
] as $i => $e) esc($insEsc, $c, $e, $i + 1);

// Stable guidance
guid($insGuid, $c, 'chf_stable', 'rn_action', 1, 'Reinforce medication adherence (diuretic, ACE/ARB/ARNI, BB, MRA as applicable)');
guid($insGuid, $c, 'chf_stable', 'rn_action', 2, 'Confirm daily weight monitoring and sodium restriction (<2g/day)');
guid($insGuid, $c, 'chf_stable', 'rn_action', 3, 'Schedule routine follow up');
guid($insGuid, $c, 'chf_stable', 'documentation', 1, 'NYHA Class');
guid($insGuid, $c, 'chf_stable', 'documentation', 2, 'Baseline and current weight');
guid($insGuid, $c, 'chf_stable', 'documentation', 3, 'Edema status');
guid($insGuid, $c, 'chf_stable', 'documentation', 4, 'Dyspnea status');
guid($insGuid, $c, 'chf_stable', 'documentation', 5, 'Medication adherence (Symptomatic/Asymptomatic)');
// Mild/marked share same "suboptimal" guidance
foreach (['chf_mild', 'chf_marked'] as $lc) {
    guid($insGuid, $c, $lc, 'rn_action', 1, 'Confirm weight change from baseline');
    guid($insGuid, $c, $lc, 'rn_action', 2, 'Assess dyspnea (rest vs exertion)');
    guid($insGuid, $c, $lc, 'rn_action', 3, 'Assess orthopnea (number of pillows needed)');
    guid($insGuid, $c, $lc, 'rn_action', 4, 'Assess contributing / exacerbating factors');
    guid($insGuid, $c, $lc, 'rn_action', 5, 'Notify provider if new or worsening from baseline');
    guid($insGuid, $c, $lc, 'documentation', 1, 'Weight change from baseline');
    guid($insGuid, $c, $lc, 'documentation', 2, 'Dyspnea severity (rest vs exertion)');
    guid($insGuid, $c, $lc, 'documentation', 3, 'Number of pillows needed (orthopnea)');
    guid($insGuid, $c, $lc, 'documentation', 4, 'Edema grade');
    guid($insGuid, $c, $lc, 'documentation', 5, 'O2 saturation');
    guid($insGuid, $c, $lc, 'documentation', 6, 'Medication adherence and exacerbating factors');
    guid($insGuid, $c, $lc, 'documentation', 7, 'Provider notified time and response');
}
guid($insGuid, $c, 'chf_severe', 'rn_action', 1, 'Immediate assessment — full vital signs');
guid($insGuid, $c, 'chf_severe', 'rn_action', 2, 'Assess O2 saturation and apply oxygen per protocol');
guid($insGuid, $c, 'chf_severe', 'rn_action', 3, 'Assess lung sounds and peripheral perfusion');
guid($insGuid, $c, 'chf_severe', 'rn_action', 4, 'Notify provider STAT');
guid($insGuid, $c, 'chf_severe', 'rn_action', 5, 'Activate emergency transfer protocol if unstable');
guid($insGuid, $c, 'chf_severe', 'documentation', 1, 'Full vital signs');
guid($insGuid, $c, 'chf_severe', 'documentation', 2, 'O2 saturation and oxygen device/flow rate');
guid($insGuid, $c, 'chf_severe', 'documentation', 3, 'Lung findings');
guid($insGuid, $c, 'chf_severe', 'documentation', 4, 'Edema grade');
guid($insGuid, $c, 'chf_severe', 'documentation', 5, 'Mental status');
guid($insGuid, $c, 'chf_severe', 'documentation', 6, 'Actions taken');
guid($insGuid, $c, 'chf_severe', 'documentation', 7, 'Provider notified time and response');

// ══════════════════════════════════════════════════════════════════════════════
// 10.2  HYPERTENSION
// ══════════════════════════════════════════════════════════════════════════════
$c = 'hypertension';
level($insLevel, $c, 'htn_controlled', 'Controlled (BP < 130/80)',           1, 'Blood pressure at goal. With or without medications.', 1, 1);
level($insLevel, $c, 'htn_stage1',     'Stage 1 (130–139 / 80–89)',          1, 'Mildly elevated BP. Confirm repeated reading. Assess ASCVD risk, symptoms, and medication compliance.', 1, 2);
level($insLevel, $c, 'htn_stage2',     'Stage 2 (≥ 140 / ≥ 90)',             2, 'Significantly elevated BP. Assess for red flag symptoms. Notify provider if sustained.', 1, 3);
level($insLevel, $c, 'htn_crisis',     'Hypertensive Crisis (≥ 180 / ≥ 120)',3, 'Hypertensive emergency. Immediate repeat manual BP. Notify provider immediately. Activate emergency protocol if unstable.', 1, 4);

foreach ([
    'BP > 180 systolic OR > 120 diastolic', 'Chest pain or pressure',
    'Shortness of breath', 'Neurologic deficits (BEFAST)', 'Severe headache',
    'Visual changes', 'Altered mental status', 'O2 saturation decline',
    'Repeated Stage 2 readings despite medication compliance'
] as $i => $e) esc($insEsc, $c, $e, $i + 1);

guid($insGuid, $c, 'htn_controlled', 'rn_action', 1, 'Reinforce medication adherence');
guid($insGuid, $c, 'htn_controlled', 'rn_action', 2, 'Reinforce lifestyle modifications (diet, exercise, weight, smoking)');
guid($insGuid, $c, 'htn_controlled', 'rn_action', 3, 'Confirm BP monitoring technique and cuff size');
guid($insGuid, $c, 'htn_controlled', 'rn_action', 4, 'Schedule routine follow up');
guid($insGuid, $c, 'htn_controlled', 'documentation', 1, 'BP reading, cuff size, position');
guid($insGuid, $c, 'htn_controlled', 'documentation', 2, 'Symptoms, if present');
guid($insGuid, $c, 'htn_controlled', 'documentation', 3, 'Medication compliance');

guid($insGuid, $c, 'htn_stage1', 'rn_action', 1, 'Confirm repeated reading after 5 minutes rest');
guid($insGuid, $c, 'htn_stage1', 'rn_action', 2, 'Assess ASCVD risk factors');
guid($insGuid, $c, 'htn_stage1', 'rn_action', 3, 'Assess for symptoms (headache, visual changes, chest pain)');
guid($insGuid, $c, 'htn_stage1', 'rn_action', 4, 'Assess medication compliance');
guid($insGuid, $c, 'htn_stage1', 'rn_action', 5, 'Notify provider if reading is persistent');
guid($insGuid, $c, 'htn_stage1', 'documentation', 1, 'All BP readings with time intervals');
guid($insGuid, $c, 'htn_stage1', 'documentation', 2, 'Symptoms');
guid($insGuid, $c, 'htn_stage1', 'documentation', 3, 'Medication compliance');
guid($insGuid, $c, 'htn_stage1', 'documentation', 4, 'Exacerbating factors');

guid($insGuid, $c, 'htn_stage2', 'rn_action', 1, 'Confirm repeated reading after 5 minutes');
guid($insGuid, $c, 'htn_stage2', 'rn_action', 2, 'Assess for red flag symptoms (BEFAST, chest pain, SOB)');
guid($insGuid, $c, 'htn_stage2', 'rn_action', 3, 'Assess medication compliance and exacerbating factors');
guid($insGuid, $c, 'htn_stage2', 'rn_action', 4, 'Notify provider if sustained elevation');
guid($insGuid, $c, 'htn_stage2', 'documentation', 1, 'All BP readings');
guid($insGuid, $c, 'htn_stage2', 'documentation', 2, 'Symptoms (neurologic, cardiac, general)');
guid($insGuid, $c, 'htn_stage2', 'documentation', 3, 'Medication compliance and exacerbating factors');
guid($insGuid, $c, 'htn_stage2', 'documentation', 4, 'Provider notified time and response');
guid($insGuid, $c, 'htn_stage2', 'assessment', 1, 'BEFAST screen: Balance, Eyes, Face drooping, Arm weakness, Speech, Time');
guid($insGuid, $c, 'htn_stage2', 'assessment', 2, 'Cardiac: Chest pain or pressure, radiation to jaw/arm, shortness of breath?');
guid($insGuid, $c, 'htn_stage2', 'assessment', 3, 'Medication triggers: NSAIDs, decongestants, steroids, stimulants?');

guid($insGuid, $c, 'htn_crisis', 'rn_action', 1, 'Immediate repeat manual BP (verify reading)');
guid($insGuid, $c, 'htn_crisis', 'rn_action', 2, 'Remain with patient — do not leave unattended');
guid($insGuid, $c, 'htn_crisis', 'rn_action', 3, 'Assess for neurologic and cardiac symptoms (BEFAST)');
guid($insGuid, $c, 'htn_crisis', 'rn_action', 4, 'Notify provider STAT');
guid($insGuid, $c, 'htn_crisis', 'rn_action', 5, 'Activate emergency transfer protocol if unstable');
guid($insGuid, $c, 'htn_crisis', 'rn_action', 6, 'Monitor BP every 15–30 minutes');
guid($insGuid, $c, 'htn_crisis', 'documentation', 1, 'All BP readings with timestamps');
guid($insGuid, $c, 'htn_crisis', 'documentation', 2, 'Neurologic status (BEFAST)');
guid($insGuid, $c, 'htn_crisis', 'documentation', 3, 'Cardiac symptoms');
guid($insGuid, $c, 'htn_crisis', 'documentation', 4, 'Full vital signs');
guid($insGuid, $c, 'htn_crisis', 'documentation', 5, 'Provider notified time, response, and actions taken');
guid($insGuid, $c, 'htn_crisis', 'assessment', 1, 'BEFAST neurological screen — if positive, activate stroke protocol immediately');
guid($insGuid, $c, 'htn_crisis', 'assessment', 2, 'Cardiac assessment: Chest pain, radiation, shortness of breath?');
guid($insGuid, $c, 'htn_crisis', 'assessment', 3, 'Substance/medication review: Cocaine, amphetamines, NSAIDs, decongestants?');

// ══════════════════════════════════════════════════════════════════════════════
// 10.3  TYPE 2 DIABETES
// ══════════════════════════════════════════════════════════════════════════════
$c = 'diabetes_t2';
level($insLevel, $c, 'dm_controlled',    'Controlled',              1, 'A1c at goal. Fasting glucose 80–130 mg/dL. Postprandial < 180 mg/dL.', 1, 1);
level($insLevel, $c, 'dm_hyperglycemia', 'Hyperglycemia',           2, 'A1c above goal. Fasting > 130 or random 180–300 mg/dL.', 1, 2);
level($insLevel, $c, 'dm_hypoglycemia',  'Hypoglycemia (< 70)',     2, 'Blood glucose < 70 mg/dL. Severe if < 54 mg/dL.', 1, 3);
level($insLevel, $c, 'dm_critical',      'Critical (DKA / HHS Risk)',3,'Blood glucose > 300 mg/dL or < 54 mg/dL. Risk of DKA or Hyperosmolar Hyperglycemic State.', 1, 4);

foreach ([
    'Glucose > 300 mg/dL or > 600 mg/dL', 'Glucose < 54 mg/dL',
    'Altered mental status', 'Persistent vomiting', 'Rapid deep breathing (Kussmaul)',
    'Chest pain', 'Signs of DKA: abdominal pain, fruity breath, confusion',
    'Repeated glucose > 250 mg/dL despite medication adherence'
] as $i => $e) esc($insEsc, $c, $e, $i + 1);

guid($insGuid, $c, 'dm_controlled', 'rn_action', 1, 'Reinforce medication adherence');
guid($insGuid, $c, 'dm_controlled', 'rn_action', 2, 'Review glucose logs and encourage monitoring');
guid($insGuid, $c, 'dm_controlled', 'rn_action', 3, 'Reinforce diet and exercise education');
guid($insGuid, $c, 'dm_controlled', 'rn_action', 4, 'Confirm monitoring technique');
guid($insGuid, $c, 'dm_controlled', 'documentation', 1, 'Most recent A1c');
guid($insGuid, $c, 'dm_controlled', 'documentation', 2, 'Glucose logs');
guid($insGuid, $c, 'dm_controlled', 'documentation', 3, 'Hypoglycemia episodes (Y/N)');
guid($insGuid, $c, 'dm_controlled', 'documentation', 4, 'Medication compliance');

guid($insGuid, $c, 'dm_hyperglycemia', 'rn_action', 1, 'Repeat glucose reading if needed');
guid($insGuid, $c, 'dm_hyperglycemia', 'rn_action', 2, 'Assess symptoms: polyuria, polydipsia, fatigue, blurred vision');
guid($insGuid, $c, 'dm_hyperglycemia', 'rn_action', 3, 'Assess contributing factors: missed meds, infection, steroid use, diet changes');
guid($insGuid, $c, 'dm_hyperglycemia', 'rn_action', 4, 'Notify provider if persistent elevation');
guid($insGuid, $c, 'dm_hyperglycemia', 'documentation', 1, 'Glucose value and time of reading');
guid($insGuid, $c, 'dm_hyperglycemia', 'documentation', 2, 'Symptoms');
guid($insGuid, $c, 'dm_hyperglycemia', 'documentation', 3, 'Medication compliance');
guid($insGuid, $c, 'dm_hyperglycemia', 'documentation', 4, 'Illness or contributing factors');
guid($insGuid, $c, 'dm_hyperglycemia', 'documentation', 5, 'Provider notified time and response');

guid($insGuid, $c, 'dm_hypoglycemia', 'rn_action', 1, 'Confirm glucose reading');
guid($insGuid, $c, 'dm_hypoglycemia', 'rn_action', 2, 'Assess symptoms (shakiness, diaphoresis, confusion, pallor)');
guid($insGuid, $c, 'dm_hypoglycemia', 'rn_action', 3, 'If conscious and able to swallow: treat per hypoglycemia protocol (15g fast-acting carbs)');
guid($insGuid, $c, 'dm_hypoglycemia', 'rn_action', 4, 'Recheck glucose in 15 minutes');
guid($insGuid, $c, 'dm_hypoglycemia', 'rn_action', 5, 'Notify provider if severe (< 54) or recurrent');
guid($insGuid, $c, 'dm_hypoglycemia', 'documentation', 1, 'Glucose value and time');
guid($insGuid, $c, 'dm_hypoglycemia', 'documentation', 2, 'Symptoms and mental status');
guid($insGuid, $c, 'dm_hypoglycemia', 'documentation', 3, 'Treatment administered and response');
guid($insGuid, $c, 'dm_hypoglycemia', 'documentation', 4, 'Provider notified time and response');

guid($insGuid, $c, 'dm_critical', 'rn_action', 1, 'Recheck glucose immediately');
guid($insGuid, $c, 'dm_critical', 'rn_action', 2, 'Assess for DKA signs: abdominal pain, fruity breath, rapid breathing, nausea/vomiting');
guid($insGuid, $c, 'dm_critical', 'rn_action', 3, 'Assess for HHS signs: severe dehydration, profound confusion, gradual decline');
guid($insGuid, $c, 'dm_critical', 'rn_action', 4, 'Assess mental status');
guid($insGuid, $c, 'dm_critical', 'rn_action', 5, 'Notify provider STAT');
guid($insGuid, $c, 'dm_critical', 'rn_action', 6, 'Activate emergency protocol if unstable');
guid($insGuid, $c, 'dm_critical', 'documentation', 1, 'Glucose value and time of reading');
guid($insGuid, $c, 'dm_critical', 'documentation', 2, 'Full vital signs');
guid($insGuid, $c, 'dm_critical', 'documentation', 3, 'Mental status');
guid($insGuid, $c, 'dm_critical', 'documentation', 4, 'DKA/HHS symptoms present');
guid($insGuid, $c, 'dm_critical', 'documentation', 5, 'Actions taken');
guid($insGuid, $c, 'dm_critical', 'documentation', 6, 'Provider notified time and response');
guid($insGuid, $c, 'dm_critical', 'assessment', 1, 'DKA: Glucose > 250, nausea, vomiting, abdominal pain, fruity breath, rapid breathing, known insulin omission?');
guid($insGuid, $c, 'dm_critical', 'assessment', 2, 'HHS: Glucose > 600, severe dehydration, dry skin, profound confusion, elderly T2 patient with infection?');

// ══════════════════════════════════════════════════════════════════════════════
// 10.4  COPD
// ══════════════════════════════════════════════════════════════════════════════
$c = 'copd';
level($insLevel, $c, 'copd_stable', 'Stable / Baseline',          1, 'Usual dyspnea, baseline O2 saturation, no increase in cough or sputum production.', 1, 1);
level($insLevel, $c, 'copd_early',  'Early / Mild Exacerbation',   2, 'Increased dyspnea, increased cough or sputum, mild increase in oxygen requirement. Stable vitals.', 1, 2);
level($insLevel, $c, 'copd_severe', 'Severe Exacerbation',         3, 'Dyspnea at rest, RR > 30, SpO2 < 88%, significant work of breathing, new confusion, or cyanosis.', 1, 3);

foreach ([
    'New or worsening dyspnea at rest', 'SpO2 < 88% or decline from baseline',
    'RR > 22', 'Unable to speak in full sentences', 'New confusion or somnolence',
    'Chest pain', 'Cyanosis', 'HR > 120', 'Hypotension', 'Fever with respiratory symptoms'
] as $i => $e) esc($insEsc, $c, $e, $i + 1);

guid($insGuid, $c, 'copd_stable', 'rn_action', 1, 'Confirm baseline oxygen needs and O2 device');
guid($insGuid, $c, 'copd_stable', 'rn_action', 2, 'Confirm compliance with maintenance inhalers');
guid($insGuid, $c, 'copd_stable', 'rn_action', 3, 'Monitor vital signs per schedule');
guid($insGuid, $c, 'copd_stable', 'documentation', 1, 'Baseline O2 saturation and O2 device');
guid($insGuid, $c, 'copd_stable', 'documentation', 2, 'Dyspnea at baseline');
guid($insGuid, $c, 'copd_stable', 'documentation', 3, 'Maintenance medications taken');
guid($insGuid, $c, 'copd_stable', 'documentation', 4, 'Rescue inhaler use frequency');

guid($insGuid, $c, 'copd_early', 'rn_action', 1, 'Repeat vitals and pulse oximetry');
guid($insGuid, $c, 'copd_early', 'rn_action', 2, 'Assess dyspnea level and ability to speak in full sentences');
guid($insGuid, $c, 'copd_early', 'rn_action', 3, 'Assess sputum production (volume and color change)');
guid($insGuid, $c, 'copd_early', 'rn_action', 4, 'Assess potential triggers (infection, allergen, cold air)');
guid($insGuid, $c, 'copd_early', 'rn_action', 5, 'Notify provider if persistent change or increased O2 requirement');
guid($insGuid, $c, 'copd_early', 'documentation', 1, 'Full vital signs');
guid($insGuid, $c, 'copd_early', 'documentation', 2, 'SpO2 and O2 device/flow rate');
guid($insGuid, $c, 'copd_early', 'documentation', 3, 'Dyspnea (rest vs exertion) and speech assessment');
guid($insGuid, $c, 'copd_early', 'documentation', 4, 'Sputum description');
guid($insGuid, $c, 'copd_early', 'documentation', 5, 'Trigger assessment and provider notified time');

guid($insGuid, $c, 'copd_severe', 'rn_action', 1, 'Immediate assessment — full vital signs and focused respiratory exam');
guid($insGuid, $c, 'copd_severe', 'rn_action', 2, 'Apply oxygen per protocol');
guid($insGuid, $c, 'copd_severe', 'rn_action', 3, 'Notify provider STAT');
guid($insGuid, $c, 'copd_severe', 'rn_action', 4, 'Prepare for transfer if ordered (do not leave patient unattended)');
guid($insGuid, $c, 'copd_severe', 'documentation', 1, 'Full vital signs with O2 saturation and device');
guid($insGuid, $c, 'copd_severe', 'documentation', 2, 'Respiratory effort: speaking in full sentences? Accessory muscle use?');
guid($insGuid, $c, 'copd_severe', 'documentation', 3, 'Mental status (new confusion, somnolence)');
guid($insGuid, $c, 'copd_severe', 'documentation', 4, 'Cyanosis present?');
guid($insGuid, $c, 'copd_severe', 'documentation', 5, 'Interventions and provider notified time and response');
guid($insGuid, $c, 'copd_severe', 'assessment', 1, 'Work of breathing: speaking in full sentences? Using accessory muscles?');
guid($insGuid, $c, 'copd_severe', 'assessment', 2, 'Oxygen: SpO2 below baseline? New or increased O2 requirement?');
guid($insGuid, $c, 'copd_severe', 'assessment', 3, 'Mental status: new confusion, somnolence, or headache?');
guid($insGuid, $c, 'copd_severe', 'assessment', 4, 'Sputum: increased volume or color change suggesting infection?');

// ══════════════════════════════════════════════════════════════════════════════
// 10.5  PNEUMONIA
// ══════════════════════════════════════════════════════════════════════════════
$c = 'pneumonia';
level($insLevel, $c, 'pna_mild',     'Mild / Stable',  1, 'SpO2 > 92%, RR < 22, stable BP, mild cough or fever.', 1, 1);
level($insLevel, $c, 'pna_moderate', 'Moderate',       2, 'SpO2 90–92%, RR 22–29, fever, productive cough, mild dyspnea.', 1, 2);
level($insLevel, $c, 'pna_severe',   'Severe / Critical',3,'SpO2 < 90%, RR > 30, hypotension, altered mental status, or cyanosis.', 1, 3);

foreach ([
    'SpO2 < 92% or decline from baseline', 'RR > 30',
    'SBP < 90 mmHg', 'HR > 125 bpm', 'Persistent fever > 39.4°C (103°F)',
    'Acute confusion or altered mental status', 'Increased work of breathing',
    'Cyanosis', 'Unable to speak in full sentences'
] as $i => $e) esc($insEsc, $c, $e, $i + 1);

guid($insGuid, $c, 'pna_mild', 'rn_action', 1, 'Obtain full vital signs and assess lung sounds');
guid($insGuid, $c, 'pna_mild', 'rn_action', 2, 'Assess sputum characteristics and hydration status');
guid($insGuid, $c, 'pna_mild', 'rn_action', 3, 'Reinforce antibiotic adherence and encourage fluids');
guid($insGuid, $c, 'pna_mild', 'rn_action', 4, 'Schedule follow up and monitor symptom trend');
guid($insGuid, $c, 'pna_mild', 'documentation', 1, 'Vitals trend and O2 saturation');
guid($insGuid, $c, 'pna_mild', 'documentation', 2, 'Lung sounds');
guid($insGuid, $c, 'pna_mild', 'documentation', 3, 'Cough / sputum description');
guid($insGuid, $c, 'pna_mild', 'documentation', 4, 'Temperature');
guid($insGuid, $c, 'pna_mild', 'documentation', 5, 'Antibiotic adherence');

guid($insGuid, $c, 'pna_moderate', 'rn_action', 1, 'Obtain full vitals and assess work of breathing');
guid($insGuid, $c, 'pna_moderate', 'rn_action', 2, 'Assess chest pain, hydration, and oxygen requirements');
guid($insGuid, $c, 'pna_moderate', 'rn_action', 3, 'Review medication adherence');
guid($insGuid, $c, 'pna_moderate', 'rn_action', 4, 'Notify provider if no improvement or if condition worsens');
guid($insGuid, $c, 'pna_moderate', 'rn_action', 5, 'Monitor regularly (q2-4h or per protocol)');
guid($insGuid, $c, 'pna_moderate', 'documentation', 1, 'Full vitals');
guid($insGuid, $c, 'pna_moderate', 'documentation', 2, 'O2 saturation and oxygen device');
guid($insGuid, $c, 'pna_moderate', 'documentation', 3, 'Lung sounds');
guid($insGuid, $c, 'pna_moderate', 'documentation', 4, 'Symptom progression');
guid($insGuid, $c, 'pna_moderate', 'documentation', 5, 'Provider notified time and response');

guid($insGuid, $c, 'pna_severe', 'rn_action', 1, 'Remain with patient — immediate respiratory assessment');
guid($insGuid, $c, 'pna_severe', 'rn_action', 2, 'Obtain full vitals and assess mental status');
guid($insGuid, $c, 'pna_severe', 'rn_action', 3, 'Apply oxygen per protocol');
guid($insGuid, $c, 'pna_severe', 'rn_action', 4, 'Notify provider STAT');
guid($insGuid, $c, 'pna_severe', 'rn_action', 5, 'Activate emergency protocol if unstable');
guid($insGuid, $c, 'pna_severe', 'documentation', 1, 'Full vital signs');
guid($insGuid, $c, 'pna_severe', 'documentation', 2, 'Respiratory effort and O2 requirements');
guid($insGuid, $c, 'pna_severe', 'documentation', 3, 'Mental status');
guid($insGuid, $c, 'pna_severe', 'documentation', 4, 'Interventions and timeline');
guid($insGuid, $c, 'pna_severe', 'documentation', 5, 'Provider notified time and response');

// ══════════════════════════════════════════════════════════════════════════════
// 10.6  SEPSIS
// ══════════════════════════════════════════════════════════════════════════════
$c = 'sepsis';
level($insLevel, $c, 'sepsis_stable',    'Stable Infection',    1, 'Signs of infection (fever, cough, dysuria) with stable vital signs and no organ dysfunction.', 1, 1);
level($insLevel, $c, 'sepsis_suspected', 'Suspected Sepsis',    2, 'Infection + 2 or more of: RR > 22, SBP < 100, HR > 100, new confusion, hypoxia, or decreased urine output.', 1, 2);
level($insLevel, $c, 'sepsis_shock',     'Septic Shock',        3, 'Persistent hypotension (SBP < 90), altered mental status, and signs of poor perfusion despite fluid resuscitation.', 1, 3);

foreach ([
    'New confusion or acute change in mental status', 'RR > 22',
    'SBP < 100 mmHg or drop > 40 from baseline', 'HR 100–110 sustained',
    'New oxygen requirement', 'Decreased urine output',
    'Fever > 38.3°C (101°F) or hypothermia < 36°C (96.8°F)',
    'Acute functional decline', '"Not acting like themselves" — any acute change from baseline',
    'Cool, clammy, mottled skin (poor perfusion)'
] as $i => $e) esc($insEsc, $c, $e, $i + 1);

guid($insGuid, $c, 'sepsis_stable', 'rn_action', 1, 'Obtain full vital signs and assess infection source');
guid($insGuid, $c, 'sepsis_stable', 'rn_action', 2, 'Assess baseline mental status');
guid($insGuid, $c, 'sepsis_stable', 'rn_action', 3, 'Monitor vital signs per protocol and encourage hydration');
guid($insGuid, $c, 'sepsis_stable', 'rn_action', 4, 'Notify provider of suspected infection');
guid($insGuid, $c, 'sepsis_stable', 'documentation', 1, 'Vital signs');
guid($insGuid, $c, 'sepsis_stable', 'documentation', 2, 'Infection source (cough, dysuria, wound change, fever)');
guid($insGuid, $c, 'sepsis_stable', 'documentation', 3, 'Baseline mental status');

guid($insGuid, $c, 'sepsis_suspected', 'rn_action', 1, 'Repeat vital signs within 1 hour');
guid($insGuid, $c, 'sepsis_suspected', 'rn_action', 2, 'Full mental status assessment (compare to baseline)');
guid($insGuid, $c, 'sepsis_suspected', 'rn_action', 3, 'Assess urine output');
guid($insGuid, $c, 'sepsis_suspected', 'rn_action', 4, 'Notify provider STAT');
guid($insGuid, $c, 'sepsis_suspected', 'rn_action', 5, 'Prepare for labs per protocol');
guid($insGuid, $c, 'sepsis_suspected', 'documentation', 1, 'Full vital signs with timestamps');
guid($insGuid, $c, 'sepsis_suspected', 'documentation', 2, 'Baseline comparison');
guid($insGuid, $c, 'sepsis_suspected', 'documentation', 3, 'Urine output');
guid($insGuid, $c, 'sepsis_suspected', 'documentation', 4, 'O2 requirement');
guid($insGuid, $c, 'sepsis_suspected', 'documentation', 5, 'Provider notified time and response');
guid($insGuid, $c, 'sepsis_suspected', 'assessment', 1, 'Is this patient acting differently from their baseline?');
guid($insGuid, $c, 'sepsis_suspected', 'assessment', 2, 'SIRS screen: RR > 22, HR > 100, SBP < 100, Temp > 38.3 or < 36?');
guid($insGuid, $c, 'sepsis_suspected', 'assessment', 3, 'Urine output: Reduced today?');
guid($insGuid, $c, 'sepsis_suspected', 'assessment', 4, 'Skin: Cool, clammy, mottled?');

guid($insGuid, $c, 'sepsis_shock', 'rn_action', 1, 'Remain with patient — do not leave unattended');
guid($insGuid, $c, 'sepsis_shock', 'rn_action', 2, 'Obtain full vital signs');
guid($insGuid, $c, 'sepsis_shock', 'rn_action', 3, 'Apply oxygen per protocol');
guid($insGuid, $c, 'sepsis_shock', 'rn_action', 4, 'Notify provider STAT — activate emergency protocol');
guid($insGuid, $c, 'sepsis_shock', 'rn_action', 5, 'Prepare for emergency transfer');
guid($insGuid, $c, 'sepsis_shock', 'documentation', 1, 'Full vital signs');
guid($insGuid, $c, 'sepsis_shock', 'documentation', 2, 'Mental status and perfusion signs');
guid($insGuid, $c, 'sepsis_shock', 'documentation', 3, 'Interventions and timeline');
guid($insGuid, $c, 'sepsis_shock', 'documentation', 4, 'Provider notified time and response');

// ══════════════════════════════════════════════════════════════════════════════
// 10.7  UTI (manual assessment only)
// ══════════════════════════════════════════════════════════════════════════════
$c = 'uti';
level($insLevel, $c, 'uti_none',        'No Infection / Likely ASB', 1, 'No urinary symptoms, no systemic signs of infection. Asymptomatic bacteriuria should generally not be treated.', 0, 1);
level($insLevel, $c, 'uti_possible',    'Possible Symptomatic UTI',  2, 'New dysuria, urinary symptoms with clinical change, or catheter with mild symptoms.', 0, 2);
level($insLevel, $c, 'uti_complicated', 'Complicated UTI / Urosepsis Risk', 3, 'Flank pain/CVA tenderness + fever, systemic instability, altered mental status, or sepsis indicators.', 0, 3);

foreach ([
    'Fever with urinary symptoms', 'Rigors or systemic instability',
    'New confusion or altered mental status with abnormal vitals',
    'RR > 22, SBP < 100, new oxygen requirement (sepsis criteria)',
    'Flank pain or CVA tenderness', 'Persistent vomiting',
    'Catheter-associated UTI with systemic signs'
] as $i => $e) esc($insEsc, $c, $e, $i + 1);

guid($insGuid, $c, 'uti_none', 'rn_action', 1, 'Obtain vital signs and assess baseline mental status');
guid($insGuid, $c, 'uti_none', 'rn_action', 2, 'Evaluate other causes: dehydration, constipation, medications');
guid($insGuid, $c, 'uti_none', 'rn_action', 3, 'Monitor and document');
guid($insGuid, $c, 'uti_none', 'documentation', 1, 'Vital signs');
guid($insGuid, $c, 'uti_none', 'documentation', 2, 'Baseline mentation');
guid($insGuid, $c, 'uti_none', 'documentation', 3, 'Urinary symptoms (absent)');
guid($insGuid, $c, 'uti_none', 'documentation', 4, 'Hydration status');

guid($insGuid, $c, 'uti_possible', 'rn_action', 1, 'Obtain vital signs and compare to baseline');
guid($insGuid, $c, 'uti_possible', 'rn_action', 2, 'Symptom screen: dysuria, frequency, urgency, suprapubic pain, catheter status');
guid($insGuid, $c, 'uti_possible', 'rn_action', 3, 'Assess contributing factors (dehydration, catheter, recent procedures)');
guid($insGuid, $c, 'uti_possible', 'rn_action', 4, 'Notify provider and obtain UA/urine culture per protocol');
guid($insGuid, $c, 'uti_possible', 'documentation', 1, 'Vital signs');
guid($insGuid, $c, 'uti_possible', 'documentation', 2, 'Urinary symptoms (present or absent), onset');
guid($insGuid, $c, 'uti_possible', 'documentation', 3, 'Baseline comparison');
guid($insGuid, $c, 'uti_possible', 'documentation', 4, 'Urine output and catheter status');
guid($insGuid, $c, 'uti_possible', 'documentation', 5, 'Provider notified time and response');

guid($insGuid, $c, 'uti_complicated', 'rn_action', 1, 'Immediate assessment — full vital signs');
guid($insGuid, $c, 'uti_complicated', 'rn_action', 2, 'Assess mental status, oxygen requirement, and pain location');
guid($insGuid, $c, 'uti_complicated', 'rn_action', 3, 'Notify provider STAT');
guid($insGuid, $c, 'uti_complicated', 'rn_action', 4, 'Activate emergency protocol if sepsis signs present');
guid($insGuid, $c, 'uti_complicated', 'documentation', 1, 'Full vital signs');
guid($insGuid, $c, 'uti_complicated', 'documentation', 2, 'Mental status and mentation change from baseline');
guid($insGuid, $c, 'uti_complicated', 'documentation', 3, 'Oxygen requirements');
guid($insGuid, $c, 'uti_complicated', 'documentation', 4, 'Pain location (flank vs suprapubic)');
guid($insGuid, $c, 'uti_complicated', 'documentation', 5, 'Provider notified time and response');

// ══════════════════════════════════════════════════════════════════════════════
// 10.8  AKI
// ══════════════════════════════════════════════════════════════════════════════
$c = 'aki';
level($insLevel, $c, 'aki_stable', 'Stable / Baseline',  1, 'Normal intake, normal urine output, stable vital signs.', 1, 1);
level($insLevel, $c, 'aki_early',  'Early AKI Risk',      2, 'Decreased intake, mild hypotension, or reduced urine output. Stable but at risk.', 1, 2);
level($insLevel, $c, 'aki_severe', 'Severe AKI / Hypoperfusion', 3, 'Hypotension (SBP < 90), confusion, significantly reduced urine output, or rapid clinical decline.', 1, 3);

foreach ([
    'SBP < 90 mmHg', 'New confusion or decreased urine output',
    'Significant change from baseline — hypotension',
    'Severe weakness or lethargy', 'Rapid decline in clinical status',
    'Signs of poor perfusion: cold, clammy, altered mental status'
] as $i => $e) esc($insEsc, $c, $e, $i + 1);

guid($insGuid, $c, 'aki_stable', 'rn_action', 1, 'Encourage hydration and monitor intake/output');
guid($insGuid, $c, 'aki_stable', 'rn_action', 2, 'Monitor vital signs per schedule');
guid($insGuid, $c, 'aki_stable', 'documentation', 1, 'Intake and output');
guid($insGuid, $c, 'aki_stable', 'documentation', 2, 'Vital signs');

guid($insGuid, $c, 'aki_early', 'rn_action', 1, 'Repeat vital signs');
guid($insGuid, $c, 'aki_early', 'rn_action', 2, 'Assess fluid intake and output trend');
guid($insGuid, $c, 'aki_early', 'rn_action', 3, 'Review nephrotoxic medications (NSAIDs, diuretics, contrast agents)');
guid($insGuid, $c, 'aki_early', 'rn_action', 4, 'Notify provider');
guid($insGuid, $c, 'aki_early', 'documentation', 1, 'Vital signs');
guid($insGuid, $c, 'aki_early', 'documentation', 2, 'Intake and output');
guid($insGuid, $c, 'aki_early', 'documentation', 3, 'Medication review (nephrotoxic agents)');
guid($insGuid, $c, 'aki_early', 'documentation', 4, 'Provider notified time and response');

guid($insGuid, $c, 'aki_severe', 'rn_action', 1, 'Immediate assessment — full vital signs');
guid($insGuid, $c, 'aki_severe', 'rn_action', 2, 'Assess mental status and perfusion');
guid($insGuid, $c, 'aki_severe', 'rn_action', 3, 'Notify provider STAT');
guid($insGuid, $c, 'aki_severe', 'rn_action', 4, 'Activate emergency protocol if unstable');
guid($insGuid, $c, 'aki_severe', 'documentation', 1, 'Full vital signs');
guid($insGuid, $c, 'aki_severe', 'documentation', 2, 'Mental status');
guid($insGuid, $c, 'aki_severe', 'documentation', 3, 'Intake and output');
guid($insGuid, $c, 'aki_severe', 'documentation', 4, 'Provider notified time and response');

// ══════════════════════════════════════════════════════════════════════════════
// 10.9  ACUTE ENCEPHALOPATHY / DELIRIUM (manual assessment only)
// ══════════════════════════════════════════════════════════════════════════════
$c = 'encephalopathy';
level($insLevel, $c, 'enc_baseline', 'Baseline / Stable',          1, 'Known cognitive impairment without acute change. Patient at their cognitive baseline.', 0, 1);
level($insLevel, $c, 'enc_mild',     'Mild Encephalopathy',         2, 'Increased confusion, inattention, or agitation with stable vital signs.', 0, 2);
level($insLevel, $c, 'enc_severe',   'Severe Encephalopathy',       3, 'Acute confusion, lethargy, agitation, focal neurologic deficit, or unstable vital signs.', 0, 3);

foreach ([
    'New acute confusion or sudden change from baseline',
    'Focal neurologic deficit', 'Encephalopathy with hypotension, hypoxia, or hypoglycemia',
    'Rapid decline in consciousness', 'Somnolence or inability to arouse normally'
] as $i => $e) esc($insEsc, $c, $e, $i + 1);

guid($insGuid, $c, 'enc_baseline', 'rn_action', 1, 'Routine monitoring — document baseline cognition');
guid($insGuid, $c, 'enc_baseline', 'documentation', 1, 'Baseline cognition documented (MMSE or clinical description)');
guid($insGuid, $c, 'enc_baseline', 'documentation', 2, 'Behavioral baseline');

guid($insGuid, $c, 'enc_mild', 'rn_action', 1, 'Obtain full vital signs');
guid($insGuid, $c, 'enc_mild', 'rn_action', 2, 'Assess blood glucose');
guid($insGuid, $c, 'enc_mild', 'rn_action', 3, 'Review medications for new agents or missed doses');
guid($insGuid, $c, 'enc_mild', 'rn_action', 4, 'Assess for signs of infection (source identification)');
guid($insGuid, $c, 'enc_mild', 'rn_action', 5, 'Notify provider');
guid($insGuid, $c, 'enc_mild', 'documentation', 1, 'Vital signs');
guid($insGuid, $c, 'enc_mild', 'documentation', 2, 'Blood glucose');
guid($insGuid, $c, 'enc_mild', 'documentation', 3, 'Medication review');
guid($insGuid, $c, 'enc_mild', 'documentation', 4, 'Provider notified time and response');

guid($insGuid, $c, 'enc_severe', 'rn_action', 1, 'Immediate assessment — full vital signs');
guid($insGuid, $c, 'enc_severe', 'rn_action', 2, 'Assess blood glucose (rule out hypoglycemia)');
guid($insGuid, $c, 'enc_severe', 'rn_action', 3, 'Assess O2 saturation');
guid($insGuid, $c, 'enc_severe', 'rn_action', 4, 'Assess for focal neurologic deficit');
guid($insGuid, $c, 'enc_severe', 'rn_action', 5, 'Notify provider STAT');
guid($insGuid, $c, 'enc_severe', 'documentation', 1, 'Full vital signs and glucose');
guid($insGuid, $c, 'enc_severe', 'documentation', 2, 'Neurological assessment');
guid($insGuid, $c, 'enc_severe', 'documentation', 3, 'Provider notified time and response');
guid($insGuid, $c, 'enc_severe', 'assessment', 1, 'Is this change acute (new onset) or a gradual worsening of chronic dementia?');
guid($insGuid, $c, 'enc_severe', 'assessment', 2, 'Check glucose immediately — hypoglycemia is reversible and life-threatening');
guid($insGuid, $c, 'enc_severe', 'assessment', 3, 'Check SpO2 — hypoxia is a common reversible cause');
guid($insGuid, $c, 'enc_severe', 'assessment', 4, 'BEFAST neurological screen for stroke');

echo "  All seed data inserted.\n";
echo "\nMigration complete.\n";
