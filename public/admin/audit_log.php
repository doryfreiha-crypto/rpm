<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
requireRole('admin');
$user = currentUser();

// ── Integrity check ───────────────────────────────────────────────────────────
$integrityResult = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'verify_integrity') {
    verifyCsrf();
    $rows  = DB::query(
        'SELECT id, user_id, action, entity_id, ip_address, created_at, row_hash FROM audit_log
          WHERE row_hash IS NOT NULL',
        []
    );
    $tampered = 0;
    $verified = 0;
    foreach ($rows as $r) {
        $raw      = implode('|', [$r['id'], $r['user_id'] ?? '', $r['action'], $r['entity_id'] ?? '', $r['ip_address'] ?? '', $r['created_at']]);
        $expected = hash('sha256', $raw);
        if (hash_equals($expected, $r['row_hash'])) {
            $verified++;
        } else {
            $tampered++;
        }
    }
    $integrityResult = ['verified' => $verified, 'tampered' => $tampered,
                        'no_hash'  => (int)(DB::queryOne('SELECT COUNT(*) n FROM audit_log WHERE row_hash IS NULL')['n'] ?? 0)];
}

// Filters
$search    = trim($_GET['search']   ?? '');
$action    = trim($_GET['action']   ?? '');
$outcome   = trim($_GET['outcome']  ?? '');
$entity    = trim($_GET['entity']   ?? '');
$userId    = (int)($_GET['user_id'] ?? 0);
$dateFrom  = trim($_GET['date_from']?? '');
$dateTo    = trim($_GET['date_to']  ?? '');
$page      = max(1, (int)($_GET['page'] ?? 1));
$perPage   = 50;

// Build WHERE
$where  = ['1=1'];
$params = [];

if ($search) {
    $where[]  = '(al.action LIKE ? OR al.entity LIKE ? OR al.ip_address LIKE ? OR al.detail LIKE ?)';
    $params[] = "%{$search}%"; $params[] = "%{$search}%";
    $params[] = "%{$search}%"; $params[] = "%{$search}%";
}
if ($action)  { $where[] = 'al.action = ?';         $params[] = $action; }
if ($outcome) { $where[] = 'al.outcome = ?';         $params[] = $outcome; }
if ($entity)  { $where[] = 'al.entity = ?';          $params[] = $entity; }
if ($userId)  { $where[] = 'al.user_id = ?';         $params[] = $userId; }
if ($dateFrom){ $where[] = 'al.created_at >= ?';     $params[] = $dateFrom . ' 00:00:00'; }
if ($dateTo)  { $where[] = 'al.created_at <= ?';     $params[] = $dateTo   . ' 23:59:59'; }

$wSql  = 'WHERE ' . implode(' AND ', $where);
$total = (int)(DB::queryOne(
    "SELECT COUNT(*) c FROM audit_log al {$wSql}", $params
)['c'] ?? 0);

$offset  = ($page - 1) * $perPage;
$logs    = DB::query(
    "SELECT al.*, u.full_name AS user_name, u.role AS user_role
       FROM audit_log al
       LEFT JOIN users u ON u.id = al.user_id
      {$wSql}
      ORDER BY al.created_at DESC
      LIMIT {$perPage} OFFSET {$offset}",
    $params
);

// Filter options for dropdowns
$actionOpts  = DB::query('SELECT DISTINCT action  FROM audit_log ORDER BY action');
$entityOpts  = DB::query('SELECT DISTINCT entity  FROM audit_log WHERE entity IS NOT NULL ORDER BY entity');

// Outcome badge helper
$outcomeCls = fn(string $o) => match($o) {
    'success' => 'success', 'failure' => 'danger', 'denied' => 'warning', default => 'secondary'
};
$outcomeIcon = fn(string $o) => match($o) {
    'success' => '✅', 'failure' => '❌', 'denied' => '🚫', default => '•'
};

// Action category colour
$actionCls = function(string $a): string {
    if (str_contains($a, 'login'))     return 'primary';
    if (str_contains($a, 'phi'))       return 'warning';
    if (str_contains($a, 'delete') || str_contains($a, 'erase')) return 'danger';
    if (str_contains($a, 'gdpr') || str_contains($a, 'consent')) return 'info';
    return 'secondary';
};

$pageTitle  = 'Audit Log';
$activePage = 'audit';
include __DIR__ . '/../../includes/layout_header.php';
?>

