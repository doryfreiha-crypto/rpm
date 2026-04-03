<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
requireRole('admin');
$admin = currentUser();

// ── Questionnaire protocols for the questionnaire step option ─────────────
$questProtocols = DB::query(
    "SELECT id, name, cond_key FROM questionnaire_protocols WHERE is_active=1 AND status='published' ORDER BY name"
);

// ── POST actions ──────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create_protocol') {
        $conds = array_intersect(
            (array)($_POST['conditions'] ?? []),
            array_keys(CareProtocolService::CONDITIONS)
        );
        $id = CareProtocolService::createTemplate([
            'name'          => trim($_POST['name'] ?? ''),
            'description'   => trim($_POST['description'] ?? ''),
            'conditions'    => $conds,
            'duration_days' => $_POST['duration_days'] ?? null,
        ], (int)$admin['id']);
        flash('success', 'Protocol created. Now add steps below.');
        redirect('/public/admin/protocols.php?id=' . $id);

    } elseif ($action === 'update_protocol') {
        $conds = array_intersect(
            (array)($_POST['conditions'] ?? []),
            array_keys(CareProtocolService::CONDITIONS)
        );
        CareProtocolService::updateTemplate((int)$_POST['protocol_id'], [
            'name'          => trim($_POST['name'] ?? ''),
            'description'   => trim($_POST['description'] ?? ''),
            'conditions'    => $conds,
            'duration_days' => $_POST['duration_days'] ?? null,
            'is_active'     => isset($_POST['is_active']),
        ]);
        flash('success', 'Protocol updated.');
        redirect('/public/admin/protocols.php?id=' . $_POST['protocol_id']);

    } elseif ($action === 'toggle_protocol') {
        CareProtocolService::toggleTemplate((int)$_POST['protocol_id']);
        redirect('/public/admin/protocols.php');

    } elseif ($action === 'delete_protocol') {
        if (!CareProtocolService::deleteTemplate((int)$_POST['protocol_id'])) {
            flash('error', 'Cannot delete a protocol with active enrollments.');
        } else {
            flash('success', 'Protocol deleted.');
        }
        redirect('/public/admin/protocols.php');

    } elseif ($action === 'add_step') {
        $channels = array_intersect(
            (array)($_POST['notif_channels'] ?? ['message']),
            ['message', 'email', 'sms']
        );
        CareProtocolService::addStep((int)$_POST['protocol_id'], array_merge($_POST, ['notif_channels' => $channels]));
        flash('success', 'Step added.');
        redirect('/public/admin/protocols.php?id=' . $_POST['protocol_id']);

    } elseif ($action === 'update_step') {
        $channels = array_intersect(
            (array)($_POST['notif_channels'] ?? ['message']),
            ['message', 'email', 'sms']
        );
        CareProtocolService::updateStep((int)$_POST['step_id'], array_merge($_POST, ['notif_channels' => $channels]));
        flash('success', 'Step updated.');
        redirect('/public/admin/protocols.php?id=' . $_POST['protocol_id']);

    } elseif ($action === 'delete_step') {
        CareProtocolService::deleteStep((int)$_POST['step_id']);
        redirect('/public/admin/protocols.php?id=' . $_POST['protocol_id']);
    }
}

// ── View ──────────────────────────────────────────────────────────────────
$editId    = (int)($_GET['id'] ?? 0);
$editing   = $editId ? CareProtocolService::getTemplate($editId) : null;
$editSteps = $editing ? CareProtocolService::getSteps($editId) : [];
$protocols = CareProtocolService::listTemplates();

$pageTitle  = 'Care Protocols';
$activePage = 'care_protocols';
include __DIR__ . '/../../includes/layout_header.php';
?>

