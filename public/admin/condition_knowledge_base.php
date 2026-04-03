<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
requireRole('admin');
$admin = currentUser();

// ── POST: update guidance item ─────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'update_guidance') {
        $id      = (int)$_POST['id'];
        $content = trim($_POST['content'] ?? '');
        if ($id && $content) {
            ConditionService::updateGuidance($id, $content);
            auditLog('update_condition_guidance', 'condition_guidance', $id);
            flash('success', 'Guidance updated.');
        }
        redirect('/public/admin/condition_knowledge_base.php?c=' . urlencode($_POST['condition_key'] ?? ''));
    }

    if ($action === 'update_level_desc') {
        $id   = (int)$_POST['id'];
        $desc = trim($_POST['description'] ?? '');
        if ($id) {
            ConditionService::updateLevelDescription($id, $desc);
            auditLog('update_condition_level', 'condition_severity_levels', $id);
            flash('success', 'Level description updated.');
        }
        redirect('/public/admin/condition_knowledge_base.php?c=' . urlencode($_POST['condition_key'] ?? ''));
    }
}

// ── Active condition ───────────────────────────────────────────────────────
$conditions   = ConditionService::CONDITIONS;
$activeKey    = $_GET['c'] ?? array_key_first($conditions);
if (!array_key_exists($activeKey, $conditions)) $activeKey = array_key_first($conditions);

$condData     = ConditionService::getConditionSummary($activeKey);

// Patient count stats per tier
$tierCounts   = ConditionService::getPatientCountByTier($activeKey);
$cntByTier    = [];
foreach ($tierCounts as $r) $cntByTier[(int)$r['tier']] = (int)$r['cnt'];

$tierBg    = [1 => '#dcfce7', 2 => '#fef3c7', 3 => '#fee2e2'];
$tierColor = [1 => '#166534', 2 => '#92400e', 3 => '#991b1b'];
$tierIcon  = [1 => '🟢',      2 => '🟡',      3 => '🔴'];
$typeLabel = [
    'rn_action'     => '📋 RN / MA Actions',
    'documentation' => '📝 Documentation',
    'assessment'    => '🔍 Assessment Questions',
];

$pageTitle  = 'Clinical Knowledge Base';
$activePage = 'condition_kb';
include __DIR__ . '/../../includes/layout_header.php';
?>

<style>
.kb-sidebar  { display:flex;flex-direction:column;gap:.3rem;width:220px;flex-shrink:0 }
.kb-layout   { display:flex;gap:1.25rem;align-items:flex-start }
.kb-cond-btn { display:flex;align-items:center;gap:.5rem;padding:.5rem .75rem;border-radius:.45rem;
               font-size:.85rem;cursor:pointer;background:none;border:none;width:100%;text-align:left;
               transition:background .15s }
