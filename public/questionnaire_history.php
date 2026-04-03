<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('doctor','admin','nurse','app','ma');
$user = currentUser();

$patientId    = (int)($_GET['patient_id'] ?? 0);
$submissionId = (int)($_GET['submission'] ?? 0);

if (!$patientId) { flash('error','No patient specified.'); redirect('/public/patients.php'); }

$patient    = PatientService::getProfile($patientId);
if (!$patient) { flash('error','Patient not found.'); redirect('/public/patients.php'); }

$submissions      = QuestionnaireService::getSubmissions($patientId, null, 50);
$detail           = $submissionId ? QuestionnaireService::getSubmissionDetail($submissionId) : null;
$activeAssigned   = array_filter(QuestionnaireService::getPatientProtocols($patientId), fn($p) => $p['is_active']);

// Default to most recent if no submission selected
if (!$detail && !empty($submissions)) {
    $detail = QuestionnaireService::getSubmissionDetail((int)$submissions[0]['id']);
    $submissionId = $detail ? (int)$detail['id'] : 0;
}

auditLog('view_questionnaire_history', 'questionnaire_submissions', $patientId);

$pageTitle  = 'Questionnaire History — ' . $patient['full_name'];
$activePage = 'questionnaires';
include __DIR__ . '/../includes/layout_header.php';
?>

<style>
.qh-layout { display:grid;grid-template-columns:260px 1fr;gap:1rem;align-items:start }
@media(max-width:720px) { .qh-layout { grid-template-columns:1fr } }

.sub-list { background:var(--clr-surface);border:1px solid var(--clr-border);
            border-radius:var(--radius);overflow:hidden }
.sub-item { display:block;padding:.75rem 1rem;border-bottom:1px solid var(--clr-border);
            text-decoration:none;color:var(--clr-text);transition:background .1s }