<style>
.step-card {
  background:var(--clr-surface);border:1px solid var(--clr-border);
  border-radius:var(--radius);padding:.75rem 1rem;margin-bottom:.5rem;
  display:flex;align-items:flex-start;gap:.75rem;
}
.step-day-badge {
  background:#dbeafe;color:#2563eb;border-radius:.375rem;
  padding:.2rem .6rem;font-size:.78rem;font-weight:700;
  white-space:nowrap;flex-shrink:0;margin-top:.1rem;
}
.step-type-badge {
  border-radius:9999px;padding:.1rem .55rem;font-size:.7rem;font-weight:700;color:#fff;
}
.proto-card {
  background:var(--clr-surface);border:1px solid var(--clr-border);
  border-radius:var(--radius);padding:1rem 1.25rem;margin-bottom:.625rem;
  display:flex;align-items:flex-start;gap:1rem;
}
.add-step-panel {
  display:none;background:#f0f9ff;border:1px solid #bae6fd;
  border-radius:var(--radius);padding:1.25rem;margin-top:1rem;
}
.add-step-panel.open { display:block }
.edit-step-panel {
  display:none;background:#fffbeb;border:1px solid #fcd34d;
  border-radius:0 0 var(--radius) var(--radius);
  padding:1.25rem;margin-top:-2px;
}
/* Step type conditional fields */
.step-fields { display:none }
.step-fields.show { display:contents }
.timeline-bar {
  position:relative;height:6px;background:#e2e8f0;border-radius:3px;
  margin:.75rem 0 1.5rem;
}
.timeline-tick {
  position:absolute;top:50%;transform:translateY(-50%);
  width:10px;height:10px;border-radius:50%;margin-left:-5px;
}
</style>

<!-- ── Header ────────────────────────────────────────────────────────────── -->
<div style="display:flex;align-items:center;justify-content:space-between;
            flex-wrap:wrap;gap:.75rem;margin-bottom:1.5rem">
  <div>
    <h2 style="font-size:1.15rem;font-weight:700;margin:0">🗂 Care Protocols</h2>
    <p class="text-muted" style="font-size:.82rem;margin:.15rem 0 0">
      <?= count($protocols) ?> protocol<?= count($protocols) !== 1 ? 's' : '' ?> defined
    </p>
  </div>
  <?php if (!$editing): ?>
  <button class="btn btn-primary" onclick="toggleCreateForm()">+ New Protocol</button>
  <?php else: ?>
  <a href="<?= APP_PATH ?>/public/admin/protocols.php" class="btn btn-secondary">← All Protocols</a>
  <?php endif; ?>
</div>

<?php if (!$editing): ?>
<!-- ══════════════════════════════════════════════════════════════════════ -->
<!-- CREATE FORM (hidden by default) -->
<!-- ══════════════════════════════════════════════════════════════════════ -->
<div id="create-form" style="display:none;background:#f0fdf4;border:1px solid #86efac;
     border-radius:var(--radius);padding:1.5rem;margin-bottom:1.5rem">
  <div style="font-weight:700;margin-bottom:1rem">📋 New Protocol</div>
  <form method="POST">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="create_protocol">
    <div class="form-grid">
      <label style="grid-column:span 2">
        <span>Name <span style="color:var(--clr-danger)">*</span></span>
        <input type="text" name="name" required maxlength="255"
               placeholder="e.g. CHF Remote Monitoring — 90 days">
      </label>
      <label>
        Duration (days)
        <input type="number" name="duration_days" min="1" max="730"
               placeholder="Leave blank for open-ended">
      </label>
      <label>
        Description
        <textarea name="description" rows="2"
                  placeholder="Brief description of this protocol…"></textarea>
      </label>
    </div>
    <div style="margin-top:.75rem">
      <div style="font-size:.8rem;font-weight:700;text-transform:uppercase;
                  letter-spacing:.04em;color:var(--clr-muted);margin-bottom:.5rem">
        Applicable Conditions
      </div>
      <div style="display:flex;flex-wrap:wrap;gap:.5rem">
        <?php foreach (CareProtocolService::CONDITIONS as $key => $cond): ?>
          <label style="display:flex;align-items:center;gap:.35rem;cursor:pointer;
                         background:#fff;border:1px solid var(--clr-border);border-radius:.5rem;
                         padding:.3rem .75rem;font-size:.83rem;font-weight:500">
            <input type="checkbox" name="conditions[]" value="<?= $key ?>">
            <?= $cond['icon'] ?> <?= $cond['label'] ?>
          </label>
        <?php endforeach; ?>
      </div>
    </div>
    <div style="display:flex;gap:.5rem;justify-content:flex-end;margin-top:1rem">
      <button type="button" class="btn btn-secondary" onclick="toggleCreateForm()">Cancel</button>
      <button type="submit" class="btn btn-primary">Create Protocol</button>
    </div>
  </form>
</div>

