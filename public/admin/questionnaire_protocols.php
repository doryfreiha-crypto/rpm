<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
requireRole('admin');
$admin = currentUser();

// ── POST handlers ─────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $data = [
            'cond_key'    => $_POST['cond_key']    ?? 'other',
            'name'        => trim($_POST['name']   ?? ''),
            'description' => trim($_POST['description'] ?? ''),
            'frequency'   => $_POST['frequency']   ?? 'daily',
            'status'      => 'draft',
        ];
        if (!$data['name']) {
            flash('error', 'Protocol name is required.');
        } else {
            $id = QuestionnaireService::createProtocol($data, (int)$admin['id']);
            flash('success', 'Protocol created. Now add your questions.');
            redirect('/public/admin/questionnaire_edit.php?id=' . $id);
        }
        redirect('/public/admin/questionnaire_protocols.php');
    }

    if ($action === 'clone') {
        $srcId = (int)$_POST['source_id'];
        $newId = QuestionnaireService::cloneProtocol($srcId, (int)$admin['id']);
        flash('success', 'Protocol cloned as draft. Edit it before assigning to patients.');
        redirect('/public/admin/questionnaire_edit.php?id=' . $newId);
    }

    if ($action === 'toggle_active') {
        $id = (int)$_POST['protocol_id'];
        $p  = QuestionnaireService::getProtocol($id);
        if ($p) {
            DB::execute(
                'UPDATE questionnaire_protocols SET is_active=? WHERE id=?',
                [(int)(!$p['is_active']), $id]
            );
            auditLog('toggle_protocol_active', 'questionnaire_protocols', $id);
            flash('success', 'Protocol ' . ($p['is_active'] ? 'deactivated' : 'activated') . '.');
        }
        redirect('/public/admin/questionnaire_protocols.php');
    }
}

$protocols  = QuestionnaireService::allProtocols();
$conditions = QuestionnaireService::conditionOptions();

$pageTitle  = 'Questionnaire Protocols';
$activePage = 'questionnaires';
include __DIR__ . '/../../includes/layout_header.php';
?>