.sub-item:last-child { border-bottom:none }
.sub-item:hover { background:#f8fafc }
.sub-item.active { background:#eff6ff;border-left:3px solid var(--clr-primary) }
.sub-item .sub-date { font-size:.82rem;font-weight:600 }
.sub-item .sub-meta { font-size:.73rem;color:var(--clr-muted);margin-top:.15rem;display:flex;gap:.5rem;flex-wrap:wrap }

.detail-section { margin-bottom:1.5rem }
.detail-section-title { font-size:.72rem;font-weight:800;text-transform:uppercase;
                         letter-spacing:.06em;color:var(--clr-muted);padding-bottom:.4rem;
                         border-bottom:2px solid var(--clr-border);margin-bottom:.75rem }
.ans-row { display:flex;align-items:baseline;justify-content:space-between;
           padding:.5rem .75rem;border-radius:.375rem;margin-bottom:.25rem;
           font-size:.85rem;gap:.5rem;flex-wrap:wrap }
.ans-row:nth-child(even) { background:#f8fafc }
.ans-row.flagged-row { background:#fff8e1;border-left:3px solid #f59e0b }
.ans-row.flagged-critical { background:#fef2f2;border-left:3px solid #ef4444 }
.ans-q { color:var(--clr-muted);flex:1;min-width:200px }
.ans-v { font-weight:700;flex-shrink:0 }
.ans-v.yes  { color:#16a34a }
.ans-v.no   { color:#dc2626 }
.flag-pill { display:inline-flex;align-items:center;padding:.1rem .4rem;
             border-radius:9999px;font-size:.65rem;font-weight:800 }
.flag-pill-c { background:#fee2e2;color:#dc2626 }
.flag-pill-w { background:#fef3c7;color:#b45309 }
.flag-pill-a { background:#dbeafe;color:#1d4ed8 }
</style>

<!-- Header -->
<div style="display:flex;align-items:center;gap:.75rem;margin-bottom:1.25rem;flex-wrap:wrap">
  <a href="<?= APP_PATH ?>/public/patients.php?id=<?= $patientId ?>"
     class="btn btn-sm btn-secondary">← Back to Patient</a>
  <div>
    <h2 style="margin:0;font-size:1.05rem;font-weight:700">
      📋 Questionnaire History — <?= e($patient['full_name']) ?>
    </h2>
    <p class="text-muted" style="margin:.2rem 0 0;font-size:.8rem">
      <?= count($submissions) ?> submission<?= count($submissions)!==1?'s':'' ?>
    </p>
  </div>

  <?php if (count($activeAssigned) === 1):
      $onlyProto = reset($activeAssigned); ?>
    <a href="<?= APP_PATH ?>/public/questionnaire.php?patient_id=<?= $patientId ?>&protocol=<?= $onlyProto['protocol_id'] ?>"
       class="btn btn-sm btn-primary" style="margin-left:auto">
      + Fill Questionnaire
    </a>
  <?php elseif (count($activeAssigned) > 1): ?>
    <div style="position:relative;margin-left:auto" id="fill-dd-wrap">
      <button class="btn btn-sm btn-primary" onclick="toggleEl('fill-dd')" type="button">
        + Fill Questionnaire ▾
      </button>
      <div id="fill-dd" style="display:none;position:absolute;right:0;top:100%;z-index:50;
           background:#fff;border:1px solid var(--clr-border);border-radius:var(--radius);
           min-width:220px;box-shadow:0 4px 12px rgba(0,0,0,.1);padding:.3rem 0">
        <?php foreach ($activeAssigned as $ap): ?>
          <a href="<?= APP_PATH ?>/public/questionnaire.php?patient_id=<?= $patientId ?>&protocol=<?= $ap['protocol_id'] ?>"
             style="display:block;padding:.55rem 1rem;font-size:.85rem;color:var(--clr-text);
                    text-decoration:none;white-space:nowrap"
             onmouseover="this.style.background='#f1f5f9'" onmouseout="this.style.background=''">
            📋 <?= e($ap['name']) ?>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
  <?php elseif ($detail): ?>
    <a href="<?= APP_PATH ?>/public/questionnaire.php?patient_id=<?= $patientId ?>&protocol=<?= $detail['protocol_id'] ?>"
       class="btn btn-sm btn-primary" style="margin-left:auto">
      + Fill Again
    </a>
  <?php endif; ?>
</div>

<?php if (empty($submissions)): ?>
  <div class="alert alert-info">No questionnaire submissions yet for this patient.</div>
<?php else: ?>

<div class="qh-layout">

  <!-- ── Left: submission list ── -->
  <div>
    <div class="sub-list">
      <?php foreach ($submissions as $s): ?>
      <a href="?patient_id=<?= $patientId ?>&submission=<?= $s['id'] ?>"
         class="sub-item <?= (int)$s['id']===$submissionId?'active':'' ?>">
        <div class="sub-date"><?= date('d M Y H:i', strtotime($s['submitted_at'])) ?></div>
        <div class="sub-meta">
          <span><?= e($s['protocol_name']) ?></span>
          <?php if ($s['flag_count'] > 0): ?>
            <span style="color:#dc2626;font-weight:700">🚩 <?= $s['flag_count'] ?> flag<?= $s['flag_count']!=1?'s':'' ?></span>
          <?php else: ?>
            <span style="color:#16a34a">✅ No flags</span>
          <?php endif; ?>
        </div>
      </a>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- ── Right: detail view ── -->
  <div>
  <?php if ($detail): ?>

    <div class="card" style="margin-bottom:1rem">
      <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:.5rem">
        <div>
          <div style="font-weight:700;font-size:.95rem"><?= e($detail['protocol_name']) ?></div>
          <div style="font-size:.78rem;color:var(--clr-muted);margin-top:.2rem;display:flex;gap:.75rem;flex-wrap:wrap">
            <span>📅 <?= date('l, d M Y H:i', strtotime($detail['submitted_at'])) ?></span>
            <?php if ($detail['submitted_by_name']): ?>
              <span>👤 <?= e($detail['submitted_by_name']) ?></span>
            <?php endif; ?>
            <?php if ($detail['flag_count'] > 0): ?>
              <span style="color:#dc2626;font-weight:600">🚩 <?= $detail['flag_count'] ?> flag<?= $detail['flag_count']!=1?'s':'' ?> generated</span>
            <?php endif; ?>
          </div>
        </div>
        <?php if ($detail['notes']): ?>
          <div style="background:#f8fafc;border:1px solid var(--clr-border);border-radius:.375rem;
                      padding:.5rem .75rem;font-size:.8rem;max-width:300px;line-height:1.4">
            <strong style="font-size:.72rem;text-transform:uppercase;letter-spacing:.04em;color:var(--clr-muted)">
              Clinician Notes
            </strong><br>
            <?= nl2br(e($detail['notes'])) ?>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <?php foreach ($detail['sections'] as $sectionName => $answers): ?>
    <div class="detail-section">
      <div class="detail-section-title"><?= e($sectionName) ?></div>
      <?php foreach ($answers as $ans):
        $rowCls  = '';
        $valCls  = '';
        $flagPill = '';
        if ($ans['flagged']) {
            $rowCls  = $ans['flag_priority']==='critical' ? 'flagged-critical' : 'flagged-row';
            $fpCls   = match($ans['flag_priority']) { 'critical'=>'flag-pill-c','warning'=>'flag-pill-w',default=>'flag-pill-a' };
            $fpLabel = match($ans['flag_priority']) { 'critical'=>'T3 Critical','warning'=>'T2 Warning',default=>'T1 Advisory' };
            $flagPill = "<span class='flag-pill {$fpCls}'>{$fpLabel}</span>";
        }
        $rawVal = $ans['answer_value'];
        // Format display value
        if ($ans['input_type'] === 'boolean') {
            $valCls = strtolower($rawVal ?? '') === 'yes' ? 'yes' : 'no';
            $dispVal = ucfirst($rawVal ?? '—');
        } elseif ($ans['input_type'] === 'checkbox') {
            $parts = array_filter(explode(',', $rawVal ?? ''));
            $dispVal = empty($parts) ? '—' : implode(', ', array_map('htmlspecialchars', $parts));
        } else {
            $dispVal = $rawVal !== null ? e($rawVal . ($ans['unit'] ? ' ' . $ans['unit'] : '')) : '—';
        }
      ?>
      <div class="ans-row <?= $rowCls ?>">
        <span class="ans-q"><?= e($ans['question_text']) ?></span>
        <div style="display:flex;align-items:center;gap:.5rem;flex-shrink:0">
          <span class="ans-v <?= $valCls ?>"><?= $dispVal ?></span>
          <?= $flagPill ?>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endforeach; ?>

  <?php endif; ?>
  </div>

</div>
<?php endif; ?>

<script>
function toggleEl(id) {
  var el = document.getElementById(id);
  if (el) el.style.display = el.style.display === 'none' ? 'block' : 'none';
}
document.addEventListener('click', function(e) {
  var dd = document.getElementById('fill-dd');
  var wrap = document.getElementById('fill-dd-wrap');
  if (dd && wrap && !wrap.contains(e.target)) dd.style.display = 'none';
});
</script>
<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
