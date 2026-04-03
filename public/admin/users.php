<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
requireRole('admin');
$admin = currentUser();

// ── POST quick actions ────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    verifyCsrf();
    $uid = (int)$_POST['user_id'];

    if ($_POST['action'] === 'toggle_active' && $uid !== (int)$admin['id']) {
        DB::execute('UPDATE users SET is_active = NOT is_active WHERE id = ?', [$uid]);
        flash('success', 'User status updated.');
    } elseif ($_POST['action'] === 'delete' && $uid !== (int)$admin['id']) {
        DB::execute('DELETE FROM users WHERE id = ?', [$uid]);
        flash('success', 'User deleted.');
    }
    redirect('/public/admin/users.php' .
        (($_GET['search'] ?? '') || ($_GET['role'] ?? '') || ($_GET['page'] ?? '')
            ? '?' . http_build_query(['search' => $_GET['search'] ?? '', 'role' => $_GET['role'] ?? '', 'page' => $_GET['page'] ?? ''])
            : ''));
}

// ── Filters + pagination ──────────────────────────────────────────────────
$search = trim($_GET['search'] ?? '');
$role   = $_GET['role'] ?? '';
$page   = max(1, (int)($_GET['page'] ?? 1));
$offset = ($page - 1) * DEFAULT_PER_PAGE;

$where  = '1=1';
$params = [];
if ($role)   { $where .= ' AND u.role = ?';                       $params[] = $role; }
if ($search) { $where .= ' AND (u.full_name LIKE ? OR u.email LIKE ?)';
               $params[] = "%{$search}%"; $params[] = "%{$search}%"; }

$total = (int)(DB::queryOne("SELECT COUNT(*) c FROM users u WHERE {$where}", $params)['c'] ?? 0);

$listParams   = $params;
$listParams[] = DEFAULT_PER_PAGE;
$listParams[] = $offset;

$users = DB::query(
    "SELECT u.id, u.full_name, u.email, u.role, u.is_active,
            u.phone, u.created_at, u.last_login_at,
            u.locked_until, u.must_change_password,
            u.failed_login_count, u.privacy_accepted_at
       FROM users u
      WHERE {$where}
      ORDER BY u.role, u.full_name
      LIMIT ? OFFSET ?",
    $listParams
);

$qs = fn($extra=[]) => '?' . http_build_query(array_merge(
    ['search'=>$search,'role'=>$role,'page'=>$page], $extra
));

$pageTitle  = 'User Management';
$activePage = 'users';
include __DIR__ . '/../../includes/layout_header.php';
?>

<style>
.badge-role { display:inline-flex;align-items:center;padding:.15rem .55rem;border-radius:9999px;
              font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.04em }
