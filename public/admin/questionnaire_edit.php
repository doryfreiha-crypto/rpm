<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
requireRole('admin');
$admin = currentUser();

$protocolId = (int)($_GET['id'] ?? 0);
if (!$protocolId) { flash('error','No protocol specified.'); redirect('/public/admin/questionnaire_protocols.php'); }

$protocol = QuestionnaireService::getProtocol($protocolId);
if (!$protocol) { flash('error','Protocol not found.'); redirect('/public/admin/questionnaire_protocols.php'); }

// ── POST handlers ─────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'save_settings') {
        QuestionnaireService::updateProtocol($protocolId, [
            'cond_key'    => $_POST['cond_key'],
            'name'        => trim($_POST['name'] ?? ''),
            'description' => trim($_POST['description'] ?? ''),
            'frequency'   => $_POST['frequency'] ?? 'daily',
            'status'      => $_POST['status']    ?? 'draft',
            'is_active'   => isset($_POST['is_active']) ? 1 : 0,
        ]);
        flash('success', 'Protocol settings saved.');
        redirect('/public/admin/questionnaire_edit.php?id=' . $protocolId . '&tab=settings');
    }

    if ($action === 'add_question') {
        $data = [
            'section'              => trim($_POST['new_section'] ?? '') ?: trim($_POST['section'] ?? ''),
            'question_text'        => trim($_POST['question_text'] ?? ''),
            'input_type'           => $_POST['input_type'] ?? 'boolean',
            'unit'                 => trim($_POST['unit'] ?? ''),
            'required'             => isset($_POST['required']) ? 1 : 0,
            'helper_text'          => trim($_POST['helper_text'] ?? ''),
            'auto_flag'            => isset($_POST['auto_flag']) ? 1 : 0,
            'flag_condition'       => trim($_POST['flag_condition'] ?? ''),
            'flag_priority'        => $_POST['flag_priority'] ?? 'warning',
            'flag_message'         => trim($_POST['flag_message'] ?? ''),
            'vital_compare_field'  => trim($_POST['vital_compare_field'] ?? ''),
            'vital_compare_delta'  => trim($_POST['vital_compare_delta'] ?? ''),
            'vital_compare_unit'   => $_POST['vital_compare_unit'] ?? 'abs',
            'vital_compare_dir'    => $_POST['vital_compare_dir']  ?? 'either',
        ];
        if (!$data['question_text'] || !$data['section']) {
            flash('error', 'Question text and section are required.');
        } else {
            $qid = QuestionnaireService::addQuestion($protocolId, $data);
            // Save options for checkbox/select
            if (in_array($data['input_type'], ['checkbox','select'], true)) {
                $opts = self_parseOptions($_POST);
                QuestionnaireService::saveOptions($qid, $opts);
            }
            // Save vital comparisons
            QuestionnaireService::saveVitalComparisons($qid, self_parseVitalComparisons($_POST));
            flash('success', 'Question added.');
        }
        redirect('/public/admin/questionnaire_edit.php?id=' . $protocolId . '&tab=questions');
    }

    if ($action === 'save_question') {
        $qid  = (int)$_POST['question_id'];
        $data = [
            'section'              => trim($_POST['section'] ?? ''),
            'question_text'        => trim($_POST['question_text'] ?? ''),
            'input_type'           => $_POST['input_type'] ?? 'boolean',
            'unit'                 => trim($_POST['unit'] ?? ''),
            'required'             => isset($_POST['required']) ? 1 : 0,
            'helper_text'          => trim($_POST['helper_text'] ?? ''),
            'auto_flag'            => isset($_POST['auto_flag']) ? 1 : 0,
            'flag_condition'       => trim($_POST['flag_condition'] ?? ''),
            'flag_priority'        => $_POST['flag_priority'] ?? 'warning',
            'flag_message'         => trim($_POST['flag_message'] ?? ''),
            'vital_compare_field'  => trim($_POST['vital_compare_field'] ?? ''),
            'vital_compare_delta'  => trim($_POST['vital_compare_delta'] ?? ''),
            'vital_compare_unit'   => $_POST['vital_compare_unit'] ?? 'abs',
            'vital_compare_dir'    => $_POST['vital_compare_dir']  ?? 'either',
        ];
        QuestionnaireService::updateQuestion($qid, $data);
        if (in_array($data['input_type'], ['checkbox','select'], true)) {
            $opts = self_parseOptions($_POST);
            QuestionnaireService::saveOptions($qid, $opts);
        }
        // Save vital comparisons (replaces all existing rows)
        QuestionnaireService::saveVitalComparisons($qid, self_parseVitalComparisons($_POST));
        flash('success', 'Question saved.');
        redirect('/public/admin/questionnaire_edit.php?id=' . $protocolId . '&tab=questions');
    }

    if ($action === 'remove_question') {
        QuestionnaireService::removeQuestion((int)$_POST['question_id'], $protocolId);
        flash('success', 'Question removed.');
        redirect('/public/admin/questionnaire_edit.php?id=' . $protocolId . '&tab=questions');
    }

    if ($action === 'move_question') {
        QuestionnaireService::moveQuestion((int)$_POST['question_id'], $_POST['direction'] ?? 'down');
        redirect('/public/admin/questionnaire_edit.php?id=' . $protocolId . '&tab=questions');
    }

    if ($action === 'rename_section') {
        $old = trim($_POST['old_section'] ?? '');
        $new = trim($_POST['new_section'] ?? '');
        if ($old && $new && $old !== $new) {
            QuestionnaireService::renameSection($protocolId, $old, $new);
            flash('success', 'Section renamed.');
        }
        redirect('/public/admin/questionnaire_edit.php?id=' . $protocolId . '&tab=questions');
    }
}

