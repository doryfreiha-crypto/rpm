<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('doctor', 'admin', 'nurse', 'app', 'ma');
$user = currentUser();
$uid  = (int)$user['id'];

// ── Filters ───────────────────────────────────────────────────────────────
$filterProto  = (int)($_GET['protocol_id'] ?? 0);
$filterFlags  = $_GET['flags'] ?? '';          // 'flagged' | 'clean' | ''
$filterSearch = trim($_GET['q'] ?? '');
$limit        = 60;

// ── Query: recent submissions across all accessible patients ──────────────
$where  = ['1=1'];
$params = [];

if ($filterProto) {
    $where[]  = 'qs.protocol_id = ?';
    $params[] = $filterProto;
}
if ($filterFlags === 'flagged') {
    $where[] = 'qs.flag_count > 0';
}
if ($filterFlags === 'clean') {
    $where[] = 'qs.flag_count = 0';
}
if ($filterSearch) {
    $where[]  = '(u.full_name LIKE ? OR qp.name LIKE ?)';
    $params[] = '%' . $filterSearch . '%';
    $params[] = '%' . $filterSearch . '%';
}

$whereStr = implode(' AND ', $where);

$submissions = DB::query(
    "SELECT qs.id, qs.patient_id, qs.protocol_id, qs.submitted_at,
            qs.flag_count,
            u.full_name  AS patient_name,
            qp.name      AS protocol_name,
            sb.full_name AS submitted_by_name,
            (SELECT COUNT(*) FROM questionnaire_answers qa
               WHERE qa.submission_id = qs.id AND qa.flagged = 1) AS flagged_answers
     FROM questionnaire_submissions qs
     JOIN users u  ON u.id  = qs.patient_id
     JOIN questionnaire_protocols qp ON qp.id = qs.protocol_id
     LEFT JOIN users sb ON sb.id = qs.submitted_by
     WHERE {$whereStr}
     ORDER BY qs.submitted_at DESC
     LIMIT {$limit}",
    $params
);

// Stats cards
$statsToday = DB::queryOne(
    "SELECT COUNT(*) AS total,
            SUM(CASE WHEN flag_count > 0 THEN 1 ELSE 0 END) AS flagged
     FROM questionnaire_submissions
     WHERE DATE(submitted_at) = CURDATE()",
    []
) ?? ['total' => 0, 'flagged' => 0];

$statsWeek = DB::queryOne(
    "SELECT COUNT(*) AS total FROM questionnaire_submissions
     WHERE submitted_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)",
    []
) ?? ['total' => 0];

// Protocols list for filter dropdown
$protocols = QuestionnaireService::allProtocols();

$pageTitle  = 'Questionnaires';
$activePage = 'questionnaires';
include __DIR__ . '/../includes/layout_header.php';
?>

<style>
.qs-row {
  display:flex;align-items:center;gap:.75rem;padding:.65rem .875rem;
  border-bottom:1px solid var(--clr-border);text-decoration:none;
  color:var(--clr-text);transition:background .1s;font-size:.85rem;
}
.qs-row:last-child { border-bottom:none }
.qs-row:hover { background:#f8fafc }
.qs-flag-badge {
  font-size:.7rem;font-weight:700;padding:.1rem .45rem;
  border-radius:9999px;white-space:nowrap;flex-shrink:0;
}
.stat-card {
  background:var(--clr-surface);border:1px solid var(--clr-border);
  border-radius:var(--radius);padding:1rem 1.25rem;text-align:center;
}
</style>

<!-- Page header -->
<div style="display:flex;align-items:center;justify-content:space-between;
            flex-wrap:wrap;gap:.75rem;margin-bottom:1.25rem">
  <div>
    <h2 style="margin:0;font-size:1.15rem;font-weight:700">📋 Questionnaires</h2>
    <p class="text-muted" style="margin:.2rem 0 0;font-size:.82rem">
      Recent submissions across all patients
    </p>
  </div>
</div>

<!-- Stats row -->
<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));
            gap:.75rem;margin-bottom:1.5rem">
  <div class="stat-card">
    <div style="font-size:1.6rem;font-weight:800;color:var(--clr-primary)">
      <?= (int)$statsToday['total'] ?>
    </div>
    <div style="font-size:.78rem;color:var(--clr-muted);margin-top:.2rem">Submitted today</div>
  </div>
  <div class="stat-card">
    <div style="font-size:1.6rem;font-weight:800;color:#dc2626">
      <?= (int)$statsToday['flagged'] ?>
    </div>
    <div style="font-size:.78rem;color:var(--clr-muted);margin-top:.2rem">Flagged today</div>
  </div>
  <div class="stat-card">
    <div style="font-size:1.6rem;font-weight:800;color:#059669">
      <?= (int)$statsWeek['total'] ?>
    </div>
    <div style="font-size:.78rem;color:var(--clr-muted);margin-top:.2rem">This week</div>
  </div>
  <div class="stat-card">
    <div style="font-size:1.6rem;font-weight:800;color:#7c3aed">
      <?= count(array_filter($protocols, fn($p) => $p['is_active'] && $p['status'] === 'published')) ?>
    </div>
    <div style="font-size:.78rem;color:var(--clr-muted);margin-top:.2rem">Active protocols</div>
  </div>
