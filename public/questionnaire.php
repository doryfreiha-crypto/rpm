<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireLogin();
$user = currentUser();

// Patients fill for themselves; clinicians fill on behalf of a patient
$patientId  = $user['role'] === 'patient'
                ? (int)$user['id']
                : (int)($_GET['patient_id'] ?? 0);

$protocolId = (int)($_GET['protocol'] ?? 0);

if (!$patientId || !$protocolId) {
    flash('error', 'Invalid questionnaire link.');
    redirect('/public/dashboard.php');
}

// Verify the patient has this protocol assigned and it is due
$assignment = DB::queryOne(
    'SELECT pp.*, qp.name, qp.cond_key, qp.frequency
       FROM patient_protocols pp
       JOIN questionnaire_protocols qp ON qp.id = pp.protocol_id
      WHERE pp.patient_id=? AND pp.protocol_id=? AND pp.is_active=1 AND qp.is_active=1',
    [$patientId, $protocolId]
);
if (!$assignment) {
    flash('error', 'This questionnaire is not assigned to this patient.');
    redirect('/public/dashboard.php');
}

// Clinicians can fill at any time; patients only when due (or within a 4-hour early window)
$now    = time();
$dueAt  = $assignment['next_due_at'] ? strtotime($assignment['next_due_at']) : 0;
$early  = 4 * 3600; // allow 4 hours early
if ($user['role'] === 'patient' && $dueAt && ($now + $early) < $dueAt) {
    $dueStr = date('l, d M Y \a\t H:i', $dueAt);
    flash('error', "This questionnaire is not due yet. Next due: {$dueStr}.");
    redirect('/public/dashboard.php');
}

// ── POST: submit answers ─────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $answers = (array)($_POST['q'] ?? []);
    // Merge checkbox arrays
    foreach ((array)($_POST['qcb'] ?? []) as $qid => $vals) {
        $answers[$qid] = implode(',', array_filter(array_map('trim', (array)$vals)));
    }
    try {
        $submissionId = QuestionnaireService::submit(
            $patientId,
            $protocolId,
            $answers,
            (int)$user['id'],
            trim($_POST['clinician_notes'] ?? '')
        );
        flash('success', 'Questionnaire submitted. Thank you!');
        if ($user['role'] === 'patient') {
            redirect('/public/dashboard.php');
        } else {
            redirect('/public/questionnaire_history.php?patient_id=' . $patientId . '&submission=' . $submissionId);
        }
    } catch (Throwable $e) {
        flash('error', 'Could not save the questionnaire. Please try again.');
        error_log('questionnaire submit error: ' . $e->getMessage());
    }
}

// ── Load protocol ────────────────────────────────────────────────────────
$full      = QuestionnaireService::getProtocolFull($protocolId);
$sections  = $full['sections'] ?? [];
$patient   = PatientService::getProfile($patientId);

$pageTitle  = $full['name'] ?? 'Questionnaire';
$activePage = 'questionnaires';
include __DIR__ . '/../includes/layout_header.php';
?>