<!-- ══════════════════════════════════════════════════════════════════════ -->
<!-- PROTOCOL LIST -->
<!-- ══════════════════════════════════════════════════════════════════════ -->
<?php if (empty($protocols)): ?>
  <div class="card" style="text-align:center;padding:3rem;color:var(--clr-muted)">
    <div style="font-size:2.5rem;margin-bottom:.75rem">🗂</div>
    <div style="font-weight:600">No protocols yet</div>
    <div style="font-size:.85rem;margin-top:.25rem">Click "New Protocol" to create your first care pathway.</div>
  </div>
<?php else: ?>
  <?php foreach ($protocols as $p): ?>
  <div class="proto-card <?= !$p['is_active'] ? 'opacity-60' : '' ?>">
    <div style="flex:1;min-width:0">
      <div style="font-weight:700;font-size:.95rem;margin-bottom:.25rem">
        <?= e($p['name']) ?>
        <?php if (!$p['is_active']): ?>
          <span style="font-size:.7rem;background:#f1f5f9;color:#94a3b8;
                       padding:.1rem .45rem;border-radius:9999px;font-weight:600">Inactive</span>
        <?php endif; ?>
      </div>
      <div style="font-size:.8rem;color:var(--clr-muted);display:flex;flex-wrap:wrap;gap:.6rem;margin-bottom:.3rem">
        <span><?= $p['step_count'] ?> step<?= $p['step_count'] !== '1' ? 's' : '' ?></span>
        <?php if ($p['duration_days']): ?>
          <span>📅 <?= $p['duration_days'] ?> days</span>
        <?php endif; ?>
        <span>👥 <?= $p['active_enrollments'] ?> active enrollment<?= $p['active_enrollments'] !== '1' ? 's' : '' ?></span>
        <?php if ($p['conditions']): ?>
          <span><?= e(CareProtocolService::conditionLabels($p['conditions'])) ?></span>
        <?php endif; ?>
      </div>
      <?php if ($p['description']): ?>
        <div style="font-size:.82rem;color:var(--clr-text)"><?= e($p['description']) ?></div>
      <?php endif; ?>
    </div>
    <div style="display:flex;flex-direction:column;gap:.35rem;flex-shrink:0">
      <a href="?id=<?= $p['id'] ?>" class="btn btn-sm btn-primary">✏️ Edit Steps</a>
      <form method="POST" style="display:inline">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="toggle_protocol">
        <input type="hidden" name="protocol_id" value="<?= $p['id'] ?>">
        <button class="btn btn-sm btn-secondary" style="width:100%">
          <?= $p['is_active'] ? 'Deactivate' : 'Activate' ?>
        </button>
      </form>
      <?php if ($p['active_enrollments'] == 0): ?>
      <form method="POST" style="display:inline"
            onsubmit="return confirm('Delete protocol and all its steps?')">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="delete_protocol">
        <input type="hidden" name="protocol_id" value="<?= $p['id'] ?>">
        <button class="btn btn-sm btn-secondary" style="color:#dc2626;border-color:#fca5a5;width:100%">
          Delete
        </button>
      </form>
      <?php endif; ?>
    </div>
  </div>
  <?php endforeach; ?>
<?php endif; ?>


<?php else: ?>
<!-- ══════════════════════════════════════════════════════════════════════ -->
<!-- STEP EDITOR (when editing a protocol) -->
<!-- ══════════════════════════════════════════════════════════════════════ -->

