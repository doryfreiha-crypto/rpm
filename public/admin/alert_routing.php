<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
requireRole('admin');
$admin = currentUser();

// ── POST handlers ─────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'add_rule') {
        $tier        = (int)$_POST['tier'];
        $routeType   = $_POST['route_type'] ?? '';
        $routeTarget = trim($_POST['route_target'] ?? '');
        $label       = trim($_POST['label'] ?? '');
        $inApp       = !empty($_POST['notify_in_app']) ? 1 : 0;
        $email       = !empty($_POST['notify_email'])  ? 1 : 0;

        if (!in_array($tier, [1,2,3], true) || !in_array($routeType, ['role','user','group'], true) || $routeTarget === '') {
            flash('error', 'Please fill in all required fields.');
        } else {
            DB::insert(
                'INSERT INTO alert_routing_rules
                   (tier, route_type, route_target, label, notify_in_app, notify_email, created_by)
                 VALUES (?,?,?,?,?,?,?)',
                [$tier, $routeType, $routeTarget, $label ?: null, $inApp, $email, (int)$admin['id']]
            );
            auditLog('add_routing_rule', 'alert_routing_rules', 0,
                ['tier' => $tier, 'type' => $routeType, 'target' => $routeTarget]);
            flash('success', 'Routing rule added.');
        }
        redirect('/public/admin/alert_routing.php');
    }

    if ($action === 'toggle_rule') {
        $rid = (int)$_POST['rule_id'];
        DB::execute(
            'UPDATE alert_routing_rules SET is_active = 1-is_active WHERE id=?', [$rid]
        );
        auditLog('toggle_routing_rule', 'alert_routing_rules', $rid);
        flash('success', 'Rule updated.');
        redirect('/public/admin/alert_routing.php');
    }

    if ($action === 'delete_rule') {
        $rid = (int)$_POST['rule_id'];
        DB::execute('DELETE FROM alert_routing_rules WHERE id=?', [$rid]);
        auditLog('delete_routing_rule', 'alert_routing_rules', $rid);
        flash('success', 'Rule deleted.');
        redirect('/public/admin/alert_routing.php');
    }
}

// ── Load data ─────────────────────────────────────────────────────────────
$rules = DB::query(
    'SELECT r.*, u.full_name AS created_by_name
     FROM alert_routing_rules r
     LEFT JOIN users u ON u.id = r.created_by
     ORDER BY r.tier, r.route_type, r.route_target'
);

$groups = DB::query('SELECT id, name FROM alert_groups ORDER BY name');
// All clinical staff for the "specific user" selector
$clinicalStaff = DB::query(
    'SELECT u.id, u.full_name, u.role FROM users u
      WHERE u.role IN ("doctor","nurse","app","ma","admin") AND u.is_active=1
      ORDER BY u.role, u.full_name'
);

// Group rules by tier
$rulesByTier = [1=>[], 2=>[], 3=>[]];
foreach ($rules as $r) {
    $t = (int)($r['tier'] ?? 2);
    $rulesByTier[$t][] = $r;
}

$tierLabels = [
    1 => ['label' => 'T1 — Advisory',  'color' => '#1d4ed8', 'bg' => '#dbeafe', 'sla' => '48 hours'],
    2 => ['label' => 'T2 — Warning',   'color' => '#b45309', 'bg' => '#fef3c7', 'sla' => '4 hours'],
    3 => ['label' => 'T3 — Critical',  'color' => '#dc2626', 'bg' => '#fee2e2', 'sla' => '30 minutes'],
];

$pageTitle  = 'Alert Routing';
$activePage = 'alert_routing';
include __DIR__ . '/../../includes/layout_header.php';
?>

