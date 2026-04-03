<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
requireRole('admin');
$admin = currentUser();

// ── POST handlers ─────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create_group') {
        $name = trim($_POST['name'] ?? '');
        $desc = trim($_POST['description'] ?? '');
        if ($name === '') { flash('error', 'Group name is required.'); }
        else {
            DB::insert(
                'INSERT INTO alert_groups (name, description, created_by) VALUES (?,?,?)',
                [$name, $desc ?: null, (int)$admin['id']]
            );
            auditLog('create_alert_group', 'alert_groups', 0, ['name' => $name]);
            flash('success', 'Group "' . htmlspecialchars($name) . '" created.');
        }
        redirect('/public/admin/alert_groups.php');
    }

    if ($action === 'delete_group') {
        $gid = (int)$_POST['group_id'];
        DB::execute('DELETE FROM alert_groups WHERE id=?', [$gid]);
        auditLog('delete_alert_group', 'alert_groups', $gid);
        flash('success', 'Group deleted.');
        redirect('/public/admin/alert_groups.php');
    }

    if ($action === 'add_member') {
        $gid = (int)$_POST['group_id'];
        $uid = (int)$_POST['user_id'];
        if ($gid && $uid) {
            DB::execute(
                'INSERT IGNORE INTO alert_group_members (group_id, user_id) VALUES (?,?)',
                [$gid, $uid]
            );
            auditLog('add_group_member', 'alert_group_members', $gid, ['user_id' => $uid]);
            flash('success', 'Member added.');
        }
        redirect('/public/admin/alert_groups.php?view=' . $gid);
    }

    if ($action === 'remove_member') {
        $gid = (int)$_POST['group_id'];
        $uid = (int)$_POST['user_id'];
        DB::execute(
            'DELETE FROM alert_group_members WHERE group_id=? AND user_id=?',
            [$gid, $uid]
        );
        auditLog('remove_group_member', 'alert_group_members', $gid, ['user_id' => $uid]);
        flash('success', 'Member removed.');
        redirect('/public/admin/alert_groups.php?view=' . $gid);
    }
}

// ── Load data ─────────────────────────────────────────────────────────────
$groups = DB::query(
    'SELECT g.*, u.full_name AS created_by_name,
            (SELECT COUNT(*) FROM alert_group_members m WHERE m.group_id = g.id) AS member_count
     FROM alert_groups g
     LEFT JOIN users u ON u.id = g.created_by
     ORDER BY g.name'
);

$viewGroupId = (int)($_GET['view'] ?? 0);
$viewGroup   = null;
$members     = [];
$allUsers    = [];

if ($viewGroupId) {
    $viewGroup = DB::queryOne('SELECT * FROM alert_groups WHERE id=?', [$viewGroupId]);
    if ($viewGroup) {
        $members = DB::query(
            'SELECT u.id, u.full_name, u.role, u.is_active, m.added_at
             FROM alert_group_members m
             JOIN users u ON u.id = m.user_id
             WHERE m.group_id = ?
             ORDER BY u.full_name',
            [$viewGroupId]
        );
        $memberIds = array_column($members, 'id');
        // All active staff not yet in the group
        $allUsers = DB::query(
            'SELECT id, full_name, role FROM users
             WHERE is_active=1 AND role IN ("doctor","admin","nurse","app","ma")
             ORDER BY role, full_name'
        );
        $allUsers = array_filter($allUsers, fn($u) => !in_array((int)$u['id'], $memberIds));
    }
}

$pageTitle  = 'Alert Groups';
$activePage = 'alert_groups';
include __DIR__ . '/../../includes/layout_header.php';
?>

<div style="display:flex;align-items:center;gap:.75rem;margin-bottom:1.25rem;flex-wrap:wrap">
  <div style="flex:1">
    <h2 style="margin:0;font-size:1.1rem;font-weight:700">👥 Alert Groups</h2>
    <p class="text-muted" style="margin:.2rem 0 0">
      Create groups of users that can receive alert notifications together.
      Groups are referenced in <a href="<?= APP_PATH ?>/public/admin/alert_routing.php">Routing Rules</a>.
    </p>
  </div>
  <button type="button" class="btn btn-primary btn-sm" onclick="document.getElementById('create-form').style.display='block';this.style.display='none'">
    + New Group
  </button>
</div>

<!-- Create form (hidden until button clicked) -->
<div id="create-form" style="display:none;margin-bottom:1.25rem">
  <div class="card" style="max-width:480px">
    <div class="card-title">Create Alert Group</div>
    <form method="POST">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="create_group">
      <label>Group Name <span style="color:#dc2626">*</span>
        <input type="text" name="name" required maxlength="100" placeholder="e.g. ICU Team, On-Call Physicians">
      </label>
      <label style="margin-top:.75rem;display:block">Description
        <input type="text" name="description" maxlength="255" placeholder="Optional description">
      </label>
      <div style="margin-top:1rem;display:flex;gap:.5rem">
        <button type="submit" class="btn btn-primary btn-sm">Create</button>
        <button type="button" class="btn btn-secondary btn-sm"
                onclick="document.getElementById('create-form').style.display='none';
                         document.querySelector('[onclick*=create-form]').style.display=''">Cancel</button>
      </div>
    </form>
  </div>
</div>

<?php if (empty($groups)): ?>
  <div class="alert alert-info">No alert groups yet. Create one above.</div>
<?php else: ?>