<!-- Protocol metadata edit -->
<div class="card" style="margin-bottom:1.5rem">
  <div class="card-title" style="cursor:pointer" onclick="toggleEl('meta-form')">
    ✏️ Protocol Settings <span style="font-size:.75rem;color:var(--clr-muted)">(click to edit)</span>
  </div>
  <div id="meta-form" style="display:none;padding-top:.75rem">
    <form method="POST">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="update_protocol">
      <input type="hidden" name="protocol_id" value="<?= $editing['id'] ?>">
      <div class="form-grid">
        <label style="grid-column:span 2">
          <span>Name <span style="color:var(--clr-danger)">*</span></span>
          <input type="text" name="name" required value="<?= e($editing['name']) ?>">
        </label>
        <label>
          Duration (days)
          <input type="number" name="duration_days" min="1" max="730"
                 value="<?= $editing['duration_days'] ?? '' ?>"
                 placeholder="Blank = open-ended">
        </label>
        <label>
          Description
          <textarea name="description" rows="2"><?= e($editing['description'] ?? '') ?></textarea>
        </label>
      </div>
      <div style="margin-top:.75rem">
        <div style="font-size:.8rem;font-weight:700;text-transform:uppercase;
                    letter-spacing:.04em;color:var(--clr-muted);margin-bottom:.5rem">
          Applicable Conditions
        </div>
        <div style="display:flex;flex-wrap:wrap;gap:.5rem">
          <?php
          $activeConds = array_filter(explode(',', $editing['conditions'] ?? ''));
          foreach (CareProtocolService::CONDITIONS as $key => $cond): ?>
            <label style="display:flex;align-items:center;gap:.35rem;cursor:pointer;
                           background:#fff;border:1px solid var(--clr-border);border-radius:.5rem;
                           padding:.3rem .75rem;font-size:.83rem;font-weight:500">
              <input type="checkbox" name="conditions[]" value="<?= $key ?>"
                     <?= in_array($key, $activeConds) ? 'checked' : '' ?>>
              <?= $cond['icon'] ?> <?= $cond['label'] ?>
            </label>
          <?php endforeach; ?>
        </div>
      </div>
      <label style="display:flex;align-items:center;gap:.5rem;margin-top:.75rem;
                    font-size:.85rem;font-weight:600;cursor:pointer">
        <input type="checkbox" name="is_active" <?= $editing['is_active'] ? 'checked' : '' ?>>
        Protocol is active (visible to practitioners for enrollment)
      </label>
      <div style="display:flex;gap:.5rem;justify-content:flex-end;margin-top:1rem">
        <button type="submit" class="btn btn-primary">Save Settings</button>
      </div>
    </form>
  </div>
</div>

<!-- Step list + timeline preview -->
<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:.75rem">
  <div style="font-weight:700;font-size:.95rem">
    📋 Protocol Steps
    <span style="font-size:.78rem;background:#dbeafe;color:#2563eb;
                 padding:.1rem .45rem;border-radius:9999px;margin-left:.35rem">
      <?= count($editSteps) ?>
    </span>
  </div>
  <button class="btn btn-primary btn-sm" onclick="toggleEl('add-step-panel')">+ Add Step</button>
</div>

<?php if (empty($editSteps)): ?>
  <div class="card" style="text-align:center;padding:2rem;color:var(--clr-muted)">
    <div style="font-size:2rem;margin-bottom:.5rem">⬇️</div>
    <div style="font-size:.9rem">No steps yet. Click "Add Step" to build your protocol.</div>
  </div>
