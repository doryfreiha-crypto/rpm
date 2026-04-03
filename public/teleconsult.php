<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('doctor', 'admin', 'nurse', 'app', 'ma');
$user = currentUser();

// ── POST actions ─────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    /** Collect checked notification channels from POST */
    $channels = array_intersect(
        $_POST['channels'] ?? ['message'],
        ['message', 'email', 'sms']
    );
    if (empty($channels)) $channels = ['message'];

    // ── Start immediate session ──────────────────────────────────────────
    if ($action === 'start_now') {
        $patientId = (int)$_POST['patient_id'];
        $doctorId  = $user['role'] === 'admin'
            ? (int)($_POST['doctor_id'] ?? $user['id'])
            : (int)$user['id'];
        $duration  = (int)($_POST['duration_min'] ?? 30);
        $complaint = trim($_POST['chief_complaint'] ?? 'Immediate teleconsultation');

        if ($patientId) {
            $sessionId = TeleconsultService::startNow(
                $patientId, $doctorId, $duration, $complaint, (int)$user['id']
            );
            $results = TeleconsultService::sendLink($sessionId, (int)$user['id'], $channels);
            $session = TeleconsultService::getById($sessionId);

            // Report delivery results
            $sentParts = [];
            foreach ($results as $ch => $ok) {
                $sentParts[] = ($ok === true) ? ucfirst($ch) . ' ✓' : ucfirst($ch) . ' ✗';
            }
            flash('success', 'Session started! Link sent via ' . implode(', ', $sentParts) . '.');

            // Redirect doctor straight into the room
            header('Location: ' . APP_PATH . '/public/teleconsult_join.php?token='
                   . urlencode($session['room_token']));
            exit;
        } else {
            flash('error', 'Please select a patient.');
            redirect('/public/teleconsult.php');
        }

    // ── Book scheduled session ───────────────────────────────────────────
    } elseif ($action === 'book') {
        $patientId = (int)$_POST['patient_id'];
        $doctorId  = $user['role'] === 'admin'
            ? (int)($_POST['doctor_id'] ?? $user['id'])
            : (int)$user['id'];
        $date      = trim($_POST['date'] ?? '');
        $time      = trim($_POST['time'] ?? '');
        $duration  = (int)($_POST['duration_min'] ?? 30);
        $complaint = trim($_POST['chief_complaint'] ?? '');

        if ($patientId && $date && $time) {
            $scheduledAt = $date . ' ' . $time . ':00';
            $sessionId   = TeleconsultService::book(
                $patientId, $doctorId, $scheduledAt, $duration, $complaint, (int)$user['id']
            );

            if (!empty($_POST['send_link_now'])) {
                $results   = TeleconsultService::sendLink($sessionId, (int)$user['id'], $channels);
                $sentParts = [];
                foreach ($results as $ch => $ok) {
                    $sentParts[] = ($ok === true) ? ucfirst($ch) . ' ✓' : ucfirst($ch) . ' ✗ (' . (is_string($ok) ? $ok : 'error') . ')';
                }
                flash('success', 'Session booked. Link sent via: ' . implode(', ', $sentParts));
            } else {
                flash('success', 'Teleconsultation session booked.');
            }
        } else {
            flash('error', 'Please fill in all required fields.');
        }
        redirect('/public/teleconsult.php');

    // ── Send / resend link ───────────────────────────────────────────────
    } elseif ($action === 'send_link') {
        $results   = TeleconsultService::sendLink((int)$_POST['session_id'], (int)$user['id'], $channels);
        $sentParts = [];
        foreach ($results as $ch => $ok) {
            $sentParts[] = ($ok === true) ? ucfirst($ch) . ' ✓' : ucfirst($ch) . ' ✗ (' . (is_string($ok) ? $ok : 'error') . ')';
        }
        flash('success', 'Link sent via: ' . implode(', ', $sentParts));
        redirect('/public/teleconsult.php');

    // ── Cancel ───────────────────────────────────────────────────────────
    } elseif ($action === 'cancel') {
        $reason = trim($_POST['cancel_reason'] ?? '');
        TeleconsultService::cancel((int)$_POST['session_id'], (int)$user['id'], $reason);
        flash('success', 'Session cancelled and patient notified.');
        redirect('/public/teleconsult.php');

    // ── No-show ──────────────────────────────────────────────────────────
    } elseif ($action === 'no_show') {
        TeleconsultService::markNoShow((int)$_POST['session_id']);
        flash('success', 'Session marked as no-show.');
        redirect('/public/teleconsult.php');
    }
}