<style>
.tier-section { margin-bottom:1.75rem }
.tier-header {
  display:flex;align-items:center;gap:.75rem;
  padding:.6rem 1rem;border-radius:var(--radius);
  margin-bottom:.75rem;
}
.route-table { width:100%;border-collapse:collapse;font-size:.85rem }
.route-table th {
  text-align:left;padding:.45rem .75rem;
  border-bottom:2px solid var(--clr-border);
  font-size:.72rem;text-transform:uppercase;letter-spacing:.04em;color:var(--clr-muted);font-weight:700
}
.route-table td { padding:.5rem .75rem;border-bottom:1px solid var(--clr-border);vertical-align:middle }
.route-table tr:hover td { background:#f8fafc }
.rule-inactive td { opacity:.45 }
</style>

<div style="display:flex;align-items:flex-start;gap:1.5rem;flex-wrap:wrap;margin-bottom:1.5rem">
  <div style="flex:1">
    <h2 style="margin:0;font-size:1.1rem;font-weight:700">📡 Alert Routing Rules</h2>
    <p class="text-muted" style="margin:.3rem 0 0;font-size:.85rem">
      Define which users, roles, or groups receive notifications for each alert tier.
      T3 rules are also fired for T2/T1 (cumulative escalation).
    </p>
  </div>
  <a href="<?= APP_PATH ?>/public/admin/alert_groups.php" class="btn btn-sm btn-secondary">👥 Manage Groups</a>
</div>

<!-- Add Rule Form -->
<div class="card" style="max-width:740px;margin-bottom:1.75rem">
  <div class="card-title">Add Routing Rule</div>
  <form method="POST">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="add_rule">
    <div class="form-grid" style="grid-template-columns:repeat(auto-fill,minmax(180px,1fr))">

      <label>Alert Tier <span style="color:#dc2626">*</span>
        <select name="tier" id="ruleType" required onchange="updateTarget()">
          <option value="1">T1 — Advisory</option>
          <option value="2" selected>T2 — Warning</option>
          <option value="3">T3 — Critical</option>
        </select>
      </label>

      <label>Route Type <span style="color:#dc2626">*</span>
        <select name="route_type" id="routeType" required onchange="updateTarget()">
          <option value="role" selected>Role</option>
          <option value="user">Specific User</option>
          <option value="group">Group</option>
        </select>
      </label>

      <!-- Dynamic target selector -->
        <label id="target-role-label">Target Role <span style="color:#dc2626">*</span>
        <select name="route_target" id="target-role">
          <?php foreach (ROLES as $key => $meta): ?>
            <?php if ($key !== 'patient'): ?>
              <option value="<?= $key ?>"><?= $meta['label'] ?></option>
            <?php endif; ?>
          <?php endforeach; ?>
        </select>
      </label>
      <label id="target-user-label" style="display:none">Target User <span style="color:#dc2626">*</span>
        <select id="target-user" disabled>
          <option value="">— Select —</option>
          <?php
          $currentGroup = '';
          foreach ($clinicalStaff as $s):
            $grp = roleName($s['role']);
            if ($grp !== $currentGroup): $currentGroup = $grp; ?>
            <optgroup label="<?= e($grp) ?>">
            <?php endif; ?>
            <option value="<?= $s['id'] ?>"><?= e($s['full_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label id="target-group-label" style="display:none">Target Group <span style="color:#dc2626">*</span>
        <select id="target-group" disabled>
          <option value="">— Select —</option>
          <?php foreach ($groups as $g): ?>
            <option value="<?= $g['id'] ?>"><?= e($g['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>

      <label>Label / Description
        <input type="text" name="label" maxlength="120" placeholder="Optional friendly label">
      </label>

      <label style="grid-column:span 2">
        <div style="font-size:.8rem;font-weight:600;color:var(--clr-muted);margin-bottom:.35rem">Notification Channels</div>
        <div style="display:flex;gap:1.5rem">
          <label style="display:flex;align-items:center;gap:.4rem;cursor:pointer;font-size:.85rem;font-weight:500">
            <input type="checkbox" name="notify_in_app" value="1" checked> In-App
          </label>
          <label style="display:flex;align-items:center;gap:.4rem;cursor:pointer;font-size:.85rem;font-weight:500">
            <input type="checkbox" name="notify_email" value="1"> Email
          </label>
        </div>
      </label>
    </div>
    <!-- Hidden actual target field -->
    <input type="hidden" name="route_target" id="route_target_hidden">
    <button type="submit" class="btn btn-primary btn-sm" style="margin-top:.75rem">Add Rule</button>
  </form>
</div>

<!-- Rules by Tier -->
<?php foreach ($tierLabels as $tier => $meta): ?>
<div class="tier-section">
  <div class="tier-header" style="background:<?= $meta['bg'] ?>;color:<?= $meta['color'] ?>">
    <strong><?= $meta['label'] ?></strong>
    <span style="font-size:.78rem;opacity:.8">SLA: <?= $meta['sla'] ?></span>
    <span style="font-size:.75rem;margin-left:auto;opacity:.7"><?= count($rulesByTier[$tier]) ?> rule(s)</span>
  </div>

  <?php if (empty($rulesByTier[$tier])): ?>
    <div class="text-muted" style="font-size:.83rem;padding:.25rem .5rem">No routing rules for this tier.</div>
  <?php else: ?>
  <div style="overflow-x:auto">
    <table class="route-table">
      <thead>
        <tr>
          <th>Route Type</th>
          <th>Target</th>
          <th>In-App</th>
          <th>Email</th>
          <th>Label</th>
          <th>Status</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($rulesByTier[$tier] as $r):
        $inactive = !$r['is_active'];
        $targetName = $r['route_target'];
        if ($r['route_type'] === 'group') {
            $grp = DB::queryOne('SELECT name FROM alert_groups WHERE id=?', [(int)$r['route_target']]);
            $targetName = $grp ? ('👥 ' . e($grp['name'])) : 'Group #' . $r['route_target'];
        } elseif ($r['route_type'] === 'user') {
            $u = DB::queryOne('SELECT full_name FROM users WHERE id=?', [(int)$r['route_target']]);
            $targetName = $u ? e($u['full_name']) : 'User #' . $r['route_target'];
        }
      ?>
      <tr class="<?= $inactive ? 'rule-inactive' : '' ?>">
        <td>
          <span style="background:#f1f5f9;padding:.1rem .4rem;border-radius:4px;font-size:.75rem;font-weight:600">
            <?= ucfirst($r['route_type']) ?>
          </span>
        </td>
        <td><?= $targetName ?></td>
        <td><?= $r['notify_in_app'] ? '✅' : '—' ?></td>
        <td><?= $r['notify_email']  ? '✅' : '—' ?></td>
        <td style="color:var(--clr-muted);font-size:.8rem"><?= $r['label'] ? e($r['label']) : '—' ?></td>
        <td>
          <?php if ($r['is_active']): ?>
            <span style="color:#059669;font-size:.75rem;font-weight:700">● Active</span>
          <?php else: ?>
            <span style="color:#9ca3af;font-size:.75rem;font-weight:700">● Paused</span>
          <?php endif; ?>
        </td>
        <td style="display:flex;gap:.3rem;justify-content:flex-end">
          <form method="POST" style="margin:0">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="toggle_rule">
            <input type="hidden" name="rule_id" value="<?= $r['id'] ?>">
            <button class="btn btn-sm btn-secondary">
              <?= $r['is_active'] ? 'Pause' : 'Activate' ?>
            </button>
          </form>
          <form method="POST" style="margin:0">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="delete_rule">
            <input type="hidden" name="rule_id" value="<?= $r['id'] ?>">
            <button class="btn btn-sm btn-danger" onclick="return confirm('Delete this rule?')">✕</button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>
<?php endforeach; ?>

<script>
const roleEl  = document.getElementById('target-role');
const userEl  = document.getElementById('target-user');
const groupEl = document.getElementById('target-group');
const hidden  = document.getElementById('route_target_hidden');

function updateTarget() {
  const type = document.getElementById('routeType').value;

  document.getElementById('target-role-label').style.display  = type === 'role'  ? '' : 'none';
  document.getElementById('target-user-label').style.display  = type === 'user'  ? '' : 'none';
  document.getElementById('target-group-label').style.display = type === 'group' ? '' : 'none';

  roleEl.disabled  = type !== 'role';
  userEl.disabled  = type !== 'user';
  groupEl.disabled = type !== 'group';

  syncHidden();
}

function syncHidden() {
  const type = document.getElementById('routeType').value;
  if (type === 'role')  hidden.value = roleEl.value;
  if (type === 'user')  hidden.value = userEl.value;
  if (type === 'group') hidden.value = groupEl.value;
}

// Keep hidden in sync whenever any selector changes
[roleEl, userEl, groupEl].forEach(el => el.addEventListener('change', syncHidden));

// Override the form's route_target to use our hidden field
document.querySelector('form').addEventListener('submit', function(e) {
  syncHidden();
  // Remove the visible (disabled) selects' names to avoid duplicate posting
  roleEl.removeAttribute('name');
  userEl.removeAttribute('name');
  groupEl.removeAttribute('name');
});

updateTarget();
</script>

<?php include __DIR__ . '/../../includes/layout_footer.php'; ?>