<style>
/* ── Layout ───────────────────────────────────────────────────────────── */
.q-section { margin-bottom:1.25rem }
.q-section-title {
  font-size:.7rem;font-weight:800;text-transform:uppercase;letter-spacing:.08em;
  color:var(--clr-muted);padding:.3rem 0;
  border-bottom:1px solid var(--clr-border);margin-bottom:.6rem
}
.q-item {
  background:var(--clr-surface);border:1px solid var(--clr-border);
  border-radius:var(--radius);padding:.65rem .9rem;margin-bottom:.35rem;
  display:grid;grid-template-columns:1fr auto;align-items:start;gap:.5rem .75rem;
}
/* For question types that need full width (checkboxes, text, number) */
.q-item.q-full { display:block }
.q-item.flaggable { border-left:3px solid #f59e0b }
.q-item.flaggable-critical { border-left:3px solid #ef4444 }

.q-text {
  font-size:.85rem;font-weight:600;line-height:1.35;
  display:flex;align-items:baseline;flex-wrap:wrap;gap:.25rem;
}
.q-helper { font-size:.74rem;color:var(--clr-muted);margin:.2rem 0 .45rem;line-height:1.35 }

/* ── Yes / No ─────────────────────────────────────────────────────────── */
.yn-group { display:flex;gap:.35rem;align-self:start }
.yn-btn {
  padding:.35rem .9rem;border-radius:.375rem;border:1.5px solid var(--clr-border);
  background:#fff;cursor:pointer;font-size:.8rem;font-weight:700;
  transition:border-color .1s,background .1s,color .1s;user-select:none;white-space:nowrap
}
.yn-btn:hover { border-color:var(--clr-primary) }
.yn-btn.selected-yes { border-color:#22c55e;background:#f0fdf4;color:#16a34a }
.yn-btn.selected-no  { border-color:#ef4444;background:#fef2f2;color:#dc2626 }

/* ── Checkbox chips ───────────────────────────────────────────────────── */
.cb-chips {
  display:flex;flex-wrap:wrap;gap:.3rem;margin-top:.4rem;
}
.cb-chip {
  display:inline-flex;align-items:center;gap:.3rem;
  padding:.3rem .65rem;border-radius:9999px;
  border:1.5px solid var(--clr-border);
  cursor:pointer;font-size:.78rem;font-weight:500;
  transition:border-color .1s,background .1s,color .1s;user-select:none;
  line-height:1.3;
}
.cb-chip:hover { border-color:var(--clr-primary);background:#f0f9ff }
.cb-chip.selected { border-color:var(--clr-primary);background:var(--clr-primary);color:#fff }
.cb-chip.flag-opt { border-color:#f59e0b }
.cb-chip.flag-opt.selected { background:#f59e0b;color:#fff;border-color:#f59e0b }
.cb-chip.flag-opt-critical { border-color:#ef4444 }
.cb-chip.flag-opt-critical.selected { background:#ef4444;color:#fff;border-color:#ef4444 }
.cb-chip input[type=checkbox] { display:none }
.cb-chip .chip-flag { font-size:.6rem;opacity:.85 }

/* ── Number input ─────────────────────────────────────────────────────── */
.num-wrap { display:flex;align-items:center;gap:.4rem }
.num-wrap input {
  text-align:right;font-size:.9rem;font-weight:600;width:80px;
  border:1px solid var(--clr-border);border-radius:.375rem;padding:.35rem .5rem
}
.num-unit { font-size:.8rem;color:var(--clr-muted);white-space:nowrap }

/* ── Text area ────────────────────────────────────────────────────────── */
.q-textarea {
  width:100%;border:1px solid var(--clr-border);border-radius:.375rem;
  padding:.4rem .6rem;font-size:.82rem;resize:vertical;min-height:60px;
  font-family:inherit;line-height:1.4;margin-top:.35rem
}

/* ── Progress ─────────────────────────────────────────────────────────── */
.q-progress { height:4px;background:#e2e8f0;border-radius:9999px;overflow:hidden;margin-bottom:1rem }
.q-progress-bar { height:100%;background:var(--clr-primary);border-radius:9999px;transition:width .3s;width:0% }
</style>

<?php if ($user['role'] !== 'patient'): ?>
<div style="margin-bottom:1rem;display:flex;align-items:center;gap:.75rem">
  <a href="<?= APP_PATH ?>/public/patients.php?id=<?= $patientId ?>"
     class="btn btn-sm btn-secondary">← Back to Patient</a>
  <div>
    <div style="font-size:.85rem;font-weight:700"><?= e($patient['full_name']) ?></div>
    <div class="text-muted" style="font-size:.75rem">Filling questionnaire on behalf of patient</div>
  </div>
</div>
<?php endif; ?>

<div style="max-width:660px">

  <!-- Header -->
  <div style="margin-bottom:1rem;display:flex;align-items:baseline;justify-content:space-between;flex-wrap:wrap;gap:.4rem">
    <div>
      <h2 style="font-size:1.05rem;font-weight:800;margin:0 0 .15rem"><?= e($full['name']) ?></h2>
      <?php if ($full['description']): ?>
        <p class="text-muted" style="font-size:.78rem;margin:0 0 .2rem;line-height:1.4"><?= e($full['description']) ?></p>
      <?php endif; ?>
    </div>
    <div style="font-size:.72rem;color:var(--clr-muted);white-space:nowrap">
      📅 <?= date('d M Y') ?>
      <?php if ($dueAt): ?>· due <?= date('H:i', $dueAt) ?><?php endif; ?>
    </div>
  </div>

  <!-- Progress -->
  <div style="display:flex;align-items:center;gap:.75rem;margin-bottom:.9rem">
    <div class="q-progress" style="flex:1;margin:0">
      <div class="q-progress-bar" id="progressBar"></div>
    </div>
    <span style="font-size:.7rem;color:var(--clr-muted);white-space:nowrap" id="progressText">0 / <?= array_sum(array_map('count', $sections)) ?></span>
  </div>

  <form method="POST" id="qForm" onsubmit="return validateQForm()">
    <?= csrfField() ?>

    <?php foreach ($sections as $sectionName => $questions): ?>
    <div class="q-section">
      <div class="q-section-title"><?= e($sectionName) ?></div>

      <?php foreach ($questions as $q):
        $isFlag    = $q['auto_flag'] && in_array($q['flag_priority'],['warning','critical']);
        $isCrit    = $q['flag_priority'] === 'critical';
        $borderCls = $isCrit ? 'flaggable-critical' : ($isFlag ? 'flaggable' : '');
        $isInline  = $q['input_type'] === 'boolean';
        $itemCls   = $borderCls . ($isInline ? '' : ' q-full');
      ?>
      <div class="q-item <?= $itemCls ?>" id="qitem-<?= $q['id'] ?>">

        <?php /* Question label */ ?>
        <div class="q-text">
          <?= e($q['question_text']) ?>
          <?php if ($q['required']): ?><span style="color:#dc2626;margin-left:.1rem">*</span><?php endif; ?>
          <?php if ($isFlag): ?>
            <span style="font-size:.6rem;background:<?= $isCrit?'#fee2e2':'#fef3c7' ?>;
                         color:<?= $isCrit?'#dc2626':'#b45309' ?>;
                         padding:.1rem .35rem;border-radius:9999px;font-weight:800">
              <?= $isCrit?'⚠ Critical':'⚑ Flag' ?>
            </span>
          <?php endif; ?>
        </div>

        <?php if ($q['helper_text']): ?>
          <div class="q-helper"><?= e($q['helper_text']) ?></div>
        <?php endif; ?>

        <?php if ($q['input_type'] === 'boolean'): ?>
          <?php /* Inline Yes/No — sits in the second grid column */ ?>
          <input type="hidden" name="q[<?= $q['id'] ?>]" id="hid-<?= $q['id'] ?>" value="">
          <div class="yn-group">
            <button type="button" class="yn-btn" onclick="setYN(<?= $q['id'] ?>,'yes',this)">Yes</button>
            <button type="button" class="yn-btn" onclick="setYN(<?= $q['id'] ?>,'no',this)">No</button>
          </div>

        <?php elseif ($q['input_type'] === 'number'): ?>
          <div class="num-wrap" style="margin-top:.35rem">
            <input type="number" name="q[<?= $q['id'] ?>]"
                   step="0.1" min="0" placeholder="—"
                   <?= $q['required'] ? 'required' : '' ?>
                   oninput="updateProgress()">
            <?php if ($q['unit']): ?>
              <span class="num-unit"><?= e($q['unit']) ?></span>
            <?php endif; ?>
          </div>

        <?php elseif ($q['input_type'] === 'text'): ?>
          <textarea name="q[<?= $q['id'] ?>]" class="q-textarea"
                    placeholder="Type your answer…"
                    oninput="updateProgress()"></textarea>

        <?php elseif (in_array($q['input_type'], ['checkbox', 'select'])): ?>
          <div class="cb-chips" id="cblist-<?= $q['id'] ?>">
            <?php foreach ($q['options'] as $opt):
              $chipCls = $opt['auto_flag']
                ? ($opt['flag_priority']==='critical' ? 'flag-opt-critical' : 'flag-opt')
                : '';
            ?>
            <label class="cb-chip <?= $chipCls ?>"
                   id="cbopt-<?= $q['id'] ?>-<?= e($opt['option_value']) ?>">
              <input type="checkbox"
                     name="qcb[<?= $q['id'] ?>][]"
                     value="<?= e($opt['option_value']) ?>"
                     data-none="<?= $opt['is_none_option'] ? '1' : '0' ?>"
                     data-qid="<?= $q['id'] ?>"
                     onchange="handleCheckbox(this)">
              <?= e($opt['option_text']) ?>
              <?php if ($opt['auto_flag']): ?>
                <span class="chip-flag"><?= $opt['flag_priority']==='critical'?'🚨':'⚑' ?></span>
              <?php endif; ?>
            </label>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

      </div>
      <?php endforeach; ?>
    </div>
    <?php endforeach; ?>

    <!-- Clinician notes (providers only) -->
    <?php if ($user['role'] !== 'patient'): ?>
    <div class="card" style="margin-bottom:1rem;padding:.85rem 1rem">
      <div class="card-title" style="font-size:.8rem;margin-bottom:.4rem">📝 Clinician Notes</div>
      <textarea name="clinician_notes" class="q-textarea" rows="2"
                placeholder="Optional clinical notes or observations…"></textarea>
    </div>
    <?php endif; ?>

    <div style="display:flex;gap:.5rem;align-items:center;padding-top:.25rem">
      <button type="submit" class="btn btn-primary btn-sm" id="submitBtn">
        ✅ Submit
      </button>
      <a href="<?= APP_PATH ?>/public/dashboard.php" class="btn btn-secondary btn-sm">
        Cancel
      </a>
    </div>
  </form>
</div>

<script>
// ── Yes/No toggle ──────────────────────────────────────────────────────────
function setYN(qid, val, btn) {
  document.getElementById('hid-' + qid).value = val;
  const group = btn.closest('.yn-group');
  group.querySelectorAll('.yn-btn').forEach(b => {
    b.classList.remove('selected-yes','selected-no');
  });
  btn.classList.add(val === 'yes' ? 'selected-yes' : 'selected-no');
  updateProgress();
}

// ── Checkbox: handle "None of the above" ──────────────────────────────────
function handleCheckbox(cb) {
  const qid    = cb.dataset.qid;
  const isNone = cb.dataset.none === '1';
  const list   = document.getElementById('cblist-' + qid);
  const allCbs = list.querySelectorAll('input[type=checkbox]');

  if (isNone && cb.checked) {
    allCbs.forEach(c => { if (c !== cb) c.checked = false; });
  } else if (!isNone && cb.checked) {
    allCbs.forEach(c => { if (c.dataset.none === '1') c.checked = false; });
  }

  // Visual state on chip labels
  allCbs.forEach(c => {
    const chip = c.closest('.cb-chip');
    if (chip) chip.classList.toggle('selected', c.checked);
  });
  updateProgress();
}

// ── Progress tracker ──────────────────────────────────────────────────────
const totalQ = <?= array_sum(array_map('count', $sections)) ?>;

function updateProgress() {
  let answered = 0;
  // Hidden boolean fields
  document.querySelectorAll('input[name^="q["]').forEach(inp => {
    if (inp.value !== '') answered++;
  });
  // Number inputs
  document.querySelectorAll('input[type=number][name^="q["]').forEach(inp => {
    if (inp.value !== '') answered++;
  });
  // Textareas
  document.querySelectorAll('textarea[name^="q["]').forEach(ta => {
    if (ta.value.trim() !== '') answered++;
  });
  // Checkbox groups — count if at least one is checked
  const cbQids = new Set();
  document.querySelectorAll('input[type=checkbox][name^="qcb["]').forEach(cb => {
    cbQids.add(cb.dataset.qid);
  });
  cbQids.forEach(qid => {
    const checked = document.querySelectorAll('input[type=checkbox][data-qid="' + qid + '"]:checked');
    if (checked.length > 0) answered++;
  });

  const pct = Math.min(100, Math.round(answered / totalQ * 100));
  document.getElementById('progressBar').style.width = pct + '%';
  document.getElementById('progressText').textContent = answered + ' / ' + totalQ;
}

// ── Form validation ────────────────────────────────────────────────────────
function validateQForm() {
  // Check required boolean fields
  let missing = false;
  <?php foreach ($sections as $questions):
       foreach ($questions as $q):
         if ($q['required'] && $q['input_type'] === 'boolean'): ?>
  if (!document.getElementById('hid-<?= $q['id'] ?>').value) {
    document.getElementById('qitem-<?= $q['id'] ?>').style.outline = '2px solid #ef4444';
    missing = true;
  } else {
    document.getElementById('qitem-<?= $q['id'] ?>').style.outline = '';
  }
  <?php     endif;
       endforeach;
  endforeach; ?>
  if (missing) {
    alert('Please answer all required questions (marked with *).');
    document.querySelector('[style*="outline: 2px solid"]')?.scrollIntoView({behavior:'smooth',block:'center'});
    return false;
  }
  return true;
}

// Init
updateProgress();
</script>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