<?php else: ?>
  <!-- Timeline visual -->
  <?php if ($editing['duration_days']): ?>
  <div class="timeline-bar">
    <?php foreach ($editSteps as $step):
      $pct = min(100, round($step['trigger_day'] / $editing['duration_days'] * 100));
      $color = match($step['step_type']) {
        'task'          => '#2563eb',
        'notification'  => '#d97706',
        'visit'         => '#059669',
        'questionnaire' => '#7c3aed',
        default         => '#6b7280',
      };
    ?>
      <div class="timeline-tick" style="left:<?= $pct ?>%;background:<?= $color ?>"
           title="Day <?= $step['trigger_day'] ?>: <?= e($step['title']) ?>"></div>
    <?php endforeach; ?>
  </div>
  <div style="display:flex;gap:1rem;flex-wrap:wrap;font-size:.75rem;color:var(--clr-muted);margin-bottom:.75rem">
    <?php foreach (CareProtocolService::STEP_TYPES as $t => $info): ?>
      <span>
        <span style="display:inline-block;width:10px;height:10px;border-radius:50%;
               background:<?= match($t){ 'task'=>'#2563eb','notification'=>'#d97706','visit'=>'#059669','questionnaire'=>'#7c3aed',default=>'#999' } ?>"></span>
        <?= $info['label'] ?>
      </span>
    <?php endforeach; ?>
    <span style="margin-left:auto">Total: <?= $editing['duration_days'] ?> days</span>
  </div>
  <?php endif; ?>

  <!-- Step cards -->
  <?php foreach ($editSteps as $step):
    $sid       = (int)$step['id'];
    $typeColor = match($step['step_type']) {
      'task'          => '#2563eb',
      'notification'  => '#d97706',
      'visit'         => '#059669',
      'questionnaire' => '#7c3aed',
      default         => '#6b7280',
    };
    $stepChannels = json_decode($step['notif_channels'] ?? '["message"]', true) ?? ['message'];
  ?>
  <div class="step-card" style="border-radius:var(--radius) var(--radius) 0 0;margin-bottom:0">
    <div class="step-day-badge">Day <?= $step['trigger_day'] ?></div>
    <div style="flex:1;min-width:0">
      <div style="display:flex;align-items:center;gap:.4rem;flex-wrap:wrap;margin-bottom:.2rem">
        <span class="step-type-badge" style="background:<?= $typeColor ?>">
          <?= CareProtocolService::stepTypeIcon($step['step_type']) ?>
          <?= CareProtocolService::STEP_TYPES[$step['step_type']]['label'] ?>
        </span>
        <?php if ($step['recurrence'] !== 'none'): ?>
          <span style="font-size:.7rem;background:#f3e8ff;color:#7c3aed;
                       padding:.1rem .45rem;border-radius:9999px;font-weight:600">
            🔁 <?= CareProtocolService::recurrenceLabel($step) ?>
            <?= $step['recurrence_end_day'] ? '→ day ' . $step['recurrence_end_day'] : '' ?>
          </span>
        <?php endif; ?>
        <?php if ($step['step_type'] === 'task'): ?>
          <span style="font-size:.7rem;color:var(--clr-muted)">
            → <?= ucfirst($step['task_assign_to'] ?? 'patient') ?>
            · <?= TaskService::priorityLabel($step['task_priority'] ?? 'normal') ?>
          </span>
        <?php elseif ($step['step_type'] === 'notification'): ?>
          <span style="font-size:.7rem;color:var(--clr-muted)">
            <?= NotificationScheduleService::channelIcons($stepChannels) ?>
          </span>
        <?php elseif ($step['step_type'] === 'visit'): ?>
          <span style="font-size:.7rem;color:var(--clr-muted)">
            <?= ucfirst($step['visit_type'] ?? 'in_person') ?> · <?= $step['visit_duration_min'] ?> min
          </span>
        <?php endif; ?>
      </div>
      <div style="font-weight:600;font-size:.88rem"><?= e($step['title']) ?></div>
      <?php if ($step['content']): ?>
        <div style="font-size:.78rem;color:var(--clr-muted);margin-top:.15rem">
          <?= e(mb_strimwidth($step['content'], 0, 120, '…')) ?>
        </div>
      <?php endif; ?>
    </div>
    <div style="display:flex;gap:.3rem;flex-shrink:0">
      <button type="button" class="btn btn-sm btn-secondary"
              onclick="toggleEl('edit-panel-<?= $sid ?>')" title="Edit step">✏️</button>
      <form method="POST" style="margin:0" onsubmit="return confirm('Delete this step?')">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="delete_step">
        <input type="hidden" name="step_id" value="<?= $sid ?>">
        <input type="hidden" name="protocol_id" value="<?= $editing['id'] ?>">
        <button class="btn btn-sm btn-secondary" style="color:#dc2626;border-color:#fca5a5">✕</button>
      </form>
    </div>
  </div>

  <!-- Inline edit panel for step <?= $sid ?> -->
  <div class="edit-step-panel" id="edit-panel-<?= $sid ?>" style="margin-bottom:.5rem">
    <div style="font-size:.8rem;font-weight:700;margin-bottom:.75rem;color:#92400e">
      ✏️ Edit Step
    </div>
    <form method="POST">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="update_step">
      <input type="hidden" name="step_id" value="<?= $sid ?>">
      <input type="hidden" name="protocol_id" value="<?= $editing['id'] ?>">

      <div class="form-grid">
        <label>
          <span>Step Type <span style="color:var(--clr-danger)">*</span></span>
          <select name="step_type" required onchange="switchEditType_<?= $sid ?>(this.value)">
            <?php foreach (CareProtocolService::STEP_TYPES as $t => $info): ?>
              <option value="<?= $t ?>" <?= $step['step_type']===$t?'selected':'' ?>>
                <?= $info['icon'] ?> <?= $info['label'] ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <label>
          <span>Title <span style="color:var(--clr-danger)">*</span></span>
          <input type="text" name="title" required maxlength="255"
                 value="<?= e($step['title']) ?>">
        </label>

        <label>
          <span>On day <span style="color:var(--clr-danger)">*</span></span>
          <input type="number" name="trigger_day" min="0" max="730" required
                 value="<?= (int)$step['trigger_day'] ?>">
        </label>

        <label>
          Repeat
          <select name="recurrence" onchange="toggleRecurrenceEdit_<?= $sid ?>(this.value)">
            <option value="none"    <?= $step['recurrence']==='none'?   'selected':'' ?>>One-time</option>
            <option value="daily"   <?= $step['recurrence']==='daily'?  'selected':'' ?>>Daily</option>
            <option value="weekly"  <?= $step['recurrence']==='weekly'? 'selected':'' ?>>Weekly</option>
            <option value="monthly" <?= $step['recurrence']==='monthly'?'selected':'' ?>>Monthly</option>
          </select>
        </label>

        <div id="recurrence-extra-edit-<?= $sid ?>"
             style="<?= $step['recurrence']!=='none'?'':'display:none' ?>;grid-column:span 2">
          <div class="form-grid">
            <label>
              Every
              <input type="number" name="recurrence_interval" min="1" max="365"
                     value="<?= (int)($step['recurrence_interval'] ?? 1) ?>">
            </label>
            <label>
              Stop on day
              <input type="number" name="recurrence_end_day" min="1" max="730"
                     placeholder="Blank = protocol end"
                     value="<?= $step['recurrence_end_day'] ?? '' ?>">
            </label>
          </div>
        </div>

        <label style="grid-column:span 2">
          Content / Message
          <textarea name="content" rows="2"><?= e($step['content'] ?? '') ?></textarea>
        </label>
      </div>

      <!-- Task fields -->
      <div class="step-fields <?= $step['step_type']==='task'?'show':'' ?>"
           id="edit-fields-<?= $sid ?>-task">
        <div class="form-grid" style="margin-top:.75rem">
          <label>
            Assign to
            <select name="task_assign_to">
              <?php foreach (['patient'=>'Patient','doctor'=>'Doctor','nurse'=>'Nurse','ma'=>'Medical Assistant'] as $v=>$l): ?>
                <option value="<?= $v ?>" <?= ($step['task_assign_to']??'patient')===$v?'selected':'' ?>><?= $l ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>
            Category
            <select name="task_category">
              <?php foreach (TaskService::CATEGORIES as $k => $cat): ?>
                <option value="<?= $k ?>" <?= ($step['task_category']??'general')===$k?'selected':'' ?>>
                  <?= $cat['icon'] ?> <?= $cat['label'] ?>
                </option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>
            Priority
            <select name="task_priority">
              <?php foreach (['low'=>'⚪ Low','normal'=>'🔵 Normal','high'=>'🟠 High','urgent'=>'🔴 Urgent'] as $v=>$l): ?>
                <option value="<?= $v ?>" <?= ($step['task_priority']??'normal')===$v?'selected':'' ?>><?= $l ?></option>
              <?php endforeach; ?>
            </select>
          </label>
        </div>
      </div>

      <!-- Notification fields -->
      <div class="step-fields <?= $step['step_type']==='notification'?'show':'' ?>"
           id="edit-fields-<?= $sid ?>-notification">
        <div style="margin-top:.75rem">
          <div style="font-size:.8rem;font-weight:700;text-transform:uppercase;
                      letter-spacing:.04em;color:var(--clr-muted);margin-bottom:.4rem">
            Delivery channels
          </div>
          <div style="display:flex;gap:1rem;flex-wrap:wrap">
            <label style="display:flex;align-items:center;gap:.4rem;font-size:.83rem;font-weight:600;cursor:pointer">
              <input type="checkbox" name="notif_channels[]" value="message"
                     <?= in_array('message',$stepChannels)?'checked':'' ?>>💬 In-App
            </label>
            <label style="display:flex;align-items:center;gap:.4rem;font-size:.83rem;font-weight:600;cursor:pointer">
              <input type="checkbox" name="notif_channels[]" value="email"
                     <?= in_array('email',$stepChannels)?'checked':'' ?>>📧 Email
            </label>
            <label style="display:flex;align-items:center;gap:.4rem;font-size:.83rem;font-weight:600;cursor:pointer">
              <input type="checkbox" name="notif_channels[]" value="sms"
                     <?= in_array('sms',$stepChannels)?'checked':'' ?>>📱 SMS
            </label>
          </div>
        </div>
      </div>

      <!-- Visit fields -->
      <div class="step-fields <?= $step['step_type']==='visit'?'show':'' ?>"
           id="edit-fields-<?= $sid ?>-visit">
        <div class="form-grid" style="margin-top:.75rem">
          <label>
            Visit type
            <select name="visit_type">
              <?php foreach (['in_person'=>'🏥 In-person','video'=>'📹 Video','phone'=>'📞 Phone'] as $v=>$l): ?>
                <option value="<?= $v ?>" <?= ($step['visit_type']??'in_person')===$v?'selected':'' ?>><?= $l ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>
            Duration (min)
            <select name="visit_duration_min">
              <?php foreach ([15,30,45,60] as $m): ?>
                <option value="<?= $m ?>" <?= (int)($step['visit_duration_min']??30)===$m?'selected':'' ?>>
                  <?= $m ?> min
                </option>
              <?php endforeach; ?>
            </select>
          </label>
        </div>
      </div>

      <!-- Questionnaire fields -->
      <div class="step-fields <?= $step['step_type']==='questionnaire'?'show':'' ?>"
           id="edit-fields-<?= $sid ?>-questionnaire">
        <div style="margin-top:.75rem">
          <label>
            Questionnaire Protocol
            <select name="questionnaire_id">
              <option value="">— Select questionnaire —</option>
              <?php foreach ($questProtocols as $qp): ?>
                <option value="<?= $qp['id'] ?>"
                        <?= (int)($step['questionnaire_id']??0)===(int)$qp['id']?'selected':'' ?>>
                  <?= e($qp['name']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </label>
        </div>
      </div>

      <div style="display:flex;gap:.5rem;justify-content:flex-end;margin-top:1rem">
        <button type="button" class="btn btn-secondary btn-sm"
                onclick="toggleEl('edit-panel-<?= $sid ?>')">Cancel</button>
        <button type="submit" class="btn btn-primary btn-sm">💾 Save Step</button>
      </div>
    </form>

    <script>
    function switchEditType_<?= $sid ?>(type) {
      ['task','notification','visit','questionnaire'].forEach(function(t) {
        var el = document.getElementById('edit-fields-<?= $sid ?>-' + t);
        if (el) el.classList.toggle('show', t === type);
      });
    }
    function toggleRecurrenceEdit_<?= $sid ?>(val) {
      var el = document.getElementById('recurrence-extra-edit-<?= $sid ?>');
      if (el) el.style.display = val === 'none' ? 'none' : 'block';
    }
    </script>
  </div>
  <?php endforeach; ?>
<?php endif; ?>

<!-- ── Add Step Panel ──────────────────────────────────────────────────── -->
<div class="add-step-panel" id="add-step-panel">
  <div style="font-weight:700;font-size:.9rem;margin-bottom:1rem">➕ Add Protocol Step</div>
  <form method="POST" id="add-step-form">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="add_step">
    <input type="hidden" name="protocol_id" value="<?= $editing['id'] ?>">

    <div class="form-grid">
      <label>
        <span>Step Type <span style="color:var(--clr-danger)">*</span></span>
        <select name="step_type" required onchange="switchStepType(this.value)">
          <option value="">— Choose type —</option>
          <?php foreach (CareProtocolService::STEP_TYPES as $t => $info): ?>
            <option value="<?= $t ?>"><?= $info['icon'] ?> <?= $info['label'] ?></option>
          <?php endforeach; ?>
        </select>
      </label>

      <label>
        <span>Title <span style="color:var(--clr-danger)">*</span></span>
        <input type="text" name="title" required maxlength="255"
               placeholder="e.g. Daily weight check reminder">
      </label>

      <label>
        <span>On day <span style="color:var(--clr-danger)">*</span></span>
        <input type="number" name="trigger_day" value="0" min="0" max="730" required>
      </label>

      <label>
        Repeat
        <select name="recurrence" onchange="toggleRecurrenceFields(this.value)">
          <option value="none">One-time</option>
          <option value="daily">Daily</option>
          <option value="weekly">Weekly</option>
          <option value="monthly">Monthly</option>
        </select>
      </label>

      <div id="recurrence-extra" style="display:none;grid-column:span 2">
        <div class="form-grid">
          <label>
            Every
            <input type="number" name="recurrence_interval" value="1" min="1" max="365">
          </label>
          <label>
            Stop on day
            <input type="number" name="recurrence_end_day" min="1" max="730"
                   placeholder="Blank = protocol end">
          </label>
        </div>
      </div>

      <label style="grid-column:span 2">
        Content / Message
        <textarea name="content" rows="2"
                  placeholder="Body of notification, description of task, or notes for the visit…"></textarea>
      </label>
    </div>

    <!-- ── Task fields ──────────────────────────────────────────────── -->
    <div class="step-fields" id="fields-task">
      <div class="form-grid" style="margin-top:.75rem">
        <label>
          Assign to
          <select name="task_assign_to">
            <option value="patient">Patient</option>
            <option value="doctor">Doctor</option>
            <option value="nurse">Nurse</option>
            <option value="ma">Medical Assistant</option>
          </select>
        </label>
        <label>
          Category
          <select name="task_category">
            <?php foreach (TaskService::CATEGORIES as $k => $cat): ?>
              <option value="<?= $k ?>"><?= $cat['icon'] ?> <?= $cat['label'] ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>
          Priority
          <select name="task_priority">
            <option value="low">⚪ Low</option>
            <option value="normal" selected>🔵 Normal</option>
            <option value="high">🟠 High</option>
            <option value="urgent">🔴 Urgent</option>
          </select>
        </label>
      </div>
    </div>

    <!-- ── Notification fields ───────────────────────────────────────── -->
    <div class="step-fields" id="fields-notification">
      <div style="margin-top:.75rem">
        <div style="font-size:.8rem;font-weight:700;text-transform:uppercase;
                    letter-spacing:.04em;color:var(--clr-muted);margin-bottom:.4rem">
          Delivery channels
        </div>
        <div style="display:flex;gap:1rem;flex-wrap:wrap">
          <label style="display:flex;align-items:center;gap:.4rem;font-size:.83rem;
                        font-weight:600;cursor:pointer">
            <input type="checkbox" name="notif_channels[]" value="message" checked>💬 In-App
          </label>
          <label style="display:flex;align-items:center;gap:.4rem;font-size:.83rem;
                        font-weight:600;cursor:pointer">
            <input type="checkbox" name="notif_channels[]" value="email" checked>📧 Email
          </label>
          <label style="display:flex;align-items:center;gap:.4rem;font-size:.83rem;
                        font-weight:600;cursor:pointer">
            <input type="checkbox" name="notif_channels[]" value="sms">📱 SMS
          </label>
        </div>
      </div>
    </div>

    <!-- ── Visit fields ──────────────────────────────────────────────── -->
    <div class="step-fields" id="fields-visit">
      <div class="form-grid" style="margin-top:.75rem">
        <label>
          Visit type
          <select name="visit_type">
            <option value="in_person">🏥 In-person</option>
            <option value="video">📹 Video</option>
            <option value="phone">📞 Phone</option>
          </select>
        </label>
        <label>
          Duration (min)
          <select name="visit_duration_min">
            <option value="15">15 min</option>
            <option value="30" selected>30 min</option>
            <option value="45">45 min</option>
            <option value="60">60 min</option>
          </select>
        </label>
      </div>
    </div>

    <!-- ── Questionnaire fields ──────────────────────────────────────── -->
    <div class="step-fields" id="fields-questionnaire">
      <div style="margin-top:.75rem">
        <label>
          Questionnaire Protocol
          <select name="questionnaire_id">
            <option value="">— Select questionnaire —</option>
            <?php foreach ($questProtocols as $qp): ?>
              <option value="<?= $qp['id'] ?>"><?= e($qp['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
      </div>
    </div>

    <div style="display:flex;gap:.5rem;justify-content:flex-end;margin-top:1rem">
      <button type="button" class="btn btn-secondary"
              onclick="toggleEl('add-step-panel')">Cancel</button>
      <button type="submit" class="btn btn-primary">Add Step</button>
    </div>
  </form>
</div>

<?php endif; // end editing view ?>

<script>
function toggleCreateForm() {
  const f = document.getElementById('create-form');
  f.style.display = f.style.display === 'none' ? 'block' : 'none';
}
function toggleEl(id) {
  const el = document.getElementById(id);
  if (!el) return;
  el.style.display = el.style.display === 'none' ? 'block' : 'none';
}
function switchStepType(type) {
  ['task','notification','visit','questionnaire'].forEach(t => {
    const el = document.getElementById('fields-' + t);
    if (el) el.classList.toggle('show', t === type);
  });
}
function toggleRecurrenceFields(val) {
  document.getElementById('recurrence-extra').style.display = val === 'none' ? 'none' : 'block';
}
</script>

<?php include __DIR__ . '/../../includes/layout_footer.php'; ?>