// ── Helper to parse vital-comparison rows from POST ───────────────────────
function self_parseVitalComparisons(array $post): array {
    $fields   = (array)($post['vc_field']    ?? []);
    $lookbacks = (array)($post['vc_lookback'] ?? []);
    $deltas   = (array)($post['vc_delta']    ?? []);
    $units    = (array)($post['vc_unit']     ?? []);
    $dirs     = (array)($post['vc_dir']      ?? []);
    $prios    = (array)($post['vc_priority'] ?? []);
    $msgs     = (array)($post['vc_message']  ?? []);

    $rows = [];
    foreach ($fields as $i => $field) {
        if (empty($field) || !is_numeric($deltas[$i] ?? '')) continue;
        $rows[] = [
            'vital_field'   => $field,
            'lookback_days' => max(1, (int)($lookbacks[$i] ?? 7)),
            'delta'         => (float)$deltas[$i],
            'unit'          => $units[$i]    ?? 'abs',
            'dir'           => $dirs[$i]     ?? 'either',
            'priority'      => $prios[$i]    ?? 'warning',
            'message'       => trim($msgs[$i] ?? ''),
        ];
    }
    return $rows;
}

// ── Helper to parse option arrays from POST ───────────────────────────────
function self_parseOptions(array $post): array {
    $texts     = (array)($post['opt_text']       ?? []);
    $values    = (array)($post['opt_value']      ?? []);
    $flags     = (array)($post['opt_auto_flag']  ?? []);
    $prios     = (array)($post['opt_priority']   ?? []);
    $noneOpts  = (array)($post['opt_is_none']    ?? []);
    $options   = [];
    foreach ($texts as $i => $txt) {
        if (trim($txt) === '') continue;
        $options[] = [
            'option_text'    => trim($txt),
            'option_value'   => trim($values[$i] ?? strtolower(str_replace(' ','_',$txt))),
            'auto_flag'      => isset($flags[$i]) ? 1 : 0,
            'flag_priority'  => $prios[$i] ?? 'warning',
            'is_none_option' => isset($noneOpts[$i]) ? 1 : 0,
        ];
    }
    return $options;
}

// ── Load data ─────────────────────────────────────────────────────────────
$protocol   = QuestionnaireService::getProtocol($protocolId);
$full       = QuestionnaireService::getProtocolFull($protocolId);
$sections   = $full['sections'] ?? [];
$sectionNames = array_keys($sections);
$conditions = QuestionnaireService::conditionOptions();

$hasSubmissions = (int)(DB::queryOne(
    'SELECT COUNT(*) c FROM questionnaire_submissions WHERE protocol_id=?', [$protocolId]
)['c'] ?? 0);

$activeTab  = $_GET['tab'] ?? 'questions';
$editQid    = (int)($_GET['edit'] ?? 0);

$pageTitle  = 'Edit Protocol — ' . $protocol['name'];
$activePage = 'questionnaires';
include __DIR__ . '/../../includes/layout_header.php';
?>

<style>
.tab-bar { display:flex;gap:0;border-bottom:2px solid var(--clr-border);margin-bottom:1.25rem }
.tab-bar a { padding:.5rem 1.1rem;font-size:.85rem;text-decoration:none;
             color:var(--clr-muted);border-bottom:2px solid transparent;margin-bottom:-2px }
.tab-bar a.active { color:var(--clr-primary);border-bottom-color:var(--clr-primary);font-weight:700 }

.section-block { margin-bottom:1.75rem }
.section-header {
  display:flex;align-items:center;justify-content:space-between;
  background:#f8fafc;border:1px solid var(--clr-border);border-radius:var(--radius) var(--radius) 0 0;
  padding:.6rem 1rem;
}
.section-title { font-size:.82rem;font-weight:800;text-transform:uppercase;
                 letter-spacing:.06em;color:var(--clr-muted) }