.kb-cond-btn:hover  { background:#f1f5f9 }
.kb-cond-btn.active { background:#eff6ff;color:var(--clr-primary);font-weight:700 }
.kb-main     { flex:1;min-width:0 }
.level-card  { border:1px solid var(--clr-border);border-radius:.6rem;overflow:hidden;margin-bottom:1rem }
.level-head  { display:flex;align-items:center;gap:.6rem;padding:.6rem .85rem;
               border-bottom:1px solid var(--clr-border);flex-wrap:wrap }
.level-body  { padding:.75rem .85rem }
.guidance-item { display:flex;align-items:flex-start;gap:.6rem;padding:.3rem 0;
                 border-bottom:1px solid #f1f5f9 }
.guidance-item:last-child { border-bottom:none }
.esc-badge  { display:inline-flex;align-items:center;gap:.3rem;background:#fef2f2;
              color:#991b1b;border-radius:.375rem;padding:.25rem .6rem;font-size:.78rem;
              border:1px solid #fecaca;margin:.2rem .2rem .2rem 0 }
</style>

<!-- Page header -->
<div style="margin-bottom:1.25rem;display:flex;align-items:center;
            justify-content:space-between;flex-wrap:wrap;gap:.5rem">
  <div>
    <h1 style="font-size:1.25rem;font-weight:700;margin:0">🏥 Clinical Knowledge Base</h1>
    <p style="font-size:.83rem;color:var(--clr-muted);margin:.2rem 0 0">
      Clinical workflow guidance and escalation criteria for each monitored condition.
    </p>
  </div>
  <a href="<?= APP_PATH ?>/public/patients.php" class="btn btn-sm btn-secondary">← Patients</a>
</div>

<div class="kb-layout">

  <!-- Sidebar: condition list -->
  <div class="kb-sidebar">
    <?php foreach ($conditions as $ck => $ci):
      // Count patients being monitored for this condition
      $cnt = DB::queryOne('SELECT COUNT(*) AS n FROM patient_condition_levels WHERE condition_key=?', [$ck])['n'] ?? 0;
    ?>
    <a href="?c=<?= urlencode($ck) ?>"
       class="kb-cond-btn <?= $ck === $activeKey ? 'active' : '' ?>">
      <span><?= $ci['icon'] ?></span>
      <span style="flex:1"><?= htmlspecialchars($ci['label']) ?></span>
      <?php if ($cnt > 0): ?>
        <span style="background:var(--clr-primary);color:#fff;border-radius:9999px;
                     padding:.05em .45em;font-size:.7rem;font-weight:700"><?= $cnt ?></span>
      <?php endif; ?>
    </a>
    <?php endforeach; ?>
  </div>

  <!-- Main content -->
  <div class="kb-main">

    <!-- Condition header -->
    <div class="card" style="margin-bottom:1rem">
      <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.75rem">
        <div>
          <h2 style="font-size:1.1rem;font-weight:700;margin:0">
            <?= $condData['icon'] ?> <?= htmlspecialchars($condData['label']) ?>
          </h2>
        </div>
        <!-- Patient tier distribution -->
        <div style="display:flex;gap:.5rem;flex-wrap:wrap">
          <?php foreach ([1,2,3] as $t): ?>
          <div style="background:<?= $tierBg[$t] ?>;color:<?= $tierColor[$t] ?>;
                       border-radius:.45rem;padding:.3rem .75rem;font-size:.78rem;font-weight:700;
                       text-align:center;min-width:56px">
            <?= $tierIcon[$t] ?><br>
            <span style="font-size:1rem"><?= $cntByTier[$t] ?? 0 ?></span><br>
            <span style="font-weight:400;font-size:.7rem"><?= ['','Advisory','Warning','Critical'][$t] ?></span>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <!-- Escalation Criteria -->
    <?php if (!empty($condData['escalation'])): ?>
    <div class="card" style="margin-bottom:1rem">
      <div class="card-title" style="color:#dc2626">⚡ Escalation Criteria — Notify Provider Immediately If:</div>
      <div style="display:flex;flex-wrap:wrap;gap:.35rem;margin-top:.25rem">
        <?php foreach ($condData['escalation'] as $e): ?>
        <span class="esc-badge">⚠️ <?= htmlspecialchars($e['criterion']) ?></span>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>

    <!-- Level cards -->
    <?php foreach ($condData['levels'] as $lv):
      $tier = (int)$lv['tier'];
    ?>
    <div class="level-card">
      <div class="level-head" style="background:<?= $tierBg[$tier] ?>">
        <span style="font-size:1.1rem"><?= $tierIcon[$tier] ?></span>
        <span style="font-weight:700;color:<?= $tierColor[$tier] ?>;font-size:.92rem;flex:1">
          <?= htmlspecialchars($lv['level_name']) ?>
        </span>
        <span style="font-size:.72rem;color:<?= $tierColor[$tier] ?>">
          Tier <?= $tier ?> · <?= $lv['auto_classifiable'] ? '⚡ Auto-classified' : '👤 Manual only' ?>
          · code: <code style="font-size:.7rem"><?= $lv['level_code'] ?></code>
        </span>
      </div>

      <div class="level-body">
        <!-- Description (editable) -->
        <form method="POST" style="margin-bottom:.85rem">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="update_level_desc">
          <input type="hidden" name="id" value="<?= $lv['id'] ?>">
          <input type="hidden" name="condition_key" value="<?= $activeKey ?>">
          <label style="font-size:.75rem;font-weight:600;color:var(--clr-muted);
                         text-transform:uppercase;display:block;margin-bottom:.25rem">
            Level Description
          </label>
          <div style="display:flex;gap:.5rem;align-items:flex-start">
            <textarea name="description" rows="2"
                      style="flex:1;padding:.35rem .5rem;border:1px solid var(--clr-border);
                             border-radius:.375rem;font-size:.82rem;resize:vertical"><?= htmlspecialchars($lv['description'] ?? '') ?></textarea>
            <button type="submit" class="btn btn-sm btn-secondary"
                    style="font-size:.75rem;flex-shrink:0">Save</button>
          </div>
        </form>

        <!-- Guidance sections -->
        <?php
        $guidanceRows = ConditionService::getGuidanceRows($activeKey, $lv['level_code']);
        $grouped = ['rn_action' => [], 'documentation' => [], 'assessment' => []];
        foreach ($guidanceRows as $gr) $grouped[$gr['guidance_type']][] = $gr;
        ?>

        <?php foreach (['rn_action','documentation','assessment'] as $gtype):
          if (empty($grouped[$gtype])) continue; ?>
        <div style="margin-bottom:.75rem">
          <div style="font-size:.75rem;font-weight:700;text-transform:uppercase;
                      color:var(--clr-muted);margin-bottom:.3rem">
            <?= $typeLabel[$gtype] ?>
          </div>
          <?php foreach ($grouped[$gtype] as $gi): ?>
          <form method="POST" class="guidance-item">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="update_guidance">
            <input type="hidden" name="id" value="<?= $gi['id'] ?>">
            <input type="hidden" name="condition_key" value="<?= $activeKey ?>">
            <span style="font-size:.78rem;color:var(--clr-muted);
                         flex-shrink:0;margin-top:.4rem;width:18px;text-align:right">
              <?= $gi['step_order'] ?>.
            </span>
            <input type="text" name="content" value="<?= htmlspecialchars($gi['content']) ?>"
                   style="flex:1;padding:.28rem .4rem;border:1px solid transparent;
                          border-radius:.3rem;font-size:.83rem;background:transparent"
                   onchange="this.closest('form').querySelector('.save-btn').style.display='inline-block'"
                   onfocus="this.style.border='1px solid var(--clr-border)'"
                   onblur="this.style.border='1px solid transparent'">
            <button type="submit" class="btn btn-sm btn-primary save-btn"
                    style="font-size:.72rem;display:none;flex-shrink:0">Save</button>
          </form>
          <?php endforeach; ?>
        </div>
        <?php endforeach; ?>

      </div>
    </div>
    <?php endforeach; ?>

  </div><!-- /.kb-main -->
</div><!-- /.kb-layout -->

<?php include __DIR__ . '/../../includes/layout_footer.php'; ?>
