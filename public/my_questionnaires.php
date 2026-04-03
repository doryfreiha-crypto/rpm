<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('patient');
$user      = currentUser();
$patientId = (int)$user['id'];

$due        = QuestionnaireService::getDueForPatient($patientId);
$assigned   = QuestionnaireService::getPatientProtocols($patientId);
$recent     = QuestionnaireService::getSubmissions($patientId, null, 10);

$pageTitle  = 'My Questionnaires';
$activePage = 'questionnaires';
include __DIR__ . '/../includes/layout_header.php';
?>

<style>
.q-card {
  background:var(--clr-surface);border:1px solid var(--clr-border);
  border-radius:var(--radius);padding:1rem 1.25rem;margin-bottom:.625rem;
  display:flex;align-items:center;gap:1rem;flex-wrap:wrap;
}
.q-card.due-now {
  border-color:#f59e0b;background:#fffbeb;
}
.q-section-title {
  font-size:.72rem;font-weight:800;text-transform:uppercase;
  letter-spacing:.06em;color:var(--clr-muted);
  margin:1.5rem 0 .625rem;
}
.sub-row {
  display:flex;align-items:center;gap:.75rem;padding:.6rem .875rem;
  border-bottom:1px solid var(--clr-border);font-size:.84rem;
  text-decoration:none;color:var(--clr-text);transition:background .1s;
}
.sub-row:last-child { border-bottom:none }
.sub-row:hover { background:#f8fafc }
</style>

<!-- Header -->
<div style="margin-bottom:1.5rem">
  <h2 style="margin:0;font-size:1.15rem;font-weight:700">📋 My Questionnaires</h2>
  <p class="text-muted" style="margin:.25rem 0 0;font-size:.83rem">
    Complete your assigned questionnaires and review your past submissions.
  </p>
</div>

<!-- ── Due now ──────────────────────────────────────────────────────────── -->
<?php if (!empty($due)): ?>
<div style="background:#fef3c7;border:1px solid #fcd34d;border-radius:var(--radius);
            padding:.875rem 1.25rem;margin-bottom:1.25rem;
            display:flex;align-items:center;gap:.75rem;flex-wrap:wrap">
  <span style="font-size:1.4rem">⏰</span>
  <div style="flex:1;min-width:0">
    <div style="font-weight:700;color:#92400e">
      <?= count($due) ?> questionnaire<?= count($due) !== 1 ? 's' : '' ?> waiting for you
    </div>
    <div style="font-size:.82rem;color:#b45309">
      Please complete <?= count($due) === 1 ? 'it' : 'them' ?> as soon as possible.
    </div>
  </div>
</div>

<?php foreach ($due as $q): ?>
<div class="q-card due-now">
  <div style="font-size:1.75rem;line-height:1;flex-shrink:0">📝</div>
  <div style="flex:1;min-width:0">
    <div style="font-weight:700;font-size:.95rem"><?= e($q['name']) ?></div>
    <div style="font-size:.78rem;color:var(--clr-muted);margin-top:.2rem;
                display:flex;flex-wrap:wrap;gap:.5rem">
      <span><?= ucfirst($q['frequency']) ?></span>
      <?php if (!empty($q['submission_count'])): ?>
        <span>· <?= $q['submission_count'] ?> submission<?= $q['submission_count'] != 1 ? 's' : '' ?> so far</span>
      <?php endif; ?>
      <?php if ($q['description']): ?>
        <span>· <?= e(mb_strimwidth($q['description'], 0, 80, '…')) ?></span>
      <?php endif; ?>
    </div>
  </div>
  <a href="<?= APP_PATH ?>/public/questionnaire.php?protocol=<?= $q['protocol_id'] ?>"
     class="btn btn-primary">
    Fill Now →
  </a>
</div>
<?php endforeach; ?>
<?php endif; ?>

<!-- ── All assigned questionnaires ─────────────────────────────────────── -->
<?php
$activeAssigned   = array_filter($assigned, fn($q) => $q['is_active']);
$inactiveAssigned = array_filter($assigned, fn($q) => !$q['is_active']);
?>

<?php if (!empty($activeAssigned)): ?>
<div class="q-section-title">Assigned to me</div>
<?php foreach ($activeAssigned as $q):
  $isDue     = $q['next_due_at'] && strtotime($q['next_due_at']) <= time();
  $alreadyDue = in_array($q['protocol_id'], array_column($due, 'protocol_id'));
?>
<div class="q-card <?= ($isDue && !$alreadyDue) ? 'due-now' : '' ?>">
  <div style="font-size:1.6rem;line-height:1;flex-shrink:0">📋</div>
  <div style="flex:1;min-width:0">
    <div style="font-weight:700;font-size:.9rem"><?= e($q['name']) ?></div>
    <div style="font-size:.76rem;color:var(--clr-muted);margin-top:.2rem;
                display:flex;flex-wrap:wrap;gap:.5rem;align-items:center">
      <span><?= ucfirst($q['frequency']) ?></span>
      <?php if ($q['submission_count']): ?>
        <span>· <?= $q['submission_count'] ?> submission<?= $q['submission_count'] != 1 ? 's' : '' ?></span>
      <?php endif; ?>
      <?php if ($q['last_submitted_at']): ?>
        <span>· Last: <?= date('d M Y', strtotime($q['last_submitted_at'])) ?></span>
      <?php endif; ?>
      <?php if ($q['next_due_at']): ?>
        <span style="color:<?= $isDue ? '#dc2626' : '#059669' ?>;font-weight:600">
          · <?= $isDue ? '🔴 Overdue' : '⏰ Next: ' . date('d M Y', strtotime($q['next_due_at'])) ?>
        </span>
      <?php endif; ?>
    </div>
  </div>
  <a href="<?= APP_PATH ?>/public/questionnaire.php?protocol=<?= $q['protocol_id'] ?>"
     class="btn btn-sm <?= $isDue ? 'btn-primary' : 'btn-secondary' ?>">
    <?= $isDue ? 'Fill Now' : 'Fill' ?>
  </a>
</div>
<?php endforeach; ?>
<?php endif; ?>

<?php if (empty($assigned)): ?>
<div class="card" style="text-align:center;padding:3rem;color:var(--clr-muted)">
  <div style="font-size:2.5rem;margin-bottom:.75rem">📋</div>
  <div style="font-weight:600">No questionnaires assigned yet</div>
  <div style="font-size:.85rem;margin-top:.25rem">
    Your care team will assign questionnaires as part of your care plan.
  </div>
</div>
<?php endif; ?>

<!-- ── Recent submissions ────────────────────────────────────────────────── -->
<?php if (!empty($recent)): ?>
<div class="q-section-title">Recent submissions</div>
<div class="card" style="padding:0;overflow:hidden">
  <?php foreach ($recent as $s): ?>
  <div class="sub-row">
    <span style="font-weight:600;flex:1.5;min-width:0"><?= e($s['protocol_name']) ?></span>
    <span style="flex:1.2;color:var(--clr-muted);font-size:.8rem;white-space:nowrap">
      <?= date('d M Y H:i', strtotime($s['submitted_at'])) ?>
    </span>
    <span style="flex:.6;text-align:center">
      <?php if ((int)$s['flag_count'] > 0): ?>
        <span style="font-size:.72rem;background:#fef3c7;color:#b45309;
                     padding:.1rem .4rem;border-radius:9999px;font-weight:700">
          🚩 <?= $s['flag_count'] ?> flag<?= $s['flag_count'] != 1 ? 's' : '' ?>
        </span>
      <?php else: ?>
        <span style="font-size:.72rem;background:#dcfce7;color:#059669;
                     padding:.1rem .4rem;border-radius:9999px;font-weight:700">✅ OK</span>
      <?php endif; ?>
    </span>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Inactive (collapsed) -->
<?php if (!empty($inactiveAssigned)): ?>
<div style="margin-top:1.5rem">
  <button class="btn btn-sm btn-secondary" onclick="toggleEl('inactive-q')"
          style="font-size:.78rem">
    Show inactive (<?= count($inactiveAssigned) ?>)
  </button>
  <div id="inactive-q" style="display:none;margin-top:.75rem">
    <?php foreach ($inactiveAssigned as $q): ?>
    <div class="q-card" style="opacity:.55">
      <div style="font-size:1.6rem;line-height:1;flex-shrink:0">📋</div>
      <div style="flex:1;min-width:0">
        <div style="font-weight:600;font-size:.88rem"><?= e($q['name']) ?></div>
        <div style="font-size:.75rem;color:var(--clr-muted)">
          <?= $q['submission_count'] ?> submission<?= $q['submission_count'] != 1 ? 's' : '' ?>
          · Inactive
        </div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<script>
function toggleEl(id) {
  var el = document.getElementById(id);
  if (el) el.style.display = el.style.display === 'none' ? 'block' : 'none';
}
</script>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