<style>
.al-table { width:100%;border-collapse:collapse;font-size:.82rem }
.al-table th {
  text-align:left;padding:.5rem .75rem;background:#f8fafc;
  font-size:.72rem;font-weight:700;text-transform:uppercase;letter-spacing:.04em;
  color:var(--clr-muted);border-bottom:1px solid var(--clr-border);white-space:nowrap;
}
.al-table td { padding:.5rem .75rem;border-bottom:1px solid var(--clr-border);vertical-align:top }
.al-table tr:hover td { background:#f8fafc }
.ev-badge { display:inline-flex;align-items:center;padding:.1rem .45rem;border-radius:9999px;
            font-size:.68rem;font-weight:700;text-transform:uppercase;letter-spacing:.04em }
.ev-badge.danger    { background:#fee2e2;color:#dc2626 }
.ev-badge.success   { background:#d1fae5;color:#059669 }
.ev-badge.info      { background:#dbeafe;color:#2563eb }
.ev-badge.warning   { background:#fef3c7;color:#d97706 }
.ev-badge.primary   { background:#ede9fe;color:#7c3aed }
.ev-badge.secondary { background:#f1f5f9;color:#64748b }
.filter-grid { display:flex;gap:.5rem;flex-wrap:wrap;align-items:flex-end;margin-bottom:1rem }
.filter-grid label { font-size:.75rem;font-weight:600;color:var(--clr-muted);display:block;margin-bottom:.2rem }
.filter-grid input,.filter-grid select {
  padding:.35rem .6rem;font-size:.82rem;border:1px solid var(--clr-border);border-radius:.375rem }
.detail-cell { max-width:260px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;
               font-size:.75rem;color:var(--clr-muted) }
</style>

<?php if ($integrityResult): ?>
<div style="background:<?= $integrityResult['tampered'] ? '#fef2f2' : '#f0fdf4' ?>;
            border:1px solid <?= $integrityResult['tampered'] ? '#fecaca' : '#86efac' ?>;
            border-radius:var(--radius);padding:.85rem 1.1rem;margin-bottom:1rem">
  <?php if ($integrityResult['tampered']): ?>
    <div style="font-weight:700;color:#991b1b">⚠️ INTEGRITY VIOLATION DETECTED</div>
    <div style="font-size:.83rem;color:#7f1d1d;margin-top:.2rem">
      <?= $integrityResult['tampered'] ?> row(s) have been tampered with.
      <?= $integrityResult['verified'] ?> row(s) verified OK.
      Notify your HIPAA Security Officer immediately.
    </div>
  <?php else: ?>
    <div style="font-weight:700;color:#166534">✅ Audit Log Integrity Verified</div>
    <div style="font-size:.83rem;color:#14532d;margin-top:.2rem">
      <?= $integrityResult['verified'] ?> rows verified — no tampering detected.
      <?= $integrityResult['no_hash'] ? $integrityResult['no_hash'].' rows pre-date hash enforcement.' : '' ?>
    </div>
  <?php endif; ?>
</div>
<?php endif; ?>

<div style="margin-bottom:1rem;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.5rem">
  <div>
    <h2 style="font-size:1.1rem;font-weight:700">Audit Log</h2>
    <p class="text-muted"><?= number_format($total) ?> records
      <?= ($search||$action||$outcome||$userId||$dateFrom) ? '(filtered)' : '' ?></p>
  </div>
  <div style="display:flex;gap:.5rem;flex-wrap:wrap">
    <form method="POST" style="margin:0">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="verify_integrity">
      <button class="btn btn-sm btn-secondary" title="Verify row hashes for tampering">🔍 Verify Integrity</button>
    </form>
    <a href="<?= APP_PATH ?>/public/admin/audit_log.php?<?= http_build_query(array_merge($_GET,['export'=>'csv'])) ?>"
       class="btn btn-sm btn-secondary">⬇️ Export CSV</a>
  </div>
</div>

<!-- CSV export -->
<?php
if (!empty($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="audit_log_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['ID','Timestamp','User','Role','Action','Entity','Entity ID','IP','Outcome','Detail']);
    $allLogs = DB::query("SELECT al.*, u.full_name AS user_name, u.role AS user_role
                            FROM audit_log al LEFT JOIN users u ON u.id=al.user_id {$wSql}
                           ORDER BY al.created_at DESC LIMIT 10000", $params);
    foreach ($allLogs as $l) {
        fputcsv($out, [
            $l['id'], $l['created_at'], $l['user_name']??'System', $l['user_role']??'',
            $l['action'], $l['entity']??'', $l['entity_id']??'',
            $l['ip_address']??'', $l['outcome']??'', $l['detail']??'',
        ]);
    }
    fclose($out);
    exit;
}
?>

<!-- Filters -->
<form method="GET">
  <div class="filter-grid">
    <div>
      <label>Search</label>
      <input type="text" name="search" value="<?= e($search) ?>" placeholder="action, IP, detail…" style="width:200px">
    </div>
    <div>
      <label>Action</label>
      <select name="action">
        <option value="">All actions</option>
        <?php foreach ($actionOpts as $a): ?>
          <option value="<?= e($a['action']) ?>" <?= $action===$a['action']?'selected':'' ?>>
            <?= e($a['action']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label>Outcome</label>
      <select name="outcome">
        <option value="">All outcomes</option>
        <option value="success" <?= $outcome==='success'?'selected':'' ?>>Success</option>
        <option value="failure" <?= $outcome==='failure'?'selected':'' ?>>Failure</option>
        <option value="denied"  <?= $outcome==='denied' ?'selected':'' ?>>Denied</option>
      </select>
    </div>
    <div>
      <label>Entity</label>
      <select name="entity">
        <option value="">All entities</option>
        <?php foreach ($entityOpts as $e): ?>
          <option value="<?= e($e['entity']) ?>" <?= $entity===$e['entity']?'selected':'' ?>>
            <?= e($e['entity']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label>From</label>
      <input type="date" name="date_from" value="<?= e($dateFrom) ?>">
    </div>
    <div>
      <label>To</label>
      <input type="date" name="date_to" value="<?= e($dateTo) ?>">
    </div>
    <div style="align-self:flex-end">
      <button type="submit" class="btn btn-sm btn-secondary">Filter</button>
      <a href="<?= APP_PATH ?>/public/admin/audit_log.php" class="btn btn-sm btn-secondary">Clear</a>
    </div>
  </div>
</form>

<div style="background:var(--clr-surface);border:1px solid var(--clr-border);
            border-radius:var(--radius);overflow:hidden">
  <table class="al-table">
    <thead>
      <tr>
        <th style="width:140px">Timestamp</th>
        <th>User</th>
        <th>Action</th>
        <th>Entity</th>
        <th>IP Address</th>
        <th>Outcome</th>
        <th>Detail</th>
      </tr>
    </thead>
    <tbody>
    <?php if (empty($logs)): ?>
      <tr><td colspan="7" style="text-align:center;color:var(--clr-muted);padding:2rem">No records found.</td></tr>
    <?php else: foreach ($logs as $l): ?>
      <tr>
        <td style="white-space:nowrap;font-size:.75rem;color:var(--clr-muted)">
          <?= date('d M Y', strtotime($l['created_at'])) ?><br>
          <?= date('H:i:s', strtotime($l['created_at'])) ?>
        </td>
        <td>
          <div style="font-weight:500;font-size:.8rem"><?= e($l['user_name'] ?? 'System') ?></div>
          <?php if ($l['user_role']): ?>
            <div class="text-muted" style="font-size:.72rem"><?= ucfirst($l['user_role']) ?></div>
          <?php endif; ?>
        </td>
        <td>
          <span class="ev-badge <?= $actionCls($l['action']) ?>"><?= e($l['action']) ?></span>
        </td>
        <td style="font-size:.78rem">
          <?= e($l['entity'] ?? '—') ?>
          <?php if ($l['entity_id']): ?>
            <span class="text-muted">#<?= $l['entity_id'] ?></span>
          <?php endif; ?>
        </td>
        <td style="font-size:.75rem;font-family:monospace"><?= e($l['ip_address'] ?? '—') ?></td>
        <td>
          <?php if ($l['outcome']): ?>
            <span class="ev-badge <?= $outcomeCls($l['outcome']) ?>">
              <?= $outcomeIcon($l['outcome']) ?> <?= $l['outcome'] ?>
            </span>
          <?php else: ?>—
          <?php endif; ?>
        </td>
        <td class="detail-cell" title="<?= e($l['detail'] ?? '') ?>">
          <?= e($l['detail'] ? substr($l['detail'], 0, 80) : '—') ?>
        </td>
      </tr>
    <?php endforeach; endif; ?>
    </tbody>
  </table>
</div>

<?php
require_once __DIR__ . '/../../includes/pagination_helper.php';
$baseUrl = APP_PATH . '/public/admin/audit_log.php?' .
    http_build_query(array_filter(compact('search','action','outcome','entity','userId','dateFrom','dateTo')));
renderPagination($page, (int)ceil($total / $perPage), fn($p) => $baseUrl . '&page=' . $p);
?>

<?php include __DIR__ . '/../../includes/layout_footer.php'; ?>