// ── Fetch data ────────────────────────────────────────────────────────────
$filter    = $_GET['filter'] ?? 'upcoming';
$sessions  = TeleconsultService::forDoctor((int)$user['id'], $filter);
$today     = TeleconsultService::forDoctor((int)$user['id'], 'today');

// Patient list for booking form (assigned to this doctor)
$patients  = DB::query(
    'SELECT u.id, u.full_name, u.email
     FROM users u
     JOIN patient_profiles pp ON pp.user_id = u.id
     WHERE u.role = \'patient\' AND u.is_active = 1
       AND (pp.assigned_doctor = ? OR ? IN (SELECT id FROM users WHERE role = \'admin\'))
     ORDER BY u.full_name',
    [(int)$user['id'], (int)$user['id']]
);

$pageTitle  = 'Teleconsultation';
$activePage = 'teleconsult';
include __DIR__ . '/../includes/layout_header.php';
?>

<style>
.tc-card {
  background:var(--clr-surface);border:1px solid var(--clr-border);
  border-radius:var(--radius);overflow:hidden;margin-bottom:.625rem;
}
.tc-card-body { padding:1rem 1.25rem }
.tc-status {
  display:inline-flex;align-items:center;padding:.15rem .6rem;
  border-radius:9999px;font-size:.72rem;font-weight:700;color:#fff;
}
.tc-actions { display:flex;gap:.5rem;flex-wrap:wrap;align-items:center;margin-top:.75rem }
.tc-panel {
  display:none;background:#f8fafc;border-top:1px solid var(--clr-border);
  padding:1rem 1.25rem;flex-direction:column;gap:.75rem;
}
.tc-panel.open { display:flex }
.filter-tabs { display:flex;gap:.375rem;margin-bottom:1.25rem;flex-wrap:wrap }
.filter-tab {
  padding:.35rem .9rem;border-radius:9999px;font-size:.82rem;font-weight:600;
  border:1px solid var(--clr-border);background:var(--clr-surface);
  color:var(--clr-muted);text-decoration:none;transition:all .15s;
}
.filter-tab.active,.filter-tab:hover {
  background:var(--clr-primary);color:#fff;border-color:var(--clr-primary);
}
.book-panel {
  display:none;background:#f0f9ff;border:1px solid #bae6fd;
  border-radius:var(--radius);padding:1.5rem;margin-bottom:1.5rem;
}
.book-panel.open { display:block }
.start-panel {
  display:none;background:#f0fdf4;border:1px solid #86efac;
  border-radius:var(--radius);padding:1.5rem;margin-bottom:1rem;
}
.start-panel.open { display:block }
.join-btn {
  background:var(--clr-primary)!important;color:#fff!important;
  border-color:var(--clr-primary)!important;font-weight:700;
}
.join-btn:hover { filter:brightness(1.1) }
.join-btn:disabled { opacity:.45;cursor:not-allowed }
.start-btn {
  background:#059669!important;color:#fff!important;
  border-color:#059669!important;font-weight:700;
}
.start-btn:hover { filter:brightness(1.1) }
.channel-row {
  display:flex;align-items:center;gap:1.25rem;flex-wrap:wrap;
  background:#fff;border:1px solid var(--clr-border);border-radius:.5rem;
  padding:.55rem .85rem;margin-top:.75rem;
}
.channel-row label {
  display:flex;align-items:center;gap:.4rem;font-size:.83rem;
  font-weight:600;cursor:pointer;margin:0;
}
</style>

<!-- ── Page header ────────────────────────────────────────────────────────── -->
<div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.75rem;margin-bottom:1.25rem">
  <div>
    <h2 style="font-size:1.15rem;font-weight:700;margin:0">📹 Teleconsultation</h2>
    <p class="text-muted" style="font-size:.82rem;margin:.15rem 0 0">
      <?= count($today) ?> session<?= count($today) !== 1 ? 's' : '' ?> today
    </p>
  </div>
  <div style="display:flex;gap:.5rem">
    <button type="button" class="btn start-btn" onclick="togglePanel2('start-panel','book-panel')">
      ⚡ Start Now
    </button>
    <button type="button" class="btn btn-primary" onclick="togglePanel2('book-panel','start-panel')">
      📅 Book Session
    </button>
  </div>
</div>

<!-- ── Start Now panel ────────────────────────────────────────────────────── -->
<div class="start-panel" id="start-panel">
  <div style="display:flex;align-items:center;gap:.5rem;margin-bottom:1rem">
    <span style="font-size:1rem;font-weight:700;color:#059669">⚡ Start Immediate Session</span>
    <span style="font-size:.78rem;color:#059669;background:#dcfce7;
                 padding:.1rem .5rem;border-radius:9999px;font-weight:600">Starts right now</span>
  </div>
  <form method="POST">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="start_now">
    <div class="form-grid">
      <label style="grid-column:span 2">
        Patient <span style="color:var(--clr-danger)">*</span>
        <select name="patient_id" required>
          <option value="">— Select a patient —</option>
          <?php foreach ($patients as $p): ?>
            <option value="<?= $p['id'] ?>"><?= e($p['full_name']) ?> (<?= e($p['email']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>
        Duration
        <select name="duration_min">
          <option value="15">15 minutes</option>
          <option value="30" selected>30 minutes</option>
          <option value="45">45 minutes</option>
          <option value="60">60 minutes</option>
        </select>
      </label>
      <label>
        Reason <span style="color:var(--clr-muted);font-weight:400">(optional)</span>
        <input type="text" name="chief_complaint"
               placeholder="e.g. Urgent follow-up, medication query…">
      </label>
    </div>

    <!-- Channel selection -->
    <div style="margin-top:1rem">
      <div style="font-size:.8rem;font-weight:700;text-transform:uppercase;
                  letter-spacing:.04em;color:var(--clr-muted);margin-bottom:.4rem">
        Notify patient via
      </div>
      <div class="channel-row">
        <label>
          <input type="checkbox" name="channels[]" value="message" checked>
          💬 In-App Message
        </label>
        <label>
          <input type="checkbox" name="channels[]" value="email" checked>
          📧 Email
        </label>
        <label>
          <input type="checkbox" name="channels[]" value="sms">
          📱 SMS
        </label>
        <span style="margin-left:auto;font-size:.75rem;color:var(--clr-muted)">
          Patient will receive the join link immediately
        </span>
      </div>
    </div>

    <div style="display:flex;gap:.5rem;justify-content:flex-end;margin-top:1rem">
      <button type="button" class="btn btn-secondary" onclick="closePanel('start-panel')">Cancel</button>
      <button type="submit" class="btn start-btn">⚡ Start &amp; Open Room</button>
    </div>
  </form>
</div>

<!-- ── Book Scheduled Session panel ──────────────────────────────────────── -->
<div class="book-panel" id="book-panel">
  <div style="font-size:.9rem;font-weight:700;margin-bottom:1rem">📅 Book Scheduled Session</div>
  <form method="POST">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="book">
    <div class="form-grid">
      <label style="grid-column:span 2">
        Patient <span style="color:var(--clr-danger)">*</span>
        <select name="patient_id" required>
          <option value="">— Select a patient —</option>
          <?php foreach ($patients as $p): ?>
            <option value="<?= $p['id'] ?>"><?= e($p['full_name']) ?> (<?= e($p['email']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>
        Date <span style="color:var(--clr-danger)">*</span>
        <input type="date" name="date" min="<?= date('Y-m-d') ?>" required
               value="<?= date('Y-m-d') ?>">
      </label>
      <label>
        Time <span style="color:var(--clr-danger)">*</span>
        <input type="time" name="time" required value="<?= date('H:i', strtotime('+1 hour')) ?>">
      </label>
      <label>
        Duration
        <select name="duration_min">
          <option value="15">15 minutes</option>
          <option value="30" selected>30 minutes</option>
          <option value="45">45 minutes</option>
          <option value="60">60 minutes</option>
        </select>
      </label>
    </div>
    <label style="margin-top:.75rem">
      Chief Complaint / Reason
      <textarea name="chief_complaint" rows="2"
                placeholder="e.g. Follow-up for CHF exacerbation, medication review…"></textarea>
    </label>

    <!-- Send link + channel selection -->
    <div style="margin-top:1rem">
      <label style="display:flex;align-items:center;gap:.5rem;font-size:.85rem;font-weight:600;cursor:pointer">
        <input type="checkbox" id="send-link-toggle" name="send_link_now" value="1"
               onchange="document.getElementById('book-channels').style.display=this.checked?'flex':'none'" checked>
        Send join link to patient after booking
      </label>
      <div class="channel-row" id="book-channels">
        <label>
          <input type="checkbox" name="channels[]" value="message" checked>
          💬 In-App Message
        </label>
        <label>
          <input type="checkbox" name="channels[]" value="email" checked>
          📧 Email
        </label>
        <label>
          <input type="checkbox" name="channels[]" value="sms">
          📱 SMS
        </label>
      </div>
    </div>

    <div style="display:flex;gap:.5rem;justify-content:flex-end;margin-top:1rem">
      <button type="button" class="btn btn-secondary" onclick="closePanel('book-panel')">Cancel</button>
      <button type="submit" class="btn btn-primary">Book Session</button>
    </div>
  </form>
</div>

<!-- Filter tabs -->
<div class="filter-tabs">
  <?php foreach (['upcoming'=>'Upcoming','today'=>'Today','past'=>'Past','all'=>'All'] as $f => $lbl): ?>
    <a href="?filter=<?= $f ?>" class="filter-tab <?= $filter === $f ? 'active' : '' ?>"><?= $lbl ?></a>
  <?php endforeach; ?>
</div>

<!-- Session list -->
<?php if (empty($sessions)): ?>
  <div class="card" style="text-align:center;padding:2.5rem;color:var(--clr-muted)">
    <div style="font-size:2.5rem;margin-bottom:.75rem">📹</div>
    <div style="font-weight:600">No sessions found</div>
    <div style="font-size:.85rem;margin-top:.25rem">Book a new teleconsultation to get started.</div>
  </div>
<?php else: ?>
  <?php foreach ($sessions as $s):
    $joinable  = TeleconsultService::isJoinable($s);
    $statusColor = TeleconsultService::statusColor($s['status']);
    $ackId = 'tc-' . $s['id'];
  ?>
  <div class="tc-card">
    <div class="tc-card-body">
      <div style="display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:.75rem">

        <!-- Left: session info -->
        <div style="flex:1;min-width:220px">
          <div style="display:flex;align-items:center;gap:.5rem;flex-wrap:wrap;margin-bottom:.35rem">
            <span class="tc-status" style="background:<?= $statusColor ?>">
              <?= TeleconsultService::statusLabel($s['status']) ?>
            </span>
            <?php if ($s['link_sent_at']): ?>
              <span style="font-size:.7rem;background:#dcfce7;color:#15803d;
                           padding:.1rem .45rem;border-radius:9999px;font-weight:600">
                🔗 Link sent
              </span>
            <?php endif; ?>
          </div>

          <div style="font-weight:700;font-size:.95rem;margin-bottom:.15rem">
            <a href="<?= APP_PATH ?>/public/patients.php?id=<?= $s['patient_id'] ?>"
               style="color:var(--clr-text);text-decoration:none">
              👤 <?= e($s['patient_name']) ?>
            </a>
          </div>

          <div style="font-size:.83rem;color:var(--clr-muted);display:flex;flex-wrap:wrap;gap:.75rem">
            <span>📅 <?= date('D, d M Y', strtotime($s['scheduled_at'])) ?></span>
            <span>🕐 <?= date('H:i', strtotime($s['scheduled_at'])) ?></span>
            <span>⏱ <?= $s['duration_min'] ?> min</span>
          </div>

          <?php if ($s['chief_complaint']): ?>
            <div style="margin-top:.4rem;font-size:.82rem;color:var(--clr-text)">
              <strong style="font-size:.72rem;text-transform:uppercase;color:var(--clr-muted)">Chief Complaint:</strong>
              <?= e($s['chief_complaint']) ?>
            </div>
          <?php endif; ?>

          <?php if ($s['doctor_notes'] && in_array($s['status'], ['completed'])): ?>
            <div style="margin-top:.4rem;font-size:.82rem;background:#f1f5f9;
                        padding:.4rem .6rem;border-radius:.375rem">
              <strong style="font-size:.72rem;text-transform:uppercase;color:var(--clr-muted)">Notes:</strong>
              <?= nl2br(e(mb_strimwidth($s['doctor_notes'], 0, 150, '…'))) ?>
            </div>
          <?php endif; ?>
        </div>

        <!-- Right: time info -->
        <div style="text-align:right;font-size:.78rem;color:var(--clr-muted);flex-shrink:0">
          <?php
          $startTs = strtotime($s['scheduled_at']);
          $diff    = $startTs - time();
          if ($s['status'] === 'scheduled' && $diff > 0) {
              if ($diff < 3600) echo '<div style="color:#d97706;font-weight:700">⏳ In ' . round($diff/60) . ' min</div>';
              elseif ($diff < 86400) echo '<div>In ' . round($diff/3600, 1) . 'h</div>';
              else echo '<div>In ' . round($diff/86400) . ' day(s)</div>';
          } elseif ($s['status'] === 'active') {
              echo '<div style="color:#059669;font-weight:700">🟢 Live</div>';
          }
          ?>
          <div style="margin-top:.25rem">Booked <?= date('d M Y', strtotime($s['created_at'])) ?></div>
        </div>
      </div>

      <!-- Action buttons -->
      <div class="tc-actions">
        <?php if ($joinable): ?>
          <a href="<?= APP_PATH ?>/public/teleconsult_join.php?token=<?= urlencode($s['room_token']) ?>"
             class="btn btn-sm join-btn" target="_blank">
            📹 Join Now
          </a>
        <?php elseif ($s['status'] === 'scheduled'): ?>
          <a href="<?= APP_PATH ?>/public/teleconsult_join.php?token=<?= urlencode($s['room_token']) ?>"
             class="btn btn-sm btn-secondary" target="_blank">
            📹 Open Room
          </a>
        <?php endif; ?>

        <?php if (in_array($s['status'], ['scheduled', 'active'])): ?>
          <button type="button" class="btn btn-sm btn-secondary"
                  onclick="togglePanel('send-<?= $ackId ?>')"
                  title="<?= $s['link_sent_at'] ? 'Resend link (last sent '.date('d M H:i',strtotime($s['link_sent_at'])).')' : 'Send join link to patient' ?>">
            📧 <?= $s['link_sent_at'] ? 'Resend Link' : 'Send Link' ?>
          </button>

          <button type="button" class="btn btn-sm btn-secondary"
                  onclick="getGuestLink(<?= $s['id'] ?>, 'guest-<?= $ackId ?>')"
                  title="Generate a link for a third-party guest (no account required)">
            🔗 Guest Link
          </button>

          <button type="button" class="btn btn-sm btn-secondary"
                  onclick="togglePanel('<?= $ackId ?>')">
            ❌ Cancel
          </button>
        <?php endif; ?>

        <?php if ($s['status'] === 'scheduled' && strtotime($s['scheduled_at']) < time()): ?>
          <form method="POST" style="display:inline"
                onsubmit="return confirm('Mark this session as no-show?')">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="no_show">
            <input type="hidden" name="session_id" value="<?= $s['id'] ?>">
            <button type="submit" class="btn btn-sm btn-secondary">⚠️ No Show</button>
          </form>
        <?php endif; ?>
      </div>
    </div>

    <!-- Send Link panel -->
    <?php if (in_array($s['status'], ['scheduled', 'active'])): ?>
    <div class="tc-panel" id="send-<?= $ackId ?>">
      <form method="POST" style="display:contents">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="send_link">
        <input type="hidden" name="session_id" value="<?= $s['id'] ?>">
        <div style="font-size:.82rem;font-weight:700;color:var(--clr-muted)">
          Send join link to <strong><?= e($s['patient_name']) ?></strong> via:
        </div>
        <div class="channel-row" style="margin-top:0">
          <label>
            <input type="checkbox" name="channels[]" value="message" checked>
            💬 In-App Message
          </label>
          <label>
            <input type="checkbox" name="channels[]" value="email" checked>
            📧 Email
          </label>
          <label>
            <input type="checkbox" name="channels[]" value="sms">
            📱 SMS
          </label>
        </div>
        <?php if ($s['link_sent_at']): ?>
          <div style="font-size:.75rem;color:var(--clr-muted)">
            Last sent: <?= date('d M Y H:i', strtotime($s['link_sent_at'])) ?>
          </div>
        <?php endif; ?>
        <div style="display:flex;gap:.5rem;justify-content:flex-end">
          <button type="button" class="btn btn-sm btn-secondary"
                  onclick="togglePanel('send-<?= $ackId ?>')">Back</button>
          <button type="submit" class="btn btn-sm btn-primary">Send Link</button>
        </div>
      </form>
    </div>

    <!-- Guest link panel -->
    <div class="tc-panel" id="guest-<?= $ackId ?>">
      <div style="font-size:.82rem;font-weight:700;color:var(--clr-muted);margin-bottom:.5rem">
        🔗 Guest Join Link
      </div>
      <div id="guest-result-<?= $ackId ?>">
        <div style="font-size:.8rem;color:var(--clr-muted)">
          Generates a secure link anyone can use to join this call — no account needed.
          Share it only with the intended participant.
        </div>
      </div>
      <div style="display:flex;gap:.5rem;justify-content:flex-end;margin-top:.75rem">
        <button type="button" class="btn btn-sm btn-secondary"
                onclick="togglePanel('guest-<?= $ackId ?>')">Close</button>
      </div>
    </div>

    <!-- Cancel panel -->
    <div class="tc-panel" id="<?= $ackId ?>">
      <form method="POST" style="display:contents">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="cancel">
        <input type="hidden" name="session_id" value="<?= $s['id'] ?>">
        <label style="font-size:.8rem;font-weight:600;color:var(--clr-muted)">
          Reason for cancellation (optional — will be sent to patient)
          <textarea name="cancel_reason" rows="2"
                    placeholder="e.g. Doctor unavailable due to emergency…"></textarea>
        </label>
        <div style="display:flex;gap:.5rem;justify-content:flex-end">
          <button type="button" class="btn btn-sm btn-secondary"
                  onclick="togglePanel('<?= $ackId ?>')">Back</button>
          <button type="submit" class="btn btn-sm"
                  style="background:#dc2626;color:#fff;border-color:#dc2626">
            Confirm Cancellation
          </button>
        </div>
      </form>
    </div>
    <?php endif; ?>
  </div>
  <?php endforeach; ?>
<?php endif; ?>

<script>
const _csrfToken = <?= json_encode($_SESSION[CSRF_TOKEN_KEY] ?? csrfToken()) ?>;

function togglePanel(id) {
  document.getElementById(id).classList.toggle('open');
}

/** Open one top-level panel, close the other */
function togglePanel2(openId, closeId) {
  const o = document.getElementById(openId);
  const c = document.getElementById(closeId);
  if (c) c.classList.remove('open');
  o.classList.toggle('open');
  if (o.classList.contains('open')) {
    const sel = o.querySelector('select[name=patient_id]');
    if (sel) sel.focus();
  }
}

function closePanel(id) {
  document.getElementById(id).classList.remove('open');
}

/**
 * Request a guest link for a session via AJAX, then show a copyable URL
 * inside the guest panel for that session card.
 */
function getGuestLink(sessionId, panelId) {
  const panel  = document.getElementById(panelId);
  const result = document.getElementById('guest-result-' + panelId.replace('guest-', ''));
  if (!panel) return;

  // Open panel
  panel.classList.add('open');

  // Only fetch if we haven't already retrieved the URL
  if (panel.dataset.loaded) return;
  panel.dataset.loaded = '1';

  if (result) {
    result.innerHTML = '<span style="font-size:.8rem;color:var(--clr-muted)">⏳ Generating link…</span>';
  }

  fetch('<?= APP_PATH ?>/api/teleconsult_guest_token.php', {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      'X-CSRF-Token': _csrfToken
    },
    body: JSON.stringify({ session_id: sessionId })
  })
  .then(r => r.json())
  .then(data => {
    if (!result) return;
    if (data.ok) {
      result.innerHTML =
        '<div style="display:flex;gap:.4rem;align-items:center;flex-wrap:wrap">' +
          '<input type="text" id="guest-url-' + sessionId + '" readonly value="' + data.url + '"' +
                 ' style="flex:1;min-width:0;font-size:.75rem;padding:.35rem .6rem;' +
                         'border:1px solid var(--clr-border);border-radius:.35rem;' +
                         'background:var(--clr-bg);color:var(--clr-text)">' +
          '<button type="button" class="btn btn-sm btn-primary" onclick="copyGuestUrl(' + sessionId + ')" id="copy-btn-' + sessionId + '">' +
            '📋 Copy' +
          '</button>' +
        '</div>' +
        '<div style="font-size:.72rem;color:var(--clr-muted);margin-top:.4rem">' +
          '⚠️ This link grants direct access to the call. Share only with the intended participant.' +
        '</div>';
    } else {
      result.innerHTML =
        '<div style="font-size:.8rem;color:#dc2626">❌ ' + (data.message || 'Could not generate link.') + '</div>';
      panel.dataset.loaded = ''; // allow retry
    }
  })
  .catch(err => {
    if (result) {
      result.innerHTML = '<div style="font-size:.8rem;color:#dc2626">❌ Network error. Please try again.</div>';
    }
    panel.dataset.loaded = '';
  });
}

function copyGuestUrl(sessionId) {
  const input = document.getElementById('guest-url-' + sessionId);
  const btn   = document.getElementById('copy-btn-' + sessionId);
  if (!input) return;
  input.select();
  navigator.clipboard.writeText(input.value).then(() => {
    if (btn) { btn.textContent = '✅ Copied!'; setTimeout(() => { btn.textContent = '📋 Copy'; }, 2500); }
  }).catch(() => {
    // Fallback for older browsers
    document.execCommand('copy');
    if (btn) { btn.textContent = '✅ Copied!'; setTimeout(() => { btn.textContent = '📋 Copy'; }, 2500); }
  });
}
</script>

<?php include __DIR__ . '/../includes/layout_footer.php'; ?>
