<?php
// includes/layout_header.php
$user       = currentUser();
$alertCount = AlertService::unreadCount((int)$user['id'], $user['role']);
$msgCount   = MessageService::unreadCount((int)$user['id']);
$taskCount  = TaskService::pendingCount((int)$user['id']);

if (in_array($user['role'], ['doctor','nurse','app','ma'], true)) {
    $nav = [
        'dashboard'       => ['icon' => '🏠', 'label' => 'Dashboard',       'href' => APP_PATH . '/public/dashboard.php'],

        '_g_patients'     => ['group' => 'Patients & Care'],
        'patients'        => ['icon' => '👥', 'label' => 'Patients',        'href' => APP_PATH . '/public/patients.php'],
        'alerts'          => ['icon' => '⚠️', 'label' => 'Alerts',          'href' => APP_PATH . '/public/alerts.php',          'badge' => $alertCount],
        'appointments'    => ['icon' => '📅', 'label' => 'Appointments',    'href' => APP_PATH . '/public/appointments.php'],
        'questionnaires'  => ['icon' => '📋', 'label' => 'Questionnaires',  'href' => APP_PATH . '/public/questionnaires.php'],

        '_g_comms'        => ['group' => 'Communication'],
        'messages'        => ['icon' => '💬', 'label' => 'Messages',        'href' => APP_PATH . '/public/messages.php',        'badge' => $msgCount],
        'teleconsult'     => ['icon' => '📹', 'label' => 'Teleconsult',     'href' => APP_PATH . '/public/teleconsult.php',
                              'badge' => TeleconsultService::todayCount((int)$user['id'])],

        '_g_workflow'     => ['group' => 'Workflow'],
        'tasks'           => ['icon' => '✅', 'label' => 'Tasks',           'href' => APP_PATH . '/public/tasks.php',           'badge' => $taskCount],
        'availability'    => ['icon' => '🗓', 'label' => 'My Availability', 'href' => APP_PATH . '/public/availability.php'],

        '_g_support'      => ['group' => 'Support'],
        'help'            => ['icon' => '❓', 'label' => 'Help & Guide',    'href' => APP_PATH . '/public/help.php'],
    ];

} elseif ($user['role'] === 'admin') {
    $nav = [
        'dashboard'       => ['icon' => '🏠', 'label' => 'Dashboard',       'href' => APP_PATH . '/public/dashboard.php'],

        '_g_care'         => ['group' => 'Patients & Care'],
        'patients'        => ['icon' => '👥', 'label' => 'Patients',        'href' => APP_PATH . '/public/patients.php'],
        'alerts'          => ['icon' => '⚠️', 'label' => 'Alerts',          'href' => APP_PATH . '/public/alerts.php',          'badge' => $alertCount],
        'appointments'    => ['icon' => '📅', 'label' => 'Appointments',    'href' => APP_PATH . '/public/appointments.php'],
        'messages'        => ['icon' => '💬', 'label' => 'Messages',        'href' => APP_PATH . '/public/messages.php',        'badge' => $msgCount],
        'teleconsult'     => ['icon' => '📹', 'label' => 'Teleconsult',     'href' => APP_PATH . '/public/teleconsult.php'],
        'tasks'           => ['icon' => '✅', 'label' => 'Tasks',           'href' => APP_PATH . '/public/tasks.php',           'badge' => $taskCount],

        '_g_clinical'     => ['group' => 'Clinical Tools'],
        'questionnaires'  => ['icon' => '📋', 'label' => 'Questionnaires',  'href' => APP_PATH . '/public/admin/questionnaire_protocols.php'],
        'care_protocols'  => ['icon' => '🗂',  'label' => 'Care Protocols',  'href' => APP_PATH . '/public/admin/protocols.php'],
        'devices'         => ['icon' => '📡', 'label' => 'Devices',         'href' => APP_PATH . '/public/admin/devices.php'],

        '_g_admin'        => ['group' => 'Administration'],
        'users'           => ['icon' => '👤', 'label' => 'Users',           'href' => APP_PATH . '/public/admin/users.php'],
        'references'      => ['icon' => '📚', 'label' => 'References',      'href' => APP_PATH . '/public/admin/reference_tables.php'],
        'alert_groups'    => ['icon' => '🔔', 'label' => 'Alert Groups',    'href' => APP_PATH . '/public/admin/alert_groups.php'],
        'alert_routing'   => ['icon' => '↪️', 'label' => 'Alert Routing',   'href' => APP_PATH . '/public/admin/alert_routing.php'],

        '_g_compliance'   => ['group' => 'Compliance & Security'],
        'compliance'      => ['icon' => '🛡️', 'label' => 'Compliance',      'href' => APP_PATH . '/public/admin/compliance.php'],
        'baa'             => ['icon' => '📝', 'label' => 'BAA Tracking',    'href' => APP_PATH . '/public/admin/baa.php',
                              'badge' => BAAService::pendingOrExpiringCount()],
        'encryption'      => ['icon' => '🔐', 'label' => 'Encryption',      'href' => APP_PATH . '/public/admin/storage_encryption.php'],
        'audit'           => ['icon' => '🗒️', 'label' => 'Audit Log',       'href' => APP_PATH . '/public/admin/audit_log.php'],

        '_g_system'       => ['group' => 'System'],
        'settings'        => ['icon' => '⚙️', 'label' => 'Settings',        'href' => APP_PATH . '/public/admin/settings.php'],
        'help_admin'      => ['icon' => '❓', 'label' => 'Help Center',     'href' => APP_PATH . '/public/admin/help.php'],
    ];

} else {
    // Patient
    $nav = [
        'dashboard'      => ['icon' => '🏠', 'label' => 'Dashboard',      'href' => APP_PATH . '/public/dashboard.php'],

        '_g_health'      => ['group' => 'My Health'],
        'vitals'         => ['icon' => '📈', 'label' => 'Vitals',         'href' => APP_PATH . '/public/vitals.php'],
        'alerts'         => ['icon' => '⚠️', 'label' => 'Alerts',         'href' => APP_PATH . '/public/alerts.php',         'badge' => $alertCount],
        'questionnaires' => ['icon' => '📝', 'label' => 'Questionnaires', 'href' => APP_PATH . '/public/my_questionnaires.php',
                             'badge' => count(QuestionnaireService::getDueForPatient((int)$user['id']))],

        '_g_care'        => ['group' => 'Care'],
        'appointments'   => ['icon' => '📅', 'label' => 'Appointments',   'href' => APP_PATH . '/public/appointments.php'],
        'teleconsult'    => ['icon' => '📹', 'label' => 'Teleconsult',    'href' => APP_PATH . '/public/teleconsult.php'],

        '_g_comms'       => ['group' => 'Communication'],
        'messages'       => ['icon' => '💬', 'label' => 'Messages',       'href' => APP_PATH . '/public/messages.php',       'badge' => $msgCount],
        'tasks'          => ['icon' => '✅', 'label' => 'Tasks',          'href' => APP_PATH . '/public/tasks.php',          'badge' => $taskCount],

        '_g_support'     => ['group' => 'Support'],
        'help'           => ['icon' => '❓', 'label' => 'Help & Guide',   'href' => APP_PATH . '/public/help.php'],
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle ?? 'RPM') ?> — <?= APP_NAME ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= APP_PATH ?>/public/css/app.css?v=2">
<link rel="manifest" href="<?= APP_PATH ?>/public/manifest.php">
<script>window.__RPM_APP_PATH__=<?= json_encode(APP_PATH, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<meta name="csrf-token" content="<?= csrfToken() ?>">
<?php if (!empty($extraHead)) echo $extraHead; ?>
</head>
<body>
<div class="layout">

<!-- Sidebar -->
<aside class="sidebar">
  <div class="sidebar-logo">
    <img src="<?= APP_PATH ?>/public/images/logo.png" alt="MegesHealth"
         style="width:140px;max-width:100%;height:auto;display:block">
    <span class="sidebar-logo-sub">Remote Patient Monitoring</span>
  </div>

  <nav class="sidebar-nav">
    <?php foreach ($nav as $key => $item): ?>
      <?php if (isset($item['group'])): ?>
        <div class="sidebar-group-label"><?= $item['group'] ?></div>
      <?php else: ?>
        <a href="<?= $item['href'] ?>" class="<?= ($activePage ?? '') === $key ? 'active' : '' ?>">
          <span><?= $item['icon'] ?></span>
          <?= $item['label'] ?>
          <?php if (!empty($item['badge']) && $item['badge'] > 0): ?>
            <span class="badge"><?= $item['badge'] ?></span>
          <?php endif; ?>
        </a>
      <?php endif; ?>
    <?php endforeach; ?>
  </nav>

  <div style="margin-top:auto;border-top:1px solid rgba(255,255,255,.1);padding-top:.75rem">
    <div style="font-size:.78rem;color:rgba(255,255,255,.55);padding:.35rem .75rem .4rem">
      <div style="font-weight:600;color:rgba(255,255,255,.85);margin-bottom:.1rem"><?= e($user['full_name']) ?></div>
      <div><?= roleName($user['role']) ?></div>
    </div>
    <a href="<?= APP_PATH ?>/public/change_password.php"
       style="display:flex;align-items:center;gap:.5rem;padding:.35rem .75rem;
              color:rgba(255,255,255,.5);font-size:.8rem;text-decoration:none;
              border-radius:var(--radius);transition:color .15s"
       onmouseover="this.style.color='rgba(255,255,255,.85)'"
       onmouseout="this.style.color='rgba(255,255,255,.5)'">
      🔑 Change Password
    </a>
    <a href="<?= APP_PATH ?>/public/logout.php"
       style="display:flex;align-items:center;gap:.5rem;padding:.35rem .75rem;
              color:rgba(255,255,255,.5);font-size:.8rem;text-decoration:none;
              border-radius:var(--radius);transition:color .15s"
       onmouseover="this.style.color='rgba(255,255,255,.85)'"
       onmouseout="this.style.color='rgba(255,255,255,.5)'">
      🚪 Sign out
    </a>
  </div>
</aside>

<!-- Main -->
<main class="main">
<?php
$_notifCount = NotificationService::unreadCount((int)$user['id']);
$_pushAppId  = SettingsService::onesignalAppId();
?>
<style>
.notif-bell-btn {
  position:relative;background:none;border:1px solid var(--clr-border);
  border-radius:.5rem;padding:.35rem .6rem;cursor:pointer;font-size:1.05rem;
  line-height:1;color:var(--clr-text);transition:background .15s;
}
.notif-bell-btn:hover { background:var(--clr-bg); }
.notif-badge {
  position:absolute;top:-5px;right:-5px;
  background:var(--clr-danger,#dc2626);color:#fff;
  border-radius:999px;min-width:17px;height:17px;
  font-size:.65rem;font-weight:700;line-height:17px;text-align:center;
  padding:0 3px;
}
.notif-dropdown {
  display:none;position:absolute;top:calc(100% + 8px);right:0;
  width:340px;background:#fff;border:1px solid var(--clr-border);
  border-radius:.6rem;box-shadow:0 8px 32px rgba(0,0,0,.13);
  z-index:9000;overflow:hidden;
}
.notif-dropdown.open { display:block; }
.notif-header {
  display:flex;align-items:center;justify-content:space-between;
  padding:.65rem 1rem;border-bottom:1px solid var(--clr-border);
  font-size:.8rem;font-weight:700;color:var(--clr-text);
}
.notif-header button {
  font-size:.73rem;background:none;border:none;cursor:pointer;
  color:var(--clr-primary);padding:0;
}
.notif-list { max-height:340px;overflow-y:auto; }
.notif-item {
  display:flex;gap:.65rem;padding:.7rem 1rem;border-bottom:1px solid #f1f5f9;
  text-decoration:none;color:var(--clr-text);transition:background .12s;cursor:pointer;
}
.notif-item:hover { background:#f8fafc; }
.notif-item.unread { background:#f0f9ff; }
.notif-item-icon { font-size:1.1rem;flex-shrink:0;margin-top:.1rem; }
.notif-item-body { flex:1;min-width:0; }
.notif-item-title { font-size:.83rem;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis; }
.notif-item-sub   { font-size:.75rem;color:var(--clr-muted);margin-top:.1rem;
                    white-space:nowrap;overflow:hidden;text-overflow:ellipsis; }
.notif-time { font-size:.7rem;color:var(--clr-muted);flex-shrink:0;margin-top:.15rem; }
.notif-empty { padding:1.5rem;text-align:center;font-size:.84rem;color:var(--clr-muted); }
.notif-footer { padding:.55rem 1rem;text-align:center;border-top:1px solid var(--clr-border);
                font-size:.78rem; }
</style>

<div class="topbar">
  <span class="topbar-title"><?= e($pageTitle ?? '') ?></span>
  <div style="display:flex;align-items:center;gap:.6rem">

    <!-- Alert badge (clinical alerts) -->
    <?php if ($alertCount > 0): ?>
    <a href="<?= APP_PATH ?>/public/alerts.php" class="btn btn-sm btn-secondary" style="position:relative">
      ⚠️ <span style="background:var(--clr-danger,#dc2626);color:#fff;border-radius:9999px;padding:.1em .4em;font-size:.7rem"><?= $alertCount ?></span>
    </a>
    <?php endif; ?>

    <!-- In-app notification bell -->
    <div style="position:relative" id="notif-wrapper">
      <button class="notif-bell-btn" id="notif-bell"
              aria-label="Notifications" onclick="toggleNotifDropdown()">
        🔔
        <span class="notif-badge" id="notif-badge"
              style="display:<?= $_notifCount > 0 ? 'flex' : 'none' ?>;align-items:center;justify-content:center">
          <?= $_notifCount > 9 ? '9+' : $_notifCount ?>
        </span>
      </button>
      <div class="notif-dropdown" id="notif-dropdown">
        <div class="notif-header">
          <span>Notifications</span>
          <button onclick="markAllRead()">Mark all read</button>
        </div>
        <div class="notif-list" id="notif-list">
          <div class="notif-empty">Loading…</div>
        </div>
        <div class="notif-footer">
          <a href="<?= APP_PATH ?>/public/notifications.php" style="color:var(--clr-primary)">
            View all notifications →
          </a>
        </div>
      </div>
    </div>

    <span class="text-muted" style="font-size:.8rem"><?= date('D, d M Y') ?></span>
  </div>
</div>
<!-- ── Inactivity timeout modal (HIPAA §164.312(a)(2)(iii)) ── -->
<div id="inactivity-modal" style="
  display:none;position:fixed;inset:0;z-index:9999;
  background:rgba(0,0,0,.55);align-items:center;justify-content:center">
  <div style="background:#fff;border-radius:.75rem;padding:2rem 2.25rem;
              max-width:380px;width:90%;text-align:center;box-shadow:0 20px 60px rgba(0,0,0,.3)">
    <div style="font-size:2rem;margin-bottom:.5rem">⏱️</div>
    <h3 style="font-size:1rem;font-weight:700;margin-bottom:.5rem">Session Expiring</h3>
    <p style="font-size:.875rem;color:#64748b;margin-bottom:1.25rem">
      You'll be signed out in <strong id="inactivity-countdown">60</strong> seconds due to inactivity.
    </p>
    <button onclick="resetInactivityTimer()"
            style="width:100%;padding:.6rem;background:#0cbdd6;color:#fff;
                   border:none;border-radius:.4rem;font-weight:600;font-size:.9rem;cursor:pointer">
      I'm still here — Stay signed in
    </button>
  </div>
</div>

<script>
(function() {
  const WARN_MS   = <?= INACTIVITY_WARN_SECS * 1000 ?>;   // show warning
  const LOGOUT_MS = <?= INACTIVITY_LOGOUT_SECS * 1000 ?>;  // force logout

  let idleTimer, countdownTimer, countdown;
  const modal     = document.getElementById('inactivity-modal');
  const countEl   = document.getElementById('inactivity-countdown');

  function showWarning() {
    countdown = Math.round((LOGOUT_MS - WARN_MS) / 1000);
    countEl.textContent = countdown;
    modal.style.display = 'flex';
    countdownTimer = setInterval(() => {
      countdown--;
      countEl.textContent = countdown;
      if (countdown <= 0) forceLogout();
    }, 1000);
  }

  function forceLogout() {
    clearInterval(countdownTimer);
    window.location.href = '<?= APP_PATH ?>/public/logout.php?reason=timeout';
  }

  window.resetInactivityTimer = function() {
    clearTimeout(idleTimer);
    clearInterval(countdownTimer);
    modal.style.display = 'none';
    idleTimer = setTimeout(showWarning, WARN_MS);
  };

  ['mousemove','keydown','click','scroll','touchstart'].forEach(ev =>
    document.addEventListener(ev, resetInactivityTimer, { passive:true })
  );

  resetInactivityTimer();   // start the clock
})();
</script>

<script>

/* ── In-app notification bell ───────────────────────────────────────── */
(function() {
  const API       = '<?= APP_PATH ?>/api/notifications_api.php';
  const CSRF      = '<?= csrfToken() ?>';
  const ICONS     = { alert:'⚠️', message:'💬', appointment:'📅',
                      questionnaire:'📋', device:'📡', default:'🔔' };

  let open = false;
  let loaded = false;

  window.toggleNotifDropdown = function() {
    open = !open;
    document.getElementById('notif-dropdown').classList.toggle('open', open);
    if (open && !loaded) { fetchNotifications(); loaded = true; }
    if (open) {
      document.addEventListener('click', outsideClose, { once:true, capture:true });
    }
  };

  function outsideClose(e) {
    const wrapper = document.getElementById('notif-wrapper');
    if (wrapper && !wrapper.contains(e.target)) {
      open = false;
      document.getElementById('notif-dropdown').classList.remove('open');
    }
  }

  window.markAllRead = function() {
    fetch(API, {
      method:'POST',
      headers:{'Content-Type':'application/json','X-CSRF-Token': CSRF},
      body: JSON.stringify({action:'mark_all_read'})
    }).then(() => { updateBadge(0); fetchNotifications(); });
  };

  window.markOneRead = function(id, link) {
    fetch(API, {
      method:'POST',
      headers:{'Content-Type':'application/json','X-CSRF-Token': CSRF},
      body: JSON.stringify({action:'mark_one', id: id})
    }).then(() => {
      const el = document.querySelector('[data-nid="'+id+'"]');
      if (el) el.classList.remove('unread');
      fetchCount();
    });
    if (link) window.location.href = link;
  };

  function fetchNotifications() {
    fetch(API + '?action=unread')
      .then(r => r.json())
      .then(data => {
        updateBadge(data.count || 0);
        renderList(data.items || []);
      })
      .catch(() => {});
  }

  function fetchCount() {
    fetch(API + '?action=unread')
      .then(r => r.json())
      .then(data => updateBadge(data.count || 0))
      .catch(() => {});
  }

  function updateBadge(n) {
    const badge = document.getElementById('notif-badge');
    if (!badge) return;
    badge.textContent = n > 9 ? '9+' : n;
    badge.style.display = n > 0 ? 'flex' : 'none';
    badge.style.alignItems = 'center';
    badge.style.justifyContent = 'center';
  }

  function renderList(items) {
    const list = document.getElementById('notif-list');
    if (!list) return;
    if (!items.length) {
      list.innerHTML = '<div class="notif-empty">No notifications yet.</div>';
      return;
    }
    list.innerHTML = items.map(n => {
      const icon = ICONS[n.type] || ICONS.default;
      const cls  = n.is_read ? 'notif-item' : 'notif-item unread';
      return `<div class="${cls}" data-nid="${n.id}"
                   onclick="markOneRead(${n.id}, ${n.link ? "'"+n.link+"'" : 'null'})">
        <span class="notif-item-icon">${icon}</span>
        <span class="notif-item-body">
          <div class="notif-item-title">${escHtml(n.title)}</div>
          ${n.body ? `<div class="notif-item-sub">${escHtml(n.body)}</div>` : ''}
        </span>
        <span class="notif-time">${escHtml(n.time_ago)}</span>
      </div>`;
    }).join('');
  }

  function escHtml(s) {
    return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')
                    .replace(/"/g,'&quot;');
  }

  // Poll every 45 seconds for new notifications
  setInterval(fetchCount, 45000);
  // Initial count fetch (badge already server-rendered, this keeps it fresh)
  setTimeout(fetchCount, 5000);
})();
</script>

<?php if ($_pushAppId): ?>
<!-- ── OneSignal Web Push SDK ─────────────────────────────────────────── -->
<script src="https://cdn.onesignal.com/sdks/web/v16/OneSignalSDK.page.js" defer></script>
<script>
  window.OneSignalDeferred = window.OneSignalDeferred || [];
  OneSignalDeferred.push(async function(OneSignal) {
    try {
      await OneSignal.init({
        appId: "<?= htmlspecialchars($_pushAppId) ?>",
        serviceWorkerPath: "<?= APP_PATH ?>/public/OneSignalSDKWorker.js",
        serviceWorkerParam: { scope: "<?= APP_PATH ?>/public/" },
        notifyButton: { enable: false },
        promptOptions: {
          slidedown: {
            prompts: [{
              type: "push",
              autoPrompt: true,
              text: {
                actionMessage: "Get notified about alerts, messages and appointments.",
                acceptButton:  "Allow",
                cancelButton:  "Not now"
              },
              delay: { pageViews: 1, timeDelay: 5 }
            }]
          }
        }
      });
      const permission = await OneSignal.Notifications.permissionNative;
      const optedIn    = OneSignal.User.PushSubscription.optedIn;
      const subId      = OneSignal.User.PushSubscription.id;

      await OneSignal.login("<?= (int)$user['id'] ?>");
    } catch (e) {
      // OneSignal init silently fails if push is not supported
    }
  });
</script>
<?php endif; ?>

<div class="page-content">
<?php if ($flash = getFlash('success')): ?><div class="alert alert-success"><?= e($flash) ?></div><?php endif; ?>
<?php if ($flash = getFlash('error')):   ?><div class="alert alert-error"><?= e($flash) ?></div><?php endif; ?>
<?php if ($flash = getFlash('warning')): ?><div class="alert alert-warning"><?= e($flash) ?></div><?php endif; ?>