<style>
.proto-card {
  background:var(--clr-surface);
  border:1px solid var(--clr-border);
  border-radius:var(--radius);
  padding:1.1rem 1.25rem;
  display:flex;align-items:flex-start;justify-content:space-between;gap:1rem;flex-wrap:wrap;
}
.proto-card:hover { border-color:var(--clr-primary); box-shadow:0 0 0 3px rgba(14,165,233,.07) }
.proto-card .proto-title { font-size:.95rem;font-weight:700;margin-bottom:.2rem }
.proto-card .proto-meta  { font-size:.78rem;color:var(--clr-muted);display:flex;gap:.75rem;flex-wrap:wrap }
.badge-freq { display:inline-flex;align-items:center;padding:.1rem .45rem;border-radius:9999px;
              font-size:.68rem;font-weight:700;text-transform:uppercase;letter-spacing:.04em;
              background:#f1f5f9;color:#475569 }
.badge-draft     { background:#fef3c7;color:#92400e }
.badge-published { background:#d1fae5;color:#065f46 }
.badge-inactive  { background:#f1f5f9;color:#9ca3af }
</style>

<div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;
            gap:.75rem;margin-bottom:1.5rem">
  <div>
    <h2 style="margin:0;font-size:1.1rem;font-weight:700">📋 Questionnaire Protocols</h2>
    <p class="text-muted" style="margin:.3rem 0 0;font-size:.85rem">
      Define and manage condition-specific questionnaires for remote patient monitoring.
    </p>
  </div>
  <button class="btn btn-primary btn-sm"
          onclick="document.getElementById('create-panel').style.display='block';this.style.display='none'">
    + New Protocol
  </button>
</div>

<!-- ── Create form ── -->
<div id="create-panel" style="display:none;margin-bottom:1.5rem;max-width:640px">
  <div class="card">
    <div class="card-title">Create New Protocol</div>
    <form method="POST">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="create">
      <div class="form-grid">
        <label>Protocol Name <span style="color:#dc2626">*</span>
          <input type="text" name="name" required maxlength="120"
                 placeholder="e.g. CHF Daily Monitoring">
        </label>
        <label>Condition
          <select name="cond_key">
            <?php foreach ($conditions as $k => $lbl): ?>
              <option value="<?= $k ?>"><?= $lbl ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>Frequency
          <select name="frequency">
            <option value="daily">Daily</option>
            <option value="weekly">Weekly</option>
            <option value="biweekly">Bi-weekly</option>
            <option value="monthly">Monthly</option>
          </select>
        </label>
        <label style="grid-column:span 2">Description
          <textarea name="description" rows="2"
                    placeholder="Brief description of this protocol's purpose…"></textarea>
        </label>
      </div>
      <div style="display:flex;gap:.5rem;margin-top:.75rem">
        <button type="submit" class="btn btn-primary btn-sm">Create &amp; Start Editing</button>
        <button type="button" class="btn btn-secondary btn-sm"
                onclick="this.closest('#create-panel').style.display='none';
                         document.querySelector('[onclick*=create-panel]').style.display=''">
          Cancel
        </button>
      </div>
    </form>
  </div>
</div>

<?php if (empty($protocols)): ?>
  <div class="alert alert-info">No protocols yet. Create one above.</div>
<?php else: ?>

<?php
// Group by condition
$byCondition = [];
foreach ($protocols as $p) {
    $byCondition[$p['cond_key']][] = $p;
}
?>

<?php foreach ($byCondition as $condKey => $protos): ?>
<div style="margin-bottom:1.75rem">
  <div style="font-size:.72rem;font-weight:800;text-transform:uppercase;letter-spacing:.06em;
              color:var(--clr-muted);margin-bottom:.6rem;padding-left:.1rem">
    <?= e($conditions[$condKey] ?? ucfirst($condKey)) ?>
  </div>
  <div style="display:flex;flex-direction:column;gap:.5rem">
  <?php foreach ($protos as $p): ?>
  <div class="proto-card" style="<?= !$p['is_active'] ? 'opacity:.6' : '' ?>">
    <div style="flex:1;min-width:220px">
      <div class="proto-title"><?= e($p['name']) ?></div>
      <div class="proto-meta">
        <span class="badge-freq"><?= ucfirst($p['frequency']) ?></span>
        <span class="badge-freq <?= $p['status'] === 'published' ? 'badge-published' : 'badge-draft' ?>">
          <?= ucfirst($p['status']) ?>
        </span>
        <?php if (!$p['is_active']): ?>
          <span class="badge-freq badge-inactive">Inactive</span>
        <?php endif; ?>
        <span>📝 <?= $p['question_count'] ?> question<?= $p['question_count']!=1?'s':'' ?></span>
        <span>👥 <?= $p['assignment_count'] ?> patient<?= $p['assignment_count']!=1?'s':'' ?></span>
      </div>
      <?php if ($p['description']): ?>
        <div style="font-size:.78rem;color:var(--clr-muted);margin-top:.3rem;
                    max-width:520px;line-height:1.4">
          <?= e($p['description']) ?>
        </div>
      <?php endif; ?>
    </div>

    <div style="display:flex;gap:.3rem;flex-wrap:wrap;align-items:flex-start">
      <a href="<?= APP_PATH ?>/public/admin/questionnaire_edit.php?id=<?= $p['id'] ?>"
         class="btn btn-sm btn-primary">✏️ Edit</a>

      <form method="POST" style="margin:0">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="clone">
        <input type="hidden" name="source_id" value="<?= $p['id'] ?>">
        <button class="btn btn-sm btn-secondary" title="Clone as new draft">
          📋 Clone
        </button>
      </form>

      <form method="POST" style="margin:0"
            onsubmit="return confirm('<?= $p['is_active']
              ? 'Deactivate this protocol? Existing patient assignments will stop sending questionnaires.'
              : 'Re-activate this protocol?' ?>')">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="toggle_active">
        <input type="hidden" name="protocol_id" value="<?= $p['id'] ?>">
        <button class="btn btn-sm <?= $p['is_active'] ? 'btn-danger' : 'btn-secondary' ?>">
          <?= $p['is_active'] ? '⏸ Deactivate' : '▶ Activate' ?>
        </button>
      </form>
    </div>
  </div>
  <?php endforeach; ?>
  </div>
</div>
<?php endforeach; ?>

<?php endif; ?>

<?php include __DIR__ . '/../../includes/layout_footer.php'; ?>