</div>

<!-- Filters -->
<form method="GET" style="display:flex;gap:.5rem;flex-wrap:wrap;margin-bottom:1rem;align-items:flex-end">
  <input type="text" name="q" value="<?= e($filterSearch) ?>"
         placeholder="Search patient or protocol…"
         style="width:200px">

  <select name="protocol_id">
    <option value="">All protocols</option>
    <?php foreach ($protocols as $p): ?>
      <option value="<?= $p['id'] ?>" <?= $filterProto===$p['id']?'selected':'' ?>>
        <?= e($p['name']) ?>
      </option>
    <?php endforeach; ?>
  </select>

  <select name="flags">
    <option value="" <?= $filterFlags===''?'selected':'' ?>>All results</option>
    <option value="flagged" <?= $filterFlags==='flagged'?'selected':'' ?>>🚩 Flagged only</option>
    <option value="clean"   <?= $filterFlags==='clean'?'selected':'' ?>>✅ No flags</option>
  </select>

  <button type="submit" class="btn btn-primary btn-sm">Filter</button>
  <?php if ($filterSearch || $filterProto || $filterFlags): ?>
    <a href="questionnaires.php" class="btn btn-secondary btn-sm">Clear</a>
  <?php endif; ?>
</form>

<!-- Submissions table -->
<div class="card" style="padding:0;overflow:hidden">
  <?php if (empty($submissions)): ?>
    <div style="text-align:center;padding:3rem;color:var(--clr-muted)">
      <div style="font-size:2.5rem;margin-bottom:.75rem">📋</div>
      <div style="font-weight:600">No submissions found</div>
      <div style="font-size:.85rem;margin-top:.25rem">
        <?= $filterSearch || $filterProto || $filterFlags
            ? 'Try adjusting your filters.'
            : 'Questionnaire submissions will appear here once patients complete them.' ?>
      </div>
    </div>
  <?php else: ?>
    <!-- Column headers -->
    <div style="display:flex;gap:.75rem;padding:.5rem .875rem;
                background:#f8fafc;border-bottom:1px solid var(--clr-border);
                font-size:.72rem;font-weight:700;text-transform:uppercase;
                letter-spacing:.05em;color:var(--clr-muted)">
      <span style="flex:1.5">Patient</span>
      <span style="flex:2">Protocol</span>
      <span style="flex:1.2">Submitted</span>
      <span style="flex:.8;text-align:center">Flags</span>
      <span style="width:60px"></span>
    </div>

    <?php foreach ($submissions as $s):
      $flagCount = (int)$s['flag_count'];
    ?>
    <a href="<?= APP_PATH ?>/public/questionnaire_history.php?patient_id=<?= $s['patient_id'] ?>&submission=<?= $s['id'] ?>"
       class="qs-row" <?= $flagCount > 0 ? 'style="background:#fffbeb"' : '' ?>>
      <span style="flex:1.5;font-weight:600;min-width:0">
        <?= e($s['patient_name']) ?>
      </span>
      <span style="flex:2;color:var(--clr-muted);min-width:0">
        <?= e($s['protocol_name']) ?>
      </span>
      <span style="flex:1.2;color:var(--clr-muted);white-space:nowrap">
        <?= date('d M Y H:i', strtotime($s['submitted_at'])) ?>
        <?php if ($s['submitted_by_name']): ?>
          <span style="display:block;font-size:.72rem">by <?= e($s['submitted_by_name']) ?></span>
        <?php endif; ?>
      </span>
      <span style="flex:.8;text-align:center">
        <?php if ($flagCount > 0): ?>
          <span class="qs-flag-badge" style="background:#fef3c7;color:#b45309">
            🚩 <?= $flagCount ?>
          </span>
        <?php else: ?>
          <span class="qs-flag-badge" style="background:#dcfce7;color:#059669">✅</span>
        <?php endif; ?>
      </span>
      <span style="width:60px;text-align:right;color:var(--clr-primary);
                   font-size:.78rem;font-weight:600;flex-shrink:0">View →</span>
    </a>
    <?php endforeach; ?>

    <?php if (count($submissions) >= $limit): ?>
      <div style="text-align:center;padding:.75rem;font-size:.8rem;color:var(--clr-muted);
                  border-top:1px solid var(--clr-border)">
        Showing the <?= $limit ?> most recent submissions. Use filters to narrow results.
      </div>
    <?php endif; ?>
  <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
