<?php
// public/dashboard_admin.php  (included by dashboard.php)
$pageTitle  = 'Admin Dashboard';
$activePage = 'dashboard';
include __DIR__ . '/../includes/layout_header.php';
?>

<div style="margin-bottom:1.5rem">
  <h2 style="font-size:1.3rem;font-weight:700">Admin Dashboard</h2>
  <p class="text-muted"><?= date('l, d F Y') ?></p>
</div>

<div class="stats-grid mb-4">
  <a href="<?= APP_PATH ?>/public/patients.php" class="stat-card stat-card-link">
    <span class="stat-label">Total Patients</span>
    <span class="stat-value"><?= $totalPatients ?></span>
  </a>
  <a href="<?= APP_PATH ?>/public/admin/users.php?role=doctor" class="stat-card stat-card-link">
    <span class="stat-label">Total Doctors</span>
    <span class="stat-value"><?= $totalDoctors ?></span>
  </a>
  <a href="<?= APP_PATH ?>/public/alerts.php" class="stat-card stat-card-link <?= $openAlerts?'danger':'normal' ?>">
    <span class="stat-label">Open Alerts</span>
    <span class="stat-value"><?= $openAlerts ?></span>
  </a>
  <a href="<?= APP_PATH ?>/public/admin/users.php" class="stat-card stat-card-link">
    <span class="stat-label">Total Users</span>
    <span class="stat-value"><?= DB::queryOne("SELECT COUNT(*) c FROM users WHERE is_active=1")['c'] ?? 0 ?></span>
  </a>
</div>

<div class="grid-2col">
  <div class="card">
    <div class="card-title" style="justify-content:space-between;display:flex">
      👥 Quick Links
    </div>
    <div style="display:flex;flex-direction:column;gap:.5rem">
      <a href="<?= APP_PATH ?>/public/patients.php" class="btn btn-secondary">👤 Manage Patients</a>
      <a href="<?= APP_PATH ?>/public/admin/users.php" class="btn btn-secondary">⚙️ Manage Users</a>
      <a href="<?= APP_PATH ?>/public/patients_add.php" class="btn btn-secondary">➕ Add Patient</a>
      <a href="<?= APP_PATH ?>/public/admin/add_user.php" class="btn btn-secondary">➕ Add User</a>
      <a href="<?= APP_PATH ?>/public/alerts.php" class="btn btn-secondary">🔔 View All Alerts</a>
      <a href="<?= APP_PATH ?>/public/admin/reference_tables.php" class="btn btn-secondary">📚 Reference Tables</a>
      <a href="<?= APP_PATH ?>/public/admin/audit_log.php"       class="btn btn-secondary">📋 Audit Log</a>
      <a href="<?= APP_PATH ?>/public/admin/compliance.php"      class="btn btn-secondary">🛡️ Compliance Centre</a>
    </div>
  </div>

  <?php
  $recentUsers = DB::query('SELECT id, full_name, email, role, created_at FROM users ORDER BY created_at DESC LIMIT 10');
  ?>
  <div class="card">
    <div class="card-title" style="justify-content:space-between;display:flex">
      🕐 Recently Added Users
      <a href="<?= APP_PATH ?>/public/admin/users.php" class="btn btn-sm btn-secondary">All Users</a>
    </div>
    <table style="font-size:.85rem;width:100%">
      <thead><tr><th>Name</th><th>Role</th><th>Added</th></tr></thead>
      <tbody>
      <?php foreach ($recentUsers as $u): ?>
      <tr>
        <td><?= e($u['full_name']) ?><div class="text-muted" style="font-size:.75rem"><?= e($u['email']) ?></div></td>
        <td><span class="badge-status <?= $u['role'] ?>"><?= ucfirst($u['role']) ?></span></td>
        <td class="text-muted" style="font-size:.78rem"><?= date('d M Y', strtotime($u['created_at'])) ?></td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