.q-table { width:100%;border-collapse:collapse;font-size:.85rem;
           border:1px solid var(--clr-border);border-top:none;border-radius:0 0 var(--radius) var(--radius);overflow:hidden }
.q-table td,.q-table th { padding:.5rem .75rem;border-bottom:1px solid var(--clr-border);vertical-align:middle }
.q-table thead th { background:#fafafa;font-size:.72rem;text-transform:uppercase;
                    letter-spacing:.04em;color:var(--clr-muted);font-weight:700 }
.q-table tr:last-child td { border-bottom:none }
.q-table tr:hover td { background:#f8fafc }
.q-table .q-retired { opacity:.45;font-style:italic }

.flag-badge-q { display:inline-flex;align-items:center;padding:.1rem .4rem;
                border-radius:9999px;font-size:.65rem;font-weight:800;letter-spacing:.04em }
.flag-c { background:#fee2e2;color:#dc2626 }
.flag-w { background:#fef3c7;color:#b45309 }
.flag-a { background:#dbeafe;color:#1d4ed8 }

.q-edit-panel {
  display:none;background:#f8fafc;border:1px solid var(--clr-border);
  border-radius:var(--radius);padding:1.25rem;margin-top:.5rem;
}
.q-edit-panel.open { display:block }
.fg2 { margin-bottom:.65rem }
.fg2 label { font-size:.75rem;font-weight:600;color:var(--clr-muted);
             display:block;margin-bottom:.2rem }
.fg2 input,.fg2 select,.fg2 textarea {
  width:100%;padding:.35rem .6rem;font-size:.85rem;
  border:1px solid var(--clr-border);border-radius:.375rem;background:#fff
}
.fg2 textarea { min-height:60px;resize:vertical }
.fg2-row { display:flex;gap:.5rem;flex-wrap:wrap }
.fg2-row .fg2 { flex:1;min-width:120px }

.opts-list { margin-top:.5rem }
.opt-row { display:flex;gap:.4rem;align-items:center;margin-bottom:.3rem;flex-wrap:wrap }
.opt-row input[type=text] { flex:1;min-width:120px }
.opt-row input[type=text].opt-val { max-width:120px;color:#6b7280;font-size:.75rem }

/* Add-question panel */
.add-q-panel { display:none }
.add-q-panel.open { display:block }
</style>

<!-- Back link + header -->
<div style="display:flex;align-items:center;gap:.75rem;margin-bottom:1rem;flex-wrap:wrap">
  <a href="<?= APP_PATH ?>/public/admin/questionnaire_protocols.php"
     class="btn btn-sm btn-secondary">← Back to Protocols</a>
  <div>
    <h2 style="margin:0;font-size:1.05rem;font-weight:700"><?= e($protocol['name']) ?></h2>
    <div style="font-size:.78rem;color:var(--clr-muted);margin-top:.1rem;display:flex;gap:.5rem">
      <span><?= e($conditions[$protocol['cond_key']] ?? $protocol['cond_key']) ?></span>
      · <span><?= ucfirst($protocol['frequency']) ?></span>
      · <span class="flag-badge-q <?= $protocol['status']==='published'?'flag-a':'flag-w' ?>">
          <?= ucfirst($protocol['status']) ?>
        </span>
      <?php if ($hasSubmissions): ?>
        · <span style="color:#6b7280;font-size:.72rem">⚠ <?= $hasSubmissions ?> submission<?= $hasSubmissions!=1?'s':'' ?> exist — question deletions will retire instead</span>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- Tabs -->
<div class="tab-bar">
  <a href="?id=<?= $protocolId ?>&tab=questions"
     class="<?= $activeTab==='questions'?'active':'' ?>">📝 Questions</a>
  <a href="?id=<?= $protocolId ?>&tab=settings"
     class="<?= $activeTab==='settings'?'active':'' ?>">⚙️ Settings</a>
</div>

<?php /* ══════════════ SETTINGS TAB ══════════════ */ if ($activeTab === 'settings'): ?>

<div class="card" style="max-width:560px">
  <div class="card-title">Protocol Settings</div>
  <form method="POST">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="save_settings">
    <div class="form-grid">
      <label>Protocol Name <span style="color:#dc2626">*</span>
        <input type="text" name="name" required value="<?= e($protocol['name']) ?>">
      </label>
      <label>Condition
        <select name="cond_key">
          <?php foreach ($conditions as $k => $lbl): ?>
            <option value="<?= $k ?>" <?= $protocol['cond_key']===$k?'selected':'' ?>><?= $lbl ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Frequency
        <select name="frequency">
          <?php foreach (['daily'=>'Daily','weekly'=>'Weekly','biweekly'=>'Bi-weekly','monthly'=>'Monthly'] as $v=>$l): ?>
            <option value="<?= $v ?>" <?= $protocol['frequency']===$v?'selected':'' ?>><?= $l ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Status
        <select name="status">
          <option value="draft"     <?= $protocol['status']==='draft'?'selected':'' ?>>Draft (not visible to patients)</option>
          <option value="published" <?= $protocol['status']==='published'?'selected':'' ?>>Published (active)</option>
        </select>
      </label>
      <label style="grid-column:span 2">Description
        <textarea name="description" rows="3"><?= e($protocol['description'] ?? '') ?></textarea>
      </label>
      <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer">
        <input type="checkbox" name="is_active" value="1" style="width:auto"
               <?= $protocol['is_active']?'checked':'' ?>>
        Protocol Active
      </label>
    </div>
    <button type="submit" class="btn btn-primary" style="margin-top:.75rem">💾 Save Settings</button>
  </form>
</div>

<?php /* ══════════════ QUESTIONS TAB ══════════════ */ else: ?>

<!-- Add question form -->
<div style="margin-bottom:1.25rem;display:flex;gap:.5rem;flex-wrap:wrap;align-items:center">
  <button type="button" class="btn btn-primary btn-sm"
          onclick="toggleAddPanel()">+ Add Question</button>
  <span class="text-muted" style="font-size:.78rem">
    <?= array_sum(array_map('count', $sections)) ?> active question(s)
    across <?= count($sections) ?> section(s)
  </span>
</div>

<!-- Add question panel -->
<div id="add-q-panel" class="add-q-panel card" style="margin-bottom:1.5rem;max-width:800px">
  <div class="card-title" style="margin-bottom:.75rem">Add New Question</div>
  <form method="POST">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="add_question">

    <div class="fg2-row">
      <div class="fg2" style="flex:2">
        <label>Question Text <span style="color:#dc2626">*</span></label>
        <textarea name="question_text" rows="2" required
                  placeholder="e.g. Are you experiencing shortness of breath at rest?"></textarea>
      </div>
      <div class="fg2">
        <label>Input Type</label>
        <select name="input_type" id="addInputType" onchange="updateAddTypeUI()">
          <option value="boolean">Yes / No</option>
          <option value="number">Number</option>
          <option value="checkbox">Multi-select (checkbox)</option>
          <option value="select">Dropdown (select)</option>
          <option value="text">Free text</option>
        </select>
      </div>
    </div>

    <div class="fg2-row">
      <div class="fg2">
        <label>Section</label>
        <select name="section" id="addSection">
          <?php foreach ($sectionNames as $sn): ?>
            <option value="<?= e($sn) ?>"><?= e($sn) ?></option>
          <?php endforeach; ?>
          <option value="__new__">+ New section…</option>
        </select>
      </div>
      <div class="fg2" id="addNewSectionWrap" style="display:none">
        <label>New Section Name</label>
        <input type="text" name="new_section" placeholder="e.g. Lifestyle Factors"
               id="addNewSectionInput">
      </div>
      <div class="fg2" id="addUnitWrap" style="display:none">
        <label>Unit</label>
        <input type="text" name="unit" placeholder="e.g. lbs, %">
      </div>
      <div class="fg2">
        <label style="display:flex;align-items:center;gap:.4rem;cursor:pointer;font-weight:400">
          <input type="checkbox" name="required" value="1" style="width:auto"> Required
        </label>
      </div>
    </div>

    <div class="fg2">
      <label>Helper Text <span style="color:var(--clr-muted);font-weight:400">(shown below question)</span></label>
      <input type="text" name="helper_text" maxlength="255" placeholder="Optional guidance for the patient">
    </div>

    <!-- Options for checkbox/select -->
    <div id="addOptionsWrap" style="display:none">
      <?php include __DIR__ . '/../../includes/_questionnaire_options_editor.php'; ?>
    </div>

    <!-- Flag settings -->
    <div style="background:#fffbeb;border:1px solid #fde68a;border-radius:var(--radius);
                padding:.875rem 1rem;margin-top:.75rem">
      <div style="font-size:.78rem;font-weight:700;margin-bottom:.6rem">⚑ Auto-Flag Settings</div>
      <div class="fg2-row">
        <div class="fg2">
          <label style="display:flex;align-items:center;gap:.4rem;cursor:pointer;font-weight:400">
            <input type="checkbox" name="auto_flag" value="1" id="addAutoFlag" style="width:auto"
                   onchange="document.getElementById('addFlagDetails').style.display=this.checked?'flex':'none'">
            Generate provider alert when flagged
          </label>
        </div>
      </div>
      <div id="addFlagDetails" style="display:none;gap:.5rem;flex-wrap:wrap;margin-top:.5rem">
        <div class="fg2">
          <label>Flag when answer is</label>
          <select name="flag_condition" id="addFlagCond">
            <option value="yes">Yes</option>
            <option value="no">No</option>
            <option value="checked">Any option checked (checkbox)</option>
            <option value="gte:3">≥ 3 (number)</option>
            <option value="gte:2">≥ 2 (number)</option>
            <option value="gt:0">Any positive value</option>
          </select>
        </div>
        <div class="fg2">
          <label>Priority</label>
          <select name="flag_priority">
            <option value="advisory">T1 Advisory (48h SLA)</option>
            <option value="warning" selected>T2 Warning (4h SLA)</option>
            <option value="critical">T3 Critical (30 min SLA)</option>
          </select>
        </div>
        <div class="fg2" style="flex:2">
          <label>Alert Message <span style="color:var(--clr-muted);font-weight:400">(shown to provider)</span></label>
          <input type="text" name="flag_message" maxlength="255"
                 placeholder="e.g. Patient reports chest pain — urgent review required">
        </div>
      </div>
    </div>

    <!-- Vital Comparison (add form) -->
    <?php $vcExisting = []; include __DIR__ . '/../../includes/_vital_compare_editor.php'; unset($vcExisting); ?>

    <div style="margin-top:.875rem;display:flex;gap:.5rem">
      <button type="submit" class="btn btn-primary btn-sm">Add Question</button>
      <button type="button" class="btn btn-secondary btn-sm" onclick="toggleAddPanel()">Cancel</button>
    </div>
  </form>
</div>

<!-- ── Sections & Questions ── -->
<?php if (empty($sections)): ?>
  <div class="alert alert-info">No questions yet. Click "+ Add Question" above to get started.</div>
<?php else: ?>

<?php foreach ($sections as $sectionName => $questions): ?>
<div class="section-block">
  <div class="section-header">
    <span class="section-title"><?= e($sectionName) ?></span>
    <div style="display:flex;gap:.3rem;align-items:center">
      <!-- Rename section -->
      <button type="button" class="btn btn-sm btn-secondary"
              onclick="toggleRename('rename-<?= md5($sectionName) ?>')">
        ✏️ Rename
      </button>
    </div>
  </div>

  <!-- Rename form -->
  <div id="rename-<?= md5($sectionName) ?>"
       style="display:none;background:#f8fafc;border:1px solid #fde68a;
              padding:.65rem 1rem;border-top:none">
    <form method="POST" style="display:flex;gap:.5rem;align-items:flex-end">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="rename_section">
      <input type="hidden" name="old_section" value="<?= e($sectionName) ?>">
      <label style="font-size:.8rem;flex:1">
        New name
        <input type="text" name="new_section" value="<?= e($sectionName) ?>"
               style="margin-top:.2rem">
      </label>
      <button type="submit" class="btn btn-sm btn-primary">Save</button>
      <button type="button" class="btn btn-sm btn-secondary"
              onclick="toggleRename('rename-<?= md5($sectionName) ?>')">Cancel</button>
    </form>
  </div>

  <table class="q-table">
    <thead>
      <tr>
        <th style="width:36px">↕</th>
        <th>Question</th>
        <th style="width:100px">Type</th>
        <th style="width:80px">Flag</th>
        <th style="width:60px">Req.</th>
        <th style="text-align:right;width:130px">Actions</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($questions as $q):
      $isEditing = ($editQid === (int)$q['id']);
      $flagCls   = match($q['flag_priority']) { 'critical'=>'flag-c','warning'=>'flag-w',default=>'flag-a' };
      $retiredCls = !$q['is_active'] ? 'q-retired' : '';
    ?>
    <tr class="<?= $retiredCls ?>">
      <!-- Move up/down -->
      <td style="text-align:center">
        <form method="POST" style="display:inline">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="move_question">
          <input type="hidden" name="question_id" value="<?= $q['id'] ?>">
          <input type="hidden" name="direction" value="up">
          <button class="btn btn-sm btn-secondary" style="padding:.1rem .3rem;font-size:.75rem"
                  title="Move up">↑</button>
        </form>
        <form method="POST" style="display:inline">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="move_question">
          <input type="hidden" name="question_id" value="<?= $q['id'] ?>">
          <input type="hidden" name="direction" value="down">
          <button class="btn btn-sm btn-secondary" style="padding:.1rem .3rem;font-size:.75rem"
                  title="Move down">↓</button>
        </form>
      </td>

      <!-- Question text -->
      <td>
        <div style="font-size:.85rem"><?= e($q['question_text']) ?></div>
        <?php if ($q['helper_text']): ?>
          <div style="font-size:.73rem;color:var(--clr-muted);margin-top:.1rem"><?= e($q['helper_text']) ?></div>
        <?php endif; ?>
        <?php if (!$q['is_active']): ?>
          <div style="font-size:.7rem;color:#dc2626;margin-top:.1rem">⚠ Retired (has historical answers)</div>
        <?php endif; ?>

        <?php if (!empty($q['options'])): ?>
          <div style="margin-top:.35rem;display:flex;flex-wrap:wrap;gap:.25rem">
            <?php foreach ($q['options'] as $opt): ?>
              <span style="font-size:.68rem;padding:.1rem .35rem;border-radius:4px;
                           background:<?= $opt['is_none_option']?'#f1f5f9':($opt['auto_flag']?'#fff3cd':'#f0fdf4') ?>;
                           color:<?= $opt['is_none_option']?'#64748b':($opt['auto_flag']?'#92400e':'#166534') ?>;
                           border:1px solid <?= $opt['is_none_option']?'#e2e8f0':($opt['auto_flag']?'#fde68a':'#bbf7d0') ?>">
                <?= e($opt['option_text']) ?>
                <?= $opt['auto_flag'] ? ' 🚩' : '' ?>
              </span>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </td>

      <!-- Type -->
      <td>
        <span style="font-size:.75rem;background:#f1f5f9;padding:.1rem .35rem;border-radius:4px">
          <?= match($q['input_type']) {
            'boolean'  => 'Yes / No',
            'number'   => 'Number' . ($q['unit'] ? ' ('.$q['unit'].')' : ''),
            'checkbox' => 'Multi-select',
            'select'   => 'Dropdown',
            'text'     => 'Free text',
            default    => $q['input_type'],
          } ?>
        </span>
      </td>

      <!-- Flag -->
      <td>
        <?php if ($q['auto_flag']): ?>
          <span class="flag-badge-q <?= $flagCls ?>">
            <?= match($q['flag_priority']) { 'critical'=>'T3','warning'=>'T2',default=>'T1' } ?>
          </span>
        <?php else: ?>
          <span style="color:#d1d5db;font-size:.75rem">—</span>
        <?php endif; ?>
      </td>

      <!-- Required -->
      <td style="text-align:center;font-size:.8rem">
        <?= $q['required'] ? '✅' : '—' ?>
      </td>

      <!-- Actions -->
      <td style="text-align:right">
        <div style="display:flex;gap:.3rem;justify-content:flex-end">
          <?php if ($q['is_active']): ?>
          <a href="?id=<?= $protocolId ?>&tab=questions&edit=<?= $q['id'] ?>"
             class="btn btn-sm btn-primary">✏️</a>
          <form method="POST" style="margin:0"
                onsubmit="return confirm('Remove this question?')">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="remove_question">
            <input type="hidden" name="question_id" value="<?= $q['id'] ?>">
            <button class="btn btn-sm btn-danger">🗑</button>
          </form>
          <?php endif; ?>
        </div>
      </td>
    </tr>

    <!-- Inline edit panel -->
    <?php if ($isEditing): ?>
    <tr>
      <td colspan="6" style="padding:0">
        <div class="q-edit-panel open" style="margin:.5rem;border-radius:var(--radius)">
          <div style="font-size:.85rem;font-weight:700;margin-bottom:.75rem">
            Edit Question #<?= $q['id'] ?>
          </div>
          <form method="POST">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="save_question">
            <input type="hidden" name="question_id" value="<?= $q['id'] ?>">

            <div class="fg2-row">
              <div class="fg2" style="flex:2">
                <label>Question Text</label>
                <textarea name="question_text" rows="2"><?= e($q['question_text']) ?></textarea>
              </div>
              <div class="fg2">
                <label>Input Type</label>
                <select name="input_type" id="editType-<?= $q['id'] ?>"
                        onchange="updateEditTypeUI(<?= $q['id'] ?>)">
                  <?php foreach (['boolean'=>'Yes / No','number'=>'Number','checkbox'=>'Multi-select','select'=>'Dropdown','text'=>'Free text'] as $v=>$l): ?>
                    <option value="<?= $v ?>" <?= $q['input_type']===$v?'selected':'' ?>><?= $l ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>

            <div class="fg2-row">
              <div class="fg2">
                <label>Section</label>
                <select name="section">
                  <?php foreach ($sectionNames as $sn): ?>
                    <option value="<?= e($sn) ?>" <?= $q['section']===$sn?'selected':'' ?>><?= e($sn) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="fg2" id="editUnit-<?= $q['id'] ?>"
                   style="<?= $q['input_type']!=='number'?'display:none':'' ?>">
                <label>Unit</label>
                <input type="text" name="unit" value="<?= e($q['unit'] ?? '') ?>"
                       placeholder="e.g. lbs">
              </div>
              <div class="fg2">
                <label style="display:flex;align-items:center;gap:.4rem;cursor:pointer;font-weight:400;margin-top:1.25rem">
                  <input type="checkbox" name="required" value="1" style="width:auto"
                         <?= $q['required']?'checked':'' ?>> Required
                </label>
              </div>
            </div>

            <div class="fg2">
              <label>Helper Text</label>
              <input type="text" name="helper_text" maxlength="255"
                     value="<?= e($q['helper_text'] ?? '') ?>">
            </div>

            <!-- Options editor for checkbox/select -->
            <div id="editOpts-<?= $q['id'] ?>"
                 style="<?= !in_array($q['input_type'],['checkbox','select'])?'display:none':'' ?>">
              <div style="font-size:.78rem;font-weight:700;margin:.6rem 0 .4rem">Answer Options</div>
              <div id="editOptsList-<?= $q['id'] ?>">
                <?php foreach ($q['options'] as $oi => $opt): ?>
                <div class="opt-row" id="optrow-<?= $q['id'] ?>-<?= $oi ?>">
                  <input type="text" name="opt_text[]"
                         value="<?= e($opt['option_text']) ?>" placeholder="Option text" style="flex:1">
                  <input type="text" name="opt_value[]" class="opt-val"
                         value="<?= e($opt['option_value']) ?>" placeholder="value_key">
                  <select name="opt_priority[]" style="width:120px;font-size:.75rem">
                    <?php foreach (['advisory'=>'Advisory','warning'=>'Warning','critical'=>'Critical'] as $pv=>$pl): ?>
                      <option value="<?= $pv ?>" <?= $opt['flag_priority']===$pv?'selected':'' ?>><?= $pl ?></option>
                    <?php endforeach; ?>
                  </select>
                  <label style="display:flex;align-items:center;gap:.2rem;font-size:.72rem;white-space:nowrap;cursor:pointer">
                    <input type="checkbox" name="opt_auto_flag[<?= $oi ?>]" value="1"
                           <?= $opt['auto_flag']?'checked':'' ?>> Flag
                  </label>
                  <label style="display:flex;align-items:center;gap:.2rem;font-size:.72rem;white-space:nowrap;cursor:pointer">
                    <input type="checkbox" name="opt_is_none[<?= $oi ?>]" value="1"
                           <?= $opt['is_none_option']?'checked':'' ?>> None
                  </label>
                  <button type="button" class="btn btn-sm btn-danger"
                          onclick="this.closest('.opt-row').remove()" style="padding:.1rem .4rem">✕</button>
                </div>
                <?php endforeach; ?>
              </div>
              <button type="button" class="btn btn-sm btn-secondary"
                      style="margin-top:.3rem;font-size:.75rem"
                      onclick="addOptRow('editOptsList-<?= $q['id'] ?>')">+ Add Option</button>
            </div>

            <!-- Flag settings -->
            <div style="background:#fffbeb;border:1px solid #fde68a;border-radius:var(--radius);
                        padding:.75rem 1rem;margin-top:.75rem">
              <div style="font-size:.75rem;font-weight:700;margin-bottom:.5rem">⚑ Auto-Flag</div>
              <div class="fg2-row">
                <div class="fg2">
                  <label style="display:flex;align-items:center;gap:.4rem;cursor:pointer;font-weight:400">
                    <input type="checkbox" name="auto_flag" value="1" id="ef-<?= $q['id'] ?>"
                           style="width:auto" <?= $q['auto_flag']?'checked':'' ?>
                           onchange="document.getElementById('efdet-<?= $q['id'] ?>').style.display=this.checked?'flex':'none'">
                    Generate provider alert when flagged
                  </label>
                </div>
              </div>
              <div id="efdet-<?= $q['id'] ?>"
                   style="display:<?= $q['auto_flag']?'flex':'none' ?>;gap:.5rem;flex-wrap:wrap;margin-top:.4rem">
                <div class="fg2">
                  <label>Flag when</label>
                  <select name="flag_condition">
                    <?php
                    $curCond = $q['flag_condition'] ?? 'yes';
                    foreach (['yes'=>'Yes','no'=>'No','checked'=>'Any option checked','gte:3'=>'≥ 3','gte:2'=>'≥ 2','gt:0'=>'Any positive value'] as $cv=>$cl):
                    ?>
                      <option value="<?= $cv ?>" <?= $curCond===$cv?'selected':'' ?>><?= $cl ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="fg2">
                  <label>Priority</label>
                  <select name="flag_priority">
                    <?php foreach (['advisory'=>'T1 Advisory','warning'=>'T2 Warning','critical'=>'T3 Critical'] as $pv=>$pl): ?>
                      <option value="<?= $pv ?>" <?= ($q['flag_priority']??'warning')===$pv?'selected':'' ?>><?= $pl ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="fg2" style="flex:2">
                  <label>Alert Message</label>
                  <input type="text" name="flag_message" maxlength="255"
                         value="<?= e($q['flag_message'] ?? '') ?>">
                </div>
              </div>
            </div>

            <!-- Vital Comparison (edit form) -->
            <?php
            $vcExisting = QuestionnaireService::getVitalComparisons((int)$q['id']);
            include __DIR__ . '/../../includes/_vital_compare_editor.php';
            unset($vcExisting);
            ?>

            <div style="margin-top:.875rem;display:flex;gap:.5rem">
              <button type="submit" class="btn btn-primary btn-sm">💾 Save</button>
              <a href="?id=<?= $protocolId ?>&tab=questions" class="btn btn-secondary btn-sm">Cancel</a>
            </div>
          </form>
        </div>
      </td>
    </tr>
    <?php endif; ?>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endforeach; ?>
<?php endif; ?>
<?php endif; ?>

<script>
function toggleAddPanel() {
  const p = document.getElementById('add-q-panel');
  p.classList.toggle('open');
}
function toggleRename(id) {
  const el = document.getElementById(id);
  el.style.display = el.style.display === 'none' ? 'block' : 'none';
}

// ── Add-question type UI ──
function updateAddTypeUI() {
  const t = document.getElementById('addInputType').value;
  document.getElementById('addUnitWrap').style.display    = t === 'number'   ? '' : 'none';
  document.getElementById('addOptionsWrap').style.display = (t === 'checkbox' || t === 'select') ? '' : 'none';

  // flag condition options
  const fc = document.getElementById('addFlagCond');
  if (fc) {
    fc.querySelector('option[value="yes"]').style.display     = t !== 'number' && t !== 'checkbox' ? '' : 'none';
    fc.querySelector('option[value="no"]').style.display      = t !== 'number' && t !== 'checkbox' ? '' : 'none';
    fc.querySelector('option[value="checked"]').style.display = t === 'checkbox' ? '' : 'none';
  }

  // section new field
  const sel = document.getElementById('addSection');
  if (sel) sel.dispatchEvent(new Event('change'));
}

document.getElementById('addSection')?.addEventListener('change', function() {
  const w = document.getElementById('addNewSectionWrap');
  const i = document.getElementById('addNewSectionInput');
  const show = this.value === '__new__';
  w.style.display = show ? '' : 'none';
  if (i) i.required = show;
});

// ── Edit question type UI ──
function updateEditTypeUI(qid) {
  const t = document.getElementById('editType-' + qid).value;
  document.getElementById('editUnit-' + qid).style.display = t === 'number'   ? '' : 'none';
  document.getElementById('editOpts-' + qid).style.display = (t === 'checkbox' || t === 'select') ? '' : 'none';
}

// ── Dynamic option rows ──
function addOptRow(listId) {
  const list = document.getElementById(listId);
  const i    = list.querySelectorAll('.opt-row').length;
  const row  = document.createElement('div');
  row.className = 'opt-row';
  row.innerHTML = `
    <input type="text" name="opt_text[]" placeholder="Option text" style="flex:1">
    <input type="text" name="opt_value[]" class="opt-val" placeholder="value_key">
    <select name="opt_priority[]" style="width:120px;font-size:.75rem">
      <option value="advisory">Advisory</option>
      <option value="warning" selected>Warning</option>
      <option value="critical">Critical</option>
    </select>
    <label style="display:flex;align-items:center;gap:.2rem;font-size:.72rem;white-space:nowrap;cursor:pointer">
      <input type="checkbox" name="opt_auto_flag[${i}]" value="1"> Flag
    </label>
    <label style="display:flex;align-items:center;gap:.2rem;font-size:.72rem;white-space:nowrap;cursor:pointer">
      <input type="checkbox" name="opt_is_none[${i}]" value="1"> None
    </label>
    <button type="button" class="btn btn-sm btn-danger"
            onclick="this.closest('.opt-row').remove()" style="padding:.1rem .4rem">✕</button>
  `;
  list.appendChild(row);
}

// Open add panel if ?add=1
<?php if ($_GET['add'] ?? false): ?>
document.getElementById('add-q-panel').classList.add('open');
<?php endif; ?>
</script>

<?php include __DIR__ . '/../../includes/layout_footer.php'; ?>