<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:.875rem;margin-bottom:1.5rem">
  <?php foreach ($groups as $g): ?>
  <div class="card" style="<?= $viewGroupId === (int)$g['id'] ? 'border-color:var(--clr-primary);' : '' ?>">
    <div style="display:flex;justify-content:space-between;align-items:flex-start">
      <div>
        <div style="font-weight:700;font-size:.95rem"><?= e($g['name']) ?></div>
        <?php if ($g['description']): ?>
          <div class="text-muted" style="font-size:.78rem;margin-top:.2rem"><?= e($g['description']) ?></div>
        <?php endif; ?>
        <div class="text-muted" style="font-size:.75rem;margin-top:.4rem">
          👤 <?= $g['member_count'] ?> member<?= $g['member_count'] != 1 ? 's' : '' ?>
          · Added <?= date('d M Y', strtotime($g['created_at'])) ?>
        </div>
      </div>
      <div style="display:flex;gap:.3rem;flex-direction:column">
        <a href="<?= APP_PATH ?>/public/admin/alert_groups.php?view=<?= $g['id'] ?>"
           class="btn btn-sm btn-secondary">Manage</a>
        <form method="POST" style="margin:0">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="delete_group">
          <input type="hidden" name="group_id" value="<?= $g['id'] ?>">
          <button class="btn btn-sm btn-danger" style="width:100%"
                  onclick="return confirm('Delete group &quot;<?= addslashes($g['name']) ?>&quot;? This cannot be undone.')">
            Delete
          </button>
        </form>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<?php endif; ?>

<?php if ($viewGroup): ?>
<!-- ── Group Member Manager ── -->
<div class="card" style="max-width:720px">
  <div class="card-title" style="display:flex;justify-content:space-between;align-items:center">
    <span>Members — <?= e($viewGroup['name']) ?></span>
    <a href="<?= APP_PATH ?>/public/admin/alert_groups.php" class="btn btn-sm btn-secondary">← Back to Groups</a>
  </div>

  <?php if (empty($members)): ?>
    <p class="text-muted" style="font-size:.85rem;margin-bottom:1rem">No members yet.</p>
  <?php else: ?>
  <table style="width:100%;font-size:.85rem;border-collapse:collapse;margin-bottom:1rem">
    <thead>
      <tr>
        <th style="text-align:left;padding:.4rem .6rem;border-bottom:1px solid var(--clr-border);font-weight:600;font-size:.75rem;text-transform:uppercase;color:var(--clr-muted)">Name</th>
        <th style="text-align:left;padding:.4rem .6rem;border-bottom:1px solid var(--clr-border);font-weight:600;font-size:.75rem;text-transform:uppercase;color:var(--clr-muted)">Role</th>
        <th style="text-align:left;padding:.4rem .6rem;border-bottom:1px solid var(--clr-border);font-weight:600;font-size:.75rem;text-transform:uppercase;color:var(--clr-muted)">Added</th>
        <th></th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($members as $m): ?>
    <tr>
      <td style="padding:.5rem .6rem;border-bottom:1px solid var(--clr-border)">
        <?= e($m['full_name']) ?>
        <?= $m['is_active'] ? '' : ' <span style="color:#dc2626;font-size:.72rem">(inactive)</span>' ?>
      </td>
      <td style="padding:.5rem .6rem;border-bottom:1px solid var(--clr-border)">
        <span style="background:#dbeafe;color:#1d4ed8;font-size:.7rem;font-weight:700;padding:.1rem .4rem;border-radius:9999px;text-transform:uppercase">
          <?= e($m['role']) ?>
        </span>
      </td>
      <td style="padding:.5rem .6rem;border-bottom:1px solid var(--clr-border);color:var(--clr-muted);font-size:.8rem">
        <?= date('d M Y', strtotime($m['added_at'])) ?>
      </td>
      <td style="padding:.5rem .6rem;border-bottom:1px solid var(--clr-border);text-align:right">
        <form method="POST" style="display:inline">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="remove_member">
          <input type="hidden" name="group_id" value="<?= $viewGroup['id'] ?>">
          <input type="hidden" name="user_id" value="<?= $m['id'] ?>">
          <button class="btn btn-sm btn-danger" onclick="return confirm('Remove from group?')">Remove</button>
        </form>
      </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <?php if (!empty($allUsers)): ?>
  <div style="border-top:1px solid var(--clr-border);padding-top:1rem">
    <div style="font-size:.82rem;font-weight:600;margin-bottom:.5rem">Add Member</div>
    <form method="POST" style="display:flex;gap:.5rem;align-items:flex-end">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="add_member">
      <input type="hidden" name="group_id" value="<?= $viewGroup['id'] ?>">
      <label style="flex:1;font-size:.8rem;font-weight:600;color:var(--clr-muted)">Staff Member
        <select name="user_id" required style="margin-top:.3rem">
          <option value="">— Select staff —</option>
            <?php foreach ($allUsers as $u): ?>
            <option value="<?= $u['id'] ?>"><?= e($u['full_name']) ?> (<?= roleName($u['role']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </label>
      <button type="submit" class="btn btn-sm btn-primary" style="margin-bottom:0">Add</button>
    </form>
  </div>
  <?php else: ?>
    <div class="text-muted" style="font-size:.82rem;border-top:1px solid var(--clr-border);padding-top:.75rem">
      All eligible staff members are already in this group.
    </div>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../../includes/layout_footer.php'; ?>