.badge-role.admin   { background:#ede9fe;color:#5b21b6 }
.badge-role.doctor  { background:#dbeafe;color:#1e40af }
.badge-role.nurse   { background:#cffafe;color:#0e7490 }
.badge-role.app     { background:#e0f2fe;color:#0369a1 }
.badge-role.ma      { background:#fef9c3;color:#854d0e }
.badge-role.patient { background:#d1fae5;color:#065f46 }
.flag { display:inline-flex;align-items:center;gap:.2rem;font-size:.7rem;
        padding:.1rem .4rem;border-radius:9999px;font-weight:600 }
.flag.locked  { background:#fef3c7;color:#92400e }
.flag.pwchg   { background:#ede9fe;color:#5b21b6 }
.flag.noterms { background:#fef2f2;color:#991b1b }
</style>

<div style="display:flex;justify-content:space-between;align-items:center;
            margin-bottom:1rem;flex-wrap:wrap;gap:.5rem">
  <div>
    <h2 style="font-size:1.05rem;font-weight:700;margin-bottom:.1rem">User Management</h2>
    <p class="text-muted" style="font-size:.8rem"><?= $total ?> user<?= $total!==1?'s':'' ?> total</p>
  </div>
  <div style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:center">
    <form method="GET" class="flex gap-2" style="flex-wrap:wrap">
      <input type="text" name="search" value="<?= e($search) ?>"
             placeholder="Search name / email…" style="width:190px">
      <select name="role">
        <option value="">All Roles</option>
        <?php foreach (ROLES as $key => $meta): ?>
          <option value="<?= $key ?>" <?= $role===$key?'selected':'' ?>><?= $meta['label'] ?></option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="btn btn-sm btn-secondary">Filter</button>
      <?php if ($search || $role): ?>
        <a href="<?= APP_PATH ?>/public/admin/users.php" class="btn btn-sm btn-secondary">✕ Clear</a>
      <?php endif; ?>
    </form>
    <a href="<?= APP_PATH ?>/public/admin/add_user.php" class="btn btn-sm btn-primary">+ Add User</a>
  </div>
</div>

<?php if (empty($users)): ?>
  <div class="alert alert-success">No users found.</div>
<?php else: ?>

<div class="table-wrap">
<table>
  <thead>
    <tr>
      <th>User</th>
      <th>Role</th>
      <th>Status / Flags</th>
      <th>Last Login</th>
      <th>Created</th>
      <th style="text-align:right">Actions</th>
    </tr>
  </thead>
  <tbody>
  <?php foreach ($users as $u):
    $isLocked  = !empty($u['locked_until']) && strtotime($u['locked_until']) > time();
    $isSelf    = (int)$u['id'] === (int)$admin['id'];
  ?>
  <tr>
    <!-- User info -->
    <td>
      <div style="font-weight:600;font-size:.875rem"><?= e($u['full_name']) ?></div>
      <div class="text-muted" style="font-size:.75rem"><?= e($u['email']) ?></div>
      <?php if ($u['phone']): ?>
        <div class="text-muted" style="font-size:.72rem"><?= e($u['phone']) ?></div>
      <?php endif; ?>
    </td>

    <!-- Role -->
    <td>
      <span class="badge-role <?= e($u['role']) ?>"><?= roleName($u['role']) ?></span>
      <?php $abbr = roleAbbr($u['role']); if ($abbr !== roleName($u['role'])): ?>
        <div class="text-muted" style="font-size:.7rem;margin-top:.15rem"><?= $abbr ?></div>
      <?php endif; ?>
    </td>

    <!-- Status + flags -->
    <td>
      <div style="display:flex;flex-direction:column;gap:.2rem">
        <span style="font-size:.8rem;font-weight:600;color:<?= $u['is_active']?'#16a34a':'#dc2626' ?>">
          <?= $u['is_active'] ? '● Active' : '● Inactive' ?>
        </span>
        <?php if ($isLocked): ?>
          <span class="flag locked">🔒 Locked</span>
        <?php endif; ?>
        <?php if ($u['must_change_password']): ?>
          <span class="flag pwchg">🔑 Must change PW</span>
        <?php endif; ?>
        <?php if (empty($u['privacy_accepted_at'])): ?>
          <span class="flag noterms">📋 Terms pending</span>
        <?php endif; ?>
        <?php if ($u['failed_login_count'] > 0 && !$isLocked): ?>
          <span class="flag" style="background:#fef2f2;color:#dc2626">
            ⚠ <?= $u['failed_login_count'] ?> failed login<?= $u['failed_login_count']>1?'s':'' ?>
          </span>
        <?php endif; ?>
      </div>
    </td>

    <!-- Last login -->
    <td class="text-muted" style="font-size:.78rem">
      <?= $u['last_login_at'] ? date('d M Y H:i', strtotime($u['last_login_at'])) : '—' ?>
    </td>

    <!-- Created -->
    <td class="text-muted" style="font-size:.78rem">
      <?= date('d M Y', strtotime($u['created_at'])) ?>
    </td>

    <!-- Actions -->
    <td style="text-align:right">
      <div class="flex gap-1" style="justify-content:flex-end">
        <a href="<?= APP_PATH ?>/public/admin/edit_user.php?id=<?= $u['id'] ?>"
           class="btn btn-sm btn-primary">✏️ Edit</a>
        <?php if (in_array($u['role'], ['doctor','nurse','ma','app','admin'], true)): ?>
        <a href="<?= APP_PATH ?>/public/availability.php?user_id=<?= $u['id'] ?>"
           class="btn btn-sm btn-secondary"
           style="padding:.3rem .65rem;font-size:.82rem"
           title="Manage availability">🗓 Availability</a>
        <?php endif; ?>

        <?php if (!$isSelf): ?>
          <form method="POST" style="display:inline">
            <?= csrfField() ?>
            <input type="hidden" name="action"  value="toggle_active">
            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
            <button class="btn btn-sm btn-secondary" title="Toggle active">
              <?= $u['is_active'] ? 'Disable' : 'Enable' ?>
            </button>
          </form>
          <form method="POST" style="display:inline"
                onsubmit="return confirm('Delete <?= addslashes($u['full_name']) ?>? This cannot be undone.')">
            <?= csrfField() ?>
            <input type="hidden" name="action"  value="delete">
            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
            <button class="btn btn-sm btn-danger">🗑</button>
          </form>
        <?php else: ?>
          <span class="text-muted" style="font-size:.75rem">(you)</span>
        <?php endif; ?>
      </div>
    </td>
  </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>

<!-- Pagination -->
<div class="flex gap-2 mt-4" style="align-items:center">
  <?php if ($page > 1): ?>
    <a href="<?= $qs(['page'=>$page-1]) ?>" class="btn btn-sm btn-secondary">← Prev</a>
  <?php endif; ?>
  <span class="text-muted" style="font-size:.8rem">
    Page <?= $page ?> · <?= $total ?> user<?= $total!==1?'s':'' ?>
  </span>
  <?php if ($offset + DEFAULT_PER_PAGE < $total): ?>
    <a href="<?= $qs(['page'=>$page+1]) ?>" class="btn btn-sm btn-secondary">Next →</a>
  <?php endif; ?>
</div>

<?php endif; ?>

<?php include __DIR__ . '/../../includes/layout_footer.php'; ?>
