<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireLogin();
$user   = currentUser();
$userId = (int)$user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    NotificationService::markRead($userId);
    flash('success', 'All notifications marked as read.');
    redirect('/public/notifications.php');
}

$items     = NotificationService::getInApp($userId, 50);
$pageTitle = 'Notifications';
include __DIR__ . '/../includes/layout_header.php';
?>
<style>
.notif-page-icon { font-size:1.1rem; }
.notif-row {
  display:flex;gap:.75rem;align-items:flex-start;padding:.9rem 1.1rem;
  border-bottom:1px solid var(--clr-border);cursor:pointer;transition:background .12s;
  text-decoration:none;color:var(--clr-text);
}
.notif-row:hover   { background:#f8fafc; }
.notif-row.unread  { background:#f0f9ff; }
.notif-row-body    { flex:1;min-width:0; }
.notif-row-title   { font-size:.9rem;font-weight:600; }
.notif-row-sub     { font-size:.82rem;color:var(--clr-muted);margin-top:.2rem; }
.notif-row-time    { font-size:.75rem;color:var(--clr-muted);white-space:nowrap;flex-shrink:0; }
.notif-type-dot    {
  width:8px;height:8px;border-radius:50%;flex-shrink:0;margin-top:.4rem;
}
</style>

<div class="topbar">
  <div class="topbar-title">🔔 Notifications</div>
</div>
<div class="page-body">

<div class="card" style="max-width:680px;padding:0;overflow:hidden">
  <div style="display:flex;align-items:center;justify-content:space-between;
              padding:.8rem 1.1rem;border-bottom:1px solid var(--clr-border)">
    <span style="font-weight:700;font-size:.95rem">
      All Notifications
      <?php $unread = NotificationService::unreadCount($userId); ?>
      <?php if ($unread > 0): ?>
        <span style="background:var(--clr-danger,#dc2626);color:#fff;border-radius:999px;
                     padding:.1em .45em;font-size:.7rem;margin-left:.3rem"><?= $unread ?></span>
      <?php endif; ?>
    </span>
    <?php if ($unread > 0): ?>
    <form method="POST">
      <?= csrfField() ?>
      <button class="btn btn-sm btn-secondary">✓ Mark all read</button>
    </form>
    <?php endif; ?>
  </div>

  <?php if (empty($items)): ?>
    <div style="padding:3rem;text-align:center;color:var(--clr-muted)">
      <div style="font-size:2.5rem;margin-bottom:.5rem">🔕</div>
      <p>No notifications yet.</p>
    </div>
  <?php else: ?>
  <?php
  $typeColor = [
    'alert'          => '#dc2626',
    'message'        => '#2563eb',
    'appointment'    => '#7c3aed',
    'questionnaire'  => '#d97706',
    'device'         => '#0891b2',
    'default'        => '#94a3b8',
  ];
  $typeIcon = [
    'alert'          => '⚠️',
    'message'        => '💬',
    'appointment'    => '📅',
    'questionnaire'  => '📋',
    'device'         => '📡',
    'default'        => '🔔',
  ];
  foreach ($items as $n):
    $color = $typeColor[$n['type']] ?? $typeColor['default'];
    $icon  = $typeIcon[$n['type']]  ?? $typeIcon['default'];
    $link  = $n['link'] ?: '#';
  ?>
  <a class="notif-row <?= $n['is_read'] ? '' : 'unread' ?>"
     href="<?= e($link) ?>"
     onclick="markRead(<?= $n['id'] ?>, event)">
    <span class="notif-type-dot" style="background:<?= $color ?>"></span>
    <span class="notif-page-icon"><?= $icon ?></span>
    <span class="notif-row-body">
      <div class="notif-row-title"><?= e($n['title']) ?></div>
      <?php if ($n['body']): ?>
      <div class="notif-row-sub"><?= e($n['body']) ?></div>
      <?php endif; ?>
    </span>
    <span class="notif-row-time">
      <?= date('d M Y H:i', strtotime($n['created_at'])) ?>
    </span>
  </a>
  <?php endforeach; ?>
  <?php endif; ?>
</div>

</div>

<script>
const _CSRF = '<?= csrfToken() ?>';
const _API  = '<?= APP_PATH ?>/api/notifications_api.php';
function markRead(id, event) {
  fetch(_API, {
    method:'POST',
    headers:{'Content-Type':'application/json','X-CSRF-Token':_CSRF},
    body: JSON.stringify({action:'mark_one', id: id})
  });
  const row = event.currentTarget;
  if (row) row.classList.remove('unread');
}
</script>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